<?php

/**
 * @package    Com_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace Pcrt\Component\Circolari\Administrator\Model;

\defined('_JEXEC') or die;

use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\MVC\Model\ListModel;
use Joomla\Database\ParameterType;
use Pcrt\Component\Circolari\Administrator\Helper\AvvisiHelper;
use Pcrt\Component\Circolari\Administrator\Service\CodaAvvisi;

/**
 * Gli avvisi via email: uno per ogni volta che e' stato chiesto di avvisare i destinatari
 * di una circolare, con il resoconto di com'e' andata.
 */
class AvvisiModel extends ListModel
{
    /**
     * Quanti destinatari non raggiunti si mostrano per ogni avviso: oltre, si dice quanti
     * altri ce ne sono.
     */
    public const NON_RAGGIUNTI_IN_ELENCO = 30;

    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        if (empty($config['filter_fields'])) {
            $config['filter_fields'] = [
                'a.id',
                'a.richiesto',
                'c.title',
                'circolare_id',
                'stato',
            ];
        }

        parent::__construct($config, $factory);
    }

    protected function populateState($ordering = 'a.id', $direction = 'DESC')
    {
        parent::populateState($ordering, $direction);
    }

    protected function getStoreId($id = '')
    {
        foreach (['search', 'circolare_id', 'stato'] as $filtro) {
            $id .= ':' . $this->getState('filter.' . $filtro);
        }

        return parent::getStoreId($id);
    }

    protected function getListQuery()
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery();

        $query->select(
            $db->quoteName(
                [
                    'a.id', 'a.circolare_id', 'a.richiesto', 'a.richiesto_da', 'a.oggetto', 'a.destinatari',
                    'a.inviati', 'a.falliti', 'a.annullati', 'a.concluso', 'a.ultimo_errore', 'a.nota',
                ]
            )
        )
            ->select($db->quoteName('c.title', 'circolare_title'))
            ->select($db->quoteName('u.name', 'richiedente'))
            ->from($db->quoteName('#__circolari_avvisi', 'a'))
            ->join('LEFT', $db->quoteName('#__circolari', 'c'), $db->quoteName('c.id') . ' = ' . $db->quoteName('a.circolare_id'))
            ->join('LEFT', $db->quoteName('#__users', 'u'), $db->quoteName('u.id') . ' = ' . $db->quoteName('a.richiesto_da'));

        $cerca = trim((string) $this->getState('filter.search'));

        if ($cerca !== '') {
            $simile = '%' . str_replace(' ', '%', $cerca) . '%';

            $query->where($db->quoteName('c.title') . ' LIKE :cerca')
                ->bind(':cerca', $simile);
        }

        $circolare = (int) $this->getState('filter.circolare_id');

        if ($circolare > 0) {
            $query->where($db->quoteName('a.circolare_id') . ' = :circolare')
                ->bind(':circolare', $circolare, ParameterType::INTEGER);
        }

        // Lo stato non e' una colonna: si ricava dai conti, qui come in AvvisiHelper::stato().
        $serviti = $db->quoteName('a.inviati') . ' + ' . $db->quoteName('a.falliti') . ' + ' . $db->quoteName('a.annullati');

        switch ((string) $this->getState('filter.stato')) {
            case AvvisiHelper::IN_CORSO:
                $query->where($serviti . ' < ' . $db->quoteName('a.destinatari'));
                break;

            case AvvisiHelper::CON_ERRORI:
                $query->where($serviti . ' >= ' . $db->quoteName('a.destinatari'))
                    ->where($db->quoteName('a.falliti') . ' > 0');
                break;

            case AvvisiHelper::ANNULLATO:
                $query->where($serviti . ' >= ' . $db->quoteName('a.destinatari'))
                    ->where($db->quoteName('a.falliti') . ' = 0')
                    ->where($db->quoteName('a.inviati') . ' = 0')
                    ->where($db->quoteName('a.annullati') . ' > 0');
                break;

            case AvvisiHelper::CONCLUSO:
                $query->where($serviti . ' >= ' . $db->quoteName('a.destinatari'))
                    ->where($db->quoteName('a.falliti') . ' = 0')
                    ->where('(' . $db->quoteName('a.inviati') . ' > 0 OR ' . $db->quoteName('a.annullati') . ' = 0)');
                break;
        }

        $colonna   = $this->state->get('list.ordering', 'a.id');
        $direzione = strtoupper((string) $this->state->get('list.direction', 'DESC')) === 'ASC' ? 'ASC' : 'DESC';

        $query->order($db->escape($colonna) . ' ' . $direzione);

        return $query;
    }

    /**
     * Gli avvisi della pagina, ciascuno con il conto dei messaggi in attesa e con lo stato.
     *
     * @return  object[]|false
     */
    public function getItems()
    {
        $avvisi = parent::getItems();

        if (!$avvisi) {
            return $avvisi;
        }

        foreach ($avvisi as $avviso) {
            CodaAvvisi::conInAttesa($avviso);

            $avviso->stato = AvvisiHelper::stato($avviso);
        }

        return $avvisi;
    }

    /**
     * I destinatari che non hanno ricevuto il messaggio, per gli avvisi indicati.
     *
     * Sono nomi di persone: questa lettura serve solo alla pagina degli avvisi, che si apre
     * con il permesso di inviare gli avvisi. Si legge un destinatario in piu' del numero che
     * si mostra, per poter dire che ce ne sono altri.
     *
     * @param   int[]  $idAvvisi  Numeri degli avvisi
     *
     * @return  array<int, object[]>  Numero dell'avviso => destinatari, ciascuno con nome
     *                                (vuoto per un utente che non c'e' piu'), indirizzo
     *                                (solo per una lista), tentativi ed errore
     */
    public function getNonRaggiunti(array $idAvvisi): array
    {
        $db     = $this->getDatabase();
        $elenco = [];

        foreach (array_unique(array_map('intval', $idAvvisi)) as $idAvviso) {
            $query = $db->createQuery()
                ->select($db->quoteName(['q.user_id', 'q.indirizzo', 'q.tentativi', 'q.errore']))
                ->select($db->quoteName('u.name', 'nome'))
                ->from($db->quoteName('#__circolari_avvisi_coda', 'q'))
                ->join('LEFT', $db->quoteName('#__users', 'u'), $db->quoteName('u.id') . ' = ' . $db->quoteName('q.user_id'))
                ->where($db->quoteName('q.avviso_id') . ' = :avviso')
                ->where($db->quoteName('q.stato') . ' = ' . CodaAvvisi::NON_RIUSCITO)
                ->order($db->quoteName('u.name') . ' ASC, ' . $db->quoteName('q.id') . ' ASC')
                ->setLimit(self::NON_RAGGIUNTI_IN_ELENCO + 1)
                ->bind(':avviso', $idAvviso, ParameterType::INTEGER);

            $elenco[$idAvviso] = $db->setQuery($query)->loadObjectList() ?: [];
        }

        return $elenco;
    }
}

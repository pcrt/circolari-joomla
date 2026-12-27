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

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\MVC\Model\ListModel;
use Joomla\Database\ParameterType;

/**
 * Il report delle firme: chi ha firmato quale circolare, con quale scelta e quando.
 */
class ReportfirmeModel extends ListModel
{
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        if (empty($config['filter_fields'])) {
            $config['filter_fields'] = [
                'f.id',
                'f.data_firma',
                'u.name',
                'c.title',
                'circolare_id',
                'scelta',
                'date_from',
                'date_to',
            ];
        }

        parent::__construct($config, $factory);
    }

    protected function populateState($ordering = 'f.data_firma', $direction = 'DESC')
    {
        parent::populateState($ordering, $direction);
    }

    protected function getStoreId($id = '')
    {
        foreach (['search', 'circolare_id', 'scelta', 'date_from', 'date_to'] as $filtro) {
            $id .= ':' . $this->getState('filter.' . $filtro);
        }

        return parent::getStoreId($id);
    }

    protected function getListQuery()
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery();

        // La scelta di chi ha firmato: il testo salvato con la firma, e solo se manca il
        // testo che il pulsante ha oggi.
        $scelta = 'COALESCE(' . $db->quoteName('f.firma_label') . ', ' . $db->quoteName('b.label') . ')';

        $query->select(
            [
                $db->quoteName('f.id'),
                $db->quoteName('f.circolare_id'),
                $db->quoteName('f.user_id'),
                $db->quoteName('f.data_firma'),
                $db->quoteName('u.name', 'user_name'),
                $db->quoteName('u.username'),
                $db->quoteName('u.email'),
                $db->quoteName('c.title', 'circolare_title'),
            ]
        )
            ->select($scelta . ' AS ' . $db->quoteName('scelta_label'))
            ->from($db->quoteName('#__circolari_firme', 'f'))
            ->join('INNER', $db->quoteName('#__users', 'u'), $db->quoteName('u.id') . ' = ' . $db->quoteName('f.user_id'))
            ->join('INNER', $db->quoteName('#__circolari', 'c'), $db->quoteName('c.id') . ' = ' . $db->quoteName('f.circolare_id'))
            ->join('LEFT', $db->quoteName('#__circolari_firmetipi_bottoni', 'b'), $db->quoteName('b.id') . ' = ' . $db->quoteName('f.firmatipo_bottone_id'));

        $cerca = trim((string) $this->getState('filter.search'));

        if ($cerca !== '') {
            $simile = '%' . str_replace(' ', '%', $cerca) . '%';

            // Una condizione sola, fra parentesi: extendWhere() del database si rompe quando
            // prima non c'e' nessun'altra condizione, ed e' proprio il caso di questo elenco.
            $query->where(
                '(' . implode(
                    ' OR ',
                    [
                        $db->quoteName('u.name') . ' LIKE :cerca1',
                        $db->quoteName('u.username') . ' LIKE :cerca2',
                        $db->quoteName('u.email') . ' LIKE :cerca3',
                        $db->quoteName('c.title') . ' LIKE :cerca4',
                    ]
                ) . ')'
            )
                ->bind([':cerca1', ':cerca2', ':cerca3', ':cerca4'], $simile);
        }

        $circolare = (int) $this->getState('filter.circolare_id');

        if ($circolare > 0) {
            $query->where($db->quoteName('f.circolare_id') . ' = :circolare')
                ->bind(':circolare', $circolare, ParameterType::INTEGER);
        }

        $sceltaCercata = trim((string) $this->getState('filter.scelta'));

        if ($sceltaCercata !== '') {
            $query->where($scelta . ' = :scelta')
                ->bind(':scelta', $sceltaCercata);
        }

        // Le date del filtro sono giorni nel fuso dell'utente; le firme sono salvate in UTC.
        $dal = $this->inizioGiorno((string) $this->getState('filter.date_from'), false);

        if ($dal !== null) {
            $query->where($db->quoteName('f.data_firma') . ' >= :dal')
                ->bind(':dal', $dal);
        }

        $al = $this->inizioGiorno((string) $this->getState('filter.date_to'), true);

        if ($al !== null) {
            $query->where($db->quoteName('f.data_firma') . ' < :al')
                ->bind(':al', $al);
        }

        $colonna   = $this->state->get('list.ordering', 'f.data_firma');
        $direzione = strtoupper((string) $this->state->get('list.direction', 'DESC')) === 'ASC' ? 'ASC' : 'DESC';

        $query->order($db->escape($colonna) . ' ' . $direzione);

        return $query;
    }

    /**
     * L'inizio di un giorno (o del giorno dopo) nel fuso dell'utente, espresso in UTC.
     *
     * @param   string   $giorno      Una data come AAAA-MM-GG
     * @param   boolean  $giornoDopo  Restituisce l'inizio del giorno successivo
     */
    private function inizioGiorno(string $giorno, bool $giornoDopo): ?string
    {
        $giorno = substr(trim($giorno), 0, 10);

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $giorno)) {
            return null;
        }

        try {
            $fuso = $this->getCurrentUser()->getTimezone();
            $data = Factory::getDate($giorno . ' 00:00:00', $fuso);

            if ($giornoDopo) {
                $data->modify('+1 day');
            }

            return $data->toSql();
        } catch (\Throwable $errore) {
            return null;
        }
    }
}

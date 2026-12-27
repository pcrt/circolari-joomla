<?php

/**
 * @package    Mod_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace Pcrt\Module\Circolari\Site\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseAwareInterface;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;
use Pcrt\Component\Circolari\Administrator\Helper\VisibilitaHelper;
use Pcrt\Component\Circolari\Site\Helper\FileHelper;
use Pcrt\Component\Circolari\Site\Helper\RouteHelper;

/**
 * Le circolari che il modulo mostra.
 *
 * Quali circolari sono visibili lo decide la stessa regola del componente
 * (VisibilitaHelper): il modulo aggiunge solo i propri filtri e l'ordine.
 */
class CircolariHelper implements DatabaseAwareInterface
{
    use DatabaseAwareTrait;

    /**
     * Le colonne per cui si puo' ordinare: il valore dell'opzione non finisce mai nella
     * lettura cosi' com'e'.
     */
    private const ORDINI = [
        'publish_up' => 'pubblicata',
        'scadenza'   => 'c.scadenza',
        'title'      => 'c.title',
        'ordering'   => 'c.ordering',
        'id'         => 'c.id',
    ];

    /**
     * Quante circolari al massimo, qualunque cosa dicano le opzioni.
     */
    private const MASSIMO = 100;

    /**
     * Le circolari da mostrare, con l'indirizzo della pagina, l'immagine di copertina pronta
     * per la pagina e, per chi ha fatto l'accesso, la firma gia' messa.
     *
     * @param   Registry                 $params  Le opzioni del modulo
     * @param   CMSApplicationInterface  $app     L'applicazione
     *
     * @return  object[]
     */
    public function getCircolari(Registry $params, CMSApplicationInterface $app): array
    {
        $db     = $this->getDatabase();
        $utente = $app->getIdentity();

        $soloMie  = (int) $params->get('filter_by_user_groups', 0) === 1;
        $perFirma = $soloMie && (int) $params->get('filter_by_signature', 0) === 1;

        if (!$utente) {
            return [];
        }

        // «Le mie circolari» senza accesso non esistono.
        if ($soloMie && $utente->guest) {
            return [];
        }

        $query = $db->createQuery()
            ->select(
                $db->quoteName(
                    [
                        'c.id', 'c.title', 'c.alias', 'c.catid', 'c.image', 'c.created', 'c.publish_up',
                        'c.firma_obbligatoria', 'c.tipologia_firma_id', 'c.scadenza', 'c.hits',
                    ]
                )
            )
            ->select($db->quoteName('cat.title', 'category_title'))
            ->select('COALESCE(' . $db->quoteName('c.publish_up') . ', ' . $db->quoteName('c.created') . ') AS ' . $db->quoteName('pubblicata'))
            ->from($db->quoteName('#__circolari', 'c'));

        VisibilitaHelper::unisciCategoria($query, $db);
        VisibilitaHelper::filtra($query, $db, $utente);

        $categoria = (int) $params->get('catid', 0);

        if ($categoria > 0) {
            VisibilitaHelper::nellaCategoria($query, $db, $categoria);
        }

        $tipi = array_values(array_filter(array_map('intval', (array) $params->get('tipologia_firma', []))));

        if ($tipi) {
            $query->whereIn($db->quoteName('c.tipologia_firma_id'), $tipi);
        }

        if ($soloMie) {
            // Conta l'appartenenza diretta ai gruppi destinatari: la stessa regola con cui
            // parte l'avviso via email e con cui si puo' firmare.
            $gruppi = array_values(array_unique(array_filter(array_map('intval', (array) $utente->groups))));

            if (!$gruppi) {
                return [];
            }

            $destinatari = $db->createQuery()
                ->select('1')
                ->from($db->quoteName('#__circolari_usergroups', 'g'))
                ->where($db->quoteName('g.circolare_id') . ' = ' . $db->quoteName('c.id'))
                ->where($db->quoteName('g.usergroup_id') . ' IN (' . implode(',', $gruppi) . ')');

            $query->where('EXISTS (' . $destinatari . ')');
        }

        if ($perFirma) {
            $idUtente = (int) $utente->id;
            $firmata  = $db->createQuery()
                ->select('1')
                ->from($db->quoteName('#__circolari_firme', 'f'))
                ->where($db->quoteName('f.circolare_id') . ' = ' . $db->quoteName('c.id'))
                ->where($db->quoteName('f.user_id') . ' = ' . $idUtente);

            // Si parla di firma solo per le circolari che la chiedono.
            $query->where($db->quoteName('c.firma_obbligatoria') . ' = 1');

            if ($params->get('signature_state', 'unsigned') === 'signed') {
                $query->where('EXISTS (' . $firmata . ')');
            } else {
                // «Ancora da firmare» vuol dire che si puo' ancora firmare: una circolare con
                // la scadenza passata non si firma piu', e resterebbe in elenco per sempre.
                $entro = Factory::getDate()->toSql();

                $query->where('NOT EXISTS (' . $firmata . ')')
                    ->where('(' . $db->quoteName('c.scadenza') . ' IS NULL OR ' . $db->quoteName('c.scadenza') . ' >= :entro)')
                    ->bind(':entro', $entro);
            }
        }

        $ordine    = self::ORDINI[(string) $params->get('ordering', 'publish_up')] ?? self::ORDINI['publish_up'];
        $direzione = strtoupper((string) $params->get('ordering_direction', 'DESC')) === 'ASC' ? 'ASC' : 'DESC';

        $query->order($db->quoteName($ordine) . ' ' . $direzione . ', ' . $db->quoteName('c.id') . ' DESC');

        $quante = (int) $params->get('limit', 10);
        $quante = $quante > 0 ? min($quante, self::MASSIMO) : self::MASSIMO;

        $query->setLimit($quante);

        $circolari = $db->setQuery($query)->loadObjectList() ?: [];

        if (!$circolari) {
            return [];
        }

        $firme = !$utente->guest
            ? $this->firmeDi((int) $utente->id, array_map(static fn (object $circolare): int => (int) $circolare->id, $circolari))
            : [];

        $adesso = Factory::getDate()->toSql();

        foreach ($circolari as $circolare) {
            $circolare->link         = Route::_(RouteHelper::circolare((int) $circolare->id, (int) $circolare->catid, (string) $circolare->alias));
            $circolare->da_firmare   = (int) $circolare->firma_obbligatoria === 1;
            $circolare->firma        = $firme[(int) $circolare->id] ?? null;
            $circolare->firma_aperta = empty($circolare->scadenza) || (string) $circolare->scadenza >= $adesso;

            // La copertina sta accanto al titolo, che dice gia' di che circolare si tratta:
            // per chi usa un lettore di schermo e' decorativa, quindi senza testo alternativo.
            // Si carica solo quando sta per entrare nello schermo: i riquadri sono una fila
            // che si scorre, e molti restano fuori vista.
            $circolare->copertina = FileHelper::immagine(
                (string) $circolare->image,
                '',
                'mod-circolari__copertina card-img-top',
                ['loading' => 'lazy', 'decoding' => 'async']
            );
        }

        return $circolari;
    }

    /**
     * Il pulsante sotto l'elenco: testo e indirizzo, oppure null se non e' previsto.
     *
     * Senza un indirizzo nelle opzioni il pulsante porta all'elenco del componente, nella
     * categoria scelta per il modulo.
     *
     * @return  array{testo: string, link: string}|null
     */
    public function getPulsante(Registry $params): ?array
    {
        $testo = trim((string) $params->get('testo_bottone', ''));

        if ($testo === '') {
            return null;
        }

        $link = trim((string) $params->get('link_bottone', ''));

        // Un indirizzo interno di Joomla («index.php?option=...»), che il campo salva con
        // davanti il percorso del sito, diventa l'indirizzo leggibile della pagina.
        $radice = Uri::root(true) . '/';

        if (str_starts_with($link, $radice . 'index.php?')) {
            $link = substr($link, \strlen($radice));
        }

        if (str_starts_with($link, 'index.php?')) {
            $link = Route::_($link);
        } elseif ($link !== '' && !preg_match('#^(?:https?://|/(?!/))#i', $link)) {
            // Si accetta un indirizzo del sito o un indirizzo web completo; nient'altro
            // («javascript:» e simili).
            $link = '';
        }

        if ($link === '') {
            $link = Route::_(RouteHelper::elenco((int) $params->get('catid', 0)));
        }

        return ['testo' => $testo, 'link' => $link];
    }

    /**
     * Le firme di un utente su un gruppo di circolari.
     *
     * @param   integer  $idUtente  L'utente
     * @param   int[]    $ids       I numeri delle circolari
     *
     * @return  array<int, object>  numero della circolare => firma (scelta_label, data_firma)
     */
    private function firmeDi(int $idUtente, array $ids): array
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName(['f.circolare_id', 'f.data_firma']))
            ->select('COALESCE(' . $db->quoteName('f.firma_label') . ', ' . $db->quoteName('b.label') . ') AS ' . $db->quoteName('scelta_label'))
            ->from($db->quoteName('#__circolari_firme', 'f'))
            ->join('LEFT', $db->quoteName('#__circolari_firmetipi_bottoni', 'b'), $db->quoteName('b.id') . ' = ' . $db->quoteName('f.firmatipo_bottone_id'))
            ->where($db->quoteName('f.user_id') . ' = :utente')
            ->whereIn($db->quoteName('f.circolare_id'), $ids)
            ->bind(':utente', $idUtente, ParameterType::INTEGER);

        return $db->setQuery($query)->loadObjectList('circolare_id') ?: [];
    }
}

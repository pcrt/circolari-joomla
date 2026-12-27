<?php

/**
 * @package    Com_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace Pcrt\Component\Circolari\Administrator\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Database\QueryInterface;

/**
 * Quali circolari vede il pubblico: la regola, scritta una volta sola.
 *
 * La usano l'elenco, la pagina della circolare, il modulo e la ricerca. Se ognuno avesse la
 * sua copia, prima o poi una circolare sospesa comparirebbe da qualche parte.
 */
abstract class VisibilitaHelper
{
    /**
     * Aggiunge a una lettura le condizioni che rendono visibile una circolare.
     *
     * La lettura deve gia' avere la tabella delle circolari con il nome «c» e quella delle
     * categorie con il nome «cat», unite sulla categoria della circolare.
     *
     * Una circolare e' visibile quando e' pubblicata, la sua categoria e' pubblicata e ha
     * un livello di accesso che l'utente possiede, e la data di oggi cade fra inizio e fine
     * pubblicazione (una data mancante vuol dire «senza limite»).
     *
     * @param   QueryInterface     $query            La lettura da completare
     * @param   DatabaseInterface  $db               Il database
     * @param   User               $utente           Chi guarda
     * @param   boolean            $ancheFuoriDate   Vero per chi puo' cambiare lo stato: vede
     *                                               anche le circolari programmate e scadute
     *
     * @return  void
     */
    public static function filtra(QueryInterface $query, DatabaseInterface $db, User $utente, bool $ancheFuoriDate = false): void
    {
        $livelli = array_values(array_unique(array_map('intval', $utente->getAuthorisedViewLevels())));

        $query->whereIn($db->quoteName('cat.access'), $livelli ?: [0]);

        self::filtraInPubblicazione($query, $db, $ancheFuoriDate);
    }

    /**
     * La parte della regola che non dipende da chi guarda: circolare pubblicata, categoria
     * pubblicata, data di oggi fra inizio e fine pubblicazione.
     *
     * La lettura deve avere le tabelle «c» e «cat», come per filtra().
     *
     * @param   QueryInterface     $query            La lettura da completare
     * @param   DatabaseInterface  $db               Il database
     * @param   boolean            $ancheFuoriDate   Vero per non guardare le date
     *
     * @return  void
     */
    public static function filtraInPubblicazione(QueryInterface $query, DatabaseInterface $db, bool $ancheFuoriDate = false): void
    {
        $query->where($db->quoteName('c.state') . ' = 1')
            ->where($db->quoteName('cat.published') . ' = 1');

        if ($ancheFuoriDate) {
            return;
        }

        $adesso = Factory::getDate()->toSql();

        $query->where('(' . $db->quoteName('c.publish_up') . ' IS NULL OR ' . $db->quoteName('c.publish_up') . ' <= :visibileDal)')
            ->where('(' . $db->quoteName('c.publish_down') . ' IS NULL OR ' . $db->quoteName('c.publish_down') . ' >= :visibileAl)')
            ->bind(':visibileDal', $adesso)
            ->bind(':visibileAl', $adesso);
    }

    /**
     * Vero se la circolare e' in pubblicazione in questo momento, per chiunque abbia il
     * livello di accesso della sua categoria.
     *
     * Serve a decidere se l'avviso via email puo' partire: i destinatari sono utenti
     * diversi da chi salva, quindi qui il livello di accesso non si confronta con nessuno.
     */
    public static function inPubblicazione(DatabaseInterface $db, int $id): bool
    {
        if ($id <= 0) {
            return false;
        }

        $query = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__circolari', 'c'))
            ->where($db->quoteName('c.id') . ' = :circolare')
            ->bind(':circolare', $id, ParameterType::INTEGER);

        self::unisciCategoria($query, $db);
        self::filtraInPubblicazione($query, $db);

        return (int) $db->setQuery($query)->loadResult() > 0;
    }

    /**
     * L'unione con la tabella delle categorie che filtra() si aspetta.
     */
    public static function unisciCategoria(QueryInterface $query, DatabaseInterface $db): void
    {
        $query->join(
            'INNER',
            $db->quoteName('#__categories', 'cat'),
            $db->quoteName('cat.id') . ' = ' . $db->quoteName('c.catid')
            . ' AND ' . $db->quoteName('cat.extension') . ' = ' . $db->quote('com_circolari')
        );
    }

    /**
     * Limita la lettura a una categoria e alle sue sottocategorie.
     */
    public static function nellaCategoria(QueryInterface $query, DatabaseInterface $db, int $categoria): void
    {
        $query->join(
            'INNER',
            $db->quoteName('#__categories', 'ramo'),
            $db->quoteName('ramo.id') . ' = :ramo'
            . ' AND ' . $db->quoteName('cat.lft') . ' >= ' . $db->quoteName('ramo.lft')
            . ' AND ' . $db->quoteName('cat.rgt') . ' <= ' . $db->quoteName('ramo.rgt')
        )
            ->bind(':ramo', $categoria, ParameterType::INTEGER);
    }
}

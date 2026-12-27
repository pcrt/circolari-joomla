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

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * Gli allegati e i gruppi destinatari di una circolare.
 *
 * Una circolare si salva dall'amministrazione e dal sito: le due strade scrivono le stesse
 * tabelle, quindi il modo di scriverle sta in un posto solo.
 */
abstract class AllegatiHelper
{
    /**
     * Il percorso di un file dentro il sito, ripulito; stringa vuota se non e' accettabile.
     *
     * Il percorso finisce in un collegamento nella pagina pubblica. Si accetta solo un
     * percorso relativo dentro il sito: niente indirizzi esterni, niente «javascript:»,
     * niente risalite con «..».
     *
     * Il risultato e' il nome vero del file sul disco («Verbale 3.pdf»), non la forma che
     * avrebbe in un indirizzo («Verbale%203.pdf»): e' quello che si salva, e a scriverlo
     * come indirizzo pensa chi lo mostra (FileHelper del sito).
     *
     * @param   mixed  $percorso  Il valore com'e' arrivato dal modulo
     */
    public static function percorsoPulito($percorso): string
    {
        // Il selettore dei file di Joomla aggiunge al percorso una coda tecnica dopo «#», e
        // scrive il percorso nella forma degli indirizzi: qui si toglie l'una e l'altra.
        // I controlli si fanno DOPO, sul nome vero: un «..» scritto «%2e%2e» resta un «..».
        $percorso = trim(explode('#', (string) $percorso, 2)[0]);
        $percorso = rawurldecode($percorso);
        $percorso = str_replace('\\', '/', $percorso);

        if ($percorso === '' || preg_match('/[\x00-\x1f]/', $percorso)) {
            return '';
        }

        if ($percorso[0] === '/' || preg_match('#^[a-z][a-z0-9+.-]*:#i', $percorso)) {
            return '';
        }

        foreach (explode('/', $percorso) as $pezzo) {
            if ($pezzo === '..') {
                return '';
            }
        }

        return $percorso;
    }

    /**
     * Gli allegati di una circolare, nell'ordine in cui vanno mostrati.
     *
     * @return  array<int, array{id: int, path: string, title: string, ordering: int}>
     */
    public static function allegati(DatabaseInterface $db, int $idCircolare): array
    {
        if ($idCircolare <= 0) {
            return [];
        }

        $query = $db->createQuery()
            ->select($db->quoteName(['id', 'path', 'title', 'ordering']))
            ->from($db->quoteName('#__circolari_attachments'))
            ->where($db->quoteName('circolare_id') . ' = :id')
            ->order($db->quoteName('ordering') . ' ASC, ' . $db->quoteName('id') . ' ASC')
            ->bind(':id', $idCircolare, ParameterType::INTEGER);

        return $db->setQuery($query)->loadAssocList() ?: [];
    }

    /**
     * I gruppi di utenti a cui una circolare e' rivolta.
     *
     * @return  int[]
     */
    public static function gruppi(DatabaseInterface $db, int $idCircolare): array
    {
        if ($idCircolare <= 0) {
            return [];
        }

        $query = $db->createQuery()
            ->select($db->quoteName('usergroup_id'))
            ->from($db->quoteName('#__circolari_usergroups'))
            ->where($db->quoteName('circolare_id') . ' = :id')
            ->order($db->quoteName('usergroup_id') . ' ASC')
            ->bind(':id', $idCircolare, ParameterType::INTEGER);

        return array_map('intval', $db->setQuery($query)->loadColumn() ?: []);
    }

    /**
     * Sostituisce gli allegati di una circolare con quelli dati, nell'ordine dato.
     *
     * @param   array  $righe  Righe con «path» e «title»
     */
    public static function sostituisciAllegati(DatabaseInterface $db, int $idCircolare, array $righe): void
    {
        $query = $db->createQuery()
            ->delete($db->quoteName('#__circolari_attachments'))
            ->where($db->quoteName('circolare_id') . ' = :id')
            ->bind(':id', $idCircolare, ParameterType::INTEGER);
        $db->setQuery($query)->execute();

        $posizione = 0;

        foreach ($righe as $riga) {
            $riga     = (array) $riga;
            $percorso = self::percorsoPulito($riga['path'] ?? '');

            if ($percorso === '') {
                continue;
            }

            $posizione++;

            $nuova = (object) [
                'circolare_id' => $idCircolare,
                'path'         => $percorso,
                'title'        => mb_substr(trim(strip_tags((string) ($riga['title'] ?? ''))), 0, 255),
                'ordering'     => $posizione,
            ];

            $db->insertObject('#__circolari_attachments', $nuova);
        }
    }

    /**
     * Sostituisce i gruppi destinatari di una circolare con quelli dati.
     *
     * @param   array  $gruppi  Numeri dei gruppi
     */
    public static function sostituisciGruppi(DatabaseInterface $db, int $idCircolare, array $gruppi): void
    {
        $query = $db->createQuery()
            ->delete($db->quoteName('#__circolari_usergroups'))
            ->where($db->quoteName('circolare_id') . ' = :id')
            ->bind(':id', $idCircolare, ParameterType::INTEGER);
        $db->setQuery($query)->execute();

        $gruppi = array_unique(array_filter(array_map('intval', $gruppi), static fn (int $gruppo): bool => $gruppo > 0));

        foreach ($gruppi as $gruppo) {
            $nuova = (object) [
                'circolare_id' => $idCircolare,
                'usergroup_id' => $gruppo,
            ];

            $db->insertObject('#__circolari_usergroups', $nuova);
        }
    }
}

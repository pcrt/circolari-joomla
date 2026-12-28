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

use Joomla\CMS\Application\CMSApplicationInterface;

/**
 * Scrive un file CSV che si apre bene in un foglio di calcolo, e senza sorprese.
 *
 * Le esportazioni sono due (dall'amministrazione e dal sito): il modo di scrivere il file
 * sta qui una volta sola.
 */
abstract class CsvHelper
{
    /**
     * Una cella che non puo' essere scambiata per una formula.
     *
     * Nome e username li scrive l'utente quando si registra. Un foglio di calcolo esegue
     * come formula una cella che comincia con = + - @: chi apre il report eseguirebbe cio'
     * che uno studente ha scritto nel proprio nome. Un apostrofo davanti la rende testo.
     *
     * @param   mixed  $valore  Il valore della cella
     */
    public static function cella($valore): string
    {
        $testo = (string) $valore;

        if ($testo !== '' && \in_array($testo[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $testo;
        }

        return $testo;
    }

    /**
     * Manda il file al browser e chiude la richiesta.
     *
     * @param   string[]  $intestazioni  I titoli delle colonne
     * @param   array[]   $righe         Le righe
     */
    public static function scarica(CMSApplicationInterface $app, string $nomeFile, array $intestazioni, array $righe): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        $nomeFile = preg_replace('/[^A-Za-z0-9._-]/', '', $nomeFile) ?: 'dati.csv';

        $app->clearHeaders();
        $app->setHeader('Content-Type', 'text/csv; charset=utf-8', true);
        $app->setHeader('Content-Disposition', 'attachment; filename="' . $nomeFile . '"', true);
        $app->setHeader('Cache-Control', 'no-store, private', true);
        $app->setHeader('X-Content-Type-Options', 'nosniff', true);
        $app->sendHeaders();

        $uscita = fopen('php://output', 'w');

        // Il segno che dice a Excel che il file e' in UTF-8 (il carattere U+FEFF in testa):
        // senza, le lettere accentate dei nomi escono sbagliate.
        fwrite($uscita, "\u{FEFF}");

        // Il punto e virgola e' il separatore che i fogli di calcolo in italiano si aspettano.
        fputcsv($uscita, $intestazioni, ';', '"', '');

        foreach ($righe as $riga) {
            fputcsv($uscita, array_map([self::class, 'cella'], $riga), ';', '"', '');
        }

        fclose($uscita);

        $app->close();
    }
}

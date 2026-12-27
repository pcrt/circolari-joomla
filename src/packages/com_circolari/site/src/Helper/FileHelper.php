<?php

/**
 * @package    Com_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace Pcrt\Component\Circolari\Site\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Uri\Uri;
use Pcrt\Component\Circolari\Administrator\Helper\AllegatiHelper;

/**
 * Come si mostrano i file di una circolare: la copertina e gli allegati.
 *
 * Nel database c'e' il percorso del file dentro il sito. Qui diventa un indirizzo che
 * funziona da qualunque pagina (anche con indirizzi leggibili e sito in una sottocartella)
 * e, quando serve, il percorso sul disco.
 *
 * Ogni percorso ripassa dallo stesso controllo usato al salvataggio: una riga scritta nel
 * database per altre vie non diventa un collegamento verso qualcosa che non e' un file
 * del sito.
 */
abstract class FileHelper
{
    /**
     * L'indirizzo di un file, a partire dalla radice del sito; stringa vuota se il
     * percorso non e' accettabile.
     */
    public static function indirizzo(string $percorso): string
    {
        $percorso = AllegatiHelper::percorsoPulito($percorso);

        if ($percorso === '') {
            return '';
        }

        return Uri::root(true) . '/' . implode('/', array_map('rawurlencode', explode('/', $percorso)));
    }

    /**
     * Il percorso di un file sul disco; stringa vuota se non e' accettabile o non esiste.
     */
    public static function sulDisco(string $percorso): string
    {
        $percorso = AllegatiHelper::percorsoPulito($percorso);

        if ($percorso === '') {
            return '';
        }

        $pieno = JPATH_ROOT . '/' . $percorso;

        return is_file($pieno) ? $pieno : '';
    }

    /**
     * Gli allegati pronti per la pagina: titolo, indirizzo, tipo e peso del file.
     *
     * @param   array  $allegati  Le righe come le da' AllegatiHelper::allegati()
     *
     * @return  array<int, array{titolo: string, indirizzo: string, tipo: string, peso: string}>
     */
    public static function allegati(array $allegati): array
    {
        $pronti = [];

        foreach ($allegati as $allegato) {
            $percorso  = (string) ($allegato['path'] ?? '');
            $indirizzo = self::indirizzo($percorso);

            if ($indirizzo === '') {
                continue;
            }

            $nomeFile = basename(AllegatiHelper::percorsoPulito($percorso));
            $titolo   = trim((string) ($allegato['title'] ?? ''));
            $sulDisco = self::sulDisco($percorso);

            $pronti[] = [
                'titolo'    => $titolo !== '' ? $titolo : $nomeFile,
                'indirizzo' => $indirizzo,
                'tipo'      => strtoupper(pathinfo($nomeFile, PATHINFO_EXTENSION)),
                'peso'      => self::peso($sulDisco),
            ];
        }

        return $pronti;
    }

    /**
     * Il peso di un file in forma leggibile: «245 kB», «1,2 MB».
     *
     * @param   string  $sulDisco  Il percorso del file sul disco; vuoto se il file non c'e'
     *
     * @return  string  Vuoto se il peso non si puo' dire
     */
    private static function peso(string $sulDisco): string
    {
        return self::pesoLeggibile($sulDisco !== '' ? (int) @filesize($sulDisco) : 0);
    }

    /**
     * Un numero di byte in forma leggibile: «245 kB», «1,2 MB», «10 MB».
     *
     * @return  string  Vuoto se il numero non e' positivo
     */
    public static function pesoLeggibile(int $byte): string
    {
        if ($byte <= 0) {
            return '';
        }

        // Senza decimali sotto il megabyte e per i megabyte tondi, con uno negli altri casi.
        $decimali = $byte < 1024 * 1024 || $byte % (1024 * 1024) === 0 ? 0 : 1;

        return (string) HTMLHelper::_('number.bytes', $byte, 'auto', $decimali);
    }

    /**
     * L'immagine di copertina come elemento <img>; stringa vuota se non c'e'.
     *
     * Se il valore porta con se' le misure (le aggiunge il selettore delle immagini di
     * Joomla) l'elemento le dichiara: la pagina riserva lo spazio e non «salta» quando
     * l'immagine arriva.
     *
     * @param   string                 $valore  Il valore salvato nella circolare
     * @param   string                 $alt     Il testo alternativo; vuoto per un'immagine decorativa
     * @param   string                 $classe  Le classi CSS
     * @param   array<string, string>  $altri   Altri attributi, per esempio ['loading' => 'lazy']
     */
    public static function immagine(string $valore, string $alt = '', string $classe = '', array $altri = []): string
    {
        if (trim($valore) === '') {
            return '';
        }

        $pulita    = HTMLHelper::_('cleanImageURL', $valore);
        $indirizzo = self::indirizzo((string) $pulita->url);

        if ($indirizzo === '') {
            return '';
        }

        $attributi = ['src' => $indirizzo, 'alt' => $alt];

        if ($classe !== '') {
            $attributi['class'] = $classe;
        }

        $larghezza = (int) ($pulita->attributes['width'] ?? 0);
        $altezza   = (int) ($pulita->attributes['height'] ?? 0);

        if ($larghezza > 0 && $altezza > 0) {
            $attributi['width']   = (string) $larghezza;
            $attributi['height']  = (string) $altezza;
            $attributi['loading'] = 'lazy';
        }

        foreach ($altri as $nome => $contenuto) {
            // Solo nomi di attributo semplici, e mai quelli che decidono che cosa si mostra.
            if (preg_match('/^[a-z][a-z-]*$/', (string) $nome) && !\in_array($nome, ['src', 'alt', 'class'], true)) {
                $attributi[$nome] = (string) $contenuto;
            }
        }

        $pezzi = [];

        foreach ($attributi as $nome => $contenuto) {
            $pezzi[] = $nome . '="' . htmlspecialchars($contenuto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
        }

        return '<img ' . implode(' ', $pezzi) . '>';
    }
}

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

use Joomla\CMS\Component\ComponentHelper;
use Joomla\Registry\Registry;

/**
 * Le Opzioni del componente, lette in un posto solo.
 *
 * Chi usa un'opzione non la legge da se': la chiede qui, e la riceve gia' controllata. Un
 * valore scritto male nelle Opzioni (o direttamente nel database) non arriva mai al codice
 * che carica un file o spedisce un messaggio: al suo posto vale il valore predefinito.
 */
abstract class OpzioniHelper
{
    /**
     * Tipi di file ammessi per la copertina. Non si scelgono dalle Opzioni: la copertina e'
     * un'immagine mostrata nella pagina, e questi sono i tipi che ogni browser mostra.
     */
    public const ESTENSIONI_COPERTINA = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    /**
     * Tipi di file ammessi per gli allegati quando le Opzioni non dicono altro.
     */
    public const ESTENSIONI_ALLEGATO = [
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'rtf', 'txt',
        'jpg', 'jpeg', 'png', 'gif', 'webp',
    ];

    /**
     * Tipi di file che non si ammettono mai, qualunque cosa dicano le Opzioni.
     *
     * Gli allegati finiscono in una cartella che il sito serve cosi' com'e'. Un programma
     * verrebbe eseguito dal server; una pagina, un SVG o un XML verrebbero aperti dal
     * browser come parte del sito, con dentro qualunque script: chi puo' scrivere una
     * circolare potrebbe agire a nome di chi la legge.
     */
    public const ESTENSIONI_VIETATE = [
        // Programmi e script che un server puo' eseguire
        'php', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8', 'phps', 'pht', 'phtml', 'phar', 'inc',
        'pl', 'py', 'rb', 'cgi', 'fcgi', 'asp', 'aspx', 'jsp', 'java', 'jar', 'sh', 'bash',
        // Programmi per il computer di chi scarica
        'exe', 'com', 'bat', 'cmd', 'msi', 'dll', 'scr', 'vbs', 'ps1', 'hta', 'app', 'apk',
        // Contenuti che il browser apre ed esegue come pagine del sito
        'html', 'htm', 'xhtml', 'xht', 'shtml', 'mht', 'mhtml', 'svg', 'svgz', 'xml', 'xsl', 'xslt',
        'js', 'mjs', 'swf',
        // File di configurazione del server
        'htaccess', 'htpasswd', 'ini',
    ];

    /**
     * Le cartelle dei file caricati, dentro la cartella delle immagini del sito, quando le
     * Opzioni non dicono altro.
     */
    public const CARTELLA_IMMAGINI  = 'images';
    public const CARTELLA_ALLEGATI  = 'circolari';
    public const CARTELLA_COPERTINE = 'circolari/covers';

    /**
     * Quanti messaggi di avviso partono a ogni esecuzione della coda quando le Opzioni non
     * dicono altro, e il numero piu' alto che si puo' scegliere. Cinquanta ogni cinque
     * minuti fanno seicento messaggi all'ora, sotto i limiti dei fornitori piu' comuni.
     */
    public const AVVISI_PER_ESECUZIONE         = 50;
    public const AVVISI_PER_ESECUZIONE_MASSIMO = 500;

    /**
     * Le Opzioni del componente.
     */
    private static function opzioni(): Registry
    {
        return ComponentHelper::getParams('com_circolari');
    }

    /**
     * Un elenco di tipi di file scritto a mano («pdf, .DOCX; odt») diventa un elenco pulito.
     *
     * Restano solo sigle di lettere minuscole e cifre, senza doppioni. Non toglie i tipi
     * vietati: quello lo fa chi chiama, per poter dire quali sono stati scartati.
     *
     * @return  string[]
     */
    public static function estensioni(string $testo): array
    {
        $trovate = [];

        foreach (preg_split('/[\s,;]+/', strtolower($testo)) ?: [] as $pezzo) {
            $pezzo = ltrim(trim($pezzo), '.');

            if ($pezzo !== '' && preg_match('/^[a-z0-9]{1,10}$/', $pezzo)) {
                $trovate[$pezzo] = true;
            }
        }

        return array_map('strval', array_keys($trovate));
    }

    /**
     * Un elenco di classi CSS scritto a mano («container  mia-classe») diventa un elenco pulito.
     *
     * Restano solo nomi fatti di lettere (anche accentate), cifre, trattino, trattino basso,
     * due punti e chiocciola, senza doppioni: gli stessi caratteri che Joomla accetta nella
     * «Classe pagina» di una voce di menu, e nulla che possa uscire dall'attributo «class»
     * in cui finiscono. Un nome non puo' cominciare con una cifra ne' con due trattini.
     *
     * @return  string[]
     */
    public static function classi(string $testo): array
    {
        $trovate = [];

        foreach (preg_split('/\s+/', trim($testo), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $pezzo) {
            if (preg_match('/^(?!-?\d)(?!--)[A-Za-z0-9_:@\x{00A1}-\x{FFFF}-]{1,60}$/u', $pezzo) === 1) {
                $trovate[$pezzo] = true;
            }
        }

        return array_map('strval', array_keys($trovate));
    }

    /**
     * Le classi CSS da aggiungere al contenitore di ogni pagina del componente sul sito.
     *
     * Quasi tutti i template mettono da se' i margini attorno al componente. Qualcuno li
     * lascia al componente: con quelli le pagine arriverebbero fino al bordo dello schermo,
     * e qui si scrive la classe che li rimette (di solito «container»).
     *
     * @return  string[]
     */
    public static function classiPagine(): array
    {
        return self::classi((string) self::opzioni()->get('classe_pagine', ''));
    }

    /**
     * I tipi di file ammessi per gli allegati caricati dal sito.
     *
     * @return  string[]
     */
    public static function estensioniAllegati(): array
    {
        $scelte  = self::estensioni((string) self::opzioni()->get('estensioni_allegati', ''));
        $ammesse = array_values(array_diff($scelte, self::ESTENSIONI_VIETATE));

        return $ammesse ?: self::ESTENSIONI_ALLEGATO;
    }

    /**
     * La cartella delle immagini del sito, a partire dalla radice: di norma «images».
     *
     * E' quella scelta nelle opzioni dei Media di Joomla. Il selettore dei file
     * dell'amministrazione parte da li', quindi da li' partono anche le cartelle delle
     * circolari: i file caricati dal sito e quelli scelti dall'amministrazione stanno
     * nello stesso posto.
     */
    public static function cartellaImmagini(): string
    {
        $scelta = (string) ComponentHelper::getParams('com_media')->get('image_path', self::CARTELLA_IMMAGINI);
        $scelta = trim(AllegatiHelper::percorsoPulito($scelta), '/');

        return $scelta !== '' ? $scelta : self::CARTELLA_IMMAGINI;
    }

    /**
     * Una cartella scritta a mano, ripulita; stringa vuota se non e' accettabile.
     *
     * Il risultato e' un percorso dentro la cartella delle immagini («circolari/2026»),
     * fatto solo di lettere, cifre, trattino e trattino basso: niente punti, quindi niente
     * risalite con «..» e niente cartelle nascoste.
     */
    public static function cartella(string $testo): string
    {
        $testo    = trim(str_replace('\\', '/', trim($testo)), '/');
        $immagini = self::cartellaImmagini();

        // Chi scrive il percorso per intero («images/circolari») intende la stessa cosa.
        if (stripos($testo, $immagini . '/') === 0) {
            $testo = substr($testo, \strlen($immagini) + 1);
        }

        if (\strlen($testo) > 100 || !preg_match('#^[A-Za-z0-9_-]+(/[A-Za-z0-9_-]+){0,5}$#', $testo)) {
            return '';
        }

        return $testo;
    }

    /**
     * La cartella degli allegati caricati dal sito.
     *
     * @param   boolean  $dalSito  Vero per il percorso a partire dalla radice del sito
     *                             («images/circolari»), falso per quello dentro la cartella
     *                             delle immagini («circolari»), come lo vuole il selettore dei file
     */
    public static function cartellaAllegati(bool $dalSito = true): string
    {
        $cartella = self::cartella((string) self::opzioni()->get('cartella_allegati', '')) ?: self::CARTELLA_ALLEGATI;

        return $dalSito ? self::cartellaImmagini() . '/' . $cartella : $cartella;
    }

    /**
     * La cartella delle immagini di copertina caricate dal sito.
     *
     * @param   boolean  $dalSito  Come per cartellaAllegati()
     */
    public static function cartellaCopertine(bool $dalSito = true): string
    {
        $cartella = self::cartella((string) self::opzioni()->get('cartella_copertine', '')) ?: self::CARTELLA_COPERTINE;

        return $dalSito ? self::cartellaImmagini() . '/' . $cartella : $cartella;
    }

    /**
     * Quanto puo' pesare un file caricato dal sito, in byte; zero se non c'e' un limite noto.
     *
     * E' il piu' basso fra il limite scelto nelle Opzioni e quelli del server: un limite
     * piu' alto di quello del server sarebbe una promessa che il server non mantiene.
     */
    public static function dimensioneMassima(): int
    {
        return self::ilPiuBasso(
            max(0, (int) self::opzioni()->get('dimensione_massima', 0)) * 1024 * 1024,
            self::limiteDelServer()
        );
    }

    /**
     * Quanto puo' pesare un file per il server, in byte; zero se il server non ha limiti.
     */
    public static function limiteDelServer(): int
    {
        return self::ilPiuBasso(
            self::byte((string) \ini_get('upload_max_filesize')),
            self::byte((string) \ini_get('post_max_size'))
        );
    }

    /**
     * Quanto puo' pesare un invio intero (tutti i file insieme), in byte; zero se non c'e'
     * un limite. Oltre questo peso il server scarta l'invio prima ancora di leggerlo.
     */
    public static function invioMassimo(): int
    {
        return self::byte((string) \ini_get('post_max_size'));
    }

    /**
     * L'oggetto dell'avviso via email scelto nelle Opzioni; vuoto se non e' stato scritto.
     */
    public static function oggettoAvviso(): string
    {
        return trim((string) self::opzioni()->get('avviso_oggetto', ''));
    }

    /**
     * Il testo dell'avviso via email scelto nelle Opzioni; vuoto se non e' stato scritto.
     */
    public static function testoAvviso(): string
    {
        return trim((string) self::opzioni()->get('avviso_testo', ''));
    }

    /**
     * La firma dei messaggi scelta nelle Opzioni: prende il posto di {DIRIGENTE} quando il
     * tipo di firma della circolare non ne indica una.
     */
    public static function firmaAvviso(): string
    {
        return trim((string) self::opzioni()->get('avviso_firma', ''));
    }

    /**
     * Quanti messaggi spedisce ogni esecuzione della coda degli avvisi.
     *
     * Con l'intervallo dell'attivita' pianificata decide quanti messaggi partono in un'ora:
     * chi ha un limite dal fornitore di posta lo rispetta abbassando questo numero.
     */
    public static function avvisiPerEsecuzione(): int
    {
        $quanti = (int) self::opzioni()->get('avvisi_per_esecuzione', self::AVVISI_PER_ESECUZIONE);

        return $quanti > 0 ? min($quanti, self::AVVISI_PER_ESECUZIONE_MASSIMO) : self::AVVISI_PER_ESECUZIONE;
    }

    /**
     * Il piu' basso fra i limiti dati, dove zero vuol dire «nessun limite».
     */
    private static function ilPiuBasso(int ...$limiti): int
    {
        $limiti = array_filter($limiti, static fn (int $limite): bool => $limite > 0);

        return $limiti ? (int) min($limiti) : 0;
    }

    /**
     * Una dimensione scritta come nella configurazione di PHP («8M», «512K», «1G») in byte.
     */
    private static function byte(string $valore): int
    {
        if (!preg_match('/^\s*(\d+)\s*([KMG]?)/i', $valore, $pezzi)) {
            return 0;
        }

        $moltiplica = ['' => 1, 'K' => 1024, 'M' => 1024 ** 2, 'G' => 1024 ** 3];

        return (int) $pezzi[1] * $moltiplica[strtoupper($pezzi[2])];
    }
}

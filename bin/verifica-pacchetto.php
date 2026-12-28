<?php
/**
 * Il guardiano del pacchetto. Lo chiama bin/build.sh dopo aver composto il pacchetto e
 * PRIMA di chiudere lo zip: se qualcosa non torna, il pacchetto non si fa.
 *
 * Uso: php bin/verifica-pacchetto.php <radice-del-repository> <cartella-del-pacchetto>
 *
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 *
 * PERCHE' ESISTE
 * Joomla installa solo cio' che un manifest dichiara, e non protesta per il resto. Un file
 * dimenticato nel manifest viaggia nello zip, non arriva mai sul sito e nessuno se ne
 * accorge: in sviluppo il file c'e' per forza, il difetto si vede solo da chi installa.
 * Questo script fa a ogni build le domande che altrimenti si farebbe una scuola.
 *
 * I CONTROLLI
 *   [X] ogni file XML e JSON si legge
 *   [V] la versione e' una sola: uguale nei cinque manifest, con il suo file di
 *       aggiornamento dello schema, e riportata dai file che accompagnano il pacchetto
 *       (server degli aggiornamenti, publiccode.yml, CHANGELOG.md)
 *   [A] c'e' nel sorgente ma non nel pacchetto          -> qualcuno se n'e' dimenticato
 *   [B] un manifest lo promette ma non c'e'              -> l'installazione fallirebbe
 *   [C] c'e' nel pacchetto ma nessun manifest lo installa -> Joomla lo ignora in silenzio
 *   [L] ogni file PHP porta l'avviso di licenza e il blocco contro l'accesso diretto
 *   [I] ogni file di lingua ha il gemello nell'altra lingua, con le stesse chiavi e gli
 *       stessi segnaposto in ogni testo
 */

$radice = rtrim($argv[1] ?? '', '/');
$lavoro = rtrim($argv[2] ?? '', '/');

if (!is_dir($radice . '/src') || !is_dir($lavoro)) {
    fwrite(STDERR, "Uso: php bin/verifica-pacchetto.php <radice-del-repository> <cartella-del-pacchetto>\n");
    exit(2);
}

/** Le lingue dell'interfaccia. Il controllo [I] pretende che siano allineate. */
const LINGUE = ['it-IT', 'en-GB'];

/**
 * In cima al pacchetto stanno cose che nessuna sezione di manifest dichiara e che sono
 * giuste li'. Ogni voce ha il suo motivo.
 */
const AMMESSI_IN_CIMA = [
    // La licenza accompagna lo zip: chi lo riceve deve poter leggere le condizioni anche
    // senza installarlo. Sul sito arriva la copia che sta nel componente.
    'LICENSE.txt',
];

$errori = [];

/** @return string[] percorsi relativi di tutti i file sotto $cartella */
function elencoFile(string $cartella): array
{
    $trovati = [];
    $giro    = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($cartella, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($giro as $file) {
        if ($file->isFile()) {
            $trovati[] = substr($file->getPathname(), strlen($cartella) + 1);
        }
    }

    sort($trovati);

    return $trovati;
}

/** I glob di bin/non-spedito.txt: li usa anche build.sh per togliere i file. */
function nomiNonSpediti(): array
{
    $nomi = [];

    foreach (file(__DIR__ . '/non-spedito.txt', FILE_IGNORE_NEW_LINES) as $riga) {
        $riga = trim(explode('#', $riga, 2)[0]);

        if ($riga !== '') {
            $nomi[] = $riga;
        }
    }

    return $nomi;
}

function nonSpedito(string $relativo, array $nomi): bool
{
    foreach ($nomi as $glob) {
        foreach (explode('/', $relativo) as $pezzo) {
            if (fnmatch($glob, $pezzo)) {
                return true;
            }
        }
    }

    return false;
}

$filePacchetto = elencoFile($lavoro);

// ─────────────────────────────────────────────────────────────────────────────
// [X] XML e JSON si leggono?
// ─────────────────────────────────────────────────────────────────────────────
libxml_use_internal_errors(true);

foreach ($filePacchetto as $relativo) {
    $pieno = $lavoro . '/' . $relativo;

    if (str_ends_with($relativo, '.xml')) {
        libxml_clear_errors();

        if (simplexml_load_file($pieno) === false) {
            $primo    = libxml_get_errors()[0] ?? null;
            $dove     = $primo ? ' (riga ' . $primo->line . ': ' . trim($primo->message) . ')' : '';
            $errori[] = "[X] XML non valido: {$relativo}{$dove}";
        }
    }

    if (str_ends_with($relativo, '.json')) {
        json_decode((string) file_get_contents($pieno));

        if (json_last_error() !== JSON_ERROR_NONE) {
            $errori[] = "[X] JSON non valido: {$relativo} (" . json_last_error_msg() . ')';
        }
    }
}

// ─────────────────────────────────────────────────────────────────────────────
// [A] C'e' nel sorgente ma non nel pacchetto?
//
// Il pacchetto e' una copia di src/, quindi oggi questo controllo non puo' che passare.
// Resta perche' costa niente e perche' il giorno in cui il build fara' qualcosa di piu' di
// una copia (una dipendenza, un file generato) sara' l'unico a dire cosa si e' perso.
// ─────────────────────────────────────────────────────────────────────────────
$nonSpediti   = nomiNonSpediti();
$nelPacchetto = array_flip($filePacchetto);
$contati      = 0;

foreach (elencoFile($radice . '/src') as $relativo) {
    if (nonSpedito($relativo, $nonSpediti)) {
        continue;
    }

    $contati++;

    if (!isset($nelPacchetto[$relativo])) {
        $errori[] = "[A] nel sorgente ma NON nel pacchetto: src/{$relativo}";
    } elseif (md5_file($radice . '/src/' . $relativo) !== md5_file($lavoro . '/' . $relativo)) {
        $errori[] = "[A] nel pacchetto c'e' una copia DIVERSA da quella del sorgente: src/{$relativo}";
    }
}

// ─────────────────────────────────────────────────────────────────────────────
// [B] e [C]: i manifest
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Una sezione di manifest (<files>, <media>, <languages>): controlla che ogni voce esista
 * [B] e restituisce la base e i nomi di primo livello che dichiara (servono al [C]).
 *
 * @param string $radiceEstensione  cartella dell'estensione, relativa al pacchetto ('' = cima)
 *
 * @return array{0: string, 1: string[]}|null  base relativa al pacchetto, nomi dichiarati
 */
function sezione(?SimpleXMLElement $sezione, string $radiceEstensione, string $lavoro, string $etichetta, array &$errori): ?array
{
    if ($sezione === null || $sezione->getName() === '') {
        return null;
    }

    $cartella = trim((string) ($sezione['folder'] ?? ''), '/');
    $base     = trim($radiceEstensione . '/' . $cartella, '/');
    $nomi     = [];

    foreach ($sezione->children() as $voce) {
        $nome = trim((string) $voce);

        if ($nome === '') {
            continue;
        }

        $percorso = rtrim($lavoro . '/' . $base, '/') . '/' . $nome;

        if (!file_exists($percorso)) {
            $errori[] = "[B] {$etichetta} dichiara «{$nome}» ma nel pacchetto non c'e'";
        } elseif (($voce->getName() === 'folder') !== is_dir($percorso)) {
            // Joomla installa lo stesso. Ma JED Checker, lo strumento con cui la vetrina delle
            // estensioni Joomla guarda un pacchetto prima di accettarlo, lo segna come errore:
            // una cartella si dichiara con <folder>, un file con le altre voci.
            $errori[] = "[B] {$etichetta} dichiara «{$nome}» con <{$voce->getName()}>, ma e' "
                . (is_dir($percorso) ? 'una cartella: va dichiarata con <folder>' : 'un file: <folder> e\' per le cartelle');
        }

        // <language tag="it-IT">it-IT/pkg_circolari.sys.ini</language>: sotto la base, il
        // nome di primo livello e' "it-IT".
        $nomi[] = explode('/', $nome)[0];
    }

    return [$base, $nomi];
}

/** Il manifest di un'estensione: il file XML in cima alla cartella con radice <extension>. */
function manifestDi(string $cartella): ?string
{
    foreach (glob($cartella . '/*.xml') ?: [] as $file) {
        $xml = @simplexml_load_file($file);

        if ($xml !== false && $xml->getName() === 'extension') {
            return $file;
        }
    }

    return null;
}

/**
 * [C] Sotto ogni base, tutto cio' che sta al primo livello deve essere dichiarato da
 * qualcuno. Si guarda solo il primo livello: e' li' che si dichiara ed e' li' che si
 * dimentica; una cartella dichiarata Joomla se la porta dietro intera.
 *
 * @param array<string, string[]> $basi  base relativa al pacchetto => nomi dichiarati
 */
function controllaIgnorati(string $lavoro, array $basi, array &$errori): void
{
    $tutteLeBasi = array_keys($basi);

    foreach ($basi as $base => $dichiarati) {
        $piena = rtrim($lavoro . '/' . $base, '/');

        if (!is_dir($piena)) {
            continue;
        }

        foreach (scandir($piena) as $voce) {
            if ($voce === '.' || $voce === '..' || in_array($voce, $dichiarati, true)) {
                continue;
            }

            $relativo = trim($base . '/' . $voce, '/');

            // Legittimo se e' a sua volta una base, o il contenitore di una base: «admin»
            // sotto com_circolari non lo dichiara nessuno, ma e' la base di <administration>.
            foreach ($tutteLeBasi as $altra) {
                if ($altra === $relativo || str_starts_with($altra, $relativo . '/')) {
                    continue 2;
                }
            }

            $errori[] = "[C] nel pacchetto ma NESSUN manifest lo installa: {$relativo}";
        }
    }
}

$basi     = [];
$versioni = [];

$aggiungi = static function (?array $esito) use (&$basi): void {
    if ($esito !== null) {
        [$base, $nomi] = $esito;
        $basi[$base]   = array_merge($basi[$base] ?? [], $nomi);
    }
};

$pacchetto = @simplexml_load_file($lavoro . '/pkg_circolari.xml');

if ($pacchetto === false || (string) $pacchetto['type'] !== 'package') {
    $errori[] = '[B] il manifest del pacchetto (pkg_circolari.xml) non si legge o non e\' di tipo package';
} else {
    $versioni['pkg_circolari.xml'] = trim((string) $pacchetto->version);

    $basi[''] = array_merge(['pkg_circolari.xml'], AMMESSI_IN_CIMA);

    $script = trim((string) $pacchetto->scriptfile);

    if ($script !== '') {
        $basi[''][] = $script;

        if (!is_file($lavoro . '/' . $script)) {
            $errori[] = "[B] il pacchetto dichiara lo script «{$script}» ma non c'e'";
        }
    }

    $aggiungi(sezione($pacchetto->files, '', $lavoro, 'il pacchetto', $errori));
    $aggiungi(sezione($pacchetto->languages, '', $lavoro, 'il pacchetto (lingue)', $errori));

    // Le estensioni stanno nella cartella che <files folder="..."> indica.
    $contenitore = trim((string) ($pacchetto->files['folder'] ?? ''), '/');

    foreach ($pacchetto->files->children() as $voce) {
        $cartella = trim($contenitore . '/' . trim((string) $voce), '/');
        $tipo     = (string) $voce['type'];

        if ($cartella === '' || !is_dir($lavoro . '/' . $cartella)) {
            continue;
        }

        $fileManifest = manifestDi($lavoro . '/' . $cartella);

        if ($fileManifest === null) {
            $errori[] = "[B] {$cartella} non ha un manifest in cima alla cartella";
            continue;
        }

        $nomeManifest = basename($fileManifest);
        $manifest     = simplexml_load_file($fileManifest);

        $versioni[$cartella . '/' . $nomeManifest] = trim((string) $manifest->version);

        if ((string) $manifest['type'] !== $tipo) {
            $errori[] = "[B] il pacchetto dichiara {$cartella} come «{$tipo}» ma il suo manifest dice «{$manifest['type']}»";
        }

        // Il manifest e' l'estensione stessa: Joomla lo copia comunque.
        $basi[$cartella] = array_merge($basi[$cartella] ?? [], [$nomeManifest]);

        $scriptFiglio = trim((string) $manifest->scriptfile);

        if ($scriptFiglio !== '') {
            $basi[$cartella][] = $scriptFiglio;

            if (!is_file($lavoro . '/' . $cartella . '/' . $scriptFiglio)) {
                $errori[] = "[B] {$cartella} dichiara lo script «{$scriptFiglio}» ma non c'e'";
            }
        }

        $aggiungi(sezione($manifest->files, $cartella, $lavoro, $cartella, $errori));
        $aggiungi(sezione($manifest->media, $cartella, $lavoro, $cartella . ' (media)', $errori));
        $aggiungi(sezione($manifest->languages, $cartella, $lavoro, $cartella . ' (lingue)', $errori));

        if ($tipo === 'component') {
            $amministrazione = sezione($manifest->administration->files, $cartella, $lavoro, $cartella . ' (amministrazione)', $errori);
            $aggiungi($amministrazione);
            $aggiungi(sezione($manifest->administration->languages, $cartella, $lavoro, $cartella . ' (lingue amministrazione)', $errori));

            // I file SQL si cercano dove saranno dopo l'installazione: nella cartella di
            // amministrazione del componente.
            $baseSql = rtrim($lavoro . '/' . ($amministrazione[0] ?? $cartella), '/');

            foreach (['install', 'uninstall'] as $momento) {
                foreach ($manifest->{$momento}->sql->file ?? [] as $fileSql) {
                    if (!is_file($baseSql . '/' . trim((string) $fileSql))) {
                        $errori[] = "[B] {$cartella} dichiara il file SQL «{$fileSql}» ({$momento}) ma non c'e'";
                    }
                }
            }

            foreach ($manifest->update->schemas->schemapath ?? [] as $percorsoSchemi) {
                $cartellaSchemi = $baseSql . '/' . trim((string) $percorsoSchemi);

                if (!is_dir($cartellaSchemi)) {
                    $errori[] = "[B] {$cartella} dichiara la cartella degli aggiornamenti «{$percorsoSchemi}» ma non c'e'";
                    continue;
                }

                // Una versione, un file: Joomla prende come versione dello schema il nome
                // dell'ultimo file di questa cartella.
                $versione = trim((string) $manifest->version);

                if (!is_file($cartellaSchemi . '/' . $versione . '.sql')) {
                    $errori[] = "[V] manca il file di aggiornamento dello schema per la versione {$versione}: {$percorsoSchemi}/{$versione}.sql";
                }
            }
        }

        // Joomla ricava il nome di un modulo o di un plugin dall'attributo sulla voce che
        // lo avvia: senza, l'installazione si ferma con un errore poco chiaro.
        if ($tipo === 'module' || $tipo === 'plugin') {
            $attributo = $tipo === 'module' ? 'module' : 'plugin';
            $marcati   = 0;

            foreach ($manifest->files->children() as $figlio) {
                if ((string) $figlio[$attributo] !== '') {
                    $marcati++;
                }
            }

            if ($marcati !== 1) {
                $errori[] = "[B] {$cartella}: nel manifest serve una sola voce con l'attributo {$attributo}=\"…\" (trovate: {$marcati})";
            }
        }
    }

    controllaIgnorati($lavoro, $basi, $errori);
}

// ─────────────────────────────────────────────────────────────────────────────
// [V] Una versione sola
// ─────────────────────────────────────────────────────────────────────────────
if (count(array_unique($versioni)) > 1) {
    $elenco = [];

    foreach ($versioni as $file => $versione) {
        $elenco[] = "{$file} = " . ($versione === '' ? '(vuota)' : $versione);
    }

    $errori[] = '[V] i manifest non hanno la stessa versione: ' . implode(', ', $elenco);
}

// ─────────────────────────────────────────────────────────────────────────────
// [V] La stessa versione nei file che accompagnano il pacchetto
//
// Il numero di versione sta anche in tre file che non viaggiano nello zip: il server degli
// aggiornamenti, la scheda per il catalogo del software e l'elenco delle novita'. Se uno
// resta indietro non si rompe niente e nessuno se ne accorge: Joomla non propone
// l'aggiornamento, il catalogo mostra la versione di prima. Ognuno si controlla se c'e'.
// ─────────────────────────────────────────────────────────────────────────────
$versione = (string) (reset($versioni) ?: '');

if ($versione !== '' && count(array_unique($versioni)) === 1) {
    $scritta = preg_quote($versione, '~');
    $accanto = [
        // file => [che cosa deve contenere, come lo si dice a chi legge l'errore]
        'updateserver/pkg_circolari.xml' => [
            '~<version>' . $scritta . '</version>~',
            "un blocco <update> con <version>{$versione}</version>",
        ],
        'publiccode.yml' => [
            '~^softwareVersion:\s*["\']?' . $scritta . '["\']?\s*$~m',
            "la riga softwareVersion: \"{$versione}\"",
        ],
        'CHANGELOG.md' => [
            '~^## ' . $scritta . '(?![0-9.])~m',
            "un titolo «## {$versione}»",
        ],
    ];

    foreach ($accanto as $file => [$modello, $atteso]) {
        $percorso = $radice . '/' . $file;

        if (is_file($percorso) && !preg_match($modello, (string) file_get_contents($percorso))) {
            $errori[] = "[V] {$file} non parla della versione {$versione}: manca {$atteso}";
        }
    }

    $aggiornamenti = $radice . '/updateserver/pkg_circolari.xml';

    if (is_file($aggiornamenti) && !str_contains((string) file_get_contents($aggiornamenti), "/pkg_circolari-{$versione}.zip")) {
        $errori[] = "[V] updateserver/pkg_circolari.xml non indica il file pkg_circolari-{$versione}.zip";
    }
}

// ─────────────────────────────────────────────────────────────────────────────
// [L] Licenza e accesso diretto in ogni file PHP
//
// La vetrina delle estensioni Joomla respinge un pacchetto anche per un solo file PHP senza
// l'avviso di licenza. E un file PHP raggiungibile dal browser senza il blocco _JEXEC e'
// codice che gira fuori da Joomla, senza i suoi controlli.
// ─────────────────────────────────────────────────────────────────────────────
foreach ($filePacchetto as $relativo) {
    if (!str_ends_with($relativo, '.php')) {
        continue;
    }

    $testo = (string) file_get_contents($lavoro . '/' . $relativo);
    $testa = substr($testo, 0, 1500);

    if (!str_contains($testa, 'GNU General Public License') || !str_contains($testa, 'SPDX-License-Identifier: GPL-2.0-or-later')) {
        $errori[] = "[L] manca l'avviso di licenza in testa al file: {$relativo}";
    }

    if (!preg_match('/^\s*\\\\?defined\(\s*\'_JEXEC\'\s*\)\s+or\s+die\s*;/m', $testo)) {
        $errori[] = "[L] manca il blocco contro l'accesso diretto (defined('_JEXEC') or die;): {$relativo}";
    }
}

// ─────────────────────────────────────────────────────────────────────────────
// [I] Le lingue sono allineate?
// ─────────────────────────────────────────────────────────────────────────────

/**
 * I segnaposto di un testo (%s, %d, %1\$s...), in ordine alfabetico.
 *
 * Se una lingua ne ha piu' dell'altra, la pagina che usa quel testo si rompe in una lingua
 * sola: PHP si ferma quando un testo chiede piu' valori di quanti gliene vengono passati.
 */
function segnapostoDi(string $testo): string
{
    preg_match_all('/%(?:\d+\$)?[bcdeEfFgGosuxX]/', str_replace('%%', '', $testo), $trovati);
    $trovati = $trovati[0];
    sort($trovati);

    return implode(' ', $trovati);
}

/**
 * @param  array<string, string>  $segnaposto  Riempito qui: chiave => segnaposto del testo
 *
 * @return array<string, int>|null  chiave => riga; null se il file ha righe non valide
 */
function chiaviDi(string $file, string $relativo, array &$errori, array &$segnaposto = []): ?array
{
    $chiavi = [];
    $valido = true;

    foreach (file($file, FILE_IGNORE_NEW_LINES) as $numero => $riga) {
        $riga = trim($riga);

        if ($riga === '' || $riga[0] === ';') {
            continue;
        }

        // CHIAVE="testo": dentro il testo le virgolette doppie vanno scritte \".
        if (!preg_match('/^([A-Z0-9_]+)="((?:[^"\\\\]|\\\\.)*)"$/', $riga, $pezzi)) {
            $errori[] = "[I] riga non valida in {$relativo}, riga " . ($numero + 1);
            $valido   = false;
            continue;
        }

        if (isset($chiavi[$pezzi[1]])) {
            $errori[] = "[I] chiave ripetuta in {$relativo}: {$pezzi[1]} (righe {$chiavi[$pezzi[1]]} e " . ($numero + 1) . ')';
        }

        $chiavi[$pezzi[1]]     = $numero + 1;
        $segnaposto[$pezzi[1]] = segnapostoDi($pezzi[2]);
    }

    return $valido ? $chiavi : null;
}

$fileDiLingua = [];

foreach ($filePacchetto as $relativo) {
    if (preg_match('#^(.*/)?language/([a-z]{2}-[A-Z]{2})/([^/]+\.ini)$#', $relativo, $pezzi)) {
        $fileDiLingua[$pezzi[1] . 'language/*/' . $pezzi[3]][$pezzi[2]] = $relativo;
    }
}

foreach ($fileDiLingua as $schema => $perLingua) {
    $chiavi     = [];
    $segnaposto = [];

    foreach (LINGUE as $lingua) {
        if (!isset($perLingua[$lingua])) {
            $errori[] = "[I] manca il file di lingua {$lingua}: " . str_replace('*', $lingua, $schema);
            continue;
        }

        $segnaposto[$lingua] = [];
        $lette               = chiaviDi($lavoro . '/' . $perLingua[$lingua], $perLingua[$lingua], $errori, $segnaposto[$lingua]);

        if ($lette !== null) {
            $chiavi[$lingua] = $lette;
        }
    }

    if (count($chiavi) === count(LINGUE)) {
        [$prima, $seconda] = LINGUE;

        foreach (array_diff_key($chiavi[$prima], $chiavi[$seconda]) as $chiave => $riga) {
            $errori[] = "[I] {$chiave} c'e' in {$prima} ma non in {$seconda}: " . str_replace('*', $seconda, $schema);
        }

        foreach (array_diff_key($chiavi[$seconda], $chiavi[$prima]) as $chiave => $riga) {
            $errori[] = "[I] {$chiave} c'e' in {$seconda} ma non in {$prima}: " . str_replace('*', $prima, $schema);
        }

        // Stessi segnaposto nelle due lingue. Le forme del plurale (_0, _1...) possono
        // legittimamente fare a meno del numero («Un elemento» accanto a «%d elementi»).
        foreach (array_intersect_key($chiavi[$prima], $chiavi[$seconda]) as $chiave => $riga) {
            if (preg_match('/_(?:\d+|ONE|MORE|OTHER)$/', $chiave)) {
                continue;
            }

            if ($segnaposto[$prima][$chiave] !== $segnaposto[$seconda][$chiave]) {
                $errori[] = "[I] {$chiave} ha segnaposto diversi nelle due lingue ({$prima}: «{$segnaposto[$prima][$chiave]}», "
                    . "{$seconda}: «{$segnaposto[$seconda][$chiave]}»): " . str_replace('*', $prima, $schema);
            }
        }
    }

    foreach (array_diff(array_keys($perLingua), LINGUE) as $inPiu) {
        $errori[] = "[I] file di lingua in una lingua non prevista ({$inPiu}): {$perLingua[$inPiu]}";
    }
}

// ─────────────────────────────────────────────────────────────────────────────
if ($errori) {
    fwrite(STDERR, "\nIl pacchetto NON e' a posto:\n\n");

    foreach ($errori as $errore) {
        fwrite(STDERR, "  ✗ {$errore}\n");
    }

    fwrite(STDERR, "\n  [A] Esiste nel sorgente ma non e' finito nel pacchetto: o il build deve copiarlo,\n"
        . "      o va aggiunto a bin/non-spedito.txt, con il motivo.\n"
        . "  [B] Un manifest promette un file che non c'e': l'installazione fallirebbe, o\n"
        . "      installerebbe un'estensione monca.\n"
        . "  [C] E' nel pacchetto ma nessun manifest lo dichiara, quindi Joomla NON lo installa:\n"
        . "      viaggia nello zip e non arriva mai sul sito. Va dichiarato nel manifest.\n"
        . "  [V] La versione si scrive nei cinque manifest e deve essere la stessa; ogni\n"
        . "      versione ha il suo file in sql/updates/mysql/, anche se lo schema non cambia.\n"
        . "      La riportano anche updateserver/pkg_circolari.xml, publiccode.yml e CHANGELOG.md.\n"
        . "  [L] Ogni file PHP comincia con l'avviso di licenza e blocca l'accesso diretto.\n"
        . "  [I] Italiano e inglese hanno gli stessi file, le stesse chiavi e, in ogni testo, gli\n"
        . "      stessi segnaposto (%s, %d...).\n\n");

    exit(1);
}

echo "  {$contati} file del sorgente, tutti spediti; i manifest li installano tutti\n";
echo '  versione ' . (reset($versioni) ?: '?') . ' in ' . count($versioni) . " manifest; licenza e lingue a posto\n";
exit(0);

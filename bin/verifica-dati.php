<?php
/**
 * Il guardiano dei dati. Controlla che nel repository non ci sia niente che appartiene a
 * un sito vero: indirizzi email, domini, percorsi di un template, prefissi di tabella,
 * avanzi di altri progetti.
 *
 * Uso: php bin/verifica-dati.php <radice-del-repository> [<elenco-riservato>]
 *
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 *
 * PERCHE' ESISTE
 * Questo codice e' nato sul sito di una scuola, e un repository pubblico non si ripulisce:
 * quello che ci entra una volta resta nella sua storia. Rileggere a occhio a ogni modifica
 * non regge, quindi lo fa il build, ogni volta.
 *
 * DUE LIVELLI
 *  1. REGOLE GENERALI, scritte qui sotto: riconoscono la FORMA di un dato (un indirizzo
 *     email che non e' fra quelli ammessi, un dominio di scuola, un indirizzo IP). Non
 *     nominano nessuno, quindi possono stare in un repository pubblico.
 *  2. ELENCO RISERVATO: le stringhe esatte da non far entrare (nomi, domini, prefissi).
 *     Sta in un file FUORI dal repository, perche' scriverle qui vorrebbe dire pubblicarle.
 *     Chi non ha il file (chi contribuisce dall'esterno, la CI) fa solo il primo livello;
 *     chi rilascia deve averlo.
 *
 * FORMATO DELL'ELENCO RISERVATO
 * Una stringa per riga; righe vuote e righe che cominciano con # sono ignorate. Si cerca
 * senza distinguere maiuscole e minuscole, nel testo dei file e nei loro nomi. Quando una
 * stringa viene trovata questo script NON la stampa: dice solo a quale riga dell'elenco
 * corrisponde.
 */

$radice   = rtrim($argv[1] ?? '', '/');
$riservato = $argv[2] ?? '';

if (!is_dir($radice . '/src')) {
    fwrite(STDERR, "Uso: php bin/verifica-dati.php <radice-del-repository> [<elenco-riservato>]\n");
    exit(2);
}

/** Cartelle che non si guardano: non sono il progetto, e non vengono pubblicate. */
const CARTELLE_ESCLUSE = ['.git', 'build', 'dist', 'node_modules', '.ddev', '.idea', '.vscode'];

/**
 * Indirizzi email ammessi. Ogni altro indirizzo e' un errore.
 *  - l'indirizzo dell'autore, lo stesso gia' pubblico nei manifest;
 *  - i domini riservati agli esempi (RFC 2606), da usare in prove e documentazione.
 */
const EMAIL_AMMESSE        = ['eddy.prosperi@protocollicreativi.it'];
const DOMINI_EMAIL_AMMESSI = ['example.com', 'example.org', 'example.net'];

/**
 * Siti che si possono citare in un indirizzo. Ogni altro sito e' un errore: se serve
 * davvero, si aggiunge qui con il motivo.
 */
const SITI_AMMESSI = [
    'github.com',                 // il repository, le release, le segnalazioni
    'api.github.com',             // elenco delle versioni di Joomla (ambienti di prova)
    'raw.githubusercontent.com',  // il server degli aggiornamenti
    'www.gnu.org', 'gnu.org',     // il testo della licenza
    'www.fsf.org', 'fsf.org',
    'spdx.org',                   // gli identificativi di licenza
    'www.joomla.org', 'joomla.org', 'docs.joomla.org', 'manual.joomla.org',
    'developer.joomla.org', 'extensions.joomla.org', 'downloads.joomla.org',
    'www.w3.org',                 // spazi dei nomi XML e SVG
    'developers.italia.it', 'docs.italia.it', 'yml.publiccode.tools',
    'publiccodeyml.github.io',    // lo standard publiccode.yml, nel suo sito nuovo
    'ddev.com',                   // lo strumento degli ambienti di prova
    'protocollicreativi.it', 'www.protocollicreativi.it',  // chi mantiene il progetto
    'example.com', 'www.example.com', 'example.org', 'example.net',
];

/** Suffissi di sito ammessi: gli ambienti di prova locali. */
const SUFFISSI_SITO_AMMESSI = ['.ddev.site'];

/** Nomi che possono precedere «_circolari»: sono i nomi delle estensioni, non prefissi di tabella. */
const PREFISSI_AMMESSI = ['com', 'mod', 'pkg'];

/** Template di Joomla che si possono nominare in un percorso. */
const TEMPLATE_AMMESSI = ['cassiopeia', 'atum', 'system'];

const IP_AMMESSI = ['127.0.0.1', '0.0.0.0'];

/**
 * Avanzi del generatore con cui il componente era nato e di altri progetti da cui erano
 * stati copiati dei pezzi. Non sono dati di nessuno: sono sporcizia, e in un prodotto
 * pubblico non devono comparire.
 */
const RESIDUI = [
    'component-creator',
    'component creator',
    'com_anand',
    'com_highlights',
    'mod_highlights',
    '\\highlights\\',
    'super user <',
    'cvs: ',
];

/**
 * File esentati da UNA regola, con il motivo. Un'esenzione non e' un permesso generale:
 * vale per quella regola e basta.
 */
const ESENZIONI = [
    // Questo file elenca gli avanzi per poterli riconoscere.
    'bin/verifica-dati.php' => ['residuo'],
    // Il testo della licenza cita l'indirizzo postale e il sito della Free Software Foundation.
    'LICENSE.txt'                                  => ['sito'],
    'src/LICENSE.txt'                              => ['sito'],
    'src/packages/com_circolari/admin/LICENSE.txt' => ['sito'],
];

/** @return string[] percorsi relativi di tutti i file del progetto */
function fileDelProgetto(string $radice): array
{
    $trovati = [];
    $filtro  = new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($radice, FilesystemIterator::SKIP_DOTS),
        static fn (SplFileInfo $voce): bool => !($voce->isDir() && in_array($voce->getFilename(), CARTELLE_ESCLUSE, true))
    );

    foreach (new RecursiveIteratorIterator($filtro) as $file) {
        if ($file->isFile()) {
            $trovati[] = substr($file->getPathname(), strlen($radice) + 1);
        }
    }

    sort($trovati);

    return $trovati;
}

/**
 * Le regole generali, applicate a una riga di testo.
 *
 * @return array<int, array{0: string, 1: string}>  coppie [regola, spiegazione]
 */
function regoleGenerali(string $riga): array
{
    $trovati = [];

    // Indirizzi email.
    if (preg_match_all('/[A-Za-z0-9._%+-]+@([A-Za-z0-9-]+(?:\.[A-Za-z0-9-]+)+)/', $riga, $pezzi, PREG_SET_ORDER)) {
        foreach ($pezzi as $pezzo) {
            $indirizzo = strtolower($pezzo[0]);

            if (!in_array($indirizzo, EMAIL_AMMESSE, true) && !in_array(strtolower($pezzo[1]), DOMINI_EMAIL_AMMESSI, true)) {
                $trovati[] = ['email', 'indirizzo email non ammesso: ' . $pezzo[0]];
            }
        }
    }

    // Siti negli indirizzi.
    if (preg_match_all('#https?://([A-Za-z0-9.-]+)#i', $riga, $pezzi, PREG_SET_ORDER)) {
        foreach ($pezzi as $pezzo) {
            $sito   = rtrim(strtolower($pezzo[1]), '.');
            $ammesso = in_array($sito, SITI_AMMESSI, true);

            foreach (SUFFISSI_SITO_AMMESSI as $suffisso) {
                $ammesso = $ammesso || str_ends_with($sito, $suffisso);
            }

            if (!$ammesso) {
                $trovati[] = ['sito', 'sito non ammesso in un indirizzo: ' . $sito];
            }
        }
    }

    // Domini di scuole ed enti pubblici italiani, anche scritti senza http.
    if (preg_match_all('/(?<![A-Za-z0-9.-])[a-z0-9-]+(?:\.[a-z0-9-]+)*\.(?:edu|gov)\.it\b/i', $riga, $pezzi)) {
        foreach ($pezzi[0] as $dominio) {
            $trovati[] = ['dominio', 'dominio di una scuola o di un ente: ' . $dominio];
        }
    }

    // Tabelle scritte con un prefisso vero invece di #__.
    if (preg_match_all('/(?<![A-Za-z0-9_#])([a-z0-9]+)_circolari\b/', $riga, $pezzi)) {
        foreach ($pezzi[1] as $prefisso) {
            if (!in_array($prefisso, PREFISSI_AMMESSI, true)) {
                $trovati[] = ['prefisso', 'nome di tabella con un prefisso scritto a mano: ' . $prefisso . '_circolari (si scrive #__circolari)'];
            }
        }
    }

    // Percorsi dentro un template preciso.
    if (preg_match_all('#templates/(?:site/|administrator/)?([A-Za-z0-9_-]+)#', $riga, $pezzi)) {
        foreach ($pezzi[1] as $template) {
            if (!in_array(strtolower($template), TEMPLATE_AMMESSI, true)) {
                $trovati[] = ['template', 'percorso dentro un template preciso: ' . $template];
            }
        }
    }

    // Indirizzi IP.
    if (preg_match_all('/(?<![\d.])(\d{1,3})\.(\d{1,3})\.(\d{1,3})\.(\d{1,3})(?![\d.])/', $riga, $pezzi, PREG_SET_ORDER)) {
        foreach ($pezzi as $pezzo) {
            if (max($pezzo[1], $pezzo[2], $pezzo[3], $pezzo[4]) <= 255 && !in_array($pezzo[0], IP_AMMESSI, true)) {
                $trovati[] = ['ip', 'indirizzo IP: ' . $pezzo[0]];
            }
        }
    }

    // Avanzi di altri progetti.
    $minuscola = strtolower($riga);

    foreach (RESIDUI as $residuo) {
        if (str_contains($minuscola, $residuo)) {
            $trovati[] = ['residuo', 'avanzo del generatore o di un altro progetto: «' . trim($residuo) . '»'];
        }
    }

    return $trovati;
}

// ─────────────────────────────────────────────────────────────────────────────
// L'elenco riservato
// ─────────────────────────────────────────────────────────────────────────────
$riservate = [];

if ($riservato !== '' && is_file($riservato)) {
    foreach (file($riservato, FILE_IGNORE_NEW_LINES) as $numero => $riga) {
        $riga = trim($riga);

        if ($riga === '' || $riga[0] === '#') {
            continue;
        }

        // Una stringa di due o tre lettere combacia con mezza lingua italiana: sarebbe un
        // controllo che sbaglia sempre, cioe' un controllo che si impara a ignorare.
        if (mb_strlen($riga) < 4) {
            fwrite(STDERR, '  ⚠ elenco riservato, riga ' . ($numero + 1) . ": troppo corta (meno di 4 caratteri), ignorata\n");
            continue;
        }

        $riservate[$numero + 1] = mb_strtolower($riga);
    }
}

// ─────────────────────────────────────────────────────────────────────────────
// Il giro
// ─────────────────────────────────────────────────────────────────────────────
$errori  = [];
$contati = 0;

foreach (fileDelProgetto($radice) as $relativo) {
    $contati++;
    $esenti = ESENZIONI[$relativo] ?? [];

    // Il nome del file: un allegato o un'immagine con il nome di una scuola e' un dato
    // anche se dentro non c'e' scritto niente.
    $nomeMinuscolo = mb_strtolower($relativo);

    foreach ($riservate as $numero => $stringa) {
        if (str_contains($nomeMinuscolo, $stringa)) {
            $errori[] = "{$relativo}: [riservato] il NOME del file contiene la voce n. {$numero} dell'elenco riservato";
        }
    }

    $contenuto = (string) file_get_contents($radice . '/' . $relativo);

    // I file binari (immagini, font) si controllano solo per nome.
    if (str_contains(substr($contenuto, 0, 8000), "\0")) {
        continue;
    }

    foreach (preg_split('/\R/', $contenuto) as $indice => $riga) {
        $numeroRiga = $indice + 1;

        foreach (regoleGenerali($riga) as [$regola, $spiegazione]) {
            if (!in_array($regola, $esenti, true)) {
                $errori[] = "{$relativo}:{$numeroRiga}: [{$regola}] {$spiegazione}";
            }
        }

        if ($riservate) {
            $minuscola = mb_strtolower($riga);

            foreach ($riservate as $numero => $stringa) {
                if (str_contains($minuscola, $stringa)) {
                    $errori[] = "{$relativo}:{$numeroRiga}: [riservato] contiene la voce n. {$numero} dell'elenco riservato";
                }
            }
        }
    }
}

if ($errori) {
    fwrite(STDERR, "\nNel repository ci sono dati che non devono esserci:\n\n");

    foreach ($errori as $errore) {
        fwrite(STDERR, "  ✗ {$errore}\n");
    }

    fwrite(STDERR, "\n  Si toglie il dato, non la regola. Se una regola generale sbaglia (un sito che\n"
        . "  serve davvero, un indirizzo di esempio), si aggiunge l'eccezione in testa a\n"
        . "  bin/verifica-dati.php, con il motivo scritto accanto.\n\n");

    exit(1);
}

echo "  {$contati} file controllati: nessun dato di un sito vero";
echo $riservate ? ' (regole generali ed elenco riservato di ' . count($riservate) . " voci)\n" : " (solo regole generali)\n";
exit(0);

<?php

/**
 * @package    Com_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace Pcrt\Component\Circolari\Site\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\Filesystem\Exception\FilesystemException;
use Joomla\Filesystem\File;
use Joomla\Input\Input;
use Pcrt\Component\Circolari\Administrator\Helper\OpzioniHelper;
use Pcrt\Component\Circolari\Site\Helper\FileHelper;

/**
 * I file caricati dal modulo del sito: la copertina e gli allegati.
 *
 * Il lavoro e' in due tempi. prepara() legge il modulo, controlla OGNI file e decide dove
 * andra', senza scrivere nulla: se anche un solo file non va bene, sul disco non resta
 * niente. esegui() sposta i file, e si chiama solo quando il resto del modulo e' valido.
 *
 * Chi compila non indica mai un percorso: un allegato gia' presente si riconosce dal suo
 * numero, e il percorso si legge dal database. Cosi' dal modulo non si puo' far puntare
 * una circolare a un file qualunque del sito.
 *
 * Tipi di file ammessi, peso massimo e cartelle vengono dalle Opzioni del componente
 * (vedi OpzioniHelper, che le controlla prima di darle).
 */
final class Caricamenti
{
    /**
     * I file da spostare: «da» e' il file temporaneo, «a» il percorso completo di arrivo.
     *
     * @var array<int, array{da: string, a: string}>
     */
    private array $daSpostare = [];

    /**
     * I file che questa richiesta ha gia' portato nella loro cartella (percorso completo).
     *
     * @var string[]
     */
    private array $spostati = [];

    /**
     * Legge copertina e allegati dal modulo e stabilisce il risultato, senza scrivere nulla.
     *
     * @param   Input   $input             La richiesta
     * @param   string  $copertinaAttuale  La copertina che la circolare ha gia', o vuoto
     * @param   array   $allegatiAttuali   Gli allegati che la circolare ha gia' (id, path, title)
     *
     * @return  array{image: string, attachments: array<int, array{path: string, title: string}>}
     *
     * @throws  \RuntimeException  Se un file non e' ammesso o non e' arrivato intero
     */
    public function prepara(Input $input, string $copertinaAttuale, array $allegatiAttuali): array
    {
        $this->daSpostare = [];

        // Copertina: resta quella che c'e', a meno che si chieda di toglierla o se ne carichi un'altra.
        $copertina = $copertinaAttuale;

        if ($input->post->getInt('copertina_togli', 0) === 1) {
            $copertina = '';
        }

        // I file si leggono «raw»: senza, Joomla scarta in silenzio quelli che giudica
        // pericolosi, e il modulo salverebbe la circolare senza il file dicendo che e' andato
        // tutto bene. Qui invece ogni file passa da accoda(), che fa lo stesso controllo e
        // dice quale file e' stato rifiutato.
        $nuova = $input->files->get('copertina', null, 'raw');

        if (self::arrivato($nuova)) {
            $copertina = $this->accoda($nuova, OpzioniHelper::ESTENSIONI_COPERTINA, OpzioniHelper::cartellaCopertine(), 'COM_CIRCOLARI_ERRORE_TIPO_COPERTINA');
        }

        // Allegati: le righe del modulo, nell'ordine indicato.
        $perNumero = [];

        foreach (array_values($allegatiAttuali) as $posto => $allegato) {
            $perNumero[(int) $allegato['id']] = [
                'path'  => (string) $allegato['path'],
                'title' => (string) ($allegato['title'] ?? ''),
                'posto' => $posto + 1,
            ];
        }

        $righe     = (array) $input->post->get('allegati', [], 'array');
        $inviati   = (array) $input->files->get('allegati', [], 'raw');

        $tipiAllegati     = OpzioniHelper::estensioniAllegati();
        $cartellaAllegati = OpzioniHelper::cartellaAllegati();
        $elenco    = [];
        $nominati  = [];
        $posizione = 0;

        foreach (array_unique(array_merge(array_keys($righe), array_keys($inviati))) as $indice) {
            $riga    = (array) ($righe[$indice] ?? []);
            $numero  = (int) ($riga['id'] ?? 0);
            $attuale = $perNumero[$numero] ?? null;
            $posizione++;

            if ($attuale !== null) {
                $nominati[$numero] = true;
            }

            if ((int) ($riga['togli'] ?? 0) === 1) {
                continue;
            }

            $percorso = $attuale['path'] ?? '';
            $nuovo    = ((array) ($inviati[$indice] ?? []))['file'] ?? null;

            if (self::arrivato($nuovo)) {
                $percorso = $this->accoda($nuovo, $tipiAllegati, $cartellaAllegati, 'COM_CIRCOLARI_ERRORE_TIPO_ALLEGATO');
            }

            // Una riga senza file (aggiunta e lasciata vuota) non e' un allegato.
            if ($percorso === '') {
                continue;
            }

            $elenco[] = [
                'path'      => $percorso,
                'title'     => trim((string) ($riga['titolo'] ?? ($attuale['title'] ?? ''))),
                'ordine'    => (int) ($riga['ordine'] ?? $posizione),
                'posizione' => $posizione,
            ];
        }

        // Un allegato che il modulo non nomina resta com'e': si toglie solo chiedendolo, con
        // la sua casella. Cosi' una richiesta arrivata a meta', o scritta a mano, non fa
        // sparire dei documenti.
        foreach ($perNumero as $numero => $attuale) {
            if (isset($nominati[$numero])) {
                continue;
            }

            $posizione++;

            $elenco[] = [
                'path'      => $attuale['path'],
                'title'     => $attuale['title'],
                'ordine'    => $attuale['posto'],
                'posizione' => $posizione,
            ];
        }

        usort(
            $elenco,
            static fn (array $a, array $b): int => [$a['ordine'], $a['posizione']] <=> [$b['ordine'], $b['posizione']]
        );

        return [
            'image'       => $copertina,
            'attachments' => array_map(
                static fn (array $riga): array => ['path' => $riga['path'], 'title' => $riga['title']],
                $elenco
            ),
        ];
    }

    /**
     * Sposta nella loro cartella i file accettati da prepara().
     *
     * @throws  \RuntimeException  Se un file non si riesce a scrivere
     */
    public function esegui(): void
    {
        foreach ($this->daSpostare as $spostamento) {
            try {
                $riuscito = File::upload($spostamento['da'], $spostamento['a']);
            } catch (FilesystemException $errore) {
                throw new \RuntimeException(Text::_('COM_CIRCOLARI_ERRORE_CARICAMENTO'), 500, $errore);
            }

            if (!$riuscito) {
                throw new \RuntimeException(Text::_('COM_CIRCOLARI_ERRORE_CARICAMENTO'), 500);
            }

            $this->spostati[] = $spostamento['a'];
        }

        $this->daSpostare = [];
    }

    /**
     * Toglie i file che questa richiesta aveva gia' portato nella loro cartella.
     *
     * Serve quando la circolare non si salva dopo il caricamento (per esempio perche' manca
     * la scadenza della firma): senza, a ogni tentativo resterebbe sul disco un file che
     * nessuna circolare usa.
     */
    public function annulla(): void
    {
        foreach ($this->spostati as $file) {
            try {
                if (is_file($file)) {
                    File::delete($file);
                }
            } catch (\Throwable $errore) {
                // Un file rimasto non e' un motivo per nascondere l'errore vero del salvataggio.
            }
        }

        $this->spostati = [];
    }

    /**
     * Vero se nel campo c'e' un file arrivato intero. Un campo lasciato vuoto non e' un
     * errore; un file troncato o troppo grande si', e va detto a chi compila.
     *
     * @param   mixed  $file  La descrizione del file come la da' la richiesta
     *
     * @throws  \RuntimeException
     */
    private static function arrivato($file): bool
    {
        if (!\is_array($file) || !isset($file['error'])) {
            return false;
        }

        $esito = (int) $file['error'];

        if ($esito === UPLOAD_ERR_NO_FILE) {
            return false;
        }

        $nome   = self::nomeDaMostrare((string) ($file['name'] ?? ''));
        $limite = OpzioniHelper::dimensioneMassima();

        // Il server lo ha gia' scartato perche' troppo pesante.
        if ($esito === UPLOAD_ERR_INI_SIZE || $esito === UPLOAD_ERR_FORM_SIZE) {
            throw new \RuntimeException(self::troppoGrande($nome, $limite), 413);
        }

        if ($esito !== UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_uploaded_file((string) $file['tmp_name'])) {
            throw new \RuntimeException(Text::sprintf('COM_CIRCOLARI_ERRORE_FILE_NON_ARRIVATO', $nome), 400);
        }

        // Il server lo ha accettato, ma pesa piu' del limite scelto nelle Opzioni. Il peso
        // si misura sul file arrivato: quello dichiarato dal browser non fa fede.
        if ($limite > 0 && (int) @filesize((string) $file['tmp_name']) > $limite) {
            throw new \RuntimeException(self::troppoGrande($nome, $limite), 413);
        }

        return true;
    }

    /**
     * Il messaggio per un file troppo pesante, con il limite quando lo si conosce.
     */
    private static function troppoGrande(string $nome, int $limite): string
    {
        return $limite > 0
            ? Text::sprintf('COM_CIRCOLARI_ERRORE_FILE_TROPPO_GRANDE', $nome, FileHelper::pesoLeggibile($limite))
            : Text::sprintf('COM_CIRCOLARI_ERRORE_FILE_TROPPO_GRANDE_SERVER', $nome);
    }

    /**
     * Il nome di un file come si puo' scrivere in un messaggio.
     *
     * Il nome lo sceglie chi carica il file, e Joomla mostra i messaggi come HTML: senza
     * questo passaggio un nome scritto apposta finirebbe nella pagina come codice.
     */
    private static function nomeDaMostrare(string $nome): string
    {
        return htmlspecialchars(mb_substr($nome, 0, 80), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Controlla un file e gli assegna il posto: restituisce il percorso relativo al sito.
     *
     * @param   array     $file          La descrizione del file
     * @param   string[]  $ammesse       Le estensioni ammesse
     * @param   string    $cartella      La cartella di destinazione, relativa al sito
     * @param   string    $chiaveErrore  Il messaggio per un tipo non ammesso
     *
     * @throws  \RuntimeException
     */
    private function accoda(array $file, array $ammesse, string $cartella, string $chiaveErrore): string
    {
        $nome        = (string) ($file['name'] ?? '');
        $mostra     = self::nomeDaMostrare($nome);
        $sicuro     = File::makeSafe($nome);
        $estensione = strtolower(File::getExt($sicuro));

        if ($estensione === '' || !\in_array($estensione, $ammesse, true)) {
            throw new \RuntimeException(Text::sprintf($chiaveErrore, $mostra, implode(', ', $ammesse)), 415);
        }

        if ($estensione === 'jpeg') {
            $estensione = 'jpg';
        }

        // Nel nome restano lettere, cifre, trattino e trattino basso: va bene in un indirizzo.
        $base = trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', File::stripExt($sicuro)), '-');
        $base = $base !== '' ? substr($base, 0, 80) : 'file';

        // Un pezzo a caso evita che due file con lo stesso nome si sovrascrivano.
        $definitivo = $base . '_' . bin2hex(random_bytes(4)) . '.' . $estensione;

        // Lo stesso controllo che File::upload() rifara' sul nome definitivo: codice PHP nel
        // contenuto, estensioni pericolose nascoste nel nome. Farlo qui permette di rifiutare
        // il file prima di aver scritto qualunque cosa.
        $descrizione = [
            'name'     => $definitivo,
            'tmp_name' => (string) $file['tmp_name'],
            'type'     => '',
            'error'    => '',
            'size'     => '',
        ];

        if (!File::isSafeFile($descrizione)) {
            throw new \RuntimeException(Text::sprintf('COM_CIRCOLARI_ERRORE_FILE_RIFIUTATO', $mostra), 415);
        }

        $relativo = $cartella . '/' . $definitivo;

        $this->daSpostare[] = ['da' => (string) $file['tmp_name'], 'a' => JPATH_ROOT . '/' . $relativo];

        return $relativo;
    }
}

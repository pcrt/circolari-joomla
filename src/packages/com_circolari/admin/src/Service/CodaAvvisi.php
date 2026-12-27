<?php

/**
 * @package    Com_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace Pcrt\Component\Circolari\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Mail\Exception\MailDisabledException;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\Mail\MailerInterface;
use Joomla\CMS\Mail\MailHelper;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Pcrt\Component\Circolari\Administrator\Helper\OpzioniHelper;
use Pcrt\Component\Circolari\Administrator\Helper\VisibilitaHelper;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * La coda degli avvisi via email.
 *
 * PERCHE' UNA CODA
 * Un avviso a trecento persone sono trecento messaggi. Spediti mentre si salva la circolare
 * tengono ferma la pagina per minuti, e se il server interrompe la richiesta a meta' nessuno
 * sa chi l'ha ricevuto. Qui il salvataggio scrive soltanto chi deve riceverlo; i messaggi
 * partono dopo, a gruppi, con le attivita' pianificate di Joomla.
 *
 * COME E' FATTA
 * Due tabelle. In #__circolari_avvisi c'e' una riga per ogni avviso chiesto: il messaggio e
 * i conti (destinatari, inviati, non riusciti, annullati). In #__circolari_avvisi_coda c'e'
 * una riga per ogni destinatario ancora da servire. Un messaggio partito toglie la riga e
 * aumenta il conto: cosi' la coda resta corta e il resoconto non contiene dati personali.
 *
 * LE REGOLE
 *  - Per una circolare c'e' un solo avviso in corso alla volta.
 *  - Un messaggio che non parte si riprova da solo, fino a TENTATIVI volte, a distanza di
 *    tempo. Poi resta in coda come «non riuscito», con il motivo, finche' qualcuno non
 *    chiede di riprovare o non parte un avviso nuovo per la stessa circolare.
 *  - Prima di spedire si guarda di nuovo se la circolare e' visibile sul sito: se non lo e'
 *    piu', i messaggi in attesa si annullano. Un avviso porta a una pagina, e una pagina che
 *    non si apre non si annuncia.
 *  - Ogni passaggio di una riga (partita, non riuscita, annullata) cambia la riga e il conto
 *    dell'avviso nella stessa transazione, e solo se la riga e' ancora di chi la sta
 *    lavorando: due esecuzioni insieme non contano due volte lo stesso messaggio.
 */
class CodaAvvisi
{
    /**
     * Gli stati di una riga della coda.
     */
    public const IN_ATTESA    = 0;
    public const NON_RIUSCITO = 1;

    /**
     * Il tipo dell'attivita' pianificata che svuota la coda: lo definisce il plugin
     * «Attivita' - Circolari Online».
     */
    public const ATTIVITA = 'circolari.avvisi';

    /**
     * Quante volte si prova a spedire un messaggio, e dopo quanti minuti si riprova (i
     * minuti si moltiplicano per il numero del tentativo: 15, poi 30).
     */
    public const TENTATIVI              = 3;
    public const MINUTI_FRA_I_TENTATIVI = 15;

    /**
     * Dopo quanti minuti una riga presa in carico e mai conclusa torna disponibile: succede
     * solo se l'esecuzione che l'aveva presa e' stata interrotta dal server.
     */
    public const MINUTI_DI_PRESA = 15;

    /**
     * Dopo quanti errori di fila un'esecuzione si ferma: quando non parte niente il guasto
     * e' del server di posta, e insistere consumerebbe i tentativi di tutti.
     */
    public const ERRORI_DI_FILA = 5;

    /**
     * Quanti secondi puo' durare un'esecuzione. Quelle lanciate dalle visite al sito sono
     * richieste web: oltre mezzo minuto molti server le interrompono.
     */
    public const SECONDI = 20;

    /**
     * Da quanti minuti l'attivita' pianificata deve essere in ritardo perche' si dica che
     * le attivita' di Joomla non stanno partendo.
     */
    public const MINUTI_DI_RITARDO = 30;

    /**
     * I motivi scritti nella coda sono chiavi di lingua: si traducono quando si mostrano.
     */
    public const NOTA_NON_VISIBILE    = 'COM_CIRCOLARI_AVVISI_NOTA_NON_VISIBILE';
    public const NOTA_A_MANO          = 'COM_CIRCOLARI_AVVISI_NOTA_A_MANO';
    public const NOTA_UTENTI          = 'COM_CIRCOLARI_AVVISI_NOTA_UTENTI';
    public const ERRORE_INDIRIZZO     = 'COM_CIRCOLARI_AVVISI_ERRORE_INDIRIZZO';
    public const ERRORE_SENZA_MOTIVO  = 'COM_CIRCOLARI_AVVISI_ERRORE_SENZA_MOTIVO';

    /**
     * Perche' un'esecuzione si e' fermata prima di finire il suo gruppo di messaggi.
     */
    public const FERMATA_POSTA_SPENTA = 'posta';
    public const FERMATA_ERRORI       = 'errori';
    public const FERMATA_TEMPO        = 'tempo';

    private DatabaseInterface $db;

    /**
     * Il messaggio riusato per tutti gli invii di un'esecuzione, quando il sito spedisce
     * con PHPMailer: tiene aperto il collegamento con il server di posta.
     */
    private ?MailerInterface $posta = null;

    public function __construct(?DatabaseInterface $db = null)
    {
        $this->db = $db ?? Factory::getContainer()->get(DatabaseInterface::class);
    }

    /**
     * Mette in coda un avviso: scrive il messaggio e una riga per ogni destinatario.
     *
     * Chi chiama ha gia' controllato che per la circolare non ci sia un avviso in corso. Se
     * due richieste arrivano insieme, la seconda trova i destinatari gia' in coda e l'indice
     * univoco la respinge: tutto quello che aveva scritto viene annullato.
     *
     * @param   int     $idCircolare  Numero della circolare
     * @param   int     $idUtente     Chi chiede l'avviso
     * @param   string  $oggetto      Oggetto del messaggio, completo
     * @param   string  $testo        Testo del messaggio; puo' contenere {NOME}
     * @param   array<int, array{user_id: int, indirizzo: string}>  $destinatari  Un utente
     *                                (con indirizzo vuoto) oppure una lista (con utente 0)
     *
     * @return  int  Il numero dell'avviso
     *
     * @throws  \Throwable  Se la coda non si riesce a scrivere
     */
    public function accoda(int $idCircolare, int $idUtente, string $oggetto, string $testo, array $destinatari): int
    {
        $db = $this->db;

        $db->transactionStart();

        try {
            // Di un avviso precedente possono essere rimasti solo i messaggi non riusciti:
            // l'avviso nuovo riparte da tutti i destinatari, quindi li riprende. Il conto
            // di quelli non riusciti resta scritto nell'avviso vecchio.
            $query = $db->createQuery()
                ->delete($db->quoteName('#__circolari_avvisi_coda'))
                ->where($db->quoteName('circolare_id') . ' = :circolare')
                ->where($db->quoteName('stato') . ' = ' . self::NON_RIUSCITO)
                ->bind(':circolare', $idCircolare, ParameterType::INTEGER);

            $db->setQuery($query)->execute();

            $avviso = (object) [
                'circolare_id' => $idCircolare,
                'richiesto'    => $this->adesso(),
                'richiesto_da' => $idUtente,
                'oggetto'      => $oggetto,
                'testo'        => $testo,
                'destinatari'  => \count($destinatari),
            ];

            $db->insertObject('#__circolari_avvisi', $avviso, 'id');

            $idAvviso = (int) $avviso->id;

            foreach (array_chunk($destinatari, 200) as $gruppo) {
                $query = $db->createQuery()
                    ->insert($db->quoteName('#__circolari_avvisi_coda'))
                    ->columns($db->quoteName(['avviso_id', 'circolare_id', 'user_id', 'indirizzo']));

                foreach ($gruppo as $destinatario) {
                    $query->values(
                        implode(', ', [
                            $idAvviso,
                            $idCircolare,
                            (int) $destinatario['user_id'],
                            $db->quote((string) $destinatario['indirizzo']),
                        ])
                    );
                }

                $db->setQuery($query)->execute();
            }

            $db->transactionCommit();
        } catch (\Throwable $errore) {
            $db->transactionRollback();

            throw $errore;
        }

        return $idAvviso;
    }

    /**
     * Quanti messaggi di una circolare sono ancora in attesa di partire.
     */
    public function inAttesa(int $idCircolare): int
    {
        $db    = $this->db;
        $query = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__circolari_avvisi_coda'))
            ->where($db->quoteName('circolare_id') . ' = :circolare')
            ->where($db->quoteName('stato') . ' = ' . self::IN_ATTESA)
            ->bind(':circolare', $idCircolare, ParameterType::INTEGER);

        return (int) $db->setQuery($query)->loadResult();
    }

    /**
     * Quanti messaggi sono in attesa in tutta la coda.
     */
    public function inCoda(): int
    {
        $db    = $this->db;
        $query = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__circolari_avvisi_coda'))
            ->where($db->quoteName('stato') . ' = ' . self::IN_ATTESA);

        return (int) $db->setQuery($query)->loadResult();
    }

    /**
     * Spedisce un gruppo di messaggi della coda.
     *
     * La chiamano l'attivita' pianificata e il pulsante «Invia adesso». Si ferma al numero
     * di messaggi chiesto, allo scadere del tempo, o prima se il server di posta non
     * risponde: quello che non ha lavorato lo lascia in coda com'era.
     *
     * @param   int|null  $quanti   Quanti messaggi al massimo; senza, il numero delle Opzioni
     * @param   float     $secondi  Quanti secondi al massimo
     *
     * @return  array{inviati: int, non_riusciti: int, rinviati: int, annullati: int, in_coda: int, fermata: string}
     *          Quanti messaggi sono partiti, quanti non sono riusciti per sempre, quanti si
     *          riproveranno, quanti sono stati annullati, quanti restano in attesa, e perche'
     *          l'esecuzione si e' fermata prima (vuoto se ha finito il suo gruppo)
     */
    public function spedisci(?int $quanti = null, float $secondi = self::SECONDI): array
    {
        $quanti ??= OpzioniHelper::avvisiPerEsecuzione();

        $esito = ['inviati' => 0, 'non_riusciti' => 0, 'rinviati' => 0, 'annullati' => 0, 'in_coda' => 0, 'fermata' => ''];

        // Con la posta del sito spenta non si prova nemmeno: i messaggi restano in attesa
        // senza consumare tentativi, e partono quando viene riaccesa.
        if (!Factory::getApplication()->get('mailonline', 1)) {
            $esito['fermata'] = self::FERMATA_POSTA_SPENTA;
            $esito['in_coda'] = $this->inCoda();

            return $esito;
        }

        $inizio = microtime(true);
        $lotto  = bin2hex(random_bytes(16));
        $righe  = $this->prendi(max(1, $quanti), $lotto);

        if (!$righe) {
            $esito['in_coda'] = $this->inCoda();

            return $esito;
        }

        $avvisi  = $this->avvisi(array_map(static fn (object $riga): int => (int) $riga->avviso_id, $righe));
        $utenti  = $this->utenti(array_map(static fn (object $riga): int => (int) $riga->user_id, $righe));
        $visibili = [];
        $diFila  = 0;

        try {
            foreach ($righe as $riga) {
                if (microtime(true) - $inizio >= $secondi) {
                    $esito['fermata'] = self::FERMATA_TEMPO;
                    break;
                }

                if ($diFila >= self::ERRORI_DI_FILA) {
                    $esito['fermata'] = self::FERMATA_ERRORI;
                    break;
                }

                $avviso = $avvisi[(int) $riga->avviso_id] ?? null;

                // Una riga senza il suo avviso non ha un messaggio da spedire: si toglie.
                if ($avviso === null) {
                    $this->togli($riga, $lotto);
                    continue;
                }

                $idCircolare = (int) $avviso->circolare_id;

                // La circolare e' ancora visibile? Si chiede una volta per circolare. Se non
                // lo e' piu' si annullano tutti i suoi messaggi in attesa, non solo questo.
                if (!isset($visibili[$idCircolare])) {
                    $visibili[$idCircolare] = VisibilitaHelper::inPubblicazione($this->db, $idCircolare);

                    if (!$visibili[$idCircolare]) {
                        $esito['annullati'] += $this->annullaCircolare($idCircolare, $lotto);
                    }
                }

                if (!$visibili[$idCircolare]) {
                    continue;
                }

                $nome      = '';
                $indirizzo = trim((string) $riga->indirizzo);

                if ((int) $riga->user_id > 0) {
                    $utente = $utenti[(int) $riga->user_id] ?? null;

                    // Un utente cancellato o bloccato dopo la richiesta non riceve piu' nulla.
                    if ($utente === null || (int) $utente->block !== 0) {
                        $esito['annullati'] += $this->annulla($riga, $lotto, self::NOTA_UTENTI);
                        continue;
                    }

                    $nome      = (string) $utente->name;
                    $indirizzo = trim((string) $utente->email);
                }

                // Un indirizzo scritto male non migliora riprovando: non riuscito subito.
                if (!MailHelper::isEmailAddress($indirizzo)) {
                    $this->nonPartita($riga, $lotto, self::ERRORE_INDIRIZZO, true);
                    $esito['non_riusciti']++;
                    continue;
                }

                try {
                    $accettato = $this->invia($indirizzo, (string) $avviso->oggetto, strtr((string) $avviso->testo, ['{NOME}' => $nome]));
                } catch (MailDisabledException $errore) {
                    $esito['fermata'] = self::FERMATA_POSTA_SPENTA;
                    break;
                } catch (\Throwable $errore) {
                    $diFila++;
                    $motivo = $this->motivo($errore);

                    // Nel registro finisce il motivo, mai l'indirizzo.
                    Log::add('Circolare ' . $idCircolare . ': avviso non inviato (' . $motivo . ')', Log::WARNING, 'com_circolari');

                    $esito[$this->nonPartita($riga, $lotto, $motivo, false) ? 'non_riusciti' : 'rinviati']++;

                    // Dopo un errore il collegamento con il server di posta non e' piu'
                    // affidabile: il prossimo messaggio ne apre uno nuovo.
                    $this->chiudiPosta();
                    continue;
                }

                // Il controllo di Joomla sull'indirizzo e quello del programma che spedisce
                // non sono lo stesso: se il secondo lo rifiuta, e' un indirizzo non valido
                // come gli altri, non un guasto del server di posta.
                if (!$accettato) {
                    $this->nonPartita($riga, $lotto, self::ERRORE_INDIRIZZO, true);
                    $esito['non_riusciti']++;
                    continue;
                }

                $diFila = 0;

                $this->partita($riga, $lotto);
                $esito['inviati']++;
            }
        } finally {
            $this->chiudiPosta();
            $this->rilascia($lotto);
            $this->concludi(array_keys($avvisi));
        }

        $esito['in_coda'] = $this->inCoda();

        return $esito;
    }

    /**
     * Rimette in attesa i messaggi non riusciti degli avvisi indicati.
     *
     * @param   int[]  $idAvvisi  Numeri degli avvisi
     *
     * @return  int  Quanti messaggi sono tornati in attesa
     */
    public function riprova(array $idAvvisi): int
    {
        $db     = $this->db;
        $quanti = 0;

        foreach (array_unique(array_map('intval', $idAvvisi)) as $idAvviso) {
            if ($idAvviso <= 0) {
                continue;
            }

            $db->transactionStart();

            try {
                $query = $db->createQuery()
                    ->update($db->quoteName('#__circolari_avvisi_coda'))
                    ->set($db->quoteName('stato') . ' = ' . self::IN_ATTESA)
                    ->set($db->quoteName('tentativi') . ' = 0')
                    ->set($db->quoteName('non_prima') . ' = NULL')
                    ->set($db->quoteName('preso') . ' = NULL')
                    ->set($db->quoteName('lotto') . ' = NULL')
                    ->set($db->quoteName('errore') . ' = ' . $db->quote(''))
                    ->where($db->quoteName('avviso_id') . ' = :avviso')
                    ->where($db->quoteName('stato') . ' = ' . self::NON_RIUSCITO)
                    ->bind(':avviso', $idAvviso, ParameterType::INTEGER);

                $db->setQuery($query)->execute();

                $righe = (int) $db->getAffectedRows();

                if ($righe > 0) {
                    $falliti = $db->quoteName('falliti');
                    $query   = $db->createQuery()
                        ->update($db->quoteName('#__circolari_avvisi'))
                        ->set($falliti . ' = IF(' . $falliti . ' >= ' . $righe . ', ' . $falliti . ' - ' . $righe . ', 0)')
                        ->set($db->quoteName('concluso') . ' = NULL')
                        ->set($db->quoteName('ultimo_errore') . ' = ' . $db->quote(''))
                        ->where($db->quoteName('id') . ' = :avviso')
                        ->bind(':avviso', $idAvviso, ParameterType::INTEGER);

                    $db->setQuery($query)->execute();
                }

                $db->transactionCommit();
            } catch (\Throwable $errore) {
                $db->transactionRollback();

                throw $errore;
            }

            $quanti += $righe;
        }

        return $quanti;
    }

    /**
     * Annulla i messaggi ancora in attesa degli avvisi indicati. Quelli gia' partiti restano
     * partiti; quelli che un'esecuzione sta spedendo in questo momento non si toccano.
     *
     * @param   int[]  $idAvvisi  Numeri degli avvisi
     *
     * @return  int  Quanti messaggi sono stati annullati
     */
    public function annullaInAttesa(array $idAvvisi): int
    {
        $idAvvisi = array_values(array_filter(array_unique(array_map('intval', $idAvvisi)), static fn (int $id): bool => $id > 0));
        $quanti   = 0;

        foreach ($idAvvisi as $idAvviso) {
            $quanti += $this->annullaAvviso($idAvviso, '', self::NOTA_A_MANO);
        }

        $this->concludi($idAvvisi);

        return $quanti;
    }

    /**
     * L'ultimo avviso di ciascuna delle circolari indicate.
     *
     * @param   int[]  $idCircolari  Numeri delle circolari
     *
     * @return  array<int, object>  Numero della circolare => avviso, con in piu' «in_attesa»
     *                              e «richiedente» (il nome di chi lo ha chiesto)
     */
    public function ultimi(array $idCircolari): array
    {
        $idCircolari = array_values(array_filter(array_unique(array_map('intval', $idCircolari)), static fn (int $id): bool => $id > 0));

        if (!$idCircolari) {
            return [];
        }

        $db = $this->db;

        $ultimi = $db->createQuery()
            ->select('MAX(' . $db->quoteName('id') . ')')
            ->from($db->quoteName('#__circolari_avvisi'))
            ->whereIn($db->quoteName('circolare_id'), $idCircolari)
            ->group($db->quoteName('circolare_id'));

        $numeri = array_map('intval', $db->setQuery($ultimi)->loadColumn() ?: []);

        if (!$numeri) {
            return [];
        }

        $query = $db->createQuery()
            ->select(
                $db->quoteName(
                    [
                        'a.id', 'a.circolare_id', 'a.richiesto', 'a.richiesto_da', 'a.destinatari', 'a.inviati',
                        'a.falliti', 'a.annullati', 'a.concluso', 'a.ultimo_errore', 'a.nota',
                    ]
                )
            )
            ->select($db->quoteName('u.name', 'richiedente'))
            ->from($db->quoteName('#__circolari_avvisi', 'a'))
            ->join('LEFT', $db->quoteName('#__users', 'u'), $db->quoteName('u.id') . ' = ' . $db->quoteName('a.richiesto_da'))
            ->whereIn($db->quoteName('a.id'), $numeri);

        $avvisi = [];

        foreach ($db->setQuery($query)->loadObjectList() ?: [] as $avviso) {
            $avvisi[(int) $avviso->circolare_id] = self::conInAttesa($avviso);
        }

        return $avvisi;
    }

    /**
     * L'ultimo avviso di una circolare, o null se non ne ha mai avuti.
     */
    public function ultimo(int $idCircolare): ?object
    {
        return $this->ultimi([$idCircolare])[$idCircolare] ?? null;
    }

    /**
     * Toglie avvisi e coda delle circolari indicate: si chiama quando vengono cancellate.
     *
     * @param   int[]  $idCircolari  Numeri delle circolari
     */
    public function togliCircolari(array $idCircolari): void
    {
        $idCircolari = array_values(array_filter(array_unique(array_map('intval', $idCircolari)), static fn (int $id): bool => $id > 0));

        if (!$idCircolari) {
            return;
        }

        $db = $this->db;

        foreach (['#__circolari_avvisi_coda', '#__circolari_avvisi'] as $tabella) {
            $query = $db->createQuery()
                ->delete($db->quoteName($tabella))
                ->whereIn($db->quoteName('circolare_id'), $idCircolari);

            $db->setQuery($query)->execute();
        }
    }

    /**
     * Perche' i messaggi in coda non stanno partendo, se non stanno partendo.
     *
     * Le attivita' pianificate sono di Joomla e si possono spegnere in piu' punti: chi
     * pubblica una circolare deve saperlo subito, non scoprirlo perche' nessuno l'ha letta.
     *
     * @param   boolean  $ancheIlRitardo  Vero per segnalare anche una coda ferma da tempo
     *                                    senza un motivo evidente. Al salvataggio non si
     *                                    chiede: dopo una notte senza visite l'attivita' e'
     *                                    in ritardo per forza, e riparte alla prima pagina.
     *
     * @return  string[]  Chiavi di lingua, una per ogni cosa che non va; vuoto se va tutto
     */
    public function invioFermo(bool $ancheIlRitardo = false): array
    {
        if (!Factory::getApplication()->get('mailonline', 1)) {
            return ['COM_CIRCOLARI_AVVISI_FERMO_POSTA'];
        }

        if (!PluginHelper::isEnabled('task', 'circolari')) {
            return ['COM_CIRCOLARI_AVVISI_FERMO_PLUGIN'];
        }

        $db    = $this->db;
        $query = $db->createQuery()
            ->select($db->quoteName('next_execution'))
            ->from($db->quoteName('#__scheduler_tasks'))
            ->where($db->quoteName('type') . ' = ' . $db->quote(self::ATTIVITA))
            ->where($db->quoteName('state') . ' = 1');

        try {
            $prossime = $db->setQuery($query)->loadColumn() ?: [];
        } catch (\Throwable $errore) {
            return [];
        }

        if (!$prossime) {
            return ['COM_CIRCOLARI_AVVISI_FERMO_ATTIVITA'];
        }

        if (!$ancheIlRitardo) {
            return [];
        }

        // L'attivita' c'e' ed e' accesa. Se doveva partire da un pezzo e non e' partita, e
        // intanto un avviso aspetta da altrettanto tempo, vuol dire che su questo sito le
        // attivita' pianificate non girano: nessuno le lancia.
        $limite = $this->adesso(-60 * self::MINUTI_DI_RITARDO);

        foreach ($prossime as $prossima) {
            if ($prossima !== null && (string) $prossima >= $limite) {
                return [];
            }
        }

        $query = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__circolari_avvisi'))
            ->where($db->quoteName('concluso') . ' IS NULL')
            ->where($db->quoteName('richiesto') . ' < :limite')
            ->bind(':limite', $limite);

        return (int) $db->setQuery($query)->loadResult() > 0 ? ['COM_CIRCOLARI_AVVISI_FERMO_RITARDO'] : [];
    }

    /**
     * Aggiunge a un avviso il conto dei messaggi in attesa: quelli che non sono ancora
     * partiti, non riusciti o annullati.
     */
    public static function conInAttesa(object $avviso): object
    {
        $avviso->in_attesa = max(
            0,
            (int) $avviso->destinatari - (int) $avviso->inviati - (int) $avviso->falliti - (int) $avviso->annullati
        );

        return $avviso;
    }

    /**
     * L'ora di adesso, o di qualche secondo prima o dopo, in UTC e nel formato del database.
     *
     * Non si usa Factory::getDate(): dentro una stessa richiesta restituisce sempre l'ora
     * della prima chiamata, e un'esecuzione della coda dura abbastanza perche' conti.
     */
    private function adesso(int $secondi = 0): string
    {
        return gmdate('Y-m-d H:i:s', time() + $secondi);
    }

    /**
     * Prende in carico un gruppo di righe in attesa e le restituisce.
     *
     * Tre passi: sceglie le righe, le marca con il segno di questa esecuzione (solo se nel
     * frattempo non le ha prese un'altra), rilegge quelle che ha marcato davvero. Se
     * un'altra esecuzione, partita nello stesso istante, gliene ha soffiate alcune, sceglie
     * le successive: al piu' tre volte, poi si accontenta di quelle che ha.
     *
     * @return  object[]
     */
    private function prendi(int $quanti, string $lotto): array
    {
        $db      = $this->db;
        $ora     = $this->adesso();
        $scaduta = $this->adesso(-60 * self::MINUTI_DI_PRESA);
        $prese   = 0;

        for ($passata = 0; $passata < 3 && $prese < $quanti; $passata++) {
            $query = $db->createQuery()
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__circolari_avvisi_coda'))
                ->where($db->quoteName('stato') . ' = ' . self::IN_ATTESA)
                ->where('(' . $db->quoteName('non_prima') . ' IS NULL OR ' . $db->quoteName('non_prima') . ' <= :ora)')
                ->where('(' . $db->quoteName('preso') . ' IS NULL OR ' . $db->quoteName('preso') . ' < :scaduta)')
                ->order($db->quoteName('id') . ' ASC')
                ->setLimit($quanti - $prese)
                ->bind(':ora', $ora)
                ->bind(':scaduta', $scaduta);

            $numeri = array_map('intval', $db->setQuery($query)->loadColumn() ?: []);

            if (!$numeri) {
                break;
            }

            $query = $db->createQuery()
                ->update($db->quoteName('#__circolari_avvisi_coda'))
                ->set($db->quoteName('preso') . ' = :ora')
                ->set($db->quoteName('lotto') . ' = :lotto')
                ->whereIn($db->quoteName('id'), $numeri)
                ->where($db->quoteName('stato') . ' = ' . self::IN_ATTESA)
                ->where('(' . $db->quoteName('preso') . ' IS NULL OR ' . $db->quoteName('preso') . ' < :scaduta)')
                ->bind(':ora', $ora)
                ->bind(':lotto', $lotto)
                ->bind(':scaduta', $scaduta);

            $db->setQuery($query)->execute();

            $prese += (int) $db->getAffectedRows();
        }

        if ($prese === 0) {
            return [];
        }

        $query = $db->createQuery()
            ->select($db->quoteName(['id', 'avviso_id', 'circolare_id', 'user_id', 'indirizzo', 'tentativi']))
            ->from($db->quoteName('#__circolari_avvisi_coda'))
            ->where($db->quoteName('lotto') . ' = :lotto')
            ->order($db->quoteName('id') . ' ASC')
            ->bind(':lotto', $lotto);

        return $db->setQuery($query)->loadObjectList() ?: [];
    }

    /**
     * Gli avvisi indicati, con il loro messaggio: numero dell'avviso => avviso.
     *
     * @param   int[]  $numeri
     *
     * @return  array<int, object>
     */
    private function avvisi(array $numeri): array
    {
        $numeri = array_values(array_unique($numeri));

        if (!$numeri) {
            return [];
        }

        $db    = $this->db;
        $query = $db->createQuery()
            ->select($db->quoteName(['id', 'circolare_id', 'oggetto', 'testo']))
            ->from($db->quoteName('#__circolari_avvisi'))
            ->whereIn($db->quoteName('id'), $numeri);

        return $db->setQuery($query)->loadObjectList('id') ?: [];
    }

    /**
     * Nome, indirizzo e stato degli utenti indicati: numero dell'utente => utente.
     *
     * L'indirizzo si legge adesso, non quando l'avviso e' stato chiesto: chi lo ha cambiato
     * nel frattempo lo riceve a quello nuovo.
     *
     * @param   int[]  $numeri
     *
     * @return  array<int, object>
     */
    private function utenti(array $numeri): array
    {
        $numeri = array_values(array_filter(array_unique($numeri), static fn (int $id): bool => $id > 0));

        if (!$numeri) {
            return [];
        }

        $db    = $this->db;
        $query = $db->createQuery()
            ->select($db->quoteName(['id', 'name', 'email', 'block']))
            ->from($db->quoteName('#__users'))
            ->whereIn($db->quoteName('id'), $numeri);

        return $db->setQuery($query)->loadObjectList('id') ?: [];
    }

    /**
     * Spedisce un messaggio. Se non parte lancia un'eccezione con il motivo.
     *
     * @return  boolean  Falso se il programma che spedisce ha rifiutato l'indirizzo: in quel
     *                   caso non ha provato a spedire
     */
    private function invia(string $indirizzo, string $oggetto, string $testo): bool
    {
        $posta = $this->posta;

        if ($posta instanceof PHPMailer) {
            $posta->clearAllRecipients();
        } else {
            $app   = Factory::getApplication();
            $posta = Factory::getContainer()->get(MailerFactoryInterface::class)->createMailer();
            $posta->setSender((string) $app->get('mailfrom'), (string) $app->get('fromname'));

            // Con PHPMailer, che e' quello di Joomla, lo stesso messaggio serve per tutta
            // l'esecuzione e il collegamento con il server di posta resta aperto: cinquanta
            // messaggi, un collegamento solo. Un sito che spedisce in altro modo ne
            // prepara uno nuovo ogni volta.
            if ($posta instanceof PHPMailer) {
                $posta->isHTML(false);
                $posta->SMTPKeepAlive = true;
                $this->posta          = $posta;
            }
        }

        try {
            $accettato = $posta->addRecipient($indirizzo) !== false;
        } catch (\Throwable $errore) {
            $accettato = false;
        }

        if (!$accettato) {
            return false;
        }

        $posta->setSubject($oggetto);
        $posta->setBody($testo);

        // Per contratto un invio fallito lancia un'eccezione. PHPMailer, se il sito gli ha
        // tolto le eccezioni, risponde invece «falso» e lascia il motivo in ErrorInfo.
        if ($posta->send() === false) {
            throw new \RuntimeException($posta instanceof PHPMailer ? (string) $posta->ErrorInfo : '');
        }

        return true;
    }

    /**
     * Chiude il collegamento con il server di posta, se ce n'e' uno aperto.
     */
    private function chiudiPosta(): void
    {
        if ($this->posta instanceof PHPMailer) {
            try {
                $this->posta->smtpClose();
            } catch (\Throwable $errore) {
                // Un collegamento che non si chiude bene era gia' caduto: non c'e' altro da fare.
            }
        }

        $this->posta = null;
    }

    /**
     * Il motivo di un invio non riuscito, pronto per essere conservato e mostrato: senza
     * indirizzi email, senza HTML, su una riga, entro la lunghezza della colonna.
     */
    private function motivo(\Throwable $errore): string
    {
        $testo = trim((string) preg_replace('/\s+/u', ' ', strip_tags($errore->getMessage())));
        $testo = (string) preg_replace('/[^\s<>()\[\]:;,"\']+@[^\s<>()\[\]:;,"\']+/u', '[...]', $testo);

        return $testo === '' ? self::ERRORE_SENZA_MOTIVO : mb_substr($testo, 0, 255);
    }

    /**
     * Un messaggio e' partito: la riga esce dalla coda e l'avviso ne conta uno in piu'.
     */
    private function partita(object $riga, string $lotto): void
    {
        $db = $this->db;

        $this->inTransazione(function () use ($db, $riga, $lotto): void {
            if (!$this->togli($riga, $lotto)) {
                return;
            }

            $inviati = $db->quoteName('inviati');
            $avviso  = (int) $riga->avviso_id;
            $query   = $db->createQuery()
                ->update($db->quoteName('#__circolari_avvisi'))
                ->set($inviati . ' = ' . $inviati . ' + 1')
                ->where($db->quoteName('id') . ' = :avviso')
                ->bind(':avviso', $avviso, ParameterType::INTEGER);

            $db->setQuery($query)->execute();
        });
    }

    /**
     * Un messaggio non e' partito. Se restano tentativi torna in attesa, con il momento
     * prima del quale non si riprova; altrimenti diventa «non riuscito».
     *
     * @param   boolean  $perSempre  Vero se riprovare non serve
     *
     * @return  boolean  Vero se il messaggio e' diventato «non riuscito»
     */
    private function nonPartita(object $riga, string $lotto, string $motivo, bool $perSempre): bool
    {
        $db        = $this->db;
        $tentativi = min(255, (int) $riga->tentativi + 1);
        $finito    = $perSempre || $tentativi >= self::TENTATIVI;

        $this->inTransazione(function () use ($db, $riga, $lotto, $motivo, $tentativi, $finito): void {
            $id       = (int) $riga->id;
            $stato    = $finito ? self::NON_RIUSCITO : self::IN_ATTESA;
            $nonPrima = $finito ? null : $this->adesso(60 * self::MINUTI_FRA_I_TENTATIVI * $tentativi);

            $query = $db->createQuery()
                ->update($db->quoteName('#__circolari_avvisi_coda'))
                ->set($db->quoteName('stato') . ' = ' . $stato)
                ->set($db->quoteName('tentativi') . ' = ' . $tentativi)
                ->set($db->quoteName('errore') . ' = :motivo')
                ->set($db->quoteName('non_prima') . ' = :nonPrima')
                ->set($db->quoteName('preso') . ' = NULL')
                ->set($db->quoteName('lotto') . ' = NULL')
                ->where($db->quoteName('id') . ' = :id')
                ->where($db->quoteName('lotto') . ' = :lotto')
                ->bind(':motivo', $motivo)
                ->bind(':nonPrima', $nonPrima, $nonPrima === null ? ParameterType::NULL : ParameterType::STRING)
                ->bind(':id', $id, ParameterType::INTEGER)
                ->bind(':lotto', $lotto);

            $db->setQuery($query)->execute();

            if ((int) $db->getAffectedRows() !== 1) {
                return;
            }

            $avviso = (int) $riga->avviso_id;
            $query  = $db->createQuery()
                ->update($db->quoteName('#__circolari_avvisi'))
                ->set($db->quoteName('ultimo_errore') . ' = :motivo')
                ->where($db->quoteName('id') . ' = :avviso')
                ->bind(':motivo', $motivo)
                ->bind(':avviso', $avviso, ParameterType::INTEGER);

            if ($finito) {
                $falliti = $db->quoteName('falliti');
                $query->set($falliti . ' = ' . $falliti . ' + 1');
            }

            $db->setQuery($query)->execute();
        });

        return $finito;
    }

    /**
     * Annulla una riga che questa esecuzione ha in carico.
     *
     * @return  int  1 se la riga e' stata annullata, 0 se non era piu' di questa esecuzione
     */
    private function annulla(object $riga, string $lotto, string $nota): int
    {
        $annullate = 0;

        $this->inTransazione(function () use ($riga, $lotto, $nota, &$annullate): void {
            if (!$this->togli($riga, $lotto)) {
                return;
            }

            $annullate = 1;

            $this->contaAnnullati((int) $riga->avviso_id, 1, $nota);
        });

        return $annullate;
    }

    /**
     * Annulla i messaggi in attesa di una circolare che non e' piu' visibile sul sito.
     *
     * @return  int  Quanti messaggi sono stati annullati
     */
    private function annullaCircolare(int $idCircolare, string $lotto): int
    {
        $db    = $this->db;
        $query = $db->createQuery()
            ->select('DISTINCT ' . $db->quoteName('avviso_id'))
            ->from($db->quoteName('#__circolari_avvisi_coda'))
            ->where($db->quoteName('circolare_id') . ' = :circolare')
            ->where($db->quoteName('stato') . ' = ' . self::IN_ATTESA)
            ->bind(':circolare', $idCircolare, ParameterType::INTEGER);

        $quanti = 0;

        foreach (array_map('intval', $db->setQuery($query)->loadColumn() ?: []) as $idAvviso) {
            $quanti += $this->annullaAvviso($idAvviso, $lotto, self::NOTA_NON_VISIBILE);
        }

        return $quanti;
    }

    /**
     * Annulla i messaggi in attesa di un avviso: quelli liberi e quelli di questa
     * esecuzione. Quelli che un'altra esecuzione sta spedendo adesso restano a lei.
     *
     * @param   string  $lotto  Il segno di questa esecuzione; vuoto se non ne ha uno
     *
     * @return  int  Quanti messaggi sono stati annullati
     */
    private function annullaAvviso(int $idAvviso, string $lotto, string $nota): int
    {
        $db        = $this->db;
        $annullati = 0;

        $this->inTransazione(function () use ($db, $idAvviso, $lotto, $nota, &$annullati): void {
            $scaduta = $this->adesso(-60 * self::MINUTI_DI_PRESA);
            $libera  = $db->quoteName('preso') . ' IS NULL OR ' . $db->quoteName('preso') . ' < :scaduta';

            $query = $db->createQuery()
                ->delete($db->quoteName('#__circolari_avvisi_coda'))
                ->where($db->quoteName('avviso_id') . ' = :avviso')
                ->where($db->quoteName('stato') . ' = ' . self::IN_ATTESA)
                ->bind(':avviso', $idAvviso, ParameterType::INTEGER)
                ->bind(':scaduta', $scaduta);

            if ($lotto !== '') {
                $query->where('(' . $libera . ' OR ' . $db->quoteName('lotto') . ' = :lotto)')
                    ->bind(':lotto', $lotto);
            } else {
                $query->where('(' . $libera . ')');
            }

            $db->setQuery($query)->execute();

            $annullati = (int) $db->getAffectedRows();

            if ($annullati > 0) {
                $this->contaAnnullati($idAvviso, $annullati, $nota);
            }
        });

        return $annullati;
    }

    /**
     * Scrive nell'avviso quanti messaggi sono stati annullati, e perche'.
     */
    private function contaAnnullati(int $idAvviso, int $quanti, string $nota): void
    {
        $db        = $this->db;
        $annullati = $db->quoteName('annullati');

        $query = $db->createQuery()
            ->update($db->quoteName('#__circolari_avvisi'))
            ->set($annullati . ' = ' . $annullati . ' + ' . $quanti)
            ->set($db->quoteName('nota') . ' = :nota')
            ->where($db->quoteName('id') . ' = :avviso')
            ->bind(':nota', $nota)
            ->bind(':avviso', $idAvviso, ParameterType::INTEGER);

        $db->setQuery($query)->execute();
    }

    /**
     * Toglie dalla coda una riga, solo se e' ancora in carico a questa esecuzione.
     *
     * @return  boolean  Vero se la riga c'era ed e' stata tolta
     */
    private function togli(object $riga, string $lotto): bool
    {
        $db    = $this->db;
        $id    = (int) $riga->id;
        $query = $db->createQuery()
            ->delete($db->quoteName('#__circolari_avvisi_coda'))
            ->where($db->quoteName('id') . ' = :id')
            ->where($db->quoteName('lotto') . ' = :lotto')
            ->bind(':id', $id, ParameterType::INTEGER)
            ->bind(':lotto', $lotto);

        $db->setQuery($query)->execute();

        return (int) $db->getAffectedRows() === 1;
    }

    /**
     * Lascia libere le righe che questa esecuzione aveva preso e non ha lavorato.
     */
    private function rilascia(string $lotto): void
    {
        $db    = $this->db;
        $query = $db->createQuery()
            ->update($db->quoteName('#__circolari_avvisi_coda'))
            ->set($db->quoteName('preso') . ' = NULL')
            ->set($db->quoteName('lotto') . ' = NULL')
            ->where($db->quoteName('lotto') . ' = :lotto')
            ->bind(':lotto', $lotto);

        $db->setQuery($query)->execute();
    }

    /**
     * Segna come conclusi gli avvisi, fra quelli indicati, che non hanno piu' messaggi in
     * attesa.
     *
     * @param   int[]  $idAvvisi
     */
    private function concludi(array $idAvvisi): void
    {
        $idAvvisi = array_values(array_unique(array_map('intval', $idAvvisi)));

        if (!$idAvvisi) {
            return;
        }

        $db    = $this->db;
        $ora   = $this->adesso();
        $query = $db->createQuery()
            ->update($db->quoteName('#__circolari_avvisi'))
            ->set($db->quoteName('concluso') . ' = :ora')
            ->whereIn($db->quoteName('id'), $idAvvisi)
            ->where($db->quoteName('concluso') . ' IS NULL')
            ->where(
                $db->quoteName('inviati') . ' + ' . $db->quoteName('falliti') . ' + ' . $db->quoteName('annullati')
                . ' >= ' . $db->quoteName('destinatari')
            )
            ->bind(':ora', $ora);

        $db->setQuery($query)->execute();
    }

    /**
     * Esegue un passaggio dentro una transazione: o si scrive tutto, o niente.
     */
    private function inTransazione(callable $passaggio): void
    {
        $db = $this->db;

        $db->transactionStart();

        try {
            $passaggio();

            $db->transactionCommit();
        } catch (\Throwable $errore) {
            $db->transactionRollback();

            throw $errore;
        }
    }
}

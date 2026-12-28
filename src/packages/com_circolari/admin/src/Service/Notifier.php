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

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Mail\MailHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Pcrt\Component\Circolari\Administrator\Helper\OpzioniHelper;
use Pcrt\Component\Circolari\Administrator\Helper\VisibilitaHelper;

/**
 * L'avviso via email ai destinatari di una circolare: chi lo riceve e che cosa dice.
 *
 * A CHI ARRIVA
 * Ai gruppi di utenti scelti nella circolare. Per ogni gruppo:
 *  - se nelle Opzioni del componente il gruppo ha un indirizzo di lista, parte UNA email a
 *    quell'indirizzo (la lista di distribuzione la gestisce il server di posta);
 *  - altrimenti parte una email a ciascun utente del gruppo, non bloccato e con un indirizzo.
 * Ogni utente riceve un messaggio suo: nessuno vede gli indirizzi degli altri.
 *
 * COSA DICE
 * Oggetto e testo vengono dal tipo di firma della circolare, con i segnaposto {NOME},
 * {TITOLO}, {SCADENZA}, {LINK}, {DIRIGENTE}. Se il tipo non li definisce valgono quelli
 * scritti nelle Opzioni del componente, e se mancano anche quelli i testi del file di lingua.
 *
 * QUANDO PARTE
 * Lo chiede chi salva la circolare, se ha il permesso di inviare gli avvisi, e solo per una
 * circolare che in quel momento e' in pubblicazione: l'avviso porta a una pagina, e una
 * pagina che i destinatari non possono aprire non si annuncia.
 *
 * Qui i messaggi non si spediscono: si mettono in coda. Il messaggio si scrive adesso, con
 * il titolo, la scadenza e l'indirizzo della circolare come sono nel momento della
 * richiesta e nella lingua di chi la fa; a spedire pensa la coda, piu' tardi e a gruppi
 * (vedi CodaAvvisi). Per questo l'indirizzo della circolare si calcola qui: l'attivita'
 * pianificata puo' girare dalla riga di comando, dove il sito non sa come si chiama.
 */
class Notifier
{
    /**
     * L'avviso chiesto da chi salva una circolare: controlla se si puo' mandare, lo mette
     * in coda e dice com'e' andata. Le due strade del salvataggio (amministrazione e sito)
     * passano da qui, cosi' le regole sono le stesse.
     *
     * @param   int   $id      Numero della circolare
     * @param   User  $utente  Chi ha salvato
     *
     * @return  array{0: string, 1: string}  Il messaggio per chi ha salvato e il suo tipo
     */
    public function avvisoChiesto(int $id, User $utente): array
    {
        $this->caricaLingua();

        if (!$utente->authorise('circolari.avvisi', 'com_circolari')) {
            return [Text::_('COM_CIRCOLARI_AVVISO_SENZA_PERMESSO'), 'warning'];
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);

        if (!VisibilitaHelper::inPubblicazione($db, $id)) {
            return [Text::_('COM_CIRCOLARI_AVVISO_NON_IN_PUBBLICAZIONE'), 'warning'];
        }

        // Con la posta del sito spenta i messaggi resterebbero in coda a tempo indeterminato,
        // per partire tutti insieme il giorno in cui qualcuno la riaccende: meglio dirlo ora.
        if (!Factory::getApplication()->get('mailonline', 1)) {
            return [Text::_('COM_CIRCOLARI_AVVISO_POSTA_SPENTA'), 'warning'];
        }

        $coda    = new CodaAvvisi($db);
        $inCorso = $coda->inAttesa($id);

        // Un avviso alla volta per circolare: chi salva due volte di seguito non manda due
        // messaggi alle stesse persone.
        if ($inCorso > 0) {
            return [Text::plural('COM_CIRCOLARI_AVVISO_GIA_IN_CORSO', $inCorso), 'warning'];
        }

        $circolare   = $this->circolare($db, $id);
        $destinatari = $circolare ? $this->destinatari($db, $id) : [];

        if (!$destinatari) {
            return [Text::_('COM_CIRCOLARI_AVVISO_SENZA_DESTINATARI'), 'warning'];
        }

        [$oggetto, $testo] = $this->messaggio($db, $circolare);

        try {
            $coda->accoda($id, (int) $utente->id, $oggetto, $testo, $destinatari);
        } catch (\Throwable $errore) {
            Log::add('Circolare ' . $id . ': avviso non messo in coda (' . $errore->getMessage() . ')', Log::WARNING, 'com_circolari');

            return [Text::_('COM_CIRCOLARI_AVVISO_NON_IN_CODA'), 'error'];
        }

        $messaggio = Text::plural('COM_CIRCOLARI_N_AVVISI_IN_CODA', \count($destinatari));

        // Se su questo sito la coda non puo' partire, chi pubblica lo deve sapere adesso.
        if ($coda->invioFermo()) {
            return [$messaggio . ' ' . Text::_('COM_CIRCOLARI_AVVISI_FERMO_AL_SALVATAGGIO'), 'warning'];
        }

        return [$messaggio, 'message'];
    }

    /**
     * Oggetto e testo dell'avviso di una circolare, con i segnaposto gia' sostituiti.
     *
     * Resta da sostituire solo {NOME}, nel testo: e' diverso per ogni destinatario, e lo
     * mette la coda quando spedisce.
     *
     * @return  array{0: string, 1: string}  Oggetto e testo
     */
    private function messaggio(DatabaseInterface $db, \stdClass $circolare): array
    {
        $id       = (int) $circolare->id;
        $tipo     = $this->tipoDiFirma($db, (int) $circolare->tipologia_firma_id);
        $scadenza = !empty($circolare->scadenza)
            ? HTMLHelper::_('date', $circolare->scadenza, Text::_('DATE_FORMAT_LC2'))
            : '-';

        // Tre livelli, dal piu' vicino alla circolare al piu' generale: il tipo di firma, le
        // Opzioni del componente, il file di lingua.
        $oggetto = self::primoScritto(
            (string) ($tipo->email_subject ?? ''),
            OpzioniHelper::oggettoAvviso(),
            Text::_('COM_CIRCOLARI_MAIL_OGGETTO_PREDEFINITO')
        );

        $testo = self::primoScritto(
            (string) ($tipo->email_body ?? ''),
            OpzioniHelper::testoAvviso(),
            str_replace('\n', "\n", Text::_('COM_CIRCOLARI_MAIL_TESTO_PREDEFINITO'))
        );

        $dirigente = self::primoScritto((string) ($tipo->dirigente_nome ?? ''), OpzioniHelper::firmaAvviso());

        $segnaposto = [
            '{TITOLO}'    => (string) $circolare->title,
            '{SCADENZA}'  => $scadenza,
            '{LINK}'      => $this->indirizzoPubblico($id, (int) $circolare->catid),
            '{DIRIGENTE}' => $dirigente,
        ];

        return [
            // Un a capo nell'oggetto spezzerebbe l'intestazione del messaggio.
            MailHelper::cleanSubject(self::riempi($oggetto, $segnaposto + ['{NOME}' => ''])),
            self::riempi($testo, $segnaposto),
        ];
    }

    /**
     * Mette i valori al posto dei segnaposto, in un solo passaggio: un valore che contenesse
     * a sua volta un segnaposto (un titolo con dentro «{LINK}») resta scritto com'e'.
     *
     * @param   string                 $modello  Il testo con i segnaposto
     * @param   array<string, string>  $valori   Segnaposto e valore
     *
     * @return  string
     */
    private static function riempi(string $modello, array $valori): string
    {
        return strtr($modello, $valori);
    }

    /**
     * I testi predefiniti e i messaggi stanno nella lingua dell'amministrazione: l'avviso
     * parte anche dal modulo del sito, dove quel file non e' caricato.
     */
    private function caricaLingua(): void
    {
        Factory::getApplication()->getLanguage()->load('com_circolari', JPATH_ADMINISTRATOR . '/components/com_circolari');
    }

    /**
     * Il primo testo non vuoto fra quelli dati, o una stringa vuota.
     */
    private static function primoScritto(string ...$testi): string
    {
        foreach ($testi as $testo) {
            if (trim($testo) !== '') {
                return $testo;
            }
        }

        return '';
    }

    private function circolare(DatabaseInterface $db, int $id): ?\stdClass
    {
        $query = $db->createQuery()
            ->select($db->quoteName(['id', 'catid', 'title', 'tipologia_firma_id', 'scadenza']))
            ->from($db->quoteName('#__circolari'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        return $db->setQuery($query)->loadObject() ?: null;
    }

    private function tipoDiFirma(DatabaseInterface $db, int $idTipo): ?\stdClass
    {
        if ($idTipo <= 0) {
            return null;
        }

        $query = $db->createQuery()
            ->select($db->quoteName(['email_subject', 'email_body', 'dirigente_nome']))
            ->from($db->quoteName('#__circolari_firmetipi'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $idTipo, ParameterType::INTEGER);

        return $db->setQuery($query)->loadObject() ?: null;
    }

    /**
     * I destinatari dell'avviso, senza doppioni.
     *
     * Per un utente si restituisce il numero, non l'indirizzo: la coda lo legge quando
     * spedisce, cosi' non resta una copia degli indirizzi in un'altra tabella. Per una
     * lista di distribuzione si restituisce l'indirizzo, che viene dalle Opzioni.
     *
     * @return  array<int, array{user_id: int, indirizzo: string}>
     */
    private function destinatari(DatabaseInterface $db, int $idCircolare): array
    {
        $query = $db->createQuery()
            ->select($db->quoteName('usergroup_id'))
            ->from($db->quoteName('#__circolari_usergroups'))
            ->where($db->quoteName('circolare_id') . ' = :id')
            ->bind(':id', $idCircolare, ParameterType::INTEGER);

        $gruppi = array_map('intval', $db->setQuery($query)->loadColumn() ?: []);

        if (!$gruppi) {
            return [];
        }

        $liste       = $this->indirizziDiLista();
        $destinatari = [];
        $aiSingoli   = [];

        foreach ($gruppi as $gruppo) {
            if (isset($liste[$gruppo])) {
                $destinatari[strtolower($liste[$gruppo])] = ['user_id' => 0, 'indirizzo' => $liste[$gruppo]];
            } else {
                $aiSingoli[] = $gruppo;
            }
        }

        if ($aiSingoli) {
            $query = $db->createQuery()
                ->select('DISTINCT ' . $db->quoteName('u.id') . ', ' . $db->quoteName('u.email'))
                ->from($db->quoteName('#__users', 'u'))
                ->join('INNER', $db->quoteName('#__user_usergroup_map', 'm'), $db->quoteName('m.user_id') . ' = ' . $db->quoteName('u.id'))
                ->whereIn($db->quoteName('m.group_id'), $aiSingoli)
                ->where($db->quoteName('u.block') . ' = 0')
                ->where($db->quoteName('u.email') . ' <> ' . $db->quote(''))
                ->order($db->quoteName('u.id') . ' ASC');

            foreach ($db->setQuery($query)->loadObjectList() ?: [] as $utente) {
                $indirizzo = trim((string) $utente->email);

                if (!MailHelper::isEmailAddress($indirizzo)) {
                    continue;
                }

                // Un indirizzo solo una volta: chi e' gia' raggiunto da una lista, o ha lo
                // stesso indirizzo di un altro utente, non riceve due messaggi.
                $destinatari[strtolower($indirizzo)] ??= ['user_id' => (int) $utente->id, 'indirizzo' => ''];
            }
        }

        return array_values($destinatari);
    }

    /**
     * Gli indirizzi di lista definiti nelle Opzioni: numero del gruppo => indirizzo.
     *
     * @return  array<int, string>
     */
    private function indirizziDiLista(): array
    {
        $righe = ComponentHelper::getParams('com_circolari')->get('indirizzi_gruppo', []);
        $liste = [];

        foreach ((array) $righe as $riga) {
            $riga      = (array) $riga;
            $gruppo    = (int) ($riga['gruppo'] ?? 0);
            $indirizzo = trim((string) ($riga['email'] ?? ''));

            if ($gruppo > 0 && MailHelper::isEmailAddress($indirizzo)) {
                $liste[$gruppo] = $indirizzo;
            }
        }

        return $liste;
    }

    /**
     * L'indirizzo completo della circolare sul sito pubblico.
     *
     * Lo costruisce il router del sito, che sa quale voce di menu usare: l'avviso parte
     * dall'amministrazione, ma chi lo riceve deve arrivare sul sito.
     */
    private function indirizzoPubblico(int $id, int $idCategoria): string
    {
        return Route::link(
            'site',
            'index.php?option=com_circolari&view=circolare&id=' . $id . '&catid=' . $idCategoria,
            false,
            Route::TLS_IGNORE,
            true
        );
    }
}

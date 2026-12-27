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
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\Mail\MailHelper;
use Joomla\CMS\Router\Route;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * L'avviso via email ai destinatari di una circolare.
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
 * {TITOLO}, {SCADENZA}, {LINK}, {DIRIGENTE}. Se il tipo non li definisce si usano quelli
 * predefiniti del file di lingua.
 */
class Notifier
{
    /**
     * Invia l'avviso per una circolare.
     *
     * @param   int    $id    Numero della circolare
     * @param   array  $opts  onlyIfFirmaObbligatoria: se vero (predefinito) avvisa solo
     *                        quando la firma e' obbligatoria
     *
     * @return  int  Quanti messaggi sono partiti
     */
    public function sendForCircolare(int $id, array $opts = []): int
    {
        $soloSeObbligatoria = (bool) ($opts['onlyIfFirmaObbligatoria'] ?? true);

        $db        = Factory::getContainer()->get(DatabaseInterface::class);
        $circolare = $this->circolare($db, $id);

        if (!$circolare) {
            return 0;
        }

        if ($soloSeObbligatoria && (int) $circolare->firma_obbligatoria !== 1) {
            return 0;
        }

        $destinatari = $this->destinatari($db, $id);

        if (!$destinatari) {
            return 0;
        }

        // I testi predefiniti stanno nella lingua dell'amministrazione: l'avviso parte anche
        // dal modulo del sito, dove quel file non e' caricato.
        Factory::getApplication()->getLanguage()->load('com_circolari', JPATH_ADMINISTRATOR . '/components/com_circolari');

        $tipo      = $this->tipoDiFirma($db, (int) $circolare->tipologia_firma_id);
        $dirigente = (string) ($tipo->dirigente_nome ?? '');
        $scadenza  = !empty($circolare->scadenza)
            ? HTMLHelper::_('date', $circolare->scadenza, Text::_('DATE_FORMAT_LC2'))
            : '-';

        $oggetto = trim((string) ($tipo->email_subject ?? '')) !== ''
            ? (string) $tipo->email_subject
            : Text::_('COM_CIRCOLARI_MAIL_OGGETTO_PREDEFINITO');

        $testo = trim((string) ($tipo->email_body ?? '')) !== ''
            ? (string) $tipo->email_body
            : str_replace('\n', "\n", Text::_('COM_CIRCOLARI_MAIL_TESTO_PREDEFINITO'));

        $segnaposto = [
            '{TITOLO}'    => (string) $circolare->title,
            '{SCADENZA}'  => $scadenza,
            '{LINK}'      => $this->indirizzoPubblico($id, (int) $circolare->catid),
            '{DIRIGENTE}' => $dirigente,
        ];

        // Un a capo nell'oggetto spezzerebbe l'intestazione del messaggio.
        $oggetto = MailHelper::cleanSubject(strtr($oggetto, $segnaposto + ['{NOME}' => '']));

        $app     = Factory::getApplication();
        $fabbrica = Factory::getContainer()->get(MailerFactoryInterface::class);
        $partiti = 0;

        foreach ($destinatari as $destinatario) {
            try {
                $messaggio = $fabbrica->createMailer();
                $messaggio->setSender([(string) $app->get('mailfrom'), (string) $app->get('fromname')]);
                $messaggio->addRecipient($destinatario['email']);
                $messaggio->setSubject($oggetto);
                $messaggio->isHtml(false);
                $messaggio->setBody(strtr($testo, $segnaposto + ['{NOME}' => $destinatario['nome']]));

                if ($messaggio->send() === true) {
                    $partiti++;
                }
            } catch (\Throwable $errore) {
                // Un indirizzo che non funziona non deve fermare gli altri: si annota e si
                // prosegue. Nel registro non finisce l'indirizzo, solo il motivo.
                Log::add('Circolare ' . $id . ': avviso non inviato (' . $errore->getMessage() . ')', Log::WARNING, 'com_circolari');
            }
        }

        return $partiti;
    }

    private function circolare(DatabaseInterface $db, int $id): ?\stdClass
    {
        $query = $db->createQuery()
            ->select($db->quoteName(['id', 'catid', 'title', 'firma_obbligatoria', 'tipologia_firma_id', 'scadenza']))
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
     * @return  array<int, array{email: string, nome: string}>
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
                $destinatari[strtolower($liste[$gruppo])] = ['email' => $liste[$gruppo], 'nome' => ''];
            } else {
                $aiSingoli[] = $gruppo;
            }
        }

        if ($aiSingoli) {
            $query = $db->createQuery()
                ->select('DISTINCT ' . $db->quoteName('u.id') . ', ' . $db->quoteName('u.name') . ', ' . $db->quoteName('u.email'))
                ->from($db->quoteName('#__users', 'u'))
                ->join('INNER', $db->quoteName('#__user_usergroup_map', 'm'), $db->quoteName('m.user_id') . ' = ' . $db->quoteName('u.id'))
                ->whereIn($db->quoteName('m.group_id'), $aiSingoli)
                ->where($db->quoteName('u.block') . ' = 0')
                ->where($db->quoteName('u.email') . ' <> ' . $db->quote(''));

            foreach ($db->setQuery($query)->loadObjectList() ?: [] as $utente) {
                $indirizzo = trim((string) $utente->email);

                if (!MailHelper::isEmailAddress($indirizzo)) {
                    continue;
                }

                $destinatari[strtolower($indirizzo)] ??= ['email' => $indirizzo, 'nome' => (string) $utente->name];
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

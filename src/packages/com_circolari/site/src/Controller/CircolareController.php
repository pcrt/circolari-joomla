<?php

/**
 * @package    Com_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace Pcrt\Component\Circolari\Site\Controller;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\Router\Route;
use Joomla\Database\DatabaseInterface;
use Pcrt\Component\Circolari\Administrator\Helper\AllegatiHelper;
use Pcrt\Component\Circolari\Administrator\Helper\CsvHelper;
use Pcrt\Component\Circolari\Administrator\Service\CodaAvvisi;
use Pcrt\Component\Circolari\Administrator\Service\Notifier;
use Pcrt\Component\Circolari\Site\Helper\RouteHelper;
use Pcrt\Component\Circolari\Site\Service\Caricamenti;

/**
 * Le azioni del sito su una circolare: inserirla, modificarla, firmarla, scaricare le firme,
 * riprovare un avviso via email.
 *
 * Inserimento e modifica seguono la strada dell'amministrazione: stesso modulo, stesse
 * regole, stesso salvataggio. Qui si aggiungono solo i file caricati dal modulo del sito.
 */
class CircolareController extends FormController
{
    /**
     * @var string
     */
    protected $view_item = 'form';

    /**
     * @var string
     */
    protected $view_list = 'circolari';

    /**
     * La circolare appena salvata e la sua categoria: servono per tornare alla sua pagina.
     */
    private int $salvata = 0;

    private int $categoriaSalvata = 0;

    public function getModel($name = 'Form', $prefix = 'Site', $config = ['ignore_request' => true])
    {
        return parent::getModel($name, $prefix, $config);
    }

    /**
     * Inserisce chi ha il permesso di creare.
     */
    protected function allowAdd($data = [])
    {
        return $this->app->getIdentity()->authorise('core.create', 'com_circolari');
    }

    /**
     * Modifica chi ha il permesso di modificare, oppure l'autore se puo' modificare le proprie.
     */
    protected function allowEdit($data = [], $key = 'id')
    {
        $utente = $this->app->getIdentity();

        if ($utente->authorise('core.edit', 'com_circolari')) {
            return true;
        }

        $id = (int) ($data[$key] ?? 0);

        if ($id > 0 && !$utente->guest && $utente->authorise('core.edit.own', 'com_circolari')) {
            $circolare = $this->getModel()->getItem($id);

            return $circolare && (int) ($circolare->created_by ?? 0) === (int) $utente->id;
        }

        return false;
    }

    /**
     * Salva la circolare inviata dal modulo del sito.
     *
     * Prima si controllano i file, senza scriverne nessuno; poi si controlla il resto del
     * modulo; solo a quel punto i file vanno al loro posto e il salvataggio prosegue per la
     * strada normale. Un invio rifiutato non lascia niente sul disco ne' nel database.
     */
    public function save($key = null, $urlVar = null)
    {
        $this->checkToken();
        $this->lingueDelModulo();

        $input      = $this->input;
        $id         = $input->getInt('id', 0);
        $dati       = (array) $input->post->get('jform', [], 'array');
        $dati['id'] = $id;

        // Chi non puo' salvare viene respinto dal controller del core, con il suo messaggio.
        if (!$this->allowSave($dati, 'id')) {
            return parent::save($key, $urlVar);
        }

        $modello = $this->getModel();
        $attuale = $id > 0 ? $modello->getItem($id) : null;
        $db      = Factory::getContainer()->get(DatabaseInterface::class);

        $copertina = (string) ($attuale->image ?? '');
        $allegati  = $id > 0 ? AllegatiHelper::allegati($db, $id) : [];

        // Dal modulo non arrivano mai percorsi di file: copertina e allegati li decide questo
        // controller. Finche' i file nuovi non sono al loro posto valgono quelli di prima.
        $dati['image']       = $copertina;
        $dati['attachments'] = array_map(
            static fn (array $allegato): array => ['path' => $allegato['path'], 'title' => $allegato['title']],
            $allegati
        );

        $form = $modello->getForm($dati, false);

        if (!$form) {
            return parent::save($key, $urlVar);
        }

        $file = new Caricamenti();

        try {
            $esito = $file->prepara($input, $copertina, $allegati);
        } catch (\RuntimeException $errore) {
            return $this->tornaAlModulo($form, $id, $dati, $errore->getMessage());
        }

        $completi                = $dati;
        $completi['image']       = $esito['image'];
        $completi['attachments'] = $esito['attachments'];

        if ($modello->validate($form, $completi) === false) {
            // Il modulo non e' valido: lo dice a chi compila il controller del core, che
            // ripete il controllo sui dati di prima. Nessun file e' stato scritto.
            $input->post->set('jform', $dati);

            return parent::save($key, $urlVar);
        }

        try {
            $file->esegui();
        } catch (\RuntimeException $errore) {
            $file->annulla();

            return $this->tornaAlModulo($form, $id, $dati, $errore->getMessage());
        }

        $input->post->set('jform', $completi);

        if (!parent::save($key, $urlVar)) {
            // La circolare non e' stata salvata: i file appena caricati non servono a nessuno.
            $file->annulla();

            return false;
        }

        // Dopo il salvataggio si torna alla pagina della circolare, non all'elenco.
        if ($this->salvata > 0) {
            $this->setRedirect(Route::_(RouteHelper::circolare($this->salvata, $this->categoriaSalvata), false));
        }

        return true;
    }

    /**
     * Dopo un salvataggio riuscito: si annota quale circolare e' stata salvata e, se chi
     * salva lo ha chiesto, parte l'avviso via email.
     *
     * @param   BaseDatabaseModel  $model      Il modello che ha salvato
     * @param   array              $validData  I dati salvati
     *
     * @return  void
     */
    protected function postSaveHook(BaseDatabaseModel $model, $validData = [])
    {
        $this->salvata          = (int) $model->getState($model->getName() . '.id');
        $this->categoriaSalvata = (int) ($validData['catid'] ?? 0);

        // Chi non puo' pubblicare lo deve sapere: la circolare e' salvata, ma sul sito non
        // si vede finche' non la pubblica chi ne ha il permesso.
        if ($this->salvata > 0 && !$this->app->getIdentity()->authorise('core.edit.state', 'com_circolari')) {
            $circolare = $model->getItem($this->salvata);

            if ($circolare && (int) $circolare->state !== 1) {
                $this->app->enqueueMessage(Text::_('COM_CIRCOLARI_MODULO_DA_PUBBLICARE'), 'info');
            }
        }

        // «Invia l'avviso» non e' un dato della circolare: il modulo lo scarta prima del
        // salvataggio, quindi si legge dalla richiesta.
        $input     = $this->input;
        $richiesta = (array) $input->post->get('jform', [], 'array');

        if ($this->salvata <= 0 || (int) ($richiesta['notify'] ?? 0) !== 1) {
            return;
        }

        // Se si puo' mandare lo decide il servizio degli avvisi: permesso di chi salva,
        // circolare in pubblicazione.
        [$messaggio, $tipo] = (new Notifier())->avvisoChiesto($this->salvata, $this->app->getIdentity());

        $this->app->enqueueMessage($messaggio, $tipo);
    }

    /**
     * Abbandona il modulo: chi stava modificando torna alla circolare, chi inseriva all'elenco.
     */
    public function cancel($key = null)
    {
        $input = $this->input;
        $id    = $input->getInt('id', 0);
        $esito = parent::cancel($key);

        $this->setRedirect(Route::_($id > 0 ? RouteHelper::circolare($id) : RouteHelper::elenco(), false));

        return $esito;
    }

    /**
     * Registra la firma dell'utente su una circolare.
     *
     * Tutte le regole (destinatario, scadenza, pulsante del tipo giusto, una firma sola)
     * le controlla il modello: il fatto che la pagina mostri o no i pulsanti non conta.
     *
     * @return  void
     */
    public function firma(): void
    {
        $this->checkToken();

        $input    = $this->input;
        $id       = $input->post->getInt('id', 0);
        $pulsante = $input->post->getInt('pulsante', 0);
        $pagina   = Route::_(RouteHelper::circolare($id), false);

        if ($this->app->getIdentity()->guest) {
            // Alla pagina di accesso va l'indirizzo interno (index.php?option=...), non $pagina:
            // quello gia' passato da Route::_() comincia con una barra, Joomla non lo riconosce
            // come indirizzo del sito e dopo l'accesso manderebbe al profilo.
            $this->setMessage(Text::_('COM_CIRCOLARI_ERRORE_FIRMA_ACCESSO'), 'warning');
            $this->setRedirect(RouteHelper::accesso($id > 0 ? RouteHelper::circolare($id) : RouteHelper::elenco()));

            return;
        }

        /** @var \Pcrt\Component\Circolari\Site\Model\CircolareModel $modello */
        $modello = $this->getModel('Circolare', 'Site', ['ignore_request' => true]);

        try {
            $modello->firma($id, $pulsante);
            $this->setMessage(Text::_('COM_CIRCOLARI_FIRMA_REGISTRATA'));
        } catch (\RuntimeException $errore) {
            $this->setMessage($errore->getMessage(), $errore->getCode() === 409 ? 'warning' : 'error');
        } catch (\Exception $errore) {
            // La circolare non esiste o non e' visibile: non c'e' una pagina a cui tornare.
            $this->setMessage($errore->getMessage(), 'error');
            $pagina = Route::_(RouteHelper::elenco(), false);
        }

        $this->setRedirect($pagina);
    }

    /**
     * Scarica le firme di una circolare come file CSV. Solo per chi ha il permesso di
     * vedere le firme.
     *
     * @return  void
     */
    public function esportaFirme(): void
    {
        $this->checkToken('get');

        if (!$this->app->getIdentity()->authorise('circolari.firme', 'com_circolari')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $this->lingueDelModulo();

        $input = $this->input;
        $id    = $input->getInt('id', 0);

        /** @var \Pcrt\Component\Circolari\Site\Model\CircolareModel $modello */
        $modello = $this->getModel('Circolare', 'Site', ['ignore_request' => true]);
        $righe   = [];

        foreach ($modello->getFirme($id) as $firma) {
            $righe[] = [
                $firma->id,
                $firma->user_id,
                $firma->user_name,
                $firma->username,
                $firma->email,
                $firma->scelta_label ?? '',
                HTMLHelper::_('date', $firma->data_firma, 'Y-m-d H:i'),
            ];
        }

        CsvHelper::scarica(
            $this->app,
            'firme-circolare-' . $id . '-' . date('Ymd-His') . '.csv',
            [
                Text::_('JGRID_HEADING_ID'),
                Text::_('COM_CIRCOLARI_REPORT_ID_UTENTE'),
                Text::_('COM_CIRCOLARI_REPORT_NOME'),
                Text::_('COM_CIRCOLARI_REPORT_USERNAME'),
                Text::_('COM_CIRCOLARI_REPORT_EMAIL'),
                Text::_('COM_CIRCOLARI_REPORT_SCELTA'),
                Text::_('COM_CIRCOLARI_REPORT_DATA_FIRMA'),
            ],
            $righe
        );
    }

    /**
     * Rimette in coda i messaggi non riusciti dell'ultimo avviso di una circolare.
     *
     * Chi pubblica dal sito non entra nell'amministrazione: l'esito dell'avviso lo vede
     * nella pagina della circolare, e da li' puo' riprovare. Vale la regola di chi chiede
     * l'avviso: il permesso di inviare gli avvisi e quello di modificare questa circolare.
     *
     * @return  void
     */
    public function riprovaAvvisi(): void
    {
        $this->checkToken();

        $input = $this->input;
        $id    = $input->post->getInt('id', 0);

        /** @var \Pcrt\Component\Circolari\Site\Model\CircolareModel $modello */
        $modello = $this->getModel('Circolare', 'Site', ['ignore_request' => true]);

        // Una circolare che non esiste, o che chi chiede non puo' vedere, e' un errore 404.
        $circolare = $modello->getItem($id);

        if (!$this->app->getIdentity()->authorise('circolari.avvisi', 'com_circolari') || !$modello->puoModificare($circolare)) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $this->lingueDelModulo();

        $coda   = new CodaAvvisi();
        $avviso = $coda->ultimo($id);
        $quanti = $avviso ? $coda->riprova([(int) $avviso->id]) : 0;

        $this->setMessage(Text::plural('COM_CIRCOLARI_N_AVVISI_RIMESSI_IN_CODA', $quanti), $quanti > 0 ? 'message' : 'info');
        $this->setRedirect(Route::_(RouteHelper::circolare($id), false));
    }

    /**
     * Il modulo del sito e' quello dell'amministrazione: etichette e messaggi stanno nel suo
     * file di lingua, che sul sito va caricato a mano.
     */
    private function lingueDelModulo(): void
    {
        $this->app->getLanguage()->load('com_circolari', JPATH_ADMINISTRATOR . '/components/com_circolari');
    }

    /**
     * Rimanda al modulo con un messaggio di errore, senza perdere cio' che era stato scritto.
     *
     * Le date si conservano gia' convertite in UTC, come fa il controller del core: il
     * campo le riconverte quando le mostra, e senza questo passaggio l'ora slitterebbe a
     * ogni invio respinto.
     */
    private function tornaAlModulo(Form $form, int $id, array $dati, string $messaggio): bool
    {
        $filtrati = $form->filter($dati);

        foreach ($form->getFieldset() as $campo) {
            if ($campo->type === 'Calendar' && isset($filtrati[$campo->fieldname])) {
                $dati[$campo->fieldname] = $filtrati[$campo->fieldname];
            }
        }

        $this->app->setUserState('com_circolari.edit.circolare.data', $dati);
        $this->setMessage($messaggio, 'error');
        $this->setRedirect(
            Route::_('index.php?option=com_circolari&view=form' . $this->getRedirectToItemAppend($id, 'id'), false)
        );

        return false;
    }
}

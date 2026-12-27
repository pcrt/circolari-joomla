<?php

/**
 * @package    Com_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace Pcrt\Component\Circolari\Site\View\Circolare;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Pcrt\Component\Circolari\Administrator\Helper\AvvisiHelper;
use Pcrt\Component\Circolari\Administrator\Service\CodaAvvisi;
use Pcrt\Component\Circolari\Site\Helper\PaginaHelper;

/**
 * La pagina di una circolare.
 */
class HtmlView extends BaseHtmlView
{
    /**
     * @var object
     */
    protected $item;

    /**
     * @var \Joomla\Registry\Registry
     */
    protected $params;

    /**
     * @var array<int, array{id: int, path: string, title: string, ordering: int}>
     */
    protected $allegati = [];

    /**
     * I pulsanti del tipo di firma, se la circolare va firmata.
     *
     * @var object[]
     */
    protected $pulsanti = [];

    /**
     * Vero se la circolare va firmata.
     *
     * @var boolean
     */
    protected $firmaRichiesta = false;

    /**
     * Vero se chi guarda e' fra i destinatari che devono firmare.
     *
     * @var boolean
     */
    protected $puoFirmare = false;

    /**
     * Vero finche' il termine per firmare non e' passato.
     *
     * @var boolean
     */
    protected $firmaAperta = false;

    /**
     * La firma che chi guarda ha gia' messo, se c'e'.
     *
     * @var object|null
     */
    protected $firma;

    /**
     * Le firme ricevute: solo per chi ha il permesso di vederle.
     *
     * @var object[]
     */
    protected $firme = [];

    /**
     * Vero se chi guarda ha il permesso di vedere le firme.
     *
     * @var boolean
     */
    protected $puoVedereFirme = false;

    /**
     * @var boolean
     */
    protected $puoModificare = false;

    /**
     * @var boolean
     */
    protected $ospite = true;

    /**
     * L'ultimo avviso via email di questa circolare: solo per chi potrebbe chiederne uno,
     * cioe' ha il permesso di inviare gli avvisi e puo' modificare la circolare.
     *
     * @var object|null
     */
    protected $avviso;

    /**
     * Le classi CSS in piu' per il contenitore della pagina, precedute da uno spazio.
     *
     * @var string
     */
    protected $classi = '';

    public function display($tpl = null): void
    {
        $utente = $this->getCurrentUser();

        /** @var \Pcrt\Component\Circolari\Site\Model\CircolareModel $modello */
        $modello = $this->getModel();

        $this->params = $modello->getState()->get('params');
        $this->item   = $modello->getItem();

        $id = (int) $this->item->id;

        $this->ospite         = (bool) $utente->guest;
        $this->allegati       = $modello->getAllegati($id);
        $this->puoVedereFirme = $utente->authorise('circolari.firme', 'com_circolari');
        $this->puoModificare  = $modello->puoModificare($this->item);
        $this->firmaRichiesta = (int) $this->item->firma_obbligatoria === 1;

        if ($this->firmaRichiesta) {
            $this->pulsanti    = $modello->getPulsanti((int) $this->item->tipologia_firma_id);
            $this->puoFirmare  = $modello->puoFirmare($this->item);
            $this->firmaAperta = $modello->firmaAperta($this->item);
            $this->firma       = $this->ospite ? null : $modello->getFirmaUtente($id, (int) $utente->id);
            $this->firme       = $this->puoVedereFirme ? $modello->getFirme($id) : [];
        }

        // Chi pubblica dal sito vede qui com'e' andato l'avviso: nell'amministrazione, dove
        // c'e' la pagina degli avvisi, puo' non entrare mai.
        if ($this->puoModificare && $utente->authorise('circolari.avvisi', 'com_circolari')) {
            $this->avviso = (new CodaAvvisi())->ultimo($id);

            if ($this->avviso) {
                AvvisiHelper::caricaLingua();
            }
        }

        // Si contano le letture degli utenti che hanno fatto l'accesso: e' il numero che
        // interessa a chi scrive una circolare per il personale.
        if (!$this->ospite) {
            $modello->hit($id);
        }

        $this->preparaDocumento();

        $this->classi = PaginaHelper::classi();

        parent::display($tpl);
    }

    /**
     * Titolo della pagina e briciole di pane.
     */
    private function preparaDocumento(): void
    {
        $app    = Factory::getApplication();
        $attiva = $app->getMenu()->getActive();

        $dallaVoce = $attiva
            && $attiva->component === 'com_circolari'
            && ($attiva->query['view'] ?? '') === 'circolare'
            && (int) ($attiva->query['id'] ?? 0) === (int) $this->item->id;

        if ($dallaVoce && $this->params->get('page_title')) {
            $this->setDocumentTitle((string) $this->params->get('page_title'));
        } else {
            $this->setDocumentTitle((string) $this->item->title);
        }

        if (!$dallaVoce) {
            $app->getPathway()->addItem($this->item->title);
        }

        if ($dallaVoce && $this->params->get('robots')) {
            $this->getDocument()->setMetaData('robots', $this->params->get('robots'));
        }

        // Una circolare che il pubblico non vede non deve finire nei motori di ricerca.
        if (empty($this->item->pubblica)) {
            $this->getDocument()->setMetaData('robots', 'noindex, nofollow');
        }
    }
}

<?php

/**
 * @package    Com_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace Pcrt\Component\Circolari\Administrator\View\Avvisi;

\defined('_JEXEC') or die;

use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Helper\ContentHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Pcrt\Component\Circolari\Administrator\Service\CodaAvvisi;

/**
 * Gli avvisi via email: che cosa e' stato chiesto, com'e' andata, che cosa e' ancora in coda.
 */
class HtmlView extends BaseHtmlView
{
    /**
     * @var \Joomla\CMS\Form\Form|null
     */
    public $filterForm;

    /**
     * @var array
     */
    public $activeFilters = [];

    /**
     * @var array
     */
    protected $items = [];

    /**
     * @var \Joomla\CMS\Pagination\Pagination
     */
    protected $pagination;

    /**
     * @var \Joomla\Registry\Registry
     */
    protected $state;

    /**
     * I destinatari non raggiunti degli avvisi della pagina: numero dell'avviso => elenco.
     *
     * @var array<int, object[]>
     */
    protected $nonRaggiunti = [];

    /**
     * Perche' la coda non sta partendo, se non sta partendo: chiavi di lingua.
     *
     * @var string[]
     */
    protected $fermo = [];

    public function display($tpl = null): void
    {
        // Qui si vede chi non ha ricevuto un messaggio, e da qui si fermano e si rilanciano
        // gli invii: gestire le circolari non basta.
        if (!$this->getCurrentUser()->authorise('circolari.avvisi', 'com_circolari')) {
            throw new NotAllowed(Text::_('COM_CIRCOLARI_ERRORE_PERMESSO_AVVISI'), 403);
        }

        /** @var \Pcrt\Component\Circolari\Administrator\Model\AvvisiModel $modello */
        $modello = $this->getModel();
        $modello->setUseExceptions(true);

        $this->items         = $modello->getItems() ?: [];
        $this->pagination    = $modello->getPagination();
        $this->state         = $modello->getState();
        $this->filterForm    = $modello->getFilterForm();
        $this->activeFilters = $modello->getActiveFilters();

        $conErrori = [];

        foreach ($this->items as $avviso) {
            if ((int) $avviso->falliti > 0) {
                $conErrori[] = (int) $avviso->id;
            }
        }

        $this->nonRaggiunti = $conErrori ? $modello->getNonRaggiunti($conErrori) : [];
        $this->fermo        = (new CodaAvvisi())->invioFermo(true);

        $this->addToolbar();

        parent::display($tpl);
    }

    protected function addToolbar(): void
    {
        $canDo   = ContentHelper::getActions('com_circolari');
        $toolbar = $this->getDocument()->getToolbar();

        ToolbarHelper::title(Text::_('COM_CIRCOLARI_TITOLO_AVVISI'), 'envelope');

        $toolbar->standardButton('invia', 'COM_CIRCOLARI_AVVISI_INVIA_ADESSO', 'avvisi.invia')
            ->icon('icon-envelope')
            ->listCheck(false);

        $toolbar->standardButton('riprova', 'COM_CIRCOLARI_AVVISI_RIPROVA', 'avvisi.riprova')
            ->icon('icon-refresh')
            ->listCheck(true);

        $toolbar->confirmButton('annulla', 'COM_CIRCOLARI_AVVISI_ANNULLA', 'avvisi.annulla')
            ->message('COM_CIRCOLARI_AVVISI_ANNULLA_CONFERMA')
            ->icon('icon-times')
            ->listCheck(true);

        if ($canDo->get('core.admin') || $canDo->get('core.options')) {
            $toolbar->preferences('com_circolari');
        }
    }
}

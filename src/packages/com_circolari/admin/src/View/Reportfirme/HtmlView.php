<?php

/**
 * @package    Com_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace Pcrt\Component\Circolari\Administrator\View\Reportfirme;

\defined('_JEXEC') or die;

use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Helper\ContentHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Toolbar\ToolbarHelper;

/**
 * Il report delle firme.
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

    public function display($tpl = null): void
    {
        // Le firme sono dati personali: gestire le circolari non basta per vederle.
        if (!$this->getCurrentUser()->authorise('circolari.firme', 'com_circolari')) {
            throw new NotAllowed(Text::_('COM_CIRCOLARI_ERRORE_PERMESSO_FIRME'), 403);
        }

        /** @var \Pcrt\Component\Circolari\Administrator\Model\ReportfirmeModel $modello */
        $modello = $this->getModel();
        $modello->setUseExceptions(true);

        $this->items         = $modello->getItems();
        $this->pagination    = $modello->getPagination();
        $this->state         = $modello->getState();
        $this->filterForm    = $modello->getFilterForm();
        $this->activeFilters = $modello->getActiveFilters();

        $this->addToolbar();

        parent::display($tpl);
    }

    protected function addToolbar(): void
    {
        $canDo   = ContentHelper::getActions('com_circolari');
        $toolbar = $this->getDocument()->getToolbar();

        ToolbarHelper::title(Text::_('COM_CIRCOLARI_TITOLO_REPORTFIRME'), 'list');

        // L'esportazione usa i filtri attivi in questo momento: scarica cio' che si vede,
        // per intero e non solo la pagina corrente.
        $toolbar->linkButton('download', 'COM_CIRCOLARI_REPORT_ESPORTA')
            ->url(Route::_('index.php?option=com_circolari&task=reportfirme.exportCsv&' . Session::getFormToken() . '=1'))
            ->icon('icon-download');

        if ($canDo->get('core.admin') || $canDo->get('core.options')) {
            $toolbar->preferences('com_circolari');
        }
    }
}

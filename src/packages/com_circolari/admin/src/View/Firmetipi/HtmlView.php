<?php

/**
 * @package    Com_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace Pcrt\Component\Circolari\Administrator\View\Firmetipi;

\defined('_JEXEC') or die;

use Joomla\CMS\Helper\ContentHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

/**
 * L'elenco dei tipi di firma.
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
        /** @var \Pcrt\Component\Circolari\Administrator\Model\FirmetipiModel $modello */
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

        ToolbarHelper::title(Text::_('COM_CIRCOLARI_TITOLO_FIRMETIPI'), 'pencil-alt');

        if ($canDo->get('core.create')) {
            $toolbar->addNew('firmatipo.add');
        }

        if ($canDo->get('core.edit.state') || $canDo->get('core.create')) {
            $dropdown = $toolbar->dropdownButton('status-group', 'JTOOLBAR_CHANGE_STATUS')
                ->toggleSplit(false)
                ->icon('icon-ellipsis-h')
                ->buttonClass('btn btn-action')
                ->listCheck(true);

            $childBar = $dropdown->getChildToolbar();

            if ($canDo->get('core.edit.state')) {
                $childBar->publish('firmetipi.publish')->listCheck(true);
                $childBar->unpublish('firmetipi.unpublish')->listCheck(true);
                $childBar->checkin('firmetipi.checkin')->listCheck(true);

                if ((int) $this->state->get('filter.published') !== -2) {
                    $childBar->trash('firmetipi.trash')->listCheck(true);
                }
            }

            if ($canDo->get('core.create')) {
                $childBar->standardButton('duplicate', 'JTOOLBAR_DUPLICATE', 'firmetipi.duplicate')
                    ->icon('icon-copy')
                    ->listCheck(true);
            }
        }

        if ((int) $this->state->get('filter.published') === -2 && $canDo->get('core.delete')) {
            $toolbar->delete('firmetipi.delete', 'JTOOLBAR_DELETE_FROM_TRASH')
                ->message('JGLOBAL_CONFIRM_DELETE')
                ->listCheck(true);
        }

        if ($canDo->get('core.admin') || $canDo->get('core.options')) {
            $toolbar->preferences('com_circolari');
        }
    }
}

<?php

/**
 * @package    Com_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace Pcrt\Component\Circolari\Administrator\View\Circolare;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Helper\ContentHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\Toolbar;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Pcrt\Component\Circolari\Administrator\Service\CodaAvvisi;

/**
 * Il modulo di una circolare.
 */
class HtmlView extends BaseHtmlView
{
    /**
     * @var \Joomla\CMS\Form\Form
     */
    protected $form;

    /**
     * @var object
     */
    protected $item;

    /**
     * @var \Joomla\Registry\Registry
     */
    protected $state;

    /**
     * L'ultimo avviso via email chiesto per questa circolare, se ce n'e' uno e se chi guarda
     * ha il permesso di inviare gli avvisi.
     *
     * @var object|null
     */
    protected $avviso;

    public function display($tpl = null): void
    {
        /** @var \Pcrt\Component\Circolari\Administrator\Model\CircolareModel $modello */
        $modello = $this->getModel();
        $modello->setUseExceptions(true);

        $this->form  = $modello->getForm();
        $this->item  = $modello->getItem();
        $this->state = $modello->getState();

        // Accanto all'interruttore «Invia l'avviso» si dice com'e' andato l'ultimo: chi sta
        // per chiederne un altro deve sapere se il precedente e' ancora in corso.
        if ((int) $this->item->id > 0 && $this->getCurrentUser()->authorise('circolari.avvisi', 'com_circolari')) {
            $this->avviso = (new CodaAvvisi())->ultimo((int) $this->item->id);
        }

        $this->addToolbar();

        parent::display($tpl);
    }

    protected function addToolbar(): void
    {
        Factory::getApplication()->getInput()->set('hidemainmenu', true);

        $user       = $this->getCurrentUser();
        $isNew      = (int) $this->item->id === 0;
        $checkedOut = !(\is_null($this->item->checked_out) || $this->item->checked_out == $user->id);
        $canDo      = ContentHelper::getActions('com_circolari');
        $toolbar    = $this->getDocument()->getToolbar();

        ToolbarHelper::title(
            Text::_($isNew ? 'COM_CIRCOLARI_TITOLO_CIRCOLARE_NUOVA' : 'COM_CIRCOLARI_TITOLO_CIRCOLARE_MODIFICA'),
            'file-alt'
        );

        $puoSalvare = !$checkedOut && ($canDo->get('core.edit') || $canDo->get('core.create'));

        if ($puoSalvare) {
            $toolbar->apply('circolare.apply');
        }

        $saveGroup = $toolbar->dropdownButton('save-group');
        $saveGroup->configure(
            static function (Toolbar $childBar) use ($puoSalvare, $checkedOut, $canDo, $isNew) {
                if ($puoSalvare) {
                    $childBar->save('circolare.save');
                }

                if (!$checkedOut && $canDo->get('core.create')) {
                    $childBar->save2new('circolare.save2new');
                }

                if (!$isNew && $canDo->get('core.create')) {
                    $childBar->save2copy('circolare.save2copy');
                }
            }
        );

        $toolbar->cancel('circolare.cancel', $isNew ? 'JTOOLBAR_CANCEL' : 'JTOOLBAR_CLOSE');
    }
}

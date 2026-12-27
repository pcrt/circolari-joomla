<?php

/**
 * @package    Mod_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace Pcrt\Module\Circolari\Site\Dispatcher;

\defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Dispatcher\AbstractModuleDispatcher;
use Joomla\CMS\Helper\HelperFactoryAwareInterface;
use Joomla\CMS\Helper\HelperFactoryAwareTrait;

/**
 * Prepara i dati del modulo e li passa al layout scelto.
 */
class Dispatcher extends AbstractModuleDispatcher implements HelperFactoryAwareInterface
{
    use HelperFactoryAwareTrait;

    /**
     * I dati per il layout; false per non mostrare nulla.
     *
     * @return  array|false
     */
    protected function getLayoutData()
    {
        // Il modulo legge le tabelle del componente e ne usa gli indirizzi: se il
        // componente e' disattivato non ha niente da mostrare.
        if (!ComponentHelper::isEnabled('com_circolari')) {
            return false;
        }

        $dati = parent::getLayoutData();

        /** @var \Pcrt\Module\Circolari\Site\Helper\CircolariHelper $aiuto */
        $aiuto = $this->getHelperFactory()->getHelper('CircolariHelper');

        $dati['circolari'] = $aiuto->getCircolari($dati['params'], $this->getApplication());

        if (!$dati['circolari'] && (int) $dati['params']->get('hide_empty', 0) === 1) {
            return false;
        }

        $dati['pulsante'] = $aiuto->getPulsante($dati['params']);

        return $dati;
    }
}

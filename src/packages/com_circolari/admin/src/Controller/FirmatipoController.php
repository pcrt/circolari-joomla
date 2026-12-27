<?php

/**
 * @package    Com_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace Pcrt\Component\Circolari\Administrator\Controller;

\defined('_JEXEC') or die;

use Joomla\CMS\MVC\Controller\FormController;

/**
 * Salvataggio di un tipo di firma.
 */
class FirmatipoController extends FormController
{
    /**
     * @var string
     */
    protected $view_list = 'firmetipi';

    /**
     * @var string
     */
    protected $view_item = 'firmatipo';
}

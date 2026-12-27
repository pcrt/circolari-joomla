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

use Joomla\CMS\MVC\Controller\BaseController;

/**
 * Il controller di ingresso dell'amministrazione: senza altre indicazioni apre l'elenco
 * delle circolari.
 */
class DisplayController extends BaseController
{
    /**
     * @var string
     */
    protected $default_view = 'circolari';
}

<?php

/**
 * @package    Com_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace Pcrt\Component\Circolari\Site\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Categories\Categories;

/**
 * L'albero delle categorie delle circolari, come lo vede il sito.
 *
 * Le categorie sono quelle di Joomla: qui si dice soltanto quale tabella contiene gli
 * elementi e quale colonna ne indica lo stato.
 */
class Category extends Categories
{
    public function __construct($options = [])
    {
        $options['table']      = '#__circolari';
        $options['extension']  = 'com_circolari';
        $options['statefield'] = 'state';

        parent::__construct($options);
    }
}

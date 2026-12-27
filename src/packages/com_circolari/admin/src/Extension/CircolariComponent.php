<?php

/**
 * @package    Com_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace Pcrt\Component\Circolari\Administrator\Extension;

\defined('_JEXEC') or die;

use Joomla\CMS\Categories\CategoryServiceInterface;
use Joomla\CMS\Categories\CategoryServiceTrait;
use Joomla\CMS\Component\Router\RouterServiceInterface;
use Joomla\CMS\Component\Router\RouterServiceTrait;
use Joomla\CMS\Extension\MVCComponent;

/**
 * Il componente Circolari Online.
 *
 * Le categorie sono quelle di Joomla (#__categories con extension = com_circolari): il
 * componente dichiara solo in quale tabella stanno le circolari, e la schermata delle
 * categorie sa contare quante ce ne sono in ciascuna.
 */
class CircolariComponent extends MVCComponent implements CategoryServiceInterface, RouterServiceInterface
{
    use CategoryServiceTrait;
    use RouterServiceTrait;

    /**
     * La tabella (senza prefisso) in cui contare gli elementi di una categoria.
     *
     * @param   string|null  $section  La sezione: il componente ne ha una sola
     *
     * @return  string
     */
    protected function getTableNameForSection(?string $section = null)
    {
        return 'circolari';
    }
}

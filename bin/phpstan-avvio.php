<?php

/**
 * @package    Pkg_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

// Le costanti che Joomla definisce all'avvio e che il codice del pacchetto usa. L'analisi
// statica (phpstan.neon.dist) legge il codice senza avviare Joomla: senza queste righe
// ogni JPATH_ROOT risulterebbe una costante sconosciuta. I valori non contano, conta che
// esistano e che siano stringhe.
$joomla = rtrim((string) getenv('JOOMLA'), '/') ?: '/joomla';

define('_JEXEC', 1);
define('JPATH_ROOT', $joomla);
define('JPATH_SITE', $joomla);
define('JPATH_BASE', $joomla);
define('JPATH_ADMINISTRATOR', $joomla . '/administrator');
define('JPATH_LIBRARIES', $joomla . '/libraries');
define('JPATH_PLUGINS', $joomla . '/plugins');
// La versione vera la sa solo il sito: phpstan.neon.dist la tratta come variabile.
define('JVERSION', '0.0.0');

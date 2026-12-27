<?php

/**
 * @package    Com_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace Pcrt\Component\Circolari\Site\Helper;

\defined('_JEXEC') or die;

/**
 * Gli indirizzi interni del componente, scritti in un posto solo.
 *
 * Restituiscono l'indirizzo «grezzo» (index.php?option=...): a trasformarlo in quello
 * leggibile pensa Route::_(), che chiama il router del componente.
 */
abstract class RouteHelper
{
    /**
     * La pagina di una circolare.
     *
     * Con alias e categoria il router non deve fare alcuna lettura per costruire l'indirizzo;
     * senza, li cerca da se'.
     */
    public static function circolare(int $id, int $categoria = 0, string $alias = ''): string
    {
        $link = 'index.php?option=com_circolari&view=circolare&id=' . $id . ($alias !== '' ? ':' . $alias : '');

        if ($categoria > 0) {
            $link .= '&catid=' . $categoria;
        }

        return $link;
    }

    /**
     * L'elenco delle circolari di una categoria; 0 vuol dire tutte.
     */
    public static function elenco(int $categoria = 0): string
    {
        return 'index.php?option=com_circolari&view=circolari&catid=' . $categoria;
    }

    /**
     * Il comando che apre il modulo: di modifica se c'e' un numero, altrimenti di inserimento.
     */
    public static function modulo(int $id = 0): string
    {
        return $id > 0
            ? 'index.php?option=com_circolari&task=circolare.edit&id=' . $id
            : 'index.php?option=com_circolari&task=circolare.add';
    }
}

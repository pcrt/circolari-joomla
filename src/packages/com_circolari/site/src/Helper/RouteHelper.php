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

use Joomla\CMS\Router\Route;

/**
 * Gli indirizzi interni del componente, scritti in un posto solo.
 *
 * Restituiscono l'indirizzo «grezzo» (index.php?option=...): a trasformarlo in quello
 * leggibile pensa Route::_(), che chiama il router del componente. Fa eccezione la pagina
 * di accesso, che esce gia' pronta: vedi accesso().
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

    /**
     * La pagina di accesso, con l'indirizzo a cui tornare dopo: gia' passata da Route::_(),
     * pronta per un reindirizzamento (in una pagina va ancora preparata per l'HTML).
     *
     * L'indirizzo di ritorno viaggia in base64 e si aggiunge dopo Route::_(), non prima:
     * Route::_() ricostruisce la query rimettendo in chiaro i valori, e un «+» del base64
     * lasciato in chiaro arriva alla pagina di accesso come spazio. Il ritorno andrebbe
     * perso, e chi entra si ritroverebbe sulla pagina iniziale invece che dov'era.
     *
     * @param   string  $ritorno  L'indirizzo a cui tornare dopo l'accesso: nella forma interna
     *                            (index.php?option=...) oppure completo di dominio. Un percorso
     *                            che comincia con la barra, come quelli che escono da Route::_(),
     *                            Joomla non lo riconosce come indirizzo del sito: dopo l'accesso
     *                            manderebbe al profilo.
     */
    public static function accesso(string $ritorno): string
    {
        $accesso = Route::_('index.php?option=com_users&view=login', false);

        return $accesso . (str_contains($accesso, '?') ? '&' : '?') . 'return=' . rawurlencode(base64_encode($ritorno));
    }
}

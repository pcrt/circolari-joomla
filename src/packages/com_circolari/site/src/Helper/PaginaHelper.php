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

use Joomla\CMS\Factory;
use Pcrt\Component\Circolari\Administrator\Helper\OpzioniHelper;

/**
 * Cio' che le pagine del sito hanno in comune.
 */
abstract class PaginaHelper
{
    /**
     * Le classi CSS da aggiungere al contenitore della pagina, precedute da uno spazio.
     *
     * Sono quelle scritte nelle Opzioni del componente, piu' la «Classe pagina» della voce
     * di menu attiva, se la voce e' di questo componente: quella di un'altra pagina (per
     * esempio la pagina iniziale, quando si arriva a una circolare da un modulo) e' stata
     * pensata per altro e qui non c'entra.
     *
     * @return  string  Per esempio « container»; stringa vuota se non ce ne sono
     */
    public static function classi(): string
    {
        $classi = OpzioniHelper::classiPagine();
        $attiva = Factory::getApplication()->getMenu()->getActive();

        if ($attiva && $attiva->component === 'com_circolari') {
            $classi = array_merge($classi, OpzioniHelper::classi((string) $attiva->getParams()->get('pageclass_sfx', '')));
        }

        $classi = array_values(array_unique($classi));

        // I nomi sono gia' fatti solo di caratteri innocui: la conversione e' una sicurezza in piu',
        // perche' le viste scrivono questo testo dentro un attributo senza altri passaggi.
        return $classi ? ' ' . htmlspecialchars(implode(' ', $classi), ENT_QUOTES, 'UTF-8') : '';
    }
}

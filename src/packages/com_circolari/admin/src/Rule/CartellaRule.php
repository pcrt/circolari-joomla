<?php

/**
 * @package    Com_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace Pcrt\Component\Circolari\Administrator\Rule;

\defined('_JEXEC') or die;

use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormRule;
use Joomla\CMS\Language\Text;
use Joomla\Registry\Registry;
use Pcrt\Component\Circolari\Administrator\Helper\OpzioniHelper;

/**
 * Controlla una cartella dei file caricati scritta nelle Opzioni.
 *
 * La cartella sta dentro quella delle immagini del sito e il suo nome e' fatto di lettere,
 * cifre, trattino e trattino basso. Un campo vuoto va bene: vale la cartella predefinita.
 */
class CartellaRule extends FormRule
{
    /**
     * @param   \SimpleXMLElement  $element  Il campo
     * @param   mixed              $value    Il valore scritto
     * @param   string|null        $group    Il gruppo del campo
     * @param   Registry|null      $input    Tutti i dati del modulo
     * @param   Form|null          $form     Il modulo
     *
     * @return  boolean|\UnexpectedValueException  Vero se la cartella va bene, altrimenti il motivo
     */
    public function test(\SimpleXMLElement $element, $value, $group = null, ?Registry $input = null, ?Form $form = null)
    {
        $scritta = trim((string) $value);

        if ($scritta === '' || OpzioniHelper::cartella($scritta) !== '') {
            return true;
        }

        return new \UnexpectedValueException(
            Text::sprintf('COM_CIRCOLARI_ERRORE_OPZIONE_CARTELLA', Text::_((string) $element['label']))
        );
    }
}

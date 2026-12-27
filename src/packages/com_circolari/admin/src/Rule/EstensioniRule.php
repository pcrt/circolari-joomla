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
 * Controlla l'elenco dei tipi di file scritto nelle Opzioni.
 *
 * Un tipo vietato o scritto male non viene tolto in silenzio: le Opzioni non si salvano e
 * chi le sta compilando legge quali voci non vanno. Altrimenti resterebbe convinto di aver
 * ammesso un tipo che il sito continua a rifiutare.
 */
class EstensioniRule extends FormRule
{
    /**
     * @param   \SimpleXMLElement  $element  Il campo
     * @param   mixed              $value    Il valore scritto
     * @param   string|null        $group    Il gruppo del campo
     * @param   Registry|null      $input    Tutti i dati del modulo
     * @param   Form|null          $form     Il modulo
     *
     * @return  boolean|\UnexpectedValueException  Vero se l'elenco va bene, altrimenti il motivo
     */
    public function test(\SimpleXMLElement $element, $value, $group = null, ?Registry $input = null, ?Form $form = null)
    {
        $rifiutate = [];

        foreach (preg_split('/[\s,;]+/', strtolower(trim((string) $value)), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $voce) {
            $tipo = ltrim($voce, '.');

            if (!preg_match('/^[a-z0-9]{1,10}$/', $tipo) || \in_array($tipo, OpzioniHelper::ESTENSIONI_VIETATE, true)) {
                $rifiutate[] = $voce;
            }
        }

        if (!$rifiutate) {
            return true;
        }

        // Le voci le ha scritte chi compila e il messaggio esce come HTML.
        $elenco = htmlspecialchars(implode(', ', array_unique($rifiutate)), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return new \UnexpectedValueException(Text::sprintf('COM_CIRCOLARI_ERRORE_OPZIONE_TIPI', $elenco));
    }
}

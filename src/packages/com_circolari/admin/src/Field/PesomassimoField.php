<?php

/**
 * @package    Com_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace Pcrt\Component\Circolari\Administrator\Field;

\defined('_JEXEC') or die;

use Joomla\CMS\Form\Field\NumberField;
use Joomla\CMS\Language\Text;
use Pcrt\Component\Circolari\Administrator\Helper\OpzioniHelper;
use Pcrt\Component\Circolari\Site\Helper\FileHelper;

/**
 * Il peso massimo di un file, nelle Opzioni: un campo numerico che dice anche qual e' il
 * limite del server.
 *
 * Chi sceglie il numero deve sapere fin dove puo' arrivare: un valore piu' alto del limite
 * del server non ha effetto, e senza vederlo scritto non c'e' modo di capirlo.
 */
class PesomassimoField extends NumberField
{
    /**
     * @var string
     */
    protected $type = 'Pesomassimo';

    /**
     * @param   \SimpleXMLElement  $element  Il campo come e' scritto nel modulo
     * @param   mixed              $value    Il valore
     * @param   string|null        $group    Il gruppo del campo
     *
     * @return  boolean
     */
    public function setup(\SimpleXMLElement $element, $value, $group = null)
    {
        $pronto = parent::setup($element, $value, $group);
        $limite = OpzioniHelper::limiteDelServer();

        if ($pronto && $limite > 0) {
            $this->description = Text::_((string) $element['description'])
                . ' ' . Text::sprintf('COM_CIRCOLARI_CONFIG_PESO_MASSIMO_SERVER', FileHelper::pesoLeggibile($limite));
        }

        return $pronto;
    }
}

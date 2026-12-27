<?php

/**
 * @package    Com_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace Pcrt\Component\Circolari\Site\Model;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Pcrt\Component\Circolari\Administrator\Model\CircolareModel as ModelloAmministrazione;

/**
 * Il modulo di inserimento e modifica sul sito.
 *
 * E' il modello dell'amministrazione, con lo stesso modulo: una circolare salvata dal sito
 * passa per gli stessi controlli di una salvata dall'amministrazione, e le due strade non
 * possono divergere.
 */
class FormModel extends ModelloAmministrazione
{
    protected function populateState()
    {
        $app = Factory::getApplication();

        $this->setState($this->getName() . '.id', $app->getInput()->getInt('id', 0));
        $this->setState('params', $app->getParams());
    }

    public function getForm($data = [], $loadData = true)
    {
        // Il modulo sta nella cartella dell'amministrazione: sul sito va indicata.
        Form::addFormPath(JPATH_ADMINISTRATOR . '/components/com_circolari/forms');

        return parent::getForm($data, $loadData);
    }

    /**
     * Per ogni tipo di firma pubblicato, i testi dei suoi pulsanti: la pagina li mostra in
     * anteprima quando si sceglie il tipo.
     *
     * @return  array<int, string[]>  numero del tipo => testi dei pulsanti
     */
    public function getPulsantiPerTipo(): array
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName(['b.firmatipo_id', 'b.label']))
            ->from($db->quoteName('#__circolari_firmetipi_bottoni', 'b'))
            ->join('INNER', $db->quoteName('#__circolari_firmetipi', 't'), $db->quoteName('t.id') . ' = ' . $db->quoteName('b.firmatipo_id'))
            ->where($db->quoteName('t.state') . ' = 1')
            ->order($db->quoteName('b.firmatipo_id') . ' ASC, ' . $db->quoteName('b.ordering') . ' ASC, ' . $db->quoteName('b.id') . ' ASC');

        $perTipo = [];

        foreach ($db->setQuery($query)->loadObjectList() ?: [] as $pulsante) {
            $perTipo[(int) $pulsante->firmatipo_id][] = (string) $pulsante->label;
        }

        return $perTipo;
    }
}

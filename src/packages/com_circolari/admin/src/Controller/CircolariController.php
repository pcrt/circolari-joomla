<?php

/**
 * @package    Com_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace Pcrt\Component\Circolari\Administrator\Controller;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\AdminController;
use Joomla\Utilities\ArrayHelper;

/**
 * Azioni sull'elenco delle circolari: pubblica, sospendi, cestina, ordina, duplica.
 */
class CircolariController extends AdminController
{
    /**
     * Il modello della singola circolare, su cui lavorano le azioni dell'elenco.
     *
     * @param   string  $name    Nome del modello
     * @param   string  $prefix  Prefisso della classe
     * @param   array   $config  Configurazione
     *
     * @return  \Joomla\CMS\MVC\Model\BaseDatabaseModel|boolean
     */
    public function getModel($name = 'Circolare', $prefix = 'Administrator', $config = ['ignore_request' => true])
    {
        return parent::getModel($name, $prefix, $config);
    }

    /**
     * Duplica le circolari selezionate.
     *
     * @return  void
     */
    public function duplicate(): void
    {
        $this->checkToken();

        $input = $this->input;
        $ids   = ArrayHelper::toInteger((array) $input->post->get('cid', [], 'array'));

        try {
            if (empty($ids)) {
                throw new \RuntimeException(Text::_('JGLOBAL_NO_ITEM_SELECTED'));
            }

            $this->getModel()->duplicate($ids);
            $this->setMessage(Text::plural('COM_CIRCOLARI_N_ITEMS_DUPLICATED', \count($ids)));
        } catch (\Exception $errore) {
            $this->app->enqueueMessage($errore->getMessage(), 'warning');
        }

        $this->setRedirect('index.php?option=com_circolari&view=circolari');
    }
}

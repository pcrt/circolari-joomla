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

use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Pcrt\Component\Circolari\Administrator\Service\Notifier;

/**
 * Salvataggio di una circolare dall'amministrazione.
 */
class CircolareController extends FormController
{
    /**
     * @var string
     */
    protected $view_list = 'circolari';

    /**
     * @var string
     */
    protected $view_item = 'circolare';

    /**
     * Dopo un salvataggio riuscito: se chi salva ha chiesto di avvisare i destinatari,
     * parte l'avviso via email. Se si puo' mandare lo decide il servizio degli avvisi
     * (permesso di chi salva, circolare in pubblicazione).
     *
     * Il numero della circolare si legge dal modello che ha appena salvato: e' l'unico che
     * lo conosce con certezza anche per una circolare nuova.
     *
     * @param   BaseDatabaseModel  $model      Il modello che ha salvato
     * @param   array              $validData  I dati salvati
     *
     * @return  void
     */
    protected function postSaveHook(BaseDatabaseModel $model, $validData = [])
    {
        // «Avvisa i destinatari» non e' un dato della circolare: il modulo lo scarta prima
        // del salvataggio, quindi si legge dalla richiesta.
        $input     = $this->input;
        $richiesta = $input->post->get('jform', [], 'array');

        if ((int) ($richiesta['notify'] ?? 0) !== 1) {
            return;
        }

        $id = (int) $model->getState($model->getName() . '.id');

        if ($id <= 0) {
            return;
        }

        // Chi salva deve sapere com'e' andata: quanti avvisi sono partiti, oppure perche' nessuno.
        [$messaggio, $tipo] = (new Notifier())->avvisoChiesto($id, $this->app->getIdentity());

        $this->app->enqueueMessage($messaggio, $tipo);
    }
}

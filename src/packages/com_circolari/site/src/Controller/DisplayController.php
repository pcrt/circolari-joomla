<?php

/**
 * @package    Com_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace Pcrt\Component\Circolari\Site\Controller;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;

/**
 * Le pagine del sito: l'elenco, la circolare, il modulo di inserimento.
 */
class DisplayController extends BaseController
{
    /**
     * @var string
     */
    protected $default_view = 'circolari';

    public function display($cachable = false, $urlparams = [])
    {
        $vista = $this->input->getCmd('view', $this->default_view);
        $id    = $this->input->getInt('id', 0);

        if (!\in_array($vista, ['circolari', 'circolare', 'form'], true)) {
            $vista = $this->default_view;
        }

        // Una circolare senza numero non e' una circolare: si mostra l'elenco.
        if ($vista === 'circolare' && $id <= 0) {
            $vista = 'circolari';
        }

        if ($vista === 'form') {
            // Il modulo di una circolare esistente si apre solo passando dal comando
            // «Modifica»: e' li' che si controlla il permesso e si prende in carico la
            // circolare. Chi scrive l'indirizzo a mano con un numero qualunque si ferma qui.
            if (!$this->checkEditId('com_circolari.edit.circolare', $id)) {
                throw new \Exception(Text::sprintf('JLIB_APPLICATION_ERROR_UNHELD_ID', $id), 403);
            }

            $this->input->set('layout', 'edit');
        }

        $this->input->set('view', $vista);

        // Le pagine cambiano con l'utente (firma, modifica): non si conservano in cache.
        return parent::display(false, []);
    }
}

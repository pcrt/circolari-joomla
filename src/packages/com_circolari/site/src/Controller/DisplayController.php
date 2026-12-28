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
use Pcrt\Component\Circolari\Administrator\Helper\OpzioniHelper;
use Pcrt\Component\Circolari\Site\Helper\FileHelper;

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
        $input = $this->input;
        $vista = $input->getCmd('view', $this->default_view);
        $id    = $input->getInt('id', 0);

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

            $input->set('layout', 'edit');
            $this->avvisaSeInvioScartato();
        }

        $input->set('view', $vista);

        // Le pagine cambiano con l'utente (firma, modifica): non si conservano in cache.
        return parent::display(false, []);
    }

    /**
     * Dice a chi compila che il suo invio era troppo pesante.
     *
     * Quando un invio supera il limite del server, PHP lo scarta per intero: non arrivano i
     * file, non arriva il testo e non arriva nemmeno il comando «salva». La richiesta finisce
     * qui, come se qualcuno avesse solo aperto il modulo, e senza questo avviso chi ha
     * premuto «Salva» vedrebbe il modulo vuoto senza una parola di spiegazione.
     */
    private function avvisaSeInvioScartato(): void
    {
        $limite = OpzioniHelper::invioMassimo();
        $input  = $this->input;

        if (
            $limite <= 0
            || $input->getMethod() !== 'POST'
            || $input->post->count() > 0
            || $input->server->getInt('CONTENT_LENGTH', 0) <= $limite
        ) {
            return;
        }

        $this->app->enqueueMessage(
            Text::sprintf('COM_CIRCOLARI_ERRORE_INVIO_TROPPO_GRANDE', FileHelper::pesoLeggibile($limite)),
            'error'
        );
    }
}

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
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Pcrt\Component\Circolari\Administrator\Service\CodaAvvisi;

/**
 * Le azioni sulla pagina degli avvisi via email: spedire subito un gruppo di messaggi,
 * riprovare quelli non riusciti, annullare quelli in attesa.
 *
 * Tutte chiedono il permesso di inviare gli avvisi: chi puo' far partire un avviso puo'
 * anche fermarlo o riprovarlo, e nessun altro.
 */
class AvvisiController extends BaseController
{
    /**
     * Spedisce adesso un gruppo di messaggi della coda, senza aspettare l'attivita'
     * pianificata. E' la stessa strada dell'attivita', con gli stessi limiti: serve sui siti
     * dove le attivita' pianificate non girano, e a chi vuole vedere subito com'e' andata.
     *
     * @return  void
     */
    public function invia(): void
    {
        $this->controlli();

        $esito = (new CodaAvvisi())->spedisci();

        if ($esito['fermata'] === CodaAvvisi::FERMATA_POSTA_SPENTA) {
            $this->torna(Text::_('COM_CIRCOLARI_AVVISI_FERMO_POSTA'), 'warning');

            return;
        }

        $lavorati = $esito['inviati'] + $esito['non_riusciti'] + $esito['rinviati'] + $esito['annullati'];

        if ($lavorati === 0) {
            // In coda puo' esserci qualcosa che aspetta il momento del prossimo tentativo.
            $this->torna(
                $esito['in_coda'] > 0
                    ? Text::plural('COM_CIRCOLARI_AVVISI_ESITO_NIENTE_ADESSO', $esito['in_coda'])
                    : Text::_('COM_CIRCOLARI_AVVISI_ESITO_CODA_VUOTA'),
                'info'
            );

            return;
        }

        $messaggio = Text::sprintf(
            'COM_CIRCOLARI_AVVISI_ESITO_INVIO',
            $esito['inviati'],
            $esito['non_riusciti'],
            $esito['rinviati'],
            $esito['annullati'],
            $esito['in_coda']
        );

        if ($esito['fermata'] === CodaAvvisi::FERMATA_ERRORI) {
            $messaggio .= ' ' . Text::sprintf('COM_CIRCOLARI_AVVISI_FERMATA_ERRORI', CodaAvvisi::ERRORI_DI_FILA);
        }

        $this->torna($messaggio, $esito['non_riusciti'] + $esito['rinviati'] > 0 ? 'warning' : 'message');
    }

    /**
     * Rimette in coda i messaggi non riusciti degli avvisi selezionati.
     *
     * @return  void
     */
    public function riprova(): void
    {
        $this->controlli();

        $quanti = (new CodaAvvisi())->riprova($this->selezionati());

        $this->torna(Text::plural('COM_CIRCOLARI_N_AVVISI_RIMESSI_IN_CODA', $quanti), $quanti > 0 ? 'message' : 'info');
    }

    /**
     * Annulla i messaggi ancora in attesa degli avvisi selezionati.
     *
     * @return  void
     */
    public function annulla(): void
    {
        $this->controlli();

        $quanti = (new CodaAvvisi())->annullaInAttesa($this->selezionati());

        $this->torna(Text::plural('COM_CIRCOLARI_N_AVVISI_ANNULLATI', $quanti), $quanti > 0 ? 'message' : 'info');
    }

    /**
     * Il gettone del modulo e il permesso, uguali per le tre azioni.
     */
    private function controlli(): void
    {
        $this->checkToken();

        if (!$this->app->getIdentity()->authorise('circolari.avvisi', 'com_circolari')) {
            throw new \RuntimeException(Text::_('COM_CIRCOLARI_ERRORE_PERMESSO_AVVISI'), 403);
        }
    }

    /**
     * I numeri degli avvisi spuntati nell'elenco.
     *
     * @return  int[]
     */
    private function selezionati(): array
    {
        $input  = $this->input;
        $numeri = array_map('intval', (array) $input->post->get('cid', [], 'array'));

        return array_values(array_filter($numeri, static fn (int $numero): bool => $numero > 0));
    }

    /**
     * Torna all'elenco degli avvisi con un messaggio.
     */
    private function torna(string $messaggio, string $tipo): void
    {
        $this->setMessage($messaggio, $tipo);
        $this->setRedirect(Route::_('index.php?option=com_circolari&view=avvisi', false));
    }
}

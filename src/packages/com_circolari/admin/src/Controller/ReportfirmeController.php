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

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Pcrt\Component\Circolari\Administrator\Helper\CsvHelper;

/**
 * Il report delle firme: l'esportazione in CSV.
 */
class ReportfirmeController extends BaseController
{
    /**
     * Scarica il report, con i filtri attivi in quel momento, come file CSV.
     *
     * @return  void
     */
    public function exportCsv(): void
    {
        $this->checkToken('get');

        if (!$this->app->getIdentity()->authorise('circolari.firme', 'com_circolari')) {
            throw new \RuntimeException(Text::_('COM_CIRCOLARI_ERRORE_PERMESSO_FIRME'), 403);
        }

        /** @var \Pcrt\Component\Circolari\Administrator\Model\ReportfirmeModel $modello */
        $modello = $this->getModel('Reportfirme', 'Administrator');

        // Prima si leggono i filtri dalla sessione, poi si toglie il limite della pagina:
        // nel file vanno tutte le righe, non le venti che si vedono a schermo.
        $modello->getState();
        $modello->setState('list.start', 0);
        $modello->setState('list.limit', 0);

        $righe = [];

        foreach ($modello->getItems() ?: [] as $firma) {
            $righe[] = [
                $firma->id,
                $firma->circolare_title,
                $firma->user_id,
                $firma->user_name,
                $firma->username,
                $firma->email,
                $firma->scelta_label ?? '',
                HTMLHelper::_('date', $firma->data_firma, 'Y-m-d H:i'),
            ];
        }

        CsvHelper::scarica(
            $this->app,
            'firme-' . date('Ymd-His') . '.csv',
            [
                Text::_('JGRID_HEADING_ID'),
                Text::_('COM_CIRCOLARI_REPORT_CIRCOLARE'),
                Text::_('COM_CIRCOLARI_REPORT_ID_UTENTE'),
                Text::_('COM_CIRCOLARI_REPORT_NOME'),
                Text::_('COM_CIRCOLARI_REPORT_USERNAME'),
                Text::_('COM_CIRCOLARI_REPORT_EMAIL'),
                Text::_('COM_CIRCOLARI_REPORT_SCELTA'),
                Text::_('COM_CIRCOLARI_REPORT_DATA_FIRMA'),
            ],
            $righe
        );
    }
}

<?php

/**
 * @package    Plg_Task_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace Pcrt\Plugin\Task\Circolari\Extension;

\defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Component\Scheduler\Administrator\Event\ExecuteTaskEvent;
use Joomla\Component\Scheduler\Administrator\Task\Status;
use Joomla\Component\Scheduler\Administrator\Traits\TaskPluginTrait;
use Joomla\Event\SubscriberInterface;
use Pcrt\Component\Circolari\Administrator\Service\CodaAvvisi;

/**
 * L'attivita' pianificata che spedisce gli avvisi via email delle circolari.
 *
 * Gli avvisi non partono quando si salva una circolare: vanno in coda. Questo plugin offre
 * alle Attivita' pianificate di Joomla un tipo di attivita' che, ogni volta che gira,
 * spedisce un gruppo di messaggi della coda. Ogni quanto gira si decide nell'attivita'
 * (Sistema, Attivita' pianificate); quanti messaggi spedisce ogni volta, nelle Opzioni del
 * componente. Le due cose insieme dicono quanti messaggi partono in un'ora.
 *
 * Tutto il lavoro lo fa il componente (CodaAvvisi): qui c'e' solo l'aggancio.
 */
final class Circolari extends CMSPlugin implements SubscriberInterface
{
    use TaskPluginTrait;

    /**
     * I tipi di attivita' che il plugin offre. Il nome del tipo e' lo stesso che il
     * componente cerca per sapere se l'invio automatico e' attivo (CodaAvvisi::ATTIVITA).
     *
     * @var array<string, array<string, string>>
     */
    private const TASKS_MAP = [
        'circolari.avvisi' => [
            'langConstPrefix' => 'PLG_TASK_CIRCOLARI_AVVISI',
            'method'          => 'inviaAvvisi',
        ],
    ];

    /**
     * @var boolean
     */
    protected $autoloadLanguage = true;

    /**
     * @return  array<string, string>
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onTaskOptionsList' => 'advertiseRoutines',
            'onExecuteTask'     => 'standardRoutineHandler',
        ];
    }

    /**
     * Spedisce un gruppo di messaggi della coda degli avvisi.
     *
     * L'esito e' sempre «riuscita», anche quando un messaggio non parte o il server di
     * posta non risponde: quello che non e' partito resta in coda e si vede, con il motivo,
     * nella pagina degli avvisi del componente. Un esito di errore farebbe mandare da
     * Joomla un messaggio agli amministratori a ogni esecuzione, cioe' ogni pochi minuti.
     *
     * @param   ExecuteTaskEvent  $event  L'evento dell'attivita'
     *
     * @return  integer  L'esito, come lo intendono le Attivita' pianificate
     */
    private function inviaAvvisi(ExecuteTaskEvent $event): int
    {
        $this->loadLanguage();

        // Il componente puo' essere stato disattivato lasciando acceso il plugin.
        if (!ComponentHelper::isEnabled('com_circolari') || !class_exists(CodaAvvisi::class)) {
            $this->logTask(Text::_('PLG_TASK_CIRCOLARI_SENZA_COMPONENTE'), 'warning');

            return Status::OK;
        }

        $esito = (new CodaAvvisi())->spedisci();

        // L'attivita' gira ogni pochi minuti e quasi sempre trova la coda vuota: nel registro
        // si scrive solo quando ha fatto qualcosa, o quando resta qualcosa da fare.
        $lavoro = $esito['inviati'] + $esito['non_riusciti'] + $esito['rinviati'] + $esito['annullati'] + $esito['in_coda'];

        if ($lavoro > 0) {
            $this->logTask(
                Text::sprintf(
                    'PLG_TASK_CIRCOLARI_AVVISI_ESITO',
                    $esito['inviati'],
                    $esito['non_riusciti'],
                    $esito['rinviati'],
                    $esito['annullati'],
                    $esito['in_coda']
                )
            );
        }

        // Posta del sito spenta: si segnala solo se in coda c'e' qualcosa che aspetta.
        if ($esito['fermata'] === CodaAvvisi::FERMATA_POSTA_SPENTA && $esito['in_coda'] > 0) {
            $this->logTask(Text::_('PLG_TASK_CIRCOLARI_FERMATA_POSTA'), 'warning');
        } elseif ($esito['fermata'] === CodaAvvisi::FERMATA_ERRORI) {
            $this->logTask(Text::sprintf('PLG_TASK_CIRCOLARI_FERMATA_ERRORI', CodaAvvisi::ERRORI_DI_FILA), 'warning');
        }

        return Status::OK;
    }
}

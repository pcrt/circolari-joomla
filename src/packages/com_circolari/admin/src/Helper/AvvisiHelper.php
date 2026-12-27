<?php

/**
 * @package    Com_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace Pcrt\Component\Circolari\Administrator\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;

/**
 * Come si racconta un avviso via email a chi lo guarda: lo stato, il colore, i motivi.
 *
 * Lo usano l'elenco degli avvisi, il modulo e l'elenco delle circolari in amministrazione e
 * la pagina della circolare sul sito: la stessa riga del database deve dire la stessa cosa
 * dappertutto.
 */
abstract class AvvisiHelper
{
    /**
     * Gli stati di un avviso. Non sono scritti nel database: si ricavano dai conti.
     */
    public const IN_CORSO   = 'in_corso';
    public const CONCLUSO   = 'concluso';
    public const CON_ERRORI = 'con_errori';
    public const ANNULLATO  = 'annullato';

    /**
     * Lo stato di un avviso.
     *
     * Finche' c'e' un messaggio in attesa l'avviso e' in corso. Poi conta com'e' finito:
     * con messaggi non riusciti, annullato per intero, oppure concluso (anche se qualche
     * messaggio e' stato annullato, per esempio per un utente bloccato nel frattempo).
     *
     * @param   object  $avviso  Una riga degli avvisi, con i suoi conti
     */
    public static function stato(object $avviso): string
    {
        $inAttesa = (int) $avviso->destinatari - (int) $avviso->inviati - (int) $avviso->falliti - (int) $avviso->annullati;

        if ($inAttesa > 0) {
            return self::IN_CORSO;
        }

        if ((int) $avviso->falliti > 0) {
            return self::CON_ERRORI;
        }

        if ((int) $avviso->inviati === 0 && (int) $avviso->annullati > 0) {
            return self::ANNULLATO;
        }

        return self::CONCLUSO;
    }

    /**
     * Il nome di uno stato, nella lingua di chi guarda.
     */
    public static function nome(string $stato): string
    {
        return Text::_('COM_CIRCOLARI_AVVISI_STATO_' . strtoupper($stato));
    }

    /**
     * La classe del colore di uno stato, per le etichette di Bootstrap.
     */
    public static function colore(string $stato): string
    {
        return match ($stato) {
            self::IN_CORSO   => 'text-bg-info',
            self::CON_ERRORI => 'text-bg-warning',
            self::ANNULLATO  => 'text-bg-secondary',
            default          => 'text-bg-success',
        };
    }

    /**
     * Un motivo letto dalla coda, pronto da mostrare.
     *
     * I motivi che scrive il componente sono chiavi di lingua e si traducono qui, nella
     * lingua di chi guarda; quelli del server di posta sono testo suo e restano come sono.
     */
    public static function motivo(string $motivo): string
    {
        $motivo = trim($motivo);

        return str_starts_with($motivo, 'COM_CIRCOLARI_') ? Text::_($motivo) : $motivo;
    }

    /**
     * I testi degli avvisi stanno nella lingua dell'amministrazione: sul sito, e dentro
     * un'attivita' pianificata, quel file va caricato a mano.
     */
    public static function caricaLingua(): void
    {
        Factory::getApplication()->getLanguage()->load('com_circolari', JPATH_ADMINISTRATOR . '/components/com_circolari');
    }
}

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

use Joomla\CMS\Form\Field\MediaField;
use Joomla\Filesystem\Folder;
use Pcrt\Component\Circolari\Administrator\Helper\OpzioniHelper;

/**
 * Il selettore dei file di Joomla, che si apre nella cartella delle circolari.
 *
 * E' il campo «media» del core con una sola differenza: la cartella di partenza non e'
 * scritta nel modulo ma e' quella scelta nelle Opzioni del componente, la stessa in cui
 * finiscono i file caricati dal sito. Nel modulo si indica quale delle due:
 * cartella="allegati" oppure cartella="copertine".
 */
class FilecircolareField extends MediaField
{
    /**
     * @var string
     */
    protected $type = 'Filecircolare';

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

        if ($pronto) {
            $copertine = (string) $element['cartella'] === 'copertine';

            $this->directory = $copertine ? OpzioniHelper::cartellaCopertine(false) : OpzioniHelper::cartellaAllegati(false);

            self::creaSeManca($copertine ? OpzioniHelper::cartellaCopertine() : OpzioniHelper::cartellaAllegati());
        }

        return $pronto;
    }

    /**
     * Crea la cartella se non c'e' ancora.
     *
     * Il selettore dei file si apre nella cartella indicata solo se esiste: una cartella
     * appena scritta nelle Opzioni non esiste finche' qualcuno non carica un file dal
     * sito, e fino ad allora il selettore si aprirebbe nella cartella principale delle
     * immagini. Se la cartella non si puo' creare non e' un errore: il selettore si apre
     * li', e i file si scelgono lo stesso.
     *
     * @param   string  $cartella  Percorso a partire dalla radice del sito
     */
    private static function creaSeManca(string $cartella): void
    {
        $sulDisco = JPATH_ROOT . '/' . $cartella;

        if (is_dir($sulDisco)) {
            return;
        }

        try {
            Folder::create($sulDisco);
        } catch (\Throwable $errore) {
            // Niente da fare e niente da dire: vedi sopra.
        }
    }
}

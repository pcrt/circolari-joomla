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

use Joomla\CMS\Form\Field\UsergrouplistField;

/**
 * I gruppi di utenti come caselle da spuntare: una per riga, rientrate come i gruppi.
 *
 * Nell'amministrazione i gruppi si scelgono dall'elenco con la ricerca di Joomla. Sul sito
 * quell'elenco conta su stili che non tutti i template hanno: senza, mostra pulsanti e
 * testi di servizio. Le caselle sono elementi del browser: si usano dalla tastiera, si
 * leggono con ogni template e non hanno bisogno di script.
 *
 * I gruppi sono gli stessi dell'elenco di Joomla, e il valore inviato ha la stessa forma.
 */
class GruppiField extends UsergrouplistField
{
    /**
     * @var string
     */
    protected $type = 'Gruppi';

    /**
     * Fin dove arriva il rientro: i gruppi piu' profondi restano allineati a questo livello.
     */
    private const LIVELLO_MASSIMO = 6;

    /**
     * @return  string
     */
    protected function getInput()
    {
        $scelti = array_map('intval', (array) $this->value);
        $righe  = [];

        foreach ($this->getOptions() as $opzione) {
            $numero  = (int) $opzione->value;
            $livello = max(0, (int) ($opzione->level ?? 0));

            // Il nome arriva con un trattino davanti per ogni livello: qui il livello lo dice il rientro.
            $titolo = trim(substr((string) $opzione->text, 2 * $livello));
            $id     = $this->id . '_' . $numero;

            $righe[] = '<div class="form-check com-circolari-gruppi__voce com-circolari-gruppi__voce--livello-' . min($livello, self::LIVELLO_MASSIMO) . '">'
                . '<input type="checkbox" class="form-check-input" id="' . $id . '" name="' . $this->name . '" value="' . $numero . '"'
                . (\in_array($numero, $scelti, true) ? ' checked' : '')
                . ($this->disabled || $this->readonly ? ' disabled' : '') . '>'
                . '<label class="form-check-label" for="' . $id . '">' . htmlspecialchars($titolo, ENT_QUOTES, 'UTF-8') . '</label>'
                . '</div>';
        }

        $descritto = trim((string) $this->description) !== '' ? ' aria-describedby="' . $this->id . '-desc"' : '';

        // Il titolo del gruppo di caselle e' l'etichetta del campo: a schermo c'e' gia',
        // qui la ripete la <legend> per chi usa un lettore di schermo.
        return '<fieldset id="' . $this->id . '" class="com-circolari-gruppi checkboxes"' . $descritto . '>'
            . '<legend class="visually-hidden">' . htmlspecialchars(strip_tags((string) $this->getTitle()), ENT_QUOTES, 'UTF-8') . '</legend>'
            . implode('', $righe)
            . '</fieldset>';
    }
}

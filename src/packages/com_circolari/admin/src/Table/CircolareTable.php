<?php

/**
 * @package    Com_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace Pcrt\Component\Circolari\Administrator\Table;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\ApplicationHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Table\Table;
use Joomla\CMS\User\CurrentUserInterface;
use Joomla\CMS\User\CurrentUserTrait;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Event\DispatcherInterface;
use Pcrt\Component\Circolari\Administrator\Helper\AllegatiHelper;

/**
 * Una circolare (tabella #__circolari).
 *
 * Le regole che valgono per OGNI salvataggio stanno qui e non nei moduli: una circolare si
 * salva dall'amministrazione e dal sito, e una regola scritta in uno solo dei due moduli
 * e' una regola che l'altro non rispetta.
 *
 * Tutte le date sono in UTC, come nel resto di Joomla: le convertono i moduli in entrata e
 * le viste in uscita.
 */
class CircolareTable extends Table implements CurrentUserInterface
{
    use CurrentUserTrait;

    /**
     * Le colonne facoltative restano NULL quando sono vuote, invece di una data a zero.
     *
     * @var boolean
     */
    protected $_supportNullValue = true;

    public function __construct(DatabaseInterface $db, ?DispatcherInterface $dispatcher = null)
    {
        parent::__construct('#__circolari', 'id', $db, $dispatcher);

        // Lo stato di pubblicazione sta nella colonna «state».
        $this->setColumnAlias('published', 'state');
    }

    /**
     * Controlla e mette in ordine i dati prima del salvataggio.
     *
     * @return  boolean
     */
    public function check()
    {
        try {
            parent::check();
        } catch (\Exception $errore) {
            $this->setError($errore->getMessage());

            return false;
        }

        $this->title = trim((string) $this->title);

        if ($this->title === '') {
            $this->setError(Text::_('COM_CIRCOLARI_ERRORE_TITOLO_MANCANTE'));

            return false;
        }

        if ((int) $this->catid <= 0) {
            $this->setError(Text::_('COM_CIRCOLARI_ERRORE_CATEGORIA_MANCANTE'));

            return false;
        }

        $this->catid = (int) $this->catid;

        // L'elenco del modulo non basta: il numero arriva dalla richiesta, e deve essere
        // quello di una categoria delle circolari, non di un altro componente.
        if (!$this->categoriaDelleCircolari($this->catid)) {
            $this->setError(Text::_('COM_CIRCOLARI_ERRORE_CATEGORIA_NON_VALIDA'));

            return false;
        }

        $this->alias = $this->aliasUnico((string) $this->alias);

        $this->firma_obbligatoria = (int) $this->firma_obbligatoria === 1 ? 1 : 0;
        $this->tipologia_firma_id = (int) $this->tipologia_firma_id > 0 ? (int) $this->tipologia_firma_id : null;

        $this->scadenza     = self::dataOppureNull($this->scadenza);
        $this->publish_up   = self::dataOppureNull($this->publish_up);
        $this->publish_down = self::dataOppureNull($this->publish_down);

        // Chi deve firmare deve sapere entro quando.
        if ($this->firma_obbligatoria === 1 && $this->scadenza === null) {
            $this->setError(Text::_('COM_CIRCOLARI_ERRORE_SCADENZA_MANCANTE'));

            return false;
        }

        // Stesso discorso per il tipo di firma: deve esistere, e con la firma obbligatoria
        // deve avere almeno un pulsante, altrimenti nessuno potrebbe firmare.
        if (!$this->tipoDiFirmaAdatto($this->tipologia_firma_id, $this->firma_obbligatoria === 1)) {
            $this->setError(Text::_(
                $this->firma_obbligatoria === 1
                    ? 'COM_CIRCOLARI_ERRORE_TIPO_FIRMA_MANCANTE'
                    : 'COM_CIRCOLARI_ERRORE_TIPO_FIRMA_NON_VALIDO'
            ));

            return false;
        }

        if ($this->publish_up !== null && $this->publish_down !== null && $this->publish_down < $this->publish_up) {
            $this->setError(Text::_('JGLOBAL_START_PUBLISH_AFTER_FINISH'));

            return false;
        }

        $this->image       = self::immagineOppureNull($this->image);
        $this->description = (string) $this->description;
        $this->hits        = max(0, (int) $this->hits);

        if (empty($this->id)) {
            $this->ordering = (int) $this->getNextOrder();
        }

        return true;
    }

    /**
     * Salva la riga: chi e quando lo decide la tabella, non chi la chiama.
     *
     * @param   boolean  $updateNulls  Scrive anche le colonne a NULL
     *
     * @return  boolean
     */
    public function store($updateNulls = true)
    {
        $adesso = Factory::getDate()->toSql();
        $utente = $this->getCurrentUser();

        if (empty($this->id)) {
            if (self::dataOppureNull($this->created) === null) {
                $this->created = $adesso;
            }

            if (empty($this->created_by)) {
                $this->created_by = (int) $utente->id;
            }

            $this->modified    = $this->created;
            $this->modified_by = (int) $this->created_by;
        } else {
            $this->modified    = $adesso;
            $this->modified_by = (int) $utente->id;
        }

        // Una circolare pubblicata senza data di inizio comincia adesso.
        if ((int) $this->state === 1 && empty($this->publish_up)) {
            $this->publish_up = $adesso;
        }

        return parent::store($updateNulls);
    }

    /**
     * Un alias valido e non usato da un'altra circolare.
     *
     * L'alias finisce nell'indirizzo della pagina: se due circolari avessero lo stesso, una
     * delle due non si potrebbe aprire.
     */
    private function aliasUnico(string $alias): string
    {
        $alias = ApplicationHelper::stringURLSafe(trim($alias) !== '' ? $alias : $this->title);

        // Un alias vuoto o di sole cifre si confonderebbe con il numero di una circolare.
        if ($alias === '' || ctype_digit($alias)) {
            $alias = ApplicationHelper::stringURLSafe('circolare-' . ($alias !== '' ? $alias : Factory::getDate()->format('Y-m-d-H-i-s')));
        }

        $base   = $alias;
        $numero = 2;

        while ($this->aliasUsato($alias)) {
            $alias = $base . '-' . $numero;
            $numero++;
        }

        return $alias;
    }

    private function aliasUsato(string $alias): bool
    {
        $db    = $this->getDatabase();
        $id    = (int) $this->id;
        $query = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__circolari'))
            ->where($db->quoteName('alias') . ' = :alias')
            ->where($db->quoteName('id') . ' <> :id')
            ->bind(':alias', $alias)
            ->bind(':id', $id, ParameterType::INTEGER);

        return (int) $db->setQuery($query)->loadResult() > 0;
    }

    /**
     * Dice se il numero e' quello di una categoria delle circolari.
     */
    private function categoriaDelleCircolari(int $id): bool
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__categories'))
            ->where($db->quoteName('id') . ' = :id')
            ->where($db->quoteName('extension') . ' = ' . $db->quote('com_circolari'))
            ->bind(':id', $id, ParameterType::INTEGER);

        return (int) $db->setQuery($query)->loadResult() > 0;
    }

    /**
     * Dice se il tipo di firma scelto va bene per questa circolare.
     *
     * Senza firma obbligatoria il tipo e' facoltativo (serve solo per il testo dell'avviso),
     * ma se c'e' deve esistere. Con la firma obbligatoria deve esistere e avere dei pulsanti.
     */
    private function tipoDiFirmaAdatto(?int $idTipo, bool $firmaObbligatoria): bool
    {
        if ($idTipo === null) {
            return !$firmaObbligatoria;
        }

        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select('COUNT(' . $db->quoteName('b.id') . ')')
            ->from($db->quoteName('#__circolari_firmetipi', 't'))
            ->join(
                'LEFT',
                $db->quoteName('#__circolari_firmetipi_bottoni', 'b'),
                $db->quoteName('b.firmatipo_id') . ' = ' . $db->quoteName('t.id')
            )
            ->where($db->quoteName('t.id') . ' = :id')
            ->group($db->quoteName('t.id'))
            ->bind(':id', $idTipo, ParameterType::INTEGER);

        $pulsanti = $db->setQuery($query)->loadResult();

        if ($pulsanti === null) {
            return false;
        }

        return !$firmaObbligatoria || (int) $pulsanti > 0;
    }

    /**
     * L'immagine di copertina: un file dentro il sito, oppure NULL.
     *
     * Il selettore delle immagini aggiunge al percorso, dopo «#», una coda con larghezza e
     * altezza: si conserva, perche' permette alla pagina di riservare lo spazio giusto.
     *
     * @param   mixed  $valore  Il valore com'e' arrivato
     */
    private static function immagineOppureNull($valore): ?string
    {
        $pezzi    = explode('#', trim((string) $valore), 2);
        $percorso = AllegatiHelper::percorsoPulito($pezzi[0]);

        if ($percorso === '') {
            return null;
        }

        return $percorso . (($pezzi[1] ?? '') !== '' ? '#' . $pezzi[1] : '');
    }

    /**
     * Una data nel formato del database, oppure NULL se manca o non si legge.
     *
     * @param   mixed  $valore  La data com'e' arrivata
     */
    private static function dataOppureNull($valore): ?string
    {
        $valore = trim((string) $valore);

        if ($valore === '' || str_starts_with($valore, '0000-00-00')) {
            return null;
        }

        try {
            return Factory::getDate($valore)->toSql();
        } catch (\Throwable $errore) {
            return null;
        }
    }
}

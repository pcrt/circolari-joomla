<?php

/**
 * @package    Com_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace Pcrt\Component\Circolari\Administrator\Model;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\Database\ParameterType;
use Joomla\String\StringHelper;

/**
 * Un tipo di firma con i suoi pulsanti.
 */
class FirmatipoModel extends AdminModel
{
    /**
     * @var string
     */
    protected $text_prefix = 'COM_CIRCOLARI';

    /**
     * @var string
     */
    public $typeAlias = 'com_circolari.firmatipo';

    public function getTable($name = 'Firmatipo', $prefix = 'Administrator', $options = [])
    {
        return parent::getTable($name, $prefix, $options);
    }

    public function getForm($data = [], $loadData = true)
    {
        $form = $this->loadForm('com_circolari.firmatipo', 'firmatipo', ['control' => 'jform', 'load_data' => $loadData]);

        return $form ?: false;
    }

    protected function loadFormData()
    {
        $dati = Factory::getApplication()->getUserState('com_circolari.edit.firmatipo.data', []);

        if (empty($dati)) {
            $dati = $this->getItem();
        }

        $this->preprocessData('com_circolari.firmatipo', $dati);

        return $dati;
    }

    public function getItem($pk = null)
    {
        $item = parent::getItem($pk);

        if (!$item) {
            return $item;
        }

        $item->bottoni_firma = [];

        foreach ($this->pulsanti((int) ($item->id ?? 0)) as $pulsante) {
            $item->bottoni_firma[] = [
                'id'        => (int) $pulsante->id,
                'etichetta' => (string) $pulsante->label,
            ];
        }

        return $item;
    }

    /**
     * Salva il tipo di firma e poi i suoi pulsanti.
     *
     * @param   array  $data  I dati del modulo, gia' filtrati e validati
     *
     * @return  boolean
     */
    public function save($data)
    {
        if (!parent::save($data)) {
            return false;
        }

        // Una chiave assente vuol dire «non toccare i pulsanti».
        if (!isset($data['bottoni_firma']) || !\is_array($data['bottoni_firma'])) {
            return true;
        }

        $id = (int) $this->getState($this->getName() . '.id');
        $db = $this->getDatabase();

        try {
            $db->transactionStart();
            $this->salvaPulsanti($id, $data['bottoni_firma']);
            $db->transactionCommit();
        } catch (\Throwable $errore) {
            $db->transactionRollback();
            $this->setError($errore->getMessage());

            return false;
        }

        return true;
    }

    /**
     * Duplica i tipi di firma indicati, pulsanti compresi.
     *
     * @param   int[]  $ids  Numeri dei tipi di firma
     *
     * @return  boolean
     */
    public function duplicate(array $ids): bool
    {
        if (!$this->getCurrentUser()->authorise('core.create', 'com_circolari')) {
            throw new \RuntimeException(Text::_('JERROR_CORE_CREATE_NOT_PERMITTED'), 403);
        }

        foreach ($ids as $id) {
            $id      = (int) $id;
            $tabella = $this->getTable();

            if (!$tabella->load($id)) {
                throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 404);
            }

            $pulsanti = [];

            foreach ($this->pulsanti($id) as $pulsante) {
                $pulsanti[] = ['id' => 0, 'etichetta' => (string) $pulsante->label];
            }

            $tabella->id               = 0;
            $tabella->nome             = StringHelper::increment((string) $tabella->nome);
            $tabella->created_by       = 0;
            $tabella->checked_out      = null;
            $tabella->checked_out_time = null;

            if (!$tabella->check() || !$tabella->store()) {
                throw new \RuntimeException((string) $tabella->getError());
            }

            $this->salvaPulsanti((int) $tabella->id, $pulsanti);
        }

        $this->cleanCache();

        return true;
    }

    /**
     * Cancellando un tipo di firma si cancellano i suoi pulsanti. Le firme gia' date
     * restano leggibili: ognuna conserva il testo del pulsante scelto.
     *
     * @param   array  $pks  Numeri dei tipi di firma
     *
     * @return  boolean
     */
    public function delete(&$pks)
    {
        $ids      = array_map('intval', (array) $pks);
        $riuscita = parent::delete($pks);

        // La cancellazione del core si ferma al primo tipo che non puo' togliere: i pulsanti
        // di quelli gia' tolti vanno ripuliti comunque.
        if ($ids) {
            $db    = $this->getDatabase();
            $query = $db->createQuery()
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__circolari_firmetipi'))
                ->whereIn($db->quoteName('id'), $ids);

            $rimasti = array_map('intval', $db->setQuery($query)->loadColumn() ?: []);
            $tolti   = array_values(array_diff($ids, $rimasti));

            if ($tolti) {
                $query = $db->createQuery()
                    ->delete($db->quoteName('#__circolari_firmetipi_bottoni'))
                    ->whereIn($db->quoteName('firmatipo_id'), $tolti);

                $db->setQuery($query)->execute();
            }
        }

        return $riuscita;
    }

    /**
     * Si cancella per sempre solo un tipo che e' nel cestino e che nessuna circolare usa.
     *
     * Una circolare con la firma obbligatoria e senza il suo tipo non si potrebbe piu'
     * firmare: meglio fermarsi e dire perche'.
     *
     * @param   object  $record  La riga del tipo di firma.
     *
     * @return  boolean
     */
    protected function canDelete($record)
    {
        if (empty($record->id) || (int) $record->state !== -2) {
            return false;
        }

        $id    = (int) $record->id;
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__circolari'))
            ->where($db->quoteName('tipologia_firma_id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        if ((int) $db->setQuery($query)->loadResult() > 0) {
            // Il motivo va detto qui: il core aggiunge soltanto «cancellazione non permessa».
            Factory::getApplication()->enqueueMessage(
                Text::sprintf('COM_CIRCOLARI_ERRORE_TIPO_IN_USO', (string) $record->nome),
                'warning'
            );

            return false;
        }

        return parent::canDelete($record);
    }

    /**
     * I pulsanti di un tipo di firma, nell'ordine in cui si mostrano.
     *
     * @return  \stdClass[]
     */
    private function pulsanti(int $idTipo): array
    {
        if ($idTipo <= 0) {
            return [];
        }

        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName(['id', 'label', 'ordering']))
            ->from($db->quoteName('#__circolari_firmetipi_bottoni'))
            ->where($db->quoteName('firmatipo_id') . ' = :id')
            ->order($db->quoteName('ordering') . ' ASC, ' . $db->quoteName('id') . ' ASC')
            ->bind(':id', $idTipo, ParameterType::INTEGER);

        return $db->setQuery($query)->loadObjectList() ?: [];
    }

    /**
     * Allinea i pulsanti di un tipo di firma a quelli del modulo.
     *
     * Ogni pulsante tiene il suo numero: chi ha gia' firmato ha scelto QUEL pulsante, e un
     * pulsante rinominato deve restare lo stesso pulsante. Si aggiornano quelli che ci sono,
     * si aggiungono i nuovi, si tolgono quelli spariti dal modulo. L'ordine e' quello delle
     * righe.
     *
     * @param   array  $righe  Righe con «id» ed «etichetta»
     */
    private function salvaPulsanti(int $idTipo, array $righe): void
    {
        $db       = $this->getDatabase();
        $presenti = array_map(static fn (\stdClass $pulsante): int => (int) $pulsante->id, $this->pulsanti($idTipo));
        $tenuti   = [];
        $posizione = 0;

        foreach ($righe as $riga) {
            $riga      = (array) $riga;
            $etichetta = mb_substr(trim(strip_tags((string) ($riga['etichetta'] ?? ''))), 0, 255);

            if ($etichetta === '') {
                continue;
            }

            $posizione++;
            $idPulsante = (int) ($riga['id'] ?? 0);

            // Un numero che non appartiene a questo tipo di firma non si usa: sarebbe il
            // pulsante di un altro tipo.
            if ($idPulsante > 0 && \in_array($idPulsante, $presenti, true)) {
                $esistente = (object) ['id' => $idPulsante, 'label' => $etichetta, 'ordering' => $posizione];
                $db->updateObject('#__circolari_firmetipi_bottoni', $esistente, 'id');
                $tenuti[] = $idPulsante;

                continue;
            }

            $nuovo = (object) ['firmatipo_id' => $idTipo, 'label' => $etichetta, 'ordering' => $posizione];
            $db->insertObject('#__circolari_firmetipi_bottoni', $nuovo);
        }

        $daTogliere = array_values(array_diff($presenti, $tenuti));

        if ($daTogliere) {
            $query = $db->createQuery()
                ->delete($db->quoteName('#__circolari_firmetipi_bottoni'))
                ->where($db->quoteName('firmatipo_id') . ' = :id')
                ->whereIn($db->quoteName('id'), $daTogliere)
                ->bind(':id', $idTipo, ParameterType::INTEGER);
            $db->setQuery($query)->execute();
        }
    }
}

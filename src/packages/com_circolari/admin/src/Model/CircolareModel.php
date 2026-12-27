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
use Joomla\String\StringHelper;
use Pcrt\Component\Circolari\Administrator\Helper\AllegatiHelper;
use Pcrt\Component\Circolari\Administrator\Service\CodaAvvisi;

/**
 * Una circolare, vista dall'amministrazione: il modulo, il salvataggio con allegati e
 * gruppi destinatari, la duplicazione.
 */
class CircolareModel extends AdminModel
{
    /**
     * @var string
     */
    protected $text_prefix = 'COM_CIRCOLARI';

    /**
     * @var string
     */
    public $typeAlias = 'com_circolari.circolare';

    public function getTable($name = 'Circolare', $prefix = 'Administrator', $options = [])
    {
        return parent::getTable($name, $prefix, $options);
    }

    public function getForm($data = [], $loadData = true)
    {
        $form = $this->loadForm('com_circolari.circolare', 'circolare', ['control' => 'jform', 'load_data' => $loadData]);

        if (!$form) {
            return false;
        }

        // Chi non puo' cambiare lo stato non pubblica e non programma: i campi restano
        // visibili ma spenti, e cio' che arriva dal modulo per quei campi viene scartato.
        // Una circolare nuova nasce quindi sospesa (e' il valore predefinito della tabella).
        if (!$this->getCurrentUser()->authorise('core.edit.state', 'com_circolari')) {
            foreach (['state', 'publish_up', 'publish_down'] as $campo) {
                $form->setFieldAttribute($campo, 'disabled', 'true');
                $form->setFieldAttribute($campo, 'required', 'false');
                $form->setFieldAttribute($campo, 'filter', 'unset');
            }
        }

        // «Invia l'avviso» compare solo a chi puo' inviarlo. Il controllo vero e' nel servizio
        // degli avvisi: una richiesta scritta a mano trova la stessa regola.
        if (!$this->getCurrentUser()->authorise('circolari.avvisi', 'com_circolari')) {
            $form->removeField('notify');
        }

        return $form;
    }

    protected function loadFormData()
    {
        // Se il salvataggio precedente e' stato respinto, si ripropone cio' che era stato scritto.
        $dati = Factory::getApplication()->getUserState('com_circolari.edit.circolare.data', []);

        if (empty($dati)) {
            $dati = $this->getItem();
        }

        // Chi non puo' pubblicare ha i campi dello stato spenti, e il browser non li manda.
        // Senza questo passaggio il modulo mostrerebbe il valore predefinito («Pubblicata»)
        // per una circolare che invece nasce sospesa: si mostra lo stato vero.
        if (!$this->getCurrentUser()->authorise('core.edit.state', 'com_circolari')) {
            if (\is_array($dati)) {
                // Cio' che era stato scritto e non salvato: stato e date si prendono dalla
                // circolare che si sta modificando (quella della richiesta), se c'e'.
                $salvata = $this->getItem();
                $esiste  = \is_object($salvata) && !empty($salvata->id);

                $dati['state']        = $esiste ? (int) $salvata->state : 0;
                $dati['publish_up']   = $esiste ? $salvata->publish_up : null;
                $dati['publish_down'] = $esiste ? $salvata->publish_down : null;
            } elseif (\is_object($dati) && empty($dati->id)) {
                $dati->state = 0;
            }
        }

        $this->preprocessData('com_circolari.circolare', $dati);

        return $dati;
    }

    public function getItem($pk = null)
    {
        $item = parent::getItem($pk);

        if (!$item) {
            return $item;
        }

        $id = (int) ($item->id ?? 0);
        $db = $this->getDatabase();

        $item->attachments   = AllegatiHelper::allegati($db, $id);
        $item->usergroup_ids = AllegatiHelper::gruppi($db, $id);

        // Il modulo ha due elenchi per lo stesso dato: i tipi con i pulsanti (quando la firma
        // e' obbligatoria) e quelli senza, che servono solo per l'avviso via email. Il valore
        // salvato va mostrato nell'elenco giusto.
        if ((int) ($item->firma_obbligatoria ?? 0) !== 1) {
            $item->tipologia_firma_id_nob = $item->tipologia_firma_id ?? '';
            $item->tipologia_firma_id     = '';
        }

        return $item;
    }

    /**
     * Salva la circolare, poi i suoi allegati e i gruppi destinatari.
     *
     * @param   array  $data  I dati del modulo, gia' filtrati e validati
     *
     * @return  boolean
     */
    public function save($data)
    {
        $obbligatoria = (int) ($data['firma_obbligatoria'] ?? 0) === 1;

        $data['tipologia_firma_id'] = (int) ($obbligatoria
            ? ($data['tipologia_firma_id'] ?? 0)
            : ($data['tipologia_firma_id_nob'] ?? 0));

        if (!parent::save($data)) {
            return false;
        }

        $id = (int) $this->getState($this->getName() . '.id');
        $db = $this->getDatabase();

        try {
            $db->transactionStart();

            // Il modulo descrive sempre lo stato completo. Quando si tolgono tutte le righe
            // degli allegati, o si deselezionano tutti i gruppi, il browser non manda piu'
            // la chiave: «assente» vuol dire «nessuno», non «lascia com'era».
            AllegatiHelper::sostituisciAllegati($db, $id, (array) ($data['attachments'] ?? []));
            AllegatiHelper::sostituisciGruppi($db, $id, (array) ($data['usergroup_ids'] ?? []));

            $db->transactionCommit();
        } catch (\Throwable $errore) {
            $db->transactionRollback();
            $this->setError($errore->getMessage());

            return false;
        }

        return true;
    }

    /**
     * Duplica le circolari indicate, con allegati e gruppi destinatari.
     *
     * La copia nasce SOSPESA: una circolare duplicata e' quasi sempre una bozza da
     * correggere, e una bozza non deve comparire sul sito finche' qualcuno non la pubblica.
     * Le firme non si copiano: sono di chi ha firmato l'originale.
     *
     * @param   int[]  $ids  Numeri delle circolari
     *
     * @return  boolean
     */
    public function duplicate(array $ids): bool
    {
        if (!$this->getCurrentUser()->authorise('core.create', 'com_circolari')) {
            throw new \RuntimeException(Text::_('JERROR_CORE_CREATE_NOT_PERMITTED'), 403);
        }

        $db = $this->getDatabase();

        foreach ($ids as $id) {
            $id      = (int) $id;
            $tabella = $this->getTable();

            if (!$tabella->load($id)) {
                throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 404);
            }

            $allegati = AllegatiHelper::allegati($db, $id);
            $gruppi   = AllegatiHelper::gruppi($db, $id);

            $tabella->id               = 0;
            $tabella->title            = StringHelper::increment((string) $tabella->title);
            $tabella->alias            = '';
            $tabella->state            = 0;
            $tabella->hits             = 0;
            $tabella->created          = null;
            $tabella->created_by       = 0;
            $tabella->publish_up       = null;
            $tabella->publish_down     = null;
            $tabella->checked_out      = null;
            $tabella->checked_out_time = null;

            if (!$tabella->check() || !$tabella->store()) {
                throw new \RuntimeException((string) $tabella->getError());
            }

            AllegatiHelper::sostituisciAllegati($db, (int) $tabella->id, $allegati);
            AllegatiHelper::sostituisciGruppi($db, (int) $tabella->id, $gruppi);
        }

        $this->cleanCache();

        return true;
    }

    /**
     * Cancellando una circolare si cancellano anche allegati (le righe, non i file), gruppi
     * destinatari, firme e avvisi: da soli non vogliono dire piu' niente.
     *
     * @param   array  $pks  Numeri delle circolari
     *
     * @return  boolean
     */
    public function delete(&$pks)
    {
        $ids      = array_map('intval', (array) $pks);
        $riuscita = parent::delete($pks);

        // La cancellazione del core si ferma alla prima circolare che non puo' togliere:
        // quelle gia' tolte vanno ripulite comunque, anche se l'esito finale e' un errore.
        $this->togliRigheOrfane($ids);

        return $riuscita;
    }

    /**
     * Si cancella per sempre solo cio' che e' gia' nel cestino.
     *
     * Il core chiede soltanto il permesso: senza questo controllo basterebbe una richiesta
     * scritta a mano per far sparire una circolare pubblicata, con le sue firme.
     *
     * @param   object  $record  La riga della circolare.
     *
     * @return  boolean
     */
    protected function canDelete($record)
    {
        if (empty($record->id) || (int) $record->state !== -2) {
            return false;
        }

        return parent::canDelete($record);
    }

    /**
     * Toglie allegati, destinatari, firme e avvisi delle circolari che non esistono piu'.
     *
     * @param   int[]  $ids  Le circolari di cui era stata chiesta la cancellazione.
     */
    private function togliRigheOrfane(array $ids): void
    {
        if (!$ids) {
            return;
        }

        $db = $this->getDatabase();

        // Si puliscono solo le circolari che la cancellazione ha tolto davvero.
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__circolari'))
            ->whereIn($db->quoteName('id'), $ids);

        $rimaste = array_map('intval', $db->setQuery($query)->loadColumn() ?: []);
        $tolte   = array_values(array_diff($ids, $rimaste));

        if (!$tolte) {
            return;
        }

        foreach (['#__circolari_attachments', '#__circolari_usergroups', '#__circolari_firme'] as $tabella) {
            $query = $db->createQuery()
                ->delete($db->quoteName($tabella))
                ->whereIn($db->quoteName('circolare_id'), $tolte);

            $db->setQuery($query)->execute();
        }

        // Anche gli avvisi: il resoconto e i messaggi ancora in coda. Un avviso che porta a
        // una circolare cancellata non deve partire.
        (new CodaAvvisi($db))->togliCircolari($tolte);
    }
}

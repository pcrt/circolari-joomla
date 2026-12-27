<?php

/**
 * @package    Com_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace Pcrt\Component\Circolari\Site\Model;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\ItemModel;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;
use Pcrt\Component\Circolari\Administrator\Helper\AllegatiHelper;
use Pcrt\Component\Circolari\Administrator\Helper\VisibilitaHelper;

/**
 * Una circolare sul sito: la lettura, la firma dell'utente, l'elenco delle firme.
 */
class CircolareModel extends ItemModel
{
    /**
     * Le circolari gia' lette in questa richiesta.
     *
     * @var object[]
     */
    private array $lette = [];

    protected function populateState()
    {
        $app = Factory::getApplication();

        $this->setState('circolare.id', $app->getInput()->getInt('id', 0));
        $this->setState('params', $app->getParams());
    }

    /**
     * La circolare, se chi guarda puo' vederla.
     *
     * Il pubblico vede le circolari pubblicate (vedi VisibilitaHelper). Chi puo' lavorarci
     * le vede tutte, anche sospese o fuori dalle date: la proprieta' «pubblica» dice alla
     * pagina se avvisarlo.
     *
     * @param   integer  $pk  Numero della circolare
     *
     * @return  object
     *
     * @throws  \Exception  404 se non esiste o non e' visibile: i due casi non si distinguono,
     *                      per non rivelare che una circolare nascosta esiste.
     */
    public function getItem($pk = null)
    {
        $pk = (int) ($pk ?: $this->getState('circolare.id'));

        if (isset($this->lette[$pk])) {
            return $this->lette[$pk];
        }

        $circolare = $pk > 0 ? $this->leggi($pk, true) : null;

        if (!$circolare && $pk > 0) {
            $nascosta = $this->leggi($pk, false);

            if ($nascosta && $this->puoModificare($nascosta)) {
                $circolare = $nascosta;
            }
        }

        if (!$circolare) {
            throw new \Exception(Text::_('COM_CIRCOLARI_ERRORE_NON_TROVATA'), 404);
        }

        return $this->lette[$pk] = $circolare;
    }

    /**
     * Vero se l'utente puo' modificare la circolare.
     */
    public function puoModificare(object $circolare, ?User $utente = null): bool
    {
        $utente ??= $this->getCurrentUser();

        if ($utente->guest) {
            return false;
        }

        if ($utente->authorise('core.edit', 'com_circolari') || $utente->authorise('core.edit.state', 'com_circolari')) {
            return true;
        }

        return $utente->authorise('core.edit.own', 'com_circolari')
            && (int) $circolare->created_by === (int) $utente->id;
    }

    /**
     * Gli allegati della circolare, nell'ordine deciso da chi l'ha scritta.
     *
     * @return  array<int, array{id: int, path: string, title: string, ordering: int}>
     */
    public function getAllegati(int $id): array
    {
        return $id > 0 ? AllegatiHelper::allegati($this->getDatabase(), $id) : [];
    }

    /**
     * I pulsanti fra cui sceglie chi firma: quelli del tipo di firma della circolare.
     *
     * @return  object[]  Oggetti con «id» e «label»
     */
    public function getPulsanti(int $idTipo): array
    {
        if ($idTipo <= 0) {
            return [];
        }

        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName(['id', 'label']))
            ->from($db->quoteName('#__circolari_firmetipi_bottoni'))
            ->where($db->quoteName('firmatipo_id') . ' = :tipo')
            ->order($db->quoteName('ordering') . ' ASC, ' . $db->quoteName('id') . ' ASC')
            ->bind(':tipo', $idTipo, ParameterType::INTEGER);

        return $db->setQuery($query)->loadObjectList() ?: [];
    }

    /**
     * Vero se l'utente e' fra i destinatari che devono firmare.
     *
     * Conta l'appartenenza diretta a uno dei gruppi destinatari, la stessa regola con cui
     * parte l'avviso via email: chi riceve l'avviso e' chi puo' firmare.
     */
    public function puoFirmare(object $circolare, ?User $utente = null): bool
    {
        $utente ??= $this->getCurrentUser();

        if ($utente->guest || (int) $circolare->firma_obbligatoria !== 1) {
            return false;
        }

        $suoi        = array_map('intval', array_values((array) $utente->groups));
        $destinatari = AllegatiHelper::gruppi($this->getDatabase(), (int) $circolare->id);

        return (bool) array_intersect($suoi, $destinatari);
    }

    /**
     * Vero finche' il termine per firmare non e' passato. Senza termine si puo' sempre firmare.
     */
    public function firmaAperta(object $circolare): bool
    {
        if (empty($circolare->scadenza)) {
            return true;
        }

        // Date e ore sono in UTC, e scritte tutte nello stesso modo: si confrontano come testo.
        return (string) $circolare->scadenza >= Factory::getDate()->toSql();
    }

    /**
     * La firma che l'utente ha gia' messo sulla circolare, se c'e'.
     */
    public function getFirmaUtente(int $id, int $idUtente): ?object
    {
        if ($id <= 0 || $idUtente <= 0) {
            return null;
        }

        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName(['f.id', 'f.firmatipo_bottone_id', 'f.data_firma']))
            ->select('COALESCE(' . $db->quoteName('f.firma_label') . ', ' . $db->quoteName('b.label') . ') AS ' . $db->quoteName('scelta_label'))
            ->from($db->quoteName('#__circolari_firme', 'f'))
            ->join('LEFT', $db->quoteName('#__circolari_firmetipi_bottoni', 'b'), $db->quoteName('b.id') . ' = ' . $db->quoteName('f.firmatipo_bottone_id'))
            ->where($db->quoteName('f.circolare_id') . ' = :circolare')
            ->where($db->quoteName('f.user_id') . ' = :utente')
            ->bind(':circolare', $id, ParameterType::INTEGER)
            ->bind(':utente', $idUtente, ParameterType::INTEGER);

        return $db->setQuery($query)->loadObject() ?: null;
    }

    /**
     * Registra la firma dell'utente corrente.
     *
     * Le regole stanno qui e non nella pagina: una richiesta scritta a mano deve trovare gli
     * stessi controlli di un clic sul pulsante.
     *
     * @param   integer  $id          Numero della circolare
     * @param   integer  $idPulsante  Numero del pulsante scelto
     *
     * @return  void
     *
     * @throws  \RuntimeException  Con il motivo, se la firma non si puo' registrare
     * @throws  \Exception         404 se la circolare non e' visibile
     */
    public function firma(int $id, int $idPulsante): void
    {
        $utente    = $this->getCurrentUser();
        $circolare = $this->getItem($id);

        if ((int) $circolare->firma_obbligatoria !== 1) {
            throw new \RuntimeException(Text::_('COM_CIRCOLARI_ERRORE_FIRMA_NON_PREVISTA'), 400);
        }

        if (!$this->puoFirmare($circolare, $utente)) {
            throw new \RuntimeException(Text::_('COM_CIRCOLARI_ERRORE_FIRMA_NON_DESTINATARIO'), 403);
        }

        if (!$this->firmaAperta($circolare)) {
            throw new \RuntimeException(Text::_('COM_CIRCOLARI_ERRORE_FIRMA_SCADUTA'), 403);
        }

        $etichetta = '';

        foreach ($this->getPulsanti((int) $circolare->tipologia_firma_id) as $pulsante) {
            if ((int) $pulsante->id === $idPulsante) {
                $etichetta = (string) $pulsante->label;
                break;
            }
        }

        if ($etichetta === '') {
            throw new \RuntimeException(Text::_('COM_CIRCOLARI_ERRORE_FIRMA_PULSANTE'), 400);
        }

        if ($this->getFirmaUtente($id, (int) $utente->id)) {
            throw new \RuntimeException(Text::_('COM_CIRCOLARI_ERRORE_FIRMA_GIA_FATTA'), 409);
        }

        $idUtente = (int) $utente->id;
        $quando   = Factory::getDate()->toSql();
        $db       = $this->getDatabase();

        // Insieme al numero del pulsante si salva il suo testo: se un domani il pulsante
        // viene rinominato o tolto, nel report resta cio' che la persona ha scelto davvero.
        $query = $db->createQuery()
            ->insert($db->quoteName('#__circolari_firme'))
            ->columns($db->quoteName(['circolare_id', 'user_id', 'firmatipo_bottone_id', 'firma_label', 'data_firma']))
            ->values(':circolare, :utente, :pulsante, :etichetta, :quando')
            ->bind(':circolare', $id, ParameterType::INTEGER)
            ->bind(':utente', $idUtente, ParameterType::INTEGER)
            ->bind(':pulsante', $idPulsante, ParameterType::INTEGER)
            ->bind(':etichetta', $etichetta)
            ->bind(':quando', $quando);

        try {
            $db->setQuery($query)->execute();
        } catch (\RuntimeException $errore) {
            // Due invii nello stesso istante: il secondo trova la firma del primo. La tabella
            // ammette una sola firma per persona e circolare (errore 1062 di MySQL).
            if ((int) $errore->getCode() === 1062) {
                throw new \RuntimeException(Text::_('COM_CIRCOLARI_ERRORE_FIRMA_GIA_FATTA'), 409, $errore);
            }

            throw $errore;
        }
    }

    /**
     * Tutte le firme della circolare, dalla piu' recente. Chi puo' vederle lo decide chi chiama.
     *
     * @return  object[]
     */
    public function getFirme(int $id): array
    {
        if ($id <= 0) {
            return [];
        }

        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName(['f.id', 'f.user_id', 'f.data_firma']))
            ->select('COALESCE(' . $db->quoteName('f.firma_label') . ', ' . $db->quoteName('b.label') . ') AS ' . $db->quoteName('scelta_label'))
            ->select($db->quoteName('u.name', 'user_name'))
            ->select($db->quoteName(['u.username', 'u.email']))
            ->from($db->quoteName('#__circolari_firme', 'f'))
            ->join('LEFT', $db->quoteName('#__users', 'u'), $db->quoteName('u.id') . ' = ' . $db->quoteName('f.user_id'))
            ->join('LEFT', $db->quoteName('#__circolari_firmetipi_bottoni', 'b'), $db->quoteName('b.id') . ' = ' . $db->quoteName('f.firmatipo_bottone_id'))
            ->where($db->quoteName('f.circolare_id') . ' = :circolare')
            ->order($db->quoteName('f.data_firma') . ' DESC, ' . $db->quoteName('f.id') . ' DESC')
            ->bind(':circolare', $id, ParameterType::INTEGER);

        return $db->setQuery($query)->loadObjectList() ?: [];
    }

    /**
     * Conta una lettura in piu'.
     */
    public function hit(int $id): void
    {
        if ($id <= 0) {
            return;
        }

        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->update($db->quoteName('#__circolari'))
            ->set($db->quoteName('hits') . ' = ' . $db->quoteName('hits') . ' + 1')
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        $db->setQuery($query)->execute();
    }

    /**
     * Legge una circolare con la sua categoria.
     *
     * @param   integer  $id             Numero della circolare
     * @param   boolean  $soloPubbliche  Vero per applicare le regole del pubblico
     */
    private function leggi(int $id, bool $soloPubbliche): ?object
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('c') . '.*')
            ->select($db->quoteName('cat.title', 'category_title'))
            ->from($db->quoteName('#__circolari', 'c'))
            ->where($db->quoteName('c.id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        if ($soloPubbliche) {
            VisibilitaHelper::unisciCategoria($query, $db);
            VisibilitaHelper::filtra($query, $db, $this->getCurrentUser());
        } else {
            $query->join('LEFT', $db->quoteName('#__categories', 'cat'), $db->quoteName('cat.id') . ' = ' . $db->quoteName('c.catid'));
        }

        $circolare = $db->setQuery($query)->loadObject();

        if (!$circolare) {
            return null;
        }

        $circolare->pubblica = $soloPubbliche;

        return $circolare;
    }
}

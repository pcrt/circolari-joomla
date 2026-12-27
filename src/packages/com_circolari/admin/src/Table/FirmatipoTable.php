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

use Joomla\CMS\Language\Text;
use Joomla\CMS\Table\Table;
use Joomla\CMS\User\CurrentUserInterface;
use Joomla\CMS\User\CurrentUserTrait;
use Joomla\Database\DatabaseInterface;
use Joomla\Event\DispatcherInterface;

/**
 * Un tipo di firma (tabella #__circolari_firmetipi): il nome, i testi dell'avviso via email
 * e, in una tabella a parte, i pulsanti fra cui sceglie chi firma.
 */
class FirmatipoTable extends Table implements CurrentUserInterface
{
    use CurrentUserTrait;

    /**
     * @var boolean
     */
    protected $_supportNullValue = true;

    public function __construct(DatabaseInterface $db, ?DispatcherInterface $dispatcher = null)
    {
        parent::__construct('#__circolari_firmetipi', 'id', $db, $dispatcher);

        $this->setColumnAlias('published', 'state');
    }

    /**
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

        $this->nome = trim((string) $this->nome);

        if ($this->nome === '') {
            $this->setError(Text::_('COM_CIRCOLARI_ERRORE_NOME_TIPO_MANCANTE'));

            return false;
        }

        $this->email_subject  = trim((string) $this->email_subject);
        $this->dirigente_nome = trim((string) $this->dirigente_nome);

        if (empty($this->id)) {
            $this->ordering = (int) $this->getNextOrder();
        }

        return true;
    }

    /**
     * @param   boolean  $updateNulls  Scrive anche le colonne a NULL
     *
     * @return  boolean
     */
    public function store($updateNulls = true)
    {
        $utente = $this->getCurrentUser();

        if (empty($this->id) && empty($this->created_by)) {
            $this->created_by = (int) $utente->id;
        }

        $this->modified_by = (int) $utente->id;

        return parent::store($updateNulls);
    }
}

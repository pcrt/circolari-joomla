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

use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\MVC\Model\ListModel;
use Joomla\Database\ParameterType;

/**
 * L'elenco dei tipi di firma.
 */
class FirmetipiModel extends ListModel
{
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        if (empty($config['filter_fields'])) {
            $config['filter_fields'] = [
                'id', 'a.id',
                'nome', 'a.nome',
                'state', 'a.state',
                'ordering', 'a.ordering',
                'published',
            ];
        }

        parent::__construct($config, $factory);
    }

    protected function populateState($ordering = 'a.nome', $direction = 'ASC')
    {
        parent::populateState($ordering, $direction);
    }

    protected function getStoreId($id = '')
    {
        $id .= ':' . $this->getState('filter.search');
        $id .= ':' . $this->getState('filter.published');

        return parent::getStoreId($id);
    }

    protected function getListQuery()
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery();

        // Quanti pulsanti ha il tipo: zero vuol dire che serve solo per l'avviso via email.
        $pulsanti = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__circolari_firmetipi_bottoni', 'b'))
            ->where($db->quoteName('b.firmatipo_id') . ' = ' . $db->quoteName('a.id'));

        $query->select(
            $this->getState(
                'list.select',
                [
                    $db->quoteName('a.id'),
                    $db->quoteName('a.nome'),
                    $db->quoteName('a.descrizione'),
                    $db->quoteName('a.state'),
                    $db->quoteName('a.ordering'),
                    $db->quoteName('a.checked_out'),
                    $db->quoteName('a.checked_out_time'),
                ]
            )
        )
            ->select('(' . $pulsanti . ') AS ' . $db->quoteName('pulsanti'))
            ->select($db->quoteName('uc.name', 'editor'))
            ->from($db->quoteName('#__circolari_firmetipi', 'a'))
            ->join('LEFT', $db->quoteName('#__users', 'uc'), $db->quoteName('uc.id') . ' = ' . $db->quoteName('a.checked_out'));

        $stato = (string) $this->getState('filter.published');

        if (is_numeric($stato)) {
            $stato = (int) $stato;
            $query->where($db->quoteName('a.state') . ' = :stato')
                ->bind(':stato', $stato, ParameterType::INTEGER);
        } elseif ($stato === '') {
            $query->whereIn($db->quoteName('a.state'), [0, 1]);
        }

        $cerca = trim((string) $this->getState('filter.search'));

        if ($cerca !== '') {
            if (stripos($cerca, 'id:') === 0) {
                $numero = (int) substr($cerca, 3);
                $query->where($db->quoteName('a.id') . ' = :numero')
                    ->bind(':numero', $numero, ParameterType::INTEGER);
            } else {
                $simile = '%' . str_replace(' ', '%', $cerca) . '%';
                $query->where($db->quoteName('a.nome') . ' LIKE :cerca')
                    ->bind(':cerca', $simile);
            }
        }

        $colonna   = $this->state->get('list.ordering', 'a.nome');
        $direzione = strtoupper((string) $this->state->get('list.direction', 'ASC')) === 'ASC' ? 'ASC' : 'DESC';

        $query->order($db->escape($colonna) . ' ' . $direzione);

        return $query;
    }
}

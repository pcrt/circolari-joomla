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
 * L'elenco delle circolari nell'amministrazione.
 */
class CircolariModel extends ListModel
{
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        if (empty($config['filter_fields'])) {
            // Le sole colonne per cui si puo' ordinare e i soli filtri ammessi.
            $config['filter_fields'] = [
                'id', 'a.id',
                'title', 'a.title',
                'state', 'a.state',
                'ordering', 'a.ordering',
                'created', 'a.created',
                'scadenza', 'a.scadenza',
                'hits', 'a.hits',
                'category_title',
                'published',
                'category_id',
            ];
        }

        parent::__construct($config, $factory);
    }

    protected function populateState($ordering = 'a.id', $direction = 'DESC')
    {
        parent::populateState($ordering, $direction);
    }

    protected function getStoreId($id = '')
    {
        $id .= ':' . $this->getState('filter.search');
        $id .= ':' . $this->getState('filter.published');
        $id .= ':' . $this->getState('filter.category_id');

        return parent::getStoreId($id);
    }

    protected function getListQuery()
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery();

        $query->select(
            $this->getState(
                'list.select',
                [
                    $db->quoteName('a.id'),
                    $db->quoteName('a.title'),
                    $db->quoteName('a.alias'),
                    $db->quoteName('a.catid'),
                    $db->quoteName('a.state'),
                    $db->quoteName('a.ordering'),
                    $db->quoteName('a.firma_obbligatoria'),
                    $db->quoteName('a.tipologia_firma_id'),
                    $db->quoteName('a.scadenza'),
                    $db->quoteName('a.hits'),
                    $db->quoteName('a.created'),
                    $db->quoteName('a.created_by'),
                    $db->quoteName('a.checked_out'),
                    $db->quoteName('a.checked_out_time'),
                    $db->quoteName('a.publish_up'),
                    $db->quoteName('a.publish_down'),
                ]
            )
        )
            ->select(
                [
                    $db->quoteName('c.title', 'category_title'),
                    $db->quoteName('uc.name', 'editor'),
                    $db->quoteName('ua.name', 'author_name'),
                    $db->quoteName('t.nome', 'tipologia_nome'),
                ]
            )
            ->from($db->quoteName('#__circolari', 'a'))
            ->join('LEFT', $db->quoteName('#__categories', 'c'), $db->quoteName('c.id') . ' = ' . $db->quoteName('a.catid'))
            ->join('LEFT', $db->quoteName('#__users', 'uc'), $db->quoteName('uc.id') . ' = ' . $db->quoteName('a.checked_out'))
            ->join('LEFT', $db->quoteName('#__users', 'ua'), $db->quoteName('ua.id') . ' = ' . $db->quoteName('a.created_by'))
            ->join('LEFT', $db->quoteName('#__circolari_firmetipi', 't'), $db->quoteName('t.id') . ' = ' . $db->quoteName('a.tipologia_firma_id'));

        // Stato: senza filtro si vedono pubblicate e sospese, non l'archivio ne' il cestino.
        $stato = (string) $this->getState('filter.published');

        if (is_numeric($stato)) {
            $stato = (int) $stato;
            $query->where($db->quoteName('a.state') . ' = :stato')
                ->bind(':stato', $stato, ParameterType::INTEGER);
        } elseif ($stato === '') {
            $query->whereIn($db->quoteName('a.state'), [0, 1]);
        }

        $categoria = $this->getState('filter.category_id');

        if (is_numeric($categoria)) {
            $categoria = (int) $categoria;
            $query->where($db->quoteName('a.catid') . ' = :categoria')
                ->bind(':categoria', $categoria, ParameterType::INTEGER);
        }

        $cerca = trim((string) $this->getState('filter.search'));

        if ($cerca !== '') {
            if (stripos($cerca, 'id:') === 0) {
                $numero = (int) substr($cerca, 3);
                $query->where($db->quoteName('a.id') . ' = :numero')
                    ->bind(':numero', $numero, ParameterType::INTEGER);
            } else {
                $simile = '%' . str_replace(' ', '%', $cerca) . '%';

                // Una condizione sola, fra parentesi: non dipende da cio' che c'e' prima.
                $query->where(
                    '(' . $db->quoteName('a.title') . ' LIKE :cerca1 OR ' . $db->quoteName('a.alias') . ' LIKE :cerca2)'
                )
                    ->bind([':cerca1', ':cerca2'], $simile);
            }
        }

        // La colonna di ordinamento e' gia' stata confrontata con l'elenco ammesso.
        $colonna   = $this->state->get('list.ordering', 'a.id');
        $direzione = strtoupper((string) $this->state->get('list.direction', 'DESC')) === 'ASC' ? 'ASC' : 'DESC';

        $query->order($db->escape($colonna) . ' ' . $direzione);

        return $query;
    }
}

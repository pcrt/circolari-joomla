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
use Joomla\CMS\MVC\Model\ListModel;
use Pcrt\Component\Circolari\Administrator\Helper\VisibilitaHelper;

/**
 * L'elenco delle circolari sul sito: tutte, oppure quelle di una categoria con le sue
 * sottocategorie, dalla piu' recente.
 */
class CircolariModel extends ListModel
{
    /**
     * Lo stato si legge dalla richiesta a ogni pagina: sul sito un elenco non deve
     * «ricordare» in sessione dove era arrivato l'ultimo visitatore.
     */
    protected function populateState($ordering = null, $direction = null)
    {
        $app    = Factory::getApplication();
        $input  = $app->getInput();
        $params = $app->getParams();

        $this->setState('params', $params);
        $this->setState('filter.catid', $input->getInt('catid', 0));

        $perPagina = (int) $params->get('numero', 0);

        if ($perPagina <= 0) {
            $perPagina = (int) $app->get('list_limit', 20);
        }

        $this->setState('list.limit', $perPagina);
        $this->setState('list.start', $input->get('limitstart', 0, 'uint'));
    }

    protected function getStoreId($id = '')
    {
        return parent::getStoreId($id . ':' . $this->getState('filter.catid'));
    }

    protected function getListQuery()
    {
        $db     = $this->getDatabase();
        $utente = $this->getCurrentUser();

        $query = $db->createQuery()
            ->select(
                $db->quoteName(
                    [
                        'c.id', 'c.title', 'c.alias', 'c.catid', 'c.image', 'c.created', 'c.publish_up',
                        'c.publish_down', 'c.firma_obbligatoria', 'c.scadenza', 'c.hits',
                    ]
                )
            )
            ->select($db->quoteName('cat.title', 'category_title'))
            ->select('COALESCE(' . $db->quoteName('c.publish_up') . ', ' . $db->quoteName('c.created') . ') AS ' . $db->quoteName('pubblicata'))
            ->from($db->quoteName('#__circolari', 'c'));

        VisibilitaHelper::unisciCategoria($query, $db);

        // Chi puo' cambiare lo stato vede anche le circolari programmate e quelle scadute:
        // la pagina le segnala con un'etichetta.
        VisibilitaHelper::filtra($query, $db, $utente, $utente->authorise('core.edit.state', 'com_circolari'));

        $categoria = (int) $this->getState('filter.catid');

        if ($categoria > 0) {
            VisibilitaHelper::nellaCategoria($query, $db, $categoria);
        }

        $query->order($db->quoteName('pubblicata') . ' DESC, ' . $db->quoteName('c.id') . ' DESC');

        return $query;
    }
}

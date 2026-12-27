<?php

/**
 * @package    Com_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace Pcrt\Component\Circolari\Site\View\Circolari;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Pcrt\Component\Circolari\Site\Helper\PaginaHelper;

/**
 * L'elenco delle circolari sul sito.
 */
class HtmlView extends BaseHtmlView
{
    /**
     * @var object[]
     */
    protected $items = [];

    /**
     * @var \Joomla\CMS\Pagination\Pagination
     */
    protected $pagination;

    /**
     * @var \Joomla\Registry\Registry
     */
    protected $state;

    /**
     * @var \Joomla\Registry\Registry
     */
    protected $params;

    /**
     * La categoria dell'elenco; null quando l'elenco e' di tutte le categorie.
     *
     * @var \Joomla\CMS\Categories\CategoryNode|null
     */
    protected $categoria;

    /**
     * Il titolo della pagina.
     *
     * @var string
     */
    protected $titolo = '';

    /**
     * Vero se l'utente puo' inserire una circolare: la pagina gli mostra il pulsante.
     *
     * @var boolean
     */
    protected $puoInserire = false;

    /**
     * Le classi CSS in piu' per il contenitore della pagina, precedute da uno spazio.
     *
     * @var string
     */
    protected $classi = '';

    public function display($tpl = null): void
    {
        $app = Factory::getApplication();

        /** @var \Pcrt\Component\Circolari\Site\Model\CircolariModel $modello */
        $modello = $this->getModel();
        $modello->setUseExceptions(true);

        $this->state      = $modello->getState();
        $this->params     = $this->state->get('params');
        $this->items      = $modello->getItems();
        $this->pagination = $modello->getPagination();

        $idCategoria = (int) $this->state->get('filter.catid');

        if ($idCategoria > 0) {
            $this->categoria = $app->bootComponent('com_circolari')->getCategory(['access' => true])->get($idCategoria);

            if (!$this->categoria) {
                throw new \Exception(Text::_('JGLOBAL_CATEGORY_NOT_FOUND'), 404);
            }
        }

        $this->puoInserire = $this->getCurrentUser()->authorise('core.create', 'com_circolari');

        $this->preparaDocumento($idCategoria);

        $this->classi = PaginaHelper::classi();

        parent::display($tpl);
    }

    /**
     * Titolo, briciole di pane e descrizione per i motori di ricerca.
     *
     * Quando la pagina e' proprio quella di una voce di menu valgono le scelte della voce.
     * Quando ci si arriva scendendo in una sottocategoria, il titolo e' quello della categoria.
     */
    private function preparaDocumento(int $idCategoria): void
    {
        $app    = Factory::getApplication();
        $attiva = $app->getMenu()->getActive();

        $dallaVoce = $attiva
            && $attiva->component === 'com_circolari'
            && ($attiva->query['view'] ?? '') === 'circolari'
            && (int) ($attiva->query['catid'] ?? 0) === $idCategoria;

        if ($dallaVoce) {
            $this->titolo = $this->params->get('show_page_heading')
                ? (string) ($this->params->get('page_heading') ?: $attiva->title)
                : (string) ($this->categoria ? $this->categoria->title : $attiva->title);

            $this->setDocumentTitle((string) ($this->params->get('page_title') ?: $this->titolo));

            if ($this->params->get('menu-meta_description')) {
                $this->getDocument()->setDescription($this->params->get('menu-meta_description'));
            }

            if ($this->params->get('robots')) {
                $this->getDocument()->setMetaData('robots', $this->params->get('robots'));
            }

            return;
        }

        $this->titolo = $this->categoria ? (string) $this->categoria->title : Text::_('COM_CIRCOLARI_ELENCO_TITOLO');

        $this->setDocumentTitle($this->titolo);

        if ($this->categoria) {
            $app->getPathway()->addItem($this->categoria->title);

            if ($this->categoria->metadesc) {
                $this->getDocument()->setDescription($this->categoria->metadesc);
            }
        }
    }
}

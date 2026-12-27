<?php

/**
 * @package    Com_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace Pcrt\Component\Circolari\Site\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Categories\CategoryFactoryInterface;
use Joomla\CMS\Categories\CategoryInterface;
use Joomla\CMS\Component\Router\RouterView;
use Joomla\CMS\Component\Router\RouterViewConfiguration;
use Joomla\CMS\Component\Router\Rules\MenuRules;
use Joomla\CMS\Component\Router\Rules\NomenuRules;
use Joomla\CMS\Component\Router\Rules\PreprocessRules;
use Joomla\CMS\Component\Router\Rules\StandardRules;
use Joomla\CMS\Menu\AbstractMenu;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * Gli indirizzi leggibili del componente.
 *
 * Tre viste: l'elenco di una categoria (con le sue sottocategorie), la circolare, il modulo
 * di inserimento. Un indirizzo ha la forma voce-di-menu/categoria/alias-della-circolare;
 * la categoria non compare quando la voce di menu punta gia' a quella categoria.
 * Nell'indirizzo non ci sono numeri: la circolare si riconosce dall'alias, che e' unico.
 */
class Router extends RouterView
{
    /**
     * @var CategoryFactoryInterface
     */
    private $categoryFactory;

    /**
     * @var DatabaseInterface
     */
    private $db;

    /**
     * @var CategoryInterface[]
     */
    private $alberi = [];

    public function __construct(SiteApplication $app, AbstractMenu $menu, CategoryFactoryInterface $categoryFactory, DatabaseInterface $db)
    {
        $this->categoryFactory = $categoryFactory;
        $this->db              = $db;

        $circolari = new RouterViewConfiguration('circolari');
        $circolari->setKey('catid')->setNestable();
        $this->registerView($circolari);

        $circolare = new RouterViewConfiguration('circolare');
        $circolare->setKey('id')->setParent($circolari, 'catid');
        $this->registerView($circolare);

        $this->registerView(new RouterViewConfiguration('form'));

        parent::__construct($app, $menu);

        // A un indirizzo che porta solo il numero della circolare aggiunge alias e categoria.
        $completa = new PreprocessRules($circolare, '#__circolari', 'id', 'catid');
        $completa->setDatabase($this->db);

        $this->attachRule($completa);
        $this->attachRule(new MenuRules($this));
        $this->attachRule(new StandardRules($this));
        $this->attachRule(new NomenuRules($this));
    }

    /**
     * Prepara l'indirizzo prima che le regole lo costruiscano.
     *
     * L'elenco di tutte le categorie si chiede con la categoria 0. Chi scrive l'indirizzo a
     * mano (per esempio nel pulsante del modulo) di solito non la mette: senza, la voce di
     * menu dell'elenco non verrebbe riconosciuta e l'indirizzo uscirebbe nella forma lunga.
     *
     * @param   array  $query  I parametri dell'indirizzo
     *
     * @return  array
     */
    public function preprocess($query)
    {
        if (($query['view'] ?? '') === 'circolari' && !isset($query['catid'])) {
            $query['catid'] = 0;
        }

        return parent::preprocess($query);
    }

    /**
     * Il percorso di una categoria, dalla categoria su fino alla radice (numero 0).
     *
     * @param   string  $id     Numero della categoria; 0 vuol dire «tutte»
     * @param   array   $query  La richiesta
     *
     * @return  array  numero => alias
     */
    public function getCircolariSegment($id, $query)
    {
        $categoria = $this->categorie(['access' => true])->get((int) $id);

        if (!$categoria) {
            return [];
        }

        $percorso    = array_reverse($categoria->getPath(), true);
        $percorso[0] = '1:root';

        foreach ($percorso as &$segmento) {
            [, $segmento] = explode(':', $segmento, 2);
        }

        return $percorso;
    }

    /**
     * Il pezzo di indirizzo di una circolare: il suo alias.
     *
     * @param   string  $id     Numero, oppure numero:alias
     * @param   array   $query  La richiesta
     *
     * @return  array  numero => alias
     */
    public function getCircolareSegment($id, $query)
    {
        $id = (string) $id;

        if (strpos($id, ':')) {
            [$numero, $alias] = explode(':', $id, 2);

            return [(int) $numero => $alias];
        }

        return [(int) $id => $id];
    }

    /**
     * Da un pezzo di indirizzo alla sottocategoria che ha quell'alias.
     *
     * @param   string  $segment  Il pezzo di indirizzo
     * @param   array   $query    La richiesta ricostruita fin qui
     *
     * @return  integer|false
     */
    public function getCircolariId($segment, $query)
    {
        $categoria = $this->categorie(['access' => false])->get((int) ($query['catid'] ?? 0));

        if ($categoria) {
            foreach ($categoria->getChildren() as $figlia) {
                if ($figlia->alias == $segment) {
                    return (int) $figlia->id;
                }
            }
        }

        return false;
    }

    /**
     * Da un pezzo di indirizzo alla circolare che ha quell'alias.
     *
     * @param   string  $segment  Il pezzo di indirizzo
     * @param   array   $query    La richiesta ricostruita fin qui
     *
     * @return  integer|false
     */
    public function getCircolareId($segment, $query)
    {
        $segment   = (string) $segment;
        $categoria = (int) ($query['catid'] ?? 0);

        $dbquery = $this->db->createQuery()
            ->select($this->db->quoteName('id'))
            ->from($this->db->quoteName('#__circolari'))
            ->where($this->db->quoteName('alias') . ' = :alias')
            ->bind(':alias', $segment);

        if ($categoria > 0) {
            $dbquery->where($this->db->quoteName('catid') . ' = :categoria')
                ->bind(':categoria', $categoria, ParameterType::INTEGER);
        }

        $id = (int) $this->db->setQuery($dbquery)->loadResult();

        if ($id > 0) {
            return $id;
        }

        // Un vecchio indirizzo con il numero al posto dell'alias continua a funzionare.
        if (ctype_digit($segment) && (int) $segment > 0) {
            return (int) $segment;
        }

        return false;
    }

    /**
     * L'albero delle categorie, letto una volta sola per ogni combinazione di opzioni.
     */
    private function categorie(array $opzioni = []): CategoryInterface
    {
        $chiave = serialize($opzioni);

        if (!isset($this->alberi[$chiave])) {
            $this->alberi[$chiave] = $this->categoryFactory->createCategory($opzioni);
        }

        return $this->alberi[$chiave];
    }
}

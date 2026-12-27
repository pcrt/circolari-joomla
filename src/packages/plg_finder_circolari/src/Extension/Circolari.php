<?php

/**
 * @package    Plg_Finder_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace Pcrt\Plugin\Finder\Circolari\Extension;

\defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Event\Finder as FinderEvent;
use Joomla\CMS\Factory;
use Joomla\Component\Finder\Administrator\Indexer\Adapter;
use Joomla\Component\Finder\Administrator\Indexer\Helper;
use Joomla\Component\Finder\Administrator\Indexer\Result;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\QueryInterface;
use Joomla\Event\SubscriberInterface;
use Pcrt\Component\Circolari\Administrator\Helper\AllegatiHelper;
use Pcrt\Component\Circolari\Site\Helper\RouteHelper;

/**
 * Mette le circolari nella ricerca del sito (Smart Search).
 *
 * L'indice della ricerca tiene una copia di cio' che serve per decidere chi vede cosa:
 * stato, date di pubblicazione, livello di accesso. Qui quella copia si tiene allineata
 * alle regole del componente: una circolare si trova con la ricerca solo se si vede anche
 * nell'elenco.
 *
 * Perche' funzioni deve essere attivo anche il plugin «Contenuto - Smart Search» di Joomla:
 * e' lui che avvisa questo plugin quando una circolare viene salvata, pubblicata o eliminata.
 */
final class Circolari extends Adapter implements SubscriberInterface
{
    use DatabaseAwareTrait;

    /**
     * @var string
     */
    protected $context = 'Circolari';

    /**
     * @var string
     */
    protected $extension = 'com_circolari';

    /**
     * La vista che mostra un risultato.
     *
     * @var string
     */
    protected $layout = 'circolare';

    /**
     * Il nome del tipo di contenuto nell'indice.
     *
     * @var string
     */
    protected $type_title = 'Circolare';

    /**
     * @var string
     */
    protected $table = '#__circolari';

    /**
     * @var boolean
     */
    protected $autoloadLanguage = true;

    public static function getSubscribedEvents(): array
    {
        return array_merge(parent::getSubscribedEvents(), [
            'onFinderCategoryChangeState' => 'onFinderCategoryChangeState',
            'onFinderChangeState'         => 'onFinderChangeState',
            'onFinderAfterDelete'         => 'onFinderAfterDelete',
            'onFinderBeforeSave'          => 'onFinderBeforeSave',
            'onFinderAfterSave'           => 'onFinderAfterSave',
        ]);
    }

    protected function setup()
    {
        return true;
    }

    /**
     * Una categoria delle circolari e' stata pubblicata o sospesa: lo stato nell'indice
     * delle sue circolari cambia di conseguenza.
     */
    public function onFinderCategoryChangeState(FinderEvent\AfterCategoryChangeStateEvent $event): void
    {
        if ($event->getExtension() === 'com_circolari') {
            $this->categoryStateChange($event->getPks(), $event->getValue());
        }
    }

    /**
     * Una circolare e' stata eliminata: esce dall'indice.
     */
    public function onFinderAfterDelete(FinderEvent\AfterDeleteEvent $event): void
    {
        $contesto = $event->getContext();
        $riga     = $event->getItem();

        if (self::delleCircolari($contesto)) {
            $id = $riga->id;
        } elseif ($contesto === 'com_finder.index') {
            $id = $riga->link_id;
        } else {
            return;
        }

        $this->remove($id);
    }

    /**
     * Prima del salvataggio di una categoria: si annota il suo livello di accesso, per
     * capire dopo se e' cambiato.
     */
    public function onFinderBeforeSave(FinderEvent\BeforeSaveEvent $event): void
    {
        $riga = $event->getItem();

        if ($event->getContext() === 'com_categories.category' && !$event->getIsNew() && self::categoriaNostra($riga)) {
            $this->checkCategoryAccess($riga);
        }
    }

    /**
     * Dopo il salvataggio di una circolare la si indicizza di nuovo; dopo quello di una
     * categoria si aggiorna il livello di accesso delle sue circolari.
     */
    public function onFinderAfterSave(FinderEvent\AfterSaveEvent $event): void
    {
        $contesto = $event->getContext();
        $riga     = $event->getItem();

        if (self::delleCircolari($contesto)) {
            $this->reindex($riga->id);
        }

        if (
            $contesto === 'com_categories.category'
            && !$event->getIsNew()
            && self::categoriaNostra($riga)
            && $this->old_cataccess != $riga->access
        ) {
            $this->categoryAccessChange($riga);
        }
    }

    /**
     * Una o piu' circolari hanno cambiato stato dall'elenco (pubblica, sospendi, archivia,
     * cestina).
     */
    public function onFinderChangeState(FinderEvent\AfterChangeStateEvent $event): void
    {
        $contesto = $event->getContext();
        $ids      = $event->getPks();
        $valore   = $event->getValue();

        if (self::delleCircolari($contesto)) {
            $this->itemStateChange($ids, $valore);
        }

        // Il plugin viene disattivato: le circolari escono dalla ricerca.
        if ($contesto === 'com_plugins.plugin' && $valore === 0) {
            $this->pluginDisable($ids);
        }
    }

    /**
     * Prepara una circolare e la consegna all'indice.
     *
     * @param   Result  $item  La circolare come la da' getListQuery()
     *
     * @return  void
     */
    protected function index(Result $item)
    {
        if (ComponentHelper::isEnabled($this->extension) === false) {
            return;
        }

        // Le circolari non hanno una lingua: getListQuery() le marca «*», tutte le lingue.
        $item->setLanguage();

        $item->context = 'com_circolari.circolare';

        // Il testo passa per i plugin di contenuto, come nella pagina: si indicizza cio' che
        // il lettore vede, non i codici dei plugin.
        $item->summary = Helper::prepareContent((string) $item->summary, null, $item);

        // «url» e' il nome con cui l'indice riconosce la circolare; «route» l'indirizzo
        // che il router trasforma in quello leggibile.
        $item->url   = $this->getUrl($item->id, $this->extension, $this->layout);
        $item->route = RouteHelper::circolare((int) $item->id, (int) $item->catid, (string) $item->alias);

        $immagine = AllegatiHelper::percorsoPulito(explode('#', (string) $item->image, 2)[0]);

        if ($immagine !== '') {
            $item->imageUrl = $immagine;
            $item->imageAlt = '';
        }

        // Una circolare si trova solo se e' pubblicata in una categoria pubblicata.
        $item->state = $this->translateState($item->state, $item->cat_state);

        self::allineaDate($item);

        $item->addTaxonomy('Type', 'Circolare');

        $categoria = $this->getApplication()
            ->bootComponent('com_circolari')
            ->getCategory(['published' => false, 'access' => false])
            ->get((int) $item->catid);

        if (!$categoria) {
            return;
        }

        $item->addNestedTaxonomy('Category', $categoria, $this->translateState($categoria->published), $categoria->access, $categoria->language);
        $item->addTaxonomy('Language', $item->language);

        Helper::getContentExtras($item);

        $this->indexer->index($item);
    }

    /**
     * La lettura delle circolari da indicizzare.
     *
     * Le circolari non hanno un livello di accesso proprio: vale quello della categoria,
     * come nelle pagine del componente.
     *
     * @param   mixed  $query  Una lettura gia' avviata (con le sole condizioni), o null
     *
     * @return  QueryInterface
     */
    protected function getListQuery($query = null)
    {
        $db    = $this->getDatabase();
        $query = $query instanceof QueryInterface ? $query : $db->createQuery();

        $query->select('a.id, a.title, a.alias, a.description AS summary, a.image')
            ->select('a.state, a.catid, a.created AS start_date, a.created_by, a.modified, a.modified_by')
            ->select('a.publish_up AS publish_start_date, a.publish_down AS publish_end_date')
            ->select($db->quote('*') . ' AS language')
            ->select('c.title AS category, c.published AS cat_state, c.access AS access, c.access AS cat_access')
            ->select('u.name AS author')
            ->from($db->quoteName('#__circolari', 'a'))
            ->join('LEFT', $db->quoteName('#__categories', 'c'), 'c.id = a.catid')
            ->join('LEFT', $db->quoteName('#__users', 'u'), 'u.id = a.created_by');

        return $query;
    }

    /**
     * La lettura di stato e accesso usata quando cambia lo stato di una circolare o di una
     * categoria. Quella del core cerca una colonna «access» che le circolari non hanno.
     *
     * @return  QueryInterface
     */
    protected function getStateQuery()
    {
        $db = $this->getDatabase();

        return $db->createQuery()
            ->select('a.id, a.state AS state, c.published AS cat_state, c.access AS access, c.access AS cat_access')
            ->from($db->quoteName('#__circolari', 'a'))
            ->join('LEFT', $db->quoteName('#__categories', 'c'), 'c.id = a.catid');
    }

    /**
     * Lo stato da scrivere nell'indice: 1 (si trova) oppure 0.
     *
     * Per il core anche un contenuto archiviato si trova. Qui no: sul sito una circolare
     * archiviata non si vede, e la ricerca non deve mostrare cio' che l'elenco nasconde.
     *
     * @param   integer       $item      Lo stato della circolare
     * @param   integer|null  $category  Lo stato della categoria, se va considerato
     *
     * @return  integer
     */
    protected function translateState($item, $category = null)
    {
        if ($category !== null && (int) $category !== 1) {
            return 0;
        }

        return (int) $item === 1 ? 1 : 0;
    }

    /**
     * Allinea le date di pubblicazione al modo in cui la ricerca del core le confronta.
     *
     * La ricerca confronta le due date con l'ora corrente senza i secondi. Lasciate
     * com'erano, una circolare pubblicata alle 10:30:45 si troverebbe solo dalle 10:31:00
     * (nell'elenco si vede subito), e una circolare scaduta alle 10:30:00 si troverebbe
     * ancora fino alle 10:30:59 (nell'elenco non c'e' piu').
     *
     * - Inizio: se la pubblicazione e' gia' iniziata si tolgono i secondi, cosi' la
     *   circolare si trova appena pubblicata. Una data futura resta com'e'.
     * - Fine: si tolgono i secondi e poi un secondo ancora, cosi' la ricerca smette di
     *   mostrare la circolare all'inizio del minuto in cui scade, mai dopo l'elenco.
     *
     * In tutti e due i casi vale la regola di questo plugin: la ricerca non mostra mai
     * una circolare che l'elenco nasconde.
     *
     * @param   Result  $item  La circolare da indicizzare, con le date in UTC
     *
     * @return  void
     */
    private static function allineaDate(Result $item): void
    {
        $formato = '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/';
        $inizio  = $item->publish_start_date;
        $fine    = $item->publish_end_date;

        if (\is_string($inizio) && (int) $inizio !== 0 && preg_match($formato, $inizio) && $inizio <= Factory::getDate()->toSql()) {
            $item->publish_start_date = substr($inizio, 0, 17) . '00';
        }

        if (\is_string($fine) && (int) $fine !== 0 && preg_match($formato, $fine)) {
            $item->publish_end_date = Factory::getDate(substr($fine, 0, 17) . '00')->modify('-1 second')->toSql();
        }
    }

    /**
     * Vero per i due contesti con cui si salva una circolare: dall'amministrazione e dal
     * modulo del sito.
     */
    private static function delleCircolari(string $contesto): bool
    {
        return $contesto === 'com_circolari.circolare' || $contesto === 'com_circolari.form';
    }

    /**
     * Vero se la riga e' una categoria delle circolari.
     *
     * @param   object  $riga  La riga della categoria
     */
    private static function categoriaNostra($riga): bool
    {
        return \is_object($riga) && ($riga->extension ?? '') === 'com_circolari';
    }
}

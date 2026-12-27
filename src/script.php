<?php
/**
 * @package    Pkg_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

defined('_JEXEC') or die;

use Joomla\CMS\Access\Access;
use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Table\Asset;
use Joomla\CMS\Table\Category;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Component\Finder\Administrator\Indexer\Indexer;
use Joomla\Component\Finder\Administrator\Indexer\Taxonomy;
use Joomla\Database\DatabaseAwareInterface;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Filesystem\Folder;

/**
 * Lo script di installazione del pacchetto.
 *
 * Gira una volta sola per tutto il pacchetto, prima e dopo i tre pezzi (componente, modulo,
 * plugin): per questo i controlli sulle versioni stanno qui e non in ciascun pezzo. Se il
 * server non va bene, Joomla si ferma prima di aver copiato un solo file.
 *
 * Il file restituisce un oggetto e non dichiara una classe con un nome fisso: e' la forma
 * che Joomla chiede da quando gli script con la classe sono deprecati.
 */
return new class () implements InstallerScriptInterface, DatabaseAwareInterface {
    use DatabaseAwareTrait;

    /**
     * Le versioni minime. Sono le stesse scritte nel README e nella scheda del catalogo:
     * se cambiano qui, cambiano la'.
     */
    private const PHP_MINIMO    = '8.3.0';
    private const JOOMLA_MINIMO = '5.4.0';

    /**
     * I due permessi propri del componente e, per ciascuno, il permesso di Joomla da cui
     * prende la prima assegnazione: vede le firme chi oggi gestisce il componente, invia
     * gli avvisi chi oggi puo' pubblicare. Sono nati con la versione indicata sotto.
     */
    private const PERMESSI_PROPRI = [
        'circolari.firme'  => 'core.manage',
        'circolari.avvisi' => 'core.edit.state',
    ];
    private const VERSIONE_DEI_PERMESSI = '2.0.0';

    /**
     * Il plugin di ricerca c'era gia' prima di questa installazione?
     * Serve a postflight(): un plugin nuovo si accende, uno che c'era si lascia com'e'.
     */
    private bool $pluginPresentePrima = false;

    /**
     * La versione del componente che c'era prima di questa installazione; vuota se non c'era.
     * Serve a postflight(): i permessi propri si assegnano una volta sola.
     */
    private string $componentePrima = '';

    public function preflight(string $type, InstallerAdapter $adapter): bool
    {
        if ($type === 'uninstall') {
            return true;
        }

        $this->caricaLingua($adapter);

        $app = Factory::getApplication();

        if (version_compare(PHP_VERSION, self::PHP_MINIMO, '<')) {
            $app->enqueueMessage(Text::sprintf('PKG_CIRCOLARI_ERRORE_PHP', self::PHP_MINIMO, PHP_VERSION), 'error');

            return false;
        }

        if (version_compare(JVERSION, self::JOOMLA_MINIMO, '<')) {
            $app->enqueueMessage(Text::sprintf('PKG_CIRCOLARI_ERRORE_JOOMLA', self::JOOMLA_MINIMO, JVERSION), 'error');

            return false;
        }

        // Una versione piu' vecchia sopra una piu' nuova non si installa: il codice vecchio
        // non conosce le tabelle come le ha lasciate quello nuovo, e Joomla da solo non lo
        // impedisce.
        $installata = $this->versioneDi('package', 'pkg_circolari');
        $nuova      = (string) $adapter->getManifest()->version;

        if ($installata !== '' && $nuova !== '' && version_compare($nuova, $installata, '<')) {
            $app->enqueueMessage(Text::sprintf('PKG_CIRCOLARI_ERRORE_VERSIONE_PRECEDENTE', $nuova, $installata), 'error');

            return false;
        }

        $this->pluginPresentePrima = $this->idEstensione('plugin', 'circolari', 'finder') > 0;
        $this->componentePrima     = $this->versioneDi('component', 'com_circolari');

        return true;
    }

    public function install(InstallerAdapter $adapter): bool
    {
        return true;
    }

    public function update(InstallerAdapter $adapter): bool
    {
        return true;
    }

    public function uninstall(InstallerAdapter $adapter): bool
    {
        // Le tabelle le toglie il componente, le categorie le toglie Joomla. I file caricati
        // (allegati e copertine in images/) restano: sono documenti di chi usa il sito.
        // Questo passaggio viene prima che i tre pezzi siano tolti: il plugin c'e' ancora.
        $this->togliDallaRicerca();

        return true;
    }

    public function postflight(string $type, InstallerAdapter $adapter): bool
    {
        if ($type === 'uninstall') {
            return true;
        }

        $this->caricaLingua($adapter);

        // Joomla installa i plugin spenti. Un plugin di ricerca spento vuol dire circolari
        // che la ricerca del sito non trova, senza che nessuno capisca perche'. Si accende
        // solo se e' NUOVO: se c'era gia', spento o acceso, l'ha deciso l'amministratore.
        if (!$this->pluginPresentePrima) {
            $this->accendiPlugin();
        }

        $this->creaCategoriaIniziale();
        $this->creaCartelle();

        // I permessi propri si assegnano a chi installa per la prima volta e a chi arriva da
        // una versione che non li aveva. Dopo, chi li ha lo decide l'amministratore, e un
        // aggiornamento non deve rimettere quello che lui ha tolto.
        if ($this->componentePrima === '' || version_compare($this->componentePrima, self::VERSIONE_DEI_PERMESSI, '<')) {
            $this->assegnaPermessiPropri();
        }

        return true;
    }

    /**
     * Carica le stringhe del pacchetto dalla cartella da cui si sta installando.
     *
     * Prima dell'installazione i file di lingua non sono ancora al loro posto: senza questo,
     * un messaggio di errore uscirebbe come PKG_CIRCOLARI_ERRORE_PHP, che e' proprio il
     * momento in cui serve che si capisca.
     */
    private function caricaLingua(InstallerAdapter $adapter): void
    {
        $sorgente = (string) $adapter->getParent()->getPath('source');
        $lingua   = Factory::getApplication()->getLanguage();

        if ($sorgente !== '' && $lingua->load('pkg_circolari.sys', $sorgente)) {
            return;
        }

        // Dopo l'installazione le lingue di un pacchetto stanno nella cartella delle lingue
        // del sito: e' li' che Joomla le mette e le cerca, anche dall'amministrazione.
        $lingua->load('pkg_circolari.sys', JPATH_SITE);
    }

    /**
     * La versione installata di un'estensione; stringa vuota se non e' installata.
     */
    private function versioneDi(string $tipo, string $elemento): string
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('manifest_cache'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' = ' . $db->quote($tipo))
            ->where($db->quoteName('element') . ' = ' . $db->quote($elemento));

        $cache = json_decode((string) $db->setQuery($query)->loadResult(), true);

        return \is_array($cache) ? (string) ($cache['version'] ?? '') : '';
    }

    /**
     * Assegna i due permessi propri del componente ai gruppi che finora potevano fare la
     * stessa cosa con un permesso di Joomla.
     *
     * Senza questo passaggio i due permessi nascerebbero senza nessun gruppo: dopo
     * l'installazione solo i super utenti vedrebbero le firme e potrebbero inviare gli
     * avvisi, e chi pubblica le circolari si troverebbe senza l'interruttore dell'avviso.
     * Un permesso che ha gia' una regola non si tocca.
     */
    private function assegnaPermessiPropri(): void
    {
        try {
            // Le regole lette prima di questa installazione non valgono piu'.
            Access::clearStatics();

            $asset = new Asset($this->getDatabase());

            if (!$asset->loadByName('com_circolari')) {
                throw new \RuntimeException('com_circolari: asset non trovato');
            }

            $regole   = json_decode((string) $asset->rules, true);
            $regole   = \is_array($regole) ? $regole : [];
            $cambiate = false;

            foreach (self::PERMESSI_PROPRI as $proprio => $modello) {
                if (\array_key_exists($proprio, $regole)) {
                    continue;
                }

                $regole[$proprio] = $this->gruppiConIlPermesso($modello);
                $cambiate         = true;
            }

            if (!$cambiate) {
                return;
            }

            $asset->rules = (string) json_encode($regole);

            if (!$asset->check() || !$asset->store()) {
                throw new \RuntimeException((string) $asset->getError());
            }

            Access::clearStatics();
        } catch (\Throwable $errore) {
            // Non si fa fallire l'installazione: i permessi si assegnano in un minuto dalle
            // Opzioni del componente. Ma si dice, invece di lasciare funzioni che non compaiono.
            Factory::getApplication()->enqueueMessage(Text::_('PKG_CIRCOLARI_AVVISO_PERMESSI'), 'warning');
        }
    }

    /**
     * La regola che da' un permesso nuovo agli stessi gruppi che hanno gia' un permesso di
     * Joomla sul componente.
     *
     * In Joomla un gruppo eredita dal gruppo da cui discende: basta scrivere la regola dove
     * il permesso comincia («consentito») e, se un gruppo piu' in basso lo ha negato, dove
     * finisce («negato»). Il risultato vale per ogni gruppo quanto il permesso preso a modello.
     *
     * @param   string  $modello  Il permesso di Joomla da imitare, per esempio core.manage
     *
     * @return  array<int, int>  numero del gruppo => 1 (consentito) oppure 0 (negato)
     */
    private function gruppiConIlPermesso(string $modello): array
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName(['id', 'parent_id']))
            ->from($db->quoteName('#__usergroups'))
            ->order($db->quoteName('lft') . ' ASC');

        $regola = [];
        $loHa   = [];

        // In ordine di albero: ogni gruppo viene dopo quello da cui discende.
        foreach ($db->setQuery($query)->loadObjectList() ?: [] as $gruppo) {
            $id        = (int) $gruppo->id;
            $loHa[$id] = (bool) Access::checkGroup($id, $modello, 'com_circolari');

            // I super utenti possono gia' tutto: una regola per loro non cambierebbe niente.
            if (Access::checkGroup($id, 'core.admin')) {
                continue;
            }

            if ($loHa[$id] !== ($loHa[(int) $gruppo->parent_id] ?? false)) {
                $regola[$id] = $loHa[$id] ? 1 : 0;
            }
        }

        return $regola;
    }

    private function idEstensione(string $tipo, string $elemento, string $cartella = ''): int
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('extension_id'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' = ' . $db->quote($tipo))
            ->where($db->quoteName('element') . ' = ' . $db->quote($elemento))
            ->where($db->quoteName('folder') . ' = ' . $db->quote($cartella));

        return (int) $db->setQuery($query)->loadResult();
    }

    private function accendiPlugin(): void
    {
        $id = $this->idEstensione('plugin', 'circolari', 'finder');

        if ($id === 0) {
            return;
        }

        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->update($db->quoteName('#__extensions'))
            ->set($db->quoteName('enabled') . ' = 1')
            ->where($db->quoteName('extension_id') . ' = ' . $id);

        $db->setQuery($query)->execute();
    }

    /**
     * Toglie le circolari dall'indice della ricerca del sito (Smart Search).
     *
     * Joomla non lo fa da solo: tolto il plugin, le voci resterebbero nell'indice e la
     * ricerca continuerebbe a proporre pagine che non esistono piu'.
     */
    private function togliDallaRicerca(): void
    {
        try {
            $db    = $this->getDatabase();
            $query = $db->createQuery()
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__finder_types'))
                ->where($db->quoteName('title') . ' = ' . $db->quote('Circolare'));
            $tipo = (int) $db->setQuery($query)->loadResult();

            if ($tipo === 0) {
                return;
            }

            $query = $db->createQuery()
                ->select($db->quoteName('link_id'))
                ->from($db->quoteName('#__finder_links'))
                ->where($db->quoteName('type_id') . ' = ' . $tipo);
            $voci = $db->setQuery($query)->loadColumn() ?: [];

            if ($voci && class_exists(Indexer::class)) {
                $indice = new Indexer($db);

                foreach ($voci as $voce) {
                    $indice->remove((int) $voce, false);
                }

                // Categorie e tipo rimasti senza voci: una volta sola, alla fine.
                Taxonomy::removeOrphanNodes();
            }

            $query = $db->createQuery()
                ->delete($db->quoteName('#__finder_types'))
                ->where($db->quoteName('id') . ' = ' . $tipo);
            $db->setQuery($query)->execute();
        } catch (\Throwable $errore) {
            // La ricerca non deve impedire la disinstallazione: l'indice si puo' sempre
            // svuotare dalla sua pagina di manutenzione.
        }
    }

    /**
     * Crea le cartelle dei file caricati, se mancano.
     *
     * Non e' indispensabile (il primo caricamento le creerebbe), ma cosi' il selettore dei
     * file dell'amministrazione si apre subito nella cartella delle circolari. Se non si
     * riesce a scrivere, per esempio su un sito con il disco in sola lettura, non e' un
     * errore dell'installazione: si prosegue.
     */
    private function creaCartelle(): void
    {
        foreach (['images/circolari', 'images/circolari/covers'] as $cartella) {
            $piena = JPATH_ROOT . '/' . $cartella;

            if (is_dir($piena)) {
                continue;
            }

            try {
                Folder::create($piena);
            } catch (\Throwable $errore) {
                return;
            }
        }
    }

    /**
     * Crea la prima categoria, se il componente non ne ha nessuna.
     *
     * Ogni circolare sta in una categoria, e le categorie sono quelle di Joomla. Su un sito
     * appena installato non ce n'e' nessuna: chi apre «Nuova circolare» troverebbe un campo
     * obbligatorio senza niente da scegliere. Se una categoria esiste gia' non si tocca
     * nulla, quindi rifare l'installazione non ne aggiunge altre.
     */
    private function creaCategoriaIniziale(): void
    {
        $app = Factory::getApplication();

        try {
            $db    = $this->getDatabase();
            $query = $db->createQuery()
                ->select('COUNT(*)')
                ->from($db->quoteName('#__categories'))
                ->where($db->quoteName('extension') . ' = ' . $db->quote('com_circolari'));

            if ((int) $db->setQuery($query)->loadResult() > 0) {
                return;
            }

            // Chi installa dal pannello e' l'autore della categoria. Dalla riga di comando non
            // c'e' un utente collegato: l'autore resta vuoto, e va bene cosi'.
            $utente = $app->getIdentity();

            if ($utente === null) {
                $utente = Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById(0);
            }

            $categoria = new Category($db);
            $categoria->setCurrentUser($utente);

            $categoria->extension       = 'com_circolari';
            $categoria->title           = Text::_('PKG_CIRCOLARI_CATEGORIA_INIZIALE');
            $categoria->alias           = '';
            $categoria->description     = '';
            $categoria->note            = '';
            $categoria->published       = 1;
            $categoria->access          = (int) $app->get('access', 1);
            $categoria->params          = '{}';
            $categoria->metadata        = '{}';
            $categoria->metadesc        = '';
            $categoria->metakey         = '';
            $categoria->language        = '*';
            $categoria->created_user_id = (int) $utente->id;

            $categoria->setLocation($categoria->getRootId(), 'last-child');

            if (!$categoria->check() || !$categoria->store(true)) {
                throw new \RuntimeException((string) $categoria->getError());
            }

            $categoria->rebuildPath((int) $categoria->id);
        } catch (\Throwable $errore) {
            // Non si fa fallire l'installazione per una categoria: si crea in un minuto da
            // Circolari > Categorie. Ma si dice, invece di lasciare un modulo che non salva.
            $app->enqueueMessage(Text::_('PKG_CIRCOLARI_AVVISO_CATEGORIA'), 'warning');
        }
    }
};

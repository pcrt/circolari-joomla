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
use Joomla\CMS\User\CurrentUserInterface;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Component\Finder\Administrator\Indexer\Indexer;
use Joomla\Component\Finder\Administrator\Indexer\Taxonomy;
use Joomla\Database\DatabaseAwareInterface;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Filesystem\Folder;

/**
 * Lo script di installazione del pacchetto.
 *
 * Gira una volta sola per tutto il pacchetto, prima e dopo i quattro pezzi (componente,
 * modulo, plugin di ricerca, plugin delle attivita' pianificate): per questo i controlli
 * sulle versioni stanno qui e non in ciascun pezzo. Se il server non va bene, Joomla si
 * ferma prima di aver copiato un solo file.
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
     * La prima versione pubblicata. Quelle di prima non sono mai state distribuite: un sito
     * che ne avesse una ha tabelle dallo stesso nome e da un'altra struttura, che questo
     * pacchetto non converte. Vedi tabelleDiPrima().
     */
    private const PRIMA_VERSIONE_PUBBLICA = '2.0.0';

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
     * L'attivita' pianificata che spedisce gli avvisi via email: il suo tipo (lo definisce
     * il plugin delle attivita', lo cerca il componente) e ogni quanti minuti parte quando
     * la crea l'installazione. Con i 50 messaggi per volta delle Opzioni sono fino a 600
     * messaggi all'ora: chi vuole un altro ritmo cambia l'intervallo nell'attivita'.
     */
    private const ATTIVITA_AVVISI      = 'circolari.avvisi';
    private const MINUTI_FRA_GLI_INVII = 5;

    /**
     * Il plugin di ricerca c'era gia' prima di questa installazione?
     * Serve a postflight(): un plugin nuovo si accende, uno che c'era si lascia com'e'.
     */
    private bool $pluginPresentePrima = false;

    /**
     * Il plugin delle attivita' pianificate c'era gia' prima di questa installazione?
     * Serve a postflight(): se e' nuovo si accende e si crea la sua attivita'; se c'era,
     * plugin e attivita' restano come li ha lasciati l'amministratore.
     */
    private bool $attivitaPresentePrima = false;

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

        // Lo schema delle tabelle e' scritto per MySQL e MariaDB. Su un altro database Joomla
        // non trova un file SQL adatto e prosegue lo stesso: il componente risulterebbe
        // installato, senza le sue tabelle.
        $database = $this->databaseNonAdatto();

        if ($database !== '') {
            $app->enqueueMessage(Text::sprintf('PKG_CIRCOLARI_ERRORE_DATABASE', $database), 'error');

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

        // Le tabelle di prima della versione pubblica non si convertono da sole, e Joomla
        // non se ne accorge: metterebbe il codice nuovo sopra le tabelle vecchie, e la
        // disinstallazione, dopo, le cancellerebbe con i loro dati. Ci si ferma qui.
        if ($this->tabelleDiPrima()) {
            $app->enqueueMessage(Text::sprintf('PKG_CIRCOLARI_ERRORE_TABELLE_PRECEDENTI', self::PRIMA_VERSIONE_PUBBLICA), 'error');

            return false;
        }

        $this->pluginPresentePrima   = $this->idEstensione('plugin', 'circolari', 'finder') > 0;
        $this->attivitaPresentePrima = $this->idEstensione('plugin', 'circolari', 'task') > 0;
        $this->componentePrima       = $this->versioneDi('component', 'com_circolari');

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
        // Questo passaggio viene prima che i quattro pezzi siano tolti: i plugin ci sono ancora.
        $this->togliDallaRicerca();
        $this->togliAttivita();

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
            $this->accendiPlugin('finder');
        }

        // Lo stesso per il plugin delle attivita' pianificate: spento vuol dire avvisi che
        // restano in coda. Insieme al plugin nasce l'attivita' che lo usa, perche' un tipo di
        // attivita' che nessuno ha pianificato non parte mai. Anche qui solo se e' nuovo: chi
        // ha spento il plugin o tolto l'attivita' non se li ritrova a ogni aggiornamento.
        if (!$this->attivitaPresentePrima) {
            $this->accendiPlugin('task');
            $this->creaAttivita();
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
     * Il tipo del database del sito, se il pacchetto non ha lo schema per quel tipo; una
     * stringa vuota se va bene.
     *
     * Joomla chiama «mysql» sia MySQL sia MariaDB, con qualunque driver: e' lo stesso nome
     * con cui sceglie i file SQL scritti nel manifest del componente. Se il tipo non si
     * riesce a leggere si prosegue, come in tabelleDiPrima().
     */
    private function databaseNonAdatto(): string
    {
        try {
            $tipo = (string) $this->getDatabase()->getServerType();
        } catch (\Throwable $errore) {
            return '';
        }

        return $tipo === '' || $tipo === 'mysql' ? '' : $tipo;
    }

    /**
     * Sul sito ci sono le tabelle di una versione precedente alla prima pubblica?
     *
     * Hanno gli stessi nomi di quelle di oggi e un'altra struttura. L'installazione crea le
     * tabelle solo se mancano, quindi le lascerebbe come sono, sotto un codice che non le sa
     * leggere. Si riconoscono dalla tabella delle circolari: quella di oggi ha la colonna
     * della categoria di Joomla (catid), quella di prima no.
     *
     * Se la struttura non si riesce a leggere si prosegue: e' un controllo in piu', non il
     * motivo per fermare un'installazione su un database che risponde in modo insolito.
     */
    private function tabelleDiPrima(): bool
    {
        try {
            $db   = $this->getDatabase();
            $nome = $db->getPrefix() . 'circolari';

            foreach ($db->getTableList() as $tabella) {
                if (strcasecmp((string) $tabella, $nome) === 0) {
                    return !\array_key_exists('catid', $db->getTableColumns((string) $tabella));
                }
            }
        } catch (\Throwable $errore) {
            return false;
        }

        return false;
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

    /**
     * Accende uno dei due plugin del pacchetto.
     *
     * @param   string  $cartella  Il gruppo del plugin: finder (ricerca) oppure task (attivita')
     */
    private function accendiPlugin(string $cartella): void
    {
        $id = $this->idEstensione('plugin', 'circolari', $cartella);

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
     * L'utente che sta installando: chi lavora nel pannello, oppure l'ospite quando si
     * installa dalla riga di comando, dove non c'e' nessuno collegato.
     *
     * Serve agli oggetti di Joomla creati qui (una tabella, un modello), che fuori da un
     * controller non ricevono l'utente da nessuno. Senza, oggi se lo cercano da soli con un
     * avviso di deprecazione, e da Joomla 7 non lo faranno piu'.
     */
    private function utenteCheInstalla(): User
    {
        return Factory::getApplication()->getIdentity()
            ?? Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById(0);
    }

    /**
     * Crea l'attivita' pianificata che spedisce gli avvisi via email, se non ce n'e' gia' una.
     *
     * Passa dal modello delle Attivita' pianificate, come fa Joomla quando ne crea una
     * durante i suoi aggiornamenti: cosi' regole di esecuzione e prossima partenza le calcola
     * chi le conosce. Se non riesce non e' un errore dell'installazione: si dice come crearla
     * a mano, e intanto la pagina degli avvisi del componente avverte che la coda e' ferma.
     */
    private function creaAttivita(): void
    {
        try {
            if ($this->idAttivita()) {
                return;
            }

            $modello = Factory::getApplication()->bootComponent('com_scheduler')->getMVCFactory()
                ->createModel('Task', 'Administrator', ['ignore_request' => true]);

            // Il modello scrive chi ha creato l'attivita', e fuori da un controller l'utente
            // non glielo passa nessuno: glielo si passa qui.
            if ($modello instanceof CurrentUserInterface) {
                $modello->setCurrentUser($this->utenteCheInstalla());
            }

            $creata = $modello->save(
                [
                    'title'           => Text::_('PKG_CIRCOLARI_ATTIVITA_TITOLO'),
                    'type'            => self::ATTIVITA_AVVISI,
                    'execution_rules' => [
                        'rule-type'        => 'interval-minutes',
                        'interval-minutes' => self::MINUTI_FRA_GLI_INVII,
                        'exec-day'         => gmdate('d'),
                        'exec-time'        => gmdate('H:i'),
                    ],
                    'state'  => 1,
                    // Le stesse scelte che il modulo delle Attivita' propone per una nuova.
                    'params' => [
                        'individual_log' => false,
                        'log_file'       => '',
                        'notifications'  => [
                            'success_mail'       => '0',
                            'failure_mail'       => '1',
                            'fatal_failure_mail' => '1',
                            'orphan_mail'        => '1',
                        ],
                    ],
                ]
            );

            if (!$creata || !$this->idAttivita()) {
                throw new \RuntimeException((string) $modello->getError());
            }
        } catch (\Throwable $errore) {
            Factory::getApplication()->enqueueMessage(Text::sprintf('PKG_CIRCOLARI_AVVISO_ATTIVITA', self::MINUTI_FRA_GLI_INVII), 'warning');
        }
    }

    /**
     * Toglie le attivita' pianificate che spediscono gli avvisi.
     *
     * Tolto il plugin resterebbero attivita' di un tipo che non esiste piu': Joomla le
     * segnalerebbe come orfane, per posta, agli amministratori.
     */
    private function togliAttivita(): void
    {
        try {
            $fabbrica = Factory::getApplication()->bootComponent('com_scheduler')->getMVCFactory();

            foreach ($this->idAttivita() as $id) {
                // Dalla tabella delle Attivita', non con una cancellazione diretta: insieme
                // alla riga se ne va anche la sua voce fra i permessi.
                $tabella = $fabbrica->createTable('Task', 'Administrator');

                if ($tabella instanceof CurrentUserInterface) {
                    $tabella->setCurrentUser($this->utenteCheInstalla());
                }

                if ($tabella->load($id)) {
                    $tabella->delete($id);
                }
            }
        } catch (\Throwable $errore) {
            // Un'attivita' rimasta si toglie in un attimo da Sistema, Attivita' pianificate:
            // non e' un motivo per fermare la disinstallazione.
        }
    }

    /**
     * I numeri delle attivita' pianificate che spediscono gli avvisi, in qualunque stato.
     *
     * @return  int[]
     */
    private function idAttivita(): array
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__scheduler_tasks'))
            ->where($db->quoteName('type') . ' = ' . $db->quote(self::ATTIVITA_AVVISI));

        return array_map('intval', $db->setQuery($query)->loadColumn() ?: []);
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
            $utente    = $this->utenteCheInstalla();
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

--
-- Circolari Online: struttura delle tabelle (MySQL 8.0.13+ / MariaDB 10.4+).
--
-- @copyright  2025 Eddy Prosperi
-- @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
--
-- Otto tabelle. Le categorie NON hanno una tabella propria: sono quelle di Joomla
-- (#__categories con extension = 'com_circolari'), cosi' permessi, albero e schermate di
-- gestione sono quelli che l'amministratore conosce gia'.
--
-- Date e ore sono in UTC, come in tutto Joomla.
--

--
-- Le circolari.
--
CREATE TABLE IF NOT EXISTS `#__circolari` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `catid` int unsigned NOT NULL DEFAULT 0 COMMENT 'Categoria: #__categories.id',
  `title` varchar(255) NOT NULL DEFAULT '',
  `alias` varchar(400) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '',
  `description` mediumtext NOT NULL COMMENT 'Testo della circolare',
  `image` varchar(1024) DEFAULT NULL COMMENT 'Immagine di copertina, percorso relativo al sito',
  `state` tinyint NOT NULL DEFAULT 0 COMMENT '1 pubblicata, 0 sospesa, 2 archiviata, -2 cestinata',
  `ordering` int NOT NULL DEFAULT 0,
  `firma_obbligatoria` tinyint unsigned NOT NULL DEFAULT 0 COMMENT '1 se i destinatari devono firmare',
  `tipologia_firma_id` int unsigned DEFAULT NULL COMMENT 'Tipo di firma: #__circolari_firmetipi.id',
  `scadenza` datetime DEFAULT NULL COMMENT 'Termine per firmare',
  `hits` int unsigned NOT NULL DEFAULT 0,
  `created` datetime NOT NULL,
  `created_by` int unsigned NOT NULL DEFAULT 0,
  `modified` datetime NOT NULL,
  `modified_by` int unsigned NOT NULL DEFAULT 0,
  `checked_out` int unsigned DEFAULT NULL,
  `checked_out_time` datetime DEFAULT NULL,
  `publish_up` datetime DEFAULT NULL,
  `publish_down` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_state` (`state`),
  KEY `idx_catid` (`catid`),
  KEY `idx_alias` (`alias`(191)),
  KEY `idx_checkout` (`checked_out`),
  KEY `idx_created_by` (`created_by`),
  KEY `idx_tipologia_firma` (`tipologia_firma_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

--
-- Gli allegati di una circolare.
--
CREATE TABLE IF NOT EXISTS `#__circolari_attachments` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `circolare_id` int unsigned NOT NULL,
  `path` varchar(1024) NOT NULL COMMENT 'Percorso del file, relativo al sito',
  `title` varchar(255) NOT NULL DEFAULT '',
  `ordering` int NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_circolare` (`circolare_id`, `ordering`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

--
-- I tipi di firma: un nome, i pulsanti fra cui chi firma sceglie e i testi dell'avviso
-- via email. Un tipo senza pulsanti serve solo per l'avviso.
--
CREATE TABLE IF NOT EXISTS `#__circolari_firmetipi` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `nome` varchar(255) NOT NULL DEFAULT '',
  `descrizione` text,
  `email_subject` varchar(255) NOT NULL DEFAULT '',
  `email_body` text,
  `dirigente_nome` varchar(255) NOT NULL DEFAULT '',
  `state` tinyint NOT NULL DEFAULT 1,
  `ordering` int NOT NULL DEFAULT 0,
  `created_by` int unsigned NOT NULL DEFAULT 0,
  `modified_by` int unsigned NOT NULL DEFAULT 0,
  `checked_out` int unsigned DEFAULT NULL,
  `checked_out_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_state` (`state`),
  KEY `idx_checkout` (`checked_out`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

--
-- I pulsanti di un tipo di firma (per esempio «Presa visione», «Aderisco»).
--
CREATE TABLE IF NOT EXISTS `#__circolari_firmetipi_bottoni` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `firmatipo_id` int unsigned NOT NULL,
  `label` varchar(255) NOT NULL DEFAULT '',
  `ordering` int NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_firmatipo` (`firmatipo_id`, `ordering`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

--
-- Le firme. Una sola per utente e per circolare: lo garantisce l'indice univoco, non
-- soltanto il codice. `firma_label` e' la copia del testo del pulsante nel momento della
-- firma: resta leggibile anche se poi il pulsante viene rinominato o tolto.
--
CREATE TABLE IF NOT EXISTS `#__circolari_firme` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `circolare_id` int unsigned NOT NULL,
  `user_id` int unsigned NOT NULL,
  `firmatipo_bottone_id` int unsigned DEFAULT NULL,
  `firma_label` varchar(255) DEFAULT NULL,
  `data_firma` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_circolare_utente` (`circolare_id`, `user_id`),
  KEY `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

--
-- I gruppi di utenti a cui una circolare e' rivolta: possono firmarla e ricevono l'avviso.
--
CREATE TABLE IF NOT EXISTS `#__circolari_usergroups` (
  `circolare_id` int unsigned NOT NULL,
  `usergroup_id` int unsigned NOT NULL,
  PRIMARY KEY (`circolare_id`, `usergroup_id`),
  KEY `idx_usergroup` (`usergroup_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

--
-- Gli avvisi via email. Una riga per ogni volta che qualcuno chiede di avvisare i
-- destinatari di una circolare: il messaggio (oggetto e testo, gia' con il titolo e
-- l'indirizzo della circolare) e il resoconto di com'e' andata. Qui non ci sono dati dei
-- destinatari: solo quanti erano, quanti messaggi sono partiti, quanti non sono riusciti e
-- quanti sono stati annullati. Quelli ancora in attesa sono la differenza.
--
CREATE TABLE IF NOT EXISTS `#__circolari_avvisi` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `circolare_id` int unsigned NOT NULL,
  `richiesto` datetime NOT NULL COMMENT 'Quando e stato chiesto',
  `richiesto_da` int unsigned NOT NULL DEFAULT 0 COMMENT 'Chi lo ha chiesto: #__users.id',
  `oggetto` text NOT NULL COMMENT 'Oggetto del messaggio',
  `testo` text NOT NULL COMMENT 'Testo del messaggio; {NOME} si sostituisce al momento dell invio',
  `destinatari` int unsigned NOT NULL DEFAULT 0,
  `inviati` int unsigned NOT NULL DEFAULT 0,
  `falliti` int unsigned NOT NULL DEFAULT 0 COMMENT 'Non riusciti dopo tutti i tentativi',
  `annullati` int unsigned NOT NULL DEFAULT 0,
  `concluso` datetime DEFAULT NULL COMMENT 'Quando non e rimasto nessun messaggio in attesa',
  `ultimo_errore` varchar(255) NOT NULL DEFAULT '' COMMENT 'L ultimo errore del server di posta',
  `nota` varchar(100) NOT NULL DEFAULT '' COMMENT 'Perche i messaggi sono stati annullati: una chiave di lingua',
  PRIMARY KEY (`id`),
  KEY `idx_circolare` (`circolare_id`, `id`),
  KEY `idx_concluso` (`concluso`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

--
-- La coda degli avvisi: un destinatario per riga, finche' il suo messaggio non e' partito.
-- Un messaggio partito toglie la riga e aumenta il conto dell'avviso, quindi qui restano
-- solo i messaggi in attesa e quelli non riusciti. Di un utente si conserva il numero, non
-- l'indirizzo: l'indirizzo si legge al momento dell'invio. L'indirizzo scritto qui e'
-- soltanto quello di una lista di distribuzione, che viene dalle Opzioni.
--
-- Un destinatario sta in coda una volta sola per circolare: lo garantisce l'indice univoco.
--
CREATE TABLE IF NOT EXISTS `#__circolari_avvisi_coda` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `avviso_id` int unsigned NOT NULL,
  `circolare_id` int unsigned NOT NULL,
  `user_id` int unsigned NOT NULL DEFAULT 0 COMMENT 'Destinatario: #__users.id; 0 per una lista',
  `indirizzo` varchar(255) NOT NULL DEFAULT '' COMMENT 'Indirizzo di una lista di distribuzione; vuoto per un utente',
  `stato` tinyint unsigned NOT NULL DEFAULT 0 COMMENT '0 in attesa, 1 non riuscito',
  `tentativi` tinyint unsigned NOT NULL DEFAULT 0,
  `non_prima` datetime DEFAULT NULL COMMENT 'Il prossimo tentativo non parte prima di questo momento',
  `preso` datetime DEFAULT NULL COMMENT 'Quando una esecuzione ha preso in carico la riga',
  `lotto` char(32) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL COMMENT 'L esecuzione che ha preso in carico la riga',
  `errore` varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_destinatario` (`circolare_id`, `user_id`, `indirizzo`),
  KEY `idx_coda` (`stato`, `id`),
  KEY `idx_avviso` (`avviso_id`, `stato`),
  KEY `idx_lotto` (`lotto`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

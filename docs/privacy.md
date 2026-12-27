# Dati personali: nota per chi installa

Questa nota descrive quali dati personali tratta Circolari Online, dove li conserva e chi li
vede. Serve a chi installa il pacchetto in una scuola o in un ente e deve aggiornare il
registro dei trattamenti e l'informativa.

Non è un parere legale. Il titolare del trattamento è la scuola o l'ente che gestisce il
sito: le scelte (per quanto tempo conservare le firme, chi può vederle) restano sue. Qui c'è
solo che cosa fa il software, verificato sul codice della versione 2.0.0.

## In breve

- I dati restano nel database del sito. Il pacchetto non manda nulla all'esterno: né a chi
  lo ha scritto, né ad altri servizi.
- Le pagine non caricano risorse da altri siti (caratteri, script, immagini) e il pacchetto
  non aggiunge cookie: resta solo il cookie di sessione di Joomla.
- Le uniche comunicazioni verso l'esterno sono le email di avviso, spedite dal server di
  posta configurato in Joomla.
- I dati personali trattati sono quelli degli utenti del sito: chi ha firmato che cosa e
  quando, a chi è stato spedito un avviso.

## Quali dati, e dove stanno

Nome, nome utente e indirizzo email non vengono copiati: sono quelli dell'utente di Joomla,
letti ogni volta che servono. Nelle tabelle del componente c'è il numero dell'utente.

| Dato | Che cosa contiene | Tabella |
|---|---|---|
| Firme | Numero dell'utente, circolare, risposta scelta (il testo del pulsante al momento della firma), data e ora | `#__circolari_firme` |
| Avvisi via email | Chi ha chiesto l'avviso (numero dell'utente), quando, oggetto e testo del messaggio, quanti inviati, non riusciti e annullati, ultimo errore del server di posta | `#__circolari_avvisi` |
| Coda degli avvisi | Per ogni messaggio da spedire: numero dell'utente destinatario, tentativi, ultimo errore. Con una lista di distribuzione: l'indirizzo della lista | `#__circolari_avvisi_coda` |
| Circolari | Chi l'ha scritta e chi l'ha modificata (numero dell'utente), testo, date | `#__circolari` |
| Destinatari | I gruppi di utenti a cui la circolare è rivolta: gruppi, non persone | `#__circolari_usergroups` |
| Tipi di firma | Il nome del dirigente che compare nei messaggi, se lo si scrive | `#__circolari_firmetipi` |
| Opzioni | Gli indirizzi delle liste di distribuzione, se si usano | opzioni del componente |

Due precauzioni già nel codice:

- prima di conservare un errore del server di posta, gli indirizzi email che contiene
  vengono sostituiti con `[...]`;
- un messaggio partito toglie la sua riga dalla coda: di un avviso concluso restano i
  conti, non l'elenco dei destinatari. Restano in coda solo i messaggi non riusciti, finché
  qualcuno li riprova, chiede un nuovo avviso per la stessa circolare o cancella la
  circolare.

Se i registri di Joomla sono attivi, un avviso che non parte lascia una riga nel registro
con il numero della circolare e il motivo. Non contiene nomi.

## Chi vede che cosa

| Chi | Che cosa vede |
|---|---|
| Chi firma | La propria firma: la risposta data e quando |
| Chi ha il permesso «Vedere le firme» | Sul sito, nella pagina della circolare: nome, nome utente, risposta e data di chi ha firmato, con il file CSV da scaricare. In amministrazione, in «Firme ricevute»: le stesse cose con l'indirizzo email, per tutte le circolari |
| Chi ha il permesso «Inviare gli avvisi» | I conti di ogni avviso e l'elenco di chi non lo ha ricevuto |
| Tutti gli altri | Nessun dato su firme e avvisi |

All'installazione «Vedere le firme» va ai gruppi che possono gestire il componente (in un
Joomla appena installato: Administrator e Super Users) e «Inviare gli avvisi» ai gruppi che
possono pubblicare (Publisher, Manager, Administrator e Super Users). Si cambiano in
amministrazione, nelle Opzioni del componente, scheda «Permessi».

Il file CSV delle firme contiene nome, nome utente e indirizzo email: una volta scaricato
esce dal sito, e da lì in poi lo protegge chi lo ha scaricato.

## Le email di avviso

- Partono dal server di posta configurato in Joomla. Se la posta è affidata a un fornitore
  esterno, quel fornitore tratta gli indirizzi dei destinatari per conto della scuola.
- Ogni destinatario riceve un messaggio suo: nessuno vede gli indirizzi degli altri. Con una
  lista di distribuzione parte un solo messaggio verso la lista.
- Il messaggio contiene ciò che si scrive nel testo: di serie il titolo della circolare, il
  collegamento e la scadenza. Il nome del destinatario compare solo se nel testo si usa il
  segnaposto `{NOME}`.

## Per quanto tempo, e come si cancella

Il componente non cancella nulla da solo: non c'è una scadenza delle firme.

| Che cosa si fa | Che cosa succede ai dati |
|---|---|
| Si mette una circolare nel cestino | Non cambia nulla: firme e avvisi restano |
| Si svuota il cestino (cancellazione definitiva) | Spariscono le firme, i destinatari, gli avvisi e la coda di quella circolare. I file allegati restano nella loro cartella |
| Si cancella un utente da Joomla | Le sue firme restano nel database ma non compaiono più negli elenchi né nel CSV. I messaggi in coda per lui vengono annullati |
| Si disinstalla il pacchetto | Vengono cancellate tutte le tabelle del componente, con tutte le firme. I file allegati restano |

Da sapere:

- **Richieste di accesso o di cancellazione di un utente.** Gli strumenti di Joomla per la
  privacy (Utenti, Privacy) non comprendono le firme. Per dare a una persona le sue firme si
  filtra «Firme ricevute» con il suo nome e si scarica il CSV. Per cancellarle bisogna
  cancellare le circolari che le contengono, oppure intervenire sul database.
- **Firme di utenti cancellati.** Restano nel database senza più un nome accanto. Chi vuole
  toglierle del tutto deve farlo sul database.

## Gli allegati sono file pubblici

Gli allegati e le immagini di copertina sono file nelle cartelle del sito scelte nelle
Opzioni. Chi ne conosce l'indirizzo li apre direttamente, senza passare dalla circolare:
anche se la circolare non è pubblicata, è scaduta o sta in una categoria riservata.

Per questo:

- non allegare documenti con dati personali che non devono essere pubblici;
- quando una circolare viene cancellata, i suoi file vanno tolti a mano dal gestore dei
  media di Joomla (Contenuti, Media);
- il livello di accesso della categoria nasconde la circolare, non i suoi file.

## Ricerca del sito

Le circolari visibili entrano nell'indice della ricerca di Joomla (Smart Search) con titolo
e testo. La ricerca rispetta il livello di accesso della categoria: chi non può vedere una
circolare non la trova. Le firme non entrano nell'indice.

## Spunti per il registro dei trattamenti

Sono spunti, da adattare:

- **Finalità:** comunicazioni interne e alle famiglie, raccolta della presa visione o
  dell'adesione.
- **Interessati:** le persone che hanno un account sul sito (personale, famiglie, studenti).
- **Dati:** identificativo dell'account, risposta data, data e ora; per gli avvisi,
  l'indirizzo email dell'account.
- **Chi vi accede:** il personale a cui sono stati dati i due permessi.
- **Conservazione:** la decide la scuola. Il software conserva finché la circolare non viene
  cancellata.
- **Fornitori:** chi ospita il sito e chi gestisce il server di posta.

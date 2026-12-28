# Contribuire a Circolari Online

Grazie per l'interesse. Qui c'è quello che serve per provare una modifica e proporla.

Le segnalazioni di errori e le richieste vanno nelle Issue del repository, con i passi per
riprodurre il problema e le versioni di Circolari Online, di Joomla e di PHP. Le
vulnerabilità no: vedi [SECURITY.md](SECURITY.md).

## La regola che viene prima delle altre

**Nel repository non entra nessun dato di un sito vero**: nomi di persone o di scuole,
indirizzi email, domini, prefissi di tabella, copie di database, file caricati dagli utenti.
Un repository pubblico non si ripulisce: quello che ci entra una volta resta nella sua
storia.

Negli esempi e nelle prove si usano dati inventati e i domini riservati agli esempi
(`example.com`, `example.org`, `example.net`). Le tabelle si scrivono sempre con `#__`.
Il build lo controlla a ogni giro (vedi «Costruire il pacchetto»).

## Com'è fatto il repository

```
src/            il pacchetto, così com'è: ciò che sta qui dentro finisce nello zip
  packages/     le quattro estensioni: componente, modulo, plugin di ricerca, plugin delle attività
bin/            gli strumenti per costruire e provare
docs/           la guida, la nota sui dati personali, le schermate
updateserver/   il file che Joomla legge per proporre gli aggiornamenti
.github/        la CI
```

Dentro `src/` c'è il prodotto, fuori c'è il progetto. Il pacchetto è una copia di `src/`,
non un rimontaggio: non esiste un elenco di cartelle da copiare, quindi non esiste una
cartella da dimenticare.

## Ambiente di prova

Servono Docker e [DDEV](https://ddev.com). PHP sul computer non è necessario: quando manca,
gli strumenti lo fanno girare in un contenitore.

```sh
bash bin/dev-crea-ambiente.sh entrambi   # due Joomla vuoti (5.4 e 6), accanto al repository
bash bin/dev-deploy.sh entrambi          # costruisce il pacchetto e lo installa
```

I due siti di prova stanno accanto al repository, mai dentro, e sono usa e getta: se uno si
sporca si butta e si rifà. Non sono due sorgenti: il codice vive solo qui, e sui siti arriva
installando il pacchetto. Non si copiano file a mano dentro un sito di prova, perché così
si proverebbe un'altra cosa: i file ci sarebbero comunque, anche quelli che un manifest ha
dimenticato.

La posta dei siti di prova finisce in Mailpit (`ddev launch -m`): da lì non parte nessuna
email vera.

## Costruire il pacchetto

```sh
bash bin/build.sh        # produce dist/pkg_circolari-<versione>.zip
```

La versione si legge dal manifest del pacchetto (`src/pkg_circolari.xml`). Prima di
comprimere, il build passa da due guardiani.

**Il guardiano del pacchetto** (`bin/verifica-pacchetto.php`):

| Sigla | Che cosa trova |
|---|---|
| A | un file che c'è nel sorgente e non nel pacchetto |
| B | qualcosa che un manifest dichiara e che non c'è |
| C | un file che c'è nel pacchetto e che nessun manifest installa: Joomla lo ignorerebbe in silenzio |
| V | manifest con numeri di versione diversi, una versione senza il suo file di aggiornamento dello schema, oppure `updateserver/pkg_circolari.xml`, `publiccode.yml` o `CHANGELOG.md` rimasti a un'altra versione |
| L | un file PHP senza l'avviso di licenza o senza il blocco contro l'accesso diretto |
| I | un testo che c'è in una lingua e non nell'altra, o con segnaposto diversi |
| X | un file XML o JSON che non si legge |

Se il guardiano segnala un file che non deve essere spedito, non si zittisce: si aggiunge a
`bin/non-spedito.txt` scrivendo il motivo.

**Il guardiano dei dati** (`bin/verifica-dati.php`) cerca in tutto il repository indirizzi
email, siti, domini di scuole ed enti, prefissi di tabella scritti a mano, percorsi dentro
un template preciso, indirizzi IP. Se trova qualcosa si toglie il dato, non la regola. Chi
rilascia ha in più un elenco riservato di stringhe da non far entrare, che sta fuori dal
repository.

## Prove

| Comando | Che cosa prova | Che cosa serve |
|---|---|---|
| `bash bin/build.sh` | sintassi, i due guardiani, il limite di peso; stampa l'impronta dello zip e la confronta con quella del file degli aggiornamenti | PHP o Docker |
| `bash bin/prova-guardiani.sh` | i guardiani stessi: tredici copie del repository, dodici con un guasto che il build deve fermare | PHP o Docker |
| `PHPSTAN=/percorso/phpstan.phar bash bin/dev-analisi.sh entrambi` | analisi statica contro Joomla 5.4 e Joomla 6 | Docker e `phpstan.phar` |
| `bash bin/dev-prova-installazione.sh entrambi` | installazione, aggiornamento, disinstallazione, rifiuti, permessi, sul pacchetto installato | i due siti di prova |

La CI (`.github/workflows/ci.yml`) lancia le prime tre a ogni modifica, con la sintassi su
PHP 8.3, 8.4 e 8.5, e in più controlla `publiccode.yml` con il validatore ufficiale di
Developers Italia. L'ultima vuole due Joomla veri e si lancia in locale.

Una modifica è pronta quando le quattro prove passano e la pagina toccata è stata aperta a
mano su Joomla 5.4 e su Joomla 6.

**L'analisi statica** (`phpstan.neon.dist`) trova ciò che il controllo di sintassi non vede:
una variabile rimasta senza valore, un metodo che non esiste, un argomento di troppo. Le
poche esclusioni scritte nel file hanno ognuna il suo motivo: riguardano punti in cui Joomla
dichiara un tipo più generico di quello che restituisce. Un rilievo nuovo si corregge nel
codice; un'esclusione nuova si aggiunge solo con il motivo.

## Regole del codice

- **Un solo codice per Joomla 5.4 e Joomla 6.** Niente che esista in una versione sola:
  `Joomla\Filesystem\File` e `Folder` (non le classi sotto `Joomla\CMS\Filesystem`),
  `createQuery()` per le interrogazioni.
- **PHP 8.3** è il minimo: non si usa sintassi delle versioni successive.
- **Stile:** PSR-12 per il PHP, tabulazioni negli XML.
- **Intestazione:** ogni file PHP comincia con l'avviso di licenza (autore, copyright,
  `SPDX-License-Identifier: GPL-2.0-or-later`) e con `defined('_JEXEC') or die;`.
- **Namespace:** `Pcrt\Component\Circolari`, `Pcrt\Module\Circolari`,
  `Pcrt\Plugin\Finder\Circolari`, `Pcrt\Plugin\Task\Circolari`. Non si rinominano.
- **Commenti:** in italiano, e spiegano il perché di una scelta, non che cosa fa la riga.
- **Database:** tabelle con `#__`; i valori si legano con `bind()` o `whereIn()`, oppure
  passano da `quote()`: mai incollati così come sono nel testo dell'interrogazione. Le date
  si salvano in UTC.
- **Una versione, un file di aggiornamento dello schema** in
  `src/packages/com_circolari/admin/sql/updates/mysql/<versione>.sql`, anche quando lo
  schema non cambia.
- **L'utente corrente.** Ogni oggetto di Joomla creato fuori da un controller (una tabella,
  un modello) riceve l'utente con `setCurrentUser()`: Joomla 7 non lo ricaverà più da solo.
- **La richiesta nei controller** si legge da una variabile locale (`$input = $this->input;`
  e poi `$input->getInt('id')`), non scrivendo `$this->input->` a ogni riga. La proprietà
  del controller non è deprecata, ma JED Checker segnala ogni `->input->` perché non la
  distingue da quella dell'applicazione (`$app->input`), che lo è.
- **Nei manifest** una cartella si dichiara con `<folder>` e un file con `<file>` o
  `<filename>`, anche nel manifest del pacchetto. Una voce di menu con `link` non ha anche
  `view`. Il build controlla la prima cosa, JED Checker tutte e due.

## Le lingue

I testi stanno dentro l'estensione a cui appartengono (`language/it-IT` e
`language/en-GB`), non nelle cartelle di lingua di Joomla: così l'ordine in cui si
installano il pacchetto e una lingua non conta.

Ogni testo esiste in italiano e in inglese, con le stesse chiavi e gli stessi segnaposto:
lo controlla il build. Nei messaggi non si inventano nomi: se un testo rimanda a una voce
di Joomla, deve chiamarla come la vede l'utente.

## Regole del componente da non rompere

Sono le scelte su cui si regge il resto. Una modifica che ne tocca una va spiegata.

- **Chi vede una circolare** lo decide una regola sola, scritta in un posto solo
  (`VisibilitaHelper`): circolare pubblicata, dentro il suo periodo di pubblicazione, in una
  categoria pubblicata, con un livello di accesso che l'utente ha. La usano l'elenco, la
  pagina della circolare, il modulo e l'invio degli avvisi. La ricerca del sito tiene nel
  suo indice una copia di stato, date e livello di accesso: il plugin di ricerca la mantiene
  allineata.
- **I gruppi destinatari non nascondono nulla.** Servono per la firma e per l'avviso via
  email.
- **I percorsi dei file** passano tutti da `AllegatiHelper::percorsoPulito()`: un percorso
  scritto a mano in un modulo non deve poter uscire dalle cartelle dei file.
- **Le opzioni** si leggono solo attraverso `OpzioniHelper`, che conosce i valori
  predefiniti: Joomla non li salva all'installazione.
- **Il testo delle circolari** passa dai filtri di testo di Joomla, quelli della
  Configurazione globale.
- **Gli avvisi via email** si mettono in coda al salvataggio e partono dopo: il salvataggio
  non spedisce mai. Prima di ogni invio si controlla di nuovo che la circolare sia visibile.
- **I due permessi propri** (`circolari.firme`, `circolari.avvisi`) si controllano nel
  codice, non solo nascondendo un pulsante.
- **Cancellare una circolare** cancella le sue righe, non i file caricati.
- **Nessun override nel template** e nessuna risorsa caricata da altri siti.

## Proporre una modifica

1. Lavora su un ramo dedicato, non su `main`.
2. Un tema per richiesta: è più facile da rivedere.
3. Lancia le prove (vedi «Prove»).
4. Nel messaggio scrivi che cosa cambia e perché. Se la modifica tocca una delle regole del
   componente, spiega che cosa cambia per chi lo usa.
5. Se cambia qualcosa che l'utente vede, aggiorna la guida (`docs/guida.md`) e il
   `CHANGELOG.md`.

## Rilasciare una versione

Per chi mantiene il progetto. Il numero di versione sta in cinque manifest e in pochi altri
posti: vanno cambiati insieme.

1. Versione nei cinque manifest sotto `src/` e nuovo file di aggiornamento dello schema per
   quella versione.
2. `CHANGELOG.md`: un titolo `## <versione>` con le novità e la data.
3. `publiccode.yml`: `softwareVersion` e `releaseDate`.
4. `updateserver/pkg_circolari.xml`: un blocco `<update>` nuovo in cima, con la versione e
   l'indirizzo del file fra le Release. Il build controlla che i manifest e questi tre file
   parlino della stessa versione.
5. Costruire il pacchetto con l'elenco riservato obbligatorio:
   `CIRCOLARI_RISERVATE_OBBLIGATORIE=1 bash bin/build.sh`. Il build stampa l'impronta
   SHA-256 dello zip. Lo stesso sorgente dà sempre lo stesso zip, byte per byte, su
   qualunque computer: date dei file, permessi e ordine delle voci sono fissati.
6. Le quattro prove, più i collaudi sul pacchetto installato e JED Checker (vedi sotto).
7. Scrivere nel blocco del punto 4 l'impronta SHA-256 dello zip costruito al punto 5
   (`<sha256>`, subito dopo `</downloads>`). Il file degli aggiornamenti non viaggia nello
   zip, quindi l'impronta non cambia. Poi ricostruire aggiungendo
   `CIRCOLARI_IMPRONTA_OBBLIGATORIA=1`: il build si ferma se lo zip non ha l'impronta appena
   scritta. Infine provare l'aggiornamento su un sito di prova (vedi sotto).
8. Pubblicare la Release con quello stesso zip, senza ricostruirlo. Un file pubblicato non
   si sostituisce più: l'impronta non corrisponderebbe e Joomla rifiuterebbe
   l'aggiornamento. Per correggere si pubblica una versione nuova.
9. Lanciare la CI a mano (pagina Actions, «Run workflow»): così `publiccode.yml` passa il
   validatore anche con la rete, cioè con ogni indirizzo che deve rispondere. È il controllo
   che fa il catalogo di Developers Italia. Lanciata a mano, la CI pretende anche che lo zip
   che costruisce abbia l'impronta scritta nel file degli aggiornamenti: è la prova, fatta
   su un altro computer, che il pacchetto pubblicato si ricostruisce dal sorgente.

**JED Checker** è lo strumento con cui la vetrina delle estensioni Joomla (JED) guarda un
pacchetto prima di accettarlo. È un componente: si scarica dalle Release di
`joomla-extensions/jedchecker` su GitHub, si installa su un sito di prova, gli si carica lo
zip e si preme «Check». Il pacchetto deve passare senza errori. Resta un solo avviso, atteso:
la regola sulle codifiche segnala `base64_encode` in `RouteHelper::accesso()`. È l'indirizzo
di ritorno per la pagina di accesso, che Joomla vuole scritto così; non è codice nascosto.
Un rilievo nuovo si corregge nel codice, come quelli dell'analisi statica.

**L'aggiornamento attraverso il file degli aggiornamenti** è la strada che fa ogni sito dalla
seconda versione in poi: Joomla legge l'indirizzo scritto nel manifest del pacchetto, scarica
`updateserver/pkg_circolari.xml`, decide se la versione fa per lui, scarica lo zip, ne
confronta l'impronta e lo installa. Va provata prima di pubblicare, su un sito di prova con la
versione precedente che legga una copia del file: Joomla deve proporre la versione nuova e
installarla senza avvertimenti, lasciando i dati come sono. Tre cose da sapere:

- con un'impronta diversa da quella dello zip Joomla rifiuta l'aggiornamento su ogni sito;
  senza impronta lo installa, ma avverte l'amministratore;
- il nome del pacchetto (`<element>`), il tipo e la versione di Joomla richiesta devono essere
  giusti: se uno è sbagliato Joomla non propone niente, e non dice perché;
- l'indirizzo del file sta nel manifest del pacchetto, e Joomla lo ricopia nel sito a ogni
  installazione e a ogni aggiornamento. Chi ha una versione installata continua a leggere
  l'indirizzo scritto in quella: il file deve restare dov'è.

## Licenza dei contributi

Contribuendo accetti che il tuo contributo sia distribuito con la licenza del progetto, la
GNU General Public License versione 2 o successiva (vedi [LICENSE.txt](LICENSE.txt)).

# Circolari Online

Componente per Joomla che gestisce le circolari di una scuola o di un ente: testo, allegati,
destinatari per gruppo di utenti, firma dei destinatari, avviso via email, modulo per il sito
e ricerca.

> Questo README è provvisorio. La guida completa arriva con la prima versione pubblica.

## Cosa contiene

Un solo pacchetto, `pkg_circolari`, che installa quattro estensioni:

| Estensione | A cosa serve |
|---|---|
| `com_circolari` | Il componente: circolari, categorie, tipi di firma, firme ricevute, avvisi via email |
| `mod_circolari` | Il modulo: le ultime circolari in tre layout |
| `plg_finder_circolari` | Il plugin che mette le circolari nella ricerca del sito (Smart Search) |
| `plg_task_circolari` | Il plugin che spedisce gli avvisi via email con le attività pianificate di Joomla |

## Cosa fa

- Circolari con testo, immagine di copertina e allegati, raccolte in categorie.
- Destinatari scelti per gruppo di utenti.
- Firma dei destinatari: chi firma sceglie una risposta (per esempio «Ho preso visione»)
  entro una scadenza. Le risposte possibili si definiscono nei tipi di firma.
- Avviso via email ai destinatari, quando la circolare è visibile sul sito. I testi
  predefiniti si scrivono nelle opzioni; ogni tipo di firma può averne di suoi.
- Invio degli avvisi a gruppi, con le attività pianificate di Joomla: il salvataggio resta
  veloce anche con centinaia di destinatari. Una pagina dice com'è andato ogni avviso e
  permette di riprovare o annullare (vedi «Avvisi via email»).
- Elenco delle firme ricevute, con filtri ed esportazione in CSV.
- Due permessi dedicati, da assegnare ai gruppi che servono: vedere le firme e inviare gli
  avvisi. All'installazione li ricevono chi gestisce il componente e chi può pubblicare.
- Inserimento e modifica anche dal sito, per chi ne ha il permesso.
- Opzioni per i file caricati dal sito: tipi ammessi, peso massimo, cartelle di destinazione.
- Pagine senza override, pensate per adattarsi al template: un'opzione aggiunge le classi CSS
  che servono (vedi «Template»).
- Modulo con tre layout: elenco, elenco con lo stato della firma, riquadri a scorrimento
  orizzontale con l'immagine di copertina.
- Circolari nella ricerca del sito (Smart Search).
- Interfaccia in italiano e in inglese.

## Cosa non fa

Meglio saperlo prima di installarlo.

- **Circolari riservate una per una.** Chi può vedere una circolare lo decide il livello di
  accesso della sua categoria, non la singola circolare. I gruppi destinatari servono per la
  firma e per l'avviso via email, non per nascondere la circolare agli altri. La visibilità
  per singola circolare è la prima voce della prossima versione.
- **Importazione dagli articoli di Joomla.** Le circolari scritte come articoli non vengono
  convertite.
- **Registro elettronico.** Nessun collegamento con i registri elettronici.
- **SPID e CIE.** L'accesso degli utenti è quello di Joomla: il componente non gestisce
  SPID né CIE.
- **Firma digitale.** La «firma» è una presa visione: registra chi ha risposto, che cosa ha
  scelto e quando. Non è una firma digitale.

## Requisiti

- Joomla 5.4 oppure Joomla 6
- PHP 8.3 o successivo
- MySQL 8.0.13 o MariaDB 10.4, o successivi

## Avvisi via email

Salvando una circolare con «Invia l'avviso via email» i messaggi non partono subito: vanno
in coda e partono a gruppi. Così il salvataggio resta veloce anche con centinaia di
destinatari, e il server di posta non riceve tutto in una volta.

**Chi li spedisce.** Un'attività pianificata di Joomla, «Circolari: invio degli avvisi via
email», che il pacchetto crea all'installazione: parte ogni 5 minuti e spedisce 50 messaggi
per volta, cioè fino a 600 all'ora. Il numero di messaggi si cambia nelle Opzioni del
componente («Messaggi per ogni invio», da 1 a 500), l'intervallo in Sistema, Attività
pianificate. Se il fornitore di posta ammette meno messaggi all'ora, abbassa il numero.

**Che cosa fa partire le attività pianificate.** Di serie Joomla le lancia quando qualcuno
visita il sito: se nessuno lo visita, non partono. Su un sito con poche visite conviene un
cron sul server, che non dipende dalle visite:

```sh
*/5 * * * * php /percorso/del/sito/cli/joomla.php scheduler:run --all
```

**Gruppi grandi.** Se un gruppo ha una lista di distribuzione, scrivi il suo indirizzo nelle
Opzioni («Liste di distribuzione»): per quel gruppo parte un solo messaggio, verso la lista.

**Che cosa succede a ogni messaggio.** Oggetto e testo sono quelli del momento in cui
l'avviso è stato chiesto; l'indirizzo del destinatario si legge al momento dell'invio.
Prima di spedire il componente controlla di nuovo:

- che la circolare sia ancora visibile sul sito: se non lo è più, i messaggi rimasti vengono
  annullati;
- che l'utente esista ancora e non sia bloccato: altrimenti il suo messaggio viene annullato;
- che l'indirizzo sia valido: altrimenti il messaggio risulta non riuscito, senza altri
  tentativi.

Se il server di posta non risponde, ogni messaggio ha tre tentativi: il secondo dopo 15
minuti, il terzo dopo altri 30. Dopo cinque errori di fila l'invio si ferma e riprende al
giro successivo: i messaggi restano in coda.

**Dove si vede com'è andata.** In amministrazione, Componenti, Circolari Online, Avvisi via
email:
per ogni avviso lo stato (in corso, concluso, con messaggi non riusciti, annullato), i
conti, l'ultimo errore del server di posta e chi non l'ha ricevuto. Tre comandi:

| Comando | Che cosa fa |
|---|---|
| Invia adesso | Spedisce subito un gruppo di messaggi, senza aspettare l'attività pianificata |
| Riprova i non riusciti | Rimette in coda i messaggi non riusciti degli avvisi selezionati |
| Annulla i messaggi in attesa | Toglie dalla coda i messaggi non ancora partiti degli avvisi selezionati |

Sul sito, chi può modificare la circolare e inviare gli avvisi vede nella pagina della
circolare il riquadro «Ultimo avviso via email», con gli stessi conti e il pulsante per
riprovare.

**Da sapere.**

- Una circolare ha un solo avviso in corso per volta: il secondo si chiede quando il primo
  è finito.
- Se l'invio della posta è disattivato nella Configurazione globale di Joomla, l'avviso non
  viene messo in coda e il salvataggio lo dice.
- Se il plugin «Attività - Circolari Online» è disattivato, o l'attività pianificata manca o
  non parte, la pagina degli avvisi lo segnala: nel frattempo i messaggi restano in coda e
  si possono spedire con «Invia adesso».
- Nella coda c'è il numero dell'utente, non il suo indirizzo, e un messaggio partito toglie
  la sua riga: di un avviso concluso restano solo i conti.

## Template

Le pagine e il modulo usano le classi di Bootstrap 5, le stesse di Cassiopeia, e non
installano override. Sono provati con Cassiopeia e con Italia Theme for Joomla 2.1.0.

Con Cassiopeia non c'è nulla da impostare.

Italia Theme for Joomla lascia i margini della pagina alle singole estensioni: senza
impostazioni le circolari arrivano fino al bordo dello schermo, e i moduli pubblicati nelle
posizioni `above`, `below` e `user` escono senza margini e senza titolo. Bastano tre
impostazioni:

| Dove | Impostazione | Valore |
|---|---|---|
| Opzioni del componente, scheda «Pagine del sito» | Classi CSS delle pagine | `container` (per esempio `container my-4`, che aggiunge spazio sopra e sotto) |
| Ogni modulo delle circolari, scheda «Avanzate» | Suffisso classe CSS modulo | `container` (per esempio `container my-5`) |
| Ogni modulo delle circolari, scheda «Avanzate» | Stile del modulo | `html5`, che mostra anche il titolo del modulo |

Il titolo del modulo esce con il «Tag intestazione» scelto nella stessa scheda. Se una sola
pagina deve avere un aspetto diverso, la «Classe pagina» della sua voce di menu si aggiunge
alle classi scritte nelle opzioni.

Le stesse impostazioni servono con ogni template che non mette margini attorno al componente
e ai moduli.

## Costruire il pacchetto

```sh
bash bin/build.sh
```

Il pacchetto esce in `dist/pkg_circolari-<versione>.zip`. Servono `bash`, `zip` e PHP; senza
PHP sul computer il build usa Docker.

Prima di comprimere, il build controlla la sintassi di ogni file PHP, che i manifest
installino tutto ciò che c'è nel pacchetto, che ogni testo esista in italiano e in inglese,
e che nel repository non siano entrati dati di un sito vero.

## Provarlo

```sh
bash bin/dev-crea-ambiente.sh entrambi      # due Joomla vuoti (5.4 e 6) con DDEV
bash bin/dev-deploy.sh entrambi             # costruisce il pacchetto e lo installa
bash bin/dev-prova-installazione.sh entrambi  # installa, aggiorna, disinstalla e controlla cosa resta
```

Gli ambienti di prova stanno accanto al repository, mai dentro, e si possono buttare e rifare.

## Com'è fatto il repository

```
src/            il pacchetto, così com'è: ciò che sta qui dentro finisce nello zip
  packages/     le quattro estensioni: componente, modulo, plugin di ricerca, plugin delle attività
bin/            gli strumenti per costruire e provare
updateserver/   il file che Joomla legge per proporre gli aggiornamenti
```

## Licenza

GNU General Public License versione 2 o successiva (GPL-2.0-or-later). Vedi `LICENSE.txt`.

Copyright 2025 Eddy Prosperi.

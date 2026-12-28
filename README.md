# Circolari Online

Pacchetto di estensioni per Joomla che gestisce le circolari di una scuola o di un ente:
testo, allegati, destinatari per gruppo di utenti, firma dei destinatari, avviso via email,
modulo per il sito e ricerca.

Gratuito e open source, si installa come una normale estensione e gira sul server della
scuola, con i suoi dati.

![L'elenco delle circolari sul sito](docs/img/05-sito-elenco.png)

| | |
|---|---|
| Come si usa | [Guida](docs/guida.md) |
| Dati personali | [Nota per chi installa](docs/privacy.md) |
| Novità di ogni versione | [CHANGELOG.md](CHANGELOG.md) |
| Segnalare una vulnerabilità | [SECURITY.md](SECURITY.md) |
| Proporre una modifica | [CONTRIBUTING.md](CONTRIBUTING.md) |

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
  permette di riprovare o annullare.
- Elenco delle firme ricevute, con filtri ed esportazione in CSV.
- Due permessi dedicati, da assegnare ai gruppi che servono: vedere le firme e inviare gli
  avvisi.
- Inserimento e modifica anche dal sito, per chi ne ha il permesso.
- Opzioni per i file caricati dal sito: tipi ammessi, peso massimo, cartelle di destinazione.
- Pagine senza override, pensate per adattarsi al template: provate con Cassiopeia e con
  Italia Theme for Joomla.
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
- **Allegati riservati.** Gli allegati sono file nelle cartelle del sito: chi ne conosce
  l'indirizzo li apre anche se la circolare non è visibile.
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
- MySQL 8.0.13 o MariaDB 10.4, o successivi (PostgreSQL non è supportato)

## Installare

1. Scarica `pkg_circolari-<versione>.zip` dalle Release di questo repository.
2. In amministrazione vai in Sistema, Installa, Estensioni e carica il file.

Le versioni successive le propone Joomla, in Sistema, Aggiorna, Estensioni.

Su un sito che non rispetta i requisiti il pacchetto non si installa e dice perché. Lo
stesso succede se sul sito ci sono le tabelle di una versione delle circolari precedente
alla 2.0.0 (mai pubblicata): hanno gli stessi nomi e un'altra struttura, e il pacchetto non
le tocca.

Poi segui [la guida](docs/guida.md): categorie, tipi di firma, una voce di menu, la prima
circolare.

## Da sapere prima di cominciare

- **Avvisi via email.** I messaggi vanno in coda e partono a gruppi con le attività
  pianificate di Joomla. Su un sito con poche visite serve un cron sul server: è spiegato
  nella [guida](docs/guida.md#gli-avvisi-via-email).
- **Template.** Con Cassiopeia non c'è nulla da impostare. Con Italia Theme for Joomla
  bastano tre impostazioni, descritte nella [guida](docs/guida.md#il-template).
- **Dati personali.** Le firme sono dati personali degli utenti del sito. Che cosa viene
  conservato, chi lo vede e come si cancella è scritto nella
  [nota per chi installa](docs/privacy.md).

## Per chi sviluppa

### Costruire il pacchetto

```sh
bash bin/build.sh
```

Il pacchetto esce in `dist/pkg_circolari-<versione>.zip`. Servono `bash`, `zip` e PHP; senza
PHP sul computer il build usa Docker.

Prima di comprimere, il build controlla la sintassi di ogni file PHP, che i manifest
installino tutto ciò che c'è nel pacchetto, che ogni testo esista in italiano e in inglese,
e che nel repository non siano entrati dati di un sito vero.

Lo stesso sorgente dà lo stesso zip, byte per byte: il build fissa le date dei file, i
permessi e l'ordine delle voci, e alla fine stampa l'impronta SHA-256 dello zip. L'impronta
di ogni versione pubblicata è nel file degli aggiornamenti (`updateserver/pkg_circolari.xml`)
e nelle note della sua Release: chi ricostruisce il pacchetto dall'etichetta di quella
versione può confrontarle.

### Provarlo

```sh
bash bin/dev-crea-ambiente.sh entrambi        # due Joomla vuoti (5.4 e 6) con DDEV
bash bin/dev-deploy.sh entrambi               # costruisce il pacchetto e lo installa
bash bin/dev-prova-installazione.sh entrambi  # installa, aggiorna, disinstalla e controlla cosa resta
bash bin/prova-guardiani.sh                   # mette alla prova i controlli del build
```

Gli ambienti di prova stanno accanto al repository, mai dentro, e si possono buttare e
rifare. L'analisi statica e le regole per proporre una modifica sono in
[CONTRIBUTING.md](CONTRIBUTING.md).

### Com'è fatto il repository

```
src/            il pacchetto, così com'è: ciò che sta qui dentro finisce nello zip
  packages/     le quattro estensioni: componente, modulo, plugin di ricerca, plugin delle attività
bin/            gli strumenti per costruire e provare
docs/           la guida, la nota sui dati personali, le schermate
updateserver/   il file che Joomla legge per proporre gli aggiornamenti
.github/        la CI: sintassi, XML, pacchetto, analisi statica, scheda per il catalogo
```

## Licenza

GNU General Public License versione 2 o successiva (GPL-2.0-or-later). Vedi `LICENSE.txt`.

Copyright 2025 Eddy Prosperi.

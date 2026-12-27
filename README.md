# Circolari Online

Componente per Joomla che gestisce le circolari di una scuola o di un ente: testo, allegati,
destinatari per gruppo di utenti, firma dei destinatari, avviso via email, modulo per il sito
e ricerca.

> Questo README è provvisorio. La guida completa arriva con la prima versione pubblica.

## Cosa contiene

Un solo pacchetto, `pkg_circolari`, che installa tre estensioni:

| Estensione | A cosa serve |
|---|---|
| `com_circolari` | Il componente: circolari, categorie, tipi di firma, firme ricevute |
| `mod_circolari` | Il modulo: le ultime circolari in tre layout |
| `plg_finder_circolari` | Il plugin che mette le circolari nella ricerca del sito (Smart Search) |

## Cosa fa

- Circolari con testo, immagine di copertina e allegati, raccolte in categorie.
- Destinatari scelti per gruppo di utenti.
- Firma dei destinatari: chi firma sceglie una risposta (per esempio «Ho preso visione»)
  entro una scadenza. Le risposte possibili si definiscono nei tipi di firma.
- Avviso via email ai destinatari.
- Elenco delle firme ricevute, con filtri ed esportazione in CSV.
- Inserimento e modifica anche dal sito, per chi ne ha il permesso.
- Modulo con tre layout: elenco, elenco con lo stato della firma, scorrimento orizzontale.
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
  packages/     le tre estensioni: componente, modulo, plugin di ricerca
bin/            gli strumenti per costruire e provare
updateserver/   il file che Joomla legge per proporre gli aggiornamenti
```

## Licenza

GNU General Public License versione 2 o successiva (GPL-2.0-or-later). Vedi `LICENSE.txt`.

Copyright 2025 Eddy Prosperi.

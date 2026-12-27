# Novità di ogni versione

Le novità di Circolari Online, dalla versione più recente alla più vecchia.

Il numero di versione ha tre parti (per esempio 2.1.3). Cambia la prima quando una versione
chiede un intervento a chi aggiorna, la seconda quando arrivano funzioni nuove, la terza per
le correzioni.

## 2.0.0

Prima versione pubblica. La data si scrive qui al momento del rilascio.

Le versioni precedenti alla 2.0.0 non sono mai state pubblicate.

### Che cosa contiene

Un solo pacchetto, `pkg_circolari`, con quattro estensioni: il componente, il modulo, il
plugin per la ricerca del sito e il plugin che spedisce gli avvisi.

- Circolari con testo, immagine di copertina e allegati, raccolte nelle categorie di Joomla.
- Destinatari scelti per gruppo di utenti.
- Firma dei destinatari entro una scadenza, con risposte definite nei tipi di firma.
- Avviso via email ai destinatari, messo in coda e spedito a gruppi dalle attività
  pianificate di Joomla, con una pagina che mostra com'è andato ogni avviso.
- Elenco delle firme ricevute, con filtri ed esportazione in CSV.
- Due permessi dedicati: vedere le firme e inviare gli avvisi.
- Inserimento e modifica anche dal sito, per chi ne ha il permesso.
- Modulo con tre layout e circolari nella ricerca del sito (Smart Search).
- Interfaccia in italiano e in inglese.
- Pagine senza override, provate con Cassiopeia e con Italia Theme for Joomla.

### Requisiti

Joomla 5.4 oppure Joomla 6, PHP 8.3 o successivo, MySQL 8.0.13 o MariaDB 10.4, o
successivi. PostgreSQL non è supportato. Su un sito che non rispetta i requisiti il
pacchetto non si installa e lo dice.

### Per chi ha una versione precedente alla 2.0.0

Le tabelle delle versioni precedenti hanno gli stessi nomi e un'altra struttura. Il
pacchetto se ne accorge, non si installa e non tocca nulla: i dati vanno prima portati alla
struttura nuova.

# Guida a Circolari Online

Circolari Online aggiunge a un sito Joomla le circolari di una scuola o di un ente: testo,
allegati, destinatari, firma e avviso via email. Questa guida accompagna dall'installazione
alla prima circolare firmata, poi spiega le singole parti.

Vale per la versione 2.0.0, su Joomla 5.4 e Joomla 6. Le schermate sono fatte con dati
inventati.

- [Installare](#installare)
- [I primi passi](#i-primi-passi)
- [Scrivere una circolare](#scrivere-una-circolare)
- [La firma](#la-firma)
- [Gli avvisi via email](#gli-avvisi-via-email)
- [Le firme ricevute](#le-firme-ricevute)
- [Scrivere dal sito](#scrivere-dal-sito)
- [Il modulo](#il-modulo)
- [La ricerca](#la-ricerca)
- [I permessi](#i-permessi)
- [Le opzioni](#le-opzioni)
- [Il template](#il-template)
- [Aggiornare e disinstallare](#aggiornare-e-disinstallare)
- [Se qualcosa non va](#se-qualcosa-non-va)

## Installare

Servono Joomla 5.4 oppure Joomla 6, PHP 8.3 o successivo, MySQL 8.0.13 o MariaDB 10.4 o
successivi. PostgreSQL non è supportato.

1. Scarica `pkg_circolari-2.0.0.zip` dalle Release del repository.
2. In amministrazione vai in Sistema, Installa, Estensioni e carica il file.

Il pacchetto installa quattro estensioni: il componente, il modulo, il plugin «Motore di
ricerca - Circolari Online» e il plugin «Attività - Circolari Online». I due plugin vengono
attivati.

All'installazione il pacchetto prepara tre cose:

- una prima categoria, «Circolari», se non ce ne sono;
- l'attività pianificata «Circolari: invio degli avvisi via email», che parte ogni 5 minuti;
- i due permessi propri del componente, dati ai gruppi che già gestiscono il componente e
  pubblicano (vedi [I permessi](#i-permessi)).

Se una di queste non riesce, l'installazione lo dice e spiega come farla a mano.

Il pacchetto si rifiuta di installarsi, senza cambiare nulla, in quattro casi: Joomla o PHP
troppo vecchi, un database diverso da MySQL e MariaDB, una versione più recente già
installata, tabelle delle circolari di una versione precedente alla 2.0.0.

## I primi passi

Tutto sta in amministrazione, sotto Componenti, Circolari Online.

![L'elenco delle circolari in amministrazione](img/01-amministrazione-elenco.png)

### 1. Le categorie

In Categorie crea una categoria per ogni raccolta che ti serve: per esempio «Docenti»,
«Famiglie», «Personale ATA». Sono le categorie di Joomla, con le sottocategorie.

**Chi può vedere una circolare lo decide il livello di accesso della sua categoria.** Una
categoria con accesso «Public» mostra le sue circolari a tutti; una con accesso
«Registered» solo a chi ha fatto l'accesso. Non si può riservare una singola circolare:
si mette nella categoria giusta.

### 2. I tipi di firma

In Tipi di firma si decide come risponde chi firma. Ogni tipo ha uno o più pulsanti:

- «Presa visione», con il pulsante «Ho preso visione»;
- «Adesione», con i pulsanti «Aderisco» e «Non aderisco».

![Un tipo di firma con due pulsanti](img/04-tipo-di-firma.png)

I pulsanti compaiono a chi firma nell'ordine in cui sono scritti qui.

Un tipo può avere anche oggetto e testo propri per l'avviso via email, e una firma del
messaggio (per esempio il nome del dirigente). Un tipo senza pulsanti serve solo a dare un
testo all'avviso: compare come «Solo avviso via email».

### 3. Una voce di menu

In Menu crea una voce di tipo Circolari Online, «Elenco delle circolari»: mostra tutte le
circolari visibili oppure quelle di una categoria. Gli altri due tipi di voce sono «Singola
circolare» e «Inserisci una circolare» (vedi [Scrivere dal sito](#scrivere-dal-sito)).

### 4. La posta

Gli avvisi via email partono con la posta di Joomla: controlla che funzioni in Sistema,
Configurazione globale, Server, con «Invia email di prova». Poi leggi
[Gli avvisi via email](#gli-avvisi-via-email): su un sito con poche visite serve un cron.

## Scrivere una circolare

In Circolari premi «Nuovo». Il modulo ha tre schede.

![Il modulo di una circolare](img/02-amministrazione-circolare.png)

**Circolare.** Titolo, categoria, testo, un'immagine di copertina facoltativa e gli
allegati. Ogni allegato ha un file e un titolo; il pulsante «+» ne aggiunge uno, il «-»
lo toglie, e si ordinano trascinandoli oppure con le frecce accanto a ogni riga.

**Destinatari e firma.**

![La scheda «Destinatari e firma»](img/03-amministrazione-destinatari-firma.png)

| Campo | A che cosa serve |
|---|---|
| Gruppi destinatari | I gruppi di utenti a cui è rivolta la circolare: ricevono l'avviso e, se la firma è obbligatoria, sono quelli che firmano |
| Firma obbligatoria | Se attiva, i destinatari firmano entro la scadenza |
| Tipo di firma | I pulsanti fra cui sceglie chi firma |
| Tipo di avviso | Compare al posto del tipo di firma quando la firma non è obbligatoria: elenca i tipi senza pulsanti, che danno oggetto e testo all'avviso. È facoltativo |
| Scadenza della firma | Giorno e ora entro cui firmare: serve sempre con la firma obbligatoria |
| Invia l'avviso via email | Con questo salvataggio mette in coda l'avviso per i destinatari |

I gruppi destinatari non nascondono la circolare agli altri: la vede chiunque possa vedere
la sua categoria.

**Pubblicazione.** Stato, inizio e fine pubblicazione. Una circolare con l'inizio nel futuro
compare da sola a quella data; dopo la fine non si vede più.

Gli allegati e le immagini sono file pubblici: chi ne conosce l'indirizzo li apre anche se
la circolare non è visibile. Non allegare documenti che non devono essere pubblici (vedi
[la nota sui dati personali](privacy.md)).

## La firma

Sul sito la circolare mostra a ogni destinatario il riquadro «Firma», con la scadenza e i
pulsanti del tipo di firma.

![Una circolare da firmare, vista da un destinatario](img/06-sito-circolare-firma.png)

- Chi non ha fatto l'accesso vede l'invito ad accedere.
- Chi non è fra i destinatari vede che la firma non lo riguarda.
- Dopo la scadenza non si firma più.
- Si firma una volta sola: la risposta data non si cambia.

La firma è una presa visione: registra chi ha risposto, che cosa ha scelto e quando. Non è
una firma digitale.

Nell'elenco le circolari da firmare hanno un'etichetta con la scadenza.

![L'elenco delle circolari sul sito](img/05-sito-elenco.png)

## Gli avvisi via email

Salvando una circolare con «Invia l'avviso via email» i messaggi non partono subito: vanno
in coda e partono a gruppi. Così il salvataggio resta veloce anche con centinaia di
destinatari, e il server di posta non riceve tutto in una volta.

L'avviso si può chiedere solo per una circolare che in quel momento è visibile sul sito.

**Chi li spedisce.** L'attività pianificata «Circolari: invio degli avvisi via email»: parte
ogni 5 minuti e spedisce 50 messaggi per volta, cioè fino a 600 all'ora. Il numero di
messaggi si cambia nelle Opzioni del componente («Messaggi per ogni invio», da 1 a 500),
l'intervallo in Sistema, Attività pianificate. Se il fornitore di posta ammette meno
messaggi all'ora, abbassa il numero.

**Che cosa fa partire le attività pianificate.** Di serie Joomla le lancia quando qualcuno
visita il sito: se nessuno lo visita, non partono. Su un sito con poche visite conviene un
cron sul server, che non dipende dalle visite:

```sh
*/5 * * * * php /percorso/del/sito/cli/joomla.php scheduler:run --all
```

**I testi.** Oggetto e testo predefiniti si scrivono nelle Opzioni; ogni tipo di firma può
averne di suoi. Nei testi si possono usare questi segnaposto:

| Segnaposto | Diventa |
|---|---|
| `{TITOLO}` | Il titolo della circolare |
| `{LINK}` | L'indirizzo della circolare |
| `{SCADENZA}` | La scadenza della firma |
| `{NOME}` | Il nome del destinatario (vuoto se l'avviso va a una lista) |
| `{DIRIGENTE}` | La firma del messaggio |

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

**Dove si vede com'è andata.** In Avvisi via email: per ogni avviso lo stato (in corso,
concluso, con messaggi non riusciti, annullato), i conti, l'ultimo errore del server di
posta e chi non l'ha ricevuto.

![La pagina degli avvisi via email](img/08-avvisi-via-email.png)

| Comando | Che cosa fa |
|---|---|
| Invia adesso | Spedisce subito un gruppo di messaggi, senza aspettare l'attività pianificata |
| Riprova i non riusciti | Rimette in coda i messaggi non riusciti degli avvisi selezionati |
| Annulla i messaggi in attesa | Toglie dalla coda i messaggi non ancora partiti degli avvisi selezionati |

Chi può modificare la circolare e inviare gli avvisi trova gli stessi conti nel riquadro
«Ultimo avviso via email»: in amministrazione nel modulo della circolare, sul sito nella
sua pagina, dove c'è anche il pulsante per riprovare i messaggi non riusciti.

**Da sapere.**

- Una circolare ha un solo avviso in corso per volta: il secondo si chiede quando il primo
  è finito.
- Se l'invio della posta è disattivato nella Configurazione globale di Joomla, l'avviso non
  viene messo in coda e il salvataggio lo dice.
- Se il plugin «Attività - Circolari Online» è disattivato, o l'attività pianificata manca o
  non parte, la pagina degli avvisi lo segnala: nel frattempo i messaggi restano in coda e
  si possono spedire con «Invia adesso».
- Per un utente la coda tiene il suo numero, non l'indirizzo, che si legge al momento
  dell'invio; per una lista di distribuzione tiene l'indirizzo della lista. Un messaggio
  partito toglie la sua riga: di un avviso concluso restano solo i conti.

## Le firme ricevute

In Firme ricevute c'è l'elenco di chi ha firmato: circolare, nome, nome utente, email,
risposta, data. Si filtra per circolare, per risposta e per periodo, e «Esporta in CSV»
scarica le righe filtrate, tutte, non solo quelle della pagina.

![Le firme ricevute](img/07-firme-ricevute.png)

Sul sito, chi ha il permesso «Vedere le firme» trova in fondo alla pagina di ogni circolare
da firmare l'elenco di chi l'ha firmata (nome, nome utente, risposta, data e ora), con il
file CSV di quella circolare.

Il file contiene dati personali: da quando è scaricato lo custodisce chi lo ha scaricato.

## Scrivere dal sito

Una voce di menu di tipo «Inserisci una circolare» apre il modulo sul sito. Lo usa chi ha
il permesso di creare circolari: chi non ha fatto l'accesso viene mandato alla pagina di
accesso, chi lo ha fatto senza averne il permesso riceve un rifiuto.

![Il modulo per inserire una circolare dal sito](img/09-sito-inserimento.png)

Con i gruppi di un Joomla appena installato:

| Gruppo | Che cosa può fare dal sito |
|---|---|
| Author | Scrive una circolare e modifica le proprie. La circolare resta non pubblicata finché qualcuno la pubblica |
| Editor | In più, modifica quelle degli altri |
| Publisher | In più, pubblica e invia gli avvisi |

I file caricati dal sito seguono le regole scritte nelle Opzioni, scheda «File»: tipi
ammessi, peso massimo, cartelle. Programmi, script e pagine web non si possono caricare,
qualunque cosa ci sia scritto nelle opzioni.

## Il modulo

Il modulo «Circolari Online: modulo» mostra le ultime circolari in una posizione del
template. Ha tre layout:

| Layout | Che cosa mostra |
|---|---|
| Elenco | Titolo, data, letture |
| Elenco con stato della firma | In più, per chi ha fatto l'accesso: da firmare entro quando, oppure già firmata e con quale risposta |
| Scorrimento orizzontale | Una fila di riquadri con l'immagine di copertina |

![Il modulo nella pagina iniziale](img/10-modulo.png)

Si possono mostrare solo le circolari di una categoria, solo quelle rivolte all'utente,
solo quelle ancora da firmare oppure solo quelle già firmate. Con questi filtri si fa, per
esempio, un modulo «Da firmare» nella pagina iniziale dell'area riservata.

## La ricerca

Le circolari entrano nella ricerca del sito (Smart Search, che in italiano Joomla chiama
«Motore di ricerca»). Devono essere attivi il plugin «Motore di ricerca - Circolari Online»
e il plugin di Joomla «Content - Motore di ricerca». La prima volta si costruisce l'indice
da Componenti, Motore di ricerca, con il pulsante «Indice»; poi l'indice si aggiorna da solo
a ogni salvataggio.

La ricerca mostra a ognuno solo le circolari che può vedere.

## I permessi

Valgono i permessi di Joomla (creare, modificare, modificare le proprie, pubblicare,
eliminare), impostati sul componente. In più il componente ne ha due suoi:

| Permesso | Che cosa permette | Chi lo riceve all'installazione |
|---|---|---|
| Vedere le firme | Vedere ed esportare chi ha firmato | I gruppi che possono gestire il componente: di serie Administrator e Super Users |
| Inviare gli avvisi via email | Chiedere un avviso, vedere com'è andato, riprovare, annullare | I gruppi che possono pubblicare: di serie Publisher, Manager, Administrator e Super Users |

Si cambiano nelle Opzioni del componente, scheda «Permessi». Un aggiornamento non tocca i
permessi già assegnati.

## Le opzioni

In Circolari, pulsante «Opzioni».

![Le opzioni del componente](img/11-opzioni.png)

| Scheda | Che cosa si imposta |
|---|---|
| Avvisi via email | Liste di distribuzione dei gruppi, oggetto e testo predefiniti, firma dei messaggi, messaggi per ogni invio |
| File | Tipi di file per gli allegati, peso massimo di un file, cartella degli allegati e cartella delle immagini di copertina |
| Pagine del sito | Classi CSS aggiunte alle pagine del componente (vedi [Il template](#il-template)) |
| Permessi | I permessi dei gruppi sul componente |

Di serie gli allegati vanno nella cartella `circolari` e le copertine in `circolari/covers`,
dentro la cartella delle immagini del sito.

## Il template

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

## Aggiornare e disinstallare

**Aggiornare.** Joomla propone le versioni nuove in Sistema, Aggiorna, Estensioni.
L'aggiornamento non tocca circolari, firme, opzioni e permessi.

**Disinstallare.** In Sistema, Gestione, Estensioni si disinstalla il pacchetto «Circolari
Online», che toglie le quattro estensioni. **Vengono cancellate tutte le circolari e tutte
le firme.** Restano al loro posto i file caricati (allegati e immagini). Prima di
disinstallare conviene esportare le firme in CSV e fare una copia del database.

## Se qualcosa non va

**Gli avvisi restano in coda.** Apri Avvisi via email: se l'invio automatico non è attivo la
pagina lo dice e spiega perché (plugin disattivato, attività pianificata mancante o ferma).
Con «Invia adesso» i messaggi partono comunque. Se il sito ha poche visite, metti il cron
(vedi [Gli avvisi via email](#gli-avvisi-via-email)).

**Messaggi non riusciti.** Nella pagina degli avvisi c'è l'ultimo errore del server di
posta. Sistemata la posta, «Riprova i non riusciti».

**Una circolare non si vede sul sito.** Controlla, nell'ordine: lo stato (pubblicata), le
date di inizio e fine pubblicazione, lo stato della categoria, il livello di accesso della
categoria.

**Un utente non può firmare.** Deve aver fatto l'accesso, appartenere a uno dei gruppi
destinatari, e la scadenza non deve essere passata.

**Un file viene rifiutato dal sito.** Il tipo non è fra quelli ammessi, oppure pesa più del
massimo: le due regole stanno nelle Opzioni, scheda «File». Il limite del server vale
comunque.

**Il pacchetto non si installa.** Il messaggio dice il motivo. Se parla di tabelle di una
versione precedente alla 2.0.0, sul sito ci sono tabelle con gli stessi nomi e un'altra
struttura: il pacchetto non le converte e non le tocca. Vanno prima portate alla struttura
nuova, da chi conosce il database.

Per segnalare un errore: le Issue del repository. Per una vulnerabilità: vedi
[SECURITY.md](../SECURITY.md).

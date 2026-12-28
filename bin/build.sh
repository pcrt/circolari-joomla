#!/usr/bin/env bash
#
# Costruisce il pacchetto installabile di Circolari Online.
#
# USO:  bash bin/build.sh        -> produce dist/pkg_circolari-<versione>.zip
#
# COME E' FATTO IL PACCHETTO
# Il pacchetto E' la cartella src/, cosi' com'e':
#
#     pkg_circolari.xml        il manifest del pacchetto
#     script.php               lo script di installazione (versioni minime, prima categoria,
#                              permessi, attivita' pianificata degli avvisi)
#     LICENSE.txt
#     language/                nome e descrizione del pacchetto
#     packages/
#         com_circolari/           il componente (admin/, site/, media/)
#         mod_circolari/           il modulo
#         plg_finder_circolari/    il plugin di ricerca
#         plg_task_circolari/      il plugin delle attivita' pianificate (invio degli avvisi)
#
# Non c'e' un passaggio che rimonta i file in un'altra forma: un elenco di cartelle da
# copiare e' un elenco da cui prima o poi se ne dimentica una. Costruire vuol dire
# controllare, copiare e comprimere.
#
# LO STESSO SORGENTE DA' LO STESSO ZIP
# Costruendo due volte lo stesso sorgente si ottiene lo stesso file, byte per byte, con la
# stessa impronta SHA-256 (vedi il punto 5). L'impronta dello zip pubblicato sta nel file
# degli aggiornamenti: il build la confronta con quella dello zip che ha appena fatto e
# dice se coincidono.
#
# COSA SERVE
# bash, zip e PHP. Senza PHP sul computer si usa Docker (vedi bin/_php.sh).
#
# VARIABILI
#   CIRCOLARI_STRINGHE_RISERVATE     percorso dell'elenco riservato del guardiano dei dati
#                                    (predefinito: ~/.config/circolari-joomla/stringhe-riservate.txt)
#   CIRCOLARI_RISERVATE_OBBLIGATORIE=1   senza l'elenco riservato il build si ferma.
#                                    Va impostata quando si costruisce un pacchetto da rilasciare.
#   CIRCOLARI_IMPRONTA_OBBLIGATORIA=1    il build si ferma se lo zip non ha l'impronta scritta
#                                    nel file degli aggiornamenti per questa versione. Senza,
#                                    lo dice e va avanti: dopo un rilascio il sorgente riprende
#                                    a cambiare, e chi propone una modifica non deve trovare
#                                    il build rotto. Va impostata per ricostruire una versione
#                                    pubblicata e il giorno del rilascio, scritta l'impronta.
#
set -euo pipefail

RADICE="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
# src/ = tutto e solo cio' che finisce nel pacchetto. Fuori sta il progetto (bin, CI,
# documenti): utile a chi sviluppa, inutile a chi installa.
SORGENTE="$RADICE/src"
MANIFEST="$SORGENTE/pkg_circolari.xml"

# shellcheck source=bin/_php.sh
source "$RADICE/bin/_php.sh"

# La versione NON si scrive qui: si legge dal manifest del pacchetto. Un numero di versione
# scritto in due posti e' un numero sbagliato in uno dei due (che i cinque manifest dicano
# lo stesso numero lo controlla il guardiano).
VERSIONE="$(sed -n 's:.*<version>\(.*\)</version>.*:\1:p' "$MANIFEST" | head -1)"

if [ -z "$VERSIONE" ]; then
	echo "ERRORE: non riesco a leggere la versione da $MANIFEST" >&2
	exit 1
fi

USCITA="$RADICE/dist"
# La cartella di lavoro sta DENTRO il repository (ignorata da git) e non in /tmp: quando
# PHP gira in un contenitore vede solo il repository.
COSTRUZIONE="$RADICE/build"
LAVORO="$COSTRUZIONE/pkg_circolari"

rm -rf "$COSTRUZIONE"
mkdir -p "$LAVORO"
trap 'rm -rf "$COSTRUZIONE"' EXIT

echo "▸ Circolari Online, versione $VERSIONE"

# ---------------------------------------------------------------------------
# 1. CONTROLLI PRIMA DI IMPACCHETTARE
#    Un pacchetto che non compila e' peggio di un pacchetto che non esiste: il primo si
#    installa su un sito vero e lo si scopre dalla pagina bianca.
# ---------------------------------------------------------------------------
echo "▸ Controllo la sintassi PHP…"
ELENCO="$COSTRUZIONE/php-da-controllare.txt"
find "$SORGENTE" "$RADICE/bin" -name '*.php' -print | sort > "$ELENCO"

# Un solo avvio di PHP per tutti i file: con il contenitore, un avvio per file costerebbe
# mezzo minuto.
# shellcheck disable=SC2016
con_php sh -c '
	esito=0
	while IFS= read -r file; do
		php -l "$file" > /dev/null 2>&1 || { php -l "$file" 2>&1 | head -3; esito=1; }
	done < "$1"
	exit $esito
' sh "$ELENCO" || { echo "ERRORE: sintassi PHP non valida. Non impacchetto." >&2; exit 1; }

# La licenza sta in tre posti (radice, pacchetto, componente) perche' deve accompagnare il
# repository, lo zip e il sito installato. Tre copie devono essere una copia sola.
echo "▸ Controllo la licenza…"
for copia in "$SORGENTE/LICENSE.txt" "$SORGENTE/packages/com_circolari/admin/LICENSE.txt"; do
	cmp -s "$RADICE/LICENSE.txt" "$copia" \
		|| { echo "ERRORE: $copia non e' uguale a LICENSE.txt della radice." >&2; exit 1; }
done

# ---------------------------------------------------------------------------
# 2. COMPOSIZIONE DEL PACCHETTO
# ---------------------------------------------------------------------------
echo "▸ Compongo il pacchetto…"
cp -a "$SORGENTE/." "$LAVORO/"

# Cio' che non deve finire in mano a chi installa. L'elenco NON sta qui: sta in
# bin/non-spedito.txt, che legge anche il guardiano, cosi' i due non possono dissentire.
POTA=()
while IFS= read -r riga; do
	riga="${riga%%#*}"
	riga="$(echo -n "$riga" | tr -d '[:space:]')"
	[ -z "$riga" ] && continue
	[ ${#POTA[@]} -gt 0 ] && POTA+=(-o)
	POTA+=(-name "$riga")
done < "$RADICE/bin/non-spedito.txt"

if [ ${#POTA[@]} -gt 0 ]; then
	find "$LAVORO" \( "${POTA[@]}" \) -exec rm -rf {} + 2> /dev/null || true
fi

# ---------------------------------------------------------------------------
# 3. RETE DI SICUREZZA
#    I pezzi senza i quali il pacchetto non e' il pacchetto. L'elenco e' corto di proposito:
#    copre cio' che si rompe in silenzio. Tutto il resto lo confronta il guardiano.
# ---------------------------------------------------------------------------
echo "▸ Verifico il contenuto…"
INDISPENSABILI=(
	"pkg_circolari.xml"
	"script.php"
	# La GPL non e' facoltativa: chi riceve il software riceve anche le condizioni.
	"LICENSE.txt"
	"packages/com_circolari/admin/LICENSE.txt"
	"packages/com_circolari/circolari.xml"
	"packages/com_circolari/admin/sql/install.mysql.utf8.sql"
	"packages/com_circolari/admin/sql/uninstall.mysql.utf8.sql"
	"packages/com_circolari/admin/sql/updates/mysql/$VERSIONE.sql"
	"packages/com_circolari/admin/services/provider.php"
	"packages/com_circolari/media/joomla.asset.json"
	"packages/mod_circolari/mod_circolari.xml"
	"packages/plg_finder_circolari/circolari.xml"
	"packages/plg_task_circolari/circolari.xml"
	"packages/plg_task_circolari/services/provider.php"
	# Le lingue: se spariscono Joomla non protesta, mostra le chiavi al posto dei testi.
	"language/it-IT/pkg_circolari.sys.ini"
	"packages/com_circolari/admin/language/it-IT/com_circolari.ini"
	"packages/com_circolari/admin/language/it-IT/com_circolari.sys.ini"
	"packages/com_circolari/site/language/it-IT/com_circolari.ini"
	"packages/mod_circolari/language/it-IT/mod_circolari.ini"
	"packages/plg_finder_circolari/language/it-IT/plg_finder_circolari.ini"
	"packages/plg_task_circolari/language/it-IT/plg_task_circolari.ini"
)
for pezzo in "${INDISPENSABILI[@]}"; do
	[ -e "$LAVORO/$pezzo" ] || { echo "ERRORE: manca dal pacchetto: $pezzo" >&2; exit 1; }
done

con_php php "$RADICE/bin/verifica-pacchetto.php" "$RADICE" "$LAVORO" || exit 1

# ---------------------------------------------------------------------------
# 4. IL GUARDIANO DEI DATI
#    Niente di un sito vero deve entrare nel repository ne' nel pacchetto.
# ---------------------------------------------------------------------------
echo "▸ Cerco dati di siti veri…"
RISERVATE="${CIRCOLARI_STRINGHE_RISERVATE:-$HOME/.config/circolari-joomla/stringhe-riservate.txt}"

if [ -f "$RISERVATE" ]; then
	PHP_MONTA="$RISERVATE" con_php php "$RADICE/bin/verifica-dati.php" "$RADICE" "$RISERVATE" || exit 1
else
	if [ "${CIRCOLARI_RISERVATE_OBBLIGATORIE:-0}" = "1" ]; then
		echo "ERRORE: manca l'elenco riservato ($RISERVATE) e questo build lo pretende." >&2
		exit 1
	fi

	echo "  ⚠ elenco riservato assente ($RISERVATE): controllo solo le regole generali"
	con_php php "$RADICE/bin/verifica-dati.php" "$RADICE" || exit 1
fi

# ---------------------------------------------------------------------------
# 5. ZIP
#    Lo stesso sorgente deve dare lo stesso zip, byte per byte. Nel file degli aggiornamenti
#    c'e' l'impronta dello zip pubblicato: Joomla la confronta con quella del file che
#    scarica e, se non coincidono, rifiuta l'aggiornamento. Uno zip che cambia a ogni
#    costruzione renderebbe quell'impronta una trappola. Per questo dallo zip resta fuori
#    cio' che cambia da un computer all'altro o da un giorno all'altro: la data dei file
#    (diventa il primo giorno del mese scritto nel manifest), i permessi, l'ordine delle
#    voci e i campi in piu' (-X).
# ---------------------------------------------------------------------------
CREAZIONE="$(sed -n 's:.*<creationDate>\(.*\)</creationDate>.*:\1:p' "$MANIFEST" | head -1)"

case "$CREAZIONE" in
	[0-9][0-9][0-9][0-9]-[0-9][0-9]) ;;
	*)
		echo "ERRORE: nel manifest del pacchetto la data di creazione deve avere la forma AAAA-MM (trovato: «$CREAZIONE»)." >&2
		exit 1
		;;
esac

find "$LAVORO" -type d -exec chmod 755 {} +
find "$LAVORO" -type f -exec chmod 644 {} +
# AAAAMM011200: il primo del mese a mezzogiorno. Il fuso e' fissato: lo zip scrive l'ora
# locale, e senza TZ lo stesso sorgente darebbe zip diversi in due fusi diversi.
TZ=UTC find "$LAVORO" -exec touch -t "${CREAZIONE/-/}011200" {} +

mkdir -p "$USCITA"
PACCHETTO="$USCITA/pkg_circolari-$VERSIONE.zip"
rm -f "$PACCHETTO"
(cd "$LAVORO" && find . -mindepth 1 | LC_ALL=C sort | TZ=UTC zip -q -X "$PACCHETTO" -@)

# La vetrina delle estensioni Joomla (JED) accetta zip fino a 7 MB: meglio saperlo qui che
# dal modulo di invio. Il limite e' della vetrina, non di Joomla.
LIMITE_JED=7000000
DIMENSIONE="$(wc -c < "$PACCHETTO" | tr -d '[:space:]')"
if [ "$DIMENSIONE" -gt "$LIMITE_JED" ]; then
	echo "ERRORE: il pacchetto pesa $DIMENSIONE byte, oltre i 7 MB accettati dalla JED." >&2
	exit 1
fi

if command -v sha256sum > /dev/null 2>&1; then
	IMPRONTA="$(sha256sum "$PACCHETTO" | cut -d' ' -f1)"
else
	IMPRONTA="$(shasum -a 256 "$PACCHETTO" | cut -d' ' -f1)"
fi

# L'impronta scritta nel file degli aggiornamenti per QUESTA versione, se c'e', e' quella
# dello zip pubblicato: si confronta con quella dello zip appena fatto. Finche' la versione
# non e' rilasciata il suo blocco non ha l'impronta, e non c'e' niente da confrontare.
# Se sono diverse il build lo dice; si ferma solo con CIRCOLARI_IMPRONTA_OBBLIGATORIA=1.
SCRITTA="$(awk -v versione="$VERSIONE" '
	/^[[:space:]]*<update>/ { dentro = 1; trovata = ""; impronta = "" }
	dentro && /<version>/ { riga = $0; gsub(/.*<version>|<\/version>.*/, "", riga); trovata = riga }
	dentro && /<sha256>/  { riga = $0; gsub(/.*<sha256>|<\/sha256>.*/, "", riga); impronta = riga }
	/^[[:space:]]*<\/update>/ { if (dentro && trovata == versione) print impronta; dentro = 0 }
' "$RADICE/updateserver/pkg_circolari.xml" | head -1)"

if [ -n "$SCRITTA" ] && [ "$SCRITTA" != "$IMPRONTA" ] && [ "${CIRCOLARI_IMPRONTA_OBBLIGATORIA:-0}" = "1" ]; then
	echo "ERRORE: [S] l'impronta scritta in updateserver/pkg_circolari.xml per la versione $VERSIONE non e' quella dello zip." >&2
	echo "  nel file: $SCRITTA" >&2
	echo "  lo zip:   $IMPRONTA" >&2
	echo "  Se la $VERSIONE e' gia' stata pubblicata, il sorgente e' cambiato: serve una versione nuova." >&2
	echo "  Se non lo e' ancora, va scritta nel file l'impronta dello zip." >&2
	exit 1
fi

echo "▸ Fatto: $PACCHETTO ($(du -h "$PACCHETTO" | cut -f1 | tr -d '[:space:]'), $DIMENSIONE byte)"
echo "  impronta SHA-256: $IMPRONTA"

if [ -z "$SCRITTA" ]; then
	echo "  nel file degli aggiornamenti la $VERSIONE non ha ancora l'impronta: si scrive al rilascio"
elif [ "$SCRITTA" = "$IMPRONTA" ]; then
	echo "  e' quella scritta nel file degli aggiornamenti"
else
	echo "  ⚠ NON e' quella scritta nel file degli aggiornamenti per la $VERSIONE ($SCRITTA):"
	echo "    il sorgente e' cambiato da quando e' stata scritta, oppure lo zip e' stato fatto con un"
	echo "    altro programma. Questo zip non e' quello pubblicato: la prossima pubblicazione vuole"
	echo "    un numero di versione nuovo."
fi

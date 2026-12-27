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
# COSA SERVE
# bash, zip e PHP. Senza PHP sul computer si usa Docker (vedi bin/_php.sh).
#
# VARIABILI
#   CIRCOLARI_STRINGHE_RISERVATE     percorso dell'elenco riservato del guardiano dei dati
#                                    (predefinito: ~/.config/circolari-joomla/stringhe-riservate.txt)
#   CIRCOLARI_RISERVATE_OBBLIGATORIE=1   senza l'elenco riservato il build si ferma.
#                                    Va impostata quando si costruisce un pacchetto da rilasciare.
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
# ---------------------------------------------------------------------------
mkdir -p "$USCITA"
PACCHETTO="$USCITA/pkg_circolari-$VERSIONE.zip"
rm -f "$PACCHETTO"
(cd "$LAVORO" && zip -qr -X "$PACCHETTO" .)

# La vetrina delle estensioni Joomla (JED) accetta zip fino a 7 MB: meglio saperlo qui che
# dal modulo di invio. Il limite e' della vetrina, non di Joomla.
LIMITE_JED=7000000
DIMENSIONE="$(wc -c < "$PACCHETTO" | tr -d '[:space:]')"
if [ "$DIMENSIONE" -gt "$LIMITE_JED" ]; then
	echo "ERRORE: il pacchetto pesa $DIMENSIONE byte, oltre i 7 MB accettati dalla JED." >&2
	exit 1
fi

echo "▸ Fatto: $PACCHETTO ($(du -h "$PACCHETTO" | cut -f1 | tr -d '[:space:]'), $DIMENSIONE byte)"

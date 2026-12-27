#!/usr/bin/env bash
#
# Prova l'installazione come la farebbe chi scarica il pacchetto, e controlla cosa resta.
#
# USO:  bash bin/dev-prova-installazione.sh j5|j6|entrambi
#
# COSA FA, su ogni Joomla di prova:
#   1. installa il pacchetto e controlla che ci sia tutto: le quattro estensioni, le tabelle,
#      i file, la prima categoria, il plugin di ricerca acceso;
#   2. lo installa una seconda volta sopra se stesso, che e' la strada di un aggiornamento,
#      e controlla che niente si sia raddoppiato;
#   3. lo disinstalla e controlla che non resti nulla, tranne i file caricati dagli utenti;
#   4. lo installa di nuovo, da zero, e controlla che i due permessi propri del componente
#      (vedere le firme, inviare gli avvisi) siano assegnati ai gruppi giusti;
#   5. cambia quei permessi come farebbe un amministratore, installa ancora (aggiornamento)
#      e controlla che l'aggiornamento li abbia lasciati come li ha trovati; poi li rimette
#      com'erano, per lasciare l'ambiente pronto all'uso.
#
# I gruppi attesi al punto 4 sono quelli di un Joomla appena installato: gli ambienti di
# prova nascono cosi' (bin/dev-crea-ambiente.sh).
#
# ATTENZIONE: disinstallare cancella le tabelle delle circolari. Se nell'ambiente ci sono
# circolari lo script si ferma; per proseguire lo stesso: ANCHE_CON_DATI=1.
#
# VARIABILI
#   SENZA_BUILD=1     usa il pacchetto gia' presente in dist/
#   ANCHE_CON_DATI=1  prosegue anche se l'ambiente contiene circolari (verranno cancellate)
#   CIRCOLARI_J5, CIRCOLARI_J6   dove stanno gli ambienti (predefinito: accanto al repository)
#
set -euo pipefail

RADICE="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
ACCANTO="$(dirname "$RADICE")"
QUALE="${1:-}"

case "$QUALE" in
	j5)       ELENCO=(j5) ;;
	j6)       ELENCO=(j6) ;;
	entrambi) ELENCO=(j5 j6) ;;
	*)
		echo "Uso: bash bin/dev-prova-installazione.sh j5|j6|entrambi" >&2
		exit 2
		;;
esac

command -v ddev > /dev/null || { echo "ERRORE: manca il comando «ddev»." >&2; exit 1; }

if [ "${SENZA_BUILD:-0}" != "1" ]; then
	bash "$RADICE/bin/build.sh"
fi

VERSIONE="$(sed -n 's:.*<version>\(.*\)</version>.*:\1:p' "$RADICE/src/pkg_circolari.xml" | head -1)"
PACCHETTO="$RADICE/dist/pkg_circolari-$VERSIONE.zip"

[ -f "$PACCHETTO" ] || { echo "ERRORE: non trovo $PACCHETTO. Costruiscilo con bash bin/build.sh" >&2; exit 1; }

# Cio' che l'installazione deve portare sul sito: un file per ogni pezzo del pacchetto.
FILE_ATTESI=(
	"administrator/components/com_circolari/services/provider.php"
	"administrator/components/com_circolari/sql/install.mysql.utf8.sql"
	"administrator/components/com_circolari/language/it-IT/com_circolari.ini"
	"administrator/components/com_circolari/LICENSE.txt"
	"components/com_circolari/src/Service/Router.php"
	"components/com_circolari/tmpl/circolari/default.xml"
	"components/com_circolari/language/it-IT/com_circolari.ini"
	"media/com_circolari/joomla.asset.json"
	"media/com_circolari/js/modulo.js"
	"media/com_circolari/css/sito.css"
	"modules/mod_circolari/services/provider.php"
	"modules/mod_circolari/tmpl/slider.php"
	"modules/mod_circolari/language/it-IT/mod_circolari.ini"
	"media/mod_circolari/css/mod_circolari.css"
	"plugins/finder/circolari/services/provider.php"
	"plugins/finder/circolari/language/it-IT/plg_finder_circolari.ini"
	"administrator/manifests/packages/pkg_circolari.xml"
	# Le lingue di un pacchetto Joomla le mette nella cartella delle lingue del sito.
	"language/en-GB/pkg_circolari.sys.ini"
	"images/circolari/covers"
)

# Cio' che dopo la disinstallazione non deve esserci piu'.
CARTELLE_DA_NON_TROVARE=(
	"administrator/components/com_circolari"
	"components/com_circolari"
	"media/com_circolari"
	"modules/mod_circolari"
	"media/mod_circolari"
	"plugins/finder/circolari"
	"administrator/manifests/packages/pkg_circolari.xml"
	"administrator/manifests/packages/circolari"
	"language/en-GB/pkg_circolari.sys.ini"
	"language/it-IT/pkg_circolari.sys.ini"
)

SBAGLIATI=0
CARTELLA=""
PREFISSO=""
CATEGORIE_ATTESE=1

sql() {
	(cd "$CARTELLA" && ddev mysql -N -B -e "$1") | tr -d '\r'
}

joomla() {
	(cd "$CARTELLA" && ddev exec php cli/joomla.php "$@")
}

# controlla "cosa" atteso trovato
controlla() {
	if [ "$2" = "$3" ]; then
		echo "    ✓ $1"
	else
		echo "    ✗ $1 (atteso: $2, trovato: $3)"
		SBAGLIATI=$((SBAGLIATI + 1))
	fi
}

quante_estensioni() {
	sql "SELECT COUNT(*) FROM ${PREFISSO}extensions WHERE (type = 'package' AND element = 'pkg_circolari') OR (type = 'component' AND element = 'com_circolari') OR (type = 'module' AND element = 'mod_circolari') OR (type = 'plugin' AND folder = 'finder' AND element = 'circolari')"
}

quante_categorie() {
	sql "SELECT COUNT(*) FROM ${PREFISSO}categories WHERE extension = 'com_circolari'"
}

quante_tabelle() {
	sql "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND (table_name = '${PREFISSO}circolari' OR table_name LIKE '${PREFISSO}circolari\\_%')"
}

id_pacchetto() {
	sql "SELECT extension_id FROM ${PREFISSO}extensions WHERE type = 'package' AND element = 'pkg_circolari'"
}

# La regola di un permesso del componente, senza spazi: {"7":1}. NULL se il permesso non ha regola.
regola_del_permesso() {
	sql "SELECT JSON_EXTRACT(rules, '\$.\"$1\"') FROM ${PREFISSO}assets WHERE name = 'com_circolari'" | tr -d ' '
}

installa() {
	local copia esito=0 prima

	# La prima categoria nasce solo se non ce n'e' nessuna: su un ambiente che ne ha gia'
	# l'installazione non deve aggiungerne.
	prima="$(quante_categorie)"
	CATEGORIE_ATTESE=$((prima > 0 ? prima : 1))

	copia="$CARTELLA/tmp/$(basename "$PACCHETTO")"
	cp "$PACCHETTO" "$copia"
	joomla extension:install --path="tmp/$(basename "$PACCHETTO")" > /dev/null || esito=$?
	rm -f "$copia"

	return "$esito"
}

controlli_dopo_installazione() {
	local id file mancanti=0

	controlla "le quattro estensioni sono registrate" "4" "$(quante_estensioni)"

	id="$(id_pacchetto)"
	controlla "componente, modulo e plugin appartengono al pacchetto" "3" \
		"$(sql "SELECT COUNT(*) FROM ${PREFISSO}extensions WHERE package_id = ${id:-0} AND element IN ('com_circolari', 'mod_circolari', 'circolari')")"
	controlla "la versione registrata è $VERSIONE" "$VERSIONE" \
		"$(sql "SELECT JSON_UNQUOTE(JSON_EXTRACT(manifest_cache, '\$.version')) FROM ${PREFISSO}extensions WHERE type = 'package' AND element = 'pkg_circolari'")"
	controlla "il plugin di ricerca è acceso" "1" \
		"$(sql "SELECT enabled FROM ${PREFISSO}extensions WHERE type = 'plugin' AND folder = 'finder' AND element = 'circolari'")"
	controlla "le sei tabelle ci sono" "6" "$(quante_tabelle)"
	controlla "la versione dello schema è $VERSIONE" "$VERSIONE" \
		"$(sql "SELECT s.version_id FROM ${PREFISSO}schemas AS s INNER JOIN ${PREFISSO}extensions AS e ON e.extension_id = s.extension_id WHERE e.type = 'component' AND e.element = 'com_circolari'")"
	controlla "le categorie sono quelle attese (una iniziale se non ce n'erano, nessuna in più se c'erano)" "$CATEGORIE_ATTESE" \
		"$(quante_categorie)"
	controlla "il menu dell'amministrazione ha le cinque voci" "5" \
		"$(sql "SELECT COUNT(*) FROM ${PREFISSO}menu WHERE client_id = 1 AND menutype = 'main' AND (link LIKE '%option=com_circolari%' OR link LIKE '%extension=com_circolari%')")"
	controlla "il server degli aggiornamenti è registrato una volta" "1" \
		"$(sql "SELECT COUNT(*) FROM ${PREFISSO}update_sites WHERE location LIKE '%/updateserver/pkg_circolari.xml'")"

	for file in "${FILE_ATTESI[@]}"; do
		if [ ! -e "$CARTELLA/$file" ]; then
			echo "    ✗ manca sul sito: $file"
			mancanti=$((mancanti + 1))
		fi
	done

	controlla "i file sono al loro posto (${#FILE_ATTESI[@]} controllati)" "0" "$mancanti"
}

# Dopo un'installazione da zero su un Joomla con i gruppi di partenza.
controlli_sui_permessi_iniziali() {
	# Vede le firme chi gestisce il componente: su un Joomla di partenza il gruppo
	# Administrator (7), e con lui i super utenti, che possono tutto senza regole.
	controlla "«Vedere le firme» è assegnato a chi gestisce il componente" '{"7":1}' "$(regola_del_permesso circolari.firme)"
	# Invia gli avvisi chi puo' pubblicare: Manager (6) e Publisher (5), e chi ne discende.
	controlla "«Inviare gli avvisi» è assegnato a chi può pubblicare" '{"6":1,"5":1}' "$(regola_del_permesso circolari.avvisi)"
}

controlli_dopo_disinstallazione() {
	local voce rimasti=0

	controlla "nessuna estensione registrata" "0" "$(quante_estensioni)"
	controlla "nessuna tabella" "0" "$(quante_tabelle)"
	controlla "nessuna categoria" "0" "$(quante_categorie)"
	controlla "nessuna voce nel menu dell'amministrazione" "0" \
		"$(sql "SELECT COUNT(*) FROM ${PREFISSO}menu WHERE client_id = 1 AND (link LIKE '%option=com_circolari%' OR link LIKE '%extension=com_circolari%')")"

	# Le voci di menu del SITO che puntano alle circolari non sono del pacchetto: le ha
	# create chi amministra il sito, e Joomla le lascia dove sono per ogni componente che si
	# disinstalla (tornano a funzionare se lo si reinstalla). Si contano, non si pretendono.
	rimasti="$(sql "SELECT COUNT(*) FROM ${PREFISSO}menu WHERE client_id = 0 AND link LIKE '%option=com_circolari%'")"
	echo "      voci di menu del sito che puntano alle circolari: ${rimasti:-0} (restano, come per ogni componente)"
	rimasti=0
	controlla "nessun permesso rimasto" "0" \
		"$(sql "SELECT COUNT(*) FROM ${PREFISSO}assets WHERE name = 'com_circolari' OR name LIKE 'com_circolari.%'")"
	controlla "nessuna copia del modulo" "0" \
		"$(sql "SELECT COUNT(*) FROM ${PREFISSO}modules WHERE module = 'mod_circolari'")"
	controlla "nessun server degli aggiornamenti" "0" \
		"$(sql "SELECT COUNT(*) FROM ${PREFISSO}update_sites WHERE location LIKE '%/updateserver/pkg_circolari.xml'")"
	controlla "nessuna circolare rimasta nell'indice della ricerca" "0" \
		"$(sql "SELECT COUNT(*) FROM ${PREFISSO}finder_links WHERE url LIKE '%option=com_circolari%'")"
	controlla "nessun tipo di contenuto rimasto nella ricerca" "0" \
		"$(sql "SELECT COUNT(*) FROM ${PREFISSO}finder_types WHERE title = 'Circolare'")"
	controlla "nessuna versione dello schema rimasta" "0" \
		"$(sql "SELECT COUNT(*) FROM ${PREFISSO}schemas AS s LEFT JOIN ${PREFISSO}extensions AS e ON e.extension_id = s.extension_id WHERE e.extension_id IS NULL")"

	for voce in "${CARTELLE_DA_NON_TROVARE[@]}"; do
		if [ -e "$CARTELLA/$voce" ]; then
			echo "    ✗ è rimasto sul sito: $voce"
			rimasti=$((rimasti + 1))
		fi
	done

	controlla "nessun file del pacchetto rimasto" "0" "$rimasti"

	# I file caricati sono documenti di chi usa il sito: la disinstallazione li lascia.
	if [ -d "$CARTELLA/images/circolari" ]; then
		echo "    ✓ la cartella dei file caricati (images/circolari) è rimasta, come previsto"
	else
		echo "    ✗ la cartella dei file caricati (images/circolari) è stata cancellata"
		SBAGLIATI=$((SBAGLIATI + 1))
	fi
}

for sigla in "${ELENCO[@]}"; do
	if [ "$sigla" = "j5" ]; then
		CARTELLA="${CIRCOLARI_J5:-$ACCANTO/circolari-j5}"
	else
		CARTELLA="${CIRCOLARI_J6:-$ACCANTO/circolari-j6}"
	fi

	echo ""
	echo "▸ $(basename "$CARTELLA")"

	[ -f "$CARTELLA/configuration.php" ] || {
		echo "ERRORE: in $CARTELLA non c'è un Joomla installato. Crealo con bash bin/dev-crea-ambiente.sh $sigla" >&2
		exit 1
	}

	PREFISSO="$(cd "$CARTELLA" && ddev exec php -r 'require "configuration.php"; echo (new JConfig())->dbprefix;' | tr -d '\r\n')"
	[ -n "$PREFISSO" ] || { echo "ERRORE: non riesco a leggere il prefisso delle tabelle." >&2; exit 1; }

	echo "  $(cd "$CARTELLA" && ddev exec php -r 'define("_JEXEC", 1); require "libraries/src/Version.php"; echo "Joomla ", (new Joomla\CMS\Version())->getShortVersion(), ", PHP ", PHP_VERSION;' | tr -d '\r\n')"

	# Prima di cancellare qualcosa si guarda cosa c'e'.
	if [ "$(quante_tabelle)" != "0" ]; then
		presenti="$(sql "SELECT COUNT(*) FROM ${PREFISSO}circolari")"

		if [ "$presenti" != "0" ] && [ "${ANCHE_CON_DATI:-0}" != "1" ]; then
			echo "ERRORE: in questo ambiente ci sono $presenti circolari, e la prova le cancellerebbe." >&2
			echo "  Per proseguire lo stesso: ANCHE_CON_DATI=1 bash bin/dev-prova-installazione.sh $sigla" >&2
			exit 1
		fi
	fi

	echo "  1. installazione"
	installa || { echo "    ✗ l'installazione è fallita"; SBAGLIATI=$((SBAGLIATI + 1)); continue; }
	controlli_dopo_installazione

	echo "  2. seconda installazione sopra la prima (aggiornamento)"
	installa || { echo "    ✗ la seconda installazione è fallita"; SBAGLIATI=$((SBAGLIATI + 1)); continue; }
	controlli_dopo_installazione

	echo "  3. disinstallazione"
	if joomla extension:remove "$(id_pacchetto)" --no-interaction > /dev/null; then
		controlli_dopo_disinstallazione
	else
		echo "    ✗ la disinstallazione è fallita"
		SBAGLIATI=$((SBAGLIATI + 1))
		continue
	fi

	echo "  4. nuova installazione, da zero"
	installa || { echo "    ✗ la nuova installazione è fallita"; SBAGLIATI=$((SBAGLIATI + 1)); continue; }
	controlli_dopo_installazione
	controlli_sui_permessi_iniziali

	echo "  5. aggiornamento dopo che l'amministratore ha cambiato i permessi"
	regole_di_partenza="$(sql "SELECT rules FROM ${PREFISSO}assets WHERE name = 'com_circolari'")"
	# Un permesso dato a un altro gruppo, l'altro tolto del tutto (e' cosi' che Joomla lo
	# scrive quando l'amministratore rimette tutti i gruppi su «Ereditato»).
	sql "UPDATE ${PREFISSO}assets SET rules = '{\"circolari.firme\":{\"5\":1}}' WHERE name = 'com_circolari'"
	installa || { echo "    ✗ l'aggiornamento è fallito"; SBAGLIATI=$((SBAGLIATI + 1)); continue; }
	controlla "il permesso cambiato a mano è rimasto com'era" '{"5":1}' "$(regola_del_permesso circolari.firme)"
	controlla "il permesso tolto a mano non è stato riassegnato" 'NULL' "$(regola_del_permesso circolari.avvisi)"
	sql "UPDATE ${PREFISSO}assets SET rules = '${regole_di_partenza}' WHERE name = 'com_circolari'"
	controlli_sui_permessi_iniziali
done

echo ""

if [ "$SBAGLIATI" -gt 0 ]; then
	echo "▸ Controlli falliti: $SBAGLIATI"
	exit 1
fi

echo "▸ Tutti i controlli sono passati."

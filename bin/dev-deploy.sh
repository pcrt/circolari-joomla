#!/usr/bin/env bash
#
# Costruisce il pacchetto e lo installa nei Joomla di prova, come farebbe chi lo scarica.
#
# USO:  bash bin/dev-deploy.sh j5|j6|entrambi
#
# PERCHE' NON SI COPIANO I FILE
# Copiare le cartelle dentro il sito di prova sarebbe piu' rapido, ma proverebbe un'altra
# cosa: i file ci sarebbero comunque, anche quelli che un manifest ha dimenticato, e lo
# schema del database resterebbe quello di ieri. Qui si passa dall'installatore di Joomla,
# cioe' dalla stessa strada di chi installa: se il pacchetto ha un difetto, si vede qui.
#
# VARIABILI
#   SENZA_BUILD=1   usa il pacchetto gia' presente in dist/ invece di ricostruirlo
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
		echo "Uso: bash bin/dev-deploy.sh j5|j6|entrambi" >&2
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

for sigla in "${ELENCO[@]}"; do
	if [ "$sigla" = "j5" ]; then
		cartella="${CIRCOLARI_J5:-$ACCANTO/circolari-j5}"
	else
		cartella="${CIRCOLARI_J6:-$ACCANTO/circolari-j6}"
	fi

	echo ""
	echo "▸ $(basename "$cartella")"

	[ -f "$cartella/configuration.php" ] || {
		echo "ERRORE: in $cartella non c'è un Joomla installato. Crealo con bash bin/dev-crea-ambiente.sh $sigla" >&2
		exit 1
	}

	# Il pacchetto si appoggia nella cartella tmp del sito (dentro il contenitore e'
	# /var/www/html/tmp) e si toglie subito dopo, anche se l'installazione fallisce.
	copia="$cartella/tmp/$(basename "$PACCHETTO")"
	cp "$PACCHETTO" "$copia"

	esito=0
	(cd "$cartella" && ddev exec php cli/joomla.php extension:install --path="tmp/$(basename "$PACCHETTO")") || esito=$?
	rm -f "$copia"

	[ "$esito" -eq 0 ] || { echo "ERRORE: l'installazione su $(basename "$cartella") non è riuscita." >&2; exit 1; }

	echo "  ✓ installato: https://$(basename "$cartella").ddev.site/administrator/index.php?option=com_circolari"
done

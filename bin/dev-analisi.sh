#!/usr/bin/env bash
#
# Analisi statica del codice con PHPStan, contro il codice di Joomla.
#
# USO:  PHPSTAN=/percorso/phpstan.phar bash bin/dev-analisi.sh 5|6|entrambi
#
# COSA SERVE
# - phpstan.phar: si scarica dalle Release di https://github.com/phpstan/phpstan e si
#   indica con la variabile PHPSTAN. Non sta nel repository.
# - Docker. Il codice di Joomla e' quello dentro l'immagine ufficiale (joomla:5 e
#   joomla:6), che Docker scarica la prima volta: non serve un sito di prova.
#
# COSA CONTROLLA
# Quello che il controllo di sintassi non vede: variabili rimaste senza valore, classi e
# metodi che non esistono, numero degli argomenti. Le regole stanno in phpstan.neon.dist.
# Con «entrambi» il codice viene letto contro Joomla 5.4 e contro Joomla 6: un metodo che
# esiste in una versione sola salta fuori qui. E' lo stesso controllo che fa la CI.
#
# PERCHE' IL CODICE DI JOOMLA SI PRENDE DALL'IMMAGINE
# L'analisi legge migliaia di file di Joomla. Presi da una cartella del computer montata
# nel contenitore passano tutti dalla condivisione dei file di Docker, che su macOS li
# tiene aperti: dopo qualche giro Docker finisce i file che puo' aprire e ogni contenitore
# del computer smette di leggere. Dentro l'immagine quei file stanno gia' nel contenitore.
#
# SENZA DOCKER
# Chi ha PHP e un Joomla scompattato lancia PHPStan direttamente:
#   JOOMLA=/percorso/di/un/joomla php phpstan.phar analyse --memory-limit=2G
#
set -euo pipefail

RADICE="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
QUALE="${1:-}"

case "$QUALE" in
	5)        ELENCO=(5) ;;
	6)        ELENCO=(6) ;;
	entrambi) ELENCO=(5 6) ;;
	*)
		echo "Uso: PHPSTAN=/percorso/phpstan.phar bash bin/dev-analisi.sh 5|6|entrambi" >&2
		exit 2
		;;
esac

[ -n "${PHPSTAN:-}" ] && [ -f "$PHPSTAN" ] || {
	echo "ERRORE: indica phpstan.phar con la variabile PHPSTAN." >&2
	echo "  Si scarica dalle Release di https://github.com/phpstan/phpstan" >&2
	exit 1
}

command -v docker > /dev/null 2>&1 || {
	echo "ERRORE: serve Docker. Senza, vedi «SENZA DOCKER» in testa a questo file." >&2
	exit 1
}

PHPSTAN="$(cd "$(dirname "$PHPSTAN")" && pwd)/$(basename "$PHPSTAN")"
SBAGLIATI=0

for versione in "${ELENCO[@]}"; do
	echo "▸ Analisi contro Joomla $versione (immagine joomla:$versione)…"

	# Nel contenitore entrano solo il repository e phpstan.phar, in sola lettura.
	esito=0
	docker run --rm \
		--entrypoint php \
		--env JOOMLA=/usr/src/joomla \
		--volume "$RADICE:/repo:ro" \
		--volume "$PHPSTAN:/phpstan.phar:ro" \
		--workdir /repo \
		"joomla:$versione" \
		-d memory_limit=2G /phpstan.phar analyse --no-progress || esito=$?

	if [ "$esito" -eq 0 ]; then
		echo "  nessun rilievo"
	elif [ "$esito" -ge 125 ] && [ "$esito" -le 127 ]; then
		# Da 125 a 127 non ha risposto PHPStan ma Docker: il contenitore non e' partito.
		echo "ERRORE: Docker non ha avviato il contenitore (vedi sopra): l'analisi non e' stata fatta." >&2
		exit 1
	else
		SBAGLIATI=$((SBAGLIATI + 1))
	fi
done

if [ "$SBAGLIATI" -gt 0 ]; then
	echo "▸ L'analisi ha trovato qualcosa: vedi sopra."
	exit 1
fi

echo "▸ Analisi a posto."

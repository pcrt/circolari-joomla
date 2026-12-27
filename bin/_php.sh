#!/usr/bin/env bash
#
# Da includere con `source`, non da eseguire: definisce `con_php`.
#
# PERCHE' ESISTE
# Il build ha bisogno di PHP due volte: per controllare la sintassi e per i guardiani. Su un
# computer dove PHP non e' installato (succede: si lavora dentro i contenitori) il build non
# deve fermarsi ne' chiedere di installare qualcosa: usa un contenitore usa e getta.
#
#   con_php php bin/verifica-pacchetto.php …   esegue il comando dove c'e' PHP
#
# Con PHP sul computer il comando gira cosi' com'e'. Senza, gira dentro l'immagine
# ufficiale di PHP, con il repository montato NELLO STESSO PERCORSO: cosi' i percorsi
# assoluti passati come argomento valgono dentro e fuori, e non c'e' niente da tradurre.
#
# Variabili:
#   PHP_IMMAGINE   immagine da usare senza PHP locale (predefinita: php:8.3-cli-alpine,
#                  cioe' il PHP minimo dichiarato dal pacchetto)
#   PHP_MONTA      altri percorsi da rendere leggibili dentro il contenitore, separati da
#                  due punti (li usa il guardiano dei dati per il suo elenco riservato)
#

con_php() {
	if command -v php > /dev/null 2>&1; then
		"$@"
		return
	fi

	command -v docker > /dev/null 2>&1 || {
		echo "ERRORE: servono PHP oppure Docker per costruire il pacchetto." >&2
		return 1
	}

	local radice monta altri percorso
	radice="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
	monta=(-v "$radice:$radice")
	altri=()

	if [ -n "${PHP_MONTA:-}" ]; then
		IFS=':' read -r -a altri <<< "$PHP_MONTA"
	fi

	for percorso in ${altri[@]+"${altri[@]}"}; do
		if [ -e "$percorso" ]; then
			monta+=(-v "$percorso:$percorso:ro")
		fi
	done

	docker run --rm \
		--user "$(id -u):$(id -g)" \
		--workdir "$radice" \
		"${monta[@]}" \
		"${PHP_IMMAGINE:-php:8.3-cli-alpine}" \
		"$@"
}

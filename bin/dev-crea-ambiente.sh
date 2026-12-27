#!/usr/bin/env bash
#
# Crea un Joomla di prova, vuoto e usa e getta, con DDEV.
#
# USO:  bash bin/dev-crea-ambiente.sh j5        -> Joomla 5.4
#       bash bin/dev-crea-ambiente.sh j6        -> Joomla 6
#       bash bin/dev-crea-ambiente.sh entrambi
#
# DOVE FINISCONO
# Accanto a questo repository, mai dentro: ../circolari-j5 e ../circolari-j6.
# Per metterli altrove: CIRCOLARI_J5=/percorso CIRCOLARI_J6=/percorso bash bin/dev-crea-ambiente.sh entrambi
#
# PERCHE' ESISTE
# Il pacchetto si prova installandolo, come farebbe una scuola (vedi bin/dev-deploy.sh).
# Per farlo servono due Joomla puliti, uno per versione, che si possano buttare e rifare in
# cinque minuti. Un ambiente che si puo' rifare con un comando non diventa mai "quello
# buono da non toccare", ed e' li' che nascono le differenze fra chi sviluppa e chi installa.
#
# COSA NON FA
# Non installa il pacchetto (lo fa bin/dev-deploy.sh) e non tocca un ambiente che esiste
# gia': se la cartella c'e' si ferma. Per rifarlo: `ddev delete -Oy` dentro la cartella,
# poi si cancella la cartella.
#
# LA POSTA
# Dentro DDEV la posta di PHP finisce in Mailpit (`ddev launch -m`), non esce su internet.
# Vale anche per gli avvisi delle circolari: da qui non parte nessuna email vera.
#
set -euo pipefail

RADICE="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
ACCANTO="$(dirname "$RADICE")"
QUALE="${1:-}"

# Le versioni di Joomla da scaricare. Sono scritte qui perche' un ambiente di prova deve
# essere ripetibile; quando esce una versione nuova si aggiorna questa riga, oppure si
# passa la variabile: JOOMLA_J6=6.2.3 bash bin/dev-crea-ambiente.sh j6
JOOMLA_J5="${JOOMLA_J5:-5.4.12}"
JOOMLA_J6="${JOOMLA_J6:-6.2.2}"

# Il PHP minimo dichiarato dal pacchetto: si prova li', non sull'ultimo uscito.
PHP_AMBIENTE="${PHP_AMBIENTE:-8.3}"

case "$QUALE" in
	j5)       ELENCO=(j5) ;;
	j6)       ELENCO=(j6) ;;
	entrambi) ELENCO=(j5 j6) ;;
	*)
		echo "Uso: bash bin/dev-crea-ambiente.sh j5|j6|entrambi" >&2
		exit 2
		;;
esac

for comando in ddev docker curl unzip; do
	command -v "$comando" > /dev/null || { echo "ERRORE: manca il comando «${comando}»." >&2; exit 1; }
done

# Una sottorete privata che Docker non sta gia' usando, per la rete dell'ambiente.
sottorete_libera() {
	local usate n
	# Tutte su una riga, separate da spazi: il confronto qui sotto cerca " 10.213.N.".
	usate="$(docker network ls -q | xargs docker network inspect --format '{{range .IPAM.Config}}{{.Subnet}} {{end}}' 2> /dev/null | tr '\n' ' ' || true)"

	for n in $(seq 1 254); do
		case " $usate " in
			*" 10.213.$n."*) continue ;;
		esac
		echo "10.213.$n.0/24"
		return 0
	done

	return 1
}

# Avvia DDEV nella cartella corrente.
#
# Docker assegna alle reti dei progetti un numero limitato di intervalli (una trentina): su
# un computer con molti progetti finiscono, e l'avvio si ferma con «all predefined address
# pools have been fully subnetted». Il rimedio che si trova in giro e' «docker network
# prune», che pero' cancella le reti degli ALTRI progetti. Qui si fa il contrario: si da'
# a questo ambiente una sottorete sua, scritta in un file dentro l'ambiente, e non si
# tocca niente di cio' che esiste.
avvia_ddev() {
	local esito sottorete

	if esito="$(ddev start 2>&1)"; then
		return 0
	fi

	case "$esito" in
		*"address pools have been fully subnetted"*) ;;
		*)
			echo "$esito" >&2
			return 1
			;;
	esac

	sottorete="$(sottorete_libera)" || { echo "ERRORE: nessuna sottorete libera per l'ambiente." >&2; return 1; }
	echo "  Docker ha finito gli intervalli di rete predefiniti: uso la sottorete $sottorete"

	{
		echo "# Scritto da bin/dev-crea-ambiente.sh perche' Docker aveva finito gli intervalli"
		echo "# di rete predefiniti. Vale solo per questo ambiente."
		echo "networks:"
		echo "  default:"
		echo "    ipam:"
		echo "      config:"
		echo "        - subnet: $sottorete"
	} > .ddev/docker-compose.rete.yaml

	ddev start > /dev/null
}

crea() {
	local sigla="$1" versione cartella nome

	if [ "$sigla" = "j5" ]; then
		versione="$JOOMLA_J5"
		cartella="${CIRCOLARI_J5:-$ACCANTO/circolari-j5}"
	else
		versione="$JOOMLA_J6"
		cartella="${CIRCOLARI_J6:-$ACCANTO/circolari-j6}"
	fi

	nome="$(basename "$cartella")"

	echo ""
	echo "▸ $nome: Joomla $versione, PHP $PHP_AMBIENTE"

	# Un ambiente che esiste non si tocca: dentro potrebbe esserci una prova in corso.
	if [ -e "$cartella" ]; then
		echo "ERRORE: $cartella esiste già. Non lo tocco." >&2
		echo "  Per rifarlo: (cd \"$cartella\" && ddev delete -Oy) e poi cancella la cartella." >&2
		return 1
	fi

	case "$cartella" in
		"$RADICE"|"$RADICE"/*)
			echo "ERRORE: l'ambiente non può stare dentro il repository ($cartella)." >&2
			return 1
			;;
	esac

	local zip indirizzo
	zip="$(mktemp -t joomla-pacchetto).zip"
	indirizzo="https://github.com/joomla/joomla-cms/releases/download/$versione/Joomla_$versione-Stable-Full_Package.zip"

	echo "  scarico Joomla ${versione}…"
	curl --fail --silent --show-error --location --output "$zip" "$indirizzo" \
		|| { echo "ERRORE: non riesco a scaricare $indirizzo" >&2; rm -f "$zip"; return 1; }

	mkdir -p "$cartella"
	unzip -q "$zip" -d "$cartella"
	rm -f "$zip"

	[ -f "$cartella/installation/joomla.php" ] \
		|| { echo "ERRORE: il pacchetto scaricato non sembra un Joomla completo." >&2; return 1; }

	# La password dell'amministratore di prova: casuale, scritta in un file dentro
	# l'ambiente e mai a schermo. E' un sito locale, ma una password fissa scritta in uno
	# script pubblico finisce prima o poi su un sito che locale non e'.
	local password
	password="$(LC_ALL=C tr -dc 'A-Za-z0-9' < /dev/urandom | head -c 24 || true)"
	[ "${#password}" -eq 24 ] || { echo "ERRORE: non riesco a generare la password." >&2; return 1; }

	(
		cd "$cartella"

		ddev config \
			--project-name="$nome" \
			--project-type=php \
			--docroot="" \
			--php-version="$PHP_AMBIENTE" \
			--webserver-type=apache-fpm \
			--database=mariadb:10.11 > /dev/null

		echo "  avvio DDEV…"
		avvia_ddev

		echo "  installo Joomla…"
		ddev exec php installation/joomla.php install \
			--no-interaction \
			--site-name="Circolari $sigla (prova)" \
			--admin-user="Amministratore di prova" \
			--admin-username="admin" \
			--admin-password="$password" \
			--admin-email="admin@example.com" \
			--db-type="mysqli" \
			--db-host="db" \
			--db-user="db" \
			--db-pass="db" \
			--db-name="db" \
			--db-prefix="prova_" \
			--db-encryption="0" \
			--public-folder="" > /dev/null

		# Indirizzi leggibili, come su un sito vero: le prove sugli indirizzi delle
		# circolari non valgono niente se l'ambiente li costruisce in un altro modo.
		[ -f .htaccess ] || cp htaccess.txt .htaccess
		ddev exec php cli/joomla.php config:set sef_rewrite=true error_reporting=maximum > /dev/null

		umask 077
		{
			echo "# Accesso all'amministrazione di questo Joomla di prova. Non è un segreto da"
			echo "# custodire: vale solo qui. Non copiarlo in chat, in un repository o in un documento."
			echo "indirizzo=https://$nome.ddev.site/administrator/"
			echo "utente=admin"
			echo "password=$password"
		} > .credenziali-locali
	)

	echo "  ✓ pronto: https://$nome.ddev.site  (accesso: $cartella/.credenziali-locali)"
}

for sigla in "${ELENCO[@]}"; do
	crea "$sigla"
done

echo ""
echo "▸ Fatto. Per installare il pacchetto: bash bin/dev-deploy.sh ${QUALE}"

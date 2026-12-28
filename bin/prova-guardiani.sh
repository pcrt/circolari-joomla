#!/usr/bin/env bash
#
# La prova d'esame dei guardiani del build.
#
# USO:  bash bin/prova-guardiani.sh
#
# PERCHE' ESISTE
# Un controllo che non si accorge di niente e' peggio di un controllo che non c'e': lascia
# credere di essere coperti. Qui si mette alla prova ogni guardiano con il guasto che deve
# riconoscere, e si pretende che il build SI FERMI, e che si fermi per quel motivo.
#
# COME FUNZIONA
# Lavora su copie del repository (in build/prova-guardiani, che git ignora): l'originale
# non viene toccato. Per ogni caso fa una copia, ci mette il guasto e lancia il build della
# copia. Il primo caso e' la copia intatta, che deve passare: senza, un errore nel modo di
# copiare farebbe sembrare bravi tutti i guardiani.
#
# I CASI
#   intatta     nessun guasto: il build deve riuscire
#   sintassi    un file PHP che non si legge
#   cartella    una cartella nuova nel componente che nessun manifest installa
#               (Joomla la ignorerebbe in silenzio: e' il guasto che costa di piu')
#   voce        una cartella dichiarata come file nel manifest del pacchetto (Joomla la
#               installa lo stesso, la vetrina delle estensioni la respinge)
#   versione    un manifest con un numero di versione diverso dagli altri
#   scheda      publiccode.yml rimasto a un'altra versione
#   novita      CHANGELOG.md senza il titolo della versione
#   aggiorna    il server degli aggiornamenti rimasto a un'altra versione
#   impronta    nel server degli aggiornamenti, un'impronta che non e' quella dello zip
#               (Joomla rifiuterebbe l'aggiornamento su ogni sito); il build si ferma
#               quando gli si chiede di pretenderla, come si fa il giorno del rilascio
#   licenza     un file PHP senza l'avviso di licenza
#   lingua      un testo che c'e' in italiano e non in inglese
#   indirizzo   un indirizzo email che non e' fra quelli ammessi
#   prefisso    il nome di una tabella con il prefisso scritto a mano
#
# Lo lancia la CI a ogni modifica. In locale serve dopo aver toccato un guardiano.
#
set -uo pipefail

RADICE="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BANCO="$RADICE/build/prova-guardiani"
SBAGLIATI=0

rm -rf "$BANCO"
mkdir -p "$BANCO"
trap 'rm -rf "$BANCO"; rmdir "$RADICE/build" 2> /dev/null || true' EXIT

# Una copia del repository senza la sua storia e senza i pacchetti gia' costruiti.
copia_del_repository() {
	local destinazione="$1" voce nome
	mkdir -p "$destinazione"

	for voce in "$RADICE"/* "$RADICE"/.[!.]*; do
		[ -e "$voce" ] || continue
		nome="$(basename "$voce")"

		case "$nome" in
			.git | build | dist | node_modules) continue ;;
		esac

		cp -R "$voce" "$destinazione/"
	done
}

# prova <nome> <atteso: riesce|si-ferma> <testo che deve comparire, o vuoto> <guasto> [impronta]
# Il guasto e' una funzione, eseguita dentro la copia. Con «impronta» come quinta parola il
# build pretende che lo zip abbia l'impronta scritta nel file degli aggiornamenti; negli
# altri casi no, qualunque cosa dica l'ambiente di chi lancia la prova.
prova() {
	local nome="$1" atteso="$2" motivo="$3" guasto="$4" pretesa=0
	local copia="$BANCO/$nome" uscita esito=0

	[ "${5:-}" = "impronta" ] && pretesa=1

	copia_del_repository "$copia"
	(cd "$copia" && "$guasto")
	uscita="$(CIRCOLARI_IMPRONTA_OBBLIGATORIA="$pretesa" bash "$copia/bin/build.sh" 2>&1)" || esito=$?

	if [ "$atteso" = "riesce" ]; then
		if [ "$esito" -eq 0 ]; then
			echo "  ✓ $nome: il build riesce"
		else
			echo "  ✗ $nome: il build doveva riuscire e si è fermato:"
			echo "$uscita" | tail -8 | sed 's/^/      /'
			SBAGLIATI=$((SBAGLIATI + 1))
		fi
	elif [ "$esito" -eq 0 ]; then
		echo "  ✗ $nome: il build doveva fermarsi ed è riuscito"
		SBAGLIATI=$((SBAGLIATI + 1))
	elif ! echo "$uscita" | grep -q -e "$motivo"; then
		echo "  ✗ $nome: il build si è fermato, ma non per il motivo atteso («$motivo»):"
		echo "$uscita" | tail -8 | sed 's/^/      /'
		SBAGLIATI=$((SBAGLIATI + 1))
	else
		echo "  ✓ $nome: il build si ferma ($(echo "$uscita" | grep -m1 -e "$motivo" | sed 's/^[[:space:]]*//' | cut -c1-110))"
	fi

	rm -rf "$copia"
}

ADMIN="src/packages/com_circolari/admin"

# Un file PHP in regola, fino alla riga contro l'accesso diretto: serve ai guasti che non
# riguardano la licenza, per non farli fermare prima da quel controllo.
file_in_regola() {
	sed -n "1,/defined('_JEXEC')/p" "$ADMIN/services/provider.php"
}

nessun_guasto() {
	:
}

guasto_sintassi() {
	{ file_in_regola; printf '\nfunction (\n'; } > "$ADMIN/src/Helper/Rotto.php"
}

guasto_cartella() {
	mkdir "$ADMIN/layouts"
	file_in_regola > "$ADMIN/layouts/prova.php"
}

guasto_voce() {
	sed 's:<folder type="module"\(.*\)</folder>:<file type="module"\1</file>:' src/pkg_circolari.xml > manifest.nuovo
	mv manifest.nuovo src/pkg_circolari.xml
}

guasto_versione() {
	local manifest="src/packages/mod_circolari/mod_circolari.xml"
	sed 's:<version>.*</version>:<version>9.9.9</version>:' "$manifest" > manifest.nuovo
	mv manifest.nuovo "$manifest"
}

# La versione si legge dal manifest del pacchetto: scritta qui a mano, questi tre casi
# smetterebbero di provare qualcosa al primo rilascio.
versione_del_pacchetto() {
	sed -n 's:.*<version>\(.*\)</version>.*:\1:p' src/pkg_circolari.xml | head -1
}

guasto_scheda() {
	sed 's/^softwareVersion:.*/softwareVersion: "0.0.1"/' publiccode.yml > scheda.nuova
	mv scheda.nuova publiccode.yml
}

guasto_novita() {
	grep -v "^## $(versione_del_pacchetto)" CHANGELOG.md > novita.nuove
	mv novita.nuove CHANGELOG.md
}

guasto_aggiorna() {
	local file="updateserver/pkg_circolari.xml"
	sed "s:<version>$(versione_del_pacchetto)</version>:<version>0.0.1</version>:" "$file" > aggiorna.nuovo
	mv aggiorna.nuovo "$file"
}

# Un'impronta che non e' quella dello zip, nel blocco della versione che si costruisce (il
# primo). Che un'impronta ci sia gia' o no, il guasto ne lascia una sola, sbagliata. Conta
# i blocchi dalle righe che cominciano con <update>: il commento in testa al file lo nomina.
guasto_impronta() {
	local file="updateserver/pkg_circolari.xml"
	awk '
		/^[[:space:]]*<update>/ { blocco++ }
		blocco == 1 && /<sha256>/ { next }
		{ print }
		blocco == 1 && /<\/downloads>/ { printf "\t\t<sha256>%064d</sha256>\n", 0 }
	' "$file" > aggiorna.nuovo
	mv aggiorna.nuovo "$file"
}

guasto_licenza() {
	printf "<?php\n\ndefined('_JEXEC') or die;\n" > "$ADMIN/src/Helper/SenzaLicenza.php"
}

guasto_lingua() {
	printf '%s="Solo in italiano"\n' COM_CIRCOLARI_CHIAVE_DI_PROVA >> "$ADMIN/language/it-IT/com_circolari.ini"
}

# I due dati finti si compongono a pezzi: scritti interi fermerebbero il guardiano anche
# su questo file.
guasto_indirizzo() {
	mkdir -p docs
	printf 'Per informazioni scrivere a %s@%s\n' segreteria scuola.invalid > docs/appunti-di-prova.md
}

guasto_prefisso() {
	mkdir -p docs
	printf 'SELECT id FROM %s%s\n' abc12_ circolari > docs/appunti-di-prova.md
}

echo "▸ Prova dei guardiani"

prova intatta   riesce   ""                                                    nessun_guasto
prova sintassi  si-ferma "sintassi PHP non valida"                             guasto_sintassi
prova cartella  si-ferma "\[C\] nel pacchetto ma NESSUN manifest lo installa"  guasto_cartella
prova voce      si-ferma "\[B\] il pacchetto dichiara «mod_circolari» con <file>" guasto_voce
prova versione  si-ferma "\[V\] i manifest non hanno la stessa versione"       guasto_versione
prova scheda    si-ferma "\[V\] publiccode.yml non parla della versione"        guasto_scheda
prova novita    si-ferma "\[V\] CHANGELOG.md non parla della versione"          guasto_novita
prova aggiorna  si-ferma "\[V\] updateserver/pkg_circolari.xml non parla"       guasto_aggiorna
prova impronta  si-ferma "\[S\] l'impronta scritta in updateserver"              guasto_impronta impronta
prova licenza   si-ferma "\[L\] manca l'avviso di licenza"                     guasto_licenza
prova lingua    si-ferma "\[I\] COM_CIRCOLARI_CHIAVE_DI_PROVA"                 guasto_lingua
prova indirizzo si-ferma "indirizzo email non ammesso"                         guasto_indirizzo
prova prefisso  si-ferma "prefisso scritto a mano"                             guasto_prefisso

if [ "$SBAGLIATI" -gt 0 ]; then
	echo "▸ $SBAGLIATI casi non sono andati come dovevano: un guardiano non fa il suo lavoro."
	exit 1
fi

echo "▸ I guardiani riconoscono tutti i guasti."

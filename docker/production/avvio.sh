#!/bin/sh
# SPDX-License-Identifier: AGPL-3.0-or-later
# Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
# Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
#
# Le funzioni dell'avvio del container di produzione, lette con `.` da entrypoint.sh.
#
# - Ogni passo ha un nome (Coda 625): va nel diario, storage/logs/avvio.json, e se fallisce nel messaggio.
# - Un passo che fallisce non fa uscire il container (Coda 236): scrive «AVVIO FERMO» nel registro e al posto dei processi
#   parte un nginx che risponde 503 a ogni indirizzo, `/up` compreso. Così il container risulta «unhealthy», il registro resta
#   e si può entrare con `docker exec`. Con KM_DOPO_UN_AVVIO_FERMO=esci esce con errore, come prima.

export KM_RADICE="${KM_RADICE:-/var/www}"
KM_DIARIO="${KM_DIARIO:-$KM_RADICE/docker/production/diario-avvio.php}"
KM_NGINX_FERMO="${KM_NGINX_FERMO:-/etc/nginx/avvio-fermo.conf}"

# Tutto ciò che è PHP gira come www-data: è l'utente che possiede storage/ e bootstrap/cache, e un file scritto da root lì
# dentro sarebbe illeggibile per il processo web.
come_web() {
    runuser -u www-data -- "$@"
}

artisan() {
    come_web php artisan "$@"
}

# Il diario non ferma mai un avvio: se non si scrive, lo dice e si va avanti.
diario() {
    come_web php "$KM_DIARIO" "$@" || echo "Diario dell'avvio non scritto (storage/logs/avvio.json)." >&2
}

# passo "Nome del passo" comando [argomenti…]
#
# Il comando (anche una funzione di più righe) gira in una subshell con `set -e` suo: il primo errore lo ferma. L'uscita scorre
# nel registro del container e intanto si tiene per il diario; il codice passa da un file, perché attraverso la pipe
# arriverebbe quello di `tee`. `set +e` attorno: dentro un `if` o un `||` la shell ignorerebbe `set -e` nel passo.
passo() {
    km_nome=$1
    shift
    echo "Avvio: ${km_nome}."
    diario inizio "$km_nome"
    # Con /tmp non scrivibile (contenitore in sola lettura) la cartella di appoggio va su storage/: senza, `set -e`
    # farebbe uscire l'avvio senza dire niente e senza il 503.
    km_tmp=$(mktemp -d 2>/dev/null || mktemp -d "$KM_RADICE/storage/framework/avvio.XXXXXX" 2>/dev/null) || {
        echo "Non si riesce a creare una cartella temporanea né in /tmp né in storage/framework." >&2
        avvio_fermo "$km_nome" 1
    }

    set +e
    { (set -e; "$@") 2>&1; echo "$?" >"$km_tmp/codice"; } | tee "$km_tmp/uscita"
    set -e

    km_codice=$(cat "$km_tmp/codice" 2>/dev/null || echo 1)
    if [ "$km_codice" = 0 ]; then
        rm -rf "$km_tmp"
        diario fatto "$km_nome"
        return 0
    fi

    tail -n 30 "$km_tmp/uscita" | diario fallito "$km_nome" "$km_codice"
    rm -rf "$km_tmp"
    avvio_fermo "$km_nome" "$km_codice"
}

# avvio_fermo "Nome del passo" codice: non ritorna.
avvio_fermo() {
    printf '\nAVVIO FERMO al passo “%s” (codice %s). Le righe qui sopra dicono perché.\n' "$1" "$2" >&2

    if [ "${KM_DOPO_UN_AVVIO_FERMO:-resta}" = esci ]; then
        echo "KM_DOPO_UN_AVVIO_FERMO=esci: il contenitore esce con errore." >&2
        exit 1
    fi

    echo "Il contenitore resta acceso per farti leggere questo messaggio, e intanto risponde 503 a ogni indirizzo. Corretto il problema, riavvialo; se cambi le variabili d'ambiente, ricrealo." >&2

    # nginx diventa il processo principale: `docker stop` lo ferma.
    exec nginx -c "$KM_NGINX_FERMO"
}

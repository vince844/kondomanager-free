#!/bin/sh
# Primo avvio e ogni avvio dell'immagine di produzione. Gira come root (supervisor deve poter
# lanciare nginx e php-fpm), ma tutto ciò che è artisan gira come www-data: è l'utente che
# possiede storage/ e bootstrap/cache, e un file scritto da root lì dentro sarebbe illeggibile
# per il processo web.
#
# Ordine, e ogni passo è ripetibile:
#   0. la chiave dell'applicazione;
#   1. la struttura di storage/ (un volume montato vuoto la nasconde) e il collegamento pubblico;
#   2. `kondomanager:installa`: attende il database; su un database vuoto installa con le
#      variabili INSTALL_*; su uno già installato non fa nulla;
#   3. `kondomanager:aggiorna`: le migrazioni di un'immagine nuova più i seeder mirati che un
#      aggiornamento richiede (permessi e ruoli, comuni, ATECO, versione registrata), prima di
#      servire una sola richiesta. Senza lock: un'installazione ha un container solo, e un lock
#      rimasto da un processo ucciso terrebbe fermo l'aggiornamento per un'ora senza dirlo;
#   3-bis. la prova del disco dei documenti, se è S3;
#   4. le cache di configurazione, rotte, viste ed eventi — qui, a runtime, e non nel build:
#      in fase di build le variabili non ci sono, e una cache fatta lì congelerebbe i valori
#      vuoti per sempre;
#   5. supervisor, che tiene su nginx, php-fpm, il worker delle code e lo scheduler.
#
# Ogni passo ha un nome e va nel diario dell'avvio (storage/logs/avvio.json). Se un passo
# fallisce il container resta acceso e lo dice: nel registro «AVVIO FERMO al passo …», e un
# nginx che risponde 503 a ogni indirizzo, `/up` compreso (avvio.sh). È meglio di un'istanza che
# risponde 500 al primo clic, e meglio di un container che riparte all'infinito cancellando il
# registro. Variabili solo del container:
#   KM_ATTESA_DATABASE     quanti secondi aspettare il database (600);
#   KM_DOPO_UN_AVVIO_FERMO `esci` per far uscire il container con errore, come prima (di serie resta).
set -eu

# Le funzioni dei passi; nell'immagine stanno qui (Dockerfile).
. "${KM_AVVIO:-/usr/local/lib/kondomanager/avvio.sh}"

cd "$KM_RADICE"

# Il diario sta in storage/logs, che serve già al primo passo.
mkdir -p storage/logs 2>/dev/null || true
chown www-data:www-data storage/logs 2>/dev/null || true
diario nuovo

controlla_chiave() {
    if [ -z "${APP_KEY:-}" ]; then
        echo "APP_KEY manca: senza, sessioni e dati cifrati non sono leggibili. Passala come variabile d'ambiente (php artisan key:generate --show per crearne una)." >&2
        return 1
    fi
}

# 1. Struttura di storage/. `mkdir -p` non tocca ciò che esiste; il chown è sulle cartelle di
#    struttura, non ricorsivo sui documenti: su un archivio grande costerebbe minuti a ogni avvio.
prepara_cartelle() {
    for cartella in storage/app/private storage/app/public storage/framework/cache/data \
                    storage/framework/sessions storage/framework/testing storage/framework/views \
                    storage/logs bootstrap/cache; do
        mkdir -p "$cartella"
    done
    chown www-data:www-data storage storage/app storage/app/private storage/app/public \
        storage/framework storage/framework/cache storage/framework/cache/data \
        storage/framework/sessions storage/framework/testing storage/framework/views \
        storage/logs bootstrap/cache

    # Il collegamento public/storage lo crea il Dockerfile; se public/ è un volume, lo ricrea qui.
    if [ ! -e public/storage ]; then
        artisan storage:link --force
    fi
}

# Una cache lasciata da un avvio precedente non deve guidare l'installazione o le migrazioni
# di questo: si riparte da zero e si ricostruisce in fondo. Solo le cache su file: `cache:clear`
# passa dal database, che a questo punto può non rispondere ancora.
pulisci_cache() {
    artisan config:clear --quiet
    artisan route:clear --quiet
    artisan view:clear --quiet
    artisan event:clear --quiet
}

passo "Chiave dell'applicazione" controlla_chiave
passo "Cartelle" prepara_cartelle
passo "Pulizia delle cache" pulisci_cache

# 2. Installazione (idempotente) — attende il database fino a 600 secondi: il primo avvio di MySQL
#    su un computer lento può superare i due minuti. Un rifiuto di utente, password o database
#    ferma subito (kondomanager:installa).
passo "Database e installazione" artisan kondomanager:installa --attendi="${KM_ATTESA_DATABASE:-600}"

# 3. Allineamento al codice dell'immagine (migrazioni e seeder mirati).
passo "Aggiornamento del database" artisan kondomanager:aggiorna

# 3-bis. Dove stanno i documenti. Con DOCUMENTI_DISK=s3 scrive e cancella un oggetto di prova:
#        un bucket sbagliato ferma l'avvio qui, con il messaggio, invece di perdere il primo
#        documento in silenzio. Senza S3 e senza volume stampa l'avviso e va avanti: è /up a dirlo.
passo "Spazio dei documenti" artisan kondomanager:verifica-persistenza

# 4. Cache di runtime.
passo "Cache" artisan optimize

# 5. Processi. Il diario li scrive subito prima: da qui in poi l'avvio è riuscito.
diario processi "Processi"
exec supervisord -c /etc/supervisor/supervisord.conf

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Impostazioni dell'installazione che arrivano dall'ambiente: chi ospita KondoManager le decide,
 * chi lo usa le subisce. Nascono per l'immagine Docker (dove il codice non si ritocca), ma
 * valgono ovunque ci sia un `.env`.
 *
 * Chi legge queste chiavi lo fa sempre con un ripiego: un `config:cache` fatto prima che questo
 * file esistesse non le contiene (vedi `ChiaviDiConfigurazioneRecentiConRipiegoTest`).
 */

return [

    /*
    |--------------------------------------------------------------------------
    | Tetto al numero di condomini
    |--------------------------------------------------------------------------
    |
    | Quanti condomini può avere questa installazione. Assente, vuoto o 0 = nessun limite (ed è
    | il caso di ogni installazione autonoma). Lo applica `CondominioService` alla creazione di un
    | condominio, dimostrativo compreso; non lo applica l'importatore, che porta dentro un archivio
    | esistente e non lo crea. Chi ospita il servizio lo imposta in base al piano.
    */
    'limite_condomini' => (int) env('LIMITE_CONDOMINI', 0),

    /*
    |--------------------------------------------------------------------------
    | Tetto allo spazio dei documenti
    |--------------------------------------------------------------------------
    |
    | In megabyte. Assente, vuoto o 0 = nessun limite. Si **mostra** (pagina «Questa
    | installazione») e non blocca i caricamenti: chi ospita il servizio misura e avvisa da fuori.
    | L'uso si somma dalla colonna `documenti.file_size`, che dice il vero (roadmap, Coda 55).
    */
    'limite_spazio_mb' => (int) env('LIMITE_SPAZIO_MB', 0),

    /*
    |--------------------------------------------------------------------------
    | Dove vivono i documenti
    |--------------------------------------------------------------------------
    |
    | `DOCUMENTI_DISK`: `local` (predefinito) = i dischi `local` e `public` di sempre, stesse
    | cartelle (`storage/app/private`, `storage/app/public`); `s3` = i dischi `documenti_s3` e
    | `pubblici_s3` di config/filesystems.php, cioè un bucket S3-compatibile con le `AWS_*` e il
    | prefisso `DOCUMENTI_PREFIX`. Cambiare il valore NON sposta i file già caricati.
    |
    | `disco_documenti_richiesto` è il valore scritto nella variabile, com'è; i due dischi sotto
    | sono quelli effettivi. Un valore che non è né `local` né `s3` finisce su `local`, e
    | `kondomanager:verifica-persistenza` lo dice con un avviso (`/up` riporta solo dove stanno i
    | documenti: `esterni`, `su_volume`, `effimeri`): meglio di un file che sparisce.
    */
    'disco_documenti_richiesto' => (string) env('DOCUMENTI_DISK', 'local'),
    'disco_documenti' => env('DOCUMENTI_DISK', 'local') === 's3' ? 'documenti_s3' : 'local',
    'disco_pubblici' => env('DOCUMENTI_DISK', 'local') === 's3' ? 'pubblici_s3' : 'public',

    /*
    |--------------------------------------------------------------------------
    | Dove si gestisce il piano
    |--------------------------------------------------------------------------
    |
    | Un indirizzo, facoltativo. Se c'è, la pagina «Questa installazione» mostra il collegamento
    | «Gestisci il tuo piano» accanto ai limiti; se manca, la pagina non parla di piani. Chi ospita
    | il servizio lo punta alla sua area cliente; chi si autoospita lo lascia vuoto o lo punta
    | dove vuole.
    */
    'gestione_piano_url' => env('GESTIONE_PIANO_URL'),

    /*
    |--------------------------------------------------------------------------
    | I termini del servizio
    |--------------------------------------------------------------------------
    |
    | Un indirizzo, facoltativo. Se c'è, la finestra «Note legali» dice «senza alcuna garanzia, salvo quelle dei termini del servizio» con il
    | collegamento; se manca, dice «senza alcuna garanzia». Chi ospita il servizio lo punta ai suoi termini; chi si autoospita lo lascia vuoto.
    */
    'termini_del_servizio_url' => env('TERMINI_DEL_SERVIZIO_URL'),

    /*
    |--------------------------------------------------------------------------
    | Siamo nell'immagine Docker?
    |--------------------------------------------------------------------------
    |
    | `KM_CONTAINER=1` lo mette il Dockerfile dell'immagine canonica. Cambia una cosa sola: nel
    | container i documenti su disco locale senza un volume sono **effimeri** (spariscono alla
    | ricreazione) e `/up` lo dice rispondendo 503; fuori dal container «non su volume» è la
    | normalità di ogni server. Una variabile, non un'euristica su /.dockerenv.
    */
    'container' => filter_var(env('KM_CONTAINER', false), FILTER_VALIDATE_BOOL),

    /*
    |--------------------------------------------------------------------------
    | La posta la prepara chi gestisce l'installazione?
    |--------------------------------------------------------------------------
    |
    | `POSTA_DELL_INSTALLAZIONE=1` quando la posta normale (avvisi di rata, solleciti, ricevute,
    | comunicazioni) parte da un servizio di invio preparato da chi gestisce l'installazione, con
    | le chiavi nel `.env`. La pagina «Configurazione email» mostra allora la posta dello studio di
    | sola lettura, e il suo salvataggio e la sua prova rispondono 403. La casella PEC dello studio
    | non cambia: la imposta sempre lo studio. Di serie spenta: la pagina è quella di sempre.
    */
    'posta_dell_installazione' => filter_var(env('POSTA_DELL_INSTALLAZIONE', false), FILTER_VALIDATE_BOOL),

    /*
    |--------------------------------------------------------------------------
    | Il pianificatore lo fa girare chi gestisce l'installazione?
    |--------------------------------------------------------------------------
    |
    | `PIANIFICATORE_DELL_INSTALLAZIONE=1` quando il pianificatore gira già per conto di chi gestisce l'installazione (un processo
    | sotto supervisor, un cron del server): la scheda «Automazione cloud» sparisce dalle Impostazioni e lo scheduler esterno non si
    | usa, così i lavori non partono due volte. Il token e l'interruttore già salvati restano nel database: tolta la variabile,
    | tornano come prima. Di serie spenta.
    */
    'pianificatore_dell_installazione' => filter_var(env('PIANIFICATORE_DELL_INSTALLAZIONE', false), FILTER_VALIDATE_BOOL),

    /*
    |--------------------------------------------------------------------------
    | Il solo avviso della versione nuova (immagine Docker)
    |--------------------------------------------------------------------------
    |
    | `CONTROLLO_VERSIONE_NUOVA=true` (l'immagine di produzione lo mette di serie): dove l'aggiornamento automatico è spento, una
    | volta al giorno il programma chiede a kondomanager.com il solo `latest.json` e, se è uscita una versione nuova, lo dice
    | («aggiorna l'immagine»). Non scarica niente e non aggiorna niente; la richiesta non porta dati del programma. Si spegne con
    | `CONTROLLO_VERSIONE_NUOVA=false`. Con `KM_UPDATE_CHANNEL=managed`, cioè dove gli aggiornamenti li fa chi gestisce
    | l'installazione, non gira mai.
    */
    'controllo_versione_nuova' => filter_var(env('CONTROLLO_VERSIONE_NUOVA', false), FILTER_VALIDATE_BOOL)
        && strtolower(trim((string) env('KM_UPDATE_CHANNEL', ''))) !== 'managed',

    /*
    |--------------------------------------------------------------------------
    | Gli aggiornamenti li fa chi gestisce l'installazione
    |--------------------------------------------------------------------------
    |
    | `KM_UPDATE_CHANNEL=managed`: la pagina degli aggiornamenti dice che non c'è niente da fare, invece della procedura manuale.
    */
    'aggiornamenti_dell_installazione' => strtolower(trim((string) env('KM_UPDATE_CHANNEL', ''))) === 'managed',

    /*
    |--------------------------------------------------------------------------
    | Il battito dell'istanza
    |--------------------------------------------------------------------------
    |
    | `KM_SAAS_URL` e `KM_FLEET_TOKEN` le mette nell'ambiente chi ospita l'installazione. Con tutte e due, `kondomanager:battito`
    | manda a quell'indirizzo (solo https) la versione e pochi numeri: code, migrazioni da applicare, unità immobiliari, spazio dei
    | documenti. Nessun nome, indirizzo o dominio. Senza, non parte niente: è il caso di ogni installazione autonoma.
    */
    'battito_url' => env('KM_SAAS_URL'),
    'battito_token' => env('KM_FLEET_TOKEN'),

    /*
    |--------------------------------------------------------------------------
    | È la demo pubblica?
    |--------------------------------------------------------------------------
    |
    | `IS_DEMO=1` sull'istanza della demo pubblica. Si legge **solo qui**: l'immagine lancia `artisan optimize`, la configurazione va in cache, e
    | `env('IS_DEMO')` letto fuori da `config/` varrebbe sempre falso (fino alla 1.12.0-beta.13 la prop `is_demo` delle pagine era falsa anche nella
    | demo). Nella demo la pagina d'errore non mostra il dettaglio né «Avvisa lo studio» (1.12.0-beta.14). Di serie spenta.
    */
    'demo' => filter_var(env('IS_DEMO', false), FILTER_VALIDATE_BOOL),

];

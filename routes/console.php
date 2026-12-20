<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Services\Restore\RestoreMode;
use App\Support\Pianificatore\LavoriRecuperabili;
use App\Support\Pianificatore\RegistroDeiGiri;
use App\Support\Pianificatore\StatoDelPianificatore;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

// ============================================================================
// 0. HEARTBEAT — prova di vita dello scheduler.
// ============================================================================
// Registrato per PRIMO, fuori da ogni if, SENZA withoutOverlapping.
// La sorgente la dice chi lancia `schedule:run` («webhook» dalla rotta di cron-job.org, «richiesta» dal pianificatore alle
// richieste); senza, «system» da riga di comando (il cron, `schedule:work` del contenitore). Lo scrive `StatoDelPianificatore`.
Schedule::call(function () {
    StatoDelPianificatore::battiOra();
})->name('system-heartbeat')->everyMinute();

// ============================================================================
// 1. MANUTENZIONE DATABASE (Garbage Collector)
// ============================================================================
Schedule::call(function () {
    Artisan::call('model:prune');
})->name('system-prune')->daily(); 

// ============================================================================
// 1-bis. CACHE SCADUTA SUL DATABASE (1.11.0-beta.32)
// ============================================================================
// Con CACHE_STORE=database (l'immagine Docker) una riga scaduta sparisce solo quando qualcuno la
// rilegge: quelle che nessuno rilegge restano per sempre. Una pulizia a settimana; la tabella
// c'è in ogni installazione (migrazione di base), quindi gira ovunque e non costa niente dove la
// cache è su file. `expiration` è un timestamp Unix. Le sessioni non hanno bisogno di questo:
// Laravel le pulisce da solo (lotteria di `session.lottery`).
Schedule::call(function () {
    DB::table(config('cache.stores.database.table', 'cache'))
        ->where('expiration', '<', now()->getTimestamp())
        ->delete();
})->name('pulizia-cache-scaduta')->weeklyOn(0, '03:30');

// ============================================================================
// 2. CONTROLLO AGGIORNAMENTI SISTEMA (Notifica Badge)
// ============================================================================
Schedule::call(function () {
    Artisan::call('system:check-updates');
})->name('check-updates')->dailyAt('04:00')->withoutOverlapping(); 

// ============================================================================
// 3. CONTROLLO AGGIORNAMENTI IP CRON-JOB.ORG
// ============================================================================
// Coda 1007 (1.13.0-beta.3): la richiesta a cron-job.org serve solo al webhook del cron esterno, che risponde solo con il cron esterno acceso
// (`CheckExternalCron`) e dove il pianificatore non lo gestisce chi ospita l'installazione. Altrove non parte: è una richiesta verso l'esterno che il
// programma faceva ogni giorno senza motivo. Prima dell'installazione la tabella delle impostazioni non c'è, e la richiesta non parte.
Schedule::call(function () {
    Artisan::call('cronjob:update-ips');
})->name('update-cron-ips')->dailyAt('05:00')->withoutOverlapping()
    ->when(fn () => ! (bool) config('kondomanager.pianificatore_dell_installazione', false)
        && (bool) rescue(fn () => app(\App\Settings\GeneralSettings::class)->external_cron_enabled, false, false));

// ============================================================================
// 4. WORKER PER HOSTING CONDIVISI (Logica "Svuota e Spegni")
// ============================================================================
if (config('app.scheduler_queue_worker')) {
    Schedule::call(function () {
        Artisan::call('queue:work', [
            '--stop-when-empty' => true,
            '--max-time' => 55,
            '--tries' => 3,
            '--backoff' => 10,
        ]);
    })->name('sync-queue-worker')->everyMinute()->withoutOverlapping()
        // Dentro una richiesta (il webhook, il pianificatore alle richieste) la coda la svuota il servizio con il tetto dei 25 secondi e la memoria del
        // processo: questo worker da 55 secondi passerebbe il blocco comune e il tempo della richiesta.
        ->skip(fn () => \App\Support\Pianificatore\StatoDelPianificatore::sorgenteDiQuestoGiro() !== null);
}

// ============================================================================
// 4-bis. PUBBLICAZIONE COMUNICAZIONI PROGRAMMATE (Coda 589)
// ============================================================================
Schedule::call(function () {
    Artisan::call('comunicazioni:pubblica-programmate');
})->name('pubblica-comunicazioni-programmate')->everyMinute();

// ============================================================================
// 4-ter. SIGILLO DEL REGISTRO DELLE MODIFICHE (Coda 679)
// ============================================================================
// Le righe si sigillano dopo il commit che le scrive; una riga rimasta senza posto (un processo interrotto fra il commit e il sigillo) la prende questo
// lavoro. Prima del blocco 5: durante un ripristino non gira.
Schedule::call(function () {
    Artisan::call('kondomanager:sigilla-registro');
})->name('sigilla-registro-modifiche')->everyFiveMinutes()->withoutOverlapping();

// ============================================================================
// 4-quater. CONSERVAZIONE DEL REGISTRO DELLE MODIFICHE (Coda 679, §11)
// ============================================================================
// Una volta al giorno si tolgono le righe più vecchie della durata scelta (di serie 10 anni): un prefisso della catena, mai un buco, saltando i condomini
// con la cancellazione sospesa. Prima del blocco 5: durante un ripristino non gira.
Schedule::call(function () {
    Artisan::call('kondomanager:conserva-registro');
})->name('conserva-registro-modifiche')->dailyAt('03:15')->withoutOverlapping();

// ============================================================================
// 4-quinquies. PROMEMORIA DELLE CONVOCAZIONI DA SPEDIRE (Coda 679)
// ============================================================================
// Ogni mattina alle 8:15 di Roma: a chi ha preparato l'assemblea, due giorni lavorativi prima del giorno limite del compito «Spedire la convocazione entro
// il …» e la mattina di quel giorno, se restano avvisi da spedire. Manda ciò che è dovuto e non è ancora partito: un giorno che il pianificatore non gira,
// parte il giorno dopo. Prima del blocco 5: durante un ripristino non gira.
Schedule::call(function () {
    Artisan::call('assemblee:promemoria-convocazioni');
})->name('promemoria-convocazioni')->dailyAt('08:15')->timezone('Europe/Rome')->withoutOverlapping();

// ============================================================================
// 4-sexies. IL BATTITO DELL'ISTANZA
// ============================================================================
// Ogni cinque minuti il comando del battito: parte solo dove l'ambiente porta le sue due variabili (lo decide il comando, che senza non manda
// niente). Prima del blocco 5: durante un ripristino non gira.
Schedule::call(fn () => Artisan::call('kondomanager:battito'))->name('battito')->everyFiveMinutes()->withoutOverlapping();

// ============================================================================
// 4-septies. IL RECUPERO DEI LAVORI SALTATI (registrato sempre, per ultimo)
// ============================================================================
// Un portatile chiuso alle 04:00 UTC, un contenitore fermo a cavallo di un orario: i lavori a orario saltati di `LavoriRecuperabili::NOMI`
// girano una volta al primo `schedule:run` dopo. Ultimo fra gli eventi: nello stesso giro un lavoro dovuto parte prima e scrive il suo segno,
// così il recupero non lo rifà. Prima del blocco 5: durante un ripristino non gira.
LavoriRecuperabili::agganciaISegni(app(\Illuminate\Console\Scheduling\Schedule::class));
Schedule::call(function () {
    LavoriRecuperabili::recupera(app(\Illuminate\Console\Scheduling\Schedule::class));
})->name('recupero-lavori-saltati')->everyMinute();

// ============================================================================
// 4-octies. IL REGISTRO DEI GIRI (decisione 1053)
// ============================================================================
// La partenza e la fine dei lavori che la scheda «Pianificatore» della dashboard mostra (`RegistroDeiGiri::LAVORI`): una riga per i lavori a orario,
// l'ultimo esito nella cache per quelli di ogni minuto. Dopo la registrazione di tutti, prima del blocco 5.
RegistroDeiGiri::agganciaGliEsiti(app(\Illuminate\Console\Scheduling\Schedule::class));

// ============================================================================
// 5. NIENTE DURANTE UN RIPRISTINO
// ============================================================================
// Mentre un ripristino è in corso il database è a metà import. La modalità ripristino ferma le
// richieste HTTP, compreso il webhook /system/run-scheduler; gli eventi lanciati da riga di comando
// (`schedule:run` del cron, `schedule:work` nell'immagine Docker) li ferma questo blocco, per ogni
// evento registrato sopra, compreso il worker degli hosting condivisi. Il filtro controlla solo un file
// (`RestoreMode`), niente database; il comando `schedule:run` invece, prima dei filtri, legge la cache per
// sapere se il pianificatore è in pausa, e con la cache nel database legge la tabella a metà import (Coda 400).
// Un evento nuovo va scritto PRIMA di questo blocco.
foreach (Schedule::events() as $evento) {
    $evento->skip(fn () => app(RestoreMode::class)->active());
}

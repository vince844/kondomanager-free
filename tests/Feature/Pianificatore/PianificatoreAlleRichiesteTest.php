<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\EmailFerma;
use App\Models\User;
use App\Services\Restore\RestoreMode;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__ . '/PianificatoreScenario.php';
require_once __DIR__ . '/../Gestionale/RicevutaIncassoScenario.php';

uses(RefreshDatabase::class);

/**
 * Il pianificatore alle richieste: con «Pianificatore interno» acceso, dopo la risposta a chi lavora (chi ha il pannello), `schedule:run` al più una volta al
 * minuto e la coda svuotata a ogni richiesta che trova lavori in attesa, sotto il blocco del webhook. Mai per un condòmino, mai con un cron vero vivo, mai
 * nel contenitore né dove il pianificatore lo gestisce chi ospita, mai durante un ripristino. Un errore di un lavoro non tocca la risposta già data.
 *
 * Che cosa NON copre: che con PHP-FPM la risposta parta davvero prima (si prova su ServBay); MAMP e XAMPP.
 */

afterEach(function () {
    app(RestoreMode::class)->exit();
});

/** Una richiesta leggera di chi lavora: l'elenco delle email ferme. */
function parRichiesta($test, ?User $chi = null)
{
    return $test->actingAs($chi ?? amministratoreRicevute())->getJson(route('admin.email-ferme.index'));
}

/** Quante volte è partito il battito (cioè `schedule:run`). */
function parBattiti(): object
{
    $conto = new stdClass();
    $conto->n = 0;
    Event::listen(ScheduledTaskStarting::class, function ($e) use ($conto) {
        if ($e->task->description === 'system-heartbeat') {
            $conto->n++;
        }
    });

    return $conto;
}

test('con «Pianificatore interno» spento una richiesta di chi lavora non tocca la coda', function () {
    psCodaSulDatabase();
    PsLavoroDiProva::dispatch();

    parRichiesta($this)->assertOk();

    expect(DB::table('jobs')->count())->toBe(1)
        ->and(Cache::get('system_cron_heartbeat'))->toBeNull();
});

test('acceso: dopo la risposta la coda è vuota e il battito ha la sorgente «richiesta»', function () {
    psCodaSulDatabase();
    psImpostazioni(['pianificatore_interno' => true]);
    PsLavoroDiProva::dispatch();

    parRichiesta($this)->assertOk();

    expect(DB::table('jobs')->count())->toBe(0)
        ->and(Cache::get('ps_lavori_girati'))->toBe(1)
        ->and(Cache::get('system_cron_source'))->toBe('richiesta')
        ->and(Cache::get('system_cron_heartbeat'))->not->toBeNull();
});

test('una richiesta di un condòmino non fa niente', function () {
    psCodaSulDatabase();
    psImpostazioni(['pianificatore_interno' => true]);
    PsLavoroDiProva::dispatch();

    parRichiesta($this, User::factory()->create(['email_verified_at' => now()]))->assertForbidden();

    expect(DB::table('jobs')->count())->toBe(1);
});

test('due richieste nello stesso minuto fanno un solo «schedule:run»; la coda si svuota a ognuna', function () {
    psCodaSulDatabase();
    psImpostazioni(['pianificatore_interno' => true]);
    $this->travelTo(now()->startOfMinute()->addSeconds(5));
    $battiti = parBattiti();

    parRichiesta($this)->assertOk();
    PsLavoroDiProva::dispatch();
    $this->travel(20)->seconds();
    parRichiesta($this)->assertOk();

    expect($battiti->n)->toBe(1)
        ->and(DB::table('jobs')->count())->toBe(0);

    $this->travel(1)->minutes();
    parRichiesta($this)->assertOk();
    expect($battiti->n)->toBe(2);
});

test('con un cron vero vivo (battito «system» di 2 minuti fa) non fa niente', function () {
    psCodaSulDatabase();
    psImpostazioni(['pianificatore_interno' => true]);
    Cache::put('system_cron_heartbeat', now()->subMinutes(2)->timestamp, now()->addMinutes(10));
    Cache::put('system_cron_source', 'system', now()->addMinutes(10));
    PsLavoroDiProva::dispatch();

    parRichiesta($this)->assertOk();

    expect(DB::table('jobs')->count())->toBe(1);
});

test('con il blocco già preso dal webhook non fa niente', function () {
    psCodaSulDatabase();
    psImpostazioni(['pianificatore_interno' => true]);
    PsLavoroDiProva::dispatch();
    $blocco = Cache::lock('scheduler_running', 50);
    $blocco->get();

    parRichiesta($this)->assertOk();
    $blocco->release();

    expect(DB::table('jobs')->count())->toBe(1);
});

test('nel contenitore, dove il pianificatore lo gestisce chi ospita, e durante un ripristino non fa niente', function (string $caso) {
    psCodaSulDatabase();
    psImpostazioni(['pianificatore_interno' => true]);
    PsLavoroDiProva::dispatch();
    match ($caso) {
        'contenitore' => config(['kondomanager.container' => true]),
        'ospitata' => config(['kondomanager.pianificatore_dell_installazione' => true]),
    };

    parRichiesta($this)->assertOk();

    expect(DB::table('jobs')->count())->toBe(1);
})->with(['contenitore', 'ospitata']);

test('un lavoro che sbaglia non cambia la risposta già data e non arriva a chi guarda', function () {
    psCodaSulDatabase();
    psImpostazioni(['pianificatore_interno' => true]);
    PsLavoroDiProva::dispatch(true);

    parRichiesta($this)->assertOk()->assertJsonStructure(['righe', 'totale']);

    $lavoro = DB::table('jobs')->first();
    // Il worker lo ha provato: è tornato in coda con il suo tentativo contato, o è già fra i falliti.
    expect($lavoro === null ? DB::table('failed_jobs')->count() : (int) $lavoro->attempts)->toBe(1);
});

test('una ricevuta ferma da 4 giorni, passata dal pianificatore alle richieste, si trattiene come dal worker', function () {
    psCodaSulDatabase();
    psImpostazioni(['pianificatore_interno' => true]);
    $s = scenarioRicevutaIncasso();
    $incasso = incassaPerRicevuta($s, $s->anna, [[$s->anna1, 150.00]], '2026-02-01', 150.00);
    $chi = amministratoreRicevute();
    // L'invio stesso, quattro giorni fa, avrebbe svuotato la coda: il pianificatore era ancora spento.
    psImpostazioni(['pianificatore_interno' => false]);
    $this->travel(-4)->days();
    $this->actingAs($chi)->postJson(route('admin.gestionale.ricevute.invia', ['condominio' => $s->condominio->id]),
        ['incassi' => [$incasso->id], 'indirizzi' => ['email'], 'bollo_sopra' => 'assolta', 'modo_bollo' => 'virtuale', 'bollo_sotto' => 'non_dovuta'])->assertOk();
    $this->travelBack();
    psImpostazioni(['pianificatore_interno' => true]);

    parRichiesta($this, $chi)->assertOk();

    expect(DB::table('jobs')->count())->toBe(0)
        ->and(EmailFerma::count())->toBe(1)
        ->and(count(app('mailer')->getSymfonyTransport()->messages()))->toBe(0);
});

/** Un lavoro che scrive chi firma il registro delle modifiche, e chi è in sessione, mentre gira. */
class ParLavoroCheFirma implements \Illuminate\Contracts\Queue\ShouldQueue
{
    use \Illuminate\Foundation\Bus\Dispatchable, \Illuminate\Bus\Queueable;

    public function handle(): void
    {
        $autore = \App\Services\RegistroModifiche\ContestoDelRegistro::autore();
        Cache::put('par_firma', $autore->tipo . '|' . $autore->nome . '|' . (\Illuminate\Support\Facades\Auth::id() ?? 'nessuno'));
    }
}

test('ciò che fanno coda e pianificatore dentro la richiesta di una persona lo firma «Il programma», non chi ha aperto la pagina; la persona resta in sessione', function () {
    psCodaSulDatabase();
    psImpostazioni(['pianificatore_interno' => true]);
    $chi = amministratoreRicevute();
    ParLavoroCheFirma::dispatch();

    parRichiesta($this, $chi)->assertOk();

    expect(Cache::get('par_firma'))->toBe('programma|Il programma|nessuno')
        ->and(\Illuminate\Support\Facades\Auth::id())->toBe($chi->id);
});

test('durante un aggiornamento non finito non lancia «schedule:run» né svuota la coda', function (string $caso) {
    psCodaSulDatabase();
    psImpostazioni(['pianificatore_interno' => true]);
    PsLavoroDiProva::dispatch();
    $battiti = parBattiti();
    if ($caso === 'ponte') {
        $aggiornamento = Mockery::mock(\App\Services\UpdateService::class)->makePartial();
        $aggiornamento->shouldReceive('isUpgradeInProgress')->andReturnTrue();
        app()->instance(\App\Services\UpdateService::class, $aggiornamento);
    } else {
        config(['installer.run_installer' => true, 'app.version' => '9.9.9']);
    }

    // Con la versione indietro l'amministratore va alla pagina dell'aggiornamento: la risposta non conta, conta ciò che succede dopo.
    parRichiesta($this);

    expect($battiti->n)->toBe(0)
        ->and(DB::table('jobs')->count())->toBe(1);
})->with(['ponte', 'versione']);

test('il webhook e una richiesta nello stesso minuto fanno un solo «schedule:run»: il segno del minuto è uno per le due vie', function () {
    psCodaSulDatabase();
    psImpostazioni(['pianificatore_interno' => true]);
    $token = psWebhookAcceso();
    $this->travelTo(now()->startOfMinute()->addSeconds(5));
    $battiti = parBattiti();

    $this->get('/system/run-scheduler?token=' . $token)->assertOk();
    $this->travel(20)->seconds();
    parRichiesta($this)->assertOk();

    expect($battiti->n)->toBe(1);

    // E al contrario: la richiesta prima, il webhook dopo, nello stesso minuto.
    $this->travelTo(now()->addMinute()->startOfMinute()->addSeconds(3));
    parRichiesta($this)->assertOk();
    auth()->logout();
    $this->travel(30)->seconds();
    $this->get('/system/run-scheduler?token=' . $token)->assertOk();

    expect($battiti->n)->toBe(2);
});

test('dubbio 2: con SCHEDULE_QUEUE_WORKER acceso il worker del pianificatore (55 secondi, senza tetto di memoria) non parte dentro una richiesta: lì svuota la coda il servizio con il tetto', function () {
    config(['app.scheduler_queue_worker' => true]);
    require base_path('routes/console.php');
    $worker = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->first(fn ($e) => $e->description === 'sync-queue-worker');

    expect($worker)->not->toBeNull()
        ->and($worker->filtersPass(app()))->toBeTrue()
        ->and(\App\Support\Pianificatore\StatoDelPianificatore::conLaSorgente('richiesta', fn () => $worker->filtersPass(app())))->toBeFalse()
        ->and(\App\Support\Pianificatore\StatoDelPianificatore::conLaSorgente('webhook', fn () => $worker->filtersPass(app())))->toBeFalse();
});

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\EmailFerma;
use App\Services\Restore\RestoreMode;
use App\Services\Sistema\SvuotaLaCoda;
use App\Services\UpdateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

require_once __DIR__ . '/PianificatoreScenario.php';
require_once __DIR__ . '/../Gestionale/RicevutaIncassoScenario.php';

uses(RefreshDatabase::class);

/**
 * Il webhook di cron-job.org svuota anche la coda: dopo `schedule:run`, sotto lo stesso blocco, il servizio che svuota la coda gira a prescindere da
 * `SCHEDULE_QUEUE_WORKER`, con un tetto di tempo. Si rifiuta durante un ripristino, durante un aggiornamento e con una coda che non è sul database.
 * Dove il pianificatore lo gestisce chi ospita l'installazione, la rotta risponde 404 prima di ogni controllo. Il token sbagliato non si scrive per intero.
 *
 * Che cosa NON copre: i 25 secondi misurati su un hosting vero; l'indirizzo di cron-job.org verificato in rete (qui è in cache).
 */

// La suite intera gira in un processo solo, che può superare i tre quarti del suo `memory_limit`: lì il lavoratore si ferma dopo il primo lavoro, per la
// protezione di `SvuotaLaCoda::memoriaDelWorker()`. Qui si prova lo svuotamento, non la memoria: il processo ha margine.
beforeEach(function () {
    $this->limiteDiPrima = ini_get('memory_limit');
    ini_set('memory_limit', '8G');
});

afterEach(function () {
    ini_set('memory_limit', $this->limiteDiPrima);
    app(RestoreMode::class)->exit();
});

test('la chiamata del webhook svuota la coda anche con SCHEDULE_QUEUE_WORKER spento, e il battito dice «webhook»', function () {
    psCodaSulDatabase();
    config(['app.scheduler_queue_worker' => false]);
    $token = psWebhookAcceso();
    PsLavoroDiProva::dispatch();
    PsLavoroDiProva::dispatch();
    expect(DB::table('jobs')->count())->toBe(2);

    $this->get('/system/run-scheduler?token=' . $token)->assertOk()->assertJson(['status' => 'success']);

    expect(DB::table('jobs')->count())->toBe(0)
        ->and(Cache::get('ps_lavori_girati'))->toBe(2)
        ->and(Cache::get('system_cron_source'))->toBe('webhook');
});

test('una ricevuta ferma da 4 giorni, passata dal webhook, si trattiene come dal worker', function () {
    psCodaSulDatabase();
    $token = psWebhookAcceso();
    $s = scenarioRicevutaIncasso();
    $incasso = incassaPerRicevuta($s, $s->anna, [[$s->anna1, 150.00]], '2026-02-01', 150.00);
    $this->travel(-4)->days();
    $this->actingAs(amministratoreRicevute())->postJson(route('admin.gestionale.ricevute.invia', ['condominio' => $s->condominio->id]),
        ['incassi' => [$incasso->id], 'indirizzi' => ['email'], 'bollo_sopra' => 'assolta', 'modo_bollo' => 'virtuale', 'bollo_sotto' => 'non_dovuta'])->assertOk();
    $this->travelBack();
    auth()->logout();

    $this->get('/system/run-scheduler?token=' . $token)->assertOk();

    expect(DB::table('jobs')->count())->toBe(0)
        ->and(EmailFerma::count())->toBe(1)
        ->and(count(app('mailer')->getSymfonyTransport()->messages()))->toBe(0);
});

test('il servizio che svuota la coda trova la coda vuota e torna subito; si rifiuta durante un ripristino, un aggiornamento e con la coda non sul database', function () {
    psCodaSulDatabase();
    $servizio = app(SvuotaLaCoda::class);
    $inizio = microtime(true);
    expect($servizio->svuota()['esito'])->toBe('vuota')
        ->and(microtime(true) - $inizio)->toBeLessThan(1.0);

    PsLavoroDiProva::dispatch();

    app(RestoreMode::class)->enter('r-in-corso', 'it');
    expect($servizio->svuota()['esito'])->toBe('ripristino');
    app(RestoreMode::class)->exit();

    $aggiornamento = Mockery::mock(UpdateService::class);
    $aggiornamento->shouldReceive('isUpgradeInProgress')->andReturnTrue();
    app()->instance(UpdateService::class, $aggiornamento);
    expect(app(SvuotaLaCoda::class)->svuota()['esito'])->toBe('aggiornamento');
    app()->forgetInstance(UpdateService::class);

    config(['queue.default' => 'sync']);
    expect(app(SvuotaLaCoda::class)->svuota()['esito'])->toBe('non_sul_database');

    config(['queue.default' => 'database']);
    expect(DB::table('jobs')->count())->toBe(1)
        ->and(app(SvuotaLaCoda::class)->svuota()['esito'])->toBe('svuotata')
        ->and(DB::table('jobs')->count())->toBe(0);
});

test('il tempo dato al worker resta nel tetto: al più 15 secondi, e mai più di quanto resta dei 25', function () {
    expect(SvuotaLaCoda::secondiPerIlWorker(0.0))->toBe(15)
        ->and(SvuotaLaCoda::secondiPerIlWorker(15.0))->toBe(10)
        ->and(SvuotaLaCoda::secondiPerIlWorker(24.0))->toBe(1)
        ->and(SvuotaLaCoda::secondiPerIlWorker(24.5))->toBe(0)
        ->and(SvuotaLaCoda::secondiPerIlWorker(30.0))->toBe(0);
});

test('dove il pianificatore lo gestisce chi ospita, la rotta risponde 404 anche con un token valido e lo scheduler esterno acceso', function () {
    psCodaSulDatabase();
    $token = psWebhookAcceso();
    PsLavoroDiProva::dispatch();
    config(['kondomanager.pianificatore_dell_installazione' => true]);

    $this->get('/system/run-scheduler?token=' . $token)->assertNotFound();
    $this->get('/system/run-scheduler?token=sbagliato')->assertNotFound();

    expect(DB::table('jobs')->count())->toBe(1);

    config(['kondomanager.pianificatore_dell_installazione' => false]);
    $this->get('/system/run-scheduler?token=' . $token)->assertOk();
});

test('il token sbagliato di chi prova a indovinarlo non si scrive per intero nel registro: solo i primi quattro caratteri', function () {
    psWebhookAcceso();
    Cache::put('cronjob_allowed_ips', ['10.9.9.9'], now()->addDay());
    $tentativi = 'cron_brute_force:127.0.0.1';
    for ($i = 0; $i < 5; $i++) {
        RateLimiter::hit($tentativi, 3600);
    }
    Log::spy();

    $this->get('/system/run-scheduler?token=segretissimo-di-chi-attacca')->assertStatus(401);

    Log::shouldHaveReceived('critical')->withArgs(function ($messaggio, $contesto) {
        $tutto = json_encode($contesto);

        return str_contains($messaggio, 'Brute-Force') && $contesto['wrong_token'] === 'segr…' && ! str_contains($tutto, 'segretissimo');
    })->once();
});

test('a metà di un aggiornamento (file nuovi, database non migrato) il webhook non fa partire niente: la ricevuta di 20 giorni resta in coda', function () {
    psCodaSulDatabase();
    $token = psWebhookAcceso();
    $s = scenarioRicevutaIncasso();
    $incasso = incassaPerRicevuta($s, $s->anna, [[$s->anna1, 150.00]], '2026-02-01', 150.00);
    $this->travel(-20)->days();
    $this->actingAs(amministratoreRicevute())->postJson(route('admin.gestionale.ricevute.invia', ['condominio' => $s->condominio->id]),
        ['incassi' => [$incasso->id], 'indirizzi' => ['email'], 'bollo_sopra' => 'assolta', 'modo_bollo' => 'virtuale', 'bollo_sotto' => 'non_dovuta'])->assertOk();
    $this->travelBack();
    auth()->logout();
    // I file della beta.16 con il database di prima: la tabella del fermo non c'è ancora.
    \Illuminate\Support\Facades\Schema::drop('email_ferme');

    $this->get('/system/run-scheduler?token=' . $token)->assertOk();

    expect(count(app('mailer')->getSymfonyTransport()->messages()))->toBe(0)
        ->and(DB::table('jobs')->count())->toBe(1)
        ->and(DB::table('failed_jobs')->count())->toBe(0)
        ->and(\App\Models\Gestionale\RegistroInvio::sole()->stato)->toBe('in_coda');
});

test('con l\'aggiornamento automatico e la versione del database più vecchia dei file, il servizio che svuota la coda si rifiuta', function () {
    psCodaSulDatabase();
    PsLavoroDiProva::dispatch();
    config(['installer.run_installer' => true, 'app.version' => '9.9.9']);

    expect(app(SvuotaLaCoda::class)->svuota()['esito'])->toBe('aggiornamento')
        ->and(DB::table('jobs')->count())->toBe(1);

    // Senza l'aggiornamento automatico (chi installa da git e migra a mano) la versione non conta.
    config(['installer.run_installer' => false]);
    \App\Support\Pianificatore\AggiornamentoNonFinito::dimentica();
    expect(app(SvuotaLaCoda::class)->svuota()['esito'])->toBe('svuotata');
});

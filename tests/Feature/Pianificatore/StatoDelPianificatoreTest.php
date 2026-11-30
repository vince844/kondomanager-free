<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Support\Comunicazioni\PubblicazioneProgrammata;
use App\Support\Pianificatore\StatoDelPianificatore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/PianificatoreScenario.php';
require_once __DIR__ . '/../Gestionale/RicevutaIncassoScenario.php';

uses(RefreshDatabase::class);

/**
 * Un solo lettore dello stato del pianificatore: vivo se il battito ha meno di 10 minuti; arretrato se il lavoro più vecchio non preso ha più di 15 minuti.
 * Lo leggono la pagina «Automazione cloud», le comunicazioni programmate e la dashboard. Con «Pianificatore interno» acceso e nessun battito non è «fermo»:
 * gira a questa stessa richiesta.
 */

function sdpBattito(int $minutiFa, string $sorgente = 'system'): void
{
    Cache::put('system_cron_heartbeat', now()->subMinutes($minutiFa)->timestamp, now()->addMinutes(10));
    Cache::put('system_cron_source', $sorgente, now()->addMinutes(10));
}

test('vivo con un battito di 5 minuti, fermo con uno di 11 o senza; una sola misura anche per le comunicazioni programmate', function () {
    expect(StatoDelPianificatore::vivo())->toBeFalse()
        ->and(StatoDelPianificatore::fermo())->toBeTrue()
        ->and(PubblicazioneProgrammata::pianificatoreAttivo())->toBeFalse();

    sdpBattito(5);
    expect(StatoDelPianificatore::vivo())->toBeTrue()
        ->and(StatoDelPianificatore::fermo())->toBeFalse()
        ->and(PubblicazioneProgrammata::pianificatoreAttivo())->toBeTrue()
        ->and(StatoDelPianificatore::sorgente())->toBe('system');

    sdpBattito(11);
    expect(StatoDelPianificatore::vivo())->toBeFalse()
        ->and(PubblicazioneProgrammata::pianificatoreAttivo())->toBeFalse();
});

test('con «Pianificatore interno» acceso e nessun battito non è fermo', function () {
    psImpostazioni(['pianificatore_interno' => true]);

    expect(StatoDelPianificatore::vivo())->toBeFalse()
        ->and(StatoDelPianificatore::fermo())->toBeFalse();
});

test('arretrato se il lavoro più vecchio non preso ha più di 15 minuti; con 14 no; uno preso dal worker non conta', function () {
    psCodaSulDatabase();
    expect(StatoDelPianificatore::arretrato())->toBeFalse();

    $this->travel(-14)->minutes();
    PsLavoroDiProva::dispatch();
    $this->travelBack();
    expect(StatoDelPianificatore::arretrato())->toBeFalse()
        ->and(StatoDelPianificatore::lavoriInAttesa())->toBe(1);

    $this->travel(-16)->minutes();
    PsLavoroDiProva::dispatch();
    $this->travelBack();
    expect(StatoDelPianificatore::arretrato())->toBeTrue()
        ->and(StatoDelPianificatore::lavoriInAttesa())->toBe(2);

    DB::table('jobs')->update(['reserved_at' => now()->timestamp]);
    expect(StatoDelPianificatore::arretrato())->toBeFalse()
        ->and(StatoDelPianificatore::lavoriInAttesa())->toBe(0);
});

test('la sorgente si passa: chi lancia «schedule:run» dentro una richiesta dice «richiesta», non «webhook»', function () {
    StatoDelPianificatore::conLaSorgente('richiesta', fn () => \Illuminate\Support\Facades\Artisan::call('schedule:run'));

    expect(Cache::get('system_cron_source'))->toBe('richiesta')
        ->and(StatoDelPianificatore::sorgenteDiQuestoGiro())->toBeNull();

    \Illuminate\Support\Facades\Artisan::call('schedule:run');
    expect(Cache::get('system_cron_source'))->toBe('system');
});

test('la pagina «Automazione cloud» riceve lo stato dal lettore unico, con un battito; dove il pianificatore lo gestisce chi ospita risponde 404', function () {
    sdpBattito(5, 'webhook');
    $admin = amministratoreRicevute();
    $admin->givePermissionTo(\Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'Gestisci impostazioni generali', 'guard_name' => 'web']));

    $pagina = $this->actingAs($admin)->get(route('impostazioni.cron'));
    $pagina->assertOk();
    $stato = $pagina->viewData('page')['props']['stato'];
    expect($stato['vivo'])->toBeTrue()
        ->and($stato['sorgente'])->toBe('webhook')
        ->and($stato)->toHaveKeys(['battito', 'arretrato', 'lavori_in_attesa', 'lavoro_piu_vecchio', 'email_ferme', 'minuti_per_vivo']);

    config(['kondomanager.pianificatore_dell_installazione' => true]);
    $this->actingAs($admin)->get(route('impostazioni.cron'))->assertNotFound();
    $this->actingAs($admin)->post(route('impostazioni.cron.update'), ['enabled' => true])->assertNotFound();
    $this->actingAs($admin)->post(route('impostazioni.cron.regenerate'))->assertNotFound();
});

test('«Email ferme dal …» di «Automazione cloud» è il giorno in cui l\'email è stata mandata, come il compito e la finestra; non quello del fermo', function () {
    \App\Models\EmailFerma::create(['classe' => \App\Notifications\Gestionale\RicevutaIncassoNotification::class, 'connessione' => 'database', 'coda' => 'default',
        'payload' => '{}', 'accodata_il' => '2026-11-30 09:30:00', 'ferma_dal' => '2026-12-07 08:15:00', 'argomento' => 'Ricevuta']);

    expect(StatoDelPianificatore::emailFermeDal()?->format('Y-m-d'))->toBe('2026-11-30');
});

test('spento il pianificatore interno, il suo ultimo giro non lo tiene vivo; un giro di un cron vero sì', function () {
    psImpostazioni(['pianificatore_interno' => true]);
    StatoDelPianificatore::conLaSorgente('richiesta', fn () => StatoDelPianificatore::battiOra());
    expect(StatoDelPianificatore::vivo())->toBeTrue()
        ->and(StatoDelPianificatore::sorgente())->toBe('richiesta');

    // Spento: nessuno rifarà quel giro. L'ora dell'ultimo giro resta, per dire da quando.
    psImpostazioni(['pianificatore_interno' => false]);
    expect(StatoDelPianificatore::vivo())->toBeFalse()
        ->and(StatoDelPianificatore::fermo())->toBeTrue()
        ->and(StatoDelPianificatore::battito())->toBeNull()
        ->and(StatoDelPianificatore::sorgente())->toBeNull()
        ->and(StatoDelPianificatore::ultimoBattito())->not->toBeNull()
        ->and(PubblicazioneProgrammata::pianificatoreAttivo())->toBeFalse();

    // Con un cron vero lento sotto il pianificatore interno: l'ultimo giro scritto è «richiesta», ma il cron c'è e resta.
    psImpostazioni(['pianificatore_interno' => true]);
    StatoDelPianificatore::conLaSorgente('system', fn () => StatoDelPianificatore::battiOra());
    $this->travel(3)->minutes();
    StatoDelPianificatore::conLaSorgente('richiesta', fn () => StatoDelPianificatore::battiOra());
    psImpostazioni(['pianificatore_interno' => false]);
    expect(StatoDelPianificatore::vivo())->toBeTrue()
        ->and(StatoDelPianificatore::sorgente())->toBe('system');
});


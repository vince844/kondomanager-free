<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # L'avviso del pianificatore fermo in cima alla dashboard del pannello
 *
 * La dashboard porta `pianificatore`: `null` quando tutto gira, altrimenti che cosa non va («fermo»: nessun battito da 10 minuti e il
 * «Pianificatore interno» spento; «arretrato»: un lavoro aspetta da più di 15 minuti), da quando, e il rimedio secondo l'installazione. Il
 * rimedio con il pulsante solo a chi gestisce le impostazioni generali; gli altri leggono «Avvisa l'amministratore dello studio».
 *
 * La pagina: `resources/js/components/dashboard/AvvisoPianificatore.test.ts`. Il lettore: `tests/Feature/Pianificatore/StatoDelPianificatoreTest.php`.
 */

use App\Enums\Role;
use App\Models\User;
use App\Support\Pianificatore\StatoDelPianificatore;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Cache;

require_once __DIR__ . '/../Pianificatore/PianificatoreScenario.php';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    psCodaSulDatabase();
});

function adpUtente(string $ruolo = Role::AMMINISTRATORE->value): User
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->assignRole($ruolo);

    return $user->fresh();
}

function adpAvviso(?User $user = null): ?array
{
    return test()->actingAs($user ?? adpUtente())->get(route('admin.dashboard'))->assertOk()->viewData('page')['props']['pianificatore'] ?? null;
}

function adpBattito(int $minutiFa, string $sorgente = 'system'): void
{
    test()->travel(-$minutiFa)->minutes();
    StatoDelPianificatore::conLaSorgente($sorgente, fn () => StatoDelPianificatore::battiOra());
    test()->travelBack();
}

test('senza battito e con il pianificatore interno spento la dashboard dice «fermo», con il rimedio «Accendi il pianificatore interno»', function () {
    $avviso = adpAvviso();

    expect($avviso)->not->toBeNull()
        ->and($avviso['tipo'])->toBe('fermo')
        ->and($avviso['dal'])->toBeNull()
        ->and($avviso['rimedio'])->toBe('accendi_interno')
        ->and($avviso['puo_cambiare'])->toBeTrue()
        ->and($avviso['link'])->toContain('impostazioni/generali');
});

test('con un battito di 5 minuti nessun avviso; con uno di tre giorni fa «fermo» con la data dell\'ultimo giro', function () {
    adpBattito(5);
    expect(adpAvviso())->toBeNull();

    Cache::flush();
    adpBattito(3 * 24 * 60);
    $avviso = adpAvviso();

    expect($avviso['tipo'])->toBe('fermo')
        ->and($avviso['dal'])->not->toBeNull()
        ->and(abs(now()->subDays(3)->diffInMinutes(\Illuminate\Support\Carbon::parse($avviso['dal']))))->toBeLessThan(2);
});

test('con il pianificatore interno acceso e nessun battito nessun avviso: gira a questa stessa richiesta', function () {
    psImpostazioni(['pianificatore_interno' => true]);

    expect(adpAvviso())->toBeNull();
});

test('con cron-job.org acceso il rimedio è «Apri Automazione cloud»', function () {
    psWebhookAcceso();

    $avviso = adpAvviso();
    expect($avviso['rimedio'])->toBe('automazione_cloud')
        ->and($avviso['link'])->toContain('impostazioni/cron');
});

test('dove il pianificatore lo gestisce chi ospita il rimedio è avvisare chi gestisce l\'installazione, senza collegamento', function () {
    config(['kondomanager.pianificatore_dell_installazione' => true]);

    $avviso = adpAvviso();
    expect($avviso['rimedio'])->toBe('chi_gestisce')
        ->and($avviso['link'])->toBeNull();
});

test('un cron vivo con un lavoro in attesa da più di 15 minuti: «arretrato», con il rimedio della seconda riga e il comando', function () {
    adpBattito(1);
    $this->travel(-20)->minutes();
    PsLavoroDiProva::dispatch();
    PsLavoroDiProva::dispatch();
    $this->travelBack();

    $avviso = adpAvviso();
    expect($avviso['tipo'])->toBe('arretrato')
        ->and($avviso['lavori_in_attesa'])->toBe(2)
        ->and($avviso['rimedio'])->toBe('seconda_riga')
        ->and($avviso['comando'])->toContain('queue:work --stop-when-empty')
        ->and($avviso['comando'])->toContain(base_path('artisan'));
});

test('un lavoro in attesa da 14 minuti non fa avviso', function () {
    adpBattito(1);
    $this->travel(-14)->minutes();
    PsLavoroDiProva::dispatch();
    $this->travelBack();

    expect(adpAvviso())->toBeNull();
});

test('il collaboratore vede lo stesso avviso, senza collegamento né comando: avvisa l\'amministratore dello studio', function () {
    adpBattito(1);
    $this->travel(-20)->minutes();
    PsLavoroDiProva::dispatch();
    $this->travelBack();

    $avviso = adpAvviso(adpUtente(Role::COLLABORATORE->value));
    expect($avviso['tipo'])->toBe('arretrato')
        ->and($avviso['puo_cambiare'])->toBeFalse()
        ->and($avviso['link'])->toBeNull()
        ->and($avviso['comando'])->toBeNull();
});

test('nel contenitore il rimedio è il contenitore, senza collegamento', function () {
    config(['kondomanager.container' => true]);

    $avviso = adpAvviso();
    expect($avviso['rimedio'])->toBe('contenitore')
        ->and($avviso['link'])->toBeNull();
});

test('con il pianificatore interno che gira alle richieste e un lavoro in attesa da 20 minuti il rimedio non è cron-job.org: partono alle prossime pagine', function () {
    psImpostazioni(['pianificatore_interno' => true]);
    adpBattito(1, 'richiesta');
    $this->travel(-20)->minutes();
    PsLavoroDiProva::dispatch();
    $this->travelBack();

    $avviso = adpAvviso();
    expect($avviso['tipo'])->toBe('arretrato')
        ->and($avviso['rimedio'])->toBe('alle_richieste')
        ->and($avviso['link'])->toBeNull();
});

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * `PIANIFICATORE_DELL_INSTALLAZIONE`: il pianificatore lo fa girare chi gestisce l'installazione.
 *
 * Chi usa il programma non deve poter accendere uno scheduler esterno sopra a quello che già gira (i lavori partirebbero due volte): la scheda
 * «Automazione cloud» sparisce dalle Impostazioni, la mappa delle funzioni lo dice, e lo scheduler esterno salvato prima non risulta più in uso.
 * Ciò che c'è nel database resta: tolta la variabile, torna come prima.
 *
 * ## Cosa questo file NON copre
 *
 * Il 404 della pagina delle impostazioni del cron e della rotta `/system/run-scheduler`: stanno nel controller e nel middleware del cron.
 */

use App\Enums\Role as RoleEnum;
use App\Http\Controllers\Impostazioni\ImpostazioniController;
use App\Models\User;
use App\Settings\GeneralSettings;
use App\Support\FunzioniInstallazione;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

/** `config/kondomanager.php` riletto con queste variabili d'ambiente (`null` = assente). */
function pdiConfigurazioneCon(array $ambiente): array
{
    $prima = [];
    foreach ($ambiente as $chiave => $valore) {
        $prima[$chiave] = [$_ENV[$chiave] ?? null, $_SERVER[$chiave] ?? null];
        if ($valore === null) {
            unset($_ENV[$chiave], $_SERVER[$chiave]);
        } else {
            $_ENV[$chiave] = $_SERVER[$chiave] = $valore;
        }
    }

    try {
        return require config_path('kondomanager.php');
    } finally {
        foreach ($prima as $chiave => [$env, $server]) {
            unset($_ENV[$chiave], $_SERVER[$chiave]);
            if ($env !== null) {
                $_ENV[$chiave] = $env;
            }
            if ($server !== null) {
                $_SERVER[$chiave] = $server;
            }
        }
    }
}

function pdiAmministratore(): User
{
    $utente = User::factory()->create(['email_verified_at' => now()]);
    $utente->assignRole(RoleEnum::AMMINISTRATORE->value);

    return $utente->fresh();
}

function pdiSchedulerEsternoSalvato(): void
{
    $impostazioni = app(GeneralSettings::class);
    $impostazioni->external_cron_enabled = true;
    $impostazioni->external_cron_token = 'un-token-salvato-prima';
    $impostazioni->save();
}

it('di serie è spento, e lo accende solo la variabile', function () {
    expect(pdiConfigurazioneCon(['PIANIFICATORE_DELL_INSTALLAZIONE' => null])['pianificatore_dell_installazione'])->toBeFalse()
        ->and(pdiConfigurazioneCon(['PIANIFICATORE_DELL_INSTALLAZIONE' => '1'])['pianificatore_dell_installazione'])->toBeTrue()
        ->and(pdiConfigurazioneCon(['PIANIFICATORE_DELL_INSTALLAZIONE' => 'true'])['pianificatore_dell_installazione'])->toBeTrue()
        ->and(pdiConfigurazioneCon(['PIANIFICATORE_DELL_INSTALLAZIONE' => '0'])['pianificatore_dell_installazione'])->toBeFalse();
});

it('con il pianificatore dell\'installazione la scheda del cron non c\'è, e le altre restano', function () {
    config(['kondomanager.pianificatore_dell_installazione' => true]);
    $admin = pdiAmministratore();

    expect(ImpostazioniController::schedeDi($admin))
        ->not->toContain('cron')
        ->toBe(array_values(array_diff(array_keys(ImpostazioniController::SCHEDE), ['cron'])));

    $this->actingAs($admin)->get(route('impostazioni'))->assertOk();
    expect($this->actingAs($admin)->get(route('impostazioni'))->viewData('page')['props']['schede'])->not->toContain('cron');
});

it('chi ha la sola scheda del cron e le impostazioni generali continua ad aprire le altre', function () {
    config(['kondomanager.pianificatore_dell_installazione' => true]);

    expect(ImpostazioniController::schedeDi(pdiAmministratore()))->toContain('generali', 'posta', 'installazione');
});

it('la mappa delle funzioni lo dice, e lo scheduler esterno salvato prima non risulta in uso ma resta nel database', function () {
    pdiSchedulerEsternoSalvato();
    config(['kondomanager.pianificatore_dell_installazione' => true]);

    expect(FunzioniInstallazione::mappa())
        ->toHaveKey('pianificatore_dell_installazione', true)
        ->toHaveKey('pianificatore_esterno', false)
        ->and(FunzioniInstallazione::pianificatoreDellInstallazione())->toBeTrue()
        ->and(app(GeneralSettings::class)->refresh()->external_cron_enabled)->toBeTrue();
});

it('senza la variabile tutto resta come prima', function () {
    pdiSchedulerEsternoSalvato();
    config(['kondomanager.pianificatore_dell_installazione' => false]);

    expect(ImpostazioniController::schedeDi(pdiAmministratore()))->toContain('cron')
        ->and(FunzioniInstallazione::mappa())
        ->toHaveKey('pianificatore_dell_installazione', false)
        ->toHaveKey('pianificatore_esterno', true);
});

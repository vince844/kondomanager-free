<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Dove gli aggiornamenti li fa chi gestisce l'installazione (`KM_UPDATE_CHANNEL=managed`), la pagina degli aggiornamenti non mostra la procedura
 * manuale: dice che non c'è niente da fare. Gli altri casi della pagina: `AvvisoDellaVersioneNuovaTest.php`.
 */

use App\Enums\Role as RoleEnum;
use App\Models\User;
use App\Settings\GeneralSettings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Cache::flush();
    Http::fake();
    // La cartella del progetto nei test è un clone di git: il segno si indica altrove, e ogni prova decide se c'è.
    config(['installer.run_installer' => false, 'kondomanager.controllo_versione_nuova' => false, 'installer.segno_dei_sorgenti' => '/percorso/che/non/esiste/.git']);
});

function adiAmministratore(): User
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->assignRole(RoleEnum::AMMINISTRATORE->value);

    return $user->fresh();
}

it('con gli aggiornamenti di chi gestisce l\'installazione la pagina lo dice, senza la procedura manuale', function () {
    config(['kondomanager.aggiornamenti_dell_installazione' => true]);

    $this->actingAs(adiAmministratore())->get(route('system.upgrade.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $p) => $p
            ->component('system/upgrade/Disabled', false)
            ->where('reason', 'gestita')
            ->where('message', 'Gli aggiornamenti li fa chi gestisce l\'installazione. Non devi fare niente.'));

    Http::assertNothingSent();
});

it('senza la variabile l\'installazione manuale resta quella di sempre', function () {
    $this->actingAs(adiAmministratore())->get(route('system.upgrade.index'))
        ->assertInertia(fn (Assert $p) => $p->where('reason', 'manual_installation'));
});

it('la chiave si legge da KM_UPDATE_CHANNEL=managed, maiuscole e spazi compresi', function () {
    $prima = getenv('KM_UPDATE_CHANNEL');
    putenv('KM_UPDATE_CHANNEL= Managed ');
    $_ENV['KM_UPDATE_CHANNEL'] = $_SERVER['KM_UPDATE_CHANNEL'] = ' Managed ';
    try {
        $config = require base_path('config/kondomanager.php');
    } finally {
        $prima === false ? putenv('KM_UPDATE_CHANNEL') : putenv('KM_UPDATE_CHANNEL='.$prima);
        unset($_ENV['KM_UPDATE_CHANNEL'], $_SERVER['KM_UPDATE_CHANNEL']);
    }

    expect($config['aggiornamenti_dell_installazione'])->toBeTrue();
});

it('Coda 760 (7) — una copia dei sorgenti presa con git si aggiorna dal terminale, non con il file di setup', function () {
    // La cartella `.git` in un clone, o il file `.git` di un worktree.
    config(['installer.segno_dei_sorgenti' => base_path('composer.json')]);

    $this->actingAs(adiAmministratore())->get(route('system.upgrade.index'))
        ->assertInertia(fn (Assert $p) => $p->where('reason', 'sorgenti'));
});

it('Coda 760 (7) — il segno dei sorgenti è `.git` nella cartella del programma', function () {
    expect((require base_path('config/installer.php'))['segno_dei_sorgenti'])->toBe(base_path('.git'));
});

it('Coda 760 (7) — chi gestisce l\'installazione e l\'immagine vengono prima della copia dei sorgenti', function (array $impostazioni, string $motivo) {
    config(['installer.segno_dei_sorgenti' => base_path('composer.json')] + $impostazioni);

    $this->actingAs(adiAmministratore())->get(route('system.upgrade.index'))
        ->assertInertia(fn (Assert $p) => $p->where('reason', $motivo));
})->with([
    'gestita' => [['kondomanager.aggiornamenti_dell_installazione' => true], 'gestita'],
    'immagine' => [['kondomanager.controllo_versione_nuova' => true], 'immagine'],
]);

it('Coda 98 (3) — le novità nella lingua dell\'installazione; allo spagnolo, che non le ha, quelle in inglese', function (string $lingua, string $file) {
    // Una versione che ha le novità in italiano, inglese e portoghese, ma non in spagnolo.
    config(['app.version' => '1.12.0-beta.15']);
    DB::table('settings')->where('group', 'general')->where('name', 'language')->update(['payload' => json_encode($lingua)]);
    app()->forgetInstance(GeneralSettings::class);
    $attese = json_decode(file_get_contents(resource_path("data/changelogs/{$file}/1.12.0-beta.15.json")), true)['features'];

    $this->actingAs(adiAmministratore())->get(route('system.upgrade.changelog'))
        ->assertInertia(fn (Assert $p) => $p->where('log.features', $attese));
})->with([
    'spagnolo' => ['es', 'en'],
    'portoghese' => ['pt', 'pt'],
    'italiano' => ['it', 'it'],
]);

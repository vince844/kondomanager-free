<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le tre impostazioni nuove della 1.13.0-beta.5 (decisioni 966 e 1341) durante un aggiornamento dalla beta.4:
 *
 * - `print.studio_recapiti_pubblici` (`database/settings/2026_12_16_100000_…`), `general.logo_online_path` e `general.icona_online_path`
 *   (`database/settings/2026_12_16_100100_…`), una guardia per impostazione.
 * - **Prima delle migrazioni** le righe non ci sono: le proprietà hanno un valore di serie (null, spento), quindi leggere le impostazioni non solleva
 *   `MissingSettings`, e le pagine che si aprono durante l'aggiornamento (pagina iniziale, accesso, conferma dell'aggiornamento, impostazioni) rispondono.
 * - **Rifatte** (un aggiornamento ripreso dopo un'interruzione) non riscrivono un valore già scritto; se le righe mancano le mettono, vuote o spente.
 * - **Il backup**: il logo e l'icona stanno sul disco dei file pubblici, in `storage/app/public`, che il backup comprende (`storage/app`).
 */

use App\Enums\Role;
use App\Models\User;
use App\Settings\GeneralSettings;
use App\Settings\PrintSettings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
});

/** Le tre righe delle impostazioni nuove. */
function lomRighe()
{
    return DB::table('settings')->where(fn ($q) => $q
        ->where(fn ($r) => $r->where('group', 'general')->whereIn('name', ['logo_online_path', 'icona_online_path']))
        ->orWhere(fn ($r) => $r->where('group', 'print')->where('name', 'studio_recapiti_pubblici')));
}

/** Come un'installazione della beta.4 con i file nuovi: le tre righe non ci sono, e le impostazioni si rileggono. */
function lomComeLaBeta4(): void
{
    lomRighe()->delete();
    app()->forgetInstance(GeneralSettings::class);
    app()->forgetInstance(PrintSettings::class);
    app()->forgetScopedInstances();
}

function lomMigrazione(string $nome)
{
    return require database_path("settings/{$nome}.php");
}

it('prima delle migrazioni le impostazioni si leggono con il loro valore di serie, senza MissingSettings', function () {
    lomComeLaBeta4();
    expect(lomRighe()->count())->toBe(0);

    $generali = app(GeneralSettings::class);
    $stampe = app(PrintSettings::class);
    expect($generali->logo_online_path)->toBeNull()
        ->and($generali->icona_online_path)->toBeNull()
        ->and($generali->version)->not->toBeNull()
        ->and($stampe->studio_recapiti_pubblici)->toBeFalse();
});

it('prima delle migrazioni le pagine dell\'aggiornamento rispondono: pagina iniziale, accesso, conferma, impostazioni', function () {
    lomComeLaBeta4();

    $this->get('/')->assertOk()->assertInertia(fn (Assert $p) => $p->where('studio.logo_url', null)->where('logo_online.logo', null));
    $this->get(route('login'))->assertOk()->assertInertia(fn (Assert $p) => $p->where('logo_online', ['logo' => null, 'icona' => null]));
    $this->get(route('password.request'))->assertOk();

    $this->post('/login', ['email' => $this->admin->email, 'password' => 'password'])->assertRedirect();
    $this->assertAuthenticatedAs($this->admin);

    $this->get(route('system.upgrade.confirm'))->assertOk();
    $this->get(route('impostazioni.generali'))->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('logo_online_url', null)->where('icona_online_url', null));
    $this->get(route('impostazioni.stampe'))->assertOk()->assertInertia(fn (Assert $p) => $p->where('studio_recapiti_pubblici', false));
    $this->get(route('admin.dashboard'))->assertOk();
});

it('le migrazioni mettono le righe che mancano, vuote e spente; rifatte, non cambiano niente', function () {
    lomComeLaBeta4();

    lomMigrazione('2026_12_16_100000_add_recapiti_pubblici_to_print_settings')->up();
    lomMigrazione('2026_12_16_100100_add_logo_online_to_general_settings')->up();
    lomMigrazione('2026_12_16_100000_add_recapiti_pubblici_to_print_settings')->up();
    lomMigrazione('2026_12_16_100100_add_logo_online_to_general_settings')->up();

    expect(lomRighe()->orderBy('group')->orderBy('name')->get(['group', 'name', 'payload'])->map(fn ($r) => "{$r->group}.{$r->name}={$r->payload}")->all())
        ->toBe(['general.icona_online_path=null', 'general.logo_online_path=null', 'print.studio_recapiti_pubblici=false']);
});

it('rifatte dopo che l\'amministratore ha scritto i valori, non li riscrivono', function () {
    $generali = app(GeneralSettings::class);
    $generali->logo_online_path = 'settings/logo-online/'.str_repeat('a', 40).'.png';
    $generali->icona_online_path = 'settings/icona-online/'.str_repeat('b', 40).'.png';
    $generali->save();
    $stampe = app(PrintSettings::class);
    $stampe->studio_recapiti_pubblici = true;
    $stampe->save();

    lomMigrazione('2026_12_16_100000_add_recapiti_pubblici_to_print_settings')->up();
    lomMigrazione('2026_12_16_100100_add_logo_online_to_general_settings')->up();

    expect(app(GeneralSettings::class)->refresh()->logo_online_path)->toBe('settings/logo-online/'.str_repeat('a', 40).'.png')
        ->and(app(GeneralSettings::class)->icona_online_path)->toBe('settings/icona-online/'.str_repeat('b', 40).'.png')
        ->and(app(PrintSettings::class)->refresh()->studio_recapiti_pubblici)->toBeTrue()
        ->and(lomRighe()->count())->toBe(3);
});

it('il ritorno indietro toglie le righe, e la migrazione rifatta le rimette', function () {
    lomMigrazione('2026_12_16_100100_add_logo_online_to_general_settings')->down();
    lomMigrazione('2026_12_16_100000_add_recapiti_pubblici_to_print_settings')->down();
    expect(lomRighe()->count())->toBe(0);

    lomMigrazione('2026_12_16_100000_add_recapiti_pubblici_to_print_settings')->up();
    lomMigrazione('2026_12_16_100100_add_logo_online_to_general_settings')->up();
    expect(lomRighe()->count())->toBe(3);
});

it('il backup comprende il logo e l\'icona quando stanno sul disco locale dei file pubblici', function () {
    // Il disco dei file pubblici di serie è quello locale, in `storage/app/public`; il logo sta in `settings/logo-online/`, l'icona in `settings/icona-online/`.
    expect(config('kondomanager.disco_pubblici', 'public'))->toBe('public');
    $radice = rtrim(str_replace('\\', '/', (string) config('filesystems.disks.public.root')), '/');
    $base = rtrim(str_replace('\\', '/', base_path()), '/');
    expect($radice)->toStartWith($base.'/');

    foreach (['settings/logo-online/'.str_repeat('a', 40).'.png', 'settings/icona-online/'.str_repeat('b', 40).'.png'] as $percorso) {
        $relativo = substr($radice, strlen($base) + 1).'/'.$percorso;
        $dentro = collect(config('backup.include'))->contains(fn (string $p) => str_starts_with($relativo, trim($p, '/').'/'));
        $fuori = collect(config('backup.exclude'))->contains(fn (string $p) => str_starts_with($relativo, trim($p, '/').'/'));
        expect($dentro)->toBeTrue($relativo)->and($fuori)->toBeFalse($relativo);
    }
});

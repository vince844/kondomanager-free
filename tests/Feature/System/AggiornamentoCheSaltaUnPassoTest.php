<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'aggiornamento che non riesce a scrivere ruoli e permessi, l'elenco dei comuni o la classificazione ATECO non si ferma, e lo dice.
 *
 * Fino alla 1.12.0-beta.15 i tre passi catturavano l'errore e lo scrivevano solo nel registro: il comando stampava «DONE» e la pagina «Aggiornamento
 * riuscito!». Ora il comando esce con 0 e scrive «SALTATO», il pannello e il ripristino ne portano l'elenco, e dal pannello si riprovano i soli
 * passi saltati.
 *
 * I comuni e l'ATECO hanno un secondo modo di non riuscire: il loro seeder, quando il caricamento fallisce, scrive un avviso e ritorna senza
 * sollevare. Per questo dopo il passo si guarda se la tabella ha davvero ciò che il programma porta.
 *
 * ## Cosa questo file NON copre
 *
 * Le pagine: qui si provano i dati che ricevono.
 */

use App\Enums\Permission as PermissionEnum;
use App\Enums\Role as RoleEnum;
use App\Models\CodiceAteco;
use App\Models\Comune;
use App\Models\User;
use App\Services\Backup\Support\StepBudget;
use App\Services\Restore\RegistroNelRipristino;
use App\Services\Restore\RestoreManager;
use App\Services\Restore\RestoreState;
use App\Services\System\SystemFinalizer;
use Database\Seeders\AtecoSeeder;
use Database\Seeders\ComuniSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\Console\Output\BufferedOutput;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    File::delete(SystemFinalizer::fileDeiPassiSaltati());
});

afterEach(function () {
    File::delete(SystemFinalizer::fileDeiPassiSaltati());
    File::deleteDirectory(storage_path('framework/testing/passi-saltati'));
});

/** Un seeder dei permessi che solleva, al posto del vero. */
function acsPermessiRotti(): void
{
    app()->bind(RolesAndPermissionsSeeder::class, fn () => new class extends Seeder
    {
        public function run(): void
        {
            throw new RuntimeException('seeder rotto di proposito: dettaglio-tecnico-xyz');
        }
    });
}

/** Un seeder che non carica niente e non solleva: è ciò che fa quello vero quando il comando di caricamento fallisce. */
function acsSeederMuto(string $classe): void
{
    app()->bind($classe, fn () => new class extends Seeder
    {
        public function run(): void {}
    });
}

function acsRipara(string ...$classi): void
{
    foreach ($classi as $classe) {
        app()->offsetUnset($classe);
    }
}

function acsAmministratore(): User
{
    $utente = User::factory()->create(['email_verified_at' => now()]);
    $utente->assignRole(RoleEnum::AMMINISTRATORE->value);

    return $utente->fresh();
}

/** Lancia `kondomanager:aggiorna` e restituisce [uscita, testo senza colori]. */
function acsAggiorna(): array
{
    $uscita = new BufferedOutput;
    $codice = Artisan::call('kondomanager:aggiorna', [], $uscita);

    return [$codice, preg_replace('/\e\[[\d;]*m/', '', $uscita->fetch())];
}

function acsRigaDi(string $testo, string $passo): string
{
    preg_match('/^ +'.preg_quote($passo, '/').' .*$/m', $testo, $m);

    return $m[0] ?? '';
}

function acsVersioneNelDatabase(): ?string
{
    return json_decode((string) DB::table('settings')->where('group', 'general')->where('name', 'version')->value('payload'), true);
}

it('il comando esce con 0, scrive «SALTATO» per il passo non riuscito e va avanti con gli altri', function () {
    User::factory()->create();
    DB::table('settings')->where('group', 'general')->where('name', 'version')->update(['payload' => json_encode('0.0.0')]);
    acsPermessiRotti();

    [$codice, $testo] = acsAggiorna();

    expect($codice)->toBe(0)
        ->and(acsRigaDi($testo, 'Ruoli e permessi'))->toContain('SALTATO')->not->toContain('DONE')
        ->and(acsRigaDi($testo, 'Migrazioni'))->toContain('DONE')
        ->and(acsRigaDi($testo, 'Elenco dei comuni'))->toContain('DONE')
        ->and(acsRigaDi($testo, 'Classificazione ATECO'))->toContain('DONE')
        ->and(acsRigaDi($testo, 'Versione registrata'))->toContain('DONE')
        ->and($testo)->toContain('Un passo non è riuscito: Ruoli e permessi.')
        ->and($testo)->toContain('php artisan kondomanager:aggiorna')
        ->and($testo)->toContain('registro degli errori')
        // Il messaggio dell'errore va nel registro, non a video.
        ->and($testo)->not->toContain('dettaglio-tecnico-xyz')
        ->and(acsVersioneNelDatabase())->toBe(config('app.version'));
});

it('con due passi saltati li nomina tutti e due', function () {
    User::factory()->create();
    DB::table('comuni')->delete();
    acsPermessiRotti();
    acsSeederMuto(ComuniSeeder::class);

    [$codice, $testo] = acsAggiorna();

    expect($codice)->toBe(0)
        ->and(acsRigaDi($testo, 'Elenco dei comuni'))->toContain('SALTATO')
        ->and($testo)->toContain('Due passi non sono riusciti: Ruoli e permessi, Elenco dei comuni.')
        ->and(app(SystemFinalizer::class)->passiSaltati())->toBe(['ruoli_e_permessi', 'comuni']);
});

it('quando tutto riesce non dice niente in più e non lascia traccia', function () {
    User::factory()->create();

    [$codice, $testo] = acsAggiorna();

    expect($codice)->toBe(0)
        ->and($testo)->not->toContain('SALTATO')
        ->and($testo)->not->toContain('non è riuscito')
        ->and(File::exists(SystemFinalizer::fileDeiPassiSaltati()))->toBeFalse();
});

it('i comuni e l\'ATECO che non si caricano senza sollevare risultano saltati', function (string $seeder, string $tabella, string $passo) {
    DB::table($tabella)->delete();
    acsSeederMuto($seeder);

    expect(app(SystemFinalizer::class)->finalize())->toBe([$passo]);
})->with([
    'comuni' => [ComuniSeeder::class, 'comuni', 'comuni'],
    'ateco' => [AtecoSeeder::class, 'codici_ateco', 'ateco'],
]);

it('un elenco dei comuni rimasto a una data vecchia risulta saltato', function () {
    app(SystemFinalizer::class)->finalize();
    Comune::query()->update(['fonte_al' => '2000-01-01']);
    acsSeederMuto(ComuniSeeder::class);

    expect(app(SystemFinalizer::class)->finalize())->toBe(['comuni']);
});

it('un finalize riuscito non dichiara saltato niente', function () {
    expect(app(SystemFinalizer::class)->finalize())->toBe([])
        ->and(CodiceAteco::count())->toBeGreaterThan(3000)
        ->and(app(SystemFinalizer::class)->passiSaltati())->toBe([]);
});

it('dal pannello la pagina delle novità riceve i passi saltati, e «Riprova» li rilancia da soli', function () {
    $admin = acsAmministratore();
    Permission::where('name', PermissionEnum::SUSPEND_USERS->value)->delete();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    acsPermessiRotti();

    $this->actingAs($admin)->post(route('system.upgrade.run'))->assertRedirect(route('system.upgrade.changelog'));

    $this->actingAs($admin)->get(route('system.upgrade.changelog'))
        ->assertOk()
        ->assertInertia(fn (Assert $p) => $p
            ->component('system/upgrade/Changelog', false)
            ->where('esito_aggiornamento.saltati.0.chiave', 'ruoli_e_permessi')
            ->where('esito_aggiornamento.saltati.0.nome', 'Ruoli e permessi')
            ->has('esito_aggiornamento.saltati.0.conseguenza')
            ->has('esito_aggiornamento.saltati', 1)
            ->where('esito_aggiornamento.migrazioni_applicate', 0)
            ->has('log'));

    // La riprova rilancia solo i passi saltati: il seeder dei comuni, rotto da adesso, non si richiama.
    acsRipara(RolesAndPermissionsSeeder::class);
    $chiamate = 0;
    app()->bind(ComuniSeeder::class, function () use (&$chiamate) {
        $chiamate++;

        return new ComuniSeeder;
    });

    $this->actingAs($admin)->post(route('system.upgrade.run'), ['riprova_saltati' => true])
        ->assertRedirect(route('system.upgrade.changelog'));

    app(PermissionRegistrar::class)->forgetCachedPermissions();
    expect(Permission::where('name', PermissionEnum::SUSPEND_USERS->value)->exists())->toBeTrue()
        ->and($chiamate)->toBe(0);

    $this->actingAs($admin)->get(route('system.upgrade.changelog'))
        ->assertInertia(fn (Assert $p) => $p->where('esito_aggiornamento', null));
});

it('una riprova che non riesce lascia il passo nell\'elenco', function () {
    $admin = acsAmministratore();
    acsPermessiRotti();
    $this->actingAs($admin)->post(route('system.upgrade.run'));

    $this->actingAs($admin)->post(route('system.upgrade.run'), ['riprova_saltati' => true])
        ->assertRedirect(route('system.upgrade.changelog'));

    expect(app(SystemFinalizer::class)->passiSaltati())->toBe(['ruoli_e_permessi']);
});

it('la riprova è solo dell\'amministratore', function () {
    $collaboratore = User::factory()->create(['email_verified_at' => now()]);
    $collaboratore->assignRole(RoleEnum::COLLABORATORE->value);

    $this->actingAs($collaboratore)->post(route('system.upgrade.run'), ['riprova_saltati' => true])->assertForbidden();
});

it('il ripristino porta i passi saltati nel suo esito', function () {
    $cartella = storage_path('framework/testing/passi-saltati');
    File::ensureDirectoryExists($cartella.'/backups');
    config([
        'filesystems.disks.backups.root' => $cartella.'/backups',
        'backup.disk' => 'backups',
        'backup.tmp_path' => $cartella.'/tmp',
        'backup.restore.state_file' => $cartella.'/stato.json',
        'backup.restore.lock_file' => $cartella.'/lock',
        'backup.restore.marker_file' => $cartella.'/marker',
    ]);
    $this->mock(SystemFinalizer::class, fn ($m) => $m->shouldReceive('finalize')->once()->andReturn(['ruoli_e_permessi']));
    $this->mock(RegistroNelRipristino::class, fn ($m) => $m->shouldReceive('rimetti')->andReturn(['fase' => RegistroNelRipristino::FATTO]));

    $inCorso = app(RestoreState::class)->put([
        'uuid' => 'prova', 'phase' => 'finalizing', 'checkpoint' => [], 'options' => ['adopt_app_key' => false], 'outcome' => [],
    ]);

    // La sola fase finale del ripristino: il resto (import, file) non cambia con i passi saltati.
    $manager = app(RestoreManager::class);
    $stato = (new ReflectionMethod($manager, 'advanceFinalizing'))->invoke($manager, $inCorso, new StepBudget(20));
    app(RestoreState::class)->clear();

    expect($stato['outcome']['passi_saltati'][0]['chiave'] ?? null)->toBe('ruoli_e_permessi')
        ->and($stato['outcome']['passi_saltati'][0]['nome'] ?? null)->toBe('Ruoli e permessi');
});

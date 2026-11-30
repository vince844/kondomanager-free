<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «È uscita una versione nuova?» nell'immagine Docker, senza aggiornamento automatico.
 *
 * Nel contenitore l'aggiornamento è un'immagine nuova: il pulsante e il ponte restano spenti. Il solo controllo (una richiesta al giorno di
 * `latest.json`, senza dati) è acceso di serie con `CONTROLLO_VERSIONE_NUOVA`, si spegne con la stessa variabile, e non gira dove gli
 * aggiornamenti li fa chi gestisce l'installazione (`KM_UPDATE_CHANNEL=managed`).
 *
 * ## Cosa questo file NON copre
 *
 * Il contatore delle installazioni sul sito e il pianificatore che lancia il controllo (`routes/console.php`).
 */

use App\Enums\Role as RoleEnum;
use App\Models\User;
use App\Services\UpdateService;
use App\Support\FunzioniInstallazione;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Cache::flush();
    config(['installer.run_installer' => false, 'kondomanager.controllo_versione_nuova' => true, 'app.version' => '1.12.0']);
});

/** `config/kondomanager.php` riletto con queste variabili d'ambiente (`null` = assente). */
function avnConfigurazioneCon(array $ambiente): array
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

function avnLatest(string $versione = '1.12.1'): void
{
    Http::fake(['kondomanager.com/*' => Http::response([
        'latest_stable' => $versione,
        'releases' => [['version' => $versione, 'url' => 'https://kondomanager.com/packages/x.zip', 'hash' => 'abc']],
    ])]);
}

function avnAmministratore(): User
{
    $utente = User::factory()->create(['email_verified_at' => now()]);
    $utente->assignRole(RoleEnum::AMMINISTRATORE->value);

    return $utente->fresh();
}

it('è acceso solo con la variabile, e mai dove gli aggiornamenti li fa chi gestisce l\'installazione', function () {
    $di = fn (?string $controllo, ?string $canale) => avnConfigurazioneCon(['CONTROLLO_VERSIONE_NUOVA' => $controllo, 'KM_UPDATE_CHANNEL' => $canale])['controllo_versione_nuova'];

    expect($di(null, null))->toBeFalse()
        ->and($di('true', null))->toBeTrue()
        ->and($di('1', null))->toBeTrue()
        ->and($di('false', null))->toBeFalse()
        ->and($di('true', 'managed'))->toBeFalse()
        ->and($di('true', ' Managed '))->toBeFalse()
        ->and($di('true', 'stable'))->toBeTrue();
});

it('l\'immagine di produzione lo accende di serie, senza accendere l\'aggiornamento automatico', function () {
    $dockerfile = file_get_contents(base_path('Dockerfile'));

    preg_match('/^ENV APP_ENV=production.*?(?=^\S)/ms', $dockerfile, $blocco);

    expect($blocco[0] ?? '')->toContain('CONTROLLO_VERSIONE_NUOVA=true')
        ->toContain('INSTALLER_ENABLED=false')
        ->and($dockerfile)->toContain('# CONTROLLO_VERSIONE_NUOVA=true');
});

// La sezione sta nella guida dell'immagine di produzione (Synology), non in quella di sviluppo, che la indica soltanto.
it('le quattro guide Synology dicono la variabile e come si spegne, e quelle di sviluppo vi rimandano', function (string $lingua) {
    $guida = file_get_contents(base_path("docs/synology_nas_install.{$lingua}.md"));

    expect($guida)->toContain('CONTROLLO_VERSIONE_NUOVA=false')
        ->and($guida)->toContain('KM_UPDATE_CHANNEL=managed')
        ->and($guida)->toContain('latest.json')
        ->and(file_get_contents(base_path("docs/docker_local_dev.{$lingua}.md")))->toContain("synology_nas_install.{$lingua}.md")->not->toContain('latest.json');
})->with(['it', 'en', 'es', 'pt']);

it('«Questa installazione» riceve se il solo controllo è acceso, per dichiararlo', function () {
    expect(FunzioniInstallazione::mappa())->toHaveKey('controllo_versione_nuova', true);

    config(['kondomanager.controllo_versione_nuova' => false]);
    expect(FunzioniInstallazione::mappa())->toHaveKey('controllo_versione_nuova', false);

    // Con l'aggiornamento automatico il controllo è un'altra funzione, quella degli aggiornamenti dal pannello.
    config(['kondomanager.controllo_versione_nuova' => true, 'installer.run_installer' => true]);
    expect(FunzioniInstallazione::mappa())->toHaveKey('controllo_versione_nuova', false);
});

it('il controllo giornaliero chiede latest.json una volta, senza mandare dati, e si ricorda la versione nuova', function () {
    avnLatest();

    expect(Artisan::call('system:check-updates'))->toBe(0);

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $r) => $r->method() === 'GET'
        && $r->url() === 'https://kondomanager.com/packages/latest.json'
        && $r->body() === '');

    $servizio = app(UpdateService::class);
    expect($servizio->versioneNuova())->toBe('1.12.1')
        ->and($servizio->hasUpdateAvailable())->toBeTrue()
        ->and($servizio->controllaSoloLaVersione())->toBeTrue();
});

it('l\'aggiornamento automatico resta spento: niente pulsante, niente ponte', function () {
    avnLatest();
    Artisan::call('system:check-updates');

    $servizio = app(UpdateService::class);
    expect($servizio->isAutoUpdateEnabled())->toBeFalse();

    $this->actingAs(avnAmministratore())->postJson(route('system.upgrade.launch'))->assertForbidden();

    expect(fn () => $servizio->prepareForUpgrade(['version' => '1.12.1', 'url' => 'https://x', 'hash' => 'y']))->toThrow(Exception::class)
        ->and(file_exists(public_path('km-update.php')))->toBeFalse();
});

it('la pagina degli aggiornamenti dice di aggiornare l\'immagine, senza chiamare fuori all\'apertura', function () {
    avnLatest();
    Artisan::call('system:check-updates');
    Http::assertSentCount(1);

    $this->actingAs(avnAmministratore())->get(route('system.upgrade.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $p) => $p
            ->component('system/upgrade/Disabled', false)
            ->where('reason', 'immagine')
            ->where('versione_nuova', '1.12.1')
            ->where('message', 'È uscita la 1.12.1: aggiorna l\'immagine.'));

    Http::assertSentCount(1);
});

it('prima che il controllo trovi qualcosa la pagina non dice «sei aggiornato»', function () {
    Http::fake();

    $this->actingAs(avnAmministratore())->get(route('system.upgrade.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $p) => $p
            ->where('reason', 'immagine')
            ->where('versione_nuova', null)
            ->where('message', 'Qui si aggiorna cambiando l\'immagine. Una volta al giorno il programma controlla se è uscita una versione nuova.'));

    Http::assertNothingSent();
});

it('la scheda «Aggiornamenti» delle Impostazioni riceve la versione nuova', function () {
    avnLatest();
    Artisan::call('system:check-updates');

    $this->actingAs(avnAmministratore())->get(route('impostazioni'))
        ->assertOk()
        ->assertInertia(fn (Assert $p) => $p->where('avviso_versione.versione', '1.12.1'));
});

it('spento il controllo non esce nessuna richiesta, e la pagina resta quella di sempre', function () {
    // Il segno dei sorgenti si indica altrove: la cartella dei test è un clone di git, che ha la sua pagina (`AggiornamentiDellInstallazioneTest`).
    config(['kondomanager.controllo_versione_nuova' => false, 'installer.segno_dei_sorgenti' => '/percorso/che/non/esiste/.git']);
    Http::fake();

    expect(Artisan::call('system:check-updates'))->toBe(0);
    $this->actingAs(avnAmministratore())->get(route('system.upgrade.index'))
        ->assertInertia(fn (Assert $p) => $p->where('reason', 'manual_installation')->where('versione_nuova', null));
    $this->actingAs(avnAmministratore())->get(route('impostazioni'))
        ->assertInertia(fn (Assert $p) => $p->where('avviso_versione', null));

    Http::assertNothingSent();
});

it('dopo aver cambiato immagine l\'avviso vecchio sparisce da sé', function () {
    avnLatest('1.12.1');
    Artisan::call('system:check-updates');

    config(['app.version' => '1.12.1']);

    $servizio = app(UpdateService::class);
    expect($servizio->hasUpdateAvailable())->toBeFalse()
        ->and($servizio->versioneNuova())->toBeNull();

    $this->actingAs(avnAmministratore())->get(route('impostazioni'))
        ->assertInertia(fn (Assert $p) => $p->where('avviso_versione', null));
});

it('senza rete il controllo non solleva e non annuncia niente', function () {
    Http::fake(fn () => throw new ConnectionException('rete assente'));

    expect(Artisan::call('system:check-updates'))->toBe(0)
        ->and(app(UpdateService::class)->versioneNuova())->toBeNull();
});

it('nel contenitore il pallino del menu si accende quando il controllo trova una versione nuova, e resta spento prima', function () {
    avnLatest();
    $chi = avnAmministratore();

    $this->actingAs($chi)->get(route('impostazioni'))
        ->assertInertia(fn (Assert $page) => $page->where('system_update.available', false));

    $this->artisan('system:check-updates')->assertSuccessful();

    $this->actingAs($chi)->get(route('impostazioni'))
        ->assertInertia(fn (Assert $page) => $page->where('system_update.available', true)->where('system_update.new_version', '1.12.1'));
});

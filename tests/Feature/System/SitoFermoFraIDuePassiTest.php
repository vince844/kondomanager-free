<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La pagina di attesa mentre un aggiornamento non è finito (Coda 760 (2)).
 *
 * Fra i file nuovi e le migrazioni il portale girava sullo schema vecchio. Ora chi è entrato e **non** è amministratore vede la pagina di attesa (503):
 * quando il ponte dell'aggiornamento è vivo, oppure quando l'aggiornamento dal pannello è acceso e la versione letta dalla tabella `settings` è più
 * vecchia di quella dei file. L'amministratore passa (deve finire lui), chi non è entrato passa (deve poter entrare), e un errore di lettura non blocca.
 */

use App\Enums\Role as RoleEnum;
use App\Http\Middleware\SitoFermoDuranteLAggiornamento;
use App\Models\User;
use App\Services\UpdateService;
use App\Settings\GeneralSettings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

const SFA_TITOLO = 'Il gestionale si sta aggiornando';

function sfaPonte(): string
{
    return base_path('storage/app/update_bridge.json');
}

function sfaPonteVivo(): void
{
    File::put(sfaPonte(), json_encode(['security' => ['token' => str_repeat('a', 64), 'expires_at' => time() + 600]]));
}

function sfaVersioneNelDatabase(string $versione): void
{
    DB::table('settings')->where('group', 'general')->where('name', 'version')->update(['payload' => json_encode($versione)]);
    app()->forgetInstance(GeneralSettings::class);
}

function sfaPersona(RoleEnum $ruolo): User
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->assignRole($ruolo->value);

    return $user->fresh();
}

/** La condizione (b): aggiornamento dal pannello acceso, database più vecchio dei file. */
function sfaDatabaseIndietro(): void
{
    config(['installer.run_installer' => true]);
    sfaVersioneNelDatabase('1.0.0');
}

beforeEach(function () {
    File::delete(sfaPonte());
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['installer.run_installer' => false]);
    sfaVersioneNelDatabase((string) config('app.version'));
});

afterEach(function () {
    File::delete(sfaPonte());
});

it('con il ponte dell\'aggiornamento vivo un condòmino vede la pagina di attesa, con Retry-After e niente versioni né percorsi', function () {
    sfaPonteVivo();

    $risposta = $this->actingAs(sfaPersona(RoleEnum::UTENTE))->get('/');

    $risposta->assertStatus(503);
    expect($risposta->headers->get('Retry-After'))->not->toBeNull();
    $html = $risposta->getContent();
    expect($html)->toContain(SFA_TITOLO)
        ->toContain('Riprova fra qualche minuto.')
        ->not->toContain((string) config('app.version'))
        ->not->toContain(base_path())
        ->not->toContain('Errore 503');
});

it('con il database più vecchio dei file condòmini e collaboratori aspettano; l\'amministratore va alla conferma', function () {
    sfaDatabaseIndietro();

    $this->actingAs(sfaPersona(RoleEnum::UTENTE))->get('/')->assertStatus(503)->assertSee(SFA_TITOLO);
    $this->actingAs(sfaPersona(RoleEnum::COLLABORATORE))->get(route('admin.dashboard'))->assertStatus(503)->assertSee(SFA_TITOLO);
    $this->actingAs(sfaPersona(RoleEnum::FORNITORE))->get('/')->assertStatus(503);

    $this->actingAs(sfaPersona(RoleEnum::AMMINISTRATORE))->get(route('admin.dashboard'))
        ->assertRedirect(route('system.upgrade.confirm'));
});

it('la pagina di attesa arriva prima di cercare le schede nel database: una scheda che non c\'è non diventa una 404', function () {
    sfaPonteVivo();

    $this->actingAs(sfaPersona(RoleEnum::AMMINISTRATORE))->get('/admin/gestionale/999999')->assertNotFound();
    $this->actingAs(sfaPersona(RoleEnum::UTENTE))->get('/admin/gestionale/999999')->assertStatus(503);
});

it('chi non è entrato passa: la pagina di accesso si apre', function () {
    sfaDatabaseIndietro();
    sfaPonteVivo();

    $this->get('/login')->assertOk();
});

it('passano sempre le strade per entrare, uscire, aggiornare, ripristinare, installare, controllare la salute e il pianificatore', function (string $metodo, string $indirizzo) {
    sfaDatabaseIndietro();
    sfaPonteVivo();

    $risposta = $this->actingAs(sfaPersona(RoleEnum::UTENTE))->call($metodo, $indirizzo);

    expect($risposta->getContent())->not->toContain(SFA_TITOLO);
})->with([
    'accesso' => ['GET', '/login'],
    'uscita' => ['POST', '/logout'],
    'verifica in due passaggi' => ['GET', '/two-factor-challenge'],
    'pagina dell\'aggiornamento' => ['GET', '/system/upgrade'],
    'conferma dell\'aggiornamento' => ['GET', '/system/upgrade/finalize'],
    'esito del ripristino' => ['GET', '/ripristino/esito'],
    'salute' => ['GET', '/up'],
    'installazione' => ['GET', '/install'],
    'webhook del pianificatore' => ['GET', '/system/run-scheduler'],
    'avviso dell\'errore' => ['POST', '/errori/avviso'],
]);

it('con l\'aggiornamento dal pannello spento (copia con git, aggiornata da terminale) il database indietro non ferma nessuno', function () {
    sfaVersioneNelDatabase('1.0.0');

    $this->actingAs(sfaPersona(RoleEnum::UTENTE))->get('/')->assertOk();
});

it('con la versione del database vuota, uguale o più nuova dei file non si ferma nessuno', function (string $versione) {
    config(['installer.run_installer' => true]);
    sfaVersioneNelDatabase($versione === 'uguale' ? (string) config('app.version') : $versione);

    $this->actingAs(sfaPersona(RoleEnum::UTENTE))->get('/')->assertOk();
})->with(['', 'uguale', '99.0.0']);

it('un ponte scaduto non ferma nessuno', function () {
    File::put(sfaPonte(), json_encode(['security' => ['token' => str_repeat('a', 64), 'expires_at' => time() - 1]]));

    $this->actingAs(sfaPersona(RoleEnum::UTENTE))->get('/')->assertOk();
});

it('un errore nella lettura lascia passare: del ponte', function () {
    $finto = Mockery::mock(UpdateService::class)->makePartial();
    $finto->shouldReceive('isUpgradeInProgress')->andThrow(new RuntimeException('disco non leggibile'));
    app()->instance(UpdateService::class, $finto);

    $this->actingAs(sfaPersona(RoleEnum::UTENTE))->get('/')->assertOk();
});

it('un errore nella lettura lascia passare: della versione nel database', function () {
    sfaDatabaseIndietro();
    Auth::login(sfaPersona(RoleEnum::UTENTE));
    // La tabella della versione non si legge: il middleware non deve chiudere fuori nessuno.
    DB::statement('alter table settings rename to settings_spostata');

    try {
        $risposta = app(SitoFermoDuranteLAggiornamento::class)->handle(Request::create('/'), fn () => response('passato'));
    } finally {
        DB::statement('alter table settings_spostata rename to settings');
    }

    expect($risposta->getContent())->toBe('passato');
});

it('una chiamata che aspetta JSON riceve la frase in JSON, con lo stesso 503', function () {
    sfaPonteVivo();

    $this->actingAs(sfaPersona(RoleEnum::UTENTE))->getJson('/')
        ->assertStatus(503)
        ->assertJson(['message' => SFA_TITOLO.'. Riprova fra qualche minuto.']);
});

it('la pagina parla la lingua dell\'installazione', function (string $lingua, string $titolo) {
    sfaPonteVivo();
    DB::table('settings')->where('group', 'general')->where('name', 'language')->update(['payload' => json_encode($lingua)]);
    app()->forgetInstance(GeneralSettings::class);

    $this->actingAs(sfaPersona(RoleEnum::UTENTE))->get('/')->assertStatus(503)->assertSee($titolo, false);
})->with([
    ['en', 'The program is being updated'],
    ['es', 'El programa se está actualizando'],
    ['pt', 'O programa está a ser atualizado'],
]);

it('finito l\'aggiornamento dalla pagina il condòmino rientra', function () {
    sfaDatabaseIndietro();
    $condomino = sfaPersona(RoleEnum::UTENTE);
    $this->actingAs($condomino)->get('/')->assertStatus(503);

    $this->actingAs(sfaPersona(RoleEnum::AMMINISTRATORE))->post(route('system.upgrade.run'))
        ->assertRedirect(route('system.upgrade.changelog'));
    app()->forgetInstance(GeneralSettings::class);

    $this->actingAs($condomino)->get('/')->assertOk();
});

it('la pagina di conferma sa se gli altri vedranno la pagina di attesa: solo con l\'aggiornamento dal pannello', function (bool $dalPannello) {
    config(['installer.run_installer' => $dalPannello]);
    sfaVersioneNelDatabase('1.0.0');

    $this->actingAs(sfaPersona(RoleEnum::AMMINISTRATORE))->get(route('system.upgrade.confirm'))
        ->assertInertia(fn ($page) => $page->component('system/upgrade/Confirm', false)->where('paginaDiAttesa', $dalPannello));
})->with([true, false]);

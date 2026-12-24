<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Una migrazione che fallisce dice **quale** e **dove** (Coda 238). L'eccezione rilanciata dopo i tentativi porta quella originale come
 * `previous`, e il registro dell'aggiornamento dal pannello scrive il file e la riga della causa: senza, «Duplicate column name» non diceva
 * quale delle migrazioni.
 */

use App\Enums\Role as RoleEnum;
use App\Models\User;
use App\Services\System\SystemFinalizer;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

it('Coda 238 — dopo i tentativi l\'eccezione porta con sé quella della migrazione', function () {
    $originale = new RuntimeException('colonna doppia');
    Artisan::shouldReceive('call')->once()->andThrow($originale);

    try {
        app(SystemFinalizer::class)->runMigrationsWithRetry(1);
        $this->fail('La migrazione fallita non ha sollevato niente.');
    } catch (Exception $e) {
        expect($e->getMessage())->toBe('Migration failed after 1 attempts: colonna doppia')
            ->and($e->getPrevious())->toBe($originale);
    }
});

it('Coda 913 — anche un errore del linguaggio dentro una migrazione porta il passo fallito', function () {
    $originale = new TypeError('argomento di tipo sbagliato');
    Artisan::shouldReceive('call')->once()->andThrow($originale);

    try {
        app(SystemFinalizer::class)->runMigrationsWithRetry(1);
        $this->fail('La migrazione fallita non ha sollevato niente.');
    } catch (Exception $e) {
        expect($e->getMessage())->toBe('Migration failed after 1 attempts: argomento di tipo sbagliato')
            ->and($e->getPrevious())->toBe($originale);
    }
});

it('Coda 913 — con un errore del linguaggio la pagina dell\'aggiornamento torna indietro con la sua frase, e il registro ha il punto', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $admin = User::factory()->create(['email_verified_at' => now()]);
    $admin->assignRole(RoleEnum::AMMINISTRATORE->value);

    $this->mock(SystemFinalizer::class, fn ($m) => $m->shouldReceive('finalize')->andThrow(new TypeError('argomento di tipo sbagliato')));
    Log::spy();

    $this->actingAs($admin)->from(route('system.upgrade.confirm'))->post(route('system.upgrade.run'))
        ->assertRedirect(route('system.upgrade.confirm'))
        ->assertSessionHasErrors('msg');

    Log::shouldHaveReceived('error')->withArgs(fn ($messaggio, array $contesto = []) => $messaggio === 'Upgrade finalization failed'
        && ($contesto['exception'] ?? null) instanceof TypeError)->once();
});

it('Coda 913 — un passo che può mancare non ferma l\'aggiornamento nemmeno con un errore del linguaggio', function () {
    Artisan::shouldReceive('call')->andThrow(new TypeError('argomento di tipo sbagliato'));

    expect(app(SystemFinalizer::class)->sincronizzaRuoliEPermessi())->toBeFalse();
});

it('Coda 238 — il registro dell\'aggiornamento dal pannello dice il file e la riga della causa', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $admin = User::factory()->create(['email_verified_at' => now()]);
    $admin->assignRole(RoleEnum::AMMINISTRATORE->value);

    $originale = new RuntimeException('colonna doppia');
    $this->mock(SystemFinalizer::class, fn ($m) => $m->shouldReceive('finalize')
        ->andThrow(new Exception('Migration failed after 3 attempts: colonna doppia', 0, $originale)));
    Log::spy();

    $this->actingAs($admin)->from(route('system.upgrade.confirm'))->post(route('system.upgrade.run'))
        ->assertRedirect(route('system.upgrade.confirm'))
        ->assertSessionHasErrors('msg');

    Log::shouldHaveReceived('error')->withArgs(function ($messaggio, array $contesto = []) use ($originale) {
        return $messaggio === 'Upgrade finalization failed'
            && ($contesto['causa'] ?? null) === RuntimeException::class.' in '.__FILE__.':'.$originale->getLine()
            && ($contesto['exception'] ?? null)?->getPrevious() === $originale;
    })->once();
});

it('Coda 238 — di una query fallita dentro una migrazione il registro dice il file della migrazione, non quello di Laravel', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $admin = User::factory()->create(['email_verified_at' => now()]);
    $admin->assignRole(RoleEnum::AMMINISTRATORE->value);

    // Una migrazione finta in una cartella `database/migrations`, con la query alla riga 3.
    $cartella = storage_path('framework/testing/coda238-'.getmypid().'/database/migrations');
    File::ensureDirectoryExists($cartella);
    $migrazione = $cartella.'/2099_01_01_000000_prova.php';
    File::put($migrazione, "<?php\nreturn function () {\n    Illuminate\\Support\\Facades\\DB::statement('select * from tabella_che_non_esiste');\n};\n");

    try {
        (require $migrazione)();
        $this->fail('La query non è fallita.');
    } catch (Illuminate\Database\QueryException $e) {
        $originale = $e;
    } finally {
        File::deleteDirectory(dirname($cartella, 2));
    }

    $this->mock(SystemFinalizer::class, fn ($m) => $m->shouldReceive('finalize')
        ->andThrow(new Exception('Migration failed after 3 attempts: '.$originale->getMessage(), 0, $originale)));
    Log::spy();

    $this->actingAs($admin)->post(route('system.upgrade.run'));

    Log::shouldHaveReceived('error')->withArgs(fn ($messaggio, array $contesto = []) => $messaggio === 'Upgrade finalization failed'
        && ($contesto['causa'] ?? null) === Illuminate\Database\QueryException::class.' in '.$migrazione.':3')->once();
});

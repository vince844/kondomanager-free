<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Enums\Permission;
use App\Enums\Role;
use App\Http\Middleware\SenzaCopieNelBrowser;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

/**
 * Le Code 1205 e 1206 della 1.13.0-beta.6: i file e le pagine di chi ha fatto l'accesso non restano in copia, e dopo «Esci» «indietro» non le riapre.
 *
 * Che cosa queste prove non coprono: ciò che fa davvero il browser. `no-store` lo legge lui, e la cronologia cifrata la scrive Inertia: si guarda a video,
 * con https e su un indirizzo di rete senza https.
 */
beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    Storage::fake('local');

    $this->admin = User::factory()->create(['email_verified_at' => now(), 'name' => 'Marco Bianchi']);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
    $this->roma = Condominio::factory()->create(['nome' => 'Via Roma 12']);

    $utente = User::factory()->create(['email_verified_at' => now(), 'name' => 'Anna Verdi', 'email' => 'anna.verdi@example.test']);
    $utente->assignRole(Role::UTENTE->value);
    $this->anna = Anagrafica::factory()->create(['user_id' => $utente->id, 'nome' => 'Anna Verdi']);
    $this->anna->condomini()->attach($this->roma->id);
    $this->utente = $utente->fresh();
});

/** Un documento con il suo file: una carta d'identità in PDF o in foto, un verbale. */
function ncbDocumento($suChi, User $daChi, string $nome, string $tipo = 'application/pdf', bool $pubblicato = false)
{
    $percorso = 'documenti/' . md5($nome) . ($tipo === 'application/pdf' ? '.pdf' : '.jpg');
    Storage::disk('local')->put($percorso, $tipo === 'application/pdf' ? '%PDF-1.4 prova' : "\xFF\xD8\xFF\xE0 prova");

    return $suChi->create(['name' => $nome, 'description' => 'x', 'path' => $percorso, 'mime_type' => $tipo, 'file_size' => 14, 'created_by' => $daChi->id,
        'is_published' => $pubblicato, 'is_approved' => true]);
}

function ncbSenzaCopie($risposta, string $quale): void
{
    $dice = (string) $risposta->headers->get('Cache-Control');
    expect($risposta->getStatusCode())->toBe(200, $quale . ' risponde ' . $risposta->getStatusCode())
        ->and($dice)->toBe('no-store, private', $quale);
}

test('la carta d\'identità di Anna, da sola, in foto e nello ZIP, non esce più marcata «public»', function () {
    $carta = ncbDocumento($this->anna->documentiPropri(), $this->admin, 'Carta d\'identità');
    $foto = ncbDocumento($this->anna->documentiPropri(), $this->admin, 'Carta d\'identità, il retro', 'image/jpeg');
    $this->actingAs($this->admin);

    ncbSenzaCopie($this->get(route('admin.anagrafiche.documenti.zip-in-blocco', ['anagrafica' => $this->anna->id, 'ids' => [$carta->id, $foto->id]])), 'lo ZIP');
    ncbSenzaCopie($this->get(route('admin.anagrafiche.documenti.download', ['anagrafica' => $this->anna->id, 'documento' => $carta->id])), 'il PDF');
    ncbSenzaCopie($this->get(route('admin.anagrafiche.documenti.download', ['anagrafica' => $this->anna->id, 'documento' => $foto->id])), 'la foto');
});

test('nel portale il documento, e nello studio il foglio degli elenchi e il modello dell\'importazione', function () {
    $verbale = ncbDocumento($this->roma->documenti(), $this->admin, 'Verbale', pubblicato: true);

    ncbSenzaCopie($this->actingAs($this->utente)->get(route('user.documenti.download', $verbale->id)), 'il documento del portale');
    ncbSenzaCopie($this->actingAs($this->admin)->get(route('condomini.esporta-in-blocco', ['ids' => [$this->roma->id]])), 'il foglio dei condomini');
    ncbSenzaCopie($this->actingAs($this->admin)->get(route('import.modello')), 'il modello');
});

test('le pagine e i dati di chi ha fatto l\'accesso non restano in copia; le pagine per ospiti sono com\'erano', function () {
    $this->get(route('login'))->assertOk()->assertHeader('Cache-Control', 'no-cache, private');

    ncbSenzaCopie($this->actingAs($this->utente)->get(route('user.dashboard')), 'la Casa');
    ncbSenzaCopie($this->actingAs($this->admin)->get(route('admin.dashboard')), 'la dashboard dello studio');
});

test('un file è un file anche per chi non ha fatto l\'accesso, e un «no-store» scritto dalla pagina resta il suo', function () {
    $file = tempnam(sys_get_temp_dir(), 'ncb');
    file_put_contents($file, 'prova');
    Route::middleware('web')->group(function () use ($file) {
        Route::get('/prova-ncb/scarica', fn () => response()->download($file, 'prova.zip'));
        Route::get('/prova-ncb/apri', fn () => response()->file($file));
        Route::get('/prova-ncb/scorre', fn () => response()->streamDownload(fn () => print('prova'), 'prova.csv'));
        Route::get('/prova-ncb/stampa', fn () => response('%PDF', 200, ['Content-Type' => 'application/pdf']));
        Route::get('/prova-ncb/suo', fn () => response('x', 200, ['Cache-Control' => 'no-cache, no-store, must-revalidate', 'Content-Type' => 'application/pdf']));
        Route::get('/prova-ncb/testo', fn () => response('ciao'));
    });

    foreach (['scarica', 'apri', 'scorre', 'stampa'] as $come) {
        ncbSenzaCopie($this->get('/prova-ncb/' . $come), $come);
    }
    expect($this->get('/prova-ncb/suo')->headers->get('Cache-Control'))->toContain('must-revalidate')->toContain('no-store');
    expect($this->get('/prova-ncb/testo')->headers->get('Cache-Control'))->not->toContain('no-store');
    @unlink($file);
});

test('nessuna strada del programma resta fuori: ogni rotta ha il middleware, salvo i file della libreria e la salute', function () {
    $fuori = collect(Route::getRoutes()->getRoutes())
        ->reject(fn ($r) => in_array(SenzaCopieNelBrowser::class, Route::gatherRouteMiddleware($r), true))
        ->map(fn ($r) => $r->uri())->reject(fn (string $u) => preg_match('#^(livewire-[0-9a-f]+/|storage/\{path\}$|up$|_dusk|sanctum/)#', $u) === 1)->unique()->values()->all();

    // `storage/{path}` è l'indirizzo firmato di Laravel per il disco locale: scrive `no-store` da solo.
    expect($fuori)->toBe([], 'Rotte senza `SenzaCopieNelBrowser`: ' . implode(', ', $fuori));
});

// ─── La cronologia dopo «Esci» ──────────────────────────────────────────────────────────────────────────────────────────────────────────────

test('la cronologia di chi ha fatto l\'accesso si scrive cifrata dove il browser sa cifrare, e altrove no: lì Inertia resterebbe appesa', function (string $chi, string $rotta) {
    $this->actingAs($this->{$chi});

    // `Sec-Fetch-Site` il browser lo manda solo con https e su localhost.
    expect($this->withHeader('Sec-Fetch-Site', 'same-origin')->get(route($rotta))->viewData('page'))->toHaveKey('encryptHistory', true)->not->toHaveKey('clearHistory');
    expect($this->flushHeaders()->get(route($rotta))->viewData('page'))->not->toHaveKey('encryptHistory');
})->with(['nello studio' => ['admin', 'admin.dashboard'], 'nel portale' => ['utente', 'user.dashboard']]);

test('«Esci» butta la chiave: la pagina pubblica dopo l\'uscita, e ogni pagina per ospiti, la cancella', function () {
    $this->actingAs($this->utente)->withHeader('Sec-Fetch-Site', 'same-origin')->get(route('user.dashboard'))->assertOk();
    $this->post(route('logout'))->assertRedirect('/');

    expect($this->get('/')->viewData('page'))->toHaveKey('clearHistory', true)->not->toHaveKey('encryptHistory');
    expect($this->get(route('login'))->viewData('page'))->toHaveKey('clearHistory', true);
    // La pagina di Anna, richiesta di nuovo al server: è ciò che fa «indietro» senza la chiave.
    $this->get(route('user.dashboard'))->assertRedirect(route('login'));
});

test('chi entra dopo ha una cronologia sua, e la prima pagina non la cancella a ogni passo', function () {
    $this->withHeader('Sec-Fetch-Site', 'same-origin');
    $this->get(route('login'))->assertOk();
    $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk();

    expect($this->get(route('admin.dashboard'))->viewData('page'))->toHaveKey('encryptHistory', true)->not->toHaveKey('clearHistory');
});

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Due regole comuni delle azioni in blocco di documenti, anagrafiche, fornitori, utenti e inviti (decisioni 946, 952, 994,
 * 1006 e 1108 (9)):
 *
 * - **Il limite**: al massimo 100 id per volta, la pagina più lunga dell'elenco; 1.000 per «Sposta in» della finestra di
 *   una categoria, che sposta tutti i suoi documenti. Uno in più è un errore del campo, prima di toccare qualcosa.
 * - **Il CSV**: una cella che comincia con «=», «+», «-» o «@» esce con un apostrofo davanti (`FileCsv::cellaSicura`),
 *   così il foglio di calcolo non la legge come una formula. Vale per gli utenti, le anagrafiche e i fornitori.
 *
 * Cosa NON copre: che cosa fa ogni azione (i file di ogni area), il CSV dei condomini (`FornitoriECondominiInBloccoTest.php`).
 */

use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\CategoriaDocumento;
use App\Models\Fornitore;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    Notification::fake();
    Storage::fake('local');

    $this->admin = User::factory()->create(['name' => 'Zeno Amministratore', 'email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
    $this->admin = $this->admin->fresh();
});

/** Le righe del CSV lette come le legge un foglio di calcolo, senza il BOM. @return list<list<string>> */
function ilcRighe(string $csv): array
{
    expect($csv)->toStartWith("\xEF\xBB\xBF");
    $f = fopen('php://memory', 'r+');
    fwrite($f, substr($csv, 3));
    rewind($f);
    $righe = [];
    while (($riga = fgetcsv($f, null, ';', '"', '')) !== false) {
        $righe[] = $riga;
    }
    fclose($f);

    return $righe;
}

/**
 * Le rotte delle azioni in blocco della tappa, con il metodo e i campi che chiedono oltre agli id.
 *
 * @return array<string, array{0: string, 1: string, 2: callable(): array<string, mixed>, 3: callable(): array<string, mixed>}>
 */
function ilcRotte(): array
{
    $categoria = fn () => ['categoria_id' => CategoriaDocumento::firstOrCreate(['name' => 'Verbali'], ['description' => 'Assemblee'])->id];
    $condominio = fn () => ['condominio_id' => \App\Models\Condominio::factory()->create()->id];
    $persona = fn () => ['anagrafica' => Anagrafica::create(['nome' => 'Ada Conti', 'indirizzo' => 'Via Roma 1'])->id];
    $fornitore = fn () => ['fornitore' => Fornitore::create(['ragione_sociale' => 'Idraulica Rossi'])->id];
    $niente = fn () => [];

    return [
        'documenti: approva' => ['post', 'admin.documenti.approva-in-blocco', $niente, $niente],
        'documenti: aggiungi categoria' => ['post', 'admin.documenti.categoria-in-blocco', $niente, $categoria],
        'documenti: sposta in' => ['post', 'admin.documenti.sposta-in-blocco', $niente, $categoria],
        'documenti: ZIP' => ['get', 'admin.documenti.zip-in-blocco', $niente, $niente],
        'documenti: elimina' => ['post', 'admin.documenti.elimina-in-blocco', $niente, $niente],
        'anagrafiche: aggiungi il condominio' => ['post', 'admin.anagrafiche.aggiungi-condominio-in-blocco', $niente, $condominio],
        'anagrafiche: togli il condominio' => ['post', 'admin.anagrafiche.togli-condominio-in-blocco', $niente, $condominio],
        'anagrafiche: CSV' => ['get', 'admin.anagrafiche.esporta-in-blocco', $niente, $niente],
        'documenti della persona: ZIP' => ['get', 'admin.anagrafiche.documenti.zip-in-blocco', $persona, $niente],
        'documenti della persona: pubblica' => ['post', 'admin.anagrafiche.documenti.pubblica-in-blocco', $persona, $niente],
        'documenti della persona: nascondi' => ['post', 'admin.anagrafiche.documenti.nascondi-in-blocco', $persona, $niente],
        'documenti della persona: elimina' => ['post', 'admin.anagrafiche.documenti.elimina-in-blocco', $persona, $niente],
        'fornitori: categoria' => ['post', 'admin.fornitori.categoria-in-blocco', $niente, fn () => ['categoria_id' => null]],
        'fornitori: CSV' => ['get', 'admin.fornitori.esporta-in-blocco', $niente, $niente],
        'documenti del fornitore: ZIP' => ['get', 'admin.fornitori.documenti.zip-in-blocco', $fornitore, $niente],
        'documenti del fornitore: elimina' => ['post', 'admin.fornitori.documenti.elimina-in-blocco', $fornitore, $niente],
        'utenti: sospendi' => ['post', 'utenti.sospendi-in-blocco', $niente, $niente],
        'utenti: riattiva' => ['post', 'utenti.riattiva-in-blocco', $niente, $niente],
        'utenti: invia l\'accesso' => ['post', 'utenti.accesso-in-blocco', $niente, $niente],
        'utenti: CSV' => ['get', 'utenti.esporta-in-blocco', $niente, $niente],
        'inviti: elimina' => ['post', 'inviti.elimina-in-blocco', $niente, $niente],
        'inviti: rinnova' => ['post', 'inviti.rinnova-in-blocco', $niente, $niente],
        'agenda: approva' => ['post', 'admin.eventi.approva-in-blocco', $niente, $niente],
        'agenda: elimina' => ['post', 'admin.eventi.elimina-in-blocco', $niente, $niente],
    ];
}

function ilcChiama($test, string $metodo, string $rotta, array $parametri, array $campi)
{
    return $metodo === 'get'
        ? $test->actingAs($test->admin)->get(route($rotta, [...$parametri, ...$campi]))
        : $test->actingAs($test->admin)->post(route($rotta, $parametri), $campi);
}

it('101 id sono uno di troppo; 100 passano', function (string $metodo, string $rotta, callable $parametri, callable $campi) {
    $parametri = $parametri();
    $campi = $campi();

    ilcChiama($this, $metodo, $rotta, $parametri, ['ids' => range(1000001, 1000101), ...$campi])->assertSessionHasErrors('ids');
    ilcChiama($this, $metodo, $rotta, $parametri, ['ids' => range(1000001, 1000100), ...$campi])->assertSessionDoesntHaveErrors();
})->with(fn () => ilcRotte());

it('«Sposta in» della finestra di una categoria: 1.001 documenti sono uno di troppo; 1.000 passano', function () {
    $da = CategoriaDocumento::create(['name' => 'Verbali', 'description' => 'Assemblee']);
    $a = CategoriaDocumento::create(['name' => 'Bilanci', 'description' => 'Conti']);

    $this->actingAs($this->admin)->post(route('admin.categorie.sposta', $da), ['a' => $a->id, 'ids' => range(1000001, 1001001)])
        ->assertSessionHasErrors('ids');
    $this->actingAs($this->admin)->post(route('admin.categorie.sposta', $da), ['a' => $a->id, 'ids' => range(1000001, 1001000)])
        ->assertSessionDoesntHaveErrors();
});

it('il CSV disinnesca la cella che sembra una formula: utenti, anagrafiche e fornitori', function (string $inizio) {
    $utente = User::factory()->create(['name' => "{$inizio}SOMMA(A1:A9)"]);
    $persona = Anagrafica::create(['nome' => "{$inizio}SOMMA(A1:A9)", 'indirizzo' => 'Via Roma 1']);
    $fornitore = Fornitore::create(['ragione_sociale' => "{$inizio}SOMMA(A1:A9)"]);

    $utenti = ilcRighe($this->actingAs($this->admin)->get(route('utenti.esporta-in-blocco', ['ids' => [$utente->id]]))->assertOk()->streamedContent());
    $persone = ilcRighe($this->actingAs($this->admin)->get(route('admin.anagrafiche.esporta-in-blocco', ['ids' => [$persona->id]]))->assertOk()->streamedContent());
    $fornitori = ilcRighe($this->actingAs($this->admin)->get(route('admin.fornitori.esporta-in-blocco', ['ids' => [$fornitore->id]]))->assertOk()->streamedContent());

    expect($utenti[1][0])->toBe("'{$inizio}SOMMA(A1:A9)")
        ->and($persone[1][0])->toBe("'{$inizio}SOMMA(A1:A9)")
        ->and($fornitori[1][0])->toBe("'{$inizio}SOMMA(A1:A9)");
})->with(['=', '+', '-', '@']);

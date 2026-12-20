<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le azioni in blocco dell'elenco dei condomini (decisione 946), dalla rotta come la pagina:
 *
 * - «Esporta CSV» (`condomini.esporta-in-blocco`): i condomini scelti, con le persone contate. Il CSV è quello di `FileCsv`: BOM, `;`, e la cella che
 *   comincia con `=`, `+`, `-`, `@`, tabulazione o a capo prende un apostrofo davanti, così un foglio di calcolo non la legge come una formula.
 * - Gli elementi scelti passano da `InBloccoRequest`: da 1 a 100 numeri interi positivi; senza «Visualizza condomini» la rotta risponde 403.
 * - «Scrivi una comunicazione» apre «Nuova comunicazione» con i condomini scelti che esistono, in ordine, e nessuna persona.
 */

use App\Enums\Role;
use App\Http\Requests\InBloccoRequest;
use App\Models\Condominio;
use App\Models\User;
use App\Support\InBlocco\FileCsv;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
});

/** Le righe del CSV lette come le legge un foglio di calcolo, senza il BOM. @return list<list<string>> */
function cibRighe(string $csv): array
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

it('esporta il CSV dei condomini scelti, con le persone contate; quelli non scelti restano fuori', function () {
    $aurora = Condominio::factory()->create(['nome' => 'Condominio Aurora', 'codice_fiscale' => '97123456789', 'comune' => 'Torino', 'provincia' => 'TO']);
    Condominio::factory()->create(['nome' => 'Condominio Borea']);

    $risposta = $this->actingAs($this->admin)->get(route('condomini.esporta-in-blocco', ['ids' => [$aurora->id]]))->assertOk();
    expect($risposta->headers->get('content-type'))->toBe('text/csv; charset=UTF-8')
        ->and($risposta->headers->get('content-disposition'))->toContain('condomini.csv');

    $righe = cibRighe($risposta->streamedContent());
    expect($righe)->toHaveCount(2)
        ->and($righe[0])->toBe(['Nome', 'Codice', 'Codice fiscale', 'Indirizzo', 'Email', 'Persone'])
        ->and($righe[1][0])->toBe('Condominio Aurora')
        ->and($righe[1][2])->toBe('97123456789')
        ->and($righe[1][3])->toEndWith('Torino (TO)')
        ->and($righe[1][5])->toBe('0');
});

it('un nome che un foglio di calcolo leggerebbe come formula esce disinnescato', function () {
    $formula = Condominio::factory()->create(['nome' => '=HYPERLINK("http://esempio.invalid";"apri")', 'email' => '@sopra@esempio.it']);

    $righe = cibRighe($this->actingAs($this->admin)->get(route('condomini.esporta-in-blocco', ['ids' => [$formula->id]]))->assertOk()->streamedContent());
    expect($righe[1][0])->toBe('\'=HYPERLINK("http://esempio.invalid";"apri")')
        ->and($righe[1][4])->toBe('\'@sopra@esempio.it');
});

it('le celle che cominciano con =, +, -, @, tabulazione o a capo prendono l\'apostrofo; le altre restano come sono', function (string $valore, string $atteso) {
    expect(FileCsv::cellaSicura($valore))->toBe($atteso);
})->with([
    'uguale' => ['=1+1', "'=1+1"],
    'più' => ['+39 02 123', "'+39 02 123"],
    'meno' => ['-2', "'-2"],
    'chiocciola' => ['@SUM(A1)', "'@SUM(A1)"],
    'tabulazione' => ["\t=1", "'\t=1"],
    'a capo' => ["\r=1", "'\r=1"],
    'un nome qualunque' => ['Condominio Aurora', 'Condominio Aurora'],
    'vuota' => ['', ''],
    'il segno in mezzo' => ['Via Roma 1 - Milano', 'Via Roma 1 - Milano'],
]);

it('gli elementi scelti sono da 1 a 100 numeri interi positivi: altrimenti si rifiuta, senza file', function (array $parametri) {
    $this->actingAs($this->admin)->get(route('condomini.esporta-in-blocco', $parametri))->assertSessionHasErrors();
})->with([
    'nessuno' => [[]],
    'una lista vuota' => [['ids' => []]],
    'più di 100' => [['ids' => range(1, 101)]],
    'un testo' => [['ids' => ['uno']]],
    'lo zero' => [['ids' => [0]]],
]);

it('`InBloccoRequest` vale per ogni elenco: le regole di base, e quelle in più solo sulle rotte che le chiedono', function () {
    $regole = (new InBloccoRequest())->rules();
    expect(array_keys($regole))->toBe(['ids', 'ids.*'])
        ->and($regole['ids'])->toBe(['required', 'array', 'min:1', 'max:100'])
        ->and($regole['ids.*'])->toBe(['integer', 'min:1']);
});

it('senza «Visualizza condomini» la rotta risponde 403, e chi non è entrato va all\'accesso', function () {
    $aurora = Condominio::factory()->create(['nome' => 'Condominio Aurora']);
    $utente = User::factory()->create(['email_verified_at' => now()]);
    $utente->assignRole(Role::UTENTE->value);

    $this->actingAs($utente)->get(route('condomini.esporta-in-blocco', ['ids' => [$aurora->id]]))->assertForbidden();

    auth()->logout();
    $this->get(route('condomini.esporta-in-blocco', ['ids' => [$aurora->id]]))->assertRedirect(route('login'));
});

it('«Scrivi una comunicazione» dai condomini: la nuova comunicazione si apre con quei condomini, in ordine, e nessuna persona scelta', function () {
    $aurora = Condominio::factory()->create(['nome' => 'Condominio Aurora']);
    $borea = Condominio::factory()->create(['nome' => 'Condominio Borea']);

    $this->actingAs($this->admin)->get(route('admin.comunicazioni.create', ['condomini' => [$borea->id, $aurora->id, 999999]]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p
            ->where('precompilata.condomini_ids', [$aurora->id, $borea->id])
            ->where('precompilata.anagrafiche', [])
            ->where('precompilata.subject', '')
            ->etc());
});

it('«Nuova comunicazione» senza condomini scelti, o con nessuno che esiste, si apre vuota come prima', function (array $parametri) {
    $this->actingAs($this->admin)->get(route('admin.comunicazioni.create', $parametri))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('precompilata', null)->etc());
})->with([
    'nessun parametro' => [[]],
    'un condominio che non c\'è' => [['condomini' => [999999]]],
    'un testo' => [['condomini' => ['abc']]],
]);

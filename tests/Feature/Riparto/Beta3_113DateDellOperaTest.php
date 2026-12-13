<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/** La fine di un'opera non cambia ciò che un rendiconto approvato ne ha detto (1.13.0-beta.3, Coda 1038, decisione 1299). La facciata è quella di `opxCaso`. */

use App\Models\Gestionale\RendicontoVersione;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/../Gestionale/GestionaleTestHelpers.php';
require_once __DIR__.'/../Gestionale/LetturaDebitiProva.php';
require_once __DIR__.'/../../Support/Gestionale/ChiusuraDiProva.php';
require_once __DIR__.'/OperaSuPiuAnniScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo(Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']));
    $this->user = User::factory()->create();
    $this->user->assignRole($ruolo);
    $this->withoutVite();
});

/** La facciata con la fine data, e il 2026 terminato con la sua versione approvata. */
function dopCaso($test, ?string $fine, bool $approvato = true): array
{
    $s = opxCaso($test, $fine);
    $test->travelTo('2027-02-01 10:00:00');
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'terminato']);

    return $s + ['versione' => $approvato ? cdpVersione($s['e']->fresh()) : null];
}

/** «Modifica gestione» dal 2027, con i campi di oggi e quelli dati; rende l'avviso se è un rifiuto. */
function dopSalva($test, array $s, array $campi): ?string
{
    $g = $s['facciata']->fresh();
    $risposta = $test->actingAs($test->user)->from('/')->put(route('admin.gestionale.esercizi.gestioni.update', [$s['c'], $s['e27'], $g]), $campi + [
        'nome' => $g->nome, 'descrizione' => 'Facciata', 'tipo' => $g->tipo, 'data_inizio' => substr((string) $g->data_inizio, 0, 10), 'data_fine' => substr((string) $g->data_fine, 0, 10), 'note' => null,
    ])->assertSessionHasNoErrors();
    $m = $risposta->getSession()->get('message');

    return ($m['type'] ?? null) === 'error' ? $m['message'] : null;
}

/** «Chiudi i lavori» o «Riapri i lavori» dal 2027 (Coda 1037: la fine di una straordinaria si scrive solo così); rende l'avviso se è un rifiuto. */
function dopLavori($test, array $s, ?string $chiudi): ?string
{
    $rotta = $chiudi === null ? 'riapri-i-lavori' : 'chiudi-i-lavori';
    $m = $test->actingAs($test->user)->from('/')->post(route('admin.gestionale.esercizi.gestioni.' . $rotta, [$s['c'], $s['e27'], $s['facciata']->fresh()]),
        $chiudi === null ? [] : ['data_fine' => $chiudi])->assertSessionHasNoErrors()->getSession()->get('message');

    return ($m['type'] ?? null) === 'error' ? $m['message'] : null;
}

function dopFine(array $s): ?string
{
    $f = DB::table('gestioni')->where('id', $s['facciata']->id)->value('data_fine');

    return $f === null ? null : substr((string) $f, 0, 10);
}

it('già conguagliata nel 2026 approvato: i lavori non si riaprono, e la fine resta; il nome, le note e l\'inizio si cambiano', function () {
    $s = dopCaso($this, '2026-11-30');
    $frase = '«Facciata» è già conguagliata nel rendiconto 2026, che è approvato: la fine resta il 30/11/2026. Le spese scritte dopo la fine si conguagliano nel loro anno.';

    expect(dopLavori($this, $s, null))->toBe($frase)->and(dopFine($s))->toBe('2026-11-30')
        // Chiusi: per un altro giorno si riaprono prima, e qui non si può.
        ->and(dopLavori($this, $s, '2026-11-29'))->toBe('I lavori di «Facciata» sono già chiusi, il 30/11/2026: per cambiare il giorno riaprili prima.')
        // «Modifica gestione» non tocca la fine di una straordinaria (decisione 1348 (2)), anche se il modulo la manda.
        ->and(dopSalva($this, $s, ['data_fine' => '2027-06-30']))->toBeNull()->and(dopFine($s))->toBe('2026-11-30');
    expect(dopSalva($this, $s, ['nome' => 'Facciata sud', 'note' => 'Verbale del 30/11', 'data_inizio' => '2026-02-01']))->toBeNull()
        ->and(DB::table('gestioni')->where('id', $s['facciata']->id)->first(['nome', 'note']))->toEqual((object) ['nome' => 'Facciata sud', 'note' => 'Verbale del 30/11']);
});

it('in corso nel 2026 approvato: la fine va dopo il 31/12/2026', function (?string $oggi) {
    $s = dopCaso($this, $oggi);
    // Con una fine scritta, che il 2026 approvato dà ancora in corso, i lavori si riaprono: la fine dopo il 2026 si può togliere.
    if ($oggi !== null) {
        expect(dopLavori($this, $s, null))->toBeNull()->and(dopFine($s))->toBeNull();
    }

    expect(dopLavori($this, $s, '2026-12-31'))->toBe('Il rendiconto 2026 è approvato con «Facciata» in corso: la fine va dopo il 31/12/2026, e il conguaglio si fa in quell\'anno. '
        .'Il giorno vero scrivilo nelle note.')
        ->and(dopFine($s))->toBeNull()
        ->and(dopLavori($this, $s, '2027-01-31'))->toBeNull()
        ->and(dopFine($s))->toBe('2027-01-31');
})->with(['con una fine prevista' => ['2027-06-30'], 'senza la fine' => [null]]);

it('il 2026 solo presentato, o con l\'approvazione annullata: i lavori si riaprono e si chiudono con un altro giorno', function () {
    $s = dopCaso($this, '2026-11-30');
    $s['versione']->update(['stato' => RendicontoVersione::PRESENTATA]);
    expect(dopLavori($this, $s, null))->toBeNull()->and(dopLavori($this, $s, '2027-01-31'))->toBeNull()->and(dopFine($s))->toBe('2027-01-31');

    $s['versione']->update(['stato' => RendicontoVersione::ANNULLATA]);
    expect(dopLavori($this, $s, null))->toBeNull()->and(dopLavori($this, $s, '2026-11-30'))->toBeNull()->and(dopFine($s))->toBe('2026-11-30');
});

it('il tipo non si cambia con un anno approvato, e si cambia senza', function () {
    $s = dopCaso($this, '2026-11-30');
    expect(dopSalva($this, $s, ['tipo' => 'ordinaria']))->toBe('Il rendiconto 2026 è approvato con «Facciata» come gestione straordinaria: il tipo non si cambia più. Se serve un\'altra gestione, creane una nuova.')
        ->and(DB::table('gestioni')->where('id', $s['facciata']->id)->value('tipo'))->toBe('straordinaria');

    $s['versione']->delete();
    expect(dopSalva($this, $s, ['tipo' => 'ordinaria']))->toBeNull();
});

it('finita prima di un anno approvato: i lavori non si riaprono', function () {
    $s = dopCaso($this, '2026-11-30', false);
    // Il 2027 approvato con l'opera finita nel 2026, che non è ancora approvato.
    DB::table('esercizi')->where('id', $s['e27']->id)->update(['stato' => 'terminato']);
    $this->travelTo('2028-02-01 10:00:00');
    cdpVersione($s['e27']->fresh());

    expect(dopLavori($this, $s, null))->toBe('Il rendiconto 2027 è approvato con «Facciata» già finita: la fine resta prima del 01/01/2027.')
        ->and(dopFine($s))->toBe('2026-11-30');
});

it('la pagina lo dice prima: il campo della fine spento, o da quando si può scrivere', function () {
    $pagina = fn (array $s) => $this->actingAs($this->user)->get(route('admin.gestionale.esercizi.gestioni.edit', [$s['c'], $s['e27'], $s['facciata']]))->assertOk();

    $s = dopCaso($this, '2027-06-30');
    $pagina($s)->assertInertia(fn (AssertableInertia $p) => $p->where('fine_dell_opera', ['ferma' => false,
        'frase' => 'Il rendiconto 2026 è approvato con i lavori in corso: la fine va dopo il 31/12/2026.'])->etc());

    DB::table('gestioni')->where('id', $s['facciata']->id)->update(['data_fine' => '2026-11-30']);
    $pagina($s)->assertInertia(fn (AssertableInertia $p) => $p->where('fine_dell_opera.ferma', true)->etc());

    $s['versione']->delete();
    $pagina($s)->assertInertia(fn (AssertableInertia $p) => $p->where('fine_dell_opera', null)->etc());
});

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Una gestione ha un piano dei conti solo, e il piano dei conti non cambia gestione finché un piano rate chiede le sue voci.
 *
 * Prima «Riscaldamento», € 3.000,00, si poteva salvare su «Gestione ordinaria», che ha già il suo: la voce «Caldaia» spariva da quelle da mettere a rate,
 * perché i piani rate leggono un piano dei conti per gestione. E spostato su una gestione libera con un piano rate già fatto, la voce tornava da mettere a
 * rate per intero, e il piano in bozza non si ricalcolava più.
 */

use App\Models\Gestionale\PianoConto;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestione;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta53SpesaNegativaScenari.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->user = b52tAdmin();
    b52tSqliteJson();
});

function b7pcGestione(array $s, string $nome): Gestione
{
    $g = Gestione::create(['condominio_id' => $s['c']->id, 'nome' => $nome, 'descrizione' => $nome, 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31', 'tipo' => 'ordinaria', 'attiva' => true]);
    $s['e']->gestioni()->attach($g->id, ['attiva' => true, 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31']);

    return $g;
}

/** La gestione ordinaria con il suo piano dei conti, «Riscaldamento 2026» con «Caldaia» a € 3.000,00, e «Scala B», senza piano dei conti. */
function b7pcScenario($test): array
{
    $ordinaria = b53snBase($test);
    $g = b7pcGestione($ordinaria, 'Riscaldamento 2026');
    $risc = ['g' => $g, 'pc' => PianoConto::create(['gestione_id' => $g->id, 'condominio_id' => $ordinaria['c']->id, 'nome' => 'Riscaldamento', 'descrizione' => 'Riscaldamento'])] + $ordinaria;
    $risc['caldaia'] = b52tVoce($test, $risc, 'Caldaia', 'spesa', '3.000,00', $ordinaria['tabella']);

    return [$ordinaria, $risc, b7pcGestione($ordinaria, 'Scala B')];
}

/** «Salva modifiche» del piano dei conti sulla gestione data: l'errore sul campo, o `null` se è passato. */
function b7pcSalva($test, array $s, int $gestioneId, array $altro = []): ?string
{
    session()->forget(['errors', 'message']);
    $test->actingAs($test->user)->put(route('admin.gestionale.esercizi.piani-conti.update', [$s['c'], $s['e'], $s['pc']]),
        $altro + ['nome' => 'Riscaldamento', 'descrizione' => 'Riscaldamento', 'gestione_id' => $gestioneId]);

    return session('errors')?->first('gestione_id');
}

function b7pcPianoRate($test, array $s, string $stato = 'bozza', array $extra = []): PianoRate
{
    $piano = b52tPiano($test, $s, $extra + ['capitoli_ids' => [$s['caldaia']->id], 'capitoli_config' => [['id' => $s['caldaia']->id, 'importo' => '', 'note' => '']]], 'Rate riscaldamento');
    DB::table('piani_rate')->where('id', $piano->id)->update(['stato' => $stato]);

    return $piano->fresh();
}

it('su una gestione che ha già un piano dei conti il salvataggio è rifiutato, e la voce resta da mettere a rate', function () {
    [$ordinaria, $risc] = b7pcScenario($this);

    expect(b7pcSalva($this, $risc, $ordinaria['g']->id))->toBe("La gestione «{$ordinaria['g']->nome}» ha già il piano dei conti «Piano dei conti 2026», e le voci di un secondo non si "
            .'potrebbero mettere a rate. Scegli una gestione senza piano dei conti.')
        ->and($risc['pc']->fresh()->gestione_id)->toBe($risc['g']->id)
        ->and(b53snSelettore($this, $risc)->has($risc['caldaia']->id))->toBeTrue();
});

it('un piano dei conti nuovo su una gestione che ne ha già uno è rifiutato', function () {
    [$ordinaria, , $libera] = b7pcScenario($this);
    $nuovo = fn (int $gestione) => $this->actingAs($this->user)->post(route('admin.gestionale.esercizi.piani-conti.store', [$ordinaria['c'], $ordinaria['e']]),
        ['nome' => 'Secondo', 'descrizione' => 'Secondo', 'gestione_id' => $gestione]);

    $nuovo($ordinaria['g']->id)->assertSessionHasErrors('gestione_id');
    expect(PianoConto::where('nome', 'Secondo')->exists())->toBeFalse();
    $nuovo($libera->id)->assertSessionHasNoErrors();
    expect(PianoConto::where('nome', 'Secondo')->value('gestione_id'))->toBe($libera->id);
});

it('su una gestione libera, senza piani rate, si sposta', function () {
    [, $risc, $libera] = b7pcScenario($this);

    expect(b7pcSalva($this, $risc, $libera->id))->toBeNull()
        ->and($risc['pc']->fresh()->gestione_id)->toBe($libera->id)
        ->and(b53snSelettore($this, ['g' => $libera] + $risc)->has($risc['caldaia']->id))->toBeTrue();
});

it('con un piano rate che chiede le sue voci non si sposta, e la frase dice la strada', function (string $stato, string $frase) {
    [, $risc, $libera] = b7pcScenario($this);
    b7pcPianoRate($this, $risc, $stato);

    expect(b7pcSalva($this, $risc, $libera->id))->toBe($frase)
        ->and($risc['pc']->fresh()->gestione_id)->toBe($risc['g']->id)
        // Il nome e la descrizione si salvano come prima.
        ->and(b7pcSalva($this, $risc, $risc['g']->id, ['nome' => 'Riscaldamento centrale']))->toBeNull()
        ->and($risc['pc']->fresh()->nome)->toBe('Riscaldamento centrale');
})->with([
    'approvato' => ['approvato', 'La gestione non si cambia finché delle voci di questo piano dei conti sono nel piano «Rate riscaldamento», approvato: riporta prima il piano in bozza dalla '
        .'sua pagina, poi eliminalo e cambia la gestione. Riportandolo in bozza si azzerano il numero del verbale e la nota dell\'approvazione: annotali prima; con delle rate emesse, prima '
        .'vanno annullate le emissioni.'],
    'in bozza' => ['bozza', 'La gestione non si cambia finché delle voci di questo piano dei conti sono nel piano rate «Rate riscaldamento»: elimina prima il piano rate dalla sua pagina, '
        .'poi cambia la gestione e rifallo su quella nuova.'],
]);

it('un piano rate senza righe chiede tutte le voci della gestione: anche lui ferma lo spostamento', function () {
    [, $risc, $libera] = b7pcScenario($this);
    $piano = b7pcPianoRate($this, $risc);
    DB::table('piano_rate_capitoli')->where('piano_rate_id', $piano->id)->delete();

    expect(b7pcSalva($this, $risc, $libera->id))->toContain('nel piano rate «Rate riscaldamento»');
});

it('chi ha già due piani dei conti sulla stessa gestione salva il resto, e può spostare quello che nessun piano rate chiede', function () {
    [$ordinaria, $risc, $libera] = b7pcScenario($this);
    DB::table('piani_conti')->where('id', $risc['pc']->id)->update(['gestione_id' => $ordinaria['g']->id]);
    // Il piano rate della gestione chiede le voci del primo piano dei conti, quello che la gestione legge.
    $piano = b52tPiano($this, $ordinaria, [], 'Ordinario 2026');
    DB::table('piano_rate_capitoli')->where('piano_rate_id', $piano->id)->delete();

    expect(b7pcSalva($this, $risc, $ordinaria['g']->id, ['note' => 'Da spostare']))->toBeNull()
        ->and($risc['pc']->fresh()->note)->toBe('Da spostare')
        ->and(b7pcSalva($this, $risc, $libera->id))->toBeNull()
        ->and($risc['pc']->fresh()->gestione_id)->toBe($libera->id);
});

it('il menu della modifica offre la sua gestione e quelle senza piano dei conti', function () {
    [$ordinaria, $risc, $libera] = b7pcScenario($this);
    $props = b53snProps($this, 'admin.gestionale.esercizi.piani-conti.edit', [$risc['c'], $risc['e'], $risc['pc']]);

    expect(collect($props['gestioni'])->pluck('id')->all())->toEqualCanonicalizing([$risc['g']->id, $libera->id])
        ->not->toContain($ordinaria['g']->id);
});

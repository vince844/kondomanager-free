<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.3, Coda 984: la stagione in un posto solo (`StagioneDelPiano::riconosci`, `stato`, `inCorso`). Una gestione è una stagione se lo dicono le sue
 * date e l'esercizio in cui comincia; i suoi esercizi sono quelli legati con un giorno in comune; in un esercizio è in corso, finita o finita prima.
 *
 * Il caso: riscaldamento dal 15/10/2026 al 15/04/2027, esercizi 2026 e 2027 (`bstCaso`).
 */

use App\Models\Esercizio;
use App\Models\Gestione;
use App\Services\Riparto\StagioneDelPiano;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta3_113StagioneScenario.php';

uses(RefreshDatabase::class);

it('la stagione 15/10/2026–15/04/2027: i suoi due esercizi e l\'esercizio in cui comincia, e la prima ordinaria resta annuale', function () {
    $s = bstCaso($this);
    $r = StagioneDelPiano::riconosci($s['g']->fresh());

    expect($r)->not->toBeNull()
        ->and($r['periodo']->toArray())->toBe(['dal' => '2026-10-15', 'al' => '2027-04-15'])
        ->and(array_map(fn (Esercizio $e) => $e->nome, $r['esercizi']))->toBe(['Esercizio 2026', 'Esercizio 2027'])
        ->and($r['inizio']->nome)->toBe('Esercizio 2026')
        // La prima ordinaria dell'esercizio in cui comincia il riscaldamento: non è una stagione, anche se ha le due date.
        ->and(StagioneDelPiano::riconosci($s['ordinaria']->fresh()))->toBeNull();
});

it('lo stato in ogni esercizio: in corso nel 2026, finita nel 2027, finita prima nel 2028', function () {
    $s = bstCaso($this);
    $e28 = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2028', 'data_inizio' => '2028-01-01', 'data_fine' => '2028-12-31', 'stato' => 'aperto']);
    legaAEsercizio($e28, $s['g']->id);
    $g = $s['g']->fresh();

    $a = StagioneDelPiano::stato($g, $s['es']['2026']);
    $b = StagioneDelPiano::stato($g, $s['es']['2027']);
    $c = StagioneDelPiano::stato($g, $e28);

    expect($a['stato'])->toBe('in_corso')->and(array_map(fn ($e) => $e->nome, $a['esercizi']))->toBe(['Esercizio 2026'])
        ->and($a['data_fine'])->toBe('2027-04-15')->and($a['legata_alla_fine'])->toBeTrue()->and($a['esercizio_della_fine']->nome)->toBe('Esercizio 2027')
        ->and($b['stato'])->toBe('finita')->and(array_map(fn ($e) => $e->nome, $b['esercizi']))->toBe(['Esercizio 2026', 'Esercizio 2027'])
        ->and($c['stato'])->toBe('finita_prima')->and($c['esercizi'])->toBe([])->and($c['esercizio_della_fine']->nome)->toBe('Esercizio 2027')
        ->and(StagioneDelPiano::inCorso($g, $s['es']['2026']))->toBeTrue()
        ->and(StagioneDelPiano::inCorso($g, $s['es']['2027']))->toBeFalse();
});

it('B3 — una gestione riusata, legata al 2025, al 2026 e al 2027: il 2025 e la primavera 2026 non sono suoi', function () {
    $s = bstCaso($this, ['esercizi' => [['2025', '2025-01-01', '2025-12-31'], ['2026', '2026-01-01', '2026-12-31'], ['2027', '2027-01-01', '2027-12-31']]]);
    // Il riscaldamento di sempre, legato anche al 2025 (le sue date sono quelle di oggi: la gestione si riusa).
    legaAEsercizio($s['es']['2025'], $s['g']->id);
    $r = StagioneDelPiano::riconosci($s['g']->fresh());

    expect(array_map(fn (Esercizio $e) => $e->nome, $r['esercizi']))->toBe(['Esercizio 2026', 'Esercizio 2027'])
        ->and($r['inizio']->nome)->toBe('Esercizio 2026')
        ->and(StagioneDelPiano::stato($s['g']->fresh(), $s['es']['2025']))->toBeNull();
});

it('B4 — una gestione con stagione_per_anno resta annuale, anche se le date dicono stagione', function () {
    $s = bstCaso($this);
    DB::table('gestioni')->where('id', $s['g']->id)->update(['stagione_per_anno' => true]);

    expect(StagioneDelPiano::riconosci($s['g']->fresh()))->toBeNull()
        ->and(StagioneDelPiano::stato($s['g']->fresh(), $s['es']['2027']))->toBeNull()
        ->and(StagioneDelPiano::dellaGestione($s['g']->fresh(), $s['es']['2027']))->toBeNull()
        ->and(StagioneDelPiano::inCorso($s['g']->fresh(), $s['es']['2026']))->toBeFalse();
});

it('l\'esercizio a cavallo 01/07–30/06 con la stagione 15/10–15/04 dentro: resta annuale', function () {
    $s = bstCaso($this, ['esercizi' => [['2026/27', '2026-07-01', '2027-06-30']]]);

    expect(StagioneDelPiano::riconosci($s['g']->fresh()))->toBeNull()
        ->and(StagioneDelPiano::stato($s['g']->fresh(), $s['e']))->toBeNull();
});

it('una stagione su tre esercizi, con uno breve nel mezzo: li somma tutti e tre, e finisce nel terzo', function () {
    // Il 2026/27 breve: dal 01/12/2026 al 31/01/2027. La stagione dal 15/11/2026 al 15/02/2027 tocca l'esercizio prima, il breve e quello dopo.
    $s = bstCaso($this, ['stagione' => ['2026-11-15', '2027-02-15'], 'prima_scadenza' => '2026-11-15', 'esercizi' => [['2026', '2026-01-01', '2026-11-30'], ['breve', '2026-12-01', '2027-01-31'], ['2027', '2027-02-01', '2027-12-31']]]);
    $g = $s['g']->fresh();

    expect(array_map(fn (Esercizio $e) => $e->nome, StagioneDelPiano::riconosci($g)['esercizi']))->toBe(['Esercizio 2026', 'Esercizio breve', 'Esercizio 2027'])
        ->and(StagioneDelPiano::stato($g, $s['es']['2026'])['stato'])->toBe('in_corso')
        ->and(StagioneDelPiano::stato($g, $s['es']['breve'])['stato'])->toBe('in_corso')
        ->and(StagioneDelPiano::stato($g, $s['es']['breve'])['esercizi'])->toHaveCount(2)
        ->and(StagioneDelPiano::stato($g, $s['es']['2027'])['stato'])->toBe('finita')
        ->and(StagioneDelPiano::stato($g, $s['es']['2027'])['esercizi'])->toHaveCount(3);
});

it('M8 — una stagione che finisce in un esercizio a cui non è legata lo dice: legata_alla_fine è falso', function () {
    $s = bstCaso($this);
    DB::table('esercizio_gestione')->where('esercizio_id', $s['es']['2027']->id)->where('gestione_id', $s['g']->id)->delete();
    $g = $s['g']->fresh();

    $a = StagioneDelPiano::stato($g, $s['es']['2026']);
    expect($a['stato'])->toBe('in_corso')->and($a['legata_alla_fine'])->toBeFalse()->and($a['esercizio_della_fine']->nome)->toBe('Esercizio 2027');
});

it('una stagione più lunga di un anno, o senza una delle due date, o scritta dentro l\'esercizio, non è una stagione', function () {
    $s = bstCaso($this);
    $g = $s['g'];
    DB::table('gestioni')->where('id', $g->id)->update(['data_fine' => '2027-11-15']);
    expect(StagioneDelPiano::riconosci($g->fresh()))->toBeNull();
    DB::table('gestioni')->where('id', $g->id)->update(['data_fine' => null]);
    expect(StagioneDelPiano::riconosci($g->fresh()))->toBeNull();
    DB::table('gestioni')->where('id', $g->id)->update(['data_fine' => '2026-12-15']);
    expect(StagioneDelPiano::riconosci($g->fresh()))->toBeNull();
});

it('si decide una volta, nell\'esercizio in cui comincia: una ordinaria nuova scritta dopo non fa diventare il riscaldamento «la prima»', function () {
    $s = bstCaso($this);
    // Il riscaldamento ha l'id più basso fra le ordinarie del 2027? No: l'ordinaria è la prima. Si rovescia: la prima ordinaria del 2026 diventa una gestione eliminata dal 2027.
    $nuova = Gestione::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Ordinaria 2027', 'tipo' => 'ordinaria', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31']);
    legaAEsercizio($s['es']['2027'], $nuova->id);
    DB::table('esercizio_gestione')->where('esercizio_id', $s['es']['2027']->id)->where('gestione_id', $s['ordinaria']->id)->delete();

    // Nel 2027 la prima ordinaria per id sarebbe il riscaldamento (l'ordinaria del 2026 non c'è più): la regola nell'esercizio in cui comincia dice ancora «stagione».
    expect(StagioneDelPiano::stato($s['g']->fresh(), $s['es']['2027'])['stato'])->toBe('finita')
        ->and(StagioneDelPiano::dellaGestione($s['g']->fresh(), $s['es']['2027']))->not->toBeNull();
});

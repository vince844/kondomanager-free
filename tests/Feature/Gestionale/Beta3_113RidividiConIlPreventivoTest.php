<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.3, tappa 7, Coda 1009 (decisioni 1233 (4), 1214 e 1352 (4)): «Ridividi con il preventivo del nuovo anno».
 *
 * Il caso: il piano «Rate 2026», fatto nel 2026 con le quattro rate da gennaio ad aprile 2027, chiede «Manutenzione» € 1.000,00 diviso fra Ascensorino € 600,00
 * (Proprietà 600/400) e Cancello € 400,00 (Scale 200/800): Rossi € 440,00 e Verdi € 560,00. Il 2027 si apre con «Parti vuoto» e il piano resta nel 2026. Il preventivo
 * 2027 dà € 500,00 a ciascuna sottovoce: ridiviso, Rossi € 400,00 e Verdi € 600,00, e il totale resta € 1.000,00.
 *
 * Non copre: la forma della finestra (prova vitest) e l'aspetto (prova a video).
 */

use App\Models\Esercizio;
use App\Services\Gestionale\RidivisioneDelPiano;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/Beta51PianoRateScenario.php';
require_once __DIR__ . '/GestionaleTestHelpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    \Illuminate\Support\Facades\Storage::fake('local');
});

/**
 * Il caso della Coda: il piano del 2026 con le rate nel 2027, il 2027 aperto con «Parti vuoto», il preventivo 2027 a € 500,00 e € 500,00.
 *
 * @param  bool  $preventivoUguale  il preventivo 2027 è uguale al 2026 (€ 600,00 e € 400,00): niente da ridividere
 */
function rdcCaso($test, bool $preventivoUguale = false, string $prima = '2027-01-31', ?callable $primaDellApertura = null, ?callable $dopoLApertura = null, int $saldoDiRossi = 0): Beta51Scenario
{
    $test->travelTo('2026-10-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 600, '5' => 400])->tabella('Scale', ['4' => 200, '5' => 800])
        ->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->voce('Ordinaria', 'Manutenzione', 100000, []);
    $s->voce('Ordinaria', 'Ascensorino', 60000, ['Proprietà' => 100]);
    $s->voce('Ordinaria', 'Cancello', 40000, ['Scale' => 100]);
    DB::table('conti')->whereIn('id', [$s->voci['Ascensorino']['conto']->id, $s->voci['Cancello']['conto']->id])->update(['parent_id' => $s->voci['Manutenzione']['conto']->id]);
    $saldo = $saldoDiRossi > 0 ? $s->saldo('rossi', '4', 'Ordinaria', $saldoDiRossi) : null;
    $s->pianoOrdinario('Rate 2026', 'Ordinaria', 4, $prima, 'prima_rata', capitoli: true, applicaSaldi: $saldo !== null);
    DB::table('piano_rate_capitoli')->where('piano_rate_id', $s->piano('Rate 2026')->id)->where('conto_id', '!=', $s->voci['Manutenzione']['conto']->id)->delete();
    $s->genera('Rate 2026', $saldo !== null ? true : false);
    if ($primaDellApertura !== null) {
        $primaDellApertura($s);
    }

    $test->travelTo('2027-02-20 10:00:00');
    $test->actingAs($s->admin)->from('/admin/gestionale/' . $s->c->id . '/esercizi/apertura')->post(route('admin.gestionale.esercizi.apertura.store', [$s->c]), [
        'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'gestioni' => [], 'preventivo' => 'vuoto', 'piani' => [],
    ])->assertSessionHasNoErrors();
    if ($dopoLApertura !== null) {
        $dopoLApertura($s);
    }
    $importi = $preventivoUguale ? [60000, 40000] : [50000, 50000];
    DB::table('conti')->where('id', $s->voci['Ascensorino']['conto']->id)->update(['importo' => $importi[0]]);
    DB::table('conti')->where('id', $s->voci['Cancello']['conto']->id)->update(['importo' => $importi[1]]);

    return $s;
}

function rdcNuovo(Beta51Scenario $s): Esercizio
{
    return Esercizio::where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2027')->firstOrFail();
}

/** Il clic, come lo manda la finestra: la nota e l'impronta delle cifre che mostra (decisione 1365 (1); nessuna se il riquadro non c'è). */
function rdcRidividi($test, Beta51Scenario $s, ?string $nota = null)
{
    $impronta = app(RidivisioneDelPiano::class)->lettura($s->piano('Rate 2026'))['impronta'] ?? null;

    return $test->actingAs($s->admin)->from('/piano')->post(route('admin.gestionale.esercizi.piani-rate.ridividi', [$s->c, $s->e, $s->piano('Rate 2026')]), ['nota' => $nota, 'impronta' => $impronta]);
}

it('1009 — il riquadro c\'è nel caso: Rossi € 440,00 → € 400,00, Verdi € 560,00 → € 600,00, il totale € 1.000,00', function () {
    $s = rdcCaso($this);
    expect($s->somme('Rate 2026'))->toBe(['rossi' => 44000, 'verdi' => 56000]);

    $l = app(RidivisioneDelPiano::class)->lettura($s->piano('Rate 2026'));

    expect($l)->not->toBeNull()
        ->and($l['attuale']['anno'])->toBe('2026')->and($l['nuovo']['anno'])->toBe('2027')->and($l['rate'])->toBe(4)
        ->and($l['totale_uguale'])->toBeTrue()->and($l['totale_oggi'])->toBe(100000)
        ->and(array_column($l['persone'], 'oggi', 'nome'))->each->toBeInt()
        ->and(collect($l['persone'])->map(fn ($p) => [$p['oggi'], $p['dopo'], $p['per_rata']])->all())->toBe([[44000, 40000, 10000], [56000, 60000, 15000]])
        ->and(collect($l['capitoli'][0]['sottovoci'])->map(fn ($v) => [$v['nome'], $v['oggi'], $v['dopo']])->all())->toBe([['Ascensorino', 60000, 50000], ['Cancello', 40000, 50000]]);

    // La pagina del piano riceve la lettura: è ciò che disegna il riquadro.
    $props = $this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.piani-rate.show', [$s->c, $s->e, $s->piano('Rate 2026')]))->assertOk()->viewData('page')['props'];
    expect($props['ridivisione']['totale_dopo'])->toBe(100000)->and($props['ridivisione']['nuovo']['nome'])->toBe('Esercizio 2027');
});

it('1009 — il riquadro non c\'è con la divisione uguale', function () {
    $s = rdcCaso($this, preventivoUguale: true);

    expect(app(RidivisioneDelPiano::class)->lettura($s->piano('Rate 2026')))->toBeNull()
        ->and($this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.piani-rate.show', [$s->c, $s->e, $s->piano('Rate 2026')]))->viewData('page')['props']['ridivisione'])->toBeNull();
});

it('1009 — il riquadro non c\'è con le rate nell\'anno del piano', function () {
    $s = rdcCaso($this, prima: '2026-11-30');

    expect(app(RidivisioneDelPiano::class)->lettura($s->piano('Rate 2026')))->toBeNull();
});

it('1009 — il riquadro non c\'è con un incasso registrato', function () {
    $s = rdcCaso($this, primaDellApertura: function (Beta51Scenario $s) {
        DB::table('rate_quote')->whereIn('rata_id', DB::table('rate')->where('piano_rate_id', $s->piano('Rate 2026')->id)->pluck('id'))->limit(1)->update(['importo_pagato' => 1000]);
    });

    $dove = app(RidivisioneDelPiano::class)->dove($s->piano('Rate 2026'));

    expect(app(RidivisioneDelPiano::class)->lettura($s->piano('Rate 2026')))->toBeNull()->and($dove['motivo'])->toContain('incassi');
});

it('1009 — il riquadro non c\'è con una rata emessa, e il gesto lo rifiuta dal server', function () {
    $s = rdcCaso($this, dopoLApertura: function (Beta51Scenario $s) {
        $s->emetti('Rate 2026', '2027-01-31')->assertSessionHasNoErrors();
    });
    expect($s->aGiornale('rossi'))->toBeGreaterThan(0);

    $dove = app(RidivisioneDelPiano::class)->dove($s->piano('Rate 2026'));
    $prima = DB::table('piani_rate')->where('id', $s->piano('Rate 2026')->id)->value('esercizio_id');
    $r = rdcRidividi($this, $s);

    expect(app(RidivisioneDelPiano::class)->lettura($s->piano('Rate 2026')))->toBeNull()->and($dove['motivo'])->toContain('rate emesse');
    $r->assertSessionHas('message.type', 'error');
    expect(session('message.message'))->toContain('rate emesse');
    expect(DB::table('piani_rate')->where('id', $s->piano('Rate 2026')->id)->value('esercizio_id'))->toBe($prima)
        ->and($s->somme('Rate 2026'))->toBe(['rossi' => 44000, 'verdi' => 56000]);
});

it('1009 — il gesto porta il piano nel 2027 con Rossi € 400,00 e Verdi € 600,00 (somma € 1.000,00), e il registro ha la riga con la nota', function () {
    $s = rdcCaso($this);
    $nuovo = rdcNuovo($s);

    rdcRidividi($this, $s, 'L\'assemblea ha approvato il preventivo 2027')->assertSessionHasNoErrors()->assertRedirect(route('admin.gestionale.esercizi.piani-rate.show', [$s->c, $nuovo, $s->piano('Rate 2026')]));

    expect((int) $s->piano('Rate 2026')->esercizio_id)->toBe((int) $nuovo->id)
        ->and($s->somme('Rate 2026'))->toBe(['rossi' => 40000, 'verdi' => 60000])
        ->and(array_sum($s->somme('Rate 2026')))->toBe(100000)
        ->and(DB::table('rate')->where('piano_rate_id', $s->piano('Rate 2026')->id)->count())->toBe(4);

    $righe = DB::table('registro_modifiche')->where('oggetto_tipo', 'piano_rate')->where('oggetto_id', $s->piano('Rate 2026')->id)->where('riepilogo', 'like', '%ridiviso%')->get();
    expect($righe)->toHaveCount(1)
        ->and($righe[0]->riepilogo)->toContain('Esercizio 2026')->toContain('Esercizio 2027')->toContain('2 condòmini cambiano')
        ->and(json_encode($righe[0], JSON_UNESCAPED_UNICODE))->toContain('L\'assemblea ha approvato il preventivo 2027')->toContain('440,00')->toContain('400,00')->toContain('560,00')->toContain('600,00');

    // Dopo il gesto non c'è più niente da ridividere.
    expect(app(RidivisioneDelPiano::class)->lettura($s->piano('Rate 2026')))->toBeNull();
});

it('1009 — il piano degli addebiti e lo straordinario non si ridividono', function () {
    $s = rdcCaso($this);
    $p = $s->piano('Rate 2026');
    DB::table('piani_rate')->where('id', $p->id)->update(['tipo' => 'straordinario']);

    expect(app(RidivisioneDelPiano::class)->dove($p->fresh())['motivo'])->toContain('ordinario');

    DB::table('piani_rate')->where('id', $p->id)->update(['tipo' => 'ordinario', 'natura' => \App\Models\Gestionale\PianoRate::NATURA_ADDEBITI]);

    expect(app(RidivisioneDelPiano::class)->dove($p->fresh())['motivo'])->toContain('addebiti');
});

/** Le quote del piano per persona, come le chiede adesso (saldi e pregresso compresi). */
function rdcQuote(Beta51Scenario $s): array
{
    return DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $s->piano('Rate 2026')->id)
        ->groupBy('anagrafica_id')->selectRaw('anagrafica_id, SUM(importo) as t')->pluck('t', 'anagrafica_id')->map(fn ($v) => (int) $v)->all();
}

it('1009 — un saldo di € 100,00 assorbito dal piano senza il suo nome: l\'apertura lo terrebbe nel vecchio, e così la ridivisione (nessun riquadro, la frase dice perché)', function () {
    // Rossi: € 440,00 + € 100,00 di saldo = € 540,00. Spostato, il piano non riconoscerebbe più il saldo e lo perderebbe: € 400,00 invece di € 500,00.
    $s = rdcCaso($this, saldoDiRossi: 10000, primaDellApertura: function (Beta51Scenario $s) {
        DB::table('saldi')->where('condominio_id', $s->c->id)->update(['piano_rate_id' => null, 'is_applicato' => 1]);
    });
    expect(rdcQuote($s)[$s->persona('rossi')->id])->toBe(54000);

    $dove = app(RidivisioneDelPiano::class)->dove($s->piano('Rate 2026'));
    $prima = (int) DB::table('piani_rate')->where('id', $s->piano('Rate 2026')->id)->value('esercizio_id');
    $r = rdcRidividi($this, $s);

    expect(app(RidivisioneDelPiano::class)->lettura($s->piano('Rate 2026')))->toBeNull()->and($dove['motivo'])->toContain('saldi')
        ->and(DB::table('piani_rate')->where('id', $s->piano('Rate 2026')->id)->value('esercizio_id'))->toBe($prima)
        ->and(rdcQuote($s)[$s->persona('rossi')->id])->toBe(54000);
    $r->assertSessionHas('message.type', 'error');
});

it('1009 — con il saldo che il piano riconosce, la finestra dice le cifre del piano: Rossi € 540,00 → € 500,00, e dopo il gesto è proprio € 500,00', function () {
    $s = rdcCaso($this, saldoDiRossi: 10000);
    expect(rdcQuote($s)[$s->persona('rossi')->id])->toBe(54000);

    $l = app(RidivisioneDelPiano::class)->lettura($s->piano('Rate 2026'));
    expect($l)->not->toBeNull();
    $rossi = collect($l['persone'])->firstWhere('id', $s->persona('rossi')->id);
    expect([$rossi['oggi'], $rossi['dopo']])->toBe([54000, 50000])
        ->and($l['totale_oggi'])->toBe(array_sum(rdcQuote($s)))->and($l['totale_dopo'])->toBe($l['totale_oggi']);

    rdcRidividi($this, $s)->assertSessionHasNoErrors();

    expect(rdcQuote($s)[$s->persona('rossi')->id])->toBe($rossi['dopo'])->and(array_sum(rdcQuote($s)))->toBe($l['totale_dopo']);
});

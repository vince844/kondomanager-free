<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Saldo;
use App\Services\Gestionale\EstrattoContoDellaPersona;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta59PianoScenari.php';
require_once __DIR__.'/Support/ScenariPassaggi.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = b52tAdmin();
    b52tSqliteJson();
});

it('mantiene il conguaglio del subentro anche con un credito pregresso e rate di importo diverso', function (string $metodo, ?array $pregresso, ?array $pesi) {
    $this->travelTo('2026-01-31 10:00:00');
    $s = b59pScenarioBase($this, '1.200,00');
    $s['unita']['C']->delete();
    $s['unita'] = $s['unita']['A'];
    DB::table('quote_tabella')->where('immobile_id', $s['unita']->id)->update(['valore' => 1000]);
    $venditore = $s['persone']['ugo'];
    $acquirente = $s['persone']['bice'];
    Saldo::create([
        'esercizio_id' => $s['e']->id, 'condominio_id' => $s['c']->id, 'gestione_id' => $s['g']->id,
        'anagrafica_id' => $venditore->id, 'immobile_id' => $s['unita']->id,
        'saldo_iniziale' => -50000, 'origine' => 'manuale', 'is_applicato' => false,
    ]);

    $piano = b59pCreaDallaPagina($this, $s, [
        'numero_rate' => 3, 'metodo_distribuzione' => $metodo,
        ...($pregresso === null ? [] : ['pregresso' => $pregresso]),
        'distribuzione_rate' => $pesi === null ? null : 'percentuali', 'pesi_rate' => $pesi ?? [],
    ]);
    b52tApprova($this, $s, $piano);
    b52tEmetti($this, $s, $piano, 1, notifiche: false);
    expect($piano->rate()->where('numero_rata', 1)->value('stato'))->toBe('emessa');

    $this->travelTo('2026-02-01 10:00:00');
    $riga = (int) DB::table('anagrafica_immobile')->where('immobile_id', $s['unita']->id)->where('anagrafica_id', $venditore->id)->value('id');
    ruRegistra($this, $s, ruPassaggio('vendita', $riga, $acquirente, '2026-02-01', 100) + [
        'ho_letto' => true, 'nota_cancello' => 'Letto il conguaglio dei due proprietari.',
    ]);

    $this->travelTo('2026-03-05 10:00:00');
    $bozze = $piano->rate()->where('stato', 'bozza')->pluck('id')->all();
    $this->actingAs($this->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $piano]), [
        'rate_ids' => $bozze, 'data_emissione' => '2026-03-05', 'invia_notifiche' => false,
    ])->assertSessionHasNoErrors();
    expect($piano->rate()->where('stato', 'bozza')->count())->toBe(0);

    // I 31 giorni del venditore valgono € 101,92, da cui togliere il credito di € 500,00.
    $estratto = app(EstrattoContoDellaPersona::class);
    expect($estratto->ledger($s['c'], $s['e'], $venditore)[1]['saldo_raw'])->toBe(-39808)
        ->and($estratto->ledger($s['c'], $s['e'], $acquirente)[1]['saldo_raw'])->toBe(109808);
})->with([
    'prima rata storica' => ['prima_rata', null],
    'tutte le rate storiche' => ['tutte_rate', null],
    'rata zero storica' => ['rata_zero', null],
    'crediti a esaurimento' => ['rata_zero', ['debiti' => ['modo' => 'rata_zero'], 'crediti' => ['modo' => 'esaurimento']]],
    'crediti sulla terza rata' => ['rata_zero', ['debiti' => ['modo' => 'rata_zero'], 'crediti' => ['modo' => 'rata', 'rata' => 3]]],
])
    ->with(['rate uguali' => [null], '50/25/25' => [[5000, 2500, 2500]], '20/30/50' => [[2000, 3000, 5000]]]);

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta59PianoScenari.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = b52tAdmin();
    b52tSqliteJson();
});

it('usa le scadenze mostrate in anteprima e le quote personalizzate anche al ricalcolo', function (string $modo, array $pesi) {
    $s = b59pScenarioBase($this, '2.400,00');
    $calendario = [
        'gestione_id' => $s['g']->id,
        'numero_rate' => 3,
        'giorno_scadenza' => 30,
        'data_prima_scadenza' => '2026-01-30',
        'recurrence_enabled' => true,
        'recurrence_frequency' => 'MONTHLY',
        'recurrence_interval' => 1,
    ];
    $attese = ['2026-01-30', '2026-02-28', '2026-03-30'];
    $this->actingAs($this->user)->getJson(route('admin.gestionale.esercizi.piani-rate.anteprima-scadenze', [
        'condominio' => $s['c'], 'esercizio' => $s['e'], ...$calendario,
    ]))->assertOk()->assertJsonPath('date', $attese);

    $piano = b59pCreaDallaPagina($this, $s, $calendario + [
        'distribuzione_rate' => $modo,
        'pesi_rate' => $pesi,
    ]);
    $quote = fn () => DB::table('rate_quote')
        ->join('rate', 'rate.id', '=', 'rate_quote.rata_id')
        ->where('rate.piano_rate_id', $piano->id)
        ->where('rate_quote.immobile_id', $s['unita']['A']->id)
        ->orderBy('rate.numero_rata')
        ->pluck('rate_quote.importo')
        ->map(fn ($importo) => (int) $importo)
        ->all();
    expect(b59pScadenze($piano))->toBe($attese)
        ->and($quote())->toBe([60000, 30000, 30000]);

    b59pRicalcola($this, $s, $piano)->assertSessionHasNoErrors();
    expect($quote())->toBe([60000, 30000, 30000]);
})->with([
    ['percentuali', [5000, 2500, 2500]],
    ['importi', [120000, 60000, 60000]],
]);

it('rifiuta una percentuale totale diversa da cento senza creare il piano', function () {
    $s = b59pScenarioBase($this);
    $corpo = b59pCorpoDellaPagina($s, [
        'numero_rate' => 3,
        'recurrence_enabled' => true,
        'distribuzione_rate' => 'percentuali',
        'pesi_rate' => [5000, 2500, 2000],
    ]);
    $this->actingAs($this->user)
        ->post(route('admin.gestionale.esercizi.piani-rate.store', [$s['c'], $s['e']]), $corpo)
        ->assertSessionHasErrors('pesi_rate');
    $this->assertDatabaseMissing('piani_rate', ['nome' => $corpo['nome'], 'gestione_id' => $s['g']->id]);
});

require_once __DIR__.'/Support/ScenariPassaggi.php';

it('divide il pregresso in parti uguali anche con la prima rata al cinquanta per cento', function () {
    $s = ruScenario('tutte_rate', 9000, numeroRate: 3, genera: false);
    $s['piano']->update(['regole_rate' => [
        'modalita' => 'percentuali',
        'rate' => [['peso' => 5000], ['peso' => 2500], ['peso' => 2500]],
    ]]);
    app(\App\Actions\PianoRate\GeneratePianoRateAction::class)
        ->execute($s['piano'], forzaApplicazioneSaldi: true, esercizio: $s['e']);

    $quote = DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')
        ->where('rate.piano_rate_id', $s['piano']->id)->where('rate_quote.anagrafica_id', $s['v']->id)
        ->orderBy('rate.numero_rata')->pluck('rate_quote.importo')->map(fn ($v) => (int) $v)->all();
    expect($quote)->toBe([63000, 33000, 33000]);
});

it('anticipa il preventivo globale nel calendario mensile e salva la distribuzione', function () {
    $s = b59pScenarioBase($this, '500,00');
    $corpo = b59pCorpoDellaPagina($s, [
        'numero_rate' => 3, 'giorno_scadenza' => 30, 'data_prima_scadenza' => '2026-01-30',
        'distribuzione_rate' => 'importi', 'pesi_rate' => [25000, 12500, 12500],
    ]);

    $this->actingAs($this->user)->postJson(route('admin.gestionale.esercizi.piani-rate.anteprima-scadenze', [$s['c'], $s['e']]), $corpo)
        ->assertOk()->assertJsonPath('preventivo_cents', 50000)
        ->assertJsonPath('date', ['2026-01-30', '2026-02-28', '2026-03-30']);
    $piano = b59pCreaDallaPagina($this, $s, $corpo);
    expect($piano->regole_rate)->toBe(['v' => 1, 'modalita' => 'importi', 'rate' => [
        ['peso' => 25000], ['peso' => 12500], ['peso' => 12500],
    ]])->and(b59pScadenze($piano))->toBe(['2026-01-30', '2026-02-28', '2026-03-30']);
});

it('conta allo stesso modo nell’anteprima e nel piano una voce residua e un’entrata', function () {
    $s = b59pScenarioBase($this, '500,01');
    $entrata = b52tVoce($this, $s, 'Entrata del piano', 'entrata', '100,01', $s['tabella']);
    $altro = b59pCreaDallaPagina($this, $s, [
        'nome' => 'Quota già finanziata', 'genera_subito' => false,
        'capitoli_config' => [['id' => $s['spesa']->id, 'importo' => '150,00']],
    ]);
    expect($altro)->not->toBeNull();
    $corpo = b59pCorpoDellaPagina($s, [
        'numero_rate' => 2, 'genera_subito' => false,
        'capitoli_config' => [['id' => $s['spesa']->id], ['id' => $entrata->id]],
        'distribuzione_rate' => 'importi', 'pesi_rate' => [15000, 10000],
    ]);

    $this->actingAs($this->user)->postJson(route('admin.gestionale.esercizi.piani-rate.anteprima-scadenze', [$s['c'], $s['e']]), $corpo)
        ->assertOk()->assertJsonPath('preventivo_cents', 25000);
    $piano = b59pCreaDallaPagina($this, $s, $corpo);
    expect($piano->capitoli()->findOrFail($s['spesa']->id)->pivot->importo)->toEqual(35001);
    expect(array_column($piano->regole_rate['rate'], 'peso'))->toBe([15000, 10000]);
});

it('verifica al centesimo l’importo straordinario sia in anteprima sia al salvataggio', function () {
    $s = b59pScenarioBase($this);
    $esempio = b52tPianoStraordinarioDaFattura($s);
    $fattura = $esempio->fatture()->firstOrFail();
    $esempio->fatture()->detach();
    $esempio->delete();
    $corpo = b59pCorpoDellaPagina($s, [
        'tipo' => 'straordinario', 'numero_rate' => 2, 'genera_subito' => false,
        'tipo_autorizzazione' => 'delibera', 'motivazione_autorizzazione' => 'Delibera di prova',
        'data_delibera_assemblea' => '2026-02-01',
        'fatture_config' => [['id' => $fattura->id, 'importo' => '625,01']],
        'distribuzione_rate' => 'importi', 'pesi_rate' => [40000, 22501],
    ]);

    $this->actingAs($this->user)->postJson(route('admin.gestionale.esercizi.piani-rate.anteprima-scadenze', [$s['c'], $s['e']]), $corpo)
        ->assertOk()->assertJsonPath('preventivo_cents', 62501);
    $piano = b59pCreaDallaPagina($this, $s, $corpo);
    expect((int) $piano->fattureStraordinarie()->firstOrFail()->pivot->importo_collegato)->toBe(62501);
    expect(array_column($piano->regole_rate['rate'], 'peso'))->toBe([40000, 22501]);
});

it('riporta l’errore dei pesi al ricalcolo senza cancellare le rate già generate', function () {
    $s = b59pScenarioBase($this);
    $piano = b59pCreaDallaPagina($this, $s, [
        'numero_rate' => 3, 'distribuzione_rate' => 'percentuali', 'pesi_rate' => [5000, 2500, 2500],
    ]);
    $rate = $piano->rate()->orderBy('id')->pluck('id')->all();
    expect($rate)->toHaveCount(3);
    $piano->update(['numero_rate' => 4]);

    b59pRicalcola($this, $s, $piano)->assertSessionHasErrors([
        'pesi_rate' => 'Il numero di scadenze generate deve coincidere con il numero di rate configurate.',
    ]);
    expect($piano->rate()->orderBy('id')->pluck('id')->all())->toBe($rate);
    expect(array_column($piano->fresh()->regole_rate['rate'], 'peso'))->toBe([5000, 2500, 2500]);
});

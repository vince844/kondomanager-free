<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Gestionale\PianoRate;
use App\Models\Saldo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta59PianoScenari.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = b52tAdmin();
    b52tSqliteJson();
});

function pr80Saldo(array $s, int $importo, string $unita = 'A'): Saldo
{
    return Saldo::create([
        'esercizio_id' => $s['e']->id, 'condominio_id' => $s['c']->id, 'gestione_id' => $s['g']->id,
        'anagrafica_id' => $s['persone']['ugo']->id, 'immobile_id' => $s['unita'][$unita]->id,
        'saldo_iniziale' => $importo, 'origine' => 'manuale', 'is_applicato' => false,
    ]);
}

function pr80Quote(PianoRate $piano, array $s, string $unita = 'A'): Collection
{
    return DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')
        ->where('rate.piano_rate_id', $piano->id)
        ->where('rate_quote.anagrafica_id', $s['persone']['ugo']->id)
        ->where('rate_quote.immobile_id', $s['unita'][$unita]->id)
        ->orderBy('rate.numero_rata')->get(['rate.numero_rata', 'rate_quote.*'])->map(function ($quota) {
            $importi = json_decode($quota->regole_calcolo, true, flags: JSON_THROW_ON_ERROR)['importi'];
            return (object) (get_object_vars($quota) + $importi);
        });
}

it('PR 80 scala il credito per unita e conserva il residuo sull ultima rata', function (string $spesa, int $credito, array $attese) {
    $s = b59pScenarioBase($this, $spesa);
    DB::table('anagrafica_immobile')->where('immobile_id', $s['unita']['C']->id)->update(['anagrafica_id' => $s['persone']['ugo']->id]);
    pr80Saldo($s, -$credito);

    $regole = ['debiti' => ['modo' => 'rata_zero'], 'crediti' => ['modo' => 'esaurimento']];
    $piano = b59pCreaDallaPagina($this, $s, ['numero_rate' => 3, 'pregresso' => $regole]);
    $quote = pr80Quote($piano, $s);
    $altro = pr80Quote($piano, $s, 'C');

    expect($piano->regole_rate['pregresso'])->toEqual($regole)
        ->and($quote->pluck('importo')->all())->toBe($attese)
        ->and($quote->sum('saldo_usato'))->toBe(-$credito)
        ->and($quote->pluck('quota_pura_gestione')->all())->toBe($altro->pluck('quota_pura_gestione')->all())
        ->and($altro->sum('saldo_usato'))->toBe(0);
})->with([
    'credito esaurito sulla seconda' => ['1.800,00', 40000, [0, 20000, 30000]],
    'credito residuo sull ultima' => ['600,00', 45000, [0, 0, -15000]],
]);

it('PR 80 distribuisce debito e credito della stessa persona e unita separatamente', function () {
    $s = b59pScenarioBase($this, '700,02');
    pr80Saldo($s, 20000);
    pr80Saldo($s, -8000);
    $piano = b59pCreaDallaPagina($this, $s, [
        'numero_rate' => 3,
        'pregresso' => ['debiti' => ['modo' => 'tutte_rate'], 'crediti' => ['modo' => 'esaurimento']],
    ]);

    $quote = pr80Quote($piano, $s);
    expect($quote->pluck('importo')->all())->toBe([10334, 18334, 18333])
        ->and($quote->pluck('quota_pura_gestione')->all())->toBe([11667, 11667, 11667]);
});

it('PR 80 fissa la rata del debito e la rata zero contiene solo il credito', function () {
    $s = b59pScenarioBase($this);
    $debito = pr80Saldo($s, 8000);
    $credito = pr80Saldo($s, -8000);
    $piano = b59pCreaDallaPagina($this, $s, [
        'numero_rate' => 3, 'distribuzione_rate' => 'percentuali', 'pesi_rate' => [5000, 2500, 2500],
        'pregresso' => ['debiti' => ['modo' => 'rata', 'rata' => 3], 'crediti' => ['modo' => 'rata_zero']],
    ]);

    foreach ([false, true] as $ricalcola) {
        if ($ricalcola) {
            $this->actingAs($this->user)->post(route('admin.gestionale.esercizi.piani-rate.regenerate', [$s['c'], $s['e'], $piano]))
                ->assertSessionHasNoErrors();
        }

        $quote = pr80Quote($piano, $s);
        expect($quote->pluck('numero_rata')->all())->toBe([0, 1, 2, 3])
            ->and($quote->pluck('quota_pura_gestione')->all())->toBe([0, 30000, 15000, 15000])
            ->and($quote->pluck('saldo_usato')->all())->toBe([-8000, 0, 0, 8000])
            ->and($debito->fresh()->piano_rate_id)->toBe($piano->id)
            ->and($credito->fresh()->piano_rate_id)->toBe($piano->id);
    }
});

it('PR 80 valida le regole del pregresso nella rotta di creazione del piano', function (array $debiti, string $campo) {
    $s = b59pScenarioBase($this);
    $corpo = b59pCorpoDellaPagina($s, [
        'numero_rate' => 3,
        'pregresso' => ['debiti' => $debiti, 'crediti' => ['modo' => 'rata_zero']],
    ]);

    $this->actingAs($this->user)->post(route('admin.gestionale.esercizi.piani-rate.store', [$s['c'], $s['e']]), $corpo)
        ->assertSessionHasErrors("pregresso.debiti.$campo");
})->with([
    'esaurimento solo crediti' => [['modo' => 'esaurimento'], 'modo'],
    'rata obbligatoria' => [['modo' => 'rata'], 'rata'],
    'rata oltre il piano' => [['modo' => 'rata', 'rata' => 4], 'rata'],
]);

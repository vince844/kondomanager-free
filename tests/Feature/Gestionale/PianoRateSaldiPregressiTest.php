<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Actions\PianoRate\GenerateSaldiAction;
use App\Models\Gestionale\PianoRate;
use App\Models\Saldo;
use App\Services\Gestionale\EstrattoContoDellaPersona;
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
    return pr80QuoteDelPiano($piano)
        ->where('anagrafica_id', $s['persone']['ugo']->id)
        ->where('immobile_id', $s['unita'][$unita]->id)->values();
}

function pr80QuoteDelPiano(PianoRate $piano): Collection
{
    return DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')
        ->where('rate.piano_rate_id', $piano->id)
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

it('PR 80 mantiene la spesa per persona, unita e rata con tutte le coppie di regole', function (?array $pesi) {
    $s = b59pScenarioBase($this, '1.200,02');
    pr80Saldo($s, 20000);
    pr80Saldo($s, -8000);
    $rataZero = ['modo' => 'rata_zero'];
    $piano = b59pCreaDallaPagina($this, $s, [
        'numero_rate' => 3,
        'distribuzione_rate' => $pesi === null ? null : 'percentuali',
        'pesi_rate' => $pesi ?? [],
        'pregresso' => ['debiti' => $rataZero, 'crediti' => $rataZero],
    ]);
    $spesaPerRata = fn (Collection $quote) => $quote->where('numero_rata', '>', 0)
        ->mapWithKeys(fn ($q) => ["$q->anagrafica_id|$q->immobile_id|$q->numero_rata" => $q->quota_pura_gestione])
        ->sortKeys()->all();
    $baseline = $spesaPerRata(pr80QuoteDelPiano($piano));
    expect($baseline)->toHaveCount(6);

    $modiDebito = ['rata_zero', 'prima_rata', 'tutte_rate', 'rata'];
    $modiCredito = [...$modiDebito, 'esaurimento'];
    $regola = fn (string $modo, int $rata) => $modo === 'rata' ? compact('modo', 'rata') : compact('modo');
    foreach ($modiDebito as $debiti) {
        foreach ($modiCredito as $crediti) {
            $piano->update([
                'metodo_distribuzione' => $debiti === 'rata' ? 'prima_rata' : $debiti,
                'regole_rate' => array_replace($piano->regole_rate, [
                    'pregresso' => ['debiti' => $regola($debiti, 3), 'crediti' => $regola($crediti, 2)],
                ]),
            ]);
            $this->actingAs($this->user)->post(route('admin.gestionale.esercizi.piani-rate.regenerate', [$s['c'], $s['e'], $piano]))
                ->assertSessionHasNoErrors();

            $quote = pr80QuoteDelPiano($piano);
            $aZero = $quote->where('numero_rata', 0);
            $caso = "Debiti $debiti, crediti $crediti";
            expect($aZero->count())->toBe((int) ($debiti === 'rata_zero' || $crediti === 'rata_zero'), $caso)
                ->and($aZero->pluck('quota_pura_gestione')->unique()->all())->toBe($aZero->isEmpty() ? [] : [0], $caso)
                ->and($spesaPerRata($quote))->toBe($baseline, $caso);
        }
    }
})->with(['rate uguali' => [null], '50/25/25' => [[5000, 2500, 2500]]]);

it('PR 80 conserva i saldi compensati del venditore senza creare credito o movimenti di emissione', function (string $modo, int $numeroRata) {
    $this->travelTo('2026-01-31 10:00:00');
    $s = b59pScenarioBase($this);
    $venditore = $s['persone']['ugo'];
    $unita = $s['unita']['A']->id;
    DB::table('anagrafica_immobile')->where('immobile_id', $unita)->where('anagrafica_id', $venditore->id)
        ->update(['data_fine' => '2025-12-31']);
    b59pCensisci($s, 'A', 'bice');
    DB::table('anagrafica_immobile')->where('immobile_id', $unita)->where('anagrafica_id', $s['persone']['bice']->id)
        ->update(['data_inizio' => '2026-01-01']);

    $debito = pr80Saldo($s, 10000);
    $credito = pr80Saldo($s, -10000);
    $piano = b59pCreaDallaPagina($this, $s, [
        'numero_rate' => 3,
        'pregresso' => ['debiti' => ['modo' => $modo], 'crediti' => ['modo' => $modo]],
        'accetta_destinatari' => true,
        'nota_destinatari' => 'Spesa attribuita al nuovo proprietario.',
    ]);
    expect($piano)->not->toBeNull();
    $quote = pr80Quote($piano, $s);
    $rata = b52tRata($piano, $numeroRata);
    expect($quote)->toHaveCount(1)
        ->and($quote->first()->rata_id)->toBe($rata)
        ->and($quote->first()->importo)->toBe(0)
        ->and($quote->first()->quota_pura_gestione)->toBe(0);
    $dettagli = json_decode($quote->first()->regole_calcolo, true, flags: JSON_THROW_ON_ERROR)['dettagli_saldo'];
    expect(array_column($dettagli, 'quota_nella_rata', 'saldo_origine_id'))->toBe([$debito->id => 10000, $credito->id => -10000])
        ->and($debito->fresh()->piano_rate_id)->toBe($piano->id)
        ->and($credito->fresh()->piano_rate_id)->toBe($piano->id);

    b52tApprova($this, $s, $piano);
    b52tEmetti($this, $s, $piano, $numeroRata, notifiche: false);
    if ($numeroRata === 1) {
        // La rata con la spesa dell'acquirente viene davvero emessa.
        expect($piano->rate()->whereKey($rata)->value('stato'))->toBe('emessa');
    }

    [$righe, $stats] = app(EstrattoContoDellaPersona::class)->ledger($s['c'], $s['e'], $venditore);
    expect(DB::table('righe_scritture')->where('rata_id', $rata)->where('anagrafica_id', $venditore->id)->exists())->toBeFalse()
        ->and(collect($righe)->where('tipo_movimento', 'emissione_rata'))->toBeEmpty()
        ->and($stats['saldo_raw'])->toBe(0)
        ->and($stats['credito_disponibile_raw'])->toBe(0)
        ->and($stats['credito_lordo_raw'])->toBe(0);

    expect(pr80Quote($piano, $s)->first()->stato)->toBe('pagata');
})->with(['prima rata' => ['prima_rata', 1], 'rata zero' => ['rata_zero', 0]]);

it('PR 80 rilegge le quote di un saldo solidale sulla rata scelta con due comproprietari', function () {
    $s = b59pScenarioBase($this);
    b59pCensisci($s, 'A', 'bice');
    DB::table('anagrafica_immobile')->where('immobile_id', $s['unita']['A']->id)->update(['quota' => 50]);
    $saldo = pr80Saldo($s, 30000);
    $saldo->update(['anagrafica_id' => null]);
    pr80Saldo($s, 1000);

    $piano = b59pCreaDallaPagina($this, $s, [
        'numero_rate' => 3,
        'pregresso' => ['debiti' => ['modo' => 'rata', 'rata' => 3], 'crediti' => ['modo' => 'rata_zero']],
    ]);
    $parti = [$s['persone']['ugo']->id => 15000, $s['persone']['bice']->id => 15000];
    $quote = pr80QuoteDelPiano($piano)->where('immobile_id', $s['unita']['A']->id)->where('saldo_usato', '!=', 0);
    expect($quote->pluck('numero_rata')->all())->toBe([3, 3])
        ->and($quote->pluck('saldo_usato', 'anagrafica_id')->sortKeys()->all())
        ->toBe([$s['persone']['ugo']->id => 16000, $s['persone']['bice']->id => 15000])
        ->and(app(GenerateSaldiAction::class)->pregressoDelleUnita($piano))->toBe([$saldo->id => $parti]);
});

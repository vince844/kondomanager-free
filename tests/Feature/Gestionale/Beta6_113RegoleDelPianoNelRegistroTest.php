<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le due regole dei saldi degli anni prima, una per i debiti e una per i crediti (PR 86, Coda 782), si leggono dopo la creazione del piano: nella riga
 * «creata» del registro delle modifiche e nella scheda del piano. Prima la riga diceva «Metodo di distribuzione: Somma alla prima rata» con i debiti in
 * «Una rata a scelta», e la regola dei crediti non c'era (`regole_rate` era fra i campi esclusi); la scheda non diceva niente.
 */

use App\Http\Resources\Gestionale\PianiRate\PianoRateResource;
use App\Models\Gestionale\PianoRate;
use App\Models\Saldo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta59PianoScenari.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = b52tAdmin();
    b52tSqliteJson();
});

/** I campi della riga «creata» del piano nel registro: etichetta => testo. */
function regoleNelRegistro(PianoRate $piano): array
{
    $riga = DB::table('registro_modifiche')->where('oggetto_tipo', 'piano_rate')->where('oggetto_id', $piano->id)->where('azione', 'creata')->orderBy('id')->first();

    return collect(json_decode((string) $riga?->campi, true) ?? [])->mapWithKeys(fn (array $c) => [$c['etichetta'] => $c['dopo']])->all();
}

function regoleUnSaldo(array $s, int $importo): void
{
    Saldo::create(['esercizio_id' => $s['e']->id, 'condominio_id' => $s['c']->id, 'gestione_id' => $s['g']->id, 'anagrafica_id' => $s['persone']['ugo']->id,
        'immobile_id' => $s['unita']['A']->id, 'saldo_iniziale' => $importo, 'origine' => 'manuale', 'is_applicato' => false]);
}

it('debiti in «Una rata a scelta», la rata 3, e crediti «A esaurimento»: il registro e la scheda dicono le due regole, non «Somma alla prima rata»', function () {
    $s = b59pScenarioBase($this);
    regoleUnSaldo($s, 8000);
    regoleUnSaldo($s, -5000);
    $piano = b59pCreaDallaPagina($this, $s, ['numero_rate' => 3, 'distribuzione_rate' => 'percentuali', 'pesi_rate' => [5000, 2500, 2500],
        'pregresso' => ['debiti' => ['modo' => 'rata', 'rata' => '3'], 'crediti' => ['modo' => 'esaurimento']]]);
    $frase = 'Debiti pregressi: «Una rata a scelta», la rata 3 · Crediti pregressi: «A esaurimento»';

    $campi = regoleNelRegistro($piano);
    expect($campi['Distribuzione dei saldi pregressi'] ?? null)->toBe($frase)
        ->and($campi)->not->toHaveKey('Metodo di distribuzione')
        ->and($piano->regole_rate['pregresso']['debiti'])->toBe(['modo' => 'rata', 'rata' => 3])
        ->and($piano->regole_rate['modalita'])->toBe('percentuali')
        ->and((new PianoRateResource($piano))->toArray(request())['regole_pregresso'])->toBe($frase);
});

it('un piano con «Rata 0» su tutte e due non manda le regole: il registro dice il metodo come prima, e la scheda niente', function () {
    $s = b59pScenarioBase($this);
    regoleUnSaldo($s, 8000);
    $piano = b59pCreaDallaPagina($this, $s, ['numero_rate' => 3]);

    $campi = regoleNelRegistro($piano);
    expect($campi['Metodo di distribuzione'] ?? null)->toBe('Crea rata separata (Rata 0)')
        ->and($campi)->not->toHaveKey('Distribuzione dei saldi pregressi')
        ->and((new PianoRateResource($piano))->toArray(request())['regole_pregresso'])->toBeNull();
});

it('le sole percentuali delle rate in `regole_rate` non fanno una riga nel registro: le dice il gesto', function () {
    $s = b59pScenarioBase($this);
    $piano = b59pCreaDallaPagina($this, $s, ['numero_rate' => 3, 'distribuzione_rate' => 'percentuali', 'pesi_rate' => [5000, 2500, 2500]]);

    expect(regoleNelRegistro($piano))->not->toHaveKey('Distribuzione dei saldi pregressi')
        ->and(PianoRate::regolePregressoInParole($piano->regole_rate))->toBeNull();
});

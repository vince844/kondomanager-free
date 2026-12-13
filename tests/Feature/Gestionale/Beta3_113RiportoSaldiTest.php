<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.3, tappa 4a: le righe di riporto che scrive la chiusura dell'esercizio non si toccano a mano, e contano come un debito qualunque.
 * Cifre in centesimi; segno positivo = debito.
 */

use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Saldo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/Beta52VoceEntrataScenari.php';
require_once __DIR__.'/Beta3_113StagioneScenario.php';
require_once __DIR__.'/../../Support/Gestionale/ChiusuraDiProva.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
});

/** Il caso con una riga di riporto di € 300,00 per Bianchi, scritta dalla chiusura del 2026. */
function brsSaldi($test): array
{
    $s = bstCaso($test, ['stagione' => ['2026-01-01', '2026-12-31'], 'rate' => 4, 'prima_scadenza' => '2026-02-15', 'preventivo' => 240000]);
    $chiusura = cdpChiusura($s['e26'], $s['e27']);
    $saldo = cdpSaldo($chiusura, (int) $s['g']->id, (int) $s['persone']['bianchi']->id, (int) $s['immobili']['B']->id, 30000);

    return $s + ['chiusura' => $chiusura, 'saldo' => $saldo];
}

it('la riga del riporto non si modifica, non si sblocca, non si elimina: una frase sola dal modello', function () {
    $s = brsSaldi($this);
    $frase = $s['saldo']->fresh()->fraseDelRiporto();
    expect($frase)->toContain('Annulla l\'approvazione')->and($frase)->toContain('Rifai le scelte');

    $this->actingAs($this->user)->put(route('admin.gestionale.saldi.update', [$s['c'], $s['saldo']]), ['saldo_iniziale' => '100.00'])->assertSessionHasErrors();
    $this->actingAs($this->user)->post(route('admin.gestionale.saldi.sblocca', [$s['c'], $s['saldo']]))->assertSessionHasErrors('saldo');
    $this->actingAs($this->user)->delete(route('admin.gestionale.saldi.destroy', [$s['c'], $s['saldo']]))->assertSessionHasErrors('saldo');

    expect((int) Saldo::find($s['saldo']->id)->saldo_iniziale)->toBe(30000);
});

it('la riga del riporto non occupa il posto di un saldo manuale', function () {
    $s = brsSaldi($this);
    expect(Saldo::postoOccupato((int) $s['e27']->id, (int) $s['g']->id, (int) $s['immobili']['B']->id, (int) $s['persone']['bianchi']->id)->where('id', $s['saldo']->id)->exists())->toBeFalse();
});

it('un\'unità o una persona con una riga del riporto non si elimina', function () {
    $s = brsSaldi($this);
    $this->user->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('Modifica condomini', 'web'));
    $this->actingAs($this->user)->delete(route('admin.gestionale.immobili.destroy', [$s['c'], $s['immobili']['B']]));
    expect(session('message.type') ?? session('message')['type'] ?? null)->toBe('error')
        ->and(DB::table('immobili')->where('id', $s['immobili']['B']->id)->exists())->toBeTrue()
        ->and(Saldo::find($s['saldo']->id))->not->toBeNull();
});

it('il piano del 2027 prende il riporto di € 300,00 nella rata zero, senza altro codice', function () {
    $s = brsSaldi($this);
    $this->travelTo('2027-01-10 10:00:00');
    $piano27 = \App\Models\Gestionale\PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'nome' => 'Riscaldamento 2027',
        'stato' => 'approvato', 'tipo' => 'ordinario', 'numero_rate' => 4, 'giorno_scadenza' => 15, 'data_prima_scadenza' => '2027-02-15', 'metodo_distribuzione' => 'rata_zero', 'applica_saldi' => true]);
    app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($piano27, forzaApplicazioneSaldi: true, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $s['e27']);

    $rataZero = (int) DB::table('rate')->where('piano_rate_id', $piano27->id)->where('numero_rata', 0)->value('id');
    $quota = (int) DB::table('rate_quote')->where('rata_id', $rataZero)->where('anagrafica_id', $s['persone']['bianchi']->id)->sum('importo');
    expect($quota)->toBe(30000);
});

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La chiusura dell'esercizio con le due regole dei saldi degli anni prima, una per i debiti e una per i crediti (PR 86, Coda 782): il conguaglio di una
 * chiusura sta nella rata dove il piano lo ha messo, per il giornale («Conguagli passati alla rata N», all'emissione) e per l'estratto conto della
 * persona (Coda 1119, `ScrittureDiChiusura::saldiDelleChiusureNelPiano`). Prima la chiusura lo cercava con il solo `metodo_distribuzione`, che dice la
 * regola dei debiti, e «Una rata a scelta» vi si salva come «prima rata». I quattro casi sono quelli della revisione della PR 86
 * (`docs/riferimenti/beta6_1_13_lavori/pr86/revisione.md`): il 2026 chiuso e riportato, il piano del 2027 in tre rate da € 400,00 per Bianchi
 * (€ 200,00 a testa quando nel palazzo c'è anche Rossi).
 */

use App\Actions\PianoRate\GeneratePianoRateAction;
use App\Models\Gestionale\PianoRate;
use App\Models\User;
use App\Services\Gestionale\Esercizi\ScrittureDiChiusura;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/GestionaleTestHelpers.php';
require_once __DIR__.'/LetturaDebitiProva.php';
require_once __DIR__.'/../../Support/Gestionale/ChiusuraDiProva.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $permesso = Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']);
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo($permesso);
    $this->user = User::factory()->create();
    $this->user->assignRole($ruolo);
});

/**
 * Il 2026 di un palazzo con le persone di `$saldi` (chi => [unità, conguaglio in centesimi]), tutto pagato, chiuso con quei conguagli e riportato; poi il
 * piano del 2027 in tre rate con le due regole, generato.
 */
function dueRegole($test, array $saldi, array $pregresso, string $metodo): array
{
    $test->travelTo('2026-11-20 10:00:00');
    $unita = [];
    foreach ($saldi as $chi => [$u]) {
        $unita[$u] = [$chi, 1000];
    }
    $s = lcdScenario($unita, 4, 'tutte_rate', [], 120000, '2026-02-15', 15);
    lcdEmetti($test, $s, [1, 2, 3, 4], '2026-11-20');
    $perRata = intdiv(30000, count($saldi));
    foreach (array_keys($saldi) as $chi) {
        foreach ([1, 2, 3, 4] as $n) {
            lcdIncassa($test, $s, $chi, [lcdQuota($s, $chi, $n) => $perRata], '2026-11-20');
        }
    }
    $e27 = apriIl2027((int) $s['c']->id, (int) $s['g']->id, (int) $s['e']->id, 'terminato');
    $test->travelTo('2027-01-15 10:00:00');
    $chiusura = cdpChiusura($s['e']->fresh(), $e27);
    $righe = [];
    foreach ($saldi as $chi => [$u, $importo]) {
        $persona = (int) $s['persone'][$chi]->id;
        $saldo = cdpSaldo($chiusura, (int) $s['g']->id, $persona, (int) $s['immobili'][$u]->id, $importo);
        $righe[] = ['anagrafica_id' => $persona, 'immobile_id' => (int) $s['immobili'][$u]->id, 'gestione_id' => (int) $s['g']->id,
            'gestione_di_arrivo' => (int) $s['g']->id, 'totale' => $importo, 'saldo_id' => (int) $saldo->id, 'letta_il' => '2027-01-15'];
    }
    $chiusura->forceFill(['righe' => ['persone' => $righe], 'riportata_il' => '2027-01-15 10:00:00'])->save();
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'approvato']);

    $piano = PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $e27->id, 'nome' => 'Preventivo 2027',
        'stato' => 'approvato', 'tipo' => 'ordinario', 'numero_rate' => 3, 'giorno_scadenza' => 15, 'data_prima_scadenza' => '2027-02-15', 'metodo_distribuzione' => $metodo,
        'applica_saldi' => true, 'regole_rate' => ['v' => 1, 'pregresso' => $pregresso]]);
    app(GeneratePianoRateAction::class)->execute($piano, forzaApplicazioneSaldi: true, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $e27);
    $test->travelTo('2027-03-20 10:00:00');

    return $s + ['piano27' => $piano->fresh(), 'e27' => $e27];
}

/** Le quote del piano del 2027 di una persona: numero della rata => centesimi. */
function dueRegoleQuote(array $s, string $chi): array
{
    return DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $s['piano27']->id)
        ->where('rate_quote.anagrafica_id', $s['persone'][$chi]->id)->orderBy('rate.numero_rata')
        ->pluck('rate_quote.importo', 'rate.numero_rata')->map(fn ($i) => (int) $i)->all();
}

/** Ciò che l'estratto conto legge: i saldi delle chiusure nel piano, persona => [numero della rata => centesimi]. */
function dueRegoleEstratto(array $s): array
{
    $nomi = collect($s['persone'])->mapWithKeys(fn ($p, $chi) => [(int) $p->id => $chi])->all();
    $esito = [];
    foreach (ScrittureDiChiusura::saldiDelleChiusureNelPiano((int) $s['piano27']->id) as $p) {
        $esito[$nomi[$p['anagrafica_id']]][$p['numero_rata']] = ($esito[$nomi[$p['anagrafica_id']]][$p['numero_rata']] ?? 0) + $p['importo'];
    }
    ksort($esito);

    return $esito;
}

function dueRegoleEmetti($test, array $s, array $numeri): void
{
    $rate = DB::table('rate')->where('piano_rate_id', $s['piano27']->id)->whereIn('numero_rata', $numeri)->pluck('id')->map(fn ($id) => (int) $id)->all();
    $test->actingAs($test->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $s['piano27']]),
        ['rate_ids' => $rate, 'data_emissione' => '2027-03-20', 'invia_notifiche' => false])->assertSessionHasNoErrors();
}

/** Il giornale: i conguagli passati alle rate, persona => [numero della rata => centesimi tolti dai crediti verso i condòmini]. */
function dueRegoleGiornale(array $s): array
{
    $nomi = collect($s['persone'])->mapWithKeys(fn ($p, $chi) => [(int) $p->id => $chi])->all();
    $numeri = DB::table('rate')->where('piano_rate_id', $s['piano27']->id)->pluck('numero_rata', 'id')->all();
    $esito = [];
    foreach (DB::table('righe_scritture as rs')->join('scritture_contabili as sc', 'sc.id', '=', 'rs.scrittura_id')->whereNull('sc.deleted_at')
        ->where('sc.causale', 'like', 'Conguagli passati alla rata%')->whereNotNull('rs.anagrafica_id')
        ->get(['rs.anagrafica_id', 'rs.riferimento_id', 'rs.tipo_riga', 'rs.importo']) as $r) {
        $n = (int) $numeri[(int) $r->riferimento_id];
        $esito[$nomi[(int) $r->anagrafica_id]][$n] = ($esito[$nomi[(int) $r->anagrafica_id]][$n] ?? 0) + ($r->tipo_riga === 'avere' ? (int) $r->importo : -(int) $r->importo);
    }

    return $esito;
}

it('debiti in «Una rata a scelta», la rata 3: il conguaglio di € 300,00 sta nella rata 3, nell\'estratto conto e nel giornale', function () {
    $s = dueRegole($this, ['bianchi' => ['B', 30000]], ['debiti' => ['modo' => 'rata', 'rata' => 3], 'crediti' => ['modo' => 'rata_zero']], 'prima_rata');

    expect(dueRegoleQuote($s, 'bianchi'))->toBe([1 => 40000, 2 => 40000, 3 => 70000])
        ->and(dueRegoleEstratto($s))->toBe(['bianchi' => [3 => 30000]]);

    dueRegoleEmetti($this, $s, [1, 2, 3]);
    expect(dueRegoleGiornale($s))->toBe(['bianchi' => [3 => 30000]]);
});

it('debiti su tutte le rate e crediti «A esaurimento»: il credito di € 300,00 sta tutto nella rata 1', function () {
    $s = dueRegole($this, ['bianchi' => ['B', -30000]], ['debiti' => ['modo' => 'tutte_rate'], 'crediti' => ['modo' => 'esaurimento']], 'tutte_rate');

    expect(dueRegoleQuote($s, 'bianchi'))->toBe([1 => 10000, 2 => 40000, 3 => 40000])
        ->and(dueRegoleEstratto($s))->toBe(['bianchi' => [1 => -30000]]);
});

it('debiti in «Prima rata» e crediti nella rata 0: emessa la sola rata 0, il debito di Bianchi non passa; con la rata 1 passa una volta', function () {
    $s = dueRegole($this, ['bianchi' => ['B', 30000], 'rossi' => ['R', -10000]], ['debiti' => ['modo' => 'prima_rata'], 'crediti' => ['modo' => 'rata_zero']], 'prima_rata');

    expect(dueRegoleQuote($s, 'bianchi'))->toBe([1 => 50000, 2 => 20000, 3 => 20000])
        ->and(dueRegoleQuote($s, 'rossi'))->toBe([0 => -10000, 1 => 20000, 2 => 20000, 3 => 20000])
        ->and(dueRegoleEstratto($s))->toBe(['bianchi' => [1 => 30000], 'rossi' => [0 => -10000]]);

    dueRegoleEmetti($this, $s, [0]);
    expect(dueRegoleGiornale($s))->toBe([]);

    dueRegoleEmetti($this, $s, [1]);
    expect(dueRegoleGiornale($s))->toBe(['bianchi' => [1 => 30000]]);
});

it('debiti nella rata 0 e crediti in «Prima rata»: il debito di Bianchi passa alla rata 0, il credito di Rossi sta nella rata 1', function () {
    $s = dueRegole($this, ['bianchi' => ['B', 30000], 'rossi' => ['R', -10000]], ['debiti' => ['modo' => 'rata_zero'], 'crediti' => ['modo' => 'prima_rata']], 'rata_zero');

    expect(dueRegoleQuote($s, 'rossi'))->toBe([1 => 10000, 2 => 20000, 3 => 20000])
        ->and(dueRegoleQuote($s, 'bianchi'))->toBe([0 => 30000, 1 => 20000, 2 => 20000, 3 => 20000])
        ->and(dueRegoleEstratto($s))->toBe(['bianchi' => [0 => 30000], 'rossi' => [1 => -10000]]);

    dueRegoleEmetti($this, $s, [0]);
    expect(dueRegoleGiornale($s))->toBe(['bianchi' => [0 => 30000]]);
});

it('un piano senza le due regole resta sul metodo: con «prima rata» il debito di chiusura sta nella rata 1', function () {
    $s = dueRegole($this, ['bianchi' => ['B', 30000]], ['debiti' => ['modo' => 'prima_rata'], 'crediti' => ['modo' => 'prima_rata']], 'prima_rata');
    DB::table('piani_rate')->where('id', $s['piano27']->id)->update(['regole_rate' => null]);

    expect(dueRegoleEstratto($s))->toBe(['bianchi' => [1 => 30000]]);
    dueRegoleEmetti($this, $s, [1]);
    expect(dueRegoleGiornale($s))->toBe(['bianchi' => [1 => 30000]]);
});

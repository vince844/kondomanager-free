<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 1101 (decisione 1400): gli interessi della rata riportata nel nuovo esercizio si fermano al giorno di un versamento fatto prima del riporto e
 * registrato sulla rata del nuovo esercizio, per la parte che copre. **Provata, il calcolo lo fa già:** l'incasso si legge al giorno del versamento
 * (Coda 1092), e i crediti della persona coprono le rate più vecchie dal giorno in cui entrano (`PropostaInteressi`, in testa). Il versamento datato
 * prima dell'emissione della rata del 2027 è un credito, e copre la rata 4; il riporto la toglie il giorno del clic, lo stesso in cui l'emissione prende
 * il credito: niente si conta due volte. Queste prove lo tengono.
 *
 * Il limite (scettico della tappa): con l'emissione della rata del 2027 datata a mano prima del riporto, gli stessi € 300,00 contano sulla rata 4 e
 * sulla rata del 2027 fino al riporto. Le date che le finestre propongono non ci arrivano; è un difetto a sé, nella Coda scritta nel verbale della tappa.
 * La terza prova tiene la regola, ma non distingue una correzione ingenua («si ferma al versamento»): lì il versamento viene dopo il riporto.
 *
 * Il caso (quello della prova «1382 (2)»): Bianchi, quattro rate da € 300,00 del 2026, le prime tre pagate; la rata 4 (15/05/2026) no. Il 2026 si approva
 * il 15/01/2027 e la rata 4 passa nel 2027, nel saldo che il piano del 2027 prende nella prima rata. Il 20/01/2027 arriva l'estratto conto: Bianchi aveva
 * versato € 300,00 il 28/12/2026. La rata 4 non lo prende, e il versamento si registra sulla rata del 2027: gli interessi della rata 4 si fermano al
 * 28/12/2026 (€ 0,50), non al giorno del riporto (€ 0,82).
 */

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/GestionaleTestHelpers.php';
require_once __DIR__.'/LetturaDebitiProva.php';
require_once __DIR__.'/../../Support/Gestionale/ChiusuraDiProva.php';
require_once __DIR__ . '/../../Support/tassoLegaleFinoAl2026.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    tassoLegaleFinoAl2026();
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $permesso = Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']);
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo($permesso);
    $this->user = User::factory()->create();
    $this->user->assignRole($ruolo);
});

/** Gli interessi della proposta alla data, per numero di rata del 2026: [dal, al, centesimi]. */
function iavInteressi(array $s, string $alla): array
{
    $p = collect(app(\App\Services\Gestionale\Accessori\PropostaInteressi::class)->proponi($s['c']->fresh(), $alla, [(int) $s['persone']['bianchi']->id])['persone'])
        ->firstWhere('anagrafica_id', (int) $s['persone']['bianchi']->id);
    $numeri = DB::table('rate')->where('piano_rate_id', $s['piano']->id)->pluck('numero_rata', 'id');

    return collect($p['righe'] ?? [])->filter(fn ($r) => isset($numeri[$r['rata_id']]))
        ->mapWithKeys(fn ($r) => [(int) $numeri[$r['rata_id']] => [$r['dal'], $r['al'], (int) $r['interessi']]])->sortKeys()->all();
}

/** Il caso fino al riporto del 15/01/2027, con il piano del 2027 che prende il saldo nella prima rata, emessa. Restituisce lo scenario con la quota del 2027. */
function iavCaso($test): array
{
    $test->travelTo('2026-11-20 10:00:00');
    $s = lcdScenario(['B' => ['bianchi', 1000]], 4, 'tutte_rate', [], 120000, '2026-02-15', 15);
    lcdEmetti($test, $s, [1, 2, 3, 4], '2026-11-20');
    foreach ([1, 2, 3] as $n) {
        lcdIncassa($test, $s, 'bianchi', [lcdQuota($s, 'bianchi', $n) => 30000], '2026-11-20');
    }
    $tasso = app(\App\Settings\TassoLegaleSettings::class);
    $tasso->scritti_a_mano = [['anno' => 2027, 'tasso_e4' => 22500, 'fonte' => 'Prova', 'scritto_da' => null, 'scritto_da_nome' => null, 'scritto_il' => '2026-12-16']];
    $tasso->save();

    $e27 = apriIl2027((int) $s['c']->id, (int) $s['g']->id, (int) $s['e']->id, 'terminato');
    $test->travelTo('2027-01-15 10:00:00');
    $chiusura = cdpChiusura($s['e']->fresh(), $e27);
    cdpRiporta($chiusura, lcdQuota($s, 'bianchi', 4));
    $saldo = cdpSaldo($chiusura, (int) $s['g']->id, (int) $s['persone']['bianchi']->id, (int) $s['immobili']['B']->id, 30000);
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'approvato']);

    // Il piano del 2027: una rata, con il saldo della chiusura dentro.
    $piano = \App\Models\Gestionale\PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $e27->id, 'nome' => 'Preventivo 2027',
        'stato' => 'approvato', 'tipo' => 'ordinario', 'numero_rate' => 1, 'giorno_scadenza' => 15, 'data_prima_scadenza' => '2027-02-15', 'metodo_distribuzione' => 'prima_rata',
        'applica_saldi' => true]);
    app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($piano, forzaApplicazioneSaldi: true, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $e27);
    $rata27 = (int) DB::table('rate')->where('piano_rate_id', $piano->id)->where('numero_rata', 1)->value('id');
    $test->actingAs($test->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $piano]), ['rate_ids' => [$rata27], 'data_emissione' => '2027-01-15', 'invia_notifiche' => false])
        ->assertSessionHasNoErrors();
    $s['quota27'] = (int) DB::table('rate_quote')->where('rata_id', $rata27)->where('anagrafica_id', $s['persone']['bianchi']->id)->value('id');
    $s['saldo'] = $saldo->fresh();
    $test->travelTo('2027-01-20 10:00:00');

    return $s;
}

it('1101: il versamento del 28/12/2026 registrato sulla rata del 2027 che porta la rata 4 ferma i suoi interessi al 28/12: € 0,50, non € 0,82', function () {
    $s = iavCaso($this);
    expect((int) $s['saldo']->piano_rate_id)->toBeGreaterThan(0)
        ->and(iavInteressi($s, '2027-01-20')[4][2])->toBe(82);

    lcdIncassa($this, $s, 'bianchi', [$s['quota27'] => 30000], '2026-12-28');

    expect(iavInteressi($s, '2027-01-20')[4][2])->toBe(50);
});

it('1101: per la parte che copre: € 150,00 il 28/12 fermano metà della rata 4 al 28/12, l\'altra metà corre fino al riporto', function () {
    $s = iavCaso($this);

    lcdIncassa($this, $s, 'bianchi', [$s['quota27'] => 15000], '2026-12-28');

    // Metà di € 0,50 più metà di € 0,82.
    expect(iavInteressi($s, '2027-01-20')[4][2])->toBe(66);
});

it('1101: un versamento fatto dopo il riporto non cambia niente: la rata 4 conta fino al riporto', function () {
    $s = iavCaso($this);

    lcdIncassa($this, $s, 'bianchi', [$s['quota27'] => 30000], '2027-01-18');

    expect(iavInteressi($s, '2027-01-20')[4][2])->toBe(82);
});

it('1101: più avanti nel 2027 la rata del 2027 conta gli interessi sui € 1.200,00 che restano, non sui € 1.500,00: il versamento non si conta due volte', function () {
    $s = iavCaso($this);
    lcdIncassa($this, $s, 'bianchi', [$s['quota27'] => 30000], '2026-12-28');
    $this->travelTo('2027-03-20 10:00:00');

    $p = collect(app(\App\Services\Gestionale\Accessori\PropostaInteressi::class)->proponi($s['c']->fresh(), '2027-03-20', [(int) $s['persone']['bianchi']->id])['persone'])->first();
    $righe = collect($p['righe'] ?? [])->keyBy('rata_id');
    $rata27 = (int) DB::table('rate_quote')->where('id', $s['quota27'])->value('rata_id');

    // La rata 4 resta ferma al 28/12/2026; la rata del 2027 dal 16/02/2027 su € 1.200,00 (€ 1.500,00 meno il versamento): 120000 × 2,25 % × 33 / 365 = € 2,44.
    expect((int) $righe[lcdRata($s, 4)]['interessi'])->toBe(50)
        ->and(array_map(fn ($t) => [$t['dal'], $t['al'], (int) $t['capitale']], $righe[$rata27]['tratti']))->toBe([['2027-02-16', '2027-03-20', 120000]])
        ->and((int) $righe[$rata27]['interessi'])->toBe(244);
});

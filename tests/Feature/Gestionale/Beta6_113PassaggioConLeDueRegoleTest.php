<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il passaggio di proprietà su un piano con le due regole dei saldi degli anni prima (PR 86, Coda 782), trovato dallo scettico della tappa della PR 86.
 *
 * Il caso: il 2026 chiuso con un conguaglio a debito di € 300,00 per Bianchi (unità B); nel 2027 Bianchi ha anche un credito di prima di € 300,00 sulla
 * stessa unità. Il piano del 2027, tre rate da € 400,00, mette debiti e crediti nella rata 3, dove si compensano: la quota resta € 400,00. Emessa la
 * rata 1, Bianchi vende a Verdi dal 01/03/2027 e le bozze delle rate 2 e 3 passano a Verdi. Siccome nella rata 3 il pregresso è zero, la quota passa
 * intera a Verdi con i `dettagli_saldo` di Bianchi, senza la quota gemella che resta a chi esce (`RegistraSubentroAction`, codice di prima).
 * - Il conguaglio di Bianchi deve passare alla rata 3 nel giornale («Conguagli passati alla rata 3») e stare nella rata 3 nell'estratto conto. Prima della
 *   correzione la chiusura cercava le parti solo sulle quote di Bianchi, non le trovava, e il conguaglio non passava mai: i € 300,00 restavano a debito
 *   di Bianchi sui crediti verso i condòmini.
 * - Il portale di Verdi non deve dire «€ 300,00 già scalati dal tuo credito»: Verdi un credito di prima non l'ha mai avuto.
 * Controllo: con il pregresso diverso da zero (il solo debito nella rata 3) la quota gemella resta a Bianchi, e il conguaglio passava già.
 */

use App\Actions\PianoRate\GeneratePianoRateAction;
use App\Models\Anagrafica;
use App\Models\Gestionale\PianoRate;
use App\Models\Saldo;
use App\Models\User;
use App\Services\Gestionale\Esercizi\ScrittureDiChiusura;
use App\Support\Portale\PosizioneDelPortale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/GestionaleTestHelpers.php';
require_once __DIR__.'/LetturaDebitiProva.php';
require_once __DIR__.'/../../Support/Gestionale/ChiusuraDiProva.php';
require_once __DIR__.'/Support/ScenariPassaggi.php';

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
 * Il 2026 di Bianchi (unità B), pagato, chiuso con il conguaglio di € 300,00 e riportato; con `$creditoDiPrima` un credito di prima della stessa unità
 * scritto nel 2027; poi il piano del 2027 in tre rate con le due regole, generato.
 */
function b6ppCaso($test, array $pregresso, int $creditoDiPrima = 0): array
{
    $test->travelTo('2026-11-20 10:00:00');
    $s = lcdScenario(['B' => ['bianchi', 1000]], 4, 'tutte_rate', [], 120000, '2026-02-15', 15);
    lcdEmetti($test, $s, [1, 2, 3, 4], '2026-11-20');
    foreach ([1, 2, 3, 4] as $n) {
        lcdIncassa($test, $s, 'bianchi', [lcdQuota($s, 'bianchi', $n) => 30000], '2026-11-20');
    }
    $e27 = apriIl2027((int) $s['c']->id, (int) $s['g']->id, (int) $s['e']->id, 'terminato');
    $test->travelTo('2027-01-15 10:00:00');
    $chiusura = cdpChiusura($s['e']->fresh(), $e27);
    $bianchi = (int) $s['persone']['bianchi']->id;
    $unita = (int) $s['immobili']['B']->id;
    $saldo = cdpSaldo($chiusura, (int) $s['g']->id, $bianchi, $unita, 30000);
    $chiusura->forceFill(['righe' => ['persone' => [['anagrafica_id' => $bianchi, 'immobile_id' => $unita, 'gestione_id' => (int) $s['g']->id,
        'gestione_di_arrivo' => (int) $s['g']->id, 'totale' => 30000, 'saldo_id' => (int) $saldo->id, 'letta_il' => '2027-01-15']]], 'riportata_il' => '2027-01-15 10:00:00'])->save();
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'approvato']);
    if ($creditoDiPrima !== 0) {
        Saldo::create(['esercizio_id' => $e27->id, 'condominio_id' => $s['c']->id, 'anagrafica_id' => $bianchi, 'immobile_id' => $unita,
            'gestione_id' => $s['g']->id, 'saldo_iniziale' => -$creditoDiPrima, 'origine' => 'manuale', 'is_applicato' => false]);
    }

    $piano = PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $e27->id, 'nome' => 'Preventivo 2027',
        'stato' => 'approvato', 'tipo' => 'ordinario', 'numero_rate' => 3, 'giorno_scadenza' => 15, 'data_prima_scadenza' => '2027-02-15', 'metodo_distribuzione' => 'prima_rata',
        'applica_saldi' => true, 'regole_rate' => ['v' => 1, 'pregresso' => $pregresso]]);
    app(GeneratePianoRateAction::class)->execute($piano, forzaApplicazioneSaldi: true, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $e27);

    return $s + ['piano27' => $piano->fresh(), 'e27' => $e27, 'bianchi' => $bianchi];
}

function b6ppEmetti($test, array $s, array $numeri, string $giorno): void
{
    $test->travelTo($giorno . ' 10:00:00');
    $rate = DB::table('rate')->where('piano_rate_id', $s['piano27']->id)->whereIn('numero_rata', $numeri)->pluck('id')->all();
    $test->actingAs($test->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $s['piano27']->fresh()]),
        ['rate_ids' => $rate, 'data_emissione' => $giorno, 'invia_notifiche' => true])->assertSessionHasNoErrors();
}

/** Emessa la rata 1, Bianchi vende a Verdi dal 01/03/2027: le bozze delle rate 2 e 3 passano a Verdi; poi le rate 2 e 3 si emettono. */
function b6ppVendeEdEmette($test, array $s): Anagrafica
{
    b6ppEmetti($test, $s, [1], '2027-02-20');
    $verdi = Anagrafica::forceCreate(['nome' => 'Verdi', 'email' => 'b6pp-verdi@test.it', 'indirizzo' => 'Via Roma 1', 'codice_fiscale' => 'VRDBPP86A01H501Z']);
    $verdi->condomini()->syncWithoutDetaching([$s['c']->id]);
    $riga = (int) DB::table('anagrafica_immobile')->where('immobile_id', $s['immobili']['B']->id)->where('anagrafica_id', $s['bianchi'])->value('id');
    ruRegistra($test, ['c' => $s['c'], 'unita' => $s['immobili']['B']], ruPassaggio('vendita', $riga, $verdi, '2027-03-01', 100) + ['ho_letto' => true, 'nota_cancello' => 'Letto e controllato, prova']);
    b6ppEmetti($test, $s, [2, 3], '2027-04-20');

    return $verdi->fresh();
}

/** I conguagli passati alle rate nel giornale, per persona e numero di rata, in centesimi (AVERE sui crediti verso i condòmini). */
function b6ppGiornale(array $s): array
{
    $numeri = DB::table('rate')->where('piano_rate_id', $s['piano27']->id)->pluck('numero_rata', 'id')->all();
    $esito = [];
    foreach (DB::table('righe_scritture as rs')->join('scritture_contabili as sc', 'sc.id', '=', 'rs.scrittura_id')->whereNull('sc.deleted_at')
        ->where('sc.causale', 'like', 'Conguagli passati alla rata%')->whereNotNull('rs.anagrafica_id')
        ->get(['rs.anagrafica_id', 'rs.riferimento_id', 'rs.tipo_riga', 'rs.importo']) as $r) {
        $n = (int) $numeri[(int) $r->riferimento_id];
        $esito[(int) $r->anagrafica_id][$n] = ($esito[(int) $r->anagrafica_id][$n] ?? 0) + ($r->tipo_riga === 'avere' ? (int) $r->importo : -(int) $r->importo);
    }

    return $esito;
}

function b6ppEstratto(array $s): array
{
    $esito = [];
    foreach (ScrittureDiChiusura::saldiDelleChiusureNelPiano((int) $s['piano27']->id) as $p) {
        $esito[$p['anagrafica_id']][$p['numero_rata']] = ($esito[$p['anagrafica_id']][$p['numero_rata']] ?? 0) + $p['importo'];
    }

    return $esito;
}

it('debito e credito di prima di Bianchi che si compensano nella rata 3, poi la vendita a Verdi: il conguaglio passa alla rata 3, e Verdi non legge un credito suo', function () {
    $s = b6ppCaso($this, ['debiti' => ['modo' => 'rata', 'rata' => 3], 'crediti' => ['modo' => 'rata', 'rata' => 3]], 30000);
    expect(b6ppEstratto($s))->toBe([$s['bianchi'] => [3 => 30000]]);

    $verdi = b6ppVendeEdEmette($this, $s);

    // La quota della rata 3 è di Verdi, € 400,00, senza la gemella per Bianchi: è il caso.
    $rata3 = (int) DB::table('rate')->where('piano_rate_id', $s['piano27']->id)->where('numero_rata', 3)->value('id');
    expect(DB::table('rate_quote')->where('rata_id', $rata3)->get(['anagrafica_id', 'importo'])->map(fn ($q) => [(int) $q->anagrafica_id, (int) $q->importo])->all())
        ->toBe([[(int) $verdi->id, 40000]]);

    expect(b6ppEstratto($s))->toBe([$s['bianchi'] => [3 => 30000]])
        ->and(b6ppGiornale($s))->toBe([$s['bianchi'] => [3 => 30000]]);

    $rataDiVerdi = collect(PosizioneDelPortale::leggi((int) $s['c']->id, $verdi)['righe'])->firstWhere('insieme', 'rata-' . $rata3);
    expect($rataDiVerdi['dovuto'])->toBe(40000)
        ->and($rataDiVerdi['dal_credito'])->toBe(0);
});

it('controllo: il solo debito nella rata 3 (pregresso diverso da zero), poi la vendita a Verdi: la gemella resta a Bianchi e il conguaglio passa alla rata 3', function () {
    $s = b6ppCaso($this, ['debiti' => ['modo' => 'rata', 'rata' => 3], 'crediti' => ['modo' => 'rata_zero']]);

    b6ppVendeEdEmette($this, $s);

    expect(b6ppEstratto($s))->toBe([$s['bianchi'] => [3 => 30000]])
        ->and(b6ppGiornale($s))->toBe([$s['bianchi'] => [3 => 30000]]);
});

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.3, tappa 3 (Coda 956, decisioni 1281 e 1288): la migrazione della fotografia dei millesimi.
 *
 * Gli esercizi che non sono in corso, all'aggiornamento, ricevono la fotografia dei dati di oggi (origine «aggiornamento»): nessuna cifra cambia. Una
 * stagione a cavallo il cui esercizio d'inizio è già approvato (o ha una versione approvata del rendiconto) è già stata conguagliata «per anno», e la
 * migrazione la segna; una terminata non approvata no. Qui si riesegue la migrazione su un condominio che ha già i suoi dati, come la ripresa di
 * un aggiornamento.
 */

use App\Services\Gestionale\MillesimiConIlTerminato;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta51PianoRateScenario.php';
require_once __DIR__.'/ConguaglioMisuraScenario.php';

uses(RefreshDatabase::class);

function b3fmgMigrazione(): object
{
    return require database_path('migrations/2026_12_09_200000_create_fotografie_dei_millesimi_tables.php');
}

/** Il 2026 terminato di un condominio con due tabelle, una voce su tutte e due (60/40) con l'usufruttuario e l'inquilino, € 10.000,00 di spesa; il 2027 in corso. */
function b3fmgScenario($test, string $stato2026 = 'terminato'): Beta51Scenario
{
    $test->travelTo('2027-01-15 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 100, '5' => 900])->tabella('Scale', ['4' => 500, '5' => 500])
        ->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    $s->voce('Ordinaria', 'Pulizie', 1000000, ['Proprietà' => 60, 'Scale' => 40], ['proprietario' => 60, 'inquilino' => 30, 'usufruttuario' => 10]);
    $adesso = now()->format('Y-m-d H:i:s');
    $costi = DB::table('conti_contabili')->insertGetId(['condominio_id' => $s->c->id, 'ruolo' => null, 'codice' => 'B3FMG-COSTI', 'nome' => 'Costi', 'tipo' => 'costo', 'categoria' => 'costi',
        'created_at' => $adesso, 'updated_at' => $adesso]);
    $debiti = DB::table('conti_contabili')->insertGetId(['condominio_id' => $s->c->id, 'ruolo' => null, 'codice' => 'B3FMG-DEB', 'nome' => 'Debiti verso fornitori', 'tipo' => 'passivo',
        'categoria' => 'debiti', 'created_at' => $adesso, 'updated_at' => $adesso]);
    cgmSpesa($s->c, $s->e, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->voci['Pulizie']['conto']->id, 1000000, '2026-10-01', $costi, $debiti, null, $adesso);
    // Le letture di fine anno del 2026, in percentuale: il consuntivo divide la voce con queste al posto dei coefficienti 60/40 (la fotografia non le tocca).
    foreach (['Proprietà' => 70, 'Scale' => 30] as $tabella => $percentuale) {
        DB::table('letture_consuntivo')->insert(['conto_id' => $s->voci['Pulizie']['conto']->id, 'tabella_id' => $s->tabelle[$tabella]->id, 'esercizio_id' => $s->e->id,
            'percentuale' => $percentuale, 'per_differenza' => false, 'unita' => 'kWh', 'created_at' => $adesso, 'updated_at' => $adesso]);
    }
    apriIl2027((int) $s->c->id, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->e->id, $stato2026);

    return $s;
}

it('1281 — la migrazione fotografa gli esercizi non in corso con i dati di oggi, due tabelle e un\'usufruttuaria e un inquilino compresi, e nessuna cifra cambia', function () {
    $s = b3fmgScenario($this);
    $e2027 = \App\Models\Esercizio::where('condominio_id', $s->c->id)->where('stato', 'aperto')->firstOrFail();
    $prima = MillesimiConIlTerminato::conguagli($s->e->fresh());

    expect(DB::table('fotografie_dei_millesimi')->count())->toBe(0);
    b3fmgMigrazione()->up();

    // Una testata per ognuna delle due tabelle e per la voce, nel solo 2026; il 2027 in corso non ne ha.
    $testate = DB::table('fotografie_dei_millesimi')->get();
    expect($testate->count())->toBe(3)
        ->and($testate->pluck('esercizio_id')->unique()->values()->all())->toBe([$s->e->id])
        ->and($testate->pluck('origine')->unique()->values()->all())->toBe(['aggiornamento'])
        ->and($testate->pluck('gestione_id')->unique()->values()->all())->toBe([0])
        ->and(DB::table('fotografie_dei_millesimi')->where('esercizio_id', $e2027->id)->count())->toBe(0);

    // I valori: due unità per tabella, come oggi.
    expect(DB::table('fotografie_dei_valori')->count())->toBe(4);
    $proprieta = (int) DB::table('fotografie_dei_millesimi')->where('tipo', 'tabella')->where('oggetto_id', $s->tabelle['Proprietà']->id)->value('id');
    expect(DB::table('fotografie_dei_valori')->where('fotografia_id', $proprieta)->pluck('valore', 'immobile_id')->map(fn ($v) => (float) $v)->all())
        ->toBe([$s->unita['4']->id => 100.0, $s->unita['5']->id => 900.0]);

    // Le divisioni della voce: le due tabelle con il coefficiente e le tre percentuali, in JSON.
    $divisioni = DB::table('fotografie_delle_divisioni')->orderBy('id')->get();
    expect($divisioni)->toHaveCount(2)
        ->and($divisioni->pluck('tabella_id')->map(fn ($id) => (int) $id)->all())->toBe([(int) $s->tabelle['Proprietà']->id, (int) $s->tabelle['Scale']->id])
        ->and($divisioni->pluck('coefficiente')->map(fn ($c) => (float) $c)->all())->toBe([60.0, 40.0]);
    $ripartizioni = collect(json_decode((string) $divisioni[0]->ripartizioni, true))->mapWithKeys(fn ($r) => [$r['soggetto'] => (float) $r['percentuale']])->all();
    expect($ripartizioni)->toBe(['proprietario' => 60.0, 'inquilino' => 30.0, 'usufruttuario' => 10.0]);

    // Nessuna cifra cambia, né subito né dopo un cambio di oggi: il 2026 ha la sua fotografia.
    expect(MillesimiConIlTerminato::conguagli($s->e->fresh()))->toBe($prima);
    DB::table('quote_tabella')->where('tabella_id', $s->tabelle['Proprietà']->id)->where('immobile_id', $s->unita['4']->id)->update(['valore' => 300.0]);
    DB::table('quote_tabella')->where('tabella_id', $s->tabelle['Proprietà']->id)->where('immobile_id', $s->unita['5']->id)->update(['valore' => 700.0]);
    expect(MillesimiConIlTerminato::conguagli($s->e->fresh()))->toBe($prima);
});

it('1281 — la migrazione riletta non cambia niente: nessuna testata in più, e quello che c\'è non si riscrive', function () {
    $s = b3fmgScenario($this);
    b3fmgMigrazione()->up();
    DB::table('quote_tabella')->where('tabella_id', $s->tabelle['Proprietà']->id)->where('immobile_id', $s->unita['4']->id)->update(['valore' => 250.0]);
    $conti = fn () => [DB::table('fotografie_dei_millesimi')->count(), DB::table('fotografie_dei_valori')->count(), DB::table('fotografie_delle_divisioni')->count()];
    $dopoLaPrima = $conti();
    $valori = DB::table('fotografie_dei_valori')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();

    b3fmgMigrazione()->up();

    expect($conti())->toBe($dopoLaPrima)
        ->and(DB::table('fotografie_dei_valori')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all())->toBe($valori);
});

it('1281 — con l\'esercizio in corso (nessun terminato) la migrazione non scrive niente', function () {
    $s = b3fmgScenario($this, 'aperto');
    DB::table('esercizi')->where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2027')->update(['stato' => 'terminato']);
    DB::table('esercizi')->where('id', $s->e->id)->update(['stato' => 'aperto']);

    b3fmgMigrazione()->up();

    expect(DB::table('fotografie_dei_millesimi')->where('esercizio_id', $s->e->id)->count())->toBe(0)
        ->and(DB::table('fotografie_dei_millesimi')->where('origine', 'aggiornamento')->count())->toBeGreaterThan(0);
});

/** Una stagione ordinaria 15/10/2026–15/04/2027 legata a tutti e due gli esercizi, dopo la prima ordinaria del condominio. */
function b3fmgStagione(Beta51Scenario $s, string $nome = 'Riscaldamento 2026/27', string $dal = '2026-10-15', string $al = '2027-04-15'): int
{
    $g = \App\Models\Gestione::factory()->create(['condominio_id' => $s->c->id, 'nome' => $nome, 'tipo' => 'ordinaria', 'data_inizio' => $dal, 'data_fine' => $al]);
    foreach (\App\Models\Esercizio::where('condominio_id', $s->c->id)->pluck('id') as $eid) {
        DB::table('esercizio_gestione')->insertOrIgnore(['esercizio_id' => $eid, 'gestione_id' => $g->id, 'attiva' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    return (int) $g->id;
}

it('1288 — stagione_per_anno: la stagione a cavallo di un esercizio approvato sì; di un terminato non approvato no; con una versione approvata sì', function () {
    // Il 2026 approvato.
    $a = b3fmgScenario($this, 'approvato');
    $stagioneA = b3fmgStagione($a);
    // Il 2026 terminato.
    $t = b3fmgScenario($this, 'terminato');
    $stagioneT = b3fmgStagione($t);
    // Il 2026 terminato, ma con una versione approvata del rendiconto.
    $v = b3fmgScenario($this, 'terminato');
    $stagioneV = b3fmgStagione($v);
    DB::table('rendiconto_versioni')->insert(['condominio_id' => $v->c->id, 'esercizio_id' => $v->e->id, 'numero' => 1, 'stato' => 'approvata', 'forma' => 1, 'cifre' => '{}',
        'calcolato_il' => now(), 'created_at' => now(), 'updated_at' => now()]);

    b3fmgMigrazione()->up();

    $segno = fn (int $id) => (bool) DB::table('gestioni')->where('id', $id)->value('stagione_per_anno');
    expect($segno($stagioneA))->toBeTrue()
        ->and($segno($stagioneT))->toBeFalse()
        ->and($segno($stagioneV))->toBeTrue()
        // La prima ordinaria e la gestione dell'anno non sono stagioni.
        ->and((bool) DB::table('gestioni')->where('id', $a->gestioni['Ordinaria']['g']->id)->value('stagione_per_anno'))->toBeFalse();
});

it('1288 — stagione_per_anno: il 2026 terminato con il suo conguaglio già riportato a mano nel 2027 (un saldo con l\'origine «2026») sì', function () {
    $s = b3fmgScenario($this, 'terminato');
    $stagione = b3fmgStagione($s);
    $dopo = \App\Models\Esercizio::where('condominio_id', $s->c->id)->where('id', '!=', $s->e->id)->orderByDesc('data_inizio')->firstOrFail();
    $persona = DB::table('anagrafica_condominio')->where('condominio_id', $s->c->id)->value('anagrafica_id') ?? DB::table('anagrafiche')->value('id');
    // Il credito di € 2.100,00 che il 2026 proponeva con la regola di prima.
    DB::table('saldi')->insert(['condominio_id' => $s->c->id, 'esercizio_id' => $dopo->id, 'gestione_id' => $stagione, 'anagrafica_id' => $persona, 'saldo_iniziale' => -210000,
        'esercizio_origine_id' => $s->e->id, 'created_at' => now(), 'updated_at' => now()]);
    b3fmgMigrazione()->up();
    expect((bool) DB::table('gestioni')->where('id', $stagione)->value('stagione_per_anno'))->toBeTrue();
});

it('1288 — stagione_per_anno: una gestione tutta dentro l\'esercizio, o più lunga di un anno, non è una stagione', function () {
    $s = b3fmgScenario($this, 'approvato');
    $dentro = b3fmgStagione($s, 'Giardino 2026', '2026-03-01', '2026-09-30');
    $lunga = b3fmgStagione($s, 'Biennale', '2026-01-01', '2027-12-31');

    b3fmgMigrazione()->up();

    expect((bool) DB::table('gestioni')->where('id', $dentro)->value('stagione_per_anno'))->toBeFalse()
        ->and((bool) DB::table('gestioni')->where('id', $lunga)->value('stagione_per_anno'))->toBeFalse();
});

it('1281 — la parte dell\'inquilino di una voce fotografata si legge com\'era: tolta oggi, nel 2026 fotografato c\'è ancora', function () {
    $s = b3fmgScenario($this);
    $e = $s->e->fresh();
    $voce = (int) $s->voci['Pulizie']['conto']->id;
    $gestione = (int) $s->gestioni['Ordinaria']['g']->id;
    $parti = function () use ($s, $e) {
        $m = new ReflectionMethod(\App\Services\Gestionale\ConsuntivoPerPersona::class, 'partiDellInquilino');

        return $m->invoke(app(\App\Services\Gestionale\ConsuntivoPerPersona::class), [(int) $s->unita['4']->id], [], null, $e);
    };

    // Senza la fotografia: i dati di oggi, l'inquilino paga il 30 %.
    expect($parti()['per_gestione'])->toBe([$gestione => [(int) $s->unita['4']->id => true]]);

    \App\Services\Gestionale\MillesimiDellEsercizio::scatta($e, \App\Services\Gestionale\MillesimiDellEsercizio::APERTURA);
    DB::table('conto_tabella_ripartizioni')->where('soggetto', 'inquilino')->update(['percentuale' => 0]);

    // Con la fotografia: com'era nel 2026, anche se oggi l'inquilino non paga più.
    expect($parti()['per_gestione'])->toBe([$gestione => [(int) $s->unita['4']->id => true]])
        ->and($parti()['per_conto'])->toHaveKey($voce);
});

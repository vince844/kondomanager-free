<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.4, Coda 1098 (decisione 1407): un anno terminato fra l'atto e l'anno in corso non è chiuso.
 *
 * Il caso, sullo scenario della pareggia dei giorni (`Beta3_113PareggiaIGiorniTest`): Paola Galli vende l'Interno 3 a Luca Neri con l'atto del 15/06/2025.
 * Il 2025 è approvato, con le spese di Galli nell'ordinaria € 1.374,00; il 2026 è terminato (il rendiconto non è approvato); il 2027 è in corso; oggi il
 * 20/03/2027. Prima della beta.4 il passaggio valeva dal 01/01/2027 e il 2026 restava tutto a Galli; ora vale dal 01/01/2026, il primo giorno del primo
 * esercizio dopo l'atto che non è approvato né bloccato, e il 2026 si ricalcola con Neri. «Pareggia i giorni» prende solo il 2025: 200 giorni su 365,
 * € 752,88, scritti come sempre nei saldi dell'in corso, il 2027, con il 2025 come origine. Con due anni approvati di fila non cambia niente
 * (`Beta3_113PareggiaIGiorniTest`, «il 2025 e il 2026 chiusi»).
 */

use App\Models\Esercizio;
use App\Models\Gestionale\RendicontoVersione;
use App\Models\Gestionale\Subentro;
use App\Models\Saldo;
use App\Services\Subentro\GiorniDellAnnoChiuso;
use App\Services\Subentro\SuccessioneTardiva;
use App\Services\Subentro\TitolaritaNellAnnoChiuso;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

// Gli aiuti dello scenario della pareggia (`Beta3_113PareggiaIGiorniTest`), copiati: un file di prova non si include da un altro.
/** Galli sull'Interno 3, Rossi sull'Interno 1; il 2025 approvato con il suo rendiconto, il 2026 in corso; oggi il 15/03/2026. */
function atmBase($test, string $stato2025 = 'approvato'): Beta51Scenario
{
    $test->travelTo('2026-03-15 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['1' => 600, '3' => 400])->titolare('1', 'rossi')->titolare('3', 'galli')->gestione('Ordinaria')->gestione('Lavori', 'straordinaria');
    $s->persona('neri');
    $e25 = Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31', 'stato' => $stato2025]);
    $ordinaria = (int) $s->gestioni['Ordinaria']['g']->id;
    $lavori = (int) $s->gestioni['Lavori']['g']->id;
    $riga = fn (string $chi, string $unita, int $gestione, int $a) => ['gestione_id' => $gestione, 'anagrafica_id' => $s->persona($chi)->id, 'immobile_id' => $s->unita[$unita]->id,
        'nome' => ucfirst($chi), 'unita' => 'Int. ' . $unita, 'a' => $a, 'personali' => 0, 'b' => ['quote' => $a, 'totale' => $a], 'conguaglio' => 0, 'posizione' => 0, 'saldo' => 0, 'non_disponibile' => null];
    RendicontoVersione::create(['condominio_id' => $s->c->id, 'esercizio_id' => $e25->id, 'numero' => 1, 'stato' => RendicontoVersione::APPROVATA, 'forma' => RendicontoVersione::FORMA,
        'cifre' => ['forma' => RendicontoVersione::FORMA, 'conguaglio' => [
            'gestioni' => [['gestione_id' => $ordinaria, 'nome' => 'Ordinaria', 'tipo' => 'ordinaria'], ['gestione_id' => $lavori, 'nome' => 'Lavori', 'tipo' => 'straordinaria']],
            'righe' => [$riga('galli', '3', $ordinaria, 137400), $riga('galli', '3', $lavori, 50000), $riga('rossi', '1', $ordinaria, 205000)],
        ]], 'calcolato_il' => '2026-03-01 10:00:00', 'data_delibera' => '2026-03-10', 'riparto_approvato' => true, 'pdf' => ['parti' => [], 'documenti' => []]]);

    return $s;
}

function atmAnteprima($test, Beta51Scenario $s, string $il = '2025-06-15', array $in = []): array
{
    return $test->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s->c, $s->unita['3']]),
        array_merge($s->modulo('vendita', '3', 'galli', 'neri', $il), $in))->assertOk()->json();
}

function atmRegistra($test, Beta51Scenario $s, array $in = [], string $il = '2025-06-15'): Subentro
{
    $dati = $s->modulo('vendita', '3', 'galli', 'neri', $il) + $in;
    $a = $test->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s->c, $s->unita['3']]), $dati)->assertOk()->json();
    if ($a['cancello']['richiesto'] ?? false) {
        $dati += ['ho_letto' => true, 'nota_cancello' => 'Letto: la vendita registrata nella prova'];
    }
    if (($a['ordinaria']['impronta'] ?? null) !== null) {
        $dati += ['ordinaria_impronta' => $a['ordinaria']['impronta']];
    }
    $r = $test->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.store', [$s->c, $s->unita['3']]), $dati);
    expect($r->status())->toBeLessThan(400, mb_substr((string) $r->getContent(), 0, 1500));

    return Subentro::where('immobile_id', $s->unita['3']->id)->whereNull('subentro_padre_id')->latest('id')->firstOrFail();
}

/** Lo scenario della pareggia con il 2026 terminato e il 2027 in corso, oggi il 20/03/2027: [scenario, 2025, 2027]. */
function atmScenario($test): array
{
    $s = atmBase($test);
    $ordinaria = (int) $s->gestioni['Ordinaria']['g']->id;
    DB::table('esercizi')->where('id', $s->e->id)->update(['stato' => Esercizio::TERMINATO]);
    $e27 = Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => 'aperto']);
    DB::table('esercizio_gestione')->insertOrIgnore(['esercizio_id' => $e27->id, 'gestione_id' => $ordinaria, 'attiva' => true, 'created_at' => now(), 'updated_at' => now()]);
    $test->travelTo('2027-03-20 10:00:00');

    return [$s, Esercizio::where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2025')->sole(), $e27];
}

it('1407 — l\'atto del 15/06/2025, con il 2025 approvato e il 2026 terminato: nei conti vale dal 01/01/2026, e la frase lo dice', function () {
    [$s] = atmScenario($this);

    expect(TitolaritaNellAnnoChiuso::decorrenzaNeiConti((int) $s->c->id, CarbonImmutable::parse('2025-06-15')))
        ->toEqual(['decorrenza' => CarbonImmutable::parse('2026-01-01'), 'data_atto' => CarbonImmutable::parse('2025-06-15')]);

    $r = atmAnteprima($this, $s);
    expect($r['riferimento']['entrante_dal'])->toBe('2026-01-01')
        ->and($r['riferimento']['data_atto'])->toBe('2025-06-15')
        ->and($r['riferimento']['frase_atto'])->toBe('L\'atto è del 15/06/2025, nell\'«Esercizio 2025», approvato: nei conti il passaggio vale dal 01/01/2026.');

    // Con il 2026 approvato anche lui, come prima: dal primo giorno dell'in corso.
    DB::table('esercizi')->where('id', $s->e->id)->update(['stato' => Esercizio::APPROVATO]);
    expect(TitolaritaNellAnnoChiuso::decorrenzaNeiConti((int) $s->c->id, CarbonImmutable::parse('2025-06-15'))['decorrenza']->toDateString())->toBe('2027-01-01');

    // Il bloccato come l'approvato.
    DB::table('esercizi')->where('id', $s->e->id)->update(['stato' => Esercizio::TERMINATO]);
    DB::table('esercizi')->where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2025')->update(['stato' => Esercizio::BLOCCATO]);
    expect(TitolaritaNellAnnoChiuso::decorrenzaNeiConti((int) $s->c->id, CarbonImmutable::parse('2025-06-15'))['decorrenza']->toDateString())->toBe('2026-01-01');

    // Un esercizio che comincia dentro uno chiuso (date sovrapposte) non è la decorrenza: lì la titolarità non cambia (scettico).
    Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Sovrapposto', 'data_inizio' => '2025-12-01', 'data_fine' => '2026-11-30', 'stato' => Esercizio::TERMINATO]);
    expect(TitolaritaNellAnnoChiuso::decorrenzaNeiConti((int) $s->c->id, CarbonImmutable::parse('2025-06-15'))['decorrenza']->toDateString())->toBe('2026-01-01');
    Esercizio::where('nome', 'Sovrapposto')->delete();

    // Un atto nel terminato vale dal suo giorno, come sempre.
    DB::table('esercizi')->where('id', $s->e->id)->update(['stato' => Esercizio::TERMINATO]);
    expect(TitolaritaNellAnnoChiuso::decorrenzaNeiConti((int) $s->c->id, CarbonImmutable::parse('2026-05-10')))
        ->toEqual(['decorrenza' => CarbonImmutable::parse('2026-05-10'), 'data_atto' => null]);
});

it('1407 — registrata con «Restano a chi vende»: Galli fino al 31/12/2025, Neri dal 01/01/2026, il giorno dell\'atto resta; niente coppie', function () {
    [$s] = atmScenario($this);

    $p = atmRegistra($this, $s);

    $righe = DB::table('anagrafica_immobile')->where('immobile_id', $s->unita['3']->id)->orderBy('data_inizio')->get(['anagrafica_id', 'data_inizio', 'data_fine']);
    expect($p->decorrenza->toDateString())->toBe('2026-01-01')->and($p->data_atto?->toDateString())->toBe('2025-06-15')
        ->and(Saldo::where('subentro_id', $p->id)->count())->toBe(0)
        ->and($righe->firstWhere('anagrafica_id', $s->persona('galli')->id)->data_fine)->toStartWith('2025-12-31')
        ->and($righe->firstWhere('anagrafica_id', $s->persona('neri')->id)->data_inizio)->toStartWith('2026-01-01');
});

it('1407 — «Pareggia i giorni» prende solo il 2025 approvato, non il 2026 terminato: € 752,88 nei saldi del 2027, con il 2025 come origine', function () {
    [$s, $e25, $e27] = atmScenario($this);

    $g = atmAnteprima($this, $s, '2025-06-15', ['giorni_dell_anno_chiuso' => GiorniDellAnnoChiuso::PAREGGIA])['rate']['giorni_dell_anno_chiuso'];
    expect(array_column($g['esercizi'], 'importo'))->toBe([75288])
        ->and($g['importo'])->toBe(75288)
        ->and($g['titolo'])->toBe('Il 2025 dell\'ordinaria resta a Galli');

    $p = atmRegistra($this, $s, ['giorni_dell_anno_chiuso' => GiorniDellAnnoChiuso::PAREGGIA]);
    $righe = Saldo::where('subentro_id', $p->id)->get();
    // La cifra della pareggia è quella di prima (il terminato non entrava già); cambia il giorno da cui Neri entra.
    expect($p->decorrenza->toDateString())->toBe('2026-01-01')
        ->and($righe)->toHaveCount(2)->and($righe->sum('saldo_iniziale'))->toBe(0)
        ->and($righe->pluck('esercizio_id')->unique()->values()->all())->toBe([$e27->id])
        ->and($righe->pluck('esercizio_origine_id')->unique()->values()->all())->toBe([$e25->id])
        ->and((int) $righe->firstWhere('anagrafica_id', $s->persona('neri')->id)->saldo_iniziale)->toBe(75288);
});

it('1407 — la successione: gli eredi dal 01/01/2026, e il riquadro delle spese dopo il decesso prende solo il 2025', function () {
    [$s, $e25] = atmScenario($this);
    $s->persona('anna');
    $anna = (int) $s->persona('anna')->id;

    $r = $this->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s->c, $s->unita['3']]),
        $s->modulo('successione', '3', 'galli', null, '2025-06-15', ['eredi' => ['anna' => 100], 'riferimento' => 'anna']))->assertOk()->json();
    expect($r['riferimento']['entrante_dal'])->toBe('2026-01-01')
        ->and($r['riferimento']['frase_atto'])->toStartWith('Il decesso del 15/06/2025 è nel 2025, già approvato: nei conti Anna entra dal 01/01/2026.');

    // Le coppie del conguaglio al giorno del decesso, una nel 2025 approvato e una nel 2026 terminato: con la decorrenza nuova il riquadro prende solo
    // quella del 2025, perché il 2026 si ricalcola con gli eredi (prima, con il 01/01/2027, le prendeva tutte e due e chiamava chiuso il 2026). Il metodo
    // del riquadro non è cambiato: ciò che morde è la decorrenza, provata sopra dall'anteprima.
    $coppie = [
        ['gestione_id' => (int) $s->gestioni['Ordinaria']['g']->id, 'gestione' => 'Ordinaria', 'immobile_id' => (int) $s->unita['3']->id, 'esercizio_id' => (int) $e25->id, 'anagrafica_entrante_id' => $anna, 'importo' => 30000],
        ['gestione_id' => (int) $s->gestioni['Ordinaria']['g']->id, 'gestione' => 'Ordinaria', 'immobile_id' => (int) $s->unita['3']->id, 'esercizio_id' => (int) $s->e->id, 'anagrafica_entrante_id' => $anna, 'importo' => 50000],
    ];
    $riquadro = SuccessioneTardiva::riquadro((int) $s->c->id, $coppie, [$anna => 'Anna'], 'Galli', ['Interno 3'], CarbonImmutable::parse('2025-06-15'), CarbonImmutable::parse('2026-01-01'), null);
    expect($riquadro['importo'])->toBe(30000)
        ->and(array_column($riquadro['esercizi'], 'id'))->toBe([(int) $e25->id])
        ->and($riquadro['titolo'])->toBe('Le spese del 2025 dopo il decesso');
});

it('1407 — la correzione a mano di una riga nel 2025 approvato dice che la titolarità può cambiare dal 01/01/2026, non dal 01/01/2027', function () {
    [$s, $e25] = atmScenario($this);

    expect(TitolaritaNellAnnoChiuso::frase('2025-06-15', $e25))
        ->toBe('Il 15/06/2025 è nell\'«Esercizio 2025», approvato: la titolarità può cambiare dal 01/01/2026. Per un atto di quella data usa il passaggio.')
        ->and(TitolaritaNellAnnoChiuso::frase('2025-06-15', $e25, 'decorrenza'))
        ->toBe('Il 15/06/2025 è nell\'«Esercizio 2025», approvato: nei conti il passaggio può valere dal 01/01/2026.')
        ->and(TitolaritaNellAnnoChiuso::frase('2025-06-15', $e25, 'quota'))
        ->toStartWith('Questa riga vale anche nell\'«Esercizio 2025», approvato, e lì la quota non cambia più. Per una quota diversa dal 01/01/2026 registra il passaggio, o chiudi questa riga al 31/12/2025');
});

it('1407 — due anni approvati di fila e poi un terminato: le coppie del 2025 e del 2026, Neri dal 01/01/2027, le righe nei saldi del 2028', function () {
    [$s, $e25, $e27] = atmScenario($this);
    $ordinaria = (int) $s->gestioni['Ordinaria']['g']->id;
    // Il 2026 approvato con le spese di Galli (€ 1.200,00), il 2027 terminato, il 2028 in corso.
    DB::table('esercizi')->where('id', $s->e->id)->update(['stato' => Esercizio::APPROVATO]);
    DB::table('esercizi')->where('id', $e27->id)->update(['stato' => Esercizio::TERMINATO]);
    $e28 = Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2028', 'data_inizio' => '2028-01-01', 'data_fine' => '2028-12-31', 'stato' => 'aperto']);
    DB::table('esercizio_gestione')->insertOrIgnore(['esercizio_id' => $e28->id, 'gestione_id' => $ordinaria, 'attiva' => true, 'created_at' => now(), 'updated_at' => now()]);
    RendicontoVersione::create(['condominio_id' => $s->c->id, 'esercizio_id' => $s->e->id, 'numero' => 1, 'stato' => RendicontoVersione::APPROVATA, 'forma' => RendicontoVersione::FORMA,
        'cifre' => ['forma' => RendicontoVersione::FORMA, 'conguaglio' => ['gestioni' => [['gestione_id' => $ordinaria, 'nome' => 'Ordinaria', 'tipo' => 'ordinaria']],
            'righe' => [['gestione_id' => $ordinaria, 'anagrafica_id' => $s->persona('galli')->id, 'immobile_id' => $s->unita['3']->id, 'nome' => 'Galli', 'unita' => 'Int. 3', 'a' => 120000,
                'personali' => 0, 'b' => ['totale' => 120000], 'conguaglio' => 0, 'posizione' => 0, 'saldo' => 0, 'non_disponibile' => null]]]],
        'calcolato_il' => '2027-03-01 10:00:00', 'data_delibera' => '2027-03-10', 'riparto_approvato' => true, 'pdf' => ['parti' => [], 'documenti' => []]]);
    $this->travelTo('2028-03-20 10:00:00');

    $g = atmAnteprima($this, $s, '2025-06-15', ['giorni_dell_anno_chiuso' => GiorniDellAnnoChiuso::PAREGGIA])['rate']['giorni_dell_anno_chiuso'];
    expect(array_column($g['esercizi'], 'importo'))->toBe([75288, 120000]);

    $p = atmRegistra($this, $s, ['giorni_dell_anno_chiuso' => GiorniDellAnnoChiuso::PAREGGIA]);
    $righe = Saldo::where('subentro_id', $p->id)->get();
    expect($p->decorrenza->toDateString())->toBe('2027-01-01')
        ->and($righe)->toHaveCount(4)->and($righe->sum('saldo_iniziale'))->toBe(0)
        ->and($righe->pluck('esercizio_id')->unique()->values()->all())->toBe([$e28->id]);
});

it('1407 — l\'annullamento rifiutato dice da quando vale il passaggio giusto: il primo giorno del primo esercizio dopo che non è chiuso', function () {
    [$s, , $e27] = atmScenario($this);
    // Una vendita con l'atto nel 2026 terminato vale dal suo giorno; poi il 2026 si approva, e il passaggio non si annulla più.
    $p = atmRegistra($this, $s, [], '2026-05-10');
    expect($p->decorrenza->toDateString())->toBe('2026-05-10');
    DB::table('esercizi')->where('id', $s->e->id)->update(['stato' => Esercizio::APPROVATO]);

    expect(\App\Actions\Subentro\AnnullaPassaggioAction::motivoDellEsercizioChiuso($p->fresh(), collect([$p->fresh()])))
        ->toEndWith('Se il passaggio è sbagliato, registra quello giusto: nei conti vale dal 01/01/2027, il primo giorno del 2027.');
});

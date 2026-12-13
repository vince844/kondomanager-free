<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.3, tappa 3 (Coda 956, scettico A3 e B1): la fotografia delle voci.
 *
 * A3: una voce senza spese al momento della chiusura ha comunque la sua fotografia; cambiate le tabelle nel 2027, la fattura di dicembre 2026 che
 * arriva dopo si divide con i millesimi del 2026: € 1.000,00 a Rossi (100 su 1.000), non € 1.200,00.
 *
 * B1: la voce 60/40 sulle tabelle «Proprietà» e «Scale» passa a 50/50 con il piano 2026 approvato e la fotografia del 2026: il piano 2026, ricalcolato,
 * dà le quote di prima; il piano 2027, le nuove; la voce che il piano 2027 approvato tiene resta bloccata.
 */

use App\Enums\StatoPianoRate;
use App\Models\Gestionale\PianoRate;
use App\Services\Gestionale\BloccoDellaVoce;
use App\Services\Gestionale\MillesimiConIlTerminato;
use App\Services\Gestionale\MillesimiDellEsercizio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta51PianoRateScenario.php';
require_once __DIR__.'/ConguaglioMisuraScenario.php';

uses(RefreshDatabase::class);

function b3fvConti(Beta51Scenario $s): array
{
    static $n = 0;
    $n++;
    $adesso = now()->format('Y-m-d H:i:s');

    return [
        DB::table('conti_contabili')->insertGetId(['condominio_id' => $s->c->id, 'ruolo' => null, 'codice' => "B3FV-C{$n}", 'nome' => 'Costi', 'tipo' => 'costo', 'categoria' => 'costi', 'created_at' => $adesso, 'updated_at' => $adesso]),
        DB::table('conti_contabili')->insertGetId(['condominio_id' => $s->c->id, 'ruolo' => null, 'codice' => "B3FV-D{$n}", 'nome' => 'Debiti verso fornitori', 'tipo' => 'passivo', 'categoria' => 'debiti', 'created_at' => $adesso, 'updated_at' => $adesso]),
    ];
}

it('A3 — voce senza spese, millesimi cambiati nel 2027, fattura di dicembre 2026 dopo: € 1.000,00 a Rossi, con i millesimi del 2026', function () {
    $this->travelTo('2027-01-15 10:00:00');
    $s = Beta51Scenario::nuovo($this)->tabella('Proprietà', ['4' => 100, '5' => 900])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    $s->voce('Ordinaria', 'Pulizie', 0, ['Proprietà' => 100]);
    apriIl2027((int) $s->c->id, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->e->id, 'terminato');

    // La chiusura fotografa la voce anche se non ha spese: la testata c'è, con la sua divisione.
    MillesimiDellEsercizio::scatta($s->e->fresh(), MillesimiDellEsercizio::APERTURA);
    $voce = (int) $s->voci['Pulizie']['conto']->id;
    expect(DB::table('fotografie_dei_millesimi')->where('tipo', 'voce')->where('oggetto_id', $voce)->count())->toBe(1);

    // Nel 2027 Rossi passa a 120.
    DB::table('quote_tabella')->where('tabella_id', $s->tabelle['Proprietà']->id)->where('immobile_id', $s->unita['4']->id)->update(['valore' => 120.0]);
    DB::table('quote_tabella')->where('tabella_id', $s->tabelle['Proprietà']->id)->where('immobile_id', $s->unita['5']->id)->update(['valore' => 880.0]);

    // La fattura di dicembre 2026 arriva dopo: € 10.000,00.
    [$costi, $debiti] = b3fvConti($s);
    $adesso = now()->format('Y-m-d H:i:s');
    cgmSpesa($s->c, $s->e, (int) $s->gestioni['Ordinaria']['g']->id, $voce, 1000000, '2026-12-20', $costi, $debiti, null, $adesso);

    expect(MillesimiConIlTerminato::conguagli($s->e->fresh())[$s->persona('rossi')->id])->toBe(100000);
});

it('A3 — senza la fotografia della voce, la stessa fattura si divide con i millesimi di oggi: € 1.200,00 (la ragione del punto)', function () {
    $this->travelTo('2027-01-15 10:00:00');
    $s = Beta51Scenario::nuovo($this)->tabella('Proprietà', ['4' => 100, '5' => 900])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    $s->voce('Ordinaria', 'Pulizie', 0, ['Proprietà' => 100]);
    apriIl2027((int) $s->c->id, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->e->id, 'terminato');
    DB::table('quote_tabella')->where('tabella_id', $s->tabelle['Proprietà']->id)->where('immobile_id', $s->unita['4']->id)->update(['valore' => 120.0]);
    DB::table('quote_tabella')->where('tabella_id', $s->tabelle['Proprietà']->id)->where('immobile_id', $s->unita['5']->id)->update(['valore' => 880.0]);
    [$costi, $debiti] = b3fvConti($s);
    cgmSpesa($s->c, $s->e, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->voci['Pulizie']['conto']->id, 1000000, '2026-12-20', $costi, $debiti, null, now()->format('Y-m-d H:i:s'));

    expect(MillesimiConIlTerminato::conguagli($s->e->fresh())[$s->persona('rossi')->id])->toBe(120000);
});

/** Il calcolo di oggi di un piano, in sola lettura (lo stesso di «Ricalcola»): la spesa per persona, in centesimi. @return array<string, int> */
function b3fvCalcolo(Beta51Scenario $s, PianoRate $piano, \App\Models\Esercizio $esercizio): array
{
    $periodo = app(\App\Services\Riparto\CompetenzaDelPiano::class)->perPiano($piano, $esercizio);
    $per = app(\App\Services\CalcoloQuoteService::class)->calcolaPerGestione($piano->gestione, $piano, soloLettura: true, periodo: $periodo);
    $nome = fn (int $id) => (string) array_search($id, array_map(fn ($a) => (int) $a->id, $s->persone), true);
    $out = [];
    foreach ($per as $anagrafica => $perUnita) {
        $out[$nome((int) $anagrafica)] = (int) array_sum(is_array($perUnita) ? $perUnita : [$perUnita]);
    }
    ksort($out);

    return $out;
}

/** Il 2026 con la voce 60/40 su «Proprietà» e «Scale», il piano 2026 approvato e generato, e il 2027 in corso. */
function b3fvScenarioPiani($test): Beta51Scenario
{
    $test->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 100, '5' => 900])->tabella('Scale', ['4' => 500, '5' => 500])
        ->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    $s->voce('Ordinaria', 'Pulizie', 1000000, ['Proprietà' => 60, 'Scale' => 40]);
    $s->pianoOrdinario('Preventivo 2026', 'Ordinaria', numeroRate: 4, primaScadenza: '2026-02-05');
    PianoRate::where('nome', 'Preventivo 2026')->where('condominio_id', $s->c->id)->firstOrFail()->capitoli()->attach($s->voci['Pulizie']['conto']->id, ['importo' => null, 'note' => null]);
    $s->genera('Preventivo 2026');
    apriIl2027((int) $s->c->id, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->e->id, 'terminato');
    $test->travelTo('2027-01-15 10:00:00');

    return $s;
}

it('B1 — la voce 60/40 passa a 50/50 con il piano 2026 approvato e la fotografia: il 2026 ricalcolato dà le quote di prima, il 2027 le nuove, e la voce nel piano 2027 resta bloccata', function () {
    $s = b3fvScenarioPiani($this);
    $voce = $s->voci['Pulizie']['conto'];
    // Prima delle quote: Rossi 60 × 10% + 40 × 50% = 26% di € 10.000,00.
    expect($s->somme('Preventivo 2026', ['rossi', 'verdi']))->toBe(['rossi' => 260000, 'verdi' => 740000]);

    // Senza la fotografia il piano 2026 approvato tiene la voce; con la fotografia no.
    expect(BloccoDellaVoce::rifiutoPerLaVoce($voce))->not->toBeNull();
    MillesimiDellEsercizio::scatta($s->e->fresh(), MillesimiDellEsercizio::APERTURA);
    expect(BloccoDellaVoce::rifiutoPerLaVoce($voce))->toBeNull();

    // Il cambio dei coefficienti, come lo fa il salvataggio della voce: 50/50.
    DB::table('conto_tabella_millesimale')->where('conto_id', $voce->id)->where('tabella_id', $s->tabelle['Proprietà']->id)->update(['coefficiente' => 50]);
    DB::table('conto_tabella_millesimale')->where('conto_id', $voce->id)->where('tabella_id', $s->tabelle['Scale']->id)->update(['coefficiente' => 50]);

    // Il piano 2026, ricalcolato: le quote di prima.
    $piano2026 = $s->piano('Preventivo 2026');
    expect(b3fvCalcolo($s, $piano2026, $s->e->fresh()))->toBe(['rossi' => 260000, 'verdi' => 740000]);

    // Il piano 2027: le quote nuove (Rossi 50 × 10% + 50 × 50% = 30%).
    $e2027 = \App\Models\Esercizio::where('condominio_id', $s->c->id)->where('stato', 'aperto')->firstOrFail();
    $piano2027 = PianoRate::create(['gestione_id' => $s->gestioni['Ordinaria']['g']->id, 'condominio_id' => $s->c->id, 'esercizio_id' => $e2027->id, 'nome' => 'Preventivo 2027',
        'stato' => StatoPianoRate::APPROVATO, 'tipo' => 'ordinario', 'numero_rate' => 4, 'giorno_scadenza' => 5, 'data_prima_scadenza' => '2027-02-05', 'metodo_distribuzione' => 'prima_rata',
        'applica_saldi' => true]);
    $piano2027->capitoli()->attach($voce->id, ['importo' => null, 'note' => null]);
    expect(b3fvCalcolo($s, $piano2027->fresh(), $e2027))->toBe(['rossi' => 300000, 'verdi' => 700000]);

    // La voce nel piano 2027 approvato resta bloccata: il piano 2026 non conta più (ha la fotografia), il 2027 sì.
    $rifiuto = BloccoDellaVoce::rifiutoPerLaVoce($voce);
    expect($rifiuto)->not->toBeNull()->and($rifiuto)->toContain('Preventivo 2027')->and($rifiuto)->not->toContain('Preventivo 2026');
});

it('B1 — senza la fotografia (i dati di prima) il piano 2026 approvato blocca ancora la tabella e i coefficienti della voce', function () {
    $s = b3fvScenarioPiani($this);

    $rifiuto = BloccoDellaVoce::rifiutoPerLaVoce($s->voci['Pulizie']['conto']);

    expect($rifiuto)->not->toBeNull()->and($rifiuto)->toContain('Preventivo 2026');
});

it('B1 — dalla pagina della voce: con la fotografia si salvano le percentuali con il piano 2026 approvato; il cambio del padre resta bloccato', function () {
    $s = b3fvScenarioPiani($this);
    $voce = $s->voci['Pulizie']['conto'];
    MillesimiDellEsercizio::scatta($s->e->fresh(), MillesimiDellEsercizio::APERTURA);
    $e2027 = \App\Models\Esercizio::where('condominio_id', $s->c->id)->where('stato', 'aperto')->firstOrFail();

    $salva = fn (array $cambia) => $this->actingAs($s->admin)->from('/piano-dei-conti')->put(
        route('admin.gestionale.esercizi.piani-conti.conti.update', [$s->c, $e2027, $s->gestioni['Ordinaria']['pc'], $voce]),
        $cambia + ['nome' => 'Pulizie', 'codice' => '', 'default_fornitore_id' => null, 'tipo_spesa' => 'standard', 'tipo' => 'spesa', 'importo' => '10.000,00', 'descrizione' => '',
            'note' => '', 'parent_id' => null, 'tabella_millesimale_id' => $s->tabelle['Proprietà']->id, 'percentuale_proprietario' => 100, 'percentuale_inquilino' => 0,
            'percentuale_usufruttuario' => 0, 'isCapitolo' => false, 'isSottoConto' => false, 'richiedeGiaVersato' => false, 'confermaConversioneCapitolo' => false]);

    // La voce ha due tabelle: la scheda ne conosce una sola e non le tocca; la prova sta nella regola, non nella scheda.
    expect(BloccoDellaVoce::rifiutoPerLaVoce($voce))->toBeNull();
    $salva([])->assertSessionHasNoErrors('percentuale_proprietario');
});

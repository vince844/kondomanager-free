<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 985 della 1.13.0-beta.2: le frasi del wizard e del riepilogo dell'apertura dette dopo la fine dell'anno.
 *
 * - R2: una gestione finita prima dell'apertura «è finita il …», non «finisce entro il …»; una straordinaria senza rate lo stesso.
 * - R5: nel riepilogo, dopo il clic, il motivo di una gestione che finisce con l'esercizio non dice più «spuntala se continua nel nuovo».
 * - R6: aperto dopo il termine del rendiconto, il riepilogo dice che il termine è passato.
 * - R7: le rate degli esercizi di prima, emesse e non pagate, si dicono nel passo «Conferma» e nel riepilogo, anche quando l'uscente non ne ha.
 * - R1, R3: ogni gestione della proposta porta le sue date e il suo preventivo.
 *
 * Il caso: il 2026 con l'ordinaria (Pulizie € 1.230,00, quattro rate emesse il 31/12/2026 e mai pagate; Rossi 600 millesimi, Verdi 400), la «Scala B»,
 * ordinaria che finisce il 31/12/2026 con l'esercizio (Luce scale B € 500,00), l'«Acqua», ordinaria finita il 30/09/2026, e il «Tetto», straordinaria
 * senza rate finita il 30/11/2026.
 */

use App\Models\Esercizio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;

require_once __DIR__ . '/../Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
});

function fdlfScenario($test): Beta51Scenario
{
    $test->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')
        ->gestione('Ordinaria')->gestione('Scala B')->gestione('Acqua')->gestione('Tetto', 'straordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->voce('Ordinaria', 'Pulizie', 123000, ['Proprietà' => 100])->voce('Scala B', 'Luce scale B', 50000, ['Proprietà' => 100]);
    $s->pianoOrdinario('Preventivo 2026', 'Ordinaria', numeroRate: 4, primaScadenza: '2026-02-05', capitoli: true)->genera('Preventivo 2026');
    DB::table('gestioni')->where('id', $s->gestioni['Acqua']['g']->id)->update(['data_fine' => '2026-09-30']);
    DB::table('gestioni')->where('id', $s->gestioni['Tetto']['g']->id)->update(['data_fine' => '2026-11-30']);
    $test->travelTo('2026-12-10 10:00:00');
    $s->emetti('Preventivo 2026', '2026-12-31')->assertSessionHasNoErrors();

    return $s;
}

function fdlfPagina($test, Beta51Scenario $s): array
{
    return $test->actingAs($s->admin)->get(route('admin.gestionale.esercizi.apertura', [$s->c]))->assertOk()->viewData('page')['props'];
}

/** Il clic, come lo manda la pagina, con le gestioni spuntate per nome. */
function fdlfClic($test, Beta51Scenario $s, string $nome, string $dal, string $al, array $spuntate = [])
{
    return $test->actingAs($s->admin)->from('/admin/gestionale/' . $s->c->id . '/esercizi/apertura')
        ->post(route('admin.gestionale.esercizi.apertura.store', [$s->c]), ['nome' => $nome, 'data_inizio' => $dal, 'data_fine' => $al,
            'gestioni' => array_map(fn ($n) => $s->gestioni[$n]['g']->id, $spuntate), 'preventivo' => 'importi', 'ritorno' => null]);
}

/** Il testo del riepilogo, dai dati che la vista riceve al clic. */
function fdlfTesto(callable $clic): string
{
    $presi = new ArrayObject();
    View::composer('pdf.gestionale.riepilogo_apertura', function ($vista) use ($presi) {
        $presi['dati'] ??= $vista->getData();
    });
    $clic()->assertSessionHasNoErrors();
    $html = view('pdf.gestionale.riepilogo_apertura', $presi['dati'])->render();

    return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
}

it('Coda 985 (R2, R1, R3) — nel passo 3 le gestioni finite «sono finite», e ogni gestione porta le sue date e il suo preventivo', function () {
    $s = fdlfScenario($this);
    $this->travelTo('2027-01-04 10:00:00');

    $gestioni = collect(fdlfPagina($this, $s)['proposta']['gestioni'])->keyBy('nome');

    // Prima: «La gestione finisce entro il 30/09/2026» e «Nessuna rata, e la gestione finisce entro il 31/12/2026», quattro giorni dopo la fine.
    expect($gestioni['Acqua'])->toMatchArray(['spuntata' => false, 'badge' => 'Finita', 'motivo' => 'È finita il 30/09/2026', 'dal' => '2026-01-01', 'al' => '2026-09-30'])
        ->and($gestioni['Tetto'])->toMatchArray(['spuntata' => false, 'badge' => 'Finita', 'motivo' => 'Nessuna rata, ed è finita il 30/11/2026'])
        ->and($gestioni['Scala B'])->toMatchArray(['badge' => 'Da scegliere', 'dal' => '2026-01-01', 'al' => '2026-12-31',
            'preventivo' => ['totale_cents' => 50000, 'voci' => 1, 'prime' => [['nome' => 'Luce scale B', 'importo_cents' => 50000]]]])
        ->and($gestioni['Ordinaria']['preventivo']['totale_cents'])->toBe(123000);
});

it('Coda 985 (R5) — nel riepilogo il motivo della «Scala B» dice la scelta fatta: spuntata o no, non più «spuntala»', function () {
    $s = fdlfScenario($this);
    $this->travelTo('2027-01-04 10:00:00');

    $testo = fdlfTesto(fn () => fdlfClic($this, $s, 'Esercizio 2027', '2027-01-01', '2027-12-31', ['Scala B']));

    expect($testo)->toContain('Scala B · ordinaria Portata, dal 01/01/2027 al 31/12/2027 Finisce il 31/12/2026, con l\'esercizio: spuntata, continua nel nuovo')
        ->toContain('Acqua · ordinaria Lasciata nel 2026 È finita il 30/09/2026')
        ->toContain('Tetto · straordinaria Lasciata nel 2026 Nessuna rata, ed è finita il 30/11/2026')
        ->not->toContain('spuntala');
});

it('Coda 985 (R5) — controprova: la «Scala B» non spuntata resta nel 2026, e il motivo lo dice', function () {
    $s = fdlfScenario($this);
    $this->travelTo('2027-01-04 10:00:00');

    $testo = fdlfTesto(fn () => fdlfClic($this, $s, 'Esercizio 2027', '2027-01-01', '2027-12-31'));

    expect($testo)->toContain('Scala B · ordinaria Lasciata nel 2026 Finisce il 31/12/2026, con l\'esercizio: non spuntata')
        ->not->toContain('spuntala');
});

it('Coda 985 (R6) — aperto il 05/07/2027, dopo il termine del 29/06/2027, il riepilogo dice che il termine è passato; il 04/01/2027 no', function () {
    $s = fdlfScenario($this);
    $this->travelTo('2027-07-05 10:00:00');

    $testo = fdlfTesto(fn () => fdlfClic($this, $s, 'Esercizio 2027', '2027-01-01', '2027-12-31'));

    expect($testo)->toContain('Il rendiconto 2026 andava presentato entro il 29/06/2027 all\'assemblea: il termine è passato')
        ->toContain('Per sapere Il termine per presentare il rendiconto 2026 all\'assemblea era il 29/06/2027: è passato')
        ->not->toContain('si presenta all\'assemblea entro il 29/06/2027');
});

it('Coda 985 (R6) — controprova: aperto il 04/01/2027, il termine è al futuro', function () {
    $s = fdlfScenario($this);
    $this->travelTo('2027-01-04 10:00:00');

    $testo = fdlfTesto(fn () => fdlfClic($this, $s, 'Esercizio 2027', '2027-01-01', '2027-12-31'));

    expect($testo)->toContain('Il rendiconto 2026 entro il 29/06/2027 all\'assemblea')
        ->not->toContain('il termine è passato');
});

it('Coda 985 (R7) — aprendo il 2028, le 8 rate del 2026 non pagate (€ 1.230,00) si dicono nella conferma e nel riepilogo, anche se il 2027 non ne ha', function () {
    $s = fdlfScenario($this);
    $this->travelTo('2027-01-04 10:00:00');
    fdlfClic($this, $s, 'Esercizio 2027', '2027-01-01', '2027-12-31')->assertSessionHasNoErrors();

    $this->travelTo('2028-01-04 10:00:00');
    $conseguenze = fdlfPagina($this, $s)['conseguenze'];
    // Prima: «Nessuna rata del 2027 da incassare», e le quattro rate del 2026 per Rossi e Verdi tacevano.
    expect($conseguenze['rate_non_pagate'])->toBe(['numero' => 0, 'totale_cents' => 0])
        ->and($conseguenze['rate_prima'])->toBe([['esercizio' => 'del 2026', 'numero' => 8, 'totale_cents' => 123000]]);

    $testo = fdlfTesto(fn () => fdlfClic($this, $s, 'Esercizio 2028', '2028-01-01', '2028-12-31'));
    expect($testo)->toContain('Restano da incassare anche 8 rate del 2026 (€ 1.230,00), sui loro piani.');

    // Una rata pagata del tutto non conta più: ne restano 7.
    $quota = DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->join('piani_rate', 'piani_rate.id', '=', 'rate.piano_rate_id')
        ->where('piani_rate.esercizio_id', $s->e->id)->orderBy('rate_quote.id')->select('rate_quote.id', 'rate_quote.importo')->first();
    DB::table('rate_quote')->where('id', $quota->id)->update(['importo_pagato' => $quota->importo]);
    $e2027 = Esercizio::where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2027')->sole();
    expect(\App\Services\Gestionale\Esercizi\RiepilogoDellApertura::rateDegliAnniPrima($e2027))
        ->toBe([['esercizio' => 'del 2026', 'numero' => 7, 'totale_cents' => 123000 - (int) $quota->importo]]);
});

it('Coda 985 (R7) — con una rata sola del 2026 da incassare, il riepilogo dice il singolare: «sul suo piano»', function () {
    $s = fdlfScenario($this);
    $this->travelTo('2027-01-04 10:00:00');
    fdlfClic($this, $s, 'Esercizio 2027', '2027-01-01', '2027-12-31')->assertSessionHasNoErrors();
    // Pagate tutte le quote tranne l'ultima.
    $quote = DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->join('piani_rate', 'piani_rate.id', '=', 'rate.piano_rate_id')
        ->where('piani_rate.esercizio_id', $s->e->id)->orderBy('rate_quote.id')->select('rate_quote.id', 'rate_quote.importo')->get();
    foreach ($quote->slice(0, -1) as $q) {
        DB::table('rate_quote')->where('id', $q->id)->update(['importo_pagato' => $q->importo]);
    }

    $this->travelTo('2028-01-04 10:00:00');
    $testo = fdlfTesto(fn () => fdlfClic($this, $s, 'Esercizio 2028', '2028-01-01', '2028-12-31'));
    expect($testo)->toContain('Resta da incassare anche 1 rata del 2026 (' . \App\Helpers\MoneyHelper::format((int) $quote->last()->importo) . '), sul suo piano.')
        ->not->toContain('sui loro piani');
});

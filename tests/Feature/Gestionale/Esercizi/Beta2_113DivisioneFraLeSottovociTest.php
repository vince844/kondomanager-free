<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, Coda 1001: il motore divide la cifra di un capitolo senza tabelle fra le sue sottovoci in proporzione ai loro importi
 * (`CalcoloQuoteService::ripartoFraIFigli`). Gli importi sono quelli dell'esercizio del piano (la fotografia della decisione 1122, `ImportoDellaVoce`),
 * non `conti.importo`, che dopo l'apertura è il preventivo del nuovo esercizio.
 *
 * Il caso in cifre: il piano del 2026 chiede «Manutenzione» € 1.000,00, divisa fra Ascensorino € 600,00 (Proprietà, 600/400) e Cancello € 400,00 (Scale,
 * 200/800): Rossi € 440,00 e Verdi € 560,00. Il 2027 si apre con «Parti vuoto»: le due sottovoci vanno a € 0,00 nel 2027, e il motore divideva a parti
 * uguali anche il piano del 2026, € 400,00 e € 600,00, con «allineato» sul piano; i € 40,00 si spostavano al primo «Ricalcola».
 *
 * Non copre: il consuntivo, che passa dalla stessa divisione con l'esercizio del rendiconto.
 */

use App\Models\Esercizio;
use App\Services\CalcoloQuoteService;
use App\Services\PianoRateQuoteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/../Beta51PianoRateScenario.php';
require_once __DIR__ . '/../GestionaleTestHelpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    \Illuminate\Support\Facades\Storage::fake('local');
});

/** Il 2026 con «Manutenzione» € 1.000,00 senza tabelle, divisa fra Ascensorino € 600,00 e Cancello € 400,00; il piano «Rate 2026» chiede solo lei. */
function dfsCaso($test): Beta51Scenario
{
    $test->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 600, '5' => 400])->tabella('Scale', ['4' => 200, '5' => 800])
        ->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->voce('Ordinaria', 'Manutenzione', 100000, []);
    $s->voce('Ordinaria', 'Ascensorino', 60000, ['Proprietà' => 100]);
    $s->voce('Ordinaria', 'Cancello', 40000, ['Scale' => 100]);
    DB::table('conti')->whereIn('id', [$s->voci['Ascensorino']['conto']->id, $s->voci['Cancello']['conto']->id])->update(['parent_id' => $s->voci['Manutenzione']['conto']->id]);
    $s->pianoOrdinario('Rate 2026', 'Ordinaria', 2, '2026-11-30', 'tutte_rate', capitoli: true);
    DB::table('piano_rate_capitoli')->where('piano_rate_id', $s->piano('Rate 2026')->id)->where('conto_id', '!=', $s->voci['Manutenzione']['conto']->id)->delete();
    $s->genera('Rate 2026');

    return $s;
}

/** «Apri il 2027» dal wizard, senza piani che passano, con la scelta del preventivo. */
function dfsApri($test, Beta51Scenario $s, string $preventivo): void
{
    $test->travelTo('2027-02-20 10:00:00');
    $test->actingAs($s->admin)->from('/admin/gestionale/' . $s->c->id . '/esercizi/apertura')->post(route('admin.gestionale.esercizi.apertura.store', [$s->c]), [
        'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'gestioni' => [], 'preventivo' => $preventivo, 'piani' => [],
    ])->assertSessionHasNoErrors();
}

it('1001 — prima dell\'apertura: Rossi € 440,00 e Verdi € 560,00, il capitolo diviso € 600,00 e € 400,00', function () {
    $s = dfsCaso($this);

    expect($s->somme('Rate 2026'))->toBe(['rossi' => 44000, 'verdi' => 56000])
        ->and(app(CalcoloQuoteService::class)->comeLaDivideIlMotore($s->piano('Rate 2026')->fresh(), (int) $s->voci['Manutenzione']['conto']->id, 100000))
        ->toBe([(int) $s->voci['Ascensorino']['conto']->id => 60000, (int) $s->voci['Cancello']['conto']->id => 40000]);
});

it('1001 — dopo «Parti vuoto» il piano del 2026 divide ancora con gli importi del 2026: € 600,00 e € 400,00, ed è allineato', function () {
    $s = dfsCaso($this);
    dfsApri($this, $s, 'vuoto');

    expect((int) DB::table('conti')->where('id', $s->voci['Ascensorino']['conto']->id)->value('importo'))->toBe(0)
        ->and(app(CalcoloQuoteService::class)->comeLaDivideIlMotore($s->piano('Rate 2026')->fresh(), (int) $s->voci['Manutenzione']['conto']->id, 100000))
        ->toBe([(int) $s->voci['Ascensorino']['conto']->id => 60000, (int) $s->voci['Cancello']['conto']->id => 40000])
        ->and(app(PianoRateQuoteService::class)->statoAllineamento($s->piano('Rate 2026')->fresh()))->toBe(PianoRateQuoteService::ALLINEATO);
});

it('1001 — il ricalcolo del piano del 2026 dopo «Parti vuoto» non sposta i € 40,00: Rossi € 440,00 e Verdi € 560,00', function () {
    $s = dfsCaso($this);
    dfsApri($this, $s, 'vuoto');

    $totali = app(CalcoloQuoteService::class)->calcolaPerGestione($s->gestioni['Ordinaria']['g']->fresh(), $s->piano('Rate 2026')->fresh(), soloLettura: true);
    // [anagrafica => [unità => centesimi]]
    $perPersona = array_map(fn (array $perUnita) => (int) array_sum($perUnita), $totali);

    expect($perPersona[$s->persona('rossi')->id] ?? null)->toBe(44000)
        ->and($perPersona[$s->persona('verdi')->id] ?? null)->toBe(56000);
});

it('1001 — il piano di un esercizio senza fotografia divide con gli importi di oggi, come prima', function () {
    $s = dfsCaso($this);
    // Le sottovoci cambiate a mano nel 2026, senza apertura: niente fotografia, vale `conti.importo`.
    DB::table('conti')->where('id', $s->voci['Ascensorino']['conto']->id)->update(['importo' => 20000]);
    DB::table('conti')->where('id', $s->voci['Cancello']['conto']->id)->update(['importo' => 80000]);

    expect(app(CalcoloQuoteService::class)->comeLaDivideIlMotore($s->piano('Rate 2026')->fresh(), (int) $s->voci['Manutenzione']['conto']->id, 100000))
        ->toBe([(int) $s->voci['Ascensorino']['conto']->id => 20000, (int) $s->voci['Cancello']['conto']->id => 80000]);
});

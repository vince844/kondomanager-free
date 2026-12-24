<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2: le voci scoperte della pagina del piano contano i piani per esercizio, come il selettore (Coda 438), distinguendo
 * l'ordinaria dalla straordinaria che continua (decisione 1147).
 *
 * 1. L'ordinaria: Pulizie a € 1.230,00, «Sposta spesa» di € 200,00 nel piano 2026; nella pagina del piano 2027 Pulizie è scoperta per € 1.230,00, non
 *    per i € 200,00 che il piano del 2026 lascia (prima la pagina contava anche il piano dell'anno prima).
 * 2. La straordinaria che continua: Ponteggi a € 60.000,00 a rate nel piano «Facciata» del 2026; nel 2027 la voce resta coperta da quel piano, nella pagina
 *    di un piano 2027 della facciata fatto dalle voci e nel selettore (prima il selettore la dava libera per € 60.000,00). La pagina del piano «Facciata»,
 *    fatto dalle fatture, non offre voci scoperte: quel piano non le chiede.
 */

use App\Models\Esercizio;
use App\Models\Gestionale\PianoRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/../Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

// Il clic scrive il riepilogo dell'apertura in PDF (1154): sul disco finto, non in quello della cartella.
beforeEach(fn () => \Illuminate\Support\Facades\Storage::fake('local'));

function a3bcVoce(Beta51Scenario $s, string $nome): int
{
    return (int) $s->voci[$nome]['conto']->id;
}

/** Il clic di «Apri il 2027», con le straordinarie `$gestioni` spuntate; restituisce il 2027. */
function a3bcApri($test, Beta51Scenario $s, array $gestioni = []): Esercizio
{
    $test->actingAs($s->admin)->post(route('admin.gestionale.esercizi.apertura.store', [$s->c]), ['nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01',
        'data_fine' => '2027-12-31', 'gestioni' => $gestioni, 'preventivo' => 'importi'])->assertSessionHasNoErrors();

    return Esercizio::where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2027')->sole();
}

/** Le voci scoperte della pagina del piano, per id. */
function a3bcOrfani($test, Beta51Scenario $s, Esercizio $e, PianoRate $p): array
{
    return collect($test->actingAs($s->admin)->get(route('admin.gestionale.esercizi.piani-rate.show', [$s->c, $e, $p]))->assertOk()
        ->viewData('page')['props']['copertura']['orfani'])->keyBy('id')->all();
}

/** La voce nel selettore dei capitoli della gestione, nell'esercizio. */
function a3bcNelSelettore($test, Beta51Scenario $s, string $gestione, Esercizio $e, string $voce): array
{
    return \Illuminate\Support\Arr::only(collect($test->actingAs($s->admin)->getJson(route('admin.gestionale.fetch-capitoli-gestione', [$s->c])
        . '?gestione_id=' . $s->gestioni[$gestione]['g']->id . '&esercizio_id=' . $e->id)->assertOk()->json())
        ->firstWhere('id', a3bcVoce($s, $voce)), ['disabled', 'residuo', 'note']);
}

it('l\'ordinaria: nella pagina del piano 2027 Pulizie è scoperta per € 1.230,00, come nel selettore; nel piano 2026 resta il residuo di € 200,00', function () {
    $this->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($this)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->voce('Ordinaria', 'Pulizie', 123000, ['Proprietà' => 100])->voce('Ordinaria', 'Giardino', 40000, ['Proprietà' => 100]);
    $s->pianoOrdinario('Preventivo 2026', 'Ordinaria', numeroRate: 4, primaScadenza: '2026-02-05', capitoli: true)->genera('Preventivo 2026');
    $this->actingAs($s->admin)->from('/piano')->post(route('admin.gestionale.piani-rate.move-budget', [$s->c, $s->piano('Preventivo 2026')]),
        ['source_id' => a3bcVoce($s, 'Pulizie'), 'destination_id' => a3bcVoce($s, 'Giardino'), 'amount' => '200.00', 'reason' => 'Il giardino costa di più'])
        ->assertSessionHasNoErrors();
    $this->travelTo('2027-01-04 10:00:00');
    $e2027 = a3bcApri($this, $s);
    $piano2027 = PianoRate::create(['condominio_id' => $s->c->id, 'gestione_id' => $s->gestioni['Ordinaria']['g']->id, 'esercizio_id' => $e2027->id,
        'nome' => 'Preventivo 2027', 'tipo' => 'ordinario', 'stato' => 'bozza', 'numero_rate' => 4, 'attivo' => true]);
    $piano2027->capitoli()->attach(a3bcVoce($s, 'Giardino'), ['importo' => null, 'note' => null]);

    $nel2027 = a3bcOrfani($this, $s, $e2027, $piano2027);
    $nel2026 = a3bcOrfani($this, $s, $s->e->fresh(), $s->piano('Preventivo 2026'));

    expect($nel2027[a3bcVoce($s, 'Pulizie')]['importo'])->toBe(123000)
        ->and($nel2027[a3bcVoce($s, 'Pulizie')]['da_sposta_spesa'])->toBeFalse()
        ->and(a3bcNelSelettore($this, $s, 'Ordinaria', $e2027, 'Pulizie')['note'])->toBe('Disp: € 1.230,00')
        ->and($nel2026[a3bcVoce($s, 'Pulizie')]['importo'])->toBe(20000)
        ->and($nel2026[a3bcVoce($s, 'Pulizie')]['da_sposta_spesa'])->toBeTrue();
});

it('la straordinaria che continua: Ponteggi, a rate nel piano «Facciata» del 2026, resta coperta nel 2027, nella pagina di un piano 2027 della facciata e nel selettore', function () {
    $this->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($this)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')
        ->gestione('Ordinaria')->gestione('Rifacimento facciata', 'straordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->voce('Ordinaria', 'Pulizie', 123000, ['Proprietà' => 100])
        ->voce('Rifacimento facciata', 'Ponteggi', 6000000, ['Proprietà' => 100])->voce('Rifacimento facciata', 'Intonaco', 1000000, ['Proprietà' => 100])
        ->voce('Rifacimento facciata', 'Tinta', 300000, ['Proprietà' => 100]);
    $s->pianoOrdinario('Preventivo 2026', 'Ordinaria', numeroRate: 4, primaScadenza: '2026-02-05', capitoli: true)->genera('Preventivo 2026');
    $s->pianoStraordinario('Facciata', 'Rifacimento facciata', ['Ponteggi' => 6000000], '2026-09-15', 6, '2026-10-05')->genera('Facciata');
    DB::table('gestioni')->where('id', $s->gestioni['Rifacimento facciata']['g']->id)->update(['data_fine' => '2027-06-30']);
    $this->travelTo('2027-01-04 10:00:00');
    $e2027 = a3bcApri($this, $s, [$s->gestioni['Rifacimento facciata']['g']->id]);
    $piano2027 = PianoRate::create(['condominio_id' => $s->c->id, 'gestione_id' => $s->gestioni['Rifacimento facciata']['g']->id, 'esercizio_id' => $e2027->id,
        'nome' => 'Tinta 2027', 'tipo' => 'ordinario', 'stato' => 'bozza', 'numero_rate' => 3, 'attivo' => true]);
    $piano2027->capitoli()->attach(a3bcVoce($s, 'Tinta'), ['importo' => null, 'note' => null]);

    $orfani = a3bcOrfani($this, $s, $e2027, $piano2027);

    expect(a3bcOrfani($this, $s, $s->e->fresh(), $s->piano('Facciata')))->toBe([])
        ->and($orfani)->not->toHaveKey(a3bcVoce($s, 'Ponteggi'))
        ->and($orfani[a3bcVoce($s, 'Intonaco')]['importo'])->toBe(1000000)
        ->and(a3bcNelSelettore($this, $s, 'Rifacimento facciata', $e2027, 'Ponteggi'))->toEqual(['residuo' => 0, 'disabled' => true, 'note' => 'Interamente finanziato/Esaurito'])
        ->and(a3bcNelSelettore($this, $s, 'Rifacimento facciata', $e2027, 'Intonaco')['note'])->toBe('Disp: € 10.000,00');
});

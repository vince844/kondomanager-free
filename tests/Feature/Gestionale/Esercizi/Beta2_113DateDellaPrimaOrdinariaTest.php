<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, Coda 986 (decisione 1206): quando si cambiano le date dell'esercizio in corso, la prima ordinaria che aveva le stesse date le segue,
 * e con lei la sua riga in `esercizio_gestione`. Un'ordinaria con date sue non si tocca; il calcolo della competenza resta com'è.
 *
 * Il caso in cifre: l'esercizio dal 01/01 al 31/12/2026 portato dal 01/03/2026 al 28/02/2027 con «Correggi le date». Pulizie € 3.650,00, l'interno 4
 * al 600 ‰ paga € 2.190,00 in 10 rate dal 05/04/2026, emesse fino al 31/12/2026 (€ 1.971,00). Rossi vende a Bianchi dal 01/01/2027: con l'ordinaria
 * rimasta dal 01/01 al 31/12/2026 la competenza del piano era dal 01/03 al 31/12/2026, 306 giorni, e la coppia diceva «306 a Rossi, 0 a Bianchi»
 * (€ 219,00 a debito di Rossi). Con le date che seguono, 306 a Rossi e 59 a Bianchi: € 135,00 a credito di Rossi.
 *
 * Il controllo del passo 1 (1206 (2), scelta delegata): i dati già storti, una prima ordinaria nata con l'esercizio che sta per chiudersi ma con date
 * diverse dalle sue, come nel condominio di prova 242.
 *
 * Non copre: le altre gestioni dell'esercizio (straordinarie, un riscaldamento), il cui periodo nell'esercizio non cambia con le date.
 */

use App\Models\Esercizio;
use App\Models\Gestione;
use App\Services\Riparto\CompetenzaDelPiano;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/Beta2_113ControlliInFrasi.php';

require_once __DIR__ . '/../Beta51PianoRateScenario.php';
require_once __DIR__ . '/../GestionaleTestHelpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    \Illuminate\Support\Facades\Storage::fake('local');
});

/** Il 2026 in corso con l'ordinaria del 2026 (le date dell'esercizio), Pulizie € 3.650,00, l'interno 4 di Rossi al 600 ‰ e il 5 di Verdi al 400 ‰. */
function dpoCaso($test): Beta51Scenario
{
    $test->travelTo('2026-02-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->voce('Ordinaria', 'Pulizie', 365000, ['Proprietà' => 100]);

    return $s;
}

/** «Correggi le date»: la modifica dell'esercizio dalla sua pagina. */
function dpoModifica($test, Beta51Scenario $s, Esercizio $e, string $dal, string $al)
{
    return $test->actingAs($s->admin)->from('/modifica')->put(route('admin.gestionale.esercizi.update', [$s->c, $e]), [
        'nome' => $e->nome, 'descrizione' => $e->nome, 'data_inizio' => $dal, 'data_fine' => $al,
    ]);
}

function dpoPivot(Esercizio $e, Gestione $g): array
{
    $r = DB::table('esercizio_gestione')->where('esercizio_id', $e->id)->where('gestione_id', $g->id)->first();

    return [$r->data_inizio === null ? null : substr((string) $r->data_inizio, 0, 10), $r->data_fine === null ? null : substr((string) $r->data_fine, 0, 10)];
}

function dpoDate(Gestione $g): array
{
    $g = $g->fresh();

    return [$g->data_inizio?->toDateString(), $g->data_fine?->toDateString()];
}

it('986 — le date dell\'in corso portate al 01/03/2026–28/02/2027: la prima ordinaria con le stesse date le segue, e il messaggio lo dice', function () {
    $s = dpoCaso($this);
    $g = $s->gestioni['Ordinaria']['g'];

    dpoModifica($this, $s, $s->e, '2026-03-01', '2027-02-28')->assertSessionHasNoErrors()
        ->assertSessionHas('message.message', fn (string $m) => str_contains($m, 'La gestione «Ordinaria» segue le date nuove: dal 01/03/2026 al 28/02/2027.'));

    expect(dpoDate($g))->toBe(['2026-03-01', '2027-02-28'])
        ->and(dpoPivot($s->e, $g))->toBe([null, null]);
});

it('986 — la competenza del piano dell\'ordinaria è il nuovo periodo intero, 365 giorni, non i 306 in comune con le date di prima', function () {
    $s = dpoCaso($this);
    dpoModifica($this, $s, $s->e, '2026-03-01', '2027-02-28')->assertSessionHasNoErrors();
    $s->pianoOrdinario('Rate 2026', 'Ordinaria', 10, '2026-04-05', 'tutte_rate')->genera('Rate 2026');

    $periodi = app(CompetenzaDelPiano::class)->perPiano($s->piano('Rate 2026')->fresh(), $s->e->fresh())->periodi->toArray();
    expect($periodi)->toBe([['dal' => '2026-03-01', 'al' => '2027-02-28']]);
});

it('986 — la vendita dal 01/01/2027: 306 giorni a Rossi e 59 a Bianchi, € 135,00 a credito di Rossi (prima € 219,00 a suo debito)', function () {
    $s = dpoCaso($this);
    dpoModifica($this, $s, $s->e, '2026-03-01', '2027-02-28')->assertSessionHasNoErrors();
    $s->pianoOrdinario('Rate 2026', 'Ordinaria', 10, '2026-04-05', 'tutte_rate')->genera('Rate 2026');
    $this->travelTo('2027-01-10 10:00:00');
    $s->emetti('Rate 2026', '2026-12-31')->assertSessionHasNoErrors();

    $r = $this->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s->c, $s->unita['4']]),
        $s->modulo('vendita', '4', 'rossi', 'bianchi', '2027-01-01'))->assertOk();
    $frase = collect($r->json('rate.frasi') ?? [])->first(fn ($f) => str_starts_with($f, 'Sulla gestione Ordinaria:'));

    expect($frase)->toContain('credito € 135,00 a Rossi')->toContain('306 a Rossi, 59 a Bianchi');
});

it('986 — un\'ordinaria con date sue (dal 01/01 al 30/09/2026) non si tocca, e il messaggio non dice niente', function () {
    $s = dpoCaso($this);
    $g = $s->gestioni['Ordinaria']['g'];
    $g->update(['data_fine' => '2026-09-30']);

    dpoModifica($this, $s, $s->e, '2026-03-01', '2027-02-28')->assertSessionHasNoErrors()
        ->assertSessionHas('message.message', fn (string $m) => ! str_contains($m, 'segue le date nuove'));

    expect(dpoDate($g))->toBe(['2026-01-01', '2026-09-30']);
});

it('986 — l\'ordinaria agganciata a due esercizi tiene le date del primo anno; segue la sua riga del 2026, che aveva le date dell\'esercizio', function () {
    $this->travelTo('2026-02-10 10:00:00');
    $s = Beta51Scenario::nuovo($this);
    $s->e->update(['nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31', 'stato' => 'terminato']);
    $e25 = $s->e;
    $g = Gestione::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Ordinaria', 'tipo' => 'ordinaria', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31']);
    legaAEsercizio($e25, $g->id);
    $e26 = Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2026', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31', 'stato' => 'aperto']);
    legaAEsercizio($e26, $g->id);
    DB::table('esercizio_gestione')->where('esercizio_id', $e26->id)->where('gestione_id', $g->id)->update(['data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31']);

    dpoModifica($this, $s, $e26, '2026-03-01', '2027-02-28')->assertSessionHasNoErrors()
        ->assertSessionHas('message.message', fn (string $m) => str_contains($m, 'La gestione «Ordinaria» segue le date nuove: dal 01/03/2026 al 28/02/2027.'));

    expect(dpoDate($g))->toBe(['2025-01-01', '2025-12-31'])
        ->and(dpoPivot($e26, $g))->toBe(['2026-03-01', '2027-02-28'])
        ->and(dpoPivot($e25, $g))->toBe([null, null]);
});

it('986 — una seconda ordinaria con le stesse date non è la prima e non segue', function () {
    $s = dpoCaso($this);
    $s->gestione('Scala B');
    $seconda = $s->gestioni['Scala B']['g'];

    dpoModifica($this, $s, $s->e, '2026-03-01', '2027-02-28')->assertSessionHasNoErrors();

    expect(dpoDate($s->gestioni['Ordinaria']['g']))->toBe(['2026-03-01', '2027-02-28'])
        ->and(dpoDate($seconda))->toBe(['2026-01-01', '2026-12-31']);
});

/** Le props del wizard e il controllo con la chiave. */
function dpoControllo($test, Beta51Scenario $s, string $chiave): ?array
{
    $props = $test->actingAs($s->admin)->get(route('admin.gestionale.esercizi.apertura', [$s->c]))->assertOk()->viewData('page')['props'];

    return controlloInFrasi(collect($props['controlli'])->firstWhere('chiave', $chiave));
}

it('986, passo 1 (1206 (2)) — dati di prima: l\'ordinaria nata con il 2026 è rimasta dal 01/01 al 31/12/2026 mentre il 2026 va dal 01/03/2026 al 28/02/2027', function () {
    $s = dpoCaso($this);
    // Le date dell'esercizio cambiate prima della 986, senza la gestione: così sono i dati scritti dalle versioni di prima.
    DB::table('esercizi')->where('id', $s->e->id)->update(['data_inizio' => '2026-03-01', 'data_fine' => '2027-02-28']);
    $this->travelTo('2027-03-02 10:00:00');

    expect(dpoControllo($this, $s, 'ordinaria_con_date_sue'))->toMatchArray([
        'livello' => 'da_guardare',
        'frase' => 'La gestione «Ordinaria» va dal 01/01/2026 al 31/12/2026: non sono le date dell\'«Esercizio 2026», allineale',
        'dettaglio' => 'I suoi piani rate contano solo i giorni in comune, dal 01/03/2026 al 31/12/2026: in una vendita le quote si dividono su quei giorni',
        'collegamento' => ['etichetta' => 'Correggi le date della gestione',
            'href' => route('admin.gestionale.esercizi.gestioni.edit', ['condominio' => $s->c->id, 'esercizio' => $s->e->id, 'gestione' => $s->gestioni['Ordinaria']['g']->id], false)],
    ]);
});

it('986, passo 1 — come il 242: l\'esercizio portato al 2025 e l\'ordinaria rimasta nel 2026, nessun giorno in comune', function () {
    $s = dpoCaso($this);
    DB::table('esercizi')->where('id', $s->e->id)->update(['nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31']);
    $this->travelTo('2026-01-05 10:00:00');

    expect(dpoControllo($this, $s, 'ordinaria_con_date_sue'))->toMatchArray([
        'frase' => 'La gestione «Ordinaria» va dal 01/01/2026 al 31/12/2026: non sono le date del 2025, allineale',
        'dettaglio' => 'Nessun giorno in comune con il 2025: i suoi piani rate contano le date dell\'esercizio, ma la gestione ne dice altre',
    ]);
});

it('986, passo 1 — nessun controllo con le date uguali, né per l\'ordinaria agganciata a due esercizi con le date del primo anno', function () {
    $s = dpoCaso($this);
    $this->travelTo('2027-01-05 10:00:00');
    expect(dpoControllo($this, $s, 'ordinaria_con_date_sue'))->toBeNull();

    // Il 2027 aperto dal wizard: l'ordinaria resta con le date del 2026, il suo primo anno, e nel 2027 vale con la riga della pivot.
    $this->actingAs($s->admin)->post(route('admin.gestionale.esercizi.apertura.store', [$s->c]), [
        'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'gestioni' => [], 'preventivo' => 'importi',
    ])->assertSessionHasNoErrors();
    $this->travelTo('2028-01-05 10:00:00');
    expect(dpoControllo($this, $s, 'ordinaria_con_date_sue'))->toBeNull();
});

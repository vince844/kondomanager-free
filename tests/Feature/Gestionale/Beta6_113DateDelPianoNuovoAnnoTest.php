<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.6, Coda 1235 (decisione 1697): «Crea il piano rate del 2027» con «Prima scadenza» vuota.
 *
 * La gestione ordinaria resta la stessa di anno in anno e continua a cominciare il 01/01/2026: il piano del 2027 nasceva con le rate del 20/01–20/04/2026,
 * e Delia leggeva € 1.154,23 scaduti da 357 giorni. Senza una data il calendario parte dal più tardi fra l'inizio della gestione e quello dell'esercizio.
 *
 * Il caso: Delia 418.20, Fausto 333.35, Nives 248.45, preventivo € 2.760,00, 4 rate il giorno 20, il 12/01/2027.
 */

use App\Models\Esercizio;
use App\Models\Gestionale\PianoRate;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/Beta51PianoRateScenario.php';

/** @return array{s: Beta51Scenario, e27: Esercizio, g: int} il 2027 aperto il 12/01/2027 sulla stessa gestione */
function b6dpCaso($test): array
{
    $test->travelTo('2027-01-12 11:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['1' => 418.20, '2' => 333.35, '3' => 248.45])
        ->titolare('1', 'delia')->titolare('2', 'fausto')->titolare('3', 'nives')->gestione('Ordinaria');
    $s->voce('Ordinaria', 'Pulizie', 276000, ['Proprietà' => 100]);
    $g = (int) $s->gestioni['Ordinaria']['g']->id;
    DB::table('gestioni')->where('id', $g)->update(['data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31']);

    return ['s' => $s, 'e27' => apriIl2027((int) $s->c->id, $g, (int) $s->e->id), 'g' => $g];
}

/** @return list<string> le scadenze dell'anteprima, dalla rotta della pagina */
function b6dpAnteprima($test, array $x, Esercizio $e, array $extra = []): array
{
    $r = $test->actingAs($x['s']->admin)->postJson(route('admin.gestionale.esercizi.piani-rate.anteprima-scadenze', [$x['s']->c, $e]),
        $extra + ['gestione_id' => $x['g'], 'numero_rate' => 4, 'giorno_scadenza' => 20, 'data_prima_scadenza' => null])->assertOk();
    preg_match_all('/\d{4}-\d{2}-\d{2}/', $r->getContent(), $m);

    return $m[0];
}

function b6dpCrea($test, array $x, Esercizio $e, array $extra = []): PianoRate
{
    $test->actingAs($x['s']->admin)->post(route('admin.gestionale.esercizi.piani-rate.store', [$x['s']->c, $e]), $extra + ['tipo' => 'ordinario', 'gestione_id' => $x['g'],
        'nome' => 'Preventivo 2027', 'metodo_distribuzione' => 'prima_rata', 'numero_rate' => 4, 'giorno_scadenza' => 20, 'data_prima_scadenza' => null, 'genera_subito' => 1])->assertSessionHasNoErrors();

    return PianoRate::where('nome', 'Preventivo 2027')->sole();
}

/** @return list<string> */
function b6dpScadenze(PianoRate $p): array
{
    return DB::table('rate')->where('piano_rate_id', $p->id)->orderBy('numero_rata')->pluck('data_scadenza')->map(fn ($d) => substr((string) $d, 0, 10))->all();
}

const B6DP_2027 = ['2027-01-20', '2027-02-20', '2027-03-20', '2027-04-20'];

it('il piano del 2027 senza «Prima scadenza»: l\'anteprima e le rate sono del 2027', function () {
    $x = b6dpCaso($this);

    expect(b6dpAnteprima($this, $x, $x['e27']))->toBe(B6DP_2027);
    $p = b6dpCrea($this, $x, $x['e27']);
    expect(b6dpScadenze($p))->toBe(B6DP_2027)
        // La scelta resta vuota: la colonna non si riempie con la data calcolata.
        ->and($p->data_prima_scadenza)->toBeNull()
        ->and((int) DB::table('rate')->where('piano_rate_id', $p->id)->sum('importo_totale'))->toBe(276000);
});

it('la ricorrenza a mano segue la stessa partenza', function (array $regola, array $attese) {
    $x = b6dpCaso($this);
    $regola += ['recurrence_enabled' => 1];

    expect(b6dpAnteprima($this, $x, $x['e27'], $regola))->toBe($attese)
        ->and(b6dpScadenze(b6dpCrea($this, $x, $x['e27'], $regola)))->toBe($attese);
})->with([
    'ogni tre mesi' => [['recurrence_frequency' => 'MONTHLY', 'recurrence_interval' => 3], ['2027-01-20', '2027-04-20', '2027-07-20', '2027-10-20']],
    'ogni due settimane, di lunedì' => [['recurrence_frequency' => 'WEEKLY', 'recurrence_interval' => 2, 'recurrence_by_day' => ['MO']], ['2027-01-11', '2027-01-25', '2027-02-08', '2027-02-22']],
]);

it('con una data scelta non cambia niente, nemmeno se è di un altro anno', function (string $data) {
    $x = b6dpCaso($this);

    expect(b6dpAnteprima($this, $x, $x['e27'], ['data_prima_scadenza' => $data])[0])->toBe($data);
})->with(['2027-03-15', '2026-11-20']);

it('il piano del 2026 parte sempre dal 2026', function () {
    $x = b6dpCaso($this);

    expect(b6dpAnteprima($this, $x, $x['s']->e))->toBe(['2026-01-20', '2026-02-20', '2026-03-20', '2026-04-20']);
});

it('una gestione che comincia dopo l\'inizio dell\'esercizio comanda ancora lei: il riscaldamento da ottobre', function () {
    $x = b6dpCaso($this);
    DB::table('gestioni')->where('id', $x['g'])->update(['data_inizio' => '2027-10-01', 'data_fine' => '2028-04-30']);

    expect(b6dpAnteprima($this, $x, $x['e27']))->toBe(['2027-10-20', '2027-11-20', '2027-12-20', '2028-01-20']);
});

it('un piano nato con le date del 2026 da una versione di prima le corregge con «Ricalcola»', function () {
    $x = b6dpCaso($this);
    $p = b6dpCrea($this, $x, $x['e27']);
    DB::table('rate')->where('piano_rate_id', $p->id)->orderBy('id')->get()->each(fn ($r) => DB::table('rate')->where('id', $r->id)->update(['data_scadenza' => '2026-' . substr((string) $r->data_scadenza, 5)]));
    expect(b6dpScadenze($p)[0])->toBe('2026-01-20');

    $this->actingAs($x['s']->admin)->post(route('admin.gestionale.esercizi.piani-rate.regenerate', [$x['s']->c, $x['e27'], $p]))->assertSessionHasNoErrors();
    expect(b6dpScadenze($p))->toBe(B6DP_2027);
});

it('un piano senza data spostato nel 2027: la frase dice da dove partono le scadenze con «Ricalcola», e ci partono', function () {
    $x = b6dpCaso($this);
    DB::table('esercizi')->where('id', $x['s']->e->id)->update(['stato' => 'aperto']);
    $p = b6dpCrea($this, $x, $x['s']->e, ['nome' => 'Preventivo 2027']);
    expect(b6dpScadenze($p)[0])->toBe('2026-01-20');

    $this->actingAs($x['s']->admin)->put(route('admin.gestionale.esercizi.piani-rate.update-esercizio', [$x['s']->c, $x['s']->e, $p]), ['esercizio_id' => $x['e27']->id])->assertSessionHasNoErrors();
    expect(session('message')['message'])->toBe('Il piano «Preventivo 2027» ora è dell\'esercizio «Esercizio 2027». Le rate sono state calcolate con l\'esercizio di prima: ricalcola il piano, così toglie il già versato di questo esercizio e le scadenze ripartono dal 01/01/2027.');

    $this->actingAs($x['s']->admin)->post(route('admin.gestionale.esercizi.piani-rate.regenerate', [$x['s']->c, $x['e27'], $p]))->assertSessionHasNoErrors();
    expect(b6dpScadenze($p))->toBe(B6DP_2027);
});

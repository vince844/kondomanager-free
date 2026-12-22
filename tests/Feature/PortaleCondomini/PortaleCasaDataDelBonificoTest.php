<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La data e le parole accanto al bonifico nella Casa del portale (1.13.0-beta.6, Coda 1232, decisione 1683).
 *
 * Verdi ha l'interno 3 (450.00 millesimi) e la cantina 7 (50.00), Neri l'interno 5 (500.00). L'ordinaria è di € 1.840,00 in quattro rate dal 15/10: per Verdi
 * € 230,00 l'una. Il riscaldamento è di € 640,00 in due rate dal 15/12: € 160,00 l'una. Oggi è il 30/11/2026: la rata 2 dell'ordinaria è scaduta il 15/11, il
 * prossimo giorno è il 15/12 con € 390,00. Cifre in centesimi. Prefisso `cdb`.
 */

use App\Enums\EventoTipo;
use App\Enums\Role;
use App\Models\Evento;
use App\Models\ImpostazioniCondominio;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/../Gestionale/Beta51PianoRateScenario.php';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
});

/** Il palazzo di Verdi il 10/09, con le cifre del portale accese. Con `$di` è un secondo palazzo della stessa persona. */
function cdbPalazzo($test, ?Beta51Scenario $di = null, int $gas = 64000, int $rateGas = 2, string $dalGas = '2026-12-15', int $saldo = 0): Beta51Scenario
{
    $test->travelTo('2026-09-10 11:00:00');
    $s = Beta51Scenario::nuovo($test);
    $s->admin->givePermissionTo(\Spatie\Permission\Models\Permission::where('guard_name', 'web')->get());
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    ImpostazioniCondominio::updateOrCreate(['condominio_id' => $s->c->id], ['portale_mostra_situazione' => true]);
    if ($di !== null) {
        $s->persone['verdi'] = $di->persona('verdi');
        $s->persone['verdi']->condomini()->syncWithoutDetaching([$s->c->id]);
    }
    $s->tabella('Proprietà', ['3' => 450, '7' => 50, '5' => 500])->titolare('3', 'verdi')->titolare('7', 'verdi')->titolare('5', 'neri')->gestione('Ordinaria')->gestione('Riscaldamento')
        ->voce('Ordinaria', 'Ascensore', 184000, ['Proprietà' => 100])->voce('Riscaldamento', 'Gas', $gas, ['Proprietà' => 100]);
    if ($di === null) {
        $u = User::factory()->create(['email_verified_at' => now()]);
        $u->assignRole(Role::UTENTE->value);
        $s->persona('verdi')->forceFill(['user_id' => $u->id])->save();
    }
    if ($saldo !== 0) {
        $s->saldo('verdi', '3', 'Ordinaria', $saldo);
    }
    $s->pianoOrdinario('Ord', 'Ordinaria', 4, '2026-10-15', 'rata_zero', capitoli: true)->genera('Ord')
        ->pianoOrdinario('Gas', 'Riscaldamento', $rateGas, $dalGas, 'rata_zero', capitoli: true)->genera('Gas');

    return $s;
}

/** @param list<int> $numeri */
function cdbEmette($test, Beta51Scenario $s, string $piano, array $numeri): void
{
    app()->forgetScopedInstances();
    $id = $s->piano($piano)->id;
    $test->actingAs($s->admin)->post(route('admin.gestionale.piani-rate.emetti', [$s->c, $id]), ['data_emissione' => '2026-09-10', 'invia_notifiche' => true,
        'rate_ids' => DB::table('rate')->where('piano_rate_id', $id)->whereIn('numero_rata', $numeri)->pluck('id')->all()])->assertSessionHasNoErrors();
    expect(DB::table('rate')->join('rate_quote as q', 'q.rata_id', '=', 'rate.id')->where('piano_rate_id', $id)->whereIn('numero_rata', $numeri)->whereNull('q.scrittura_contabile_id')->count())->toBe(0);
    session()->flush();
}

/** Verdi paga una rata intera, con `$inPiu` centesimi in più che restano a credito. */
function cdbPaga($test, Beta51Scenario $s, string $piano, string $gestione, int $numero, string $il, int $inPiu = 0): void
{
    app()->forgetScopedInstances();
    $test->travelTo("$il 11:00:00");
    $quote = DB::table('rate_quote as q')->join('rate as r', 'r.id', '=', 'q.rata_id')->where('r.piano_rate_id', $s->piano($piano)->id)->where('r.numero_rata', $numero)
        ->where('q.anagrafica_id', $s->persona('verdi')->id)->get(['q.id', 'q.importo']);
    $e = fn (int $c) => number_format($c / 100, 2, '.', '');
    $test->actingAs($s->admin)->post(route('admin.gestionale.movimenti-rate.store', [$s->c]), ['pagante_id' => $s->persona('verdi')->id, 'cassa_id' => $s->cassa()->id, 'data_pagamento' => $il,
        'importo_totale' => $e((int) $quote->sum('importo') + $inPiu), 'descrizione' => 'Bonifico', 'eccedenza' => $e($inPiu), 'gestione_id' => $s->gestioni[$gestione]['g']->id,
        'dettaglio_pagamenti' => $quote->map(fn ($q) => ['rata_id' => $q->id, 'importo' => $e((int) $q->importo)])->all()])->assertSessionHasNoErrors();
    session()->flush();
}

/** Le voci dei bonifici nella Casa il 30/11: [titolo, importo, badge, spaccato, testo]; «€» e la cifra uniti si leggono come uno spazio. */
function cdbVoci($test, Beta51Scenario $s): array
{
    app()->forgetScopedInstances();
    $test->travelTo('2026-11-30 11:00:00');
    $props = $test->actingAs(User::findOrFail($s->persona('verdi')->fresh()->user_id))->get(route('user.dashboard'))->assertOk()->viewData('page')['props'];
    $test->rossi = collect($props['rate_grafico'])->where('stato', 'scaduta')->sum(fn ($p) => $p['importo'] - $p['versato']);

    return collect($props['da_fare'])->where('tipo', 'rata')->values()->map(fn ($v) => [$v['titolo'], $v['importo'], $v['stato'] . ' ' . $v['giorno'],
        ($v['spaccato'] ?? null) === null ? null : array_values($v['spaccato']), str_replace("\u{00A0}", ' ', $v['testo'])])->all();
}

it('il controllo: € 230,00 scaduti e € 390,00 del 15/12, con lo spaccato', function () {
    $s = cdbPalazzo($this);
    cdbEmette($this, $s, 'Ord', [1, 2, 3]);
    cdbEmette($this, $s, 'Gas', [1]);
    cdbPaga($this, $s, 'Ord', 'Ordinaria', 1, '2026-10-12');

    expect(cdbVoci($this, $s))->toBe([['Da versare entro il 15/12', 62000, 'scaduta 2026-11-15', [23000, 39000, '2026-12-15'], 'Rate 2, 1 e 3, in un bonifico solo.']]);
});

it('T1 — segnalati i € 390,00 del 15/12, restano € 230,00 scaduti il 15/11: «Da versare», senza la data del 15/12', function () {
    $s = cdbPalazzo($this);
    cdbEmette($this, $s, 'Ord', [1, 2, 3]);
    cdbEmette($this, $s, 'Gas', [1]);
    cdbPaga($this, $s, 'Ord', 'Ordinaria', 1, '2026-10-12');
    $this->travelTo('2026-11-30 11:00:00');
    app()->forgetScopedInstances();
    $u = User::findOrFail($s->persona('verdi')->fresh()->user_id);
    $rate = collect($this->actingAs($u)->get(route('user.posizione', ['condominio' => $s->c->id]))->viewData('page')['props']['posizione']['bonifici'][0]['rate'])->where('scadenza', '2026-12-15');
    app()->forgetScopedInstances();
    $this->actingAs($u)->post(route('user.posizione.bonifico'), ['condominio' => $s->c->id, 'promemoria' => $rate->pluck('chiave')->values()->all(), 'importo' => 39000])->assertSessionHasNoErrors();

    expect(cdbVoci($this, $s))->toBe([['Da versare', 23000, 'scaduta 2026-11-15', null, 'Rata 2 · Ordinaria.']]);
});

it('T1 — il credito paga la rata del 15/12, restano € 230,00 scaduti il 15/11: «Da versare», e la frase dice il credito già tolto', function () {
    $s = cdbPalazzo($this, gas: 60000, rateGas: 3, dalGas: '2026-11-15');
    cdbEmette($this, $s, 'Ord', [1, 2]);
    cdbEmette($this, $s, 'Gas', [1, 2, 3]);
    cdbPaga($this, $s, 'Ord', 'Ordinaria', 1, '2026-10-12');
    cdbPaga($this, $s, 'Gas', 'Riscaldamento', 1, '2026-10-13', 10000);

    expect(cdbVoci($this, $s))->toBe([['Da versare', 23000, 'scaduta 2026-11-15', null, 'Rate 2 e 2, in un bonifico solo. Dalla cifra sono già tolti € 100,00 del tuo credito.']]);
});

it('T2 — con € 150,00 di credito la frase lega i € 310,00 già scaduti ai € 460,00 dei punti rossi', function () {
    $s = cdbPalazzo($this, saldo: -15000);
    cdbEmette($this, $s, 'Ord', [0, 1, 2, 3]);
    cdbEmette($this, $s, 'Gas', [1]);

    expect(cdbVoci($this, $s))->toBe([['Da versare entro il 15/12', 70000, 'scaduta 2026-10-15', [31000, 39000, '2026-12-15'],
        'Rate 1, 2, 1 e 3, in un bonifico solo. Dalla cifra sono già tolti € 150,00 del tuo credito.']])
        ->and($this->rossi)->toBe(46000);
});

it('T2 — lo stesso con € 90,00 versati in più sulla rata 1', function () {
    $s = cdbPalazzo($this);
    cdbEmette($this, $s, 'Ord', [1, 2, 3]);
    cdbEmette($this, $s, 'Gas', [1]);
    cdbPaga($this, $s, 'Ord', 'Ordinaria', 1, '2026-10-12', 9000);

    expect(cdbVoci($this, $s))->toBe([['Da versare entro il 15/12', 53000, 'scaduta 2026-11-15', [14000, 39000, '2026-12-15'],
        'Rate 2, 1 e 3, in un bonifico solo. Dalla cifra sono già tolti € 90,00 del tuo credito.']])
        ->and($this->rossi)->toBe(23000);
});

it('T3 — le rate che si pagano chiedendo allo studio hanno lo spaccato anche loro', function () {
    $s = cdbPalazzo($this);
    cdbEmette($this, $s, 'Ord', [1, 2, 3]);
    cdbPaga($this, $s, 'Ord', 'Ordinaria', 1, '2026-10-12');
    Evento::where('tipo', EventoTipo::SCADENZA_RATA_CONDOMINO->value)->delete();

    expect(cdbVoci($this, $s))->toBe([['Da versare entro il 15/12', 46000, 'scaduta 2026-11-15', [23000, 23000, '2026-12-15'], 'Rate 2 e 3: per pagarle chiedi allo studio.']]);
});

it('T3 — due condomìni: ogni bonifico ha il suo spaccato', function () {
    $a = cdbPalazzo($this);
    cdbEmette($this, $a, 'Ord', [1, 2, 3]);
    cdbEmette($this, $a, 'Gas', [1]);
    cdbPaga($this, $a, 'Ord', 'Ordinaria', 1, '2026-10-12');
    $b = cdbPalazzo($this, di: $a);
    cdbEmette($this, $b, 'Ord', [1, 2, 3]);
    cdbPaga($this, $b, 'Ord', 'Ordinaria', 1, '2026-10-12');

    expect(array_map(fn ($v) => [$v[1], $v[3]], cdbVoci($this, $a)))->toBe([[62000, [23000, 39000, '2026-12-15']], [46000, [23000, 23000, '2026-12-15']]]);
});

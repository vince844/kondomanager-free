<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, Coda 978: un'altra ordinaria entra nel nuovo esercizio con lo stesso periodo, dal clic di «Apri il 2027» e da «Aggancia al 2027».
 *
 * Il caso: il 2026 in corso con l'ordinaria generale e il «Riscaldamento» dal 01/10/2026 al 30/09/2027. La regola, una sola: un'ordinaria che va oltre la
 * fine del vecchio esercizio entra nel nuovo con i suoi giorni dentro il nuovo (dal 01/01/2027 al 30/09/2027); un'ordinaria finita con il vecchio entra
 * senza un periodo, cioè per tutto l'anno (decisioni 1172 e 1174). Prima «Aggancia al 2027» dava a ogni ordinaria tutto il 2027.
 */

use App\Models\Esercizio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/../Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

// Il clic scrive il riepilogo dell'apertura in PDF (1154): sul disco finto, non in quello della cartella.
beforeEach(fn () => \Illuminate\Support\Facades\Storage::fake('local'));

/** Il 2026 in corso: l'ordinaria (Pulizie € 1.230,00, a rate) e il riscaldamento dal 01/10/2026 al 30/09/2027 (Gasolio € 7.000,00); «Ascensore», ordinaria del 2026. */
function pdonScenario($test): Beta51Scenario
{
    $test->travelTo('2026-10-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')
        ->gestione('Ordinaria')->gestione('Riscaldamento')->gestione('Ascensore');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->voce('Ordinaria', 'Pulizie', 123000, ['Proprietà' => 100])->voce('Riscaldamento', 'Gasolio', 700000, ['Proprietà' => 100])
        ->voce('Ascensore', 'Manutenzione ascensore', 90000, ['Proprietà' => 100]);
    $s->pianoOrdinario('Preventivo 2026', 'Ordinaria', numeroRate: 4, primaScadenza: '2026-02-05')->genera('Preventivo 2026');
    $riscaldamento = pdonId($s, 'Riscaldamento');
    DB::table('gestioni')->where('id', $riscaldamento)->update(['data_inizio' => '2026-10-01', 'data_fine' => '2027-09-30']);
    DB::table('esercizio_gestione')->where('gestione_id', $riscaldamento)->where('esercizio_id', $s->e->id)
        ->update(['data_inizio' => '2026-10-01', 'data_fine' => '2026-12-31']);

    return $s;
}

function pdonId(Beta51Scenario $s, string $nome): int
{
    return (int) $s->gestioni[$nome]['g']->id;
}

/** Il clic di «Apri il 2027» del 04/01/2027, con le gestioni `$spuntate`; restituisce il 2027. */
function pdonApri($test, Beta51Scenario $s, array $spuntate): Esercizio
{
    $test->travelTo('2027-01-04 10:00:00');
    $test->actingAs($s->admin)->post(route('admin.gestionale.esercizi.apertura.store', [$s->c]), ['nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01',
        'data_fine' => '2027-12-31', 'gestioni' => $spuntate, 'preventivo' => 'importi'])->assertSessionHasNoErrors();

    return Esercizio::where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2027')->sole();
}

/** «Aggancia al 2027» dall'elenco delle gestioni del 2026 terminato, il 10/01/2027. */
function pdonAggancia($test, Beta51Scenario $s, int $gestione)
{
    $test->travelTo('2027-01-10 10:00:00');

    return $test->actingAs($s->admin)->from(route('admin.gestionale.esercizi.gestioni.index', [$s->c, $s->e->fresh()]))
        ->post(route('admin.gestionale.esercizi.gestioni.aggancio', [$s->c, $s->e->fresh(), $gestione]));
}

/** La riga della gestione nel 2027, con le due date com'erano scritte. */
function pdonRiga(Esercizio $e2027, int $gestione): array
{
    $riga = DB::table('esercizio_gestione')->where('esercizio_id', $e2027->id)->where('gestione_id', $gestione)->first(['data_inizio', 'data_fine']);

    return [$riga->data_inizio === null ? null : substr((string) $riga->data_inizio, 0, 10), $riga->data_fine === null ? null : substr((string) $riga->data_fine, 0, 10)];
}

/** Il periodo che l'elenco delle gestioni del 2027 mostra, per nome. */
function pdonElenco($test, Beta51Scenario $s, Esercizio $e2027): array
{
    $props = $test->actingAs($s->admin)->get(route('admin.gestionale.esercizi.gestioni.index', [$s->c, $e2027]))->viewData('page')['props'];

    return collect($props['gestioni'])->mapWithKeys(fn ($g) => [$g['nome'] => $g['periodo']])->all();
}

it('il riscaldamento spuntato al clic entra nel 2027 dal 01/01/2027 al 30/09/2027', function () {
    $s = pdonScenario($this);
    $e2027 = pdonApri($this, $s, [pdonId($s, 'Riscaldamento')]);

    expect(pdonRiga($e2027, pdonId($s, 'Riscaldamento')))->toBe(['2027-01-01', '2027-09-30'])
        ->and(pdonElenco($this, $s, $e2027)['Riscaldamento'])->toBe(['data_inizio' => '2027-01-01', 'data_fine' => '2027-09-30', 'della_gestione' => false]);
});

it('il riscaldamento tolto al clic e agganciato dopo con «Aggancia al 2027» entra con lo stesso periodo, e il messaggio lo dice', function () {
    $s = pdonScenario($this);
    $e2027 = pdonApri($this, $s, []);
    expect(DB::table('esercizio_gestione')->where('esercizio_id', $e2027->id)->where('gestione_id', pdonId($s, 'Riscaldamento'))->exists())->toBeFalse();

    pdonAggancia($this, $s, pdonId($s, 'Riscaldamento'))->assertSessionHasNoErrors()
        ->assertSessionHas('message', fn ($m) => ($m['type'] ?? null) === 'success'
            && str_starts_with($m['message'], '«Riscaldamento» è anche nel 2027, dal 01/01/2027 al 30/09/2027: il suo piano rate del 2027 si crea da «Piani rate».'));

    expect(pdonRiga($e2027, pdonId($s, 'Riscaldamento')))->toBe(['2027-01-01', '2027-09-30'])
        ->and(pdonElenco($this, $s, $e2027)['Riscaldamento'])->toBe(['data_inizio' => '2027-01-01', 'data_fine' => '2027-09-30', 'della_gestione' => false]);
});

it('un\'ordinaria finita con il 2026 entra senza un periodo dalle due strade, e l\'elenco del 2027 le dà tutto l\'anno', function () {
    $s = pdonScenario($this);
    $dalClic = pdonApri($this, $s, [pdonId($s, 'Ascensore')]);
    expect(pdonRiga($dalClic, pdonId($s, 'Ascensore')))->toBe([null, null])
        ->and(pdonElenco($this, $s, $dalClic)['Ascensore'])->toBe(['data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'della_gestione' => false]);

    $s2 = pdonScenario($this);
    $e2027 = pdonApri($this, $s2, []);
    pdonAggancia($this, $s2, pdonId($s2, 'Ascensore'))->assertSessionHasNoErrors()
        ->assertSessionHas('message', fn ($m) => ($m['type'] ?? null) === 'success'
            && str_starts_with($m['message'], '«Ascensore» è anche nel 2027, dal 01/01/2027 al 31/12/2027: il suo piano rate del 2027 si crea da «Piani rate».'));

    expect(pdonRiga($e2027, pdonId($s2, 'Ascensore')))->toBe([null, null])
        ->and(pdonElenco($this, $s2, $e2027)['Ascensore'])->toBe(['data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'della_gestione' => false]);
});

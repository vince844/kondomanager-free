<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il «già versato» senza persona con il giorno, quando quel giorno l'unità ha titolari con ruoli diversi: di serie va a chi paga la voce, oppure metà
 * per uno (per quote), con il perché che si vede sulla riga e nel registro delle modifiche.
 *
 * Il caso a mano: Ugo usufruttuario al 100 %, Elsa nuda proprietaria al 100 %; «Pulizie» € 700,00, ordinaria, tutta all'usufruttuario. € 200,00 senza
 * persona del 10/09/2024: di serie a Ugo € 200,00; «Metà per uno» € 100,00 a Ugo e € 100,00 a Elsa.
 */

use App\Models\Gestionale\Conto;
use App\Models\Gestionale\ContributoVersato;
use App\Models\Gestionale\PianoConto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta51PassaggiScenari.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    b51aAccesso($this);
});

function t5c_usufrutto(array $ripartizione = ['usufruttuario' => 100]): array
{
    $s = fclScenario([['Ugo', 'usufruttuario', 100], ['Elsa', 'nuda_proprietario', 100]], ['anno' => 2024, 'importo' => 70000, 'ripartizione' => $ripartizione, 'inquilini' => []]);
    $s['conto'] = Conto::where('piano_conto_id', PianoConto::where('gestione_id', $s['g']->id)->value('id'))->firstOrFail();
    $s['conto']->update(['nome' => 'Pulizie']);

    return $s;
}

/** Il salvataggio dalla pagina: le righe [persona (o null), centesimi, giorno (o null), a chi (o null), perché (o null)] dell'Interno 1. */
function t5c_salvaVersato($test, array $s, array $righe)
{
    return $test->actingAs($test->user)->putJson(route('admin.gestionale.contributi.update', [$s['c'], $s['conto']]), [
        'natura' => 'avanzo', 'vale_per' => 'tutti', 'liquidita_stato' => 'gia_in_apertura',
        'righe' => array_map(fn (array $r) => ['immobile_id' => $s['unita']->id, 'anagrafica_id' => $r[0], 'gia_versato' => $r[1], 'data_versamento' => $r[2] ?? null,
            'a_chi' => $r[3] ?? null, 'nota' => $r[4] ?? null], $righe),
    ]);
}

/** Il già versato della voce per persona, come lo legge il motore: [nome] => centesimi. */
function t5c_perPersona(array $s): array
{
    $nomi = fclNomi($s);
    $out = [];
    foreach (ContributoVersato::perImmobileESoggetto(Conto::class, $s['conto']->id, $s['e']->id)[$s['unita']->id] ?? [] as $chi => $c) {
        $out[$chi === '' ? 'unità' : $nomi[(int) $chi]] = $c;
    }
    ksort($out);

    return $out;
}

it('di serie il versamento del 10/09/2024 va a chi paga la voce: tutto a Ugo, usufruttuario, e il piano glielo toglie', function () {
    $s = t5c_usufrutto();
    t5c_salvaVersato($this, $s, [[null, 20000, '2024-09-10']])->assertRedirect()->assertSessionHasNoErrors();

    expect(t5c_perPersona($s))->toBe(['Ugo' => 20000]);

    fclGenera($s);
    expect(fclNetti($s))->toMatchArray(['Ugo' => 50000]);
});

it('con «Metà per uno» il versamento si divide per quote: € 100,00 a Ugo e € 100,00 a Elsa; la scelta e il perché restano sulla riga', function () {
    $s = t5c_usufrutto();
    t5c_salvaVersato($this, $s, [[null, 20000, '2024-09-10', 'quote', 'Versato dai due insieme']])->assertRedirect()->assertSessionHasNoErrors();

    expect(t5c_perPersona($s))->toBe(['Elsa' => 10000, 'Ugo' => 10000])
        ->and(DB::table('contributi_versati')->first(['a_chi', 'nota']))->toEqual((object) ['a_chi' => 'quote', 'nota' => 'Versato dai due insieme']);
});

it('la voce sul proprietario va a Elsa, nuda proprietaria; la voce divisa 60 e 40 va divisa così', function () {
    $s = t5c_usufrutto(['proprietario' => 100]);
    t5c_salvaVersato($this, $s, [[null, 20000, '2024-09-10']])->assertRedirect()->assertSessionHasNoErrors();
    expect(t5c_perPersona($s))->toBe(['Elsa' => 20000]);

    $s = t5c_usufrutto(['usufruttuario' => 60, 'proprietario' => 40]);
    t5c_salvaVersato($this, $s, [[null, 20000, '2024-09-10']])->assertRedirect()->assertSessionHasNoErrors();
    expect(t5c_perPersona($s))->toBe(['Elsa' => 8000, 'Ugo' => 12000]);
});

it('cambiare la scelta scrive una riga nel registro con il perché', function () {
    $s = t5c_usufrutto();
    t5c_salvaVersato($this, $s, [[null, 20000, '2024-09-10']])->assertRedirect();
    $prima = DB::table('registro_modifiche')->count();

    t5c_salvaVersato($this, $s, [[null, 20000, '2024-09-10', 'quote', 'Versato dai due insieme']])->assertRedirect()->assertSessionHasNoErrors();

    $riga = DB::table('registro_modifiche')->latest('id')->first();
    expect(DB::table('registro_modifiche')->count())->toBe($prima + 1)
        ->and(json_decode((string) $riga->campi, true)[0])->toMatchArray(['prima' => '€ 200,00 del 10/09/2024', 'dopo' => '€ 200,00 del 10/09/2024, metà per uno'])
        ->and((string) $riga->perche)->toBe('Int. 1: Versato dai due insieme');
});

it('la scelta si vede riga per riga: di due versamenti senza persona uno torna a chi paga la voce, e il registro lo dice', function () {
    $s = t5c_usufrutto();
    $riga = fn (string $giorno) => ContributoVersato::create(['condominio_id' => $s['c']->id, 'target_type' => Conto::class, 'target_id' => $s['conto']->id,
        'immobile_id' => $s['unita']->id, 'anagrafica_id' => null, 'importo_cents' => 10000, 'data_versamento' => $giorno, 'a_chi' => 'quote', 'natura' => 'avanzo',
        'origine' => 'migrazione']);
    $riga('2024-09-10');
    $seconda = $riga('2024-10-12');

    $prima = \App\Services\RegistroModifiche\GestiDelRegistro::giaVersato($s['conto']);
    $seconda->update(['a_chi' => null]);
    $campi = \App\Services\RegistroModifiche\GestiDelRegistro::campiDelGiaVersato($prima, \App\Services\RegistroModifiche\GestiDelRegistro::giaVersato($s['conto']));

    expect($campi)->toHaveCount(1)
        ->and($campi[0])->toMatchArray(['prima' => '€ 200,00 del 10/09/2024, metà per uno; 12/10/2024, metà per uno',
            'dopo' => '€ 200,00 del 10/09/2024, metà per uno; 12/10/2024']);
});

it('la pagina manda i ruoli di ogni tratto, e i tratti dal primo titolare, anche prima del primo esercizio della voce', function () {
    $s = t5c_usufrutto();
    t5c_salvaVersato($this, $s, [[null, 20000, '2024-09-10', 'quote', 'Versato dai due insieme']])->assertRedirect();

    $props = $this->actingAs($this->user)->get(route('admin.gestionale.contributi.edit', [$s['c'], $s['conto']]))->assertOk()->viewData('page')['props'];

    expect($props['righe'][0])->toMatchArray(['a_chi' => 'quote', 'nota' => 'Versato dai due insieme']);
    $tratti = collect(((array) $props['titolari_nel_tempo'])[$s['unita']->id]);
    expect($tratti->first()['dal'])->toBe('2019-01-01')
        ->and(collect($tratti->first()['persone'])->pluck('ruolo', 'nome')->all())->toBe(['Ugo' => 'usufruttuario', 'Elsa' => 'nuda_proprietario']);
});

it('la pagina dice chi paga la voce quel giorno: con la voce all\'usufruttuario Ugo, con la voce al proprietario Elsa', function () {
    foreach (['usufruttuario' => 'Ugo', 'proprietario' => 'Elsa'] as $ruolo => $chi) {
        $s = t5c_usufrutto([$ruolo => 100]);
        $this->actingAs($this->user)->get(route('admin.gestionale.contributi.edit', [$s['c'], $s['conto']]))
            ->assertInertia(function (\Inertia\Testing\AssertableInertia $p) use ($s, $chi) {
                $tratti = collect($p->toArray()['props']['titolari_nel_tempo'][$s['unita']->id]);
                expect($tratti->pluck('paga_la_voce')->filter()->first())->toBe([$chi]);
            });
    }
});

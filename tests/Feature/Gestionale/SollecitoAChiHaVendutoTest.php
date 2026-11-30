<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Chi ha venduto ed è stato tolto dal condominio ha ancora il suo debito: le pagine del debito lo raggiungono da solo (lettere e solleciti,
 * rate scadute e loro stampa, interessi e spese del ritardo, accordi di rientro, fogli del conguaglio, sei mesi, dispensa, nuovo addebito dal suo
 * estratto conto). La regola è quella del pagante (`Anagrafica::delCondominio`); una persona di un altro condominio resta un 404.
 *
 * Il caso: Mario, proprietario dell'Interno 7, ha tre rate emesse da € 400,00 non pagate; il 01/07/2026 vende a Elsa ed è tolto dal condominio.
 */

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-07-10 10:00:00');
});

/** Mario ha venduto l'Interno 7 a Elsa con «Togli Mario dal condominio»; Nadia è di un altro condominio. */
function t6d_scenario($test): array
{
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['7' => 600, 'B' => 400])->titolare('7', 'mario')->titolare('B', 'bice')->gestione('Ordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->voce('Ordinaria', 'Spese generali', 200000, ['Proprietà' => 100]);
    $s->pianoOrdinario('Preventivo 2026', 'Ordinaria', numeroRate: 3, primaScadenza: '2026-02-05');
    $s->genera('Preventivo 2026');
    $s->emetti('Preventivo 2026', '2026-06-05')->assertSessionHasNoErrors();
    $s->persona('elsa');
    $s->cassa();

    $dati = $s->modulo('vendita', '7', 'mario', 'elsa', '2026-07-01') + ['togli_dal_condominio' => [$s->persona('mario')->id]];
    $ant = $test->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s->c, $s->unita['7']]), $dati)->assertOk()->json();
    if ($ant['cancello']['richiesto'] ?? false) {
        $dati += ['ho_letto' => true, 'nota_cancello' => 'Letto: il pannello è stato controllato nella prova'];
    }
    $test->actingAs($s->admin)->from('/passaggio')->post(route('admin.gestionale.immobili.passaggi.store', [$s->c, $s->unita['7']]), $dati)
        ->assertSessionHasNoErrors()->assertRedirect();
    expect(DB::table('anagrafica_condominio')->where('anagrafica_id', $s->persona('mario')->id)->where('condominio_id', $s->c->id)->exists())->toBeFalse();

    // «Agito» dei sei mesi lo registra chi chiude i compiti dell'Inbox.
    \Spatie\Permission\Models\Permission::findOrCreate('Modifica scadenza in agenda', 'web');
    $s->admin->givePermissionTo('Modifica scadenza in agenda');

    $altro = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['1' => 1000])->titolare('1', 'nadia')->gestione('Ordinaria');

    return [$s, $s->persona('mario'), $altro->persona('nadia')];
}

/** Le porte del debito, una per una, per una persona: lo stato HTTP di ciascuna. */
function t6d_porte($test, Beta51Scenario $s, \App\Models\Anagrafica $chi): array
{
    $c = $s->c;
    $u = $s->admin;
    $g = $s->gestioni['Ordinaria']['g'];

    return [
        'lettere.anteprima' => $test->actingAs($u)->postJson(route('admin.gestionale.lettere.anteprima', ['condominio' => $c->id]), [
            'tipo' => 'sollecito', 'persone' => [$chi->id], 'testo' => 'Gentile [nome], risultano da versare [totale].', 'termine' => 15,
        ])->status(),
        'lettere.riprova' => $test->actingAs($u)->postJson(route('admin.gestionale.lettere.riprova', ['condominio' => $c->id]), ['anagrafica_id' => $chi->id])->status(),
        'rate-scadute.index' => $test->actingAs($u)->get(route('admin.gestionale.rate-scadute.index', ['condominio' => $c->id, 'anagrafica_id' => $chi->id]))->status(),
        'rate-scadute.stampa' => $test->actingAs($u)->get(route('admin.gestionale.rate-scadute.stampa', ['condominio' => $c->id, 'persone' => [$chi->id]]))->status(),
        'interessi.proposta' => $test->actingAs($u)->getJson(route('admin.gestionale.addebiti.interessi.proposta', [$c]) . '?persone[]=' . $chi->id)->status(),
        'spese.proposta' => $test->actingAs($u)->getJson(route('admin.gestionale.addebiti.spese.proposta', [$c]) . '?persone[]=' . $chi->id)->status(),
        'accordi-rientro.index' => $test->actingAs($u)->getJson(route('admin.gestionale.accordi-rientro.index', [$c]) . '?anagrafica_id=' . $chi->id)->status(),
        'addebiti.proposta' => $test->actingAs($u)->getJson(route('admin.gestionale.addebiti.proposta', [$c]) . '?anagrafica_id=' . $chi->id)->status(),
        'addebiti.store' => $test->actingAs($u)->postJson(route('admin.gestionale.addebiti.store', [$c]), [
            'gestione_id' => $g->id, 'esercizio_id' => $s->e->id,
            'voci' => [['anagrafica_id' => $chi->id, 'immobile_id' => $s->unita['7']->id, 'importo' => '25,00', 'causale' => 'Spese di sollecito', 'scadenza' => '2026-07-31']],
        ])->status(),
        'conguaglio.invio.riprova' => $test->actingAs($u)->postJson(route('admin.gestionale.esercizi.rendiconto.conguaglio.invio.riprova', [$c, $s->e]), ['anagrafica_id' => $chi->id])->status(),
        'sei-mesi.risposta' => $test->actingAs($u)->from('/dashboard')->post(route('admin.gestionale.sei-mesi.risposta', [$c]), [
            'tipo' => 'agito', 'argomento' => 'sei_mesi', 'esercizio_id' => $s->e->id, 'anagrafica_id' => $chi->id, 'giorno' => '2026-07-09', 'nota' => 'Lettera mandata',
        ])->status(),
        'dispense.store' => $test->actingAs($u)->from('/dispense')->post(route('admin.gestionale.dispense.store', [$c]), [
            'data_delibera' => '2026-03-01', 'esercizi' => [(int) $s->e->id], 'per_tutti' => '0', 'persone' => [$chi->id],
        ])->status(),
    ];
}

it('Mario, tolto dal condominio con la vendita, si sollecita da solo: la lettera lo trova con le sue tre rate da € 400,00', function () {
    [$s, $mario] = t6d_scenario($this);

    $risposta = $this->actingAs($s->admin)->postJson(route('admin.gestionale.lettere.anteprima', ['condominio' => $s->c->id]), [
        'tipo' => 'sollecito', 'persone' => [$mario->id], 'testo' => 'Gentile [nome], risultano da versare [totale].', 'termine' => 15,
    ])->assertOk();
    expect($risposta->json('persone'))->toHaveCount(1)
        ->and($risposta->json('persone.0'))->toMatchArray(['id' => $mario->id, 'nome' => 'Mario', 'totale' => 120000, 'righe' => 3]);
});

it('tutte le porte del debito raggiungono Mario, tolto dal condominio; nessuna raggiunge Nadia, di un altro condominio', function () {
    [$s, $mario, $nadia] = t6d_scenario($this);

    $perMario = t6d_porte($this, $s, $mario);
    expect(array_keys(array_filter($perMario, fn (int $stato) => $stato === 404 || $stato >= 500)))->toBe([]);

    $perNadia = t6d_porte($this, $s, $nadia);
    expect(array_keys(array_filter($perNadia, fn (int $stato) => $stato !== 404)))->toBe([]);
});

it('la scelta «Persona» delle rate scadute comprende chi è stato tolto con un debito rimasto, non chi è di un altro condominio', function () {
    [$s, $mario, $nadia] = t6d_scenario($this);

    $persone = collect($this->actingAs($s->admin)->get(route('admin.gestionale.rate-scadute.index', ['condominio' => $s->c->id]))->assertOk()->viewData('page')['props']['persone'])->pluck('id');
    expect($persone)->toContain($mario->id)->not->toContain($nadia->id);
});

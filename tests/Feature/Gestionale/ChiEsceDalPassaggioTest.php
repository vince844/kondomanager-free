<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Chi esce dal condominio con un passaggio che non è una vendita: il defunto nella successione, il conduttore alla fine della locazione, l'usufruttuario
 * all'estinzione. Come nella vendita, il pannello dice chi esce e che cosa gli resta (`esce_dal_condominio`); il modulo chiede «Togli … dal condominio»,
 * spuntato di serie se non gli resta niente, e decide l'amministratore. Tolto, non riceve più ciò che va «a tutti»; l'annullamento lo rimette. La
 * convocazione dell'assemblea non legge le persone del condominio: va ai titolari, con o senza la spunta.
 *
 * Il caso: Via Roma 12, Interno 7 di Mario (proprietario), Interno B di Bice. Mario muore, eredita Sara; Luca lascia l'affitto dell'Interno 7; Carla,
 * usufruttuaria dell'Interno B, muore e Bice torna piena proprietaria.
 */

use App\Models\Comunicazione;
use App\Services\Assemblee\Convocazione\ConvocatiDellAssemblea;
use App\Services\Notifiche\DestinatariNotifica;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta51PianoRateScenario.php';
require_once __DIR__.'/../Assemblee/Motore/ViaRoma12.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-07-10 10:00:00');
});

/** @param list<array{0: string, 1: string, 2: string}> $piu altre righe: unità, persona, ruolo */
function t6f_scenario($test, array $piu = []): Beta51Scenario
{
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['7' => 600, 'B' => 400])->titolare('7', 'mario')->gestione('Ordinaria');
    foreach ($piu as [$unita, $chi, $ruolo]) {
        $s->titolare($unita, $chi, $ruolo);
    }
    if (! collect($piu)->contains(fn ($r) => $r[0] === 'B' && in_array($r[2], ['proprietario', 'nuda_proprietario'], true))) {
        $s->titolare('B', 'bice');
    }
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->voce('Ordinaria', 'Spese generali', 200000, ['Proprietà' => 100]);
    $s->pianoOrdinario('Preventivo 2026', 'Ordinaria', numeroRate: 3, primaScadenza: '2026-02-05');
    $s->genera('Preventivo 2026');
    $s->emetti('Preventivo 2026', '2026-06-05')->assertSessionHasNoErrors();
    $s->persona('sara');
    $s->cassa();

    return $s;
}

/** La riga aperta della persona sull'unità, col ruolo. */
function t6f_riga(Beta51Scenario $s, string $unita, string $chi, string $ruolo): int
{
    return (int) DB::table('anagrafica_immobile')->where('immobile_id', $s->unita[$unita]->id)->where('anagrafica_id', $s->persona($chi)->id)
        ->where('tipologia', $ruolo)->whereNull('data_fine')->value('id');
}

/** Il modulo del passaggio: successione di Mario, fine della locazione di Luca, estinzione dell'usufrutto di Carla, costituzione. */
function t6f_modulo(Beta51Scenario $s, string $caso, ?array $togli = null): array
{
    $dati = match ($caso) {
        'successione' => $s->modulo('successione', '7', 'mario', null, '2026-07-01', ['eredi' => ['sara' => 100]]),
        'fine_locazione' => ['tipo' => 'fine_locazione', 'tipologia' => 'inquilino', 'decorrenza' => '2026-07-01', 'quota' => 100, 'copia_autentica' => false,
            'estremi_titolo' => 'disdetta della prova', 'pertinenze' => [], 'riga_uscente_id' => t6f_riga($s, '7', 'luca', 'inquilino')],
        'estinzione' => $s->modulo('estinzione', 'B', 'carla', null, '2026-07-01'),
        'costituzione' => $s->modulo('costituzione', '7', 'mario', 'sara', '2026-07-01'),
    };
    expect($dati)->toBeArray();

    return $togli === null ? $dati : $dati + ['togli_dal_condominio' => array_map(fn (string $chi) => $s->persona($chi)->id, $togli)];
}

function t6f_unita(string $caso): string
{
    return $caso === 'estinzione' ? 'B' : '7';
}

function t6f_anteprima($test, Beta51Scenario $s, string $caso, array $dati)
{
    return $test->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s->c, $s->unita[t6f_unita($caso)]]), $dati);
}

function t6f_registra($test, Beta51Scenario $s, string $caso, array $dati)
{
    $ant = t6f_anteprima($test, $s, $caso, $dati)->assertOk()->json();
    if ($ant['cancello']['richiesto'] ?? false) {
        $dati += ['ho_letto' => true, 'nota_cancello' => 'Letto: il pannello è stato controllato nella prova'];
    }
    if (($ant['ordinaria']['impronta'] ?? null) !== null) {
        $dati += ['ordinaria_impronta' => $ant['ordinaria']['impronta']];
    }
    if (($ant['rate']['scelta_del_conguaglio'] ?? false) && ! isset($dati['conguaglio'])) {
        $dati += ['conguaglio' => \App\Models\Gestionale\Subentro::NON_SCRIVERE_IL_CONGUAGLIO];
    }

    return $test->actingAs($s->admin)->from('/passaggio')->post(route('admin.gestionale.immobili.passaggi.store', [$s->c, $s->unita[t6f_unita($caso)]]), $dati);
}

function t6f_nelCondominio(Beta51Scenario $s, string $chi): bool
{
    return DB::table('anagrafica_condominio')->where('anagrafica_id', $s->persona($chi)->id)->where('condominio_id', $s->c->id)->exists();
}

/** Chi riceve una comunicazione «a tutti» del condominio. */
function t6f_aTutti(Beta51Scenario $s): array
{
    $com = Comunicazione::factory()->create(['is_published' => true, 'is_approved' => true, 'is_private' => false, 'created_by' => $s->admin->id]);
    $com->condomini()->attach($s->c->id);

    return app(DestinatariNotifica::class)->perModello($com)->map(fn ($id) => (int) $id)->all();
}

dataset('t6f_chi_esce', [
    'la successione: il defunto' => ['successione', 'mario', []],
    'la fine della locazione: il conduttore' => ['fine_locazione', 'luca', [['7', 'luca', 'inquilino']]],
    'l\'estinzione dell\'usufrutto: l\'usufruttuario' => ['estinzione', 'carla', [['B', 'carla', 'usufruttuario'], ['B', 'bice', 'nuda_proprietario']]],
]);

it('il pannello dice chi esce e che non gli resta niente; con la spunta la registrazione lo toglie e la comunicazione «a tutti» non gli arriva più; l\'annullamento lo rimette', function (string $caso, string $chi, array $piu) {
    $s = t6f_scenario($this, $piu);
    $id = $s->persona($chi)->id;
    expect(t6f_anteprima($this, $s, $caso, t6f_modulo($s, $caso))->assertOk()->json('esce_dal_condominio'))
        ->toBe([['id' => $id, 'nome' => ucfirst($chi), 'resta' => []]]);
    expect(t6f_aTutti($s))->toContain($id);

    t6f_registra($this, $s, $caso, t6f_modulo($s, $caso, [$chi]))->assertSessionHasNoErrors()->assertRedirect()
        ->assertSessionHas('message', fn ($m) => str_contains((string) ($m['message'] ?? ''), ucfirst($chi) . ' non è più fra le persone del condominio'));
    expect(t6f_nelCondominio($s, $chi))->toBeFalse()
        ->and(t6f_aTutti($s))->not->toContain($id);

    $passaggio = \App\Models\Gestionale\Subentro::where('condominio_id', $s->c->id)->orderByDesc('id')->firstOrFail();
    $this->actingAs($s->admin)->from('/storico')->delete(route('admin.gestionale.immobili.passaggi.annulla', [$s->c, $s->unita[t6f_unita($caso)], $passaggio]),
        ['nota_annullamento' => 'Passaggio registrato per errore nella prova'])->assertSessionHasNoErrors()->assertRedirect('/storico');
    expect(t6f_nelCondominio($s, $chi))->toBeTrue()->and(t6f_aTutti($s))->toContain($id);
})->with('t6f_chi_esce');

it('senza la spunta chi esce resta fra le persone del condominio; la richiesta non toglie chi non esce', function (string $caso, string $chi, array $piu) {
    $s = t6f_scenario($this, $piu);
    $s->persona('nadia');

    t6f_anteprima($this, $s, $caso, t6f_modulo($s, $caso, ['nadia']))->assertStatus(422)->assertJsonValidationErrors('togli_dal_condominio');

    t6f_registra($this, $s, $caso, t6f_modulo($s, $caso))->assertSessionHasNoErrors()->assertRedirect();
    expect(t6f_nelCondominio($s, $chi))->toBeTrue()->and(t6f_aTutti($s))->toContain($s->persona($chi)->id);
})->with('t6f_chi_esce');

it('il conduttore che ha un\'altra unità in affitto: il pannello la dice, e la casella non parte spuntata', function () {
    $s = t6f_scenario($this, [['7', 'luca', 'inquilino'], ['B', 'luca', 'inquilino']]);

    expect(t6f_anteprima($this, $s, 'fine_locazione', t6f_modulo($s, 'fine_locazione'))->assertOk()->json('esce_dal_condominio'))
        ->toBe([['id' => $s->persona('luca')->id, 'nome' => 'Luca', 'resta' => ['Interno B']]]);
});

it('nella costituzione dell\'usufrutto chi cede resta: il pannello non chiede niente e la scelta è rifiutata', function () {
    $s = t6f_scenario($this);

    expect(t6f_anteprima($this, $s, 'costituzione', t6f_modulo($s, 'costituzione'))->assertOk()->json('esce_dal_condominio'))->toBe([]);
    t6f_anteprima($this, $s, 'costituzione', t6f_modulo($s, 'costituzione', ['mario']))->assertStatus(422)->assertJsonValidationErrors('togli_dal_condominio');
});

it('la convocazione non cambia: dopo la successione va a Sara e non a Mario, con la spunta e senza', function (bool $togli) {
    $s = t6f_scenario($this);
    t6f_registra($this, $s, 'successione', t6f_modulo($s, 'successione', $togli ? ['mario'] : null))->assertSessionHasNoErrors()->assertRedirect();
    expect(t6f_nelCondominio($s, 'mario'))->toBe(! $togli);

    $a = ViaRoma12::ordinaria($s, [['testo' => 'Approvazione del rendiconto 2025', 'materia' => 'rendiconto']]);
    $convocati = collect(app(ConvocatiDellAssemblea::class)->alGiorno($a, '2026-07-10'))->pluck('anagrafica_id')->map(fn ($id) => (int) $id);

    expect($convocati)->toContain($s->persona('sara')->id)->not->toContain($s->persona('mario')->id);
})->with(['con la spunta' => true, 'senza la spunta' => false]);

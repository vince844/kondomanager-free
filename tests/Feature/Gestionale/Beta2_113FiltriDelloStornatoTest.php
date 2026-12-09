<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2: l'elenco degli incassi e il giornale leggono «stornato» con il predicato dello storno (`StornoIncassoRateAction::stornataSql`),
 * non con lo stato. Con l'incasso in un esercizio approvato o bloccato lo storno lascia l'originale «registrata» (decisione 1081), e la rettifica figlia
 * con la causale dello storno è il segno.
 *
 * Il caso (K85): Bianca versa € 300,00 il 10/12/2026; il 2026 si blocca, il 2027 è in corso; il 15/01/2027 l'incasso si storna come errore di
 * registrazione (la rettifica va nel 2027) e Bianca versa di nuovo € 300,00 lo stesso giorno. Il primo incasso è stornato anche se resta «registrata».
 *
 * - l'elenco degli incassi: la riga del primo dice `stornato` (la pagina nasconde «Storna» e mostra «Stornato»), la seconda no; il filtro «Stornata»
 *   trova il primo e non il secondo, «Confermato» il contrario; la card degli stornati lo conta; «fuori ordine, non dichiarata» non lo prende;
 * - il giornale del 2026: il filtro «annullata» trova il primo, «registrata» no.
 */

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/GestionaleTestHelpers.php';
require_once __DIR__.'/LetturaDebitiProva.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $permesso = Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']);
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo($permesso);
    $this->user = User::factory()->create();
    $this->user->assignRole($ruolo);
});

/** K85, con il secondo versamento di Bianca del 15/01/2027 dopo lo storno. */
function b2fsScenario($test): array
{
    $test->travelTo('2026-10-30 09:00:00');
    $s = lcdScenario(['B' => ['bianca', 1000]], 1, 'prima_rata', [], 30000, '2026-11-30', 30);
    $test->travelTo('2026-11-01 10:00:00');
    lcdEmetti($test, $s, [1], '2026-11-01');
    $test->travelTo('2026-12-10 10:00:00');
    $s['primo'] = lcdIncassa($test, $s, 'bianca', [lcdQuota($s, 'bianca', 1) => 30000], '2026-12-10');
    $s['e2027'] = \App\Models\Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01',
        'data_fine' => '2027-12-31', 'stato' => 'aperto']);
    legaAEsercizio($s['e2027'], $s['g']->id);
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'bloccato']);
    $test->travelTo('2027-01-15 11:00:00');
    lcdStorna($test, $s, $s['primo'], ['natura_storno' => 'errore_registrazione']);
    $s['secondo'] = lcdIncassa($test, $s, 'bianca', [lcdQuota($s, 'bianca', 1) => 30000], '2027-01-15');

    return $s;
}

/** L'elenco degli incassi con un filtro: gli id delle righe con il loro `stornato`, e la card degli stornati. */
function b2fsElenco($test, array $s, array $filtri = []): array
{
    $props = $test->actingAs($test->user)->get(route('admin.gestionale.movimenti-rate.index', [$s['c']]) . ($filtri === [] ? '' : '?' . http_build_query($filtri)))
        ->assertOk()->viewData('page')['props'];
    $righe = collect($props['movimenti']['data'])->mapWithKeys(fn ($r) => [$r['id'] => $r['stornato'] ?? null])->all();

    return [$righe, (int) $props['stats']['stornati']];
}

it('K85, l\'elenco degli incassi: il primo è stornato anche se resta «registrata», il secondo no; la card lo conta', function () {
    $s = b2fsScenario($this);
    expect(DB::table('scritture_contabili')->where('id', $s['primo'])->value('stato'))->toBe('registrata');

    [$righe, $stornati] = b2fsElenco($this, $s);
    expect($righe)->toBe([$s['secondo'] => false, $s['primo'] => true])
        ->and($stornati)->toBe(1);
});

it('K85, i filtri dell\'elenco: «Stornata» trova il primo, «Confermato» il secondo, «fuori ordine» non prende lo stornato', function () {
    $s = b2fsScenario($this);
    DB::table('scritture_contabili')->whereIn('id', [$s['primo'], $s['secondo']])->update(['imputazione' => \App\Services\Gestionale\Incassi\OrdineImputazione::FUORI_ORDINE]);

    expect(array_keys(b2fsElenco($this, $s, ['stato' => 'annullata'])[0]))->toBe([$s['primo']])
        ->and(array_keys(b2fsElenco($this, $s, ['stato' => 'registrata'])[0]))->toBe([$s['secondo']])
        ->and(array_keys(b2fsElenco($this, $s, ['stato' => \App\Services\Gestionale\Incassi\OrdineImputazione::FUORI_ORDINE])[0]))->toBe([$s['secondo']]);
});

it('K85, il giornale del 2026 bloccato: «annullata» trova l\'incasso stornato, «registrata» no', function () {
    $s = b2fsScenario($this);
    $giornale = fn (string $stato) => collect($this->actingAs($this->user)
        ->get(route('admin.gestionale.esercizi.scritture.index', [$s['c'], $s['e']]) . '?stato=' . $stato)->assertOk()->viewData('page')['props']['scritture']['data'])
        ->pluck('id')->map(fn ($id) => (int) $id)->all();

    expect(in_array($s['primo'], $giornale('annullata'), true))->toBeTrue()
        ->and(in_array($s['primo'], $giornale('registrata'), true))->toBeFalse();
});

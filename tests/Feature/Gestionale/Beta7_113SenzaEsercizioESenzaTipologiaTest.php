<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Un condominio con tutti gli esercizi chiusi, e un'unità senza tipologia, si aprono come gli altri.
 *
 * - Le anagrafiche di un'unità leggevano i saldi dell'esercizio aperto senza guardare se c'è: con tutti gli esercizi chiusi la pagina andava in errore.
 * - L'importazione lascia senza tipologia l'unità di cui non riconosce il nome: la scheda la leggeva lo stesso e si rompeva. Il server la manda vuota (qui),
 *   e la pagina scrive «—» (`ImmobiliViewSenzaTipologia.test.ts`).
 * - Lo storno di un incasso senza un esercizio in corso si rifiuta con il suo motivo e non scrive niente: è il motivo che la finestra riaperta mostra
 *   (`DataTableRowActionsRifiuto.test.ts`).
 */

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/GestionaleTestHelpers.php';
require_once __DIR__.'/LetturaDebitiProva.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    $this->user = User::factory()->create(['email_verified_at' => now()]);
    $this->user->assignRole(Role::AMMINISTRATORE->value);
    $this->user = $this->user->fresh();
});

/** Le props della pagina, come le riceve il componente. */
function b7setProps($test, string $rotta, array $parametri): array
{
    $r = $test->actingAs($test->user)->get(route($rotta, $parametri));
    $r->assertOk();

    return json_decode(json_encode($r->viewData('page')['props']), true);
}

it('le anagrafiche di un\'unità si aprono anche con tutti gli esercizi chiusi, senza saldi da mostrare', function () {
    $s = lcdScenario(['B' => ['bianca', 1000]], 1, 'prima_rata', [], 30000);
    $persone = fn () => b7setProps($this, 'admin.gestionale.immobili.anagrafiche.index', [$s['c'], $s['immobili']['B']])['immobile']['anagrafiche'];
    DB::table('saldi')->insert(['esercizio_id' => $s['e']->id, 'condominio_id' => $s['c']->id, 'immobile_id' => $s['immobili']['B']->id, 'anagrafica_id' => $s['persone']['bianca']->id,
        'gestione_id' => $s['g']->id, 'saldo_iniziale' => 5000, 'origine' => 'manuale', 'created_at' => now(), 'updated_at' => now()]);
    expect($persone())->toHaveCount(1);

    DB::table('esercizi')->where('condominio_id', $s['c']->id)->update(['stato' => 'bloccato']);
    expect($persone())->toHaveCount(1)
        ->and(collect($persone())->pluck('nome')->all())->toBe([$s['persone']['bianca']->nome]);
});

it('la scheda di un\'unità senza tipologia si apre, con la tipologia vuota', function () {
    $s = lcdScenario(['B' => ['bianca', 1000]], 1, 'prima_rata', [], 30000);
    DB::table('immobili')->where('id', $s['immobili']['B']->id)->update(['tipologia_id' => null]);

    expect(b7setProps($this, 'admin.gestionale.immobili.show', [$s['c'], $s['immobili']['B']])['immobile'])->toHaveKey('tipologia', null);
});

it('lo storno di un incasso senza un esercizio in corso si rifiuta, dice perché e non scrive niente', function (string $natura) {
    $this->travelTo('2026-10-30 09:00:00');
    $s = lcdScenario(['B' => ['bianca', 1000]], 1, 'prima_rata', [], 30000, '2026-11-30', 30);
    lcdEmetti($this, $s, [1], '2026-10-30');
    $incasso = lcdIncassa($this, $s, 'bianca', [lcdQuota($s, 'bianca', 1) => 30000], '2026-10-30');
    DB::table('esercizi')->where('condominio_id', $s['c']->id)->update(['stato' => 'approvato']);
    $prima = DB::table('scritture_contabili')->count();

    $this->actingAs($this->user)->from('/incassi')->post(route('admin.gestionale.movimenti-rate.storno', [$s['c'], $incasso]), ['natura_storno' => $natura])
        ->assertRedirect('/incassi')
        ->assertSessionHasErrors(['esercizio_in_corso_mancante' => 'Il condominio non ha un esercizio in corso: non c\'è un esercizio dove registrare.']);

    expect(DB::table('scritture_contabili')->count())->toBe($prima)
        ->and(DB::table('scritture_contabili')->where('id', $incasso)->value('stato'))->toBe('registrata');
})->with(['registrazione sbagliata' => ['errore_registrazione'], 'versamento tornato' => ['versamento_tornato']]);

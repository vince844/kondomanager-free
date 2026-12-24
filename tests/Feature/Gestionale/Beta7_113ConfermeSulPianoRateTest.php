<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Ciò che il piano rate dice dopo un'azione, e il ritorno in bozza.
 *
 * Prima «Salva piano rate», «Sposta spesa» e il suo storno mandavano la frase con una chiave che la pagina non riceve: il piano nasceva senza una conferma, e
 * si perdeva anche l'avviso della competenza non applicata. E il server riportava in bozza un piano con delle rate emesse, che la pagina ferma.
 */

use App\Enums\StatoPianoRate;
use App\Http\Controllers\Gestionale\PianiRate\PianoRateController;
use App\Models\Gestionale\BudgetMovement;
use App\Models\Gestionale\PianoRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta53SpesaNegativaScenari.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->user = b52tAdmin();
    b52tSqliteJson();
    $this->s = b53snBase($this);
    $this->pulizie = b52tVoce($this, $this->s, 'Pulizie', 'spesa', '1.200,00', $this->s['tabella']);
    $this->luce = b52tVoce($this, $this->s, 'Luce scale', 'spesa', '600,00', $this->s['tabella']);
    session()->forget('message');
});

/** Il messaggio che la pagina del piano riceve, nella richiesta che segue l'azione. */
function b7cpMessaggio($test, PianoRate $piano): ?array
{
    $props = b53snProps($test, 'admin.gestionale.esercizi.piani-rate.show', [$test->s['c'], $test->s['e'], $piano]);

    return json_decode(json_encode($props), true)['flash']['message'] ?? null;
}

function b7cpStato($test, PianoRate $piano, array $dati)
{
    return $test->actingAs($test->user)->from('/pagina-del-piano')->put(route('admin.gestionale.piani-rate.update-stato', [$test->s['c'], $test->s['e'], $piano]), $dati);
}

it('dopo «Salva piano rate» la pagina del piano riceve la conferma', function () {
    b53snCrea($this, $this->s, [], 'Ordinario 2026')->assertSessionHasNoErrors();

    expect(b7cpMessaggio($this, PianoRate::where('nome', 'Ordinario 2026')->sole()))->toBe(['type' => 'success', 'message' => 'Piano rate creato e generato con successo!']);
});

it('la competenza che non si è potuta applicare arriva alla pagina come avviso', function () {
    b53snCrea($this, $this->s, [
        'capitoli_ids' => [$this->pulizie->id], 'capitoli_config' => [['id' => $this->pulizie->id, 'importo' => '', 'note' => '']],
        'competenze_capitoli' => [['conto_id' => $this->luce->id, 'tratti' => [['dal' => '2026-01-01', 'al' => '2026-04-15']]]],
    ], 'Solo pulizie')->assertSessionHasNoErrors();
    $messaggio = b7cpMessaggio($this, PianoRate::where('nome', 'Solo pulizie')->sole());

    expect($messaggio['type'])->toBe('warning')
        ->and($messaggio['message'])->toContain('«Luce scale»')->toContain('non è stata applicata');
});

it('«Sposta spesa» e il suo storno arrivano alla pagina', function () {
    $piano = b52tPiano($this, $this->s, ['capitoli_ids' => [$this->pulizie->id, $this->luce->id],
        'capitoli_config' => [['id' => $this->pulizie->id, 'importo' => '', 'note' => ''], ['id' => $this->luce->id, 'importo' => '', 'note' => '']]], 'Ordinario 2026');
    session()->forget('message');
    $this->actingAs($this->user)->from('/pagina-del-piano')->post(route('admin.gestionale.piani-rate.move-budget', [$this->s['c'], $piano]),
        ['source_id' => $this->pulizie->id, 'destination_id' => $this->luce->id, 'amount' => '100,00', 'reason' => 'Prova'])->assertSessionHasNoErrors();
    expect(b7cpMessaggio($this, $piano))->toBe(['type' => 'success', 'message' => 'Budget riallocato con successo.']);

    $this->actingAs($this->user)->from('/pagina-del-piano')->post(route('admin.gestionale.piani-rate.budget-movements.reverse', [$this->s['c'], $piano, BudgetMovement::sole()]))
        ->assertSessionHasNoErrors();
    expect(b7cpMessaggio($this, $piano))->toBe(['type' => 'success', 'message' => 'Movimento stornato: i fondi sono tornati alla voce di origine.']);
});

it('con una rata emessa il piano non torna in bozza, e il verbale e la nota restano; annullata l\'emissione, torna', function () {
    $piano = b52tPiano($this, $this->s, [], 'Ordinario 2026');
    b7cpStato($this, $piano, ['approvato' => true, 'data_delibera_assemblea' => '2026-01-02', 'numero_verbale' => '3/2026', 'nota_approvazione' => 'Seconda convocazione'])->assertSessionHasNoErrors();
    b52tEmetti($this, $this->s, $piano);
    $leggi = fn () => [$piano->fresh()->stato, $piano->fresh()->numero_verbale, $piano->fresh()->nota_approvazione, $piano->fresh()->data_delibera_assemblea?->toDateString()];

    session()->forget('message');
    b7cpStato($this, $piano, ['approvato' => false])->assertRedirect('/pagina-del-piano');
    expect(b53snFlash())->toBe(['type' => 'error', 'message' => PianoRateController::RIFIUTO_BOZZA_CON_EMISSIONI])
        ->and($leggi())->toBe([StatoPianoRate::APPROVATO, '3/2026', 'Seconda convocazione', '2026-01-02']);

    $this->actingAs($this->user)->delete(route('admin.gestionale.piani-rate.annulla-emissione', [$this->s['c'], $piano, b52tRata($piano, 1)]))->assertSessionHasNoErrors();
    expect(DB::table('rate_quote')->whereNotNull('scrittura_contabile_id')->count())->toBe(0);
    b7cpStato($this, $piano, ['approvato' => false])->assertRedirect('/pagina-del-piano');
    expect(b53snFlash()['type'])->toBe('success')
        ->and($leggi())->toBe([StatoPianoRate::BOZZA, null, null, '2026-01-02']);
});

it('la pagina del piano riceve il verbale e la nota che la conferma scrive', function () {
    $piano = b52tPiano($this, $this->s, [], 'Ordinario 2026');
    b7cpStato($this, $piano, ['approvato' => true, 'data_delibera_assemblea' => '2026-01-02', 'numero_verbale' => '3/2026', 'nota_approvazione' => 'Seconda convocazione'])->assertSessionHasNoErrors();
    $dati = json_decode(json_encode(b53snPaginaPiano($this, $this->s, $piano)['pianoRate']), true);
    $dati = $dati['data'] ?? $dati;

    expect($dati['numero_verbale'])->toBe('3/2026')->and($dati['nota_approvazione'])->toBe('Seconda convocazione');
});

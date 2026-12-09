<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, decisione 1216: la pagina «Nuovo esercizio» non c'è più. Il primo esercizio nasce con il condominio, l'anno dopo quello in corso dal
 * wizard «Apri il …», un anno passato solo dall'importazione (decisione 1177). Con un esercizio in corso la pagina non creava mai niente: l'anno dopo lo
 * rifiutava con il pulsante «Apri il 2027», l'anno passato e le date sovrapposte con una frase.
 *
 * Il caso: il 04/01/2027, con il 2026 in corso, l'indirizzo di «Nuovo esercizio» del condominio apre «Apri il 2027» di quel condominio, non «Apri gli
 * esercizi» di tutti, e non scrive niente. Senza un esercizio in corso il wizard parte dall'ultimo, che resta com'è (decisione 1219). La rotta del
 * salvataggio non c'è: un POST all'indirizzo dell'elenco non crea niente.
 *
 * Non copre: la creazione del primo esercizio con il condominio e l'importazione (`Beta2_113Tappa4aUnaPortaTest`), il wizard (le prove dell'apertura).
 */

use App\Models\Esercizio;
use App\Services\Gestionale\Esercizi\AperturaInBlocco;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

require_once __DIR__ . '/../Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

/** Il 2026 in corso con l'ordinaria e l'interno 4 di Rossi, il 04/01/2027: il 2027 si apre da oggi. */
function neawCaso($test): Beta51Scenario
{
    $test->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 1000])->titolare('4', 'rossi')->gestione('Ordinaria');
    $test->travelTo('2027-01-04 10:00:00');

    return $s;
}

it('l\'indirizzo di «Nuovo esercizio» apre «Apri il 2027» di quel condominio, non «Apri gli esercizi», e non scrive niente', function () {
    $s = neawCaso($this);
    $prima = Esercizio::where('condominio_id', $s->c->id)->count();

    $this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.create', [$s->c]))
        ->assertRedirect(route('admin.gestionale.esercizi.apertura', [$s->c]));
    expect(route('admin.gestionale.esercizi.create', [$s->c], false))->toBe('/admin/gestionale/' . $s->c->id . '/esercizi/create')
        ->and(route('admin.gestionale.esercizi.apertura', [$s->c]))->not->toBe(route(AperturaInBlocco::PAGINA_ROTTA));

    // Il wizard si apre con il 2027 da aprire, e l'apertura non è ancora avvenuta.
    $this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.apertura', [$s->c]))->assertOk()
        ->assertInertia(fn ($p) => $p->component('gestionale/esercizi/AperturaEsercizio'));
    expect(Esercizio::where('condominio_id', $s->c->id)->count())->toBe($prima)
        ->and($s->e->fresh()->stato)->toBe(Esercizio::IN_CORSO);
});

it('senza un esercizio in corso l\'indirizzo di «Nuovo esercizio» porta al wizard, che parte dal 2026 bloccato (decisione 1219)', function () {
    $s = neawCaso($this);
    DB::table('esercizi')->where('id', $s->e->id)->update(['stato' => Esercizio::BLOCCATO]);

    $this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.create', [$s->c]))
        ->assertRedirect(route('admin.gestionale.esercizi.apertura', [$s->c]));
    $props = $this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.apertura', [$s->c]))->assertOk()->viewData('page')['props'];

    expect($props['uscente'])->toMatchArray(['nome' => 'Esercizio 2026', 'stato' => Esercizio::BLOCCATO])
        ->and($props['proposta']['nome'])->toBe('Esercizio 2027')
        ->and($s->e->fresh()->stato)->toBe(Esercizio::BLOCCATO);
});

it('la rotta del salvataggio non c\'è più: un POST all\'indirizzo dell\'elenco non crea niente', function () {
    $s = neawCaso($this);
    $prima = Esercizio::where('condominio_id', $s->c->id)->count();

    expect(Route::has('admin.gestionale.esercizi.store'))->toBeFalse()
        ->and(Route::has('admin.gestionale.esercizi.create'))->toBeTrue()
        ->and(Route::has('admin.gestionale.esercizi.apertura'))->toBeTrue();

    $this->actingAs($s->admin)->post('/admin/gestionale/' . $s->c->id . '/esercizi', [
        'nome' => 'Esercizio 2025', 'descrizione' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31',
    ])->assertStatus(405);

    expect(Esercizio::where('condominio_id', $s->c->id)->count())->toBe($prima);
});

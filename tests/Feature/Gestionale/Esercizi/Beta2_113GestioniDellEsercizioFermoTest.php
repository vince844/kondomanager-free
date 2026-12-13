<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, decisione 1235 (1), la (cc) della prova insieme: le gestioni di un esercizio approvato o bloccato non cambiano. «Nuova gestione» ed
 * «Elimina» si rifiutano con «Il 2026 è bloccato: le sue gestioni non cambiano»; nell'esercizio in corso restano come prima. Con la 1240 anche
 * «Modifica»: prima, dalla pagina dell'anno chiuso, cambiava la gestione che quell'anno vede e la agganciava all'in corso.
 */

use App\Models\Condominio;
use App\Models\Esercizio;
use App\Services\CondominioService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Beta52VoceEntrataScenari.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = be52Utente();
});

function gefScenario(string $stato): array
{
    $c = Condominio::factory()->create();
    $e26 = Esercizio::create(['condominio_id' => $c->id, 'nome' => 'Esercizio 2026', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31', 'stato' => 'aperto']);
    $g = app(CondominioService::class)->createDefaultGestione($c, $e26);
    $e26->update(['stato' => $stato]);
    $e27 = Esercizio::create(['condominio_id' => $c->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => 'aperto']);

    return ['c' => $c, 'e26' => $e26, 'e27' => $e27, 'g' => $g];
}

function gefNuova($test, array $s, Esercizio $e)
{
    return $test->actingAs($test->user)->post(route('admin.gestionale.esercizi.gestioni.store', [$s['c'], $e]), [
        'nome' => 'Lavori del tetto', 'descrizione' => 'Lavori del tetto', 'tipo' => 'straordinaria', 'data_inizio' => $e->data_inizio->toDateString(), 'data_fine' => $e->data_fine->toDateString(),
    ]);
}

it('(cc) con il 2026 bloccato o approvato «Nuova gestione» ed «Elimina» si rifiutano con la frase, e non cambia niente', function (string $stato) {
    $s = gefScenario($stato);
    $prima = DB::table('gestioni')->count();

    gefNuova($this, $s, $s['e26']);
    expect(session('message.message'))->toBe("Il 2026 è {$stato}: le sue gestioni non cambiano")
        ->and(DB::table('gestioni')->count())->toBe($prima);

    $this->actingAs($this->user)->get(route('admin.gestionale.esercizi.gestioni.create', [$s['c'], $s['e26']]))->assertRedirect();

    $this->actingAs($this->user)->delete(route('admin.gestionale.esercizi.gestioni.destroy', [$s['c'], $s['e26'], $s['g']]));
    expect(session('message.message'))->toBe("Il 2026 è {$stato}: le sue gestioni non cambiano")
        ->and(DB::table('gestioni')->where('id', $s['g']->id)->exists())->toBeTrue();
})->with(['bloccato', 'approvato']);

it('(cc) nell\'esercizio in corso «Nuova gestione» resta', function () {
    $s = gefScenario('bloccato');
    $prima = DB::table('gestioni')->count();

    gefNuova($this, $s, $s['e27'])->assertSessionHasNoErrors();
    expect(DB::table('gestioni')->count())->toBe($prima + 1);
});

function gefModifica($test, array $s, Esercizio $e)
{
    return $test->actingAs($test->user)->put(route('admin.gestionale.esercizi.gestioni.update', [$s['c'], $e, $s['g']]), [
        'nome' => 'Gestione rinominata', 'descrizione' => 'Gestione rinominata', 'tipo' => 'ordinaria', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31',
    ]);
}

it('(1240) con il 2026 bloccato o approvato «Modifica» si rifiuta con la frase: la gestione non cambia e non si aggancia al 2027', function (string $stato) {
    $s = gefScenario($stato);
    $nome = $s['g']->nome;

    $this->actingAs($this->user)->get(route('admin.gestionale.esercizi.gestioni.edit', [$s['c'], $s['e26'], $s['g']]))->assertRedirect();
    expect(session('message.message'))->toBe("Il 2026 è {$stato}: le sue gestioni non cambiano");

    gefModifica($this, $s, $s['e26']);
    expect(session('message.message'))->toBe("Il 2026 è {$stato}: le sue gestioni non cambiano")
        ->and($s['g']->fresh()->nome)->toBe($nome)
        ->and($s['e27']->gestioni()->whereKey($s['g']->id)->exists())->toBeFalse();
})->with(['bloccato', 'approvato']);

it('(1240) dal terminato «Modifica» resta, e la gestione resta nel terminato', function () {
    $s = gefScenario('terminato');

    gefModifica($this, $s, $s['e26'])->assertSessionHasNoErrors();
    expect($s['g']->fresh()->nome)->toBe('Gestione rinominata')
        ->and($s['e26']->gestioni()->whereKey($s['g']->id)->exists())->toBeTrue()
        ->and($s['e27']->gestioni()->whereKey($s['g']->id)->exists())->toBeFalse();
});

it('la descrizione è opzionale, come dice il campo: si crea e si modifica una gestione senza (Coda 1036)', function () {
    $s = gefScenario('aperto');
    $dati = ['nome' => 'Lavori del tetto', 'descrizione' => '', 'tipo' => 'straordinaria', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31'];

    $this->actingAs($this->user)->post(route('admin.gestionale.esercizi.gestioni.store', [$s['c'], $s['e27']]), $dati)->assertSessionHasNoErrors();
    $nuova = \App\Models\Gestione::query()->where('nome', 'Lavori del tetto')->firstOrFail();
    expect($nuova->descrizione)->toBeNull();

    $this->put(route('admin.gestionale.esercizi.gestioni.update', [$s['c'], $s['e27'], $nuova]), ['nome' => 'Lavori del tetto, scala A'] + $dati)->assertSessionHasNoErrors();
    expect($nuova->fresh())->nome->toBe('Lavori del tetto, scala A')->descrizione->toBeNull();

    $this->get(route('admin.gestionale.esercizi.gestioni.index', [$s['c'], $s['e27']]))->assertOk();
    $this->get(route('admin.gestionale.esercizi.gestioni.edit', [$s['c'], $s['e27'], $nuova]))->assertOk();
});

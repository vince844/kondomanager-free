<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2: il già versato per esercizio (decisioni 1144, 1139 e 1115).
 *
 * Il caso: sulla voce «Lavori tetto», Interno 4, Bianchi ha versato € 2.000,00 per il 2026 e € 500,00 per il 2027. Sono due righe, una per esercizio:
 * l'indice unico di `contributi_versati` è voce, unità, persona ed esercizio (`2026_12_07_100000_contributi_versati_indice_con_esercizio`). Ogni piano
 * legge la sua. Le righe di «Tutti gli esercizi» (esercizio vuoto) le protegge un controllo nel codice, perché un NULL non collide in un UNIQUE: una
 * riga di un esercizio accanto a una «Tutti» della stessa voce, unità e persona si rifiuta, e due righe «Tutti» non stanno insieme.
 */

use App\Models\Gestionale\Conto;
use App\Models\Gestionale\ContributoVersato;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

/** Bianchi sull'Interno 4 (e Verdi sull'Interno 5), la voce «Lavori tetto» sulla gestione del 2026 (terminato) e del 2027 (in corso). */
function b2gpScenario($test): array
{
    $test->travelTo('2027-02-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'bianchi')->titolare('5', 'verdi')->gestione('Ordinaria');
    $s->voce('Ordinaria', 'Lavori tetto', 500000, ['Proprietà' => 100]);
    $e2027 = apriIl2027((int) $s->c->id, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->e->id, 'terminato');

    return [$s, $s->voci['Lavori tetto']['conto'], $e2027];
}

/** Il già versato dalla pagina, per una riga. */
function b2gpSalva($test, Beta51Scenario $s, Conto $conto, int|string $valePer, int $cents, string $unita = '4', ?string $chi = 'bianchi')
{
    return $test->actingAs($s->admin)->from('/gia-versato')->put(route('admin.gestionale.contributi.update', [$s->c, $conto]), [
        'natura' => 'fondo_vincolato', 'liquidita_stato' => ContributoVersato::LIQUIDITA_GIA_IN_APERTURA, 'vale_per' => $valePer,
        'righe' => [['immobile_id' => $s->unita[$unita]->id, 'anagrafica_id' => $chi === null ? null : $s->persona($chi)->id, 'gia_versato' => $cents]],
    ]);
}

/** Una riga scritta direttamente, senza la pagina. */
function b2gpRiga(Beta51Scenario $s, Conto $conto, string $unita, ?string $chi, int $cents, ?int $esercizio): ContributoVersato
{
    return ContributoVersato::create(['condominio_id' => $s->c->id, 'target_type' => Conto::class, 'target_id' => $conto->id, 'immobile_id' => $s->unita[$unita]->id,
        'anagrafica_id' => $chi === null ? null : $s->persona($chi)->id, 'importo_cents' => $cents, 'natura' => 'fondo_vincolato', 'origine' => 'migrazione', 'esercizio_id' => $esercizio]);
}

it('1144 — Bianchi, € 2.000,00 per il 2026 e € 500,00 per il 2027 su «Lavori tetto», Interno 4: due righe, e ogni esercizio legge la sua', function () {
    [$s, $conto, $e2027] = b2gpScenario($this);
    $bianchi = (int) $s->persona('bianchi')->id;
    $unita = (int) $s->unita['4']->id;

    b2gpSalva($this, $s, $conto, $s->e->id, 200000)->assertSessionHasNoErrors();
    b2gpSalva($this, $s, $conto, $e2027->id, 50000)->assertSessionHasNoErrors();

    $righe = ContributoVersato::where('target_id', $conto->id)->orderBy('esercizio_id')->get(['immobile_id', 'anagrafica_id', 'esercizio_id', 'importo_cents']);
    expect($righe->map(fn ($r) => [(int) $r->immobile_id, (int) $r->anagrafica_id, (int) $r->esercizio_id, (int) $r->importo_cents])->all())
        ->toBe([[$unita, $bianchi, (int) $s->e->id, 200000], [$unita, $bianchi, (int) $e2027->id, 50000]])
        // Il motore legge il già versato del piano per l'esercizio del piano.
        ->and(ContributoVersato::perImmobileESoggetto(Conto::class, (int) $conto->id, (int) $s->e->id)[$unita][$bianchi] ?? null)->toBe(200000)
        ->and(ContributoVersato::perImmobileESoggetto(Conto::class, (int) $conto->id, (int) $e2027->id)[$unita][$bianchi] ?? null)->toBe(50000)
        ->and(ContributoVersato::ambitoNellEsercizio((int) $conto->id, (int) $e2027->id))->toBe(ContributoVersato::AMBITO_ESERCIZIO);

    // Salvato di nuovo, il 2027 si sostituisce e il 2026 resta.
    b2gpSalva($this, $s, $conto, $e2027->id, 70000)->assertSessionHasNoErrors();
    expect(ContributoVersato::where('target_id', $conto->id)->orderBy('esercizio_id')->pluck('importo_cents')->map(fn ($c) => (int) $c)->all())->toBe([200000, 70000]);

    // La pagina del 2026 mostra la sua riga e nomina l'altro esercizio.
    $this->actingAs($s->admin)->get(route('admin.gestionale.contributi.edit', [$s->c, $conto]) . '?vale_per=' . $s->e->id)->assertOk();
});

it('1144 — la riga di Bianchi per il 2027 accanto alla sua per «Tutti gli esercizi» si rifiuta con la strada; accanto a quella di Verdi passa', function () {
    [$s, $conto, $e2027] = b2gpScenario($this);
    // La voce ha righe di più valori (con le sole righe «Tutti» il salvataggio per un esercizio le restringe a quello, Coda 438).
    b2gpRiga($s, $conto, '4', 'bianchi', 200000, null);
    b2gpRiga($s, $conto, '5', 'verdi', 30000, (int) $s->e->id);

    b2gpSalva($this, $s, $conto, $e2027->id, 50000)->assertSessionHasErrors(['righe.0.anagrafica_id' => 'Questa persona ha già un versato su questa voce e su questa unità '
        . 'per «Tutti gli esercizi», che vale anche qui: correggi quello, o toglilo prima.']);
    expect(ContributoVersato::where('target_id', $conto->id)->count())->toBe(2);

    // Verdi sull'Interno 5 non ha una riga «Tutti»: la sua del 2027 sta accanto alla sua del 2026.
    b2gpSalva($this, $s, $conto, $e2027->id, 40000, '5', 'verdi')->assertSessionHasNoErrors();
    expect(ContributoVersato::where('target_id', $conto->id)->where('anagrafica_id', $s->persona('verdi')->id)->orderBy('esercizio_id')->pluck('importo_cents')
        ->map(fn ($c) => (int) $c)->all())->toBe([30000, 40000]);
});

it('1139 — il controllo nel codice protegge le righe di una persona per «Tutti gli esercizi»: una seconda riga «Tutti», o una dell\'esercizio accanto, non si scrive; una riga che non cambia chiave si salva', function () {
    [$s, $conto, $e2027] = b2gpScenario($this);
    $tutti = b2gpRiga($s, $conto, '4', 'bianchi', 200000, null);

    expect(fn () => b2gpRiga($s, $conto, '4', 'bianchi', 10000, null))->toThrow(ValidationException::class, 'una riga per «Tutti gli esercizi» è l\'unica')
        ->and(fn () => b2gpRiga($s, $conto, '4', 'bianchi', 10000, (int) $e2027->id))->toThrow(ValidationException::class, 'per «Tutti gli esercizi», che vale anche qui');
    // E al contrario: una riga «Tutti» accanto a una dell'esercizio.
    b2gpRiga($s, $conto, '5', 'verdi', 10000, (int) $e2027->id);
    expect(fn () => b2gpRiga($s, $conto, '5', 'verdi', 10000, null))->toThrow(ValidationException::class);

    // La riga «Tutti» già scritta si corregge nell'importo senza che il controllo la rilegga.
    $tutti->update(['importo_cents' => 210000]);
    expect((int) $tutti->fresh()->importo_cents)->toBe(210000)
        ->and(ContributoVersato::where('target_id', $conto->id)->whereNull('esercizio_id')->count())->toBe(1);

    // Le righe dell'unità senza persona restano del controller, come dalla 1.11.0-beta.31: il modello non le rilegge (due versamenti senza persona
    // con giorni diversi, come in `GiaVersatoUsufruttoTest`).
    b2gpRiga($s, $conto, '5', null, 10000, null);
    b2gpRiga($s, $conto, '5', null, 20000, null);
    expect(ContributoVersato::where('target_id', $conto->id)->whereNull('anagrafica_id')->count())->toBe(2);
});

it('la migrazione dell\'indice con l\'esercizio: il nuovo c\'è, il vecchio no; rieseguita non cambia niente, e interrotta dopo il nuovo si riprende', function () {
    $migrazione = require database_path('migrations/2026_12_07_100000_contributi_versati_indice_con_esercizio.php');
    $indici = fn () => collect(Schema::getIndexes('contributi_versati'))->pluck('name')->filter(fn ($n) => str_starts_with($n, 'cv_target_immobile'))->sort()->values()->all();

    expect($indici())->toBe(['cv_target_immobile_persona_esercizio_unique']);
    $migrazione->up();
    expect($indici())->toBe(['cv_target_immobile_persona_esercizio_unique']);

    // Interrotta fra i due passi: il nuovo c'è e il vecchio pure.
    Schema::table('contributi_versati', fn ($t) => $t->unique(['target_type', 'target_id', 'immobile_id', 'anagrafica_id'], 'cv_target_immobile_persona_unique'));
    expect($indici())->toBe(['cv_target_immobile_persona_esercizio_unique', 'cv_target_immobile_persona_unique']);
    $migrazione->up();
    expect($indici())->toBe(['cv_target_immobile_persona_esercizio_unique']);

    // Il down rimette il vincolo di S6.
    $migrazione->down();
    expect($indici())->toBe(['cv_target_immobile_persona_unique']);
    $migrazione->up();
    expect($indici())->toBe(['cv_target_immobile_persona_esercizio_unique']);
});

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, tappa 2, punto B4: il già versato tocca solo l'esercizio scelto (V01, decisione 1115) e la gestione agganciata dalla pagina del
 * terminato va nel terminato (E03).
 *
 * Il caso della 1115: la voce «Lavori tetto» è sulla gestione del 2026 e del 2027; nel 2026 Rossi ha già versato € 2.000,00. Il 2026 si blocca, e
 * l'amministratore scrive il già versato del 2027 (€ 500,00): i € 2.000,00 del 2026 restano. Il 2026 bloccato non si corregge, e «Tutti gli esercizi»
 * si rifiuta dicendo quale esercizio non cambia più.
 */

use App\Models\Gestionale\Conto;
use App\Models\Gestionale\ContributoVersato;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

/** Rossi sull'Interno 4, la voce «Lavori tetto» sulla gestione del 2026 e del 2027 (in corso), il già versato del 2026 scritto dalla pagina. */
function b2gvScenario($test, string $stato2026 = 'bloccato'): array
{
    $test->travelTo('2027-02-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    $s->voce('Ordinaria', 'Lavori tetto', 500000, ['Proprietà' => 100]);
    $e2027 = apriIl2027((int) $s->c->id, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->e->id, 'terminato');
    $conto = $s->voci['Lavori tetto']['conto'];
    b2gvSalva($test, $s, $conto, $s->e->id, 200000)->assertSessionHasNoErrors();
    DB::table('esercizi')->where('id', $s->e->id)->update(['stato' => $stato2026]);

    return [$s, $conto, $e2027];
}

/** Il già versato dalla pagina, per una riga: l'Interno 4 di Rossi se non si dice altro; `$chi` null è l'unità senza persona. */
function b2gvSalva($test, Beta51Scenario $s, Conto $conto, int|string $valePer, int $cents, string $unita = '4', ?string $chi = 'rossi')
{
    return $test->actingAs($s->admin)->from('/gia-versato')->put(route('admin.gestionale.contributi.update', [$s->c, $conto]), [
        'natura' => 'fondo_vincolato', 'liquidita_stato' => ContributoVersato::LIQUIDITA_GIA_IN_APERTURA, 'vale_per' => $valePer,
        'righe' => [['immobile_id' => $s->unita[$unita]->id, 'anagrafica_id' => $chi === null ? null : $s->persona($chi)->id, 'gia_versato' => $cents]],
    ]);
}

/** Il già versato della voce, esercizio per esercizio: [esercizio_id => centesimi]. */
function b2gvPerEsercizio(Conto $conto): array
{
    return ContributoVersato::where('target_type', Conto::class)->where('target_id', $conto->id)->orderBy('esercizio_id')->get()
        ->groupBy(fn ($r) => (string) $r->esercizio_id)->map(fn ($righe) => (int) $righe->sum('importo_cents'))->all();
}

it('V01 (1115) — il già versato del 2027 si salva e i € 2.000,00 del 2026 bloccato restano', function () {
    [$s, $conto, $e2027] = b2gvScenario($this);

    b2gvSalva($this, $s, $conto, $e2027->id, 50000, '5', 'verdi')->assertSessionHasNoErrors();

    expect(b2gvPerEsercizio($conto))->toBe([(string) $s->e->id => 200000, (string) $e2027->id => 50000]);
    // Salvato di nuovo, il 2027 si sostituisce e il 2026 resta.
    b2gvSalva($this, $s, $conto, $e2027->id, 70000, '5', 'verdi')->assertSessionHasNoErrors();
    expect(b2gvPerEsercizio($conto))->toBe([(string) $s->e->id => 200000, (string) $e2027->id => 70000]);
});

it('V01 (1115) e 1144 — Rossi ha già il versato del 2026 sull\'Interno 4: nel 2027 la sua riga si salva accanto, una per esercizio', function () {
    [$s, $conto, $e2027] = b2gvScenario($this);

    // Prima si rifiutava («ne ha uno solo per voce»): l'indice unico non aveva l'esercizio. Dalla 1144 il già versato è per esercizio.
    b2gvSalva($this, $s, $conto, $e2027->id, 50000)->assertSessionHasNoErrors();
    expect(b2gvPerEsercizio($conto))->toBe([(string) $s->e->id => 200000, (string) $e2027->id => 50000])
        ->and(ContributoVersato::where('target_id', $conto->id)->where('anagrafica_id', $s->persona('rossi')->id)->count())->toBe(2);
});

it('V01 (1115) — il già versato del 2026 bloccato non si corregge, e «Tutti gli esercizi» si rifiuta dicendo quale esercizio non cambia più', function () {
    [$s, $conto, $e2027] = b2gvScenario($this);

    b2gvSalva($this, $s, $conto, $s->e->id, 150000)
        ->assertSessionHasErrors(['vale_per' => 'L\'esercizio «Esercizio 2026», bloccato, non cambia più: il suo già versato resta com\'è. Scegli l\'esercizio in corso.']);
    b2gvSalva($this, $s, $conto, 'tutti', 150000)
        ->assertSessionHasErrors(['vale_per' => '«Tutti gli esercizi» comprende l\'esercizio «Esercizio 2026», bloccato, che non cambia più: scegli l\'esercizio per cui vale il già versato.']);

    expect(b2gvPerEsercizio($conto))->toBe([(string) $s->e->id => 200000]);
});

it('V01 (1115) — con il 2026 terminato il suo già versato si corregge, e il 2027 non si tocca', function () {
    [$s, $conto, $e2027] = b2gvScenario($this, 'terminato');
    b2gvSalva($this, $s, $conto, $e2027->id, 50000, '5', 'verdi')->assertSessionHasNoErrors();

    b2gvSalva($this, $s, $conto, $s->e->id, 180000)->assertSessionHasNoErrors();

    expect(b2gvPerEsercizio($conto))->toBe([(string) $s->e->id => 180000, (string) $e2027->id => 50000]);
});

it('V01 (1115) — la pagina apre le righe di un esercizio: del 2027 (il più recente che cambia ancora), e del 2026 se lo si chiede; nomina l\'altro', function () {
    [$s, $conto, $e2027] = b2gvScenario($this);
    b2gvSalva($this, $s, $conto, $e2027->id, 50000, '5', 'verdi')->assertSessionHasNoErrors();
    $pagina = fn (array $q = []) => $this->actingAs($s->admin)->get(route('admin.gestionale.contributi.edit', [$s->c, $conto]) . ($q === [] ? '' : '?' . http_build_query($q)))
        ->assertOk()->viewData('page')['props'];
    $versato = fn (array $p) => collect($p['righe'])->sum(fn ($r) => (int) ($r['gia_versato'] ?? 0));

    $p = $pagina();
    expect($p['vale_per'])->toBe($e2027->id)->and($p['vale_per_diversi'])->toBe(['Esercizio 2026'])->and($versato($p))->toBe(50000);
    $p = $pagina(['vale_per' => $s->e->id]);
    expect($p['vale_per'])->toBe($s->e->id)->and($p['vale_per_diversi'])->toBe(['Esercizio 2027'])->and($versato($p))->toBe(200000);
});

/** Una riga scritta fuori dalla pagina (un'importazione): `$esercizio` null è «Tutti gli esercizi». */
function b2gvRiga(Beta51Scenario $s, Conto $conto, string $unita, ?string $chi, int $cents, ?int $esercizio): void
{
    ContributoVersato::create(['condominio_id' => $s->c->id, 'target_type' => Conto::class, 'target_id' => $conto->id, 'immobile_id' => $s->unita[$unita]->id,
        'anagrafica_id' => $chi === null ? null : $s->persona($chi)->id, 'importo_cents' => $cents, 'natura' => 'fondo_vincolato', 'origine' => 'migrazione', 'esercizio_id' => $esercizio]);
}

it('V01 e Coda 438 — il già versato per «Tutti gli esercizi» salvato per il 2027 si restringe al 2027; con il 2026 bloccato resta per tutti', function () {
    [$s, $conto, $e2027] = b2gvScenario($this, 'terminato');
    ContributoVersato::where('target_id', $conto->id)->delete();
    b2gvSalva($this, $s, $conto, 'tutti', 200000)->assertSessionHasNoErrors();
    expect(b2gvPerEsercizio($conto))->toBe(['' => 200000]);

    // Le righe erano tutte per «Tutti gli esercizi» (la pagina mostrava quelle): salvate per il 2027 passano al 2027, non restano accanto.
    b2gvSalva($this, $s, $conto, $e2027->id, 200000)->assertSessionHasNoErrors();
    expect(b2gvPerEsercizio($conto))->toBe([(string) $e2027->id => 200000]);

    // Di nuovo per tutti; poi il 2026 si blocca, e restringerle toglierebbe il già versato anche al 2026: si rifiuta, e restano per tutti.
    b2gvSalva($this, $s, $conto, 'tutti', 200000)->assertSessionHasNoErrors();
    DB::table('esercizi')->where('id', $s->e->id)->update(['stato' => 'bloccato']);
    b2gvSalva($this, $s, $conto, $e2027->id, 200000)->assertSessionHasErrors(['vale_per' => 'Il già versato della voce vale per «Tutti gli esercizi», che comprende '
        . 'l\'esercizio «Esercizio 2026», bloccato, che non cambia più: resta per tutti gli esercizi.']);
    expect(b2gvPerEsercizio($conto))->toBe(['' => 200000]);
});

it('V01 — la riga dell\'unità per il 2027 accanto a una per «Tutti gli esercizi» della stessa unità si rifiuta (il piano la toglierebbe due volte); accanto a una del 2026 passa', function () {
    [$s, $conto, $e2027] = b2gvScenario($this, 'terminato');
    ContributoVersato::where('target_id', $conto->id)->delete();
    b2gvRiga($s, $conto, '4', null, 100000, null);
    b2gvRiga($s, $conto, '5', 'verdi', 30000, (int) $s->e->id);

    b2gvSalva($this, $s, $conto, $e2027->id, 50000, '4', null)->assertSessionHasErrors(['righe.0.gia_versato' => 'Questa unità ha già un versato su questa voce '
        . 'per «Tutti gli esercizi», che vale anche qui: correggi quello, o toglilo prima.']);
    expect(b2gvPerEsercizio($conto))->toBe(['' => 100000, (string) $s->e->id => 30000]);

    // L'unità 5 ha la riga del 2026 soltanto: quella del 2027 sta accanto, ognuna nel suo esercizio.
    b2gvSalva($this, $s, $conto, $e2027->id, 20000, '5', null)->assertSessionHasNoErrors();
    expect(b2gvPerEsercizio($conto))->toBe(['' => 100000, (string) $s->e->id => 30000, (string) $e2027->id => 20000]);
});

it('E03 — dalla pagina del 2026 terminato la gestione modificata resta agganciata al 2026 soltanto; da quella del 2026 bloccato la modifica si rifiuta (1240) e la gestione resta dov\'era', function (string $stato, bool $rifiutata) {
    $this->travelTo('2027-02-10 10:00:00');
    $s = Beta51Scenario::nuovo($this)->tabella('Proprietà', ['4' => 1000])->titolare('4', 'rossi');
    $e2027 = \App\Models\Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => 'aperto']);
    $s->e->update(['stato' => $stato]);
    $g = \App\Models\Gestione::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Straordinaria tetto', 'tipo' => 'straordinaria', 'data_inizio' => '2026-03-01', 'data_fine' => '2026-12-31']);
    legaAEsercizio($s->e, (int) $g->id);

    $this->actingAs($s->admin)->put(route('admin.gestionale.esercizi.gestioni.update', [$s->c, $s->e, $g]), [
        'nome' => 'Straordinaria tetto', 'descrizione' => 'Lavori al tetto', 'data_inizio' => '2026-03-01', 'data_fine' => '2026-12-31', 'tipo' => 'straordinaria',
    ])->assertSessionHasNoErrors();

    // Prima della 1240 dalla pagina del bloccato la gestione si agganciava anche al 2027; adesso per quello c'è «Aggancia al 2027».
    expect(session('message.message'))->toBe($rifiutata ? 'Il 2026 è bloccato: le sue gestioni non cambiano' : 'Il periodo di gestione è stato aggiornato con successo.');
    $legati = DB::table('esercizio_gestione')->where('gestione_id', $g->id)->pluck('esercizio_id')->map(fn ($id) => (int) $id)->all();
    expect($legati)->toBe([(int) $s->e->id]);
})->with([
    'terminato' => ['terminato', false],
    'bloccato' => ['bloccato', true],
]);

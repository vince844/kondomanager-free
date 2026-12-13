<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.3, decisione 1365 (1): «Prepara il piano della differenza» crea il piano che la finestra ha mostrato, o si rifiuta.
 *
 * Il caso è `naCaso` (Beta3_113NuovoAnnoScenario.php) con il preventivo salito come in `Beta3_113LaVoceSaleEDifferenzaTest.php`. Con due piani, «Rate ordinarie
 * 2026» (Pulizie, Luce, Assicurazione) e «Rate B 2026» (Ascensorino, Cancello), tutti e due con 3 rate emesse e 9 no, la finestra propone il primo (più voci
 * salite); se prima del clic si emette un'altra sua rata, il server sceglieva «Rate B 2026» e creava un altro piano con altre cifre senza dire niente. Ora la
 * pagina rimanda l'impronta di ciò che la finestra ha mostrato (il piano, le voci, le rate, le cifre per condòmino), e il server, se non è la stessa, si rifiuta.
 *
 * Non copre: la finestra che tiene le cifre e mostra l'errore (prova vitest `FinestreNuovoAnno.test.ts`).
 */

use App\Models\Gestionale\PianoRate;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/Beta3_113NuovoAnnoScenario.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

const CVD_FRASE = 'Le cifre sono cambiate dopo che hai aperto la finestra: chiudila e riaprila per vedere quelle di adesso.';

/** Porta il preventivo del 2026 alle cifre della bozza 4 (+ € 215,60 su quattro voci). */
function cvdSali(array $c): void
{
    foreach (['Pulizie' => 133620, 'Assicurazione' => 91800, 'Ascensorino' => 63240, 'Cancello' => 45900] as $nome => $cents) {
        DB::table('conti')->where('id', $c['voci'][$nome]->id)->update(['importo' => $cents]);
    }
}

/** Due piani ordinari dell'esercizio: «Rate ordinarie 2026» (Pulizie, Luce, Assicurazione) e «Rate B 2026» (Ascensorino, Cancello), 3 rate emesse e 9 no ciascuno. */
function cvdDuePiani($test): array
{
    $c = naCaso($test);
    $s = $c['s'];
    $s->piano('Rate ordinarie 2026')->capitoli()->detach([$c['voci']['Ascensorino']->id, $c['voci']['Cancello']->id]);
    $s->pianoOrdinario('Rate B 2026', 'Ordinaria', 12, '2026-01-01', 'prima_rata', false, false, false);
    foreach (['Ascensorino', 'Cancello'] as $nome) {
        $s->piani['Rate B 2026']['p']->capitoli()->attach($c['voci'][$nome]->id, ['importo' => $s->voci[$nome]['importo'], 'note' => 'prova']);
    }
    $s->genera('Rate B 2026', false);
    $s->emetti('Rate B 2026', '2026-03-31')->assertSessionHasNoErrors();

    return $c;
}

/** Ciò che la finestra mostra: la prop `differenzaFinestra`, letta come la pagina la legge all'apertura (una lettura parziale). */
function cvdFinestra($test, array $c): ?array
{
    $s = $c['s'];
    $versione = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

    return $test->actingAs($s->admin)->get(route('admin.gestionale.esercizi.piani-conti.show', [$s->c, $c['e26'], $c['pc']]), [
        'X-Inertia' => 'true', 'X-Inertia-Version' => (string) $versione, 'X-Inertia-Partial-Component' => 'gestionale/pianiDeiConti/conti/ContiNew',
        'X-Inertia-Partial-Data' => 'differenzaFinestra',
    ])->assertOk()->json('props.differenzaFinestra');
}

/** Il clic su «Crea il piano»: il nome e ciò che la finestra rimanda. */
function cvdCrea($test, array $c, array $dati)
{
    $s = $c['s'];

    return $test->actingAs($s->admin)->from('/piano-dei-conti')->post(route('admin.gestionale.esercizi.piani-conti.piano-della-differenza', [$s->c, $c['e26'], $c['pc']]), $dati);
}

/** Ciò che la finestra rimanda con il clic. */
function cvdMostrato(?array $finestra): array
{
    return ['impronta' => $finestra['impronta'] ?? null, 'piano_id' => $finestra['piano']['id'] ?? null];
}

/** Il numero di righe di ogni tabella (tranne sessioni, cache e migrazioni): la foto «prima e dopo» di un rifiuto. */
function cvdConta(): array
{
    $r = [];
    foreach (DB::select("select name from sqlite_master where type='table' and name not in ('sessions','cache','cache_locks','migrations') and name not like 'sqlite_%'") as $t) {
        $r[$t->name] = (int) DB::table($t->name)->count();
    }
    ksort($r);

    return $r;
}

it('1365 — si emette una rata del piano mostrato fra la finestra e il clic: la differenza ora riguarda l\'altro piano, il clic si rifiuta e non crea niente', function () {
    $c = cvdDuePiani($this);
    $s = $c['s'];
    cvdSali($c);
    $vista = cvdFinestra($this, $c);
    expect($vista['piano']['nome'])->toBe('Rate ordinarie 2026')->and($vista['errore'])->toBeNull();

    // Fra la finestra e il clic si emette la rata di aprile di «Rate ordinarie 2026»: le sue non emesse scendono a 8, quelle di «Rate B 2026» restano 9.
    $s->emetti('Rate ordinarie 2026', '2026-04-30')->assertSessionHasNoErrors();
    $righe = cvdConta();

    cvdCrea($this, $c, ['nome' => 'Differenza prova'] + cvdMostrato($vista))
        ->assertSessionHasErrors(['impronta' => 'La differenza ora riguarda il piano «Rate B 2026»: chiudi la finestra e riaprila per vedere le cifre di adesso.']);

    expect(cvdConta())->toBe($righe)->and(PianoRate::where('nome', 'Differenza prova')->exists())->toBeFalse();
});

it('1365 — i millesimi cambiano fra la finestra e il clic: stesso piano e stesse voci, ma altre cifre per condòmino; il clic si rifiuta e non crea niente', function () {
    $c = naCaso($this);
    $s = $c['s'];
    cvdSali($c);
    $vista = cvdFinestra($this, $c);
    expect($vista['piano']['nome'])->toBe('Rate ordinarie 2026')->and($vista['totale'])->toBe(21560);

    // Rossi e Bianchi si scambiano i millesimi di «Proprietà» (400 e 300): il preventivo e i piani sono gli stessi, le cifre per condòmino no.
    DB::table('quote_tabella')->where('tabella_id', $s->tabelle['Proprietà']->id)->where('immobile_id', $s->unita['1']->id)->update(['valore' => 300]);
    DB::table('quote_tabella')->where('tabella_id', $s->tabelle['Proprietà']->id)->where('immobile_id', $s->unita['2']->id)->update(['valore' => 400]);
    $righe = cvdConta();

    cvdCrea($this, $c, ['nome' => 'Differenza prova'] + cvdMostrato($vista))->assertSessionHasErrors(['impronta' => CVD_FRASE]);

    expect(cvdConta())->toBe($righe)->and(PianoRate::where('nome', 'Differenza prova')->exists())->toBeFalse();
});

it('1365 — una richiesta che non porta ciò che la finestra ha mostrato si rifiuta allo stesso modo, e non crea niente', function (?string $impronta) {
    $c = naCaso($this);
    cvdSali($c);
    $righe = cvdConta();

    cvdCrea($this, $c, ['nome' => 'Differenza prova'] + ($impronta === null ? [] : ['impronta' => $impronta]))->assertSessionHasErrors(['impronta' => CVD_FRASE]);

    expect(cvdConta())->toBe($righe)->and(PianoRate::where('nome', 'Differenza prova')->exists())->toBeFalse();
})->with([
    'senza l\'impronta' => [null],
    'con un\'impronta che non è quella della finestra' => [str_repeat('0', 40)],
]);

it('1365 — con le cifre della finestra il clic crea il piano come prima: € 215,60 nelle 9 rate non emesse, per condòmino le cifre mostrate', function () {
    $c = naCaso($this);
    cvdSali($c);
    $vista = cvdFinestra($this, $c);
    expect($vista['impronta'] ?? null)->toBeString()->not->toBe('');

    cvdCrea($this, $c, ['nome' => 'Differenza del preventivo 2026'] + cvdMostrato($vista))->assertSessionHasNoErrors()->assertRedirect();

    $piano = PianoRate::where('nome', 'Differenza del preventivo 2026')->firstOrFail();
    $rate = DB::table('rate')->where('piano_rate_id', $piano->id)->pluck('id');
    $perPersona = DB::table('rate_quote')->join('anagrafiche', 'anagrafiche.id', '=', 'rate_quote.anagrafica_id')->whereIn('rata_id', $rate)
        ->groupBy('anagrafiche.nome')->selectRaw('anagrafiche.nome as nome, SUM(rate_quote.importo) as t')->pluck('t', 'nome')->map(fn ($t) => (int) $t)->all();
    ksort($perPersona);

    expect($rate)->toHaveCount(9)->and(array_sum($perPersona))->toBe(21560)
        ->and($perPersona)->toBe(collect($vista['persone'])->pluck('differenza', 'nome')->map(fn ($v) => (int) $v)->sortKeys()->all())
        ->and($piano->descrizione)->toContain('Rate ordinarie 2026');
});

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.3, decisione 1365 (1): «Ridividi con il preventivo» applica le cifre che la finestra ha mostrato, o si rifiuta.
 *
 * Il caso è quello di `Beta3_113RidividiConIlPreventivoTest.php`: il piano «Rate 2026» del 2026 con le quattro rate nel 2027, «Manutenzione» € 1.000,00 fra
 * Ascensorino (Proprietà 600/400) e Cancello (Scale 200/800). Con il preventivo 2027 a € 500,00 e € 500,00 la finestra dice Rossi € 440,00 → € 400,00 e Verdi
 * € 560,00 → € 600,00. Se prima del clic il preventivo diventa € 300,00 e € 700,00, il clic scriveva Rossi € 320,00 e Verdi € 680,00 senza dire niente: ora la
 * pagina rimanda l'impronta delle cifre mostrate, il server la rifà e, se non è la stessa, si rifiuta senza scrivere.
 *
 * Non copre: la finestra che tiene le cifre e mostra l'errore (prova vitest `RiquadroRidivisione.test.ts`).
 */

use App\Models\Esercizio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/Beta51PianoRateScenario.php';
require_once __DIR__ . '/GestionaleTestHelpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    \Illuminate\Support\Facades\Storage::fake('local');
});

const CVR_FRASE = 'Le cifre sono cambiate dopo che hai aperto la finestra: chiudila e riaprila per vedere quelle di adesso.';

/** Il caso della Coda 1009: il piano del 2026 con le rate nel 2027, il 2027 aperto con «Parti vuoto», il preventivo 2027 a € 500,00 e € 500,00. */
function cvrCaso($test): Beta51Scenario
{
    $test->travelTo('2026-10-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 600, '5' => 400])->tabella('Scale', ['4' => 200, '5' => 800])
        ->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->voce('Ordinaria', 'Manutenzione', 100000, []);
    $s->voce('Ordinaria', 'Ascensorino', 60000, ['Proprietà' => 100]);
    $s->voce('Ordinaria', 'Cancello', 40000, ['Scale' => 100]);
    DB::table('conti')->whereIn('id', [$s->voci['Ascensorino']['conto']->id, $s->voci['Cancello']['conto']->id])->update(['parent_id' => $s->voci['Manutenzione']['conto']->id]);
    $s->pianoOrdinario('Rate 2026', 'Ordinaria', 4, '2027-01-31', 'prima_rata', capitoli: true, applicaSaldi: false);
    DB::table('piano_rate_capitoli')->where('piano_rate_id', $s->piano('Rate 2026')->id)->where('conto_id', '!=', $s->voci['Manutenzione']['conto']->id)->delete();
    $s->genera('Rate 2026', false);

    $test->travelTo('2027-02-20 10:00:00');
    $test->actingAs($s->admin)->from('/admin/gestionale/' . $s->c->id . '/esercizi/apertura')->post(route('admin.gestionale.esercizi.apertura.store', [$s->c]), [
        'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'gestioni' => [], 'preventivo' => 'vuoto', 'piani' => [],
    ])->assertSessionHasNoErrors();
    cvrPreventivo($s, 50000, 50000);

    return $s;
}

/** Il preventivo 2027 delle due sottovoci. */
function cvrPreventivo(Beta51Scenario $s, int $ascensorino, int $cancello): void
{
    DB::table('conti')->where('id', $s->voci['Ascensorino']['conto']->id)->update(['importo' => $ascensorino]);
    DB::table('conti')->where('id', $s->voci['Cancello']['conto']->id)->update(['importo' => $cancello]);
}

/** Ciò che la finestra mostra: la prop `ridivisione` della pagina del piano. */
function cvrFinestra($test, Beta51Scenario $s): ?array
{
    return $test->actingAs($s->admin)->get(route('admin.gestionale.esercizi.piani-rate.show', [$s->c, $s->e, $s->piano('Rate 2026')]))->assertOk()
        ->viewData('page')['props']['ridivisione'] ?? null;
}

function cvrRidividi($test, Beta51Scenario $s, array $dati)
{
    return $test->actingAs($s->admin)->from('/piano')->post(route('admin.gestionale.esercizi.piani-rate.ridividi', [$s->c, $s->e, $s->piano('Rate 2026')]), $dati);
}

/** Il numero di righe di ogni tabella (tranne sessioni, cache e migrazioni): la foto «prima e dopo» di un rifiuto. */
function cvrConta(): array
{
    $r = [];
    foreach (DB::select("select name from sqlite_master where type='table' and name not in ('sessions','cache','cache_locks','migrations') and name not like 'sqlite_%'") as $t) {
        $r[$t->name] = (int) DB::table($t->name)->count();
    }
    ksort($r);

    return $r;
}

/** Le quote del piano per persona e il suo esercizio: ciò che il gesto cambierebbe. */
function cvrStato(Beta51Scenario $s): array
{
    return ['quote' => $s->somme('Rate 2026'), 'esercizio' => (int) DB::table('piani_rate')->where('id', $s->piano('Rate 2026')->id)->value('esercizio_id'),
        'rate' => DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $s->piano('Rate 2026')->id)
            ->orderBy('rate_quote.id')->pluck('rate_quote.importo', 'rate_quote.id')->map(fn ($v) => (int) $v)->all()];
}

it('1365 — il preventivo cambia fra la finestra e il clic: il clic si rifiuta con la frase, e niente cambia; riaperta, la finestra ha le cifre di adesso e il clic passa', function () {
    $s = cvrCaso($this);
    $vista = cvrFinestra($this, $s);
    expect($vista)->not->toBeNull()
        ->and(collect($vista['persone'])->map(fn ($p) => [$p['nome'], $p['oggi'], $p['dopo']])->all())->toBe([['Rossi', 44000, 40000], ['Verdi', 56000, 60000]]);

    // Fra la finestra e il clic il preventivo 2027 cambia: Ascensorino € 300,00 e Cancello € 700,00.
    cvrPreventivo($s, 30000, 70000);
    $righe = cvrConta();
    $stato = cvrStato($s);

    cvrRidividi($this, $s, ['nota' => 'Approvato', 'impronta' => $vista['impronta'] ?? null])->assertSessionHasErrors(['impronta' => CVR_FRASE]);

    expect(cvrConta())->toBe($righe)->and(cvrStato($s))->toBe($stato)
        ->and($stato['quote'])->toBe(['rossi' => 44000, 'verdi' => 56000])
        ->and(DB::table('registro_modifiche')->where('riepilogo', 'like', '%ridiviso%')->count())->toBe(0);

    // Riaperta, la finestra dice Rossi € 440,00 → € 320,00 e Verdi € 560,00 → € 680,00; con quelle il clic passa e scrive proprio quelle.
    $adesso = cvrFinestra($this, $s);
    expect(collect($adesso['persone'])->map(fn ($p) => [$p['nome'], $p['oggi'], $p['dopo']])->all())->toBe([['Rossi', 44000, 32000], ['Verdi', 56000, 68000]])
        ->and($adesso['impronta'])->not->toBe($vista['impronta']);

    cvrRidividi($this, $s, ['nota' => null, 'impronta' => $adesso['impronta']])->assertSessionHasNoErrors();

    expect($s->somme('Rate 2026'))->toBe(['rossi' => 32000, 'verdi' => 68000]);
});

it('1365 — una richiesta che non porta le cifre mostrate si rifiuta allo stesso modo, e niente cambia', function (?string $impronta) {
    $s = cvrCaso($this);
    $righe = cvrConta();
    $stato = cvrStato($s);

    cvrRidividi($this, $s, ['nota' => 'Approvato'] + ($impronta === null ? [] : ['impronta' => $impronta]))->assertSessionHasErrors(['impronta' => CVR_FRASE]);

    expect(cvrConta())->toBe($righe)->and(cvrStato($s))->toBe($stato)->and($stato['quote'])->toBe(['rossi' => 44000, 'verdi' => 56000]);
})->with([
    'senza l\'impronta' => [null],
    'con un\'impronta che non è quella della finestra' => [str_repeat('0', 40)],
]);

it('1365 — con le cifre della finestra il clic scrive come prima: Rossi € 400,00 e Verdi € 600,00 nel 2027', function () {
    $s = cvrCaso($this);
    $nuovo = Esercizio::where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2027')->firstOrFail();
    $vista = cvrFinestra($this, $s);
    expect($vista['impronta'] ?? null)->toBeString()->not->toBe('');

    cvrRidividi($this, $s, ['nota' => null, 'impronta' => $vista['impronta']])->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.gestionale.esercizi.piani-rate.show', [$s->c, $nuovo, $s->piano('Rate 2026')]));

    expect($s->somme('Rate 2026'))->toBe(['rossi' => 40000, 'verdi' => 60000])
        ->and(array_column($vista['persone'], 'dopo'))->toBe([40000, 60000])
        ->and((int) $s->piano('Rate 2026')->esercizio_id)->toBe((int) $nuovo->id);
});

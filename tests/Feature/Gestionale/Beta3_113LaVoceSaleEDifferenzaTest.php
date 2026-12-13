<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 962 (decisione 1352): la barra della copertura per esercizio, «La voce sale» dalla scheda della voce e il piano della differenza.
 * Il caso è `naCaso` (preventivo 2026 € 4.330,00, piano di 12 rate mensili dal 01/01/2026, le prime tre emesse).
 *
 * A mano: Pulizie sale da € 1.230,00 a € 1.336,20 (+ € 106,20), Assicurazione da € 900,00 a € 918,00 (+ € 18,00), Ascensorino da € 600,00 a € 632,40 (+ € 32,40),
 * Cancello da € 400,00 a € 459,00 (+ € 59,00): la differenza è € 215,60 (la cifra della bozza 4), da pagare nelle 9 rate non emesse (da aprile a dicembre).
 */

use App\Models\Gestionale\PianoRate;
use App\Services\Gestionale\PianoDellaDifferenza;

require_once __DIR__.'/Beta3_113NuovoAnnoScenario.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

/** La scheda di una voce, salvata dalla rotta vera con un importo in euro (cifra col punto decimale della scheda: «1336,20»). */
function lvsSalva($test, array $c, string $nome, string $importo)
{
    $s = $c['s'];
    $voce = $c['voci'][$nome];

    return $test->actingAs($s->admin)->from('/piano-dei-conti')->put(route('admin.gestionale.esercizi.piani-conti.conti.update', [$s->c, $c['e26'], $c['pc'], $voce]), [
        'nome' => $voce->nome, 'codice' => '', 'tipo' => 'spesa', 'importo' => $importo, 'descrizione' => '', 'note' => '', 'parent_id' => $voce->parent_id,
        'tabella_millesimale_id' => $s->tabelle['Proprietà']->id, 'percentuale_proprietario' => 100, 'percentuale_inquilino' => 0, 'percentuale_usufruttuario' => 0,
        'isCapitolo' => false, 'isSottoConto' => $voce->parent_id !== null, 'richiedeGiaVersato' => false,
    ]);
}

/** Porta il preventivo del 2026 alle cifre della bozza 4. */
function lvsSali(array $c): void
{
    foreach (['Pulizie' => 133620, 'Assicurazione' => 91800, 'Ascensorino' => 63240, 'Cancello' => 45900] as $nome => $cents) {
        DB::table('conti')->where('id', $c['voci'][$nome]->id)->update(['importo' => $cents]);
    }
}

/** L'impronta di ciò che la finestra mostra: il clic la rimanda (decisione 1365 (1)). */
function lvsImpronta(array $c): string
{
    return PianoDellaDifferenza::anteprima($c['s']->c, $c['e26'], $c['pc'])['impronta'];
}

it('la barra: conta i soli piani dell\'esercizio guardato, non quelli del 2025 sulla stessa gestione', function () {
    $c = naCaso($this);
    $s = $c['s'];
    // Un piano del 2025 sulla stessa gestione che chiede Pulizie € 500,00: con tutti i piani sommati la barra diceva € 1.730,00 su € 1.230,00.
    $vecchio = PianoRate::create(['gestione_id' => $s->gestioni['Ordinaria']['g']->id, 'condominio_id' => $s->c->id, 'esercizio_id' => $c['e25']->id, 'nome' => 'Rate 2025', 'stato' => 'approvato',
        'tipo' => 'ordinario', 'numero_rate' => 1, 'giorno_scadenza' => 5, 'data_prima_scadenza' => '2025-03-05', 'metodo_distribuzione' => 'prima_rata']);
    $vecchio->capitoli()->attach($c['voci']['Pulizie']->id, ['importo' => 50000, 'note' => 'prova']);

    $impegnato = fn ($e) => collect($this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.piani-conti.show', [$s->c, $e, $c['pc']]))
        ->assertOk()->viewData('page')['props']['conti'])->flatMap(fn ($v) => array_merge([$v], $v['sottoconti'] ?? []))->firstWhere('nome', 'Pulizie')['impegnato'];

    // Nel 2026 il piano del 2026 chiede € 1.230,00 e basta; il 2025 non si somma.
    expect($impegnato($c['e26']))->toBe(123000);
});

it('«La voce sale»: dalla scheda una voce con le rate emesse sale, e il piano e le quote restano com\'erano', function () {
    $c = naCaso($this);
    $quote = DB::table('rate_quote')->orderBy('id')->pluck('importo', 'id')->all();
    $righe = DB::table('piano_rate_capitoli')->orderBy('id')->pluck('importo', 'id')->all();

    lvsSalva($this, $c, 'Pulizie', '1336,20')->assertSessionHasNoErrors();

    expect((int) $c['voci']['Pulizie']->fresh()->importo)->toBe(133620)
        ->and(DB::table('rate_quote')->orderBy('id')->pluck('importo', 'id')->all())->toBe($quote)
        ->and(DB::table('piano_rate_capitoli')->orderBy('id')->pluck('importo', 'id')->all())->toBe($righe);
});

it('«La voce sale»: sotto quanto chiedono le rate la scheda dice di no, e la voce non cambia', function () {
    $c = naCaso($this);

    // Il tetto nuovo, non il blocco di prima della Coda 962 (che rifiutava ogni importo): la chiave e la frase con la cifra delle rate (lente sui test, B8).
    lvsSalva($this, $c, 'Pulizie', '1000,00')->assertSessionHasErrors(['importo' => 'La voce non può scendere sotto € 1.230,00: è quanto chiedono già le rate dei piani.']);

    expect((int) $c['voci']['Pulizie']->fresh()->importo)->toBe(123000);
});

it('il piano della differenza: € 215,60 sulle voci salite, nelle 9 rate non emesse alle stesse scadenze', function () {
    $c = naCaso($this);
    lvsSali($c);
    $s = $c['s'];
    $base = $s->piano('Rate ordinarie 2026');

    $calcolo = PianoDellaDifferenza::calcola($c['e26'], $c['pc']);

    expect($calcolo['totale'])->toBe(21560)->and($calcolo['rate'])->toHaveCount(9)
        ->and(array_column($calcolo['voci'], 'differenza'))->toEqualCanonicalizing([10620, 1800, 3240, 5900]);

    $piano = PianoDellaDifferenza::crea($s->c, $c['e26'], $c['pc'], 'Differenza del preventivo 2026', lvsImpronta($c));

    $rate = DB::table('rate')->where('piano_rate_id', $piano->id)->orderBy('numero_rata')->get();
    $scadenzeBase = DB::table('rate')->where('piano_rate_id', $base->id)->where('stato', 'bozza')->orderBy('numero_rata')->pluck('data_scadenza')->map(fn ($d) => substr($d, 0, 10))->all();
    expect($piano->stato->value)->toBe('bozza')->and($piano->gestione_id)->toBe($base->gestione_id)->and($piano->esercizio_id)->toBe($base->esercizio_id)
        ->and($rate)->toHaveCount(9)
        ->and($rate->pluck('data_scadenza')->map(fn ($d) => substr($d, 0, 10))->all())->toBe($scadenzeBase)
        ->and((int) DB::table('rate_quote')->whereIn('rata_id', $rate->pluck('id'))->sum('importo'))->toBe(21560)
        // Le quote del piano di prima non si toccano.
        ->and(DB::table('rate')->where('piano_rate_id', $base->id)->count())->toBe(12);
});

it('il piano della differenza: le cifre per persona sommano al totale e seguono i millesimi, senza saldi', function () {
    $c = naCaso($this);
    lvsSali($c);
    $s = $c['s'];
    $piano = PianoDellaDifferenza::crea($s->c, $c['e26'], $c['pc'], 'Differenza', lvsImpronta($c));
    $perPersona = DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $piano->id)
        ->selectRaw('rate_quote.anagrafica_id as a, SUM(rate_quote.importo) as t')->groupBy('rate_quote.anagrafica_id')->pluck('t', 'a')->map(fn ($t) => (int) $t)->all();

    expect(array_sum($perPersona))->toBe(21560)->and($perPersona)->toHaveCount(3)
        // Rossi ha 400 millesimi di «Proprietà» e 200 di «Scale»: più di Bianchi e Galli (300 e 300) sulle tre voci in «Proprietà».
        ->and($perPersona[$s->persona('rossi')->id])->toBeGreaterThan($perPersona[$s->persona('bianchi')->id]);
});

it('il piano della differenza si crea dalla rotta e porta alla pagina del piano; un nome già preso si rifiuta', function () {
    $c = naCaso($this);
    lvsSali($c);
    $s = $c['s'];
    $url = route('admin.gestionale.esercizi.piani-conti.piano-della-differenza', [$s->c, $c['e26'], $c['pc']]);

    $finestra = PianoDellaDifferenza::anteprima($s->c, $c['e26'], $c['pc']);
    $mostrato = ['impronta' => $finestra['impronta'], 'piano_id' => $finestra['piano']['id']];

    $this->actingAs($s->admin)->post($url, ['nome' => 'Rate ordinarie 2026'] + $mostrato)->assertSessionHasErrors('nome');
    $r = $this->actingAs($s->admin)->post($url, ['nome' => 'Differenza del preventivo 2026'] + $mostrato)->assertSessionHasNoErrors();

    expect(PianoRate::where('nome', 'Differenza del preventivo 2026')->count())->toBe(1);
    $r->assertRedirect();
});

it('senza voci salite il piano della differenza non c\'è', function () {
    $c = naCaso($this);

    expect(PianoDellaDifferenza::calcola($c['e26'], $c['pc']))->toBeNull()
        ->and(PianoDellaDifferenza::riquadro($c['e26'], $c['pc']))->toBeNull();
});

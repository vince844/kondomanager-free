<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.3, tappa 4a: le quote che la chiusura ha portato nel 2027 non si emettono di nuovo, non si incassano e si dicono «riportate».
 * Caso C2: rata 4 di Bianchi (€ 300,00) con un acconto di € 100,00 e € 200,00 riportati. Caso C3: rata 4 mai emessa, saldo € 400,00.
 */

use App\Models\Gestionale\RataQuote;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/Beta52VoceEntrataScenari.php';
require_once __DIR__.'/Beta3_113StagioneScenario.php';
require_once __DIR__.'/../../Support/Gestionale/ChiusuraDiProva.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
});

/** C2: la rata 4 emessa, € 100,00 versati, € 200,00 riportati nel 2027. */
function breC2($test): array
{
    $s = bstCaso($test, ['stagione' => ['2026-01-01', '2026-12-31'], 'rate' => 4, 'prima_scadenza' => '2026-02-15', 'preventivo' => 240000]);
    $test->travelTo('2026-11-20 10:00:00');
    lcdEmetti($test, $s, [1, 2, 3, 4], '2026-11-20');
    foreach ([1, 2, 3] as $n) {
        lcdIncassa($test, $s, 'bianchi', [lcdQuota($s, 'bianchi', $n) => 30000], '2026-11-20');
    }
    lcdIncassa($test, $s, 'bianchi', [lcdQuota($s, 'bianchi', 4) => 10000], '2026-11-20');
    $chiusura = cdpChiusura($s['e26'], $s['e27']);
    $quota = cdpRiporta($chiusura, lcdQuota($s, 'bianchi', 4), 20000);
    $test->travelTo('2027-04-20 10:00:00');

    return $s + ['chiusura' => $chiusura, 'quota' => $quota];
}

it('la quota riportata dice il versato vero e il riportato, e si legge «riportata nel 2027»', function () {
    $s = breC2($this);
    $q = RataQuote::find($s['quota']->id);
    expect($q->versato())->toBe(10000)->and((int) $q->riportato)->toBe(20000)->and((int) $q->importo_pagato)->toBe(30000)
        ->and($q->riportata())->toBeTrue()
        ->and($q->fraseDelVersatoERiportato())->toBe('€ 100,00 pagati, € 200,00 riportati nel 2027');
});

it('l\'incasso su una rata riportata è rifiutato con la frase giusta e non registra nulla', function () {
    $s = breC2($this);
    $prima = DB::table('scritture_contabili')->where('tipo_movimento', 'incasso_rata')->count();
    $r = $this->actingAs($this->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), [
        'pagante_id' => $s['persone']['bianchi']->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2027-04-20', 'importo_totale' => '200.00', 'descrizione' => 'Bonifico',
        'eccedenza' => '0.00', 'dettaglio_pagamenti' => [['rata_id' => $s['quota']->id, 'importo' => '200.00']],
    ]);
    $r->assertSessionHasErrors();
    expect(implode(' ', session('errors')->getBag('default')->all()))->toContain('riportata nel 2027')
        ->and(DB::table('scritture_contabili')->where('tipo_movimento', 'incasso_rata')->count())->toBe($prima);
});

it('la rata riportata non si annulla e non si riemette', function () {
    $s = breC2($this);
    $rata = \App\Models\Gestionale\Rata::find($s['quota']->rata_id);
    $this->actingAs($this->user)->delete(route('admin.gestionale.piani-rate.annulla-emissione', [$s['c'], $s['piano'], $rata]));
    expect(session('message')['type'] ?? null)->toBe('error')->and(DB::table('rate')->where('id', $rata->id)->value('stato'))->toBe('emessa');
    expect(RataQuote::find($s['quota']->id)->riportata())->toBeTrue();
});

it('C3: una rata mai emessa con la quota riportata non si emette: la quota resta com\'è', function () {
    $s = bstCaso($this, ['stagione' => ['2026-01-01', '2026-12-31'], 'rate' => 4, 'prima_scadenza' => '2026-02-15', 'preventivo' => 240000]);
    $this->travelTo('2026-11-20 10:00:00');
    lcdEmetti($this, $s, [1, 2, 3], '2026-11-20');
    $chiusura = cdpChiusura($s['e26'], $s['e27']);
    $q = lcdQuota($s, 'bianchi', 4);
    DB::table('rate_quote')->where('id', $q)->update(['chiusura_id' => $chiusura->id, 'riportato' => 0]);
    $this->actingAs($this->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $s['piano']]), ['rate_ids' => [lcdRata($s, 4)], 'data_emissione' => '2026-11-20', 'invia_notifiche' => false]);
    // Nessuna scrittura di emissione per la quota riportata: il suo denaro è già nel saldo del 2027, chiederlo ancora sarebbe chiederlo due volte.
    expect(DB::table('rate_quote')->where('id', $q)->value('scrittura_contabile_id'))->toBeNull();
});

it('la pagina del piano: la rata riportata, e un credito riportato non è più un credito', function () {
    $s = breC2($this);
    $rataDi = fn (int $numero) => collect(app(App\Services\PianoRateQuoteService::class)->quotePerAnagrafica($s['quota']->rata->pianoRate->fresh())
        ->first(fn ($riga) => (int) $riga['anagrafica']['id'] === (int) $s['quota']->anagrafica_id)['rate'])->firstWhere('numero', $numero);
    expect($rataDi(4))->toMatchArray(['stato' => 'riportata', 'importo_pagato' => 10000, 'riportato' => 20000, 'residuo' => 0])
        ->and($rataDi(3)['stato'])->toBe('pagata')->and($rataDi(3))->not->toHaveKey('riportato');

    // Una rata a credito di € 50,00, portata nel 2027: qui non è più da usare.
    Illuminate\Support\Facades\DB::table('rate_quote')->where('id', $s['quota']->id)->update(['importo' => -5000, 'importo_pagato' => -5000, 'riportato' => -5000]);
    expect($rataDi(4))->toMatchArray(['stato' => 'riportata', 'importo_pagato' => 0, 'riportato' => -5000]);
});

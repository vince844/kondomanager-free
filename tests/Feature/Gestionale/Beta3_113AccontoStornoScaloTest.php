<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.3, tappa 5, lo storno dell'incasso di un acconto già scalato da una rata (decisione 1311) toglie anche lo scalo, nella stessa transazione, e la rata torna da pagare.
 */

use App\Services\Gestionale\AccontiDellePersone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/Beta3_113ChiusuraScenario.php';
require_once __DIR__.'/Beta52VoceEntrataScenari.php';
require_once __DIR__.'/Beta3_113StagioneScenario.php';
require_once __DIR__.'/../../Support/Gestionale/ChiusuraDiProva.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

/** Il caso: stagione 2026 di quattro rate a Rossi e Bianchi, oggi 20/04/2027, la gestione ordinaria senza piani. */
function acyCaso($test, array $rateEmesse = [1, 2, 3, 4]): array
{
    $s = bstCaso($test, ['stagione' => ['2026-01-01', '2026-12-31'], 'rate' => 4, 'prima_scadenza' => '2026-02-15', 'preventivo' => 240000]);
    $test->travelTo('2026-11-20 10:00:00');
    if ($rateEmesse !== []) {
        lcdEmetti($test, $s, $rateEmesse, '2026-11-20');
    }
    $test->travelTo('2027-04-20 10:00:00');

    return $s;
}

/** Il versamento dalla rotta della pagina, come lo manda «Registra l'acconto»: senza righe, con la gestione. */
function acyVersa($test, array $s, string $chi, string $importo, ?int $gestioneId = null, array $in = [])
{
    return $test->actingAs($test->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), $in + [
        'acconto' => true, 'pagante_id' => $s['persone'][$chi]->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2027-04-20', 'importo_totale' => $importo,
        'descrizione' => 'Bonifico', 'gestione_id' => $gestioneId ?? $s['ordinaria']->id, 'dettaglio_pagamenti' => [],
    ]);
}

/** Il caso dello scalo: l'acconto versato quando il piano è in bozza, poi il piano approvato e la prima rata emessa il 20/04/2027. */
function acyScalo($test, string $importo = '200.00'): array
{
    $s = acyCaso($test, []);
    DB::table('piani_rate')->where('id', $s['piano']->id)->update(['stato' => 'bozza']);
    acyVersa($test, $s, 'bianchi', $importo, $s['g']->id)->assertSessionHasNoErrors();
    DB::table('piani_rate')->where('id', $s['piano']->id)->update(['stato' => 'approvato']);

    return $s;
}

function acyEmetti($test, array $s, array $numeri, array $scala = []): void
{
    $test->actingAs($test->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $s['piano']]), [
        'rate_ids' => array_map(fn ($n) => lcdRata($s, $n), $numeri), 'data_emissione' => '2027-04-20', 'invia_notifiche' => false,
    ] + ($scala === [] ? [] : ['acconti_da_scalare' => $scala]))->assertSessionHasNoErrors()->assertRedirect();
}

/** Il netto del conto degli anticipi di una persona, AVERE meno DARE. */
function acyNetto2101(array $s, string $chi): int
{
    return app(AccontiDellePersone::class)->nettoDi((int) $s['c']->id, $s['persone'][$chi]->id, (int) $s['g']->id);
}

it('lo storno dell\'incasso di un acconto già scalato toglie anche lo scalo: la rata torna da pagare e il 2101 non va sotto zero', function () {
    $s = acyScalo($this);
    $accontoId = (int) DB::table('scritture_contabili')->where('tipo_movimento', 'incasso_rata')->max('id');
    acyEmetti($this, $s, [1], [$s['persone']['bianchi']->id]);
    $quota = lcdQuota($s, 'bianchi', 1);
    expect((int) DB::table('rate_quote')->where('id', $quota)->value('importo_pagato'))->toBe(20000);

    $this->actingAs($this->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.storno', [$s['c'], $accontoId]), stornoVersamentoTornato())
        ->assertSessionHasNoErrors();
    expect(session('message')['message'])->toContain('lo scalo è tolto')->toContain('la rata 1 del 20/04/2027')->toContain('€ 200,00');

    $q = DB::table('rate_quote')->where('id', $quota)->first();
    expect((int) $q->importo_pagato)->toBe(0)->and($q->stato)->toBe('da_pagare')
        ->and(acyNetto2101($s, 'bianchi'))->toBe(0)
        ->and(DB::table('scritture_contabili')->where('tipo_movimento', 'storno_credito')->whereNull('deleted_at')->count())->toBe(0)
        ->and(DB::table('quota_scrittura')->where('rate_quota_id', $quota)->count())->toBe(0);
});

it('lo storno dell\'acconto di Bianchi non tocca lo scalo di un\'altra persona sulla stessa rata', function () {
    $s = acyScalo($this);
    $accontoBianchi = (int) DB::table('scritture_contabili')->where('tipo_movimento', 'incasso_rata')->max('id');
    DB::table('piani_rate')->where('id', $s['piano']->id)->update(['stato' => 'bozza']);
    acyVersa($this, $s, 'rossi', '100.00', $s['g']->id)->assertSessionHasNoErrors();
    DB::table('piani_rate')->where('id', $s['piano']->id)->update(['stato' => 'approvato']);
    acyEmetti($this, $s, [1], [$s['persone']['bianchi']->id, $s['persone']['rossi']->id]);
    expect((int) DB::table('rate_quote')->where('id', lcdQuota($s, 'rossi', 1))->value('importo_pagato'))->toBe(10000);

    $this->actingAs($this->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.storno', [$s['c'], $accontoBianchi]), stornoVersamentoTornato())->assertSessionHasNoErrors();

    expect((int) DB::table('rate_quote')->where('id', lcdQuota($s, 'bianchi', 1))->value('importo_pagato'))->toBe(0)
        ->and((int) DB::table('rate_quote')->where('id', lcdQuota($s, 'rossi', 1))->value('importo_pagato'))->toBe(10000)
        ->and(acyNetto2101($s, 'rossi'))->toBe(0)->and(acyNetto2101($s, 'bianchi'))->toBe(0);
});

it('lo storno di un acconto non ancora scalato passa come prima, con la frase di sempre', function () {
    $s = acyScalo($this);
    $accontoId = (int) DB::table('scritture_contabili')->where('tipo_movimento', 'incasso_rata')->max('id');
    $this->actingAs($this->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.storno', [$s['c'], $accontoId]), stornoVersamentoTornato())->assertSessionHasNoErrors();
    expect(session('message')['message'])->toBe('Storno completato e scadenziario utenti aggiornato.')->and(acyNetto2101($s, 'bianchi'))->toBe(0);
});

/** L'anteprima della conferma dello storno, in JSON: la parte «scalo». */
function acyAnteprima($test, array $s, int $incassoId): array
{
    return $test->actingAs($test->user)->getJson(route('admin.gestionale.movimenti-rate.storno.anteprima', [$s['c'], $incassoId]))->assertOk()->json('scalo');
}

it('l\'anteprima dello storno di un acconto già scalato dice la rata, la data e la cifra, e non scrive niente', function () {
    $s = acyScalo($this);
    $accontoId = (int) DB::table('scritture_contabili')->where('tipo_movimento', 'incasso_rata')->max('id');
    acyEmetti($this, $s, [1], [$s['persone']['bianchi']->id]);
    $quota = lcdQuota($s, 'bianchi', 1);
    $prima = [DB::table('righe_scritture')->count(), DB::table('quota_scrittura')->count(), (int) DB::table('rate_quote')->where('id', $quota)->value('importo_pagato')];

    $scalo = acyAnteprima($this, $s, $accontoId);

    expect($scalo['blocca'])->toBeFalse()
        ->and($scalo['frase'])->toBe('L\'acconto di ' . $s['persone']['bianchi']->nome . ' è già scalato dalla rata 1 del 20/04/2027: con lo storno lo scalo si toglie e la rata torna da pagare per € 200,00.')
        ->and([DB::table('righe_scritture')->count(), DB::table('quota_scrittura')->count(), (int) DB::table('rate_quote')->where('id', $quota)->value('importo_pagato')])->toBe($prima);

    // Lo storno poi dice la stessa rata e la stessa cifra.
    $this->actingAs($this->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.storno', [$s['c'], $accontoId]), stornoVersamentoTornato())->assertSessionHasNoErrors();
    expect(session('message')['message'])->toContain('la rata 1 del 20/04/2027')->toContain('€ 200,00');
});

it('l\'anteprima dello storno di un acconto non ancora scalato non dice niente', function () {
    $s = acyScalo($this);
    $accontoId = (int) DB::table('scritture_contabili')->where('tipo_movimento', 'incasso_rata')->max('id');

    expect(acyAnteprima($this, $s, $accontoId))->toBe(['frase' => null, 'blocca' => false]);
});

it('l\'anteprima dice quanto si toglie dallo scalo: un acconto più grande dello scalato, lo storno lascia il conto sotto zero della sola parte scalata', function () {
    $s = acyScalo($this, '500.00');
    $accontoId = (int) DB::table('scritture_contabili')->where('tipo_movimento', 'incasso_rata')->max('id');
    acyEmetti($this, $s, [1], [$s['persone']['bianchi']->id]);
    $scalato = (int) DB::table('rate_quote')->where('id', lcdQuota($s, 'bianchi', 1))->value('importo_pagato');

    $frase = acyAnteprima($this, $s, $accontoId)['frase'];
    expect($frase)->toContain('rata 1 del 20/04/2027')->toContain(\App\Helpers\MoneyHelper::format($scalato));

    $this->actingAs($this->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.storno', [$s['c'], $accontoId]), stornoVersamentoTornato())->assertSessionHasNoErrors();
    expect(session('message')['message'])->toContain(\App\Helpers\MoneyHelper::format($scalato))
        ->and((int) DB::table('rate_quote')->where('id', lcdQuota($s, 'bianchi', 1))->value('importo_pagato'))->toBe(0);
});

it('se la quota dello scalo è stata portata da una chiusura, l\'anteprima lo dice e lo storno si rifiuta con la stessa frase', function () {
    $s = acyScalo($this);
    $accontoId = (int) DB::table('scritture_contabili')->where('tipo_movimento', 'incasso_rata')->max('id');
    acyEmetti($this, $s, [1], [$s['persone']['bianchi']->id]);
    $quota = lcdQuota($s, 'bianchi', 1);
    $nuovo = \App\Models\Esercizio::where('condominio_id', $s['c']->id)->whereDate('data_inizio', '2027-01-01')->firstOrFail();
    cdpRiporta(cdpChiusura($s['e26'], $nuovo), $quota);

    $scalo = acyAnteprima($this, $s, $accontoId);
    expect($scalo['blocca'])->toBeTrue()
        ->and($scalo['frase'])->toBe('L\'acconto è già scalato dalla rata 1 del 20/04/2027, e la chiusura dell\'esercizio l\'ha portata nel nuovo: per stornare l\'acconto si annulla prima l\'approvazione dell\'esercizio.');

    $righe = DB::table('righe_scritture')->count();
    $pagato = (int) DB::table('rate_quote')->where('id', $quota)->value('importo_pagato');
    $this->actingAs($this->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.storno', [$s['c'], $accontoId]), stornoVersamentoTornato());
    expect(session('message')['message'] ?? session('error') ?? json_encode(session()->all()))->toContain($scalo['frase'])
        ->and(DB::table('righe_scritture')->count())->toBe($righe)
        ->and((int) DB::table('rate_quote')->where('id', $quota)->value('importo_pagato'))->toBe($pagato);
});

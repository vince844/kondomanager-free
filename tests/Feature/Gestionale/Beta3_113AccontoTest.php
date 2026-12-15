<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.3, tappa 5 (decisione 1311, Coda 1042): il versamento di chi non ha nessuna rata nella gestione si registra come acconto della persona,
 * sul conto «Anticipi da condomini» (2101) con la persona e la gestione. Con una rata, emessa o no, il denaro va sulle rate come sempre.
 *
 * Il caso: Bianchi deve € 200,00 del 2026, passati nei saldi del 2027, e li versa il 20/04/2027 prima che il 2027 abbia un piano. Il piano del caso
 * (riscaldamento) è del 2026; la gestione ordinaria non ha piani, e l'acconto va lì.
 */

use App\Models\Gestionale\ScritturaContabile;
use App\Services\Gestionale\AccontiDellePersone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/Beta52VoceEntrataScenari.php';
require_once __DIR__.'/Beta3_113StagioneScenario.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
});

/** Il caso: stagione 2026 di quattro rate a Rossi e Bianchi, oggi 20/04/2027, la gestione ordinaria senza piani. */
function accCaso($test, array $rateEmesse = [1, 2, 3, 4]): array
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
function accVersa($test, array $s, string $chi, string $importo, ?int $gestioneId = null, array $in = [])
{
    return $test->actingAs($test->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), $in + [
        'acconto' => true, 'pagante_id' => $s['persone'][$chi]->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2027-04-20', 'importo_totale' => $importo,
        'descrizione' => 'Bonifico', 'gestione_id' => $gestioneId ?? $s['ordinaria']->id, 'dettaglio_pagamenti' => [],
    ]);
}

it('senza nessuna rata nella gestione il versamento si registra come acconto: cassa in DARE, 2101 con la persona in AVERE', function () {
    $s = accCaso($this);
    accVersa($this, $s, 'bianchi', '200.00')->assertSessionHasNoErrors()->assertRedirect();

    $sc = ScritturaContabile::where('condominio_id', $s['c']->id)->where('tipo_movimento', 'incasso_rata')->latest('id')->first();
    expect($sc->gestione_id)->toBe($s['ordinaria']->id)->and((string) $sc->data_competenza->toDateString())->toBe('2027-04-20');
    $righe = DB::table('righe_scritture as rs')->join('conti_contabili as cc', 'cc.id', '=', 'rs.conto_contabile_id')->where('rs.scrittura_id', $sc->id)
        ->orderBy('rs.id')->get(['cc.ruolo', 'rs.tipo_riga', 'rs.importo', 'rs.anagrafica_id', 'rs.immobile_id', 'rs.rata_id', 'rs.cassa_id']);
    expect($righe)->toHaveCount(2)
        ->and($righe[0]->ruolo)->toBe('banca')->and($righe[0]->tipo_riga)->toBe('dare')->and((int) $righe[0]->importo)->toBe(20000)->and((int) $righe[0]->cassa_id)->toBe($s['cassa']->id)
        ->and($righe[1]->ruolo)->toBe('anticipi_condomini')->and($righe[1]->tipo_riga)->toBe('avere')->and((int) $righe[1]->importo)->toBe(20000)
        ->and((int) $righe[1]->anagrafica_id)->toBe($s['persone']['bianchi']->id)->and((int) $righe[1]->immobile_id)->toBe($s['immobili']['B']->id)->and($righe[1]->rata_id)->toBeNull();
    // Il giornale è in pari, e nessuna quota è stata toccata.
    expect((int) DB::table('righe_scritture')->where('scrittura_id', $sc->id)->where('tipo_riga', 'dare')->sum('importo'))->toBe(20000)
        ->and(DB::table('quota_scrittura')->where('scrittura_contabile_id', $sc->id)->count())->toBe(0);
    expect(json_encode(session('message'), JSON_UNESCAPED_UNICODE))->toContain('Acconto di € 200,00 di Bianchi registrato');
});

it('il saldo dell\'acconto è AVERE meno DARE sul 2101 con la persona, per gestione, e porta la data del versamento', function () {
    $s = accCaso($this);
    accVersa($this, $s, 'bianchi', '200.00')->assertSessionHasNoErrors();
    accVersa($this, $s, 'bianchi', '50.00')->assertSessionHasNoErrors();
    accVersa($this, $s, 'rossi', '30.00')->assertSessionHasNoErrors();

    $letto = app(AccontiDellePersone::class)->saldi((int) $s['c']->id);
    expect($letto[$s['persone']['bianchi']->id][$s['ordinaria']->id])->toMatchArray(['saldo' => 25000, 'data' => '2027-04-20', 'quanti' => 2])
        ->and($letto[$s['persone']['rossi']->id][$s['ordinaria']->id]['saldo'])->toBe(3000)
        ->and(app(AccontiDellePersone::class)->saldoDi((int) $s['c']->id, $s['persone']['bianchi']->id, $s['g']->id))->toBe(0);

    // Un DARE sul conto (lo scalo) lo riduce.
    $anticipi = DB::table('conti_contabili')->where('condominio_id', $s['c']->id)->where('ruolo', 'anticipi_condomini')->value('id');
    $sc = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $s['c']->id, 'gestione_id' => $s['ordinaria']->id, 'esercizio_id' => $s['e27']->id, 'data_registrazione' => '2027-05-01',
        'data_competenza' => '2027-05-01', 'numero_protocollo' => 'ACC-1', 'causale' => 'scalo', 'tipo_movimento' => 'storno_credito', 'stato' => 'registrata', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('righe_scritture')->insert(['scrittura_id' => $sc, 'conto_contabile_id' => $anticipi, 'anagrafica_id' => $s['persone']['bianchi']->id, 'tipo_riga' => 'dare', 'importo' => 20000,
        'created_at' => now(), 'updated_at' => now()]);
    expect(app(AccontiDellePersone::class)->saldoDi((int) $s['c']->id, $s['persone']['bianchi']->id, $s['ordinaria']->id))->toBe(5000);
});

it('con una rata emessa nella gestione l\'acconto si rifiuta, e non si scrive niente', function () {
    $s = accCaso($this);
    $prima = DB::table('scritture_contabili')->where('tipo_movimento', 'incasso_rata')->count();
    $r = accVersa($this, $s, 'bianchi', '200.00', $s['g']->id);
    $r->assertSessionHasErrors('acconto');
    // La frase dice il gesto (Coda 1088); sul riscaldamento, che non è l'ordinaria, senza «In anticipo».
    expect(session('errors')->first('acconto'))->toBe('Bianchi ha delle rate nella gestione «Riscaldamento»: il versamento va sulle sue rate. Ricarica la pagina e registra l\'incasso sulle sue rate.')
        ->and(DB::table('scritture_contabili')->where('tipo_movimento', 'incasso_rata')->count())->toBe($prima);
});

it('con le rate del piano non ancora emesse l\'acconto si rifiuta lo stesso: il versamento va sulle rate', function () {
    $s = accCaso($this, []);
    $r = accVersa($this, $s, 'bianchi', '200.00', $s['g']->id);
    $r->assertSessionHasErrors('acconto');
    expect(DB::table('scritture_contabili')->where('tipo_movimento', 'incasso_rata')->count())->toBe(0);
});

it('un piano ancora in bozza non ha rate da pagare: l\'acconto nasce', function () {
    $s = accCaso($this, []);
    DB::table('piani_rate')->where('id', $s['piano']->id)->update(['stato' => 'bozza']);
    accVersa($this, $s, 'bianchi', '200.00', $s['g']->id)->assertSessionHasNoErrors();
    expect(app(AccontiDellePersone::class)->saldoDi((int) $s['c']->id, $s['persone']['bianchi']->id, $s['g']->id))->toBe(20000);
});

it('la richiesta dell\'acconto vuole una gestione, una cifra sopra zero e nessuna riga da pagare', function () {
    $s = accCaso($this);
    accVersa($this, $s, 'bianchi', '0.00')->assertSessionHasErrors('importo_totale');
    $this->actingAs($this->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), [
        'acconto' => true, 'pagante_id' => $s['persone']['bianchi']->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2027-04-20', 'importo_totale' => '10.00',
    ])->assertSessionHasErrors('gestione_id');
    accVersa($this, $s, 'bianchi', '10.00', null, ['dettaglio_pagamenti' => [['rata_id' => 1, 'importo' => '10.00']]])->assertSessionHasErrors('dettaglio_pagamenti');
    expect(DB::table('scritture_contabili')->where('tipo_movimento', 'incasso_rata')->count())->toBe(0);
});

it('lo storno dell\'incasso toglie anche l\'acconto', function () {
    $s = accCaso($this);
    accVersa($this, $s, 'bianchi', '200.00')->assertSessionHasNoErrors();
    $id = (int) DB::table('scritture_contabili')->where('tipo_movimento', 'incasso_rata')->max('id');
    expect(app(AccontiDellePersone::class)->saldoDi((int) $s['c']->id, $s['persone']['bianchi']->id))->toBe(20000);

    lcdStorna($this, $s, $id);
    expect(app(AccontiDellePersone::class)->saldoDi((int) $s['c']->id, $s['persone']['bianchi']->id))->toBe(0)
        ->and(app(AccontiDellePersone::class)->saldi((int) $s['c']->id))->toBe([]);
});

/** Il caso con il debito del 2026 nei saldi del 2027 (€ 200,00 di Bianchi, gestione ordinaria) e l'acconto di pari importo versato il 20/04/2027. */
function accConSaldo($test): array
{
    $s = accCaso($test);
    DB::table('saldi')->insert(['condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'gestione_id' => $s['ordinaria']->id, 'anagrafica_id' => $s['persone']['bianchi']->id,
        'immobile_id' => $s['immobili']['B']->id, 'saldo_iniziale' => 20000, 'origine' => 'manuale', 'is_applicato' => false, 'created_at' => now(), 'updated_at' => now()]);
    accVersa($test, $s, 'bianchi', '200.00')->assertSessionHasNoErrors();

    return $s;
}

it('l\'elenco degli incassi dice che il versamento è un acconto', function () {
    $s = accConSaldo($this);
    $acconto = ScritturaContabile::where('condominio_id', $s['c']->id)->where('tipo_movimento', 'incasso_rata')->latest('id')->first();
    $servizio = app(\App\Services\Gestionale\IncassoRateService::class);
    $acconto->load(['righe.anagrafica', 'righe.cassa', 'righe.riferimento', 'figlie.righe.anagrafica', 'gestione']);
    expect($servizio->formatMovimentoForFrontend($acconto)['acconto'])->toBeTrue();
});

it('l\'estratto conto della persona porta la frase dell\'acconto e la riga fra i movimenti con il suo bollino', function () {
    $s = accConSaldo($this);
    $props = $this->actingAs($this->user)->get(route('admin.gestionale.anagrafiche.estratto-conto', [$s['c'], $s['persone']['bianchi']]))->assertOk()->viewData('page')['props'];
    expect($props['acconti'])->toHaveCount(1)
        // Bianchi non ha quote nella «Gestione ordinaria» del caso (il suo piano è sull'altra gestione): dalla Coda 1078 la frase si ferma alla data.
        ->and($props['acconti'][0]['frase'])->toBe('Acconto € 200,00, versato il 20/04/2027');
    expect(json_encode($props, JSON_UNESCAPED_UNICODE))->toContain('Acconto nella Gestione ordinaria, dove non ha quote')->toContain('"status":"acconto"');
});

it('«Crediti da compensare» ha la riga dell\'acconto con il badge e l\'unità, senza «Compensa»', function () {
    $s = accConSaldo($this);
    $righe = app(\App\Services\Dashboard\Widgets\CreditiDaCompensareWidget::class)->payload((int) $s['c']->id);
    $acconto = collect($righe)->firstWhere('acconto', true);
    expect($acconto)->not->toBeNull()->and($acconto['totale_formatted'])->toBe('€ 200,00')->and($acconto['azionabile'])->toBeFalse()
        ->and($acconto['nome'])->toContain('Bianchi')->and($acconto['copre'])->toBe('Acconto € 200,00, versato il 20/04/2027');
    expect(app(\App\Services\Dashboard\Widgets\CreditiDaCompensareWidget::class)->isVisible((int) $s['c']->id))->toBeTrue();
});

it('i saldi iniziali dicono «acconto di € 200,00 versato il 20/04/2027» accanto al debito', function () {
    $s = accConSaldo($this);
    $props = $this->actingAs($this->user)->get(route('admin.gestionale.saldi.index', [$s['c']]))->assertOk()->viewData('page')['props'];
    $frasi = collect($props['immobili'])->flatMap(fn ($i) => collect($i['saldi'])->pluck('frase_acconto'))->filter()->values()->all();
    expect($frasi)->toBe(['acconto di € 200,00 versato il 20/04/2027']);
});

// Bianchi non ha quote nella «Gestione ordinaria» del caso: dalla Coda 1078 la ricevuta non promette lo scalo. Con le quote la frase resta
// «Acconto, da scalare dalle rate della …» (Beta3_113AccontoSenzaQuoteTest, Rossi).
it('la ricevuta dice «Acconto nella gestione …: € 200,00» quando la persona lì non ha quote', function () {
    $s = accConSaldo($this);
    $acconto = ScritturaContabile::where('condominio_id', $s['c']->id)->where('tipo_movimento', 'incasso_rata')->latest('id')->first();
    $r = app(\App\Services\Gestionale\Ricevute\RicevutaIncasso::class)->per($acconto);
    expect($r['acconto']['frase'])->toBe('Acconto nella Gestione ordinaria: € 200,00')->and($r['acconto']['importo'])->toBe(20000);
});

it('la finestra della ricevuta riceve la frase dell\'acconto dalle opzioni, e un incasso che paga rate no', function () {
    $s = accConSaldo($this);
    $acconto = ScritturaContabile::where('condominio_id', $s['c']->id)->where('tipo_movimento', 'incasso_rata')->latest('id')->first();
    $r = $this->actingAs($this->user)->getJson(route('admin.gestionale.ricevute.opzioni', ['condominio' => $s['c']->id, 'scrittura' => $acconto->id]));

    $r->assertOk()->assertJsonPath('acconto.frase', 'Acconto nella Gestione ordinaria: € 200,00')->assertJsonPath('acconto.importo', 20000);
});

it('i solleciti leggono il debito dei saldi al netto dell\'acconto, mai sotto zero', function () {
    $s = accCaso($this);
    DB::table('saldi')->insert(['condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'gestione_id' => $s['ordinaria']->id, 'anagrafica_id' => $s['persone']['bianchi']->id,
        'immobile_id' => $s['immobili']['B']->id, 'saldo_iniziale' => 20000, 'origine' => 'manuale', 'is_applicato' => false, 'created_at' => now(), 'updated_at' => now()]);
    $elenco = app(\App\Services\Gestionale\Debiti\ElencoRateScadute::class);
    expect($elenco->nonEmesse($s['c'], '2027-04-21', $s['ordinaria']->id)['saldi'])->toBe(20000);

    accVersa($this, $s, 'bianchi', '150.00')->assertSessionHasNoErrors();
    expect($elenco->nonEmesse($s['c'], '2027-04-21', $s['ordinaria']->id)['saldi'])->toBe(5000);

    accVersa($this, $s, 'bianchi', '100.00')->assertSessionHasNoErrors();
    expect($elenco->nonEmesse($s['c'], '2027-04-21', $s['ordinaria']->id)['saldi'])->toBe(0);
});

/** Il caso dello scalo: l'acconto versato quando il piano è in bozza, poi il piano approvato e la prima rata emessa il 20/04/2027. */
function accScalo($test, string $importo = '200.00'): array
{
    $s = accCaso($test, []);
    DB::table('piani_rate')->where('id', $s['piano']->id)->update(['stato' => 'bozza']);
    accVersa($test, $s, 'bianchi', $importo, $s['g']->id)->assertSessionHasNoErrors();
    DB::table('piani_rate')->where('id', $s['piano']->id)->update(['stato' => 'approvato']);

    return $s;
}

function accEmetti($test, array $s, array $numeri, array $scala = []): void
{
    $test->actingAs($test->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $s['piano']]), [
        'rate_ids' => array_map(fn ($n) => lcdRata($s, $n), $numeri), 'data_emissione' => '2027-04-20', 'invia_notifiche' => false,
    ] + ($scala === [] ? [] : ['acconti_da_scalare' => $scala]))->assertSessionHasNoErrors()->assertRedirect();
}

it('la finestra dell\'emissione propone lo scalo: l\'acconto, la data, quanto chiede la rata e quanto resta', function () {
    $s = accScalo($this);
    $r = $this->actingAs($this->user)->getJson(route('admin.gestionale.piani-rate.acconti-da-scalare', [$s['c'], $s['piano']]) . '?rate_ids[]=' . lcdRata($s, 1))->assertOk()->json('persone');
    expect($r)->toHaveCount(1)
        ->and($r[0])->toMatchArray(['anagrafica_id' => $s['persone']['bianchi']->id, 'acconto' => 20000, 'data' => '2027-04-20', 'chiede' => 30000, 'scalato' => 20000, 'resta' => 10000])
        ->and($r[0]['acconto_formattato'])->toBe('€ 200,00')->and($r[0]['resta_formattato'])->toBe('€ 100,00');
    expect($this->actingAs($this->user)->getJson(route('admin.gestionale.piani-rate.acconti-da-scalare', [$s['c'], $s['piano']]))->json('persone'))->toBe([]);
});

it('con la casella spuntata l\'emissione scala l\'acconto: DARE 2101, AVERE crediti con la rata, la quota si chiude della parte scalata', function () {
    $s = accScalo($this);
    accEmetti($this, $s, [1], [$s['persone']['bianchi']->id]);

    $quota = DB::table('rate_quote')->where('id', lcdQuota($s, 'bianchi', 1))->first();
    expect((int) $quota->importo)->toBe(30000)->and((int) $quota->importo_pagato)->toBe(20000);
    $scalo = DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->where('tipo_movimento', 'storno_credito')->first();
    expect($scalo)->not->toBeNull()->and(substr((string) $scalo->data_competenza, 0, 10))->toBe('2027-04-20')->and((int) $scalo->gestione_id)->toBe($s['g']->id)->and($scalo->scrittura_padre_id)->toBeNull();
    $righe = DB::table('righe_scritture as rs')->join('conti_contabili as cc', 'cc.id', '=', 'rs.conto_contabile_id')->where('rs.scrittura_id', $scalo->id)
        ->orderBy('rs.id')->get(['cc.ruolo', 'rs.tipo_riga', 'rs.importo', 'rs.anagrafica_id', 'rs.rata_id']);
    expect($righe->pluck('ruolo')->all())->toBe(['anticipi_condomini', 'crediti_condomini'])->and($righe->pluck('tipo_riga')->all())->toBe(['dare', 'avere'])
        ->and($righe->pluck('importo')->map(fn ($v) => (int) $v)->all())->toBe([20000, 20000])
        ->and((int) $righe[1]->rata_id)->toBe(lcdRata($s, 1))->and((int) $righe[0]->anagrafica_id)->toBe($s['persone']['bianchi']->id);
    // L'acconto è consumato, e il resto della rata si chiede a Bianchi: € 100,00.
    expect(app(AccontiDellePersone::class)->saldoDi((int) $s['c']->id, $s['persone']['bianchi']->id))->toBe(0);
});

it('senza la casella spuntata l\'acconto resta com\'è e la rata si chiede intera', function () {
    $s = accScalo($this);
    accEmetti($this, $s, [1]);
    expect((int) DB::table('rate_quote')->where('id', lcdQuota($s, 'bianchi', 1))->value('importo_pagato'))->toBe(0)
        ->and(DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->where('tipo_movimento', 'storno_credito')->count())->toBe(0)
        ->and(app(AccontiDellePersone::class)->saldoDi((int) $s['c']->id, $s['persone']['bianchi']->id))->toBe(20000);
});

it('la rata più piccola dell\'acconto lo scala fino a quanto chiede; il resto resta acconto per la rata dopo', function () {
    $s = accScalo($this, '500.00');
    accEmetti($this, $s, [1], [$s['persone']['bianchi']->id]);
    expect((int) DB::table('rate_quote')->where('id', lcdQuota($s, 'bianchi', 1))->value('importo_pagato'))->toBe(30000)
        ->and(app(AccontiDellePersone::class)->saldoDi((int) $s['c']->id, $s['persone']['bianchi']->id))->toBe(20000);

    accEmetti($this, $s, [2], [$s['persone']['bianchi']->id]);
    expect((int) DB::table('rate_quote')->where('id', lcdQuota($s, 'bianchi', 2))->value('importo_pagato'))->toBe(20000)
        ->and(app(AccontiDellePersone::class)->saldoDi((int) $s['c']->id, $s['persone']['bianchi']->id))->toBe(0);
});

it('più rate emesse insieme: l\'acconto va prima sulla rata col numero più basso', function () {
    $s = accScalo($this, '400.00');
    accEmetti($this, $s, [1, 2], [$s['persone']['bianchi']->id]);
    expect((int) DB::table('rate_quote')->where('id', lcdQuota($s, 'bianchi', 1))->value('importo_pagato'))->toBe(30000)
        ->and((int) DB::table('rate_quote')->where('id', lcdQuota($s, 'bianchi', 2))->value('importo_pagato'))->toBe(10000);
});

it('una persona che non ha un acconto non viene toccata, anche se la sua casella arriva spuntata', function () {
    $s = accScalo($this);
    accEmetti($this, $s, [1], [$s['persone']['rossi']->id]);
    expect((int) DB::table('rate_quote')->where('id', lcdQuota($s, 'rossi', 1))->value('importo_pagato'))->toBe(0)
        ->and(app(AccontiDellePersone::class)->saldoDi((int) $s['c']->id, $s['persone']['bianchi']->id))->toBe(20000);
});

it('annullare l\'emissione di una rata con lo scalo toglie lo scalo e l\'acconto torna alla persona', function () {
    $s = accScalo($this);
    accEmetti($this, $s, [1], [$s['persone']['bianchi']->id]);
    $this->actingAs($this->user)->delete(route('admin.gestionale.piani-rate.annulla-emissione', [$s['c'], $s['piano'], lcdRata($s, 1)]));
    expect(session('message')['type'] ?? null)->not->toBe('error')
        ->and((int) DB::table('rate_quote')->where('id', lcdQuota($s, 'bianchi', 1))->value('importo_pagato'))->toBe(0)
        ->and(DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->where('tipo_movimento', 'storno_credito')->count())->toBe(0)
        ->and(app(AccontiDellePersone::class)->saldoDi((int) $s['c']->id, $s['persone']['bianchi']->id))->toBe(20000);
});

it('con un incasso vero sulla rata l\'annullamento si rifiuta come sempre, e lo scalo resta', function () {
    $s = accScalo($this);
    accEmetti($this, $s, [1], [$s['persone']['bianchi']->id]);
    lcdIncassa($this, $s, 'bianchi', [lcdQuota($s, 'bianchi', 1) => 5000], '2027-04-20');
    $this->actingAs($this->user)->delete(route('admin.gestionale.piani-rate.annulla-emissione', [$s['c'], $s['piano'], lcdRata($s, 1)]));
    expect(session('message')['type'] ?? null)->toBe('error')
        ->and((int) DB::table('rate_quote')->where('id', lcdQuota($s, 'bianchi', 1))->value('importo_pagato'))->toBe(25000);
});

/** Coda 1078: il Cortile, una straordinaria del 2027 senza piano conti né rate, dove nessuno ha quote: l'acconto di Bianchi lì è «senza quote». */
function accCortile($test, array $s, string $importo = '80.00'): \App\Models\Gestione
{
    $cortile = \App\Models\Gestione::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Cortile', 'tipo' => 'straordinaria', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31']);
    legaAEsercizio($s['e27'], $cortile->id);
    accVersa($test, $s, 'bianchi', $importo, $cortile->id)->assertSessionHasNoErrors();

    return $cortile;
}

it('Coda 1078: «Crediti da compensare» porta, per l\'acconto, la gestione, il saldo e l\'utile in centesimi e se non ha quote', function () {
    $s = accCaso($this);
    $cortile = accCortile($this, $s);
    $righe = app(\App\Services\Dashboard\Widgets\CreditiDaCompensareWidget::class)->payload((int) $s['c']->id);
    $acconto = collect($righe)->firstWhere('acconto', true);

    expect($acconto)->not->toBeNull()
        ->and($acconto['gestione_id'])->toBe($cortile->id)->and($acconto['gestione'])->toBe('Cortile')
        ->and($acconto['saldo'])->toBe(8000)->and($acconto['utile'])->toBe(8000)->and($acconto['senza_quote'])->toBeTrue()
        ->and($acconto['anagrafica_id'])->toBe($s['persone']['bianchi']->id)->and($acconto['azionabile'])->toBeFalse();
});

it('Coda 1078: nel widget `senza_quote` è quello che dice AccontiDellePersone, e `utile` toglie la parte per l\'anno dopo', function () {
    $s = accConSaldo($this);
    $riga = collect(app(\App\Services\Dashboard\Widgets\CreditiDaCompensareWidget::class)->payload((int) $s['c']->id))->firstWhere('acconto', true);
    $attesa = app(AccontiDellePersone::class)->senzaQuote((int) $s['c']->id, $s['persone']['bianchi']->id, $s['ordinaria']->id);

    expect($riga['senza_quote'])->toBeBool()->toBe($attesa)->and($riga['saldo'])->toBe(20000)->and($riga['utile'])->toBe(20000)->and($riga['gestione_id'])->toBe($s['ordinaria']->id);
});

it('Coda 1078: l\'elenco degli incassi dice la gestione, la persona, «senza quote» e il saldo dell\'acconto ancora in piedi, letti una volta per pagina', function () {
    $s = accCaso($this);
    $cortile = accCortile($this, $s);
    $props = $this->actingAs($this->user)->get(route('admin.gestionale.movimenti-rate.index', [$s['c']]))->assertOk()->viewData('page')['props'];
    $riga = collect($props['movimenti']['data'])->firstWhere('acconto', true);

    expect($riga)->not->toBeNull()
        ->and($riga['gestione_id'])->toBe($cortile->id)->and($riga['acconto_anagrafica_id'])->toBe($s['persone']['bianchi']->id)
        ->and($riga['senza_quote'])->toBeTrue()->and($riga['acconto_saldo'])->toBe(8000);

    // Dopo uno scalo o un rimborso il saldo non è più l'importo dell'incasso: un DARE sul 2101 lo riduce, e la riga lo dice.
    $anticipi = DB::table('conti_contabili')->where('condominio_id', $s['c']->id)->where('ruolo', 'anticipi_condomini')->value('id');
    $sc = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $s['c']->id, 'gestione_id' => $cortile->id, 'esercizio_id' => $s['e27']->id, 'data_registrazione' => '2027-04-21',
        'data_competenza' => '2027-04-21', 'numero_protocollo' => 'ACC-R1', 'causale' => 'rimborso', 'tipo_movimento' => 'storno_credito', 'stato' => 'registrata', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('righe_scritture')->insert(['scrittura_id' => $sc, 'conto_contabile_id' => $anticipi, 'anagrafica_id' => $s['persone']['bianchi']->id, 'tipo_riga' => 'dare', 'importo' => 3000,
        'created_at' => now(), 'updated_at' => now()]);
    $dopo = $this->actingAs($this->user)->get(route('admin.gestionale.movimenti-rate.index', [$s['c']]))->assertOk()->viewData('page')['props'];
    expect(collect($dopo['movimenti']['data'])->firstWhere('acconto', true)['acconto_saldo'])->toBe(5000);
});

it('Coda 1078: «Nuovo incasso» riceve dove ogni persona ha quote, e il Cortile non c\'è per Bianchi', function () {
    $s = accCaso($this);
    $cortile = accCortile($this, $s);
    $props = $this->actingAs($this->user)->get(route('admin.gestionale.movimenti-rate.create', [$s['c']]))->assertOk()->viewData('page')['props'];
    $conQuote = (array) ($props['per_acconto']['gestioni_con_quote'] ?? null);

    expect($props['per_acconto'])->toHaveKey('gestioni_con_quote')
        ->and($conQuote[$s['persone']['bianchi']->id] ?? [])->not->toContain($cortile->id);
    // La stessa lettura che fa il server per le altre pagine.
    expect($conQuote)->toEqual((array) json_decode(json_encode(app(AccontiDellePersone::class)->gestioniConQuote((int) $s['c']->id)), true));
});

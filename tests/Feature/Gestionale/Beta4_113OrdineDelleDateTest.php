<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I versamenti nell'ordine delle date (1.13.0-beta.4, Coda 1092, decisioni 1377, 1380, 1381 e 1382).
 *
 * Il caso di sempre, nelle cifre di queste prove: Ugo ha tre rate da € 100,00 (scadenze 05/01, 05/02 e 05/03/2026, emesse il 01/01), oggi è il 20/03/2026. Il
 * suo versamento del 25/02 è registrato sulla rata 1; poi si registra il suo versamento del 20/01. Fino alla beta.3 andava sulla rata 2, perché la rata 1 risultava
 * già pagata. Nell'ordine delle date il 20/01 paga la rata 1 e il 25/02 la rata 2.
 */

use App\Models\User;
use App\Services\Gestionale\Incassi\OrdineDelleDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/GestionaleTestHelpers.php';
require_once __DIR__.'/LetturaDebitiProva.php';
require_once __DIR__.'/../../Support/Gestionale/ChiusuraDiProva.php';
require_once __DIR__ . '/../../Support/tassoLegaleFinoAl2026.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    tassoLegaleFinoAl2026();
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $permesso = Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']);
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo($permesso);
    $this->user = User::factory()->create();
    $this->user->assignRole($ruolo);
});

/** Ugo (e chi altro serve), tre rate da 10000 con scadenza 05/01, 05/02, 05/03/2026, emesse il 01/01; oggi il 20/03/2026. */
function oddScenario($test, array $unita = ['A' => ['ugo', 1000]]): array
{
    $test->travelTo('2026-03-20 10:00:00');
    $s = lcdScenario($unita, 3, 'prima_rata', [], 30000 * count($unita), '2026-01-05');
    lcdEmetti($test, $s, [1, 2, 3], '2026-01-01');

    return $s;
}

/** Il corpo della richiesta del modulo: [id quota => centesimi], la data, la parte in più, i campi in più. */
function oddCorpo(array $s, string $chi, array $righe, string $data, int $parteInPiu = 0, array $extra = []): array
{
    return $extra + [
        'pagante_id' => $s['persone'][$chi]->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => $data,
        'importo_totale' => number_format((array_sum($righe) + $parteInPiu) / 100, 2, '.', ''), 'descrizione' => 'Bonifico',
        'eccedenza' => number_format($parteInPiu / 100, 2, '.', ''),
        'dettaglio_pagamenti' => array_map(fn ($id, $c) => ['rata_id' => (int) $id, 'importo' => number_format($c / 100, 2, '.', '')], array_keys($righe), array_values($righe)),
    ];
}

/** Registra dal modulo e restituisce l'ultimo incasso del condominio. */
function oddIncassa($test, array $s, string $chi, array $righe, string $data, int $parteInPiu = 0, array $extra = []): object
{
    $test->actingAs($test->user)->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), oddCorpo($s, $chi, $righe, $data, $parteInPiu, $extra))
        ->assertSessionHasNoErrors()->assertRedirect();

    return DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->where('tipo_movimento', 'incasso_rata')->orderByDesc('id')->first();
}

/** Su quali rate sta un incasso: [numero della rata => centesimi], dalla pivot. */
function oddRate(array $s, int $incassoId): array
{
    $numeri = DB::table('rate')->where('piano_rate_id', $s['piano']->id)->pluck('numero_rata', 'id');
    $esito = [];
    foreach (DB::table('quota_scrittura as qs')->join('rate_quote as q', 'q.id', '=', 'qs.rate_quota_id')->where('qs.scrittura_contabile_id', $incassoId)
        ->get(['q.rata_id', 'qs.importo_pagato']) as $r) {
        $esito[(int) $numeri[$r->rata_id]] = ($esito[(int) $numeri[$r->rata_id]] ?? 0) + (int) $r->importo_pagato;
    }
    ksort($esito);

    return $esito;
}

/** Gli incassi validi (non stornati) di Ugo, con la data del versamento e le rate, dal più vecchio per data. */
function oddValidi(array $s): array
{
    $ids = DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->where('tipo_movimento', 'incasso_rata')->where('stato', '!=', 'annullata')->orderBy('id')->pluck('id');

    return collect($ids)->map(fn ($id) => ['data' => substr((string) DB::table('quota_scrittura')->where('scrittura_contabile_id', $id)->value('data_pagamento'), 0, 10),
        'rate' => oddRate($s, (int) $id), 'imputazione' => DB::table('scritture_contabili')->where('id', $id)->value('imputazione')])->sortBy('data')->values()->all();
}

it('il caso: senza la data la rotta dell\'ordine dice quello di prima; con la data il 20/01 sulla rata 2 è fuori ordine, perché quel giorno la rata 1 era aperta', function () {
    $s = oddScenario($this);
    oddIncassa($this, $s, 'ugo', [lcdQuota($s, 'ugo', 1) => 10000], '2026-02-25');

    $senza = $this->actingAs($this->user)->postJson(route('admin.gestionale.movimenti-rate.ordine', [$s['c']]),
        array_diff_key(oddCorpo($s, 'ugo', [lcdQuota($s, 'ugo', 2) => 10000], '2026-01-20'), ['data_pagamento' => 1]))->assertOk()->json();
    $con = $this->actingAs($this->user)->postJson(route('admin.gestionale.movimenti-rate.ordine', [$s['c']]),
        oddCorpo($s, 'ugo', [lcdQuota($s, 'ugo', 2) => 10000], '2026-01-20'))->assertOk()->json();

    expect($senza['esito'])->toBe('ordine_scadenze')
        ->and($con['esito'])->toBe('fuori_ordine')
        ->and($con['rata_aperta']['numero_rata'])->toBe(1);
});

it('la situazione debitoria alla data: la rata 1 c\'è, da pagare quel giorno, con il versamento dopo che oggi la paga', function () {
    $s = oddScenario($this);
    $dopo = oddIncassa($this, $s, 'ugo', [lcdQuota($s, 'ugo', 1) => 10000], '2026-02-25');

    $oggi = $this->actingAs($this->user)->getJson(route('admin.gestionale.situazione-debitoria', ['condominio' => $s['c']->id, 'anagrafica_id' => $s['persone']['ugo']->id]))->json('rate');
    $alla = $this->actingAs($this->user)->getJson(route('admin.gestionale.situazione-debitoria', ['condominio' => $s['c']->id, 'anagrafica_id' => $s['persone']['ugo']->id,
        'data' => '2026-01-20']))->json('rate');

    $prima = collect($alla)->firstWhere('rata_padre_id', lcdRata($s, 1));
    expect(collect($oggi)->pluck('rata_padre_id')->all())->toBe([lcdRata($s, 2), lcdRata($s, 3)])
        ->and(collect($alla)->pluck('rata_padre_id')->all())->toBe([lcdRata($s, 1), lcdRata($s, 2), lcdRata($s, 3)])
        ->and($prima['residuo'])->toEqual(100)
        ->and($prima['residuo_oggi'])->toEqual(0)
        ->and($prima['pagata_dopo'])->toBe([['scrittura_id' => (int) $dopo->id, 'protocollo' => $dopo->numero_protocollo, 'data' => '2026-02-25', 'importo' => 10000]])
        ->and($prima['ordine'])->toBe(1);
});

it('dal modulo, «Rimetti in ordine»: il 20/01 paga la rata 1, il 25/02 si annulla e si registra di nuovo sulla rata 2, stessa data, stessa cifra, stessa cassa', function () {
    $s = oddScenario($this);
    $vecchio = oddIncassa($this, $s, 'ugo', [lcdQuota($s, 'ugo', 1) => 10000], '2026-02-25');

    $proposta = app(OrdineDelleDate::class)->proposta((int) $s['c']->id, (int) $s['persone']['ugo']->id,
        ['data' => '2026-01-20', 'rate' => [lcdRata($s, 1) => 10000], 'totale' => 10000]);
    expect($proposta['spostati'])->toHaveCount(1)
        ->and($proposta['spostati'][0])->toMatchArray(['scrittura_id' => (int) $vecchio->id, 'data' => '2026-02-25', 'importo' => 10000])
        ->and(array_column($proposta['spostati'][0]['prima'], 'numero'))->toBe([1])
        ->and(array_column($proposta['spostati'][0]['dopo'], 'numero'))->toBe([2]);

    $nuovo = oddIncassa($this, $s, 'ugo', [lcdQuota($s, 'ugo', 1) => 10000], '2026-01-20', 0, ['rimetti_in_ordine' => true, 'impronta_ordine' => $proposta['impronta']]);

    $diNuovo = DB::table('scritture_contabili')->where('sostituisce_id', $vecchio->id)->first();
    expect(oddValidi($s))->toBe([
        ['data' => '2026-01-20', 'rate' => [1 => 10000], 'imputazione' => 'ordine_scadenze'],
        ['data' => '2026-02-25', 'rate' => [2 => 10000], 'imputazione' => 'ordine_scadenze'],
    ])
        ->and(DB::table('scritture_contabili')->where('id', $vecchio->id)->value('stato'))->toBe('annullata')
        ->and(DB::table('scritture_contabili')->where('id', $vecchio->id)->value('natura_storno'))->toBe('errore_registrazione')
        ->and($diNuovo)->not->toBeNull()
        ->and($diNuovo->causale)->toBe('Bonifico')
        ->and((int) DB::table('righe_scritture')->where('scrittura_id', $diNuovo->id)->where('tipo_riga', 'dare')->value('cassa_id'))->toBe((int) $s['cassa']->id)
        ->and((int) DB::table('righe_scritture')->where('scrittura_id', $diNuovo->id)->where('tipo_riga', 'dare')->value('importo'))->toBe(10000)
        ->and(substr((string) $diNuovo->data_competenza, 0, 10))->toBe('2026-02-25')
        ->and((int) $nuovo->id)->toBe((int) $diNuovo->id) // l'ultimo registrato è quello di nuovo
        ->and(DB::table('scritture_contabili')->where('scrittura_padre_id', $vecchio->id)->where('tipo_movimento', 'rettifica')->value('note'))
        ->toBe('Annullamento prot. ' . $vecchio->numero_protocollo . ' — Rimesso in ordine con il versamento del 20/01/2026');
    assertQuadraturaPerfetta((int) $diNuovo->id);
});

it('senza «Rimetti in ordine», con «Indicata da chi ha versato»: il 20/01 va sulla rata 2 e niente si sposta', function () {
    $s = oddScenario($this);
    $vecchio = oddIncassa($this, $s, 'ugo', [lcdQuota($s, 'ugo', 1) => 10000], '2026-02-25');

    oddIncassa($this, $s, 'ugo', [lcdQuota($s, 'ugo', 2) => 10000], '2026-01-20', 0, ['imputazione_scelta' => 'indicata_dal_versante']);

    expect(oddValidi($s))->toBe([
        ['data' => '2026-01-20', 'rate' => [2 => 10000], 'imputazione' => 'indicata_dal_versante'],
        ['data' => '2026-02-25', 'rate' => [1 => 10000], 'imputazione' => 'ordine_scadenze'],
    ])
        ->and(DB::table('scritture_contabili')->where('id', $vecchio->id)->value('stato'))->toBe('registrata')
        ->and(app(OrdineDelleDate::class)->daControllare((int) $s['c']->id))->toBe([]);
});

it('il controllo: registrato senza la scelta, il caso sta fra i versamenti fuori dall\'ordine delle date; «Rimetti in ordine» li mette a posto tutti e due', function () {
    $s = oddScenario($this);
    oddIncassa($this, $s, 'ugo', [lcdQuota($s, 'ugo', 1) => 10000], '2026-02-25');
    oddIncassa($this, $s, 'ugo', [lcdQuota($s, 'ugo', 2) => 10000], '2026-01-20');

    $casi = app(OrdineDelleDate::class)->daControllare((int) $s['c']->id);
    expect($casi)->toHaveCount(1)
        ->and($casi[0]['persona']['nome'])->toBe('Ugo')
        ->and(collect($casi[0]['spostati'])->map(fn ($v) => [$v['data'], array_column($v['prima'], 'numero'), array_column($v['dopo'], 'numero')])->all())
        ->toBe([['2026-01-20', [2], [1]], ['2026-02-25', [1], [2]]]);

    $this->actingAs($this->user)->post(route('admin.gestionale.movimenti-rate.rimetti-in-ordine', [$s['c']]), [
        'anagrafica_id' => $s['persone']['ugo']->id, 'impronta' => $casi[0]['impronta'],
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect(oddValidi($s))->toBe([
        ['data' => '2026-01-20', 'rate' => [1 => 10000], 'imputazione' => 'ordine_scadenze'],
        ['data' => '2026-02-25', 'rate' => [2 => 10000], 'imputazione' => 'ordine_scadenze'],
    ])
        ->and(app(OrdineDelleDate::class)->daControllare((int) $s['c']->id))->toBe([]);
});

it('lo storno del versamento vecchio con «Rimetti in ordine anche i versamenti dopo»: il 25/02 torna sulla rata 1', function () {
    $s = oddScenario($this);
    $vecchio = oddIncassa($this, $s, 'ugo', [lcdQuota($s, 'ugo', 1) => 10000], '2026-01-20');
    oddIncassa($this, $s, 'ugo', [lcdQuota($s, 'ugo', 2) => 10000], '2026-02-25');

    $anteprima = $this->actingAs($this->user)->getJson(route('admin.gestionale.movimenti-rate.storno.anteprima', [$s['c'], $vecchio->id]))->assertOk()->json('ordine');
    expect(collect($anteprima['spostati'])->map(fn ($v) => [$v['data'], array_column($v['prima'], 'numero'), array_column($v['dopo'], 'numero')])->all())
        ->toBe([['2026-02-25', [2], [1]]]);

    $this->actingAs($this->user)->post(route('admin.gestionale.movimenti-rate.storno', [$s['c'], $vecchio->id]), stornoVersamentoTornato() + [
        'rimetti_in_ordine' => true, 'impronta_ordine' => $anteprima['impronta'],
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect(oddValidi($s))->toBe([['data' => '2026-02-25', 'rate' => [1 => 10000], 'imputazione' => 'ordine_scadenze']]);
});

it('lo storno senza la casella lascia il 25/02 sulla rata 2', function () {
    $s = oddScenario($this);
    $vecchio = oddIncassa($this, $s, 'ugo', [lcdQuota($s, 'ugo', 1) => 10000], '2026-01-20');
    oddIncassa($this, $s, 'ugo', [lcdQuota($s, 'ugo', 2) => 10000], '2026-02-25');

    $this->actingAs($this->user)->post(route('admin.gestionale.movimenti-rate.storno', [$s['c'], $vecchio->id]), stornoVersamentoTornato() + ['rimetti_in_ordine' => false])
        ->assertSessionHasNoErrors()->assertRedirect();

    expect(oddValidi($s))->toBe([['data' => '2026-02-25', 'rate' => [2 => 10000], 'imputazione' => 'ordine_scadenze']]);
});

// ───────────────────────── Decisione 1382: i due casi da controllare nella costruzione ─────────────────────────

/** Gli interessi di Ugo al giorno, per rata: [numero => [dal, al, centesimi]]. */
function oddInteressi(array $s, string $alla, string $chi = 'ugo'): array
{
    $p = collect(app(\App\Services\Gestionale\Accessori\PropostaInteressi::class)->proponi($s['c']->fresh(), $alla, [(int) $s['persone'][$chi]->id])['persone'])
        ->firstWhere('anagrafica_id', (int) $s['persone'][$chi]->id);
    $numeri = DB::table('rate')->pluck('numero_rata', 'id');

    return collect($p['righe'] ?? [])->mapWithKeys(fn ($r) => [(int) $numeri[$r['rata_id']] => [$r['dal'], $r['al'], (int) $r['interessi']]])->sortKeys()->all();
}

it('1382 (1): un credito usato il 25/02 sulla rata 2, poi il versamento del 20/01: la compensazione resta ferma, e gli interessi contano 20 giorni sulla parte che paga', function () {
    // Ugo ha un credito di € 150,00 dall'anno prima: la rata 1 (€ 100,00) lo assorbe e restano € 50,00 a credito sulla sua quota.
    $this->travelTo('2026-03-20 10:00:00');
    $s = lcdScenario(['A' => ['ugo', 1000]], 3, 'prima_rata', [['ugo', 'A', -15000]], 30000, '2026-01-05');
    lcdEmetti($this, $s, [1, 2, 3], '2026-01-01');
    // Il 25/02 il credito di € 50,00 paga metà della rata 2 (scaduta il 05/02): una compensazione.
    $this->actingAs($this->user)->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), [
        'pagante_id' => $s['persone']['ugo']->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2026-02-25', 'importo_totale' => '0.00', 'descrizione' => 'Compensazione',
        'eccedenza' => '0.00', 'dettaglio_pagamenti' => [['rata_id' => lcdQuota($s, 'ugo', 2), 'importo' => '50.00'], ['rata_id' => lcdQuota($s, 'ugo', 1), 'importo' => '-50.00']],
    ])->assertSessionHasNoErrors();
    $compensazione = DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->where('tipo_movimento', 'incasso_rata')->orderByDesc('id')->first();

    // Poi si registra il versamento del 20/01, € 100,00: quel giorno la rata 2 aveva da pagare € 50,00 (la compensazione è ferma), e il resto va sulla rata 3.
    $proposta = app(OrdineDelleDate::class)->proposta((int) $s['c']->id, (int) $s['persone']['ugo']->id, ['data' => '2026-01-20', 'rate' => [lcdRata($s, 2) => 5000, lcdRata($s, 3) => 5000], 'totale' => 10000]);
    // La compensazione non si sposta e non è fra i versamenti: non porta denaro.
    expect($proposta['spostati'])->toBe([])->and($proposta['restano'])->toBe([])->and($compensazione->imputazione)->toBe('compensazione');
    oddIncassa($this, $s, 'ugo', [lcdQuota($s, 'ugo', 2) => 5000, lcdQuota($s, 'ugo', 3) => 5000], '2026-01-20');
    $fermo = oddInteressi($s, '2026-03-20');

    // Lo stesso, se la compensazione seguisse l'ordine delle date: il 20/01 paga la rata 2, e il 25/02 il credito paga metà della rata 3.
    $this->travelTo('2026-03-20 10:00:00');
    $t = lcdScenario(['A' => ['ugo', 1000]], 3, 'prima_rata', [['ugo', 'A', -15000]], 30000, '2026-01-05');
    lcdEmetti($this, $t, [1, 2, 3], '2026-01-01');
    oddIncassa($this, $t, 'ugo', [lcdQuota($t, 'ugo', 2) => 10000], '2026-01-20');
    $this->actingAs($this->user)->post(route('admin.gestionale.movimenti-rate.store', [$t['c']]), [
        'pagante_id' => $t['persone']['ugo']->id, 'cassa_id' => $t['cassa']->id, 'data_pagamento' => '2026-02-25', 'importo_totale' => '0.00', 'descrizione' => 'Compensazione',
        'eccedenza' => '0.00', 'dettaglio_pagamenti' => [['rata_id' => lcdQuota($t, 'ugo', 3), 'importo' => '50.00'], ['rata_id' => lcdQuota($t, 'ugo', 1), 'importo' => '-50.00']],
    ])->assertSessionHasNoErrors();
    $inOrdine = oddInteressi($t, '2026-03-20');

    // E senza nessuna compensazione: il credito resta sulla quota della rata 1, e il 20/01 paga la rata 2.
    $this->travelTo('2026-03-20 10:00:00');
    $u = lcdScenario(['A' => ['ugo', 1000]], 3, 'prima_rata', [['ugo', 'A', -15000]], 30000, '2026-01-05');
    lcdEmetti($this, $u, [1, 2, 3], '2026-01-01');
    oddIncassa($this, $u, 'ugo', [lcdQuota($u, 'ugo', 2) => 10000], '2026-01-20');
    $senza = oddInteressi($u, '2026-03-20');

    // Le cifre sono le stesse nei tre casi: gli interessi leggono il credito della persona dal giorno in cui c'è, non dal giorno della compensazione. Restano
    // € 50,00 della rata 3 scaduti dal 06/03: € 0,03 al 20/03. Nessun giorno sbagliato: la compensazione ferma non è un difetto.
    expect($fermo)->toBe([3 => ['2026-03-06', '2026-03-20', 3]])
        ->and($inOrdine)->toBe($fermo)
        ->and($senza)->toBe($fermo);
});

it('1382 (2): un versamento del 28/12/2026, nel 2026 approvato, registrato nel 2027: non va sulla rata portata nel nuovo, e la rata conta fino al riporto', function () {
    // Bianchi, quattro rate da € 300,00 (15/02, 15/03, 15/04, 15/05/2026); le prime tre pagate il 20/11/2026, la rata 4 no.
    $this->travelTo('2026-11-20 10:00:00');
    $s = lcdScenario(['B' => ['bianchi', 1000]], 4, 'tutte_rate', [], 120000, '2026-02-15', 15);
    lcdEmetti($this, $s, [1, 2, 3, 4], '2026-11-20');
    foreach ([1, 2, 3] as $n) {
        oddIncassa($this, $s, 'bianchi', [lcdQuota($s, 'bianchi', $n) => 30000], '2026-11-20');
    }
    // Il tasso legale del 2027 scritto a mano (2,25 %), perché i giorni del 2027 abbiano un tasso.
    $tasso = app(\App\Settings\TassoLegaleSettings::class);
    $tasso->scritti_a_mano = [['anno' => 2027, 'tasso_e4' => 22500, 'fonte' => 'Prova', 'scritto_da' => null, 'scritto_da_nome' => null, 'scritto_il' => '2026-12-16']];
    $tasso->save();
    $prima = [oddInteressi($s, '2026-12-28', 'bianchi'), oddInteressi($s, '2027-01-15', 'bianchi')];
    // Il 2027 si apre, e il 2026 si approva il 15/01/2027 con la rata 4 portata nel nuovo.
    $e27 = apriIl2027((int) $s['c']->id, (int) $s['g']->id, (int) $s['e']->id, 'terminato');
    $this->travelTo('2027-01-15 10:00:00');
    $chiusura = cdpChiusura($s['e']->fresh(), $e27);
    cdpRiporta($chiusura, lcdQuota($s, 'bianchi', 4));
    cdpSaldo($chiusura, (int) $s['g']->id, (int) $s['persone']['bianchi']->id, (int) $s['immobili']['B']->id, 30000);
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'approvato']);
    $alRiporto = oddInteressi($s, '2027-01-20', 'bianchi');

    // Il 20/01/2027 arriva l'estratto conto: Bianchi aveva versato € 300,00 il 28/12/2026.
    $this->travelTo('2027-01-20 10:00:00');
    $esito = $this->actingAs($this->user)->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), oddCorpo($s, 'bianchi', [lcdQuota($s, 'bianchi', 4) => 30000], '2026-12-28'));
    $esito->assertSessionHasErrors();
    $errori = session('errors')->getBag('default')->all();
    $dopo = oddInteressi($s, '2027-01-20', 'bianchi');

    // La rata 4 non prende il versamento: va registrato su una rata del 2027, dove la competenza non conta (la rata del saldo scade nel 2027). Gli interessi della
    // rata 4 si fermano il giorno del riporto (beta.3): € 0,82 al 15/01/2027, contro € 0,50 se si fermassero al 28/12/2026 (18 giorni, € 0,32 in più).
    expect($errori)->toBe(['La rata 4 è stata riportata nel 2027: registra il versamento su una rata del 2027.'])
        ->and($prima)->toBe([[4 => ['2026-05-16', '2026-12-28', 50]], [4 => ['2026-05-16', '2027-01-15', 82]]])
        ->and($alRiporto)->toBe([4 => ['2026-05-16', '2027-01-20', 82]])
        ->and($dopo)->toBe($alRiporto);
});

it('1382 (2), senza riporto: il versamento del 28/12/2026 registrato il 20/01/2027 con il 2026 approvato ha la competenza al 01/01/2027, e gli interessi lo leggono al 28/12', function () {
    // La rata 4 del 2026 resta da pagare senza riporto nel nuovo (come la rata di una gestione che l'approvazione non chiude).
    $this->travelTo('2026-11-20 10:00:00');
    $s = lcdScenario(['B' => ['bianchi', 1000]], 4, 'tutte_rate', [], 120000, '2026-02-15', 15);
    lcdEmetti($this, $s, [1, 2, 3, 4], '2026-11-20');
    foreach ([1, 2, 3] as $n) {
        oddIncassa($this, $s, 'bianchi', [lcdQuota($s, 'bianchi', $n) => 30000], '2026-11-20');
    }
    $tasso = app(\App\Settings\TassoLegaleSettings::class);
    $tasso->scritti_a_mano = [['anno' => 2027, 'tasso_e4' => 22500, 'fonte' => 'Prova', 'scritto_da' => null, 'scritto_da_nome' => null, 'scritto_il' => '2026-12-16']];
    $tasso->save();
    $alVersamento = oddInteressi($s, '2026-12-28', 'bianchi');
    apriIl2027((int) $s['c']->id, (int) $s['g']->id, (int) $s['e']->id, 'approvato');

    $this->travelTo('2027-01-20 10:00:00');
    $senzaVersamento = oddInteressi($s, '2027-01-20', 'bianchi');
    $incasso = oddIncassa($this, $s, 'bianchi', [lcdQuota($s, 'bianchi', 4) => 30000], '2026-12-28');

    // Prima della correzione la riga arrivava al 01/01/2027: € 0,56. Ora al 28/12/2026: € 0,50, come se la proposta si facesse quel giorno.
    expect(substr((string) $incasso->data_competenza, 0, 10))->toBe('2027-01-01')
        ->and($alVersamento)->toBe([4 => ['2026-05-16', '2026-12-28', 50]])
        ->and(oddInteressi($s, '2027-01-20', 'bianchi'))->toBe([4 => ['2026-05-16', '2027-01-20', 50]]);

    // Lo storno come registrazione sbagliata ha la stessa competenza dell'incasso: si legge nello stesso giorno, e i due si annullano. Gli interessi tornano
    // quelli di prima del versamento, senza i giorni fra il 28/12 e il 01/01 che la rettifica, letta alla sua competenza, lasciava pagati.
    $this->actingAs($this->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.storno', [$s['c'], $incasso->id]), ['natura_storno' => 'errore_registrazione'])
        ->assertSessionHasNoErrors();
    expect(oddInteressi($s, '2027-01-20', 'bianchi'))->toBe($senzaVersamento);
});

it('scettico, P5: con un versamento già fuori ordine e senza legami, quello del 20/01 sulla rata 3 «Scelta da te» o «Indicata» si registra; la guardia guarda solo ciò che oggi è già pagato', function () {
    $s = oddScenario($this);
    // Il 25/02 sulla rata 2 con la rata 1 aperta, registrato senza dichiararlo: è fuori dall'ordine, ma non tocca la rata 3.
    $this->actingAs($this->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), oddCorpo($s, 'ugo', [lcdQuota($s, 'ugo', 2) => 5000], '2026-02-25'))
        ->assertSessionHasNoErrors();
    $prima = DB::table('scritture_contabili')->where('tipo_movimento', 'incasso_rata')->count();

    foreach (['indicata_dal_versante' => 3000, 'scelta_amministratore' => 4000] as $scelta => $centesimi) {
        $this->actingAs($this->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]),
            oddCorpo($s, 'ugo', [lcdQuota($s, 'ugo', 3) => $centesimi], '2026-01-20', 0, ['imputazione_scelta' => $scelta, 'imputazione_nota' => 'Lo ha detto lui']))
            ->assertSessionHasNoErrors();
    }

    expect(DB::table('scritture_contabili')->where('tipo_movimento', 'incasso_rata')->count())->toBe($prima + 2);
});

it('scettico, P1: il versamento «Versato da» con la parte in più resta dove è: la parte in più è un credito di chi ha versato, non denaro sulle rate della persona', function () {
    $s = oddScenario($this, ['A' => ['ugo', 500], 'B' => ['bianchi', 500]]);
    // Il 25/02 Bianchi versa € 150,00 per Ugo: € 100,00 sulla rata 1 di Ugo, € 50,00 in più sulla quota della rata 1 di Bianchi.
    $this->actingAs($this->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), oddCorpo($s, 'ugo', [lcdQuota($s, 'ugo', 1) => 10000], '2026-02-25', 5000,
        ['versato_da_id' => $s['persone']['bianchi']->id, 'quota_parte_in_piu_id' => lcdQuota($s, 'bianchi', 1)]))->assertSessionHasNoErrors();
    $versato = DB::table('scritture_contabili')->where('tipo_movimento', 'incasso_rata')->orderByDesc('id')->first();

    $ordine = app(OrdineDelleDate::class);
    $proposta = $ordine->proposta((int) $s['c']->id, (int) $s['persone']['ugo']->id, ['data' => '2026-01-20', 'rate' => [lcdRata($s, 2) => 10000], 'totale' => 10000]);

    // Con un versamento suo del 20/01 niente si sposta, e le rate di quel giorno non contano il 25/02 fra i versamenti che si possono rifare.
    expect($proposta['spostati'])->toBe([])
        ->and($ordine->pagatoDopo((int) $s['c']->id, (int) $s['persone']['ugo']->id, '2026-01-20'))->toBe([])
        ->and(oddRate($s, (int) $versato->id))->toBe([1 => 15000]);
});

it('scettico, P6: le rate alla data contano anche la parte in più di un versamento dopo, nata sulla quota: quel giorno la rata 3 era da pagare per intero', function () {
    $s = oddScenario($this);
    // Il 10/03 Ugo versa € 350,00: le tre rate e € 50,00 in più sulla rata 3.
    oddIncassa($this, $s, 'ugo', [lcdQuota($s, 'ugo', 1) => 10000, lcdQuota($s, 'ugo', 2) => 10000, lcdQuota($s, 'ugo', 3) => 10000], '2026-03-10', 5000);

    $aperte = app(\App\Services\Gestionale\Incassi\OrdineImputazione::class)->rateAperte((int) $s['c']->id, (int) $s['persone']['ugo']->id, '2026-01-20');

    expect(array_column($aperte, 'residuo', 'numero_rata'))->toBe([1 => 10000, 2 => 10000, 3 => 10000]);
});

it('scettico, P2: lo storno di un incasso che non è fra i versamenti della persona non propone di rimettere in ordine quelli di un altro caso', function () {
    $s = oddScenario($this);
    oddIncassa($this, $s, 'ugo', [lcdQuota($s, 'ugo', 1) => 10000], '2026-02-25');
    // Il 20/01 sulla rata 2, registrato dopo il 25/02: un caso fuori dall'ordine delle date, che il controllo vede.
    $this->actingAs($this->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), oddCorpo($s, 'ugo', [lcdQuota($s, 'ugo', 2) => 10000], '2026-01-20'))
        ->assertSessionHasNoErrors();
    $ordine = app(OrdineDelleDate::class);

    expect($ordine->proposta((int) $s['c']->id, (int) $s['persone']['ugo']->id)['spostati'])->not->toBe([])
        ->and($ordine->proposta((int) $s['c']->id, (int) $s['persone']['ugo']->id, null, 999999)['spostati'])->toBe([]);
});

it('senza una scelta, il modulo non registra un versamento con la data di prima che farebbe cambiare rata a quelli dopo: lo dice, e niente è scritto', function () {
    $s = oddScenario($this);
    oddIncassa($this, $s, 'ugo', [lcdQuota($s, 'ugo', 1) => 10000], '2026-02-25');
    $prima = DB::table('scritture_contabili')->count();

    $this->actingAs($this->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), oddCorpo($s, 'ugo', [lcdQuota($s, 'ugo', 1) => 10000], '2026-01-20'))
        ->assertSessionHasErrors(['rimetti_in_ordine' => 'Ugo ha un versamento registrato con una data dopo il 20/01/2026: con questa distribuzione cambia rata. Scegli «Rimetti in ordine», '
            . 'oppure «Indicata da chi ha versato» o «Scelta da te» sulle rate di oggi.']);

    expect(DB::table('scritture_contabili')->count())->toBe($prima);
});

it('se nel frattempo i versamenti sono cambiati (l\'impronta non è più quella della finestra), «Rimetti in ordine» non scrive niente', function () {
    $s = oddScenario($this);
    $vecchio = oddIncassa($this, $s, 'ugo', [lcdQuota($s, 'ugo', 1) => 10000], '2026-02-25');
    $prima = DB::table('scritture_contabili')->count();

    $this->actingAs($this->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]),
        oddCorpo($s, 'ugo', [lcdQuota($s, 'ugo', 1) => 10000], '2026-01-20', 0, ['rimetti_in_ordine' => true, 'impronta_ordine' => str_repeat('f', 64)]))
        ->assertSessionHasErrors(['rimetti_in_ordine' => 'Nel frattempo i versamenti di Ugo sono cambiati: rileggi che cosa si rimette in ordine e riprova.']);

    expect(DB::table('scritture_contabili')->count())->toBe($prima)
        ->and(DB::table('scritture_contabili')->where('id', $vecchio->id)->value('stato'))->toBe('registrata');
});

it('le ricevute: la nuova dice quale sostituisce, la vecchia dice da quale è sostituita e non va fra le annullate da comunicare', function () {
    $s = oddScenario($this);
    $vecchio = oddIncassa($this, $s, 'ugo', [lcdQuota($s, 'ugo', 1) => 10000], '2026-02-25');
    $proposta = app(OrdineDelleDate::class)->proposta((int) $s['c']->id, (int) $s['persone']['ugo']->id, ['data' => '2026-01-20', 'rate' => [lcdRata($s, 1) => 10000], 'totale' => 10000]);
    oddIncassa($this, $s, 'ugo', [lcdQuota($s, 'ugo', 1) => 10000], '2026-01-20', 0, ['rimetti_in_ordine' => true, 'impronta_ordine' => $proposta['impronta']]);
    $nuovo = DB::table('scritture_contabili')->where('sostituisce_id', $vecchio->id)->first();

    $ricevuta = app(\App\Services\Gestionale\Ricevute\RicevutaIncasso::class);
    $diNuovo = $ricevuta->per(\App\Models\Gestionale\ScritturaContabile::findOrFail($nuovo->id));
    $diPrima = $ricevuta->per(\App\Models\Gestionale\ScritturaContabile::findOrFail($vecchio->id));

    // La data come la scrive il programma: la stampa e la finestra la mettono nel giorno italiano.
    expect($diNuovo['sostituisce'])->toBe(['numero' => $vecchio->numero_protocollo, 'data' => '2026-02-25'])
        ->and($diNuovo['sostituita_da'])->toBeNull()
        ->and($diPrima['sostituita_da'])->toBe(['numero' => $nuovo->numero_protocollo]);
});

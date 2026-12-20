<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # Il credito che il portale mostra toglie quello già usato (1.12.0-beta.18, Coda 908, decisione 894)
 *
 * Il promemoria di una rata, nel portale, dice «Hai un credito disponibile … un credito non utilizzato di € X»: è `storico_crediti`, che
 * `CalculatesFinancialWaterfall` calcola per ogni rata dai crediti delle rate prima di lei. Un credito riportato (la rata 0 negativa) che
 * paga una rata si scrive come **pagato negativo** sulla sua quota (`StoreIncassoRateAction`, `-$prelievoCents`), e la regola del modello
 * è `RataQuote::credito_disponibile` = `abs(importo) − abs(importo_pagato)`. Il calcolo del portale faceva `abs(importo) − pagato`: con un
 * credito di € 450,00 e € 100,00 usati toglieva −€ 100,00, cioè li sommava, e il portale diceva € 550,00 invece di € 350,00.
 *
 * Lo storico di una rata mette a confronto i crediti e gli arretrati delle rate prima di lei e ne tiene la differenza (`storico_crediti` è il credito che
 * avanza dopo gli arretrati, `storico_arretrati` il debito che avanza dopo i crediti). Per leggere la sola cifra del credito, i casi qui sotto pagano
 * la rata 1 (la rata dopo la 0), e l'arretrato torna a zero.
 *
 * Qui il consumo si fa dalla rotta vera dell'incasso («Usa credito»: la quota della rata 0 a −€ 100,00 e quella della rata 1 a +€ 100,00,
 * zero contanti), e la cifra si legge dall'agenda del portale (`user.eventi.index`), che è la pagina del condòmino.
 *
 * - **Una persona, una quota nella rata 0**: il caso semplice, che una sola riga con `abs()` sul pagato già copre.
 * - **Una persona, due unità nella stessa rata 0** (Interno 1 a credito, Interno 2 a debito): il calcolo va fatto per quota. Sommare i pagati
 *   della rata (−€ 50,00 di credito usato e +€ 83,34 di contanti sulla quota a debito) e poi prendere `abs()` darebbe € 233,32 invece di
 *   € 300,00. La cifra di una rata mista è quella che il portale già dà per il «Salvadanaio» (`CreditoService::nettoSpendibile`): il credito
 *   delle quote al netto di ciò che resta da pagare sulla stessa rata. È la presentazione di oggi (la F8 dell'analisi del piano rate, ancora
 *   aperta): la prova senza nessun pagamento (€ 266,66) la tiene ferma.
 *
 * Cosa NON copre: la pagina a video (la scheda `EventDetailsDialog` che legge `storico_crediti`: la sua prova è in
 * `resources/js/components/eventi/`); il debito di una rata che si chiude a credito con il credito già tutto usato (non è la F10: il calcolo
 * dei debiti non si tocca in questa beta); le richieste di usare il credito dal portale (`credito_richiesto`, `credito_rata_zero`).
 */

use App\Actions\PianoRate\GeneratePianoRateAction;
use App\Enums\EventoTipo;
use App\Enums\Role;
use App\Enums\VisibilityStatus;
use App\Models\Anagrafica;
use App\Models\Evento;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\RataQuote;
use App\Models\Immobile;
use App\Models\Saldo;
use App\Models\Tabella;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/../../Support/agendaDelPortale.php';

require_once __DIR__.'/../Gestionale/Support/ScenariPassaggi.php';
require_once __DIR__.'/../Gestionale/AddebitiScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    adbAdmin($this);
    // Le cifre dell'agenda e della Casa ci sono solo con le cifre del portale accese (tappa 13).
    cifreDelPortaleAccese();
});

/**
 * Il caso dello scenario dei passaggi (`ruScenario`, un'unità di Ugo, € 1.200,00 in dodici rate, metodo «rata zero») con i conti e la cassa che
 * l'incasso chiede, il condòmino che entra nel portale, e — se `$saldoSecondaUnita` è dato — una seconda unità della stessa persona con il suo
 * saldo. Le quote di una rata sono allora due, una per unità.
 *
 * @return array<string, mixed>
 */
function cdpScenario(int $saldoPrimaUnita, ?int $saldoSecondaUnita = null): array
{
    $s = ruScenario('rata_zero', $saldoPrimaUnita, genera: $saldoSecondaUnita === null);
    $c = $s['c'];

    if ($saldoSecondaUnita !== null) {
        $tabella = Tabella::where('condominio_id', $c->id)->firstOrFail();
        $seconda = Immobile::create(['condominio_id' => $c->id, 'tipo' => 'appartamento', 'codice_immobile' => "CDP-{$c->id}-2", 'nome' => 'Interno 2', 'interno' => '2']);
        DB::table('quote_tabella')->insert(['tabella_id' => $tabella->id, 'immobile_id' => $seconda->id, 'valore' => 1000.0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('anagrafica_immobile')->insert([
            'anagrafica_id' => $s['v']->id, 'immobile_id' => $seconda->id, 'tipologia' => 'proprietario', 'quota' => 100, 'attivo' => true,
            'data_inizio' => '2019-01-01', 'data_fine' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Saldo::create([
            'esercizio_id' => $s['e']->id, 'condominio_id' => $c->id, 'anagrafica_id' => $s['v']->id, 'immobile_id' => $seconda->id, 'gestione_id' => $s['g']->id,
            'saldo_iniziale' => $saldoSecondaUnita, 'origine' => 'manuale', 'is_applicato' => false,
        ]);
        $s['seconda'] = $seconda;
        app(GeneratePianoRateAction::class)->execute($s['piano'], forzaApplicazioneSaldi: true, esercizio: $s['e']);
    }

    $banca = ContoContabile::create(['condominio_id' => $c->id, 'codice' => '10.10', 'nome' => 'Banca', 'tipo' => 'attivo', 'ruolo' => 'banca', 'categoria' => 'liquidita']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '10.20', 'nome' => 'Crediti verso condomini', 'tipo' => 'attivo', 'ruolo' => 'crediti_condomini', 'categoria' => 'crediti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '20.10', 'nome' => 'Anticipi', 'tipo' => 'passivo', 'ruolo' => 'anticipi_condomini', 'categoria' => 'debiti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '20.20', 'nome' => 'Gestione rate', 'tipo' => 'passivo', 'ruolo' => 'gestione_rate', 'categoria' => 'debiti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '30.10', 'nome' => 'Passate gestioni', 'tipo' => 'passivo', 'ruolo' => 'passate_gestioni', 'categoria' => 'debiti']);
    $s['cassa'] = Cassa::create(['condominio_id' => $c->id, 'conto_contabile_id' => $banca->id, 'nome' => 'Banca principale', 'tipo' => 'banca', 'attiva' => true, 'saldo_iniziale' => 0]);

    // Il condòmino del portale: l'anagrafica della persona ha un account con il ruolo di serie.
    $s['condomino'] = User::factory()->create(['email_verified_at' => now()]);
    $s['condomino']->assignRole(Role::UTENTE->value);
    $s['v']->forceFill(['user_id' => $s['condomino']->id])->save();

    return $s;
}

/** La quota della persona nella rata `$numero`, per unità (la prima se non è detta). */
function cdpQuota(array $s, int $numero, ?int $immobileId = null): int
{
    return (int) DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')
        ->where('rate.piano_rate_id', $s['piano']->id)->where('rate.numero_rata', $numero)->where('rate_quote.anagrafica_id', $s['v']->id)
        ->where('rate_quote.immobile_id', $immobileId ?? $s['unita']->id)->value('rate_quote.id');
}

function cdpEuro(int $centesimi): string
{
    return sprintf('%s%d.%02d', $centesimi < 0 ? '-' : '', intdiv(abs($centesimi), 100), abs($centesimi) % 100);
}

/** L'emissione delle rate dalla rotta vera. */
function cdpEmetti($test, array $s, array $numeri, string $il): void
{
    $test->actingAs($test->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $s['piano']]), [
        'rate_ids' => array_map(fn ($n) => (int) DB::table('rate')->where('piano_rate_id', $s['piano']->id)->where('numero_rata', $n)->value('id'), $numeri),
        'data_emissione' => $il, 'invia_notifiche' => false,
    ])->assertSessionHasNoErrors();
}

/** «Usa credito» dalla rotta vera: `$centesimi` della quota della rata 0 pagano la quota della rata 1 della stessa unità, senza contanti. */
function cdpUsaCredito($test, array $s, int $centesimi, ?int $immobileId = null): void
{
    $test->actingAs($test->user)->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), [
        'pagante_id' => $s['v']->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2026-04-10', 'importo_totale' => '0.00', 'descrizione' => 'Rata 1 con il credito', 'eccedenza' => '0.00',
        'dettaglio_pagamenti' => [['rata_id' => cdpQuota($s, 1, $immobileId), 'importo' => cdpEuro($centesimi)], ['rata_id' => cdpQuota($s, 0, $immobileId), 'importo' => cdpEuro(-$centesimi)]],
    ])->assertSessionHasNoErrors();
}

/**
 * Un bonifico in contanti dalla rotta vera. `$righe`: [numero della rata, centesimi, unità (la prima se non è detta)].
 *
 * @param  list<array{0: int, 1: int, 2?: int|null}>  $righe
 */
function cdpVersa($test, array $s, array $righe): void
{
    $totale = array_sum(array_column($righe, 1));
    $test->actingAs($test->user)->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), [
        'pagante_id' => $s['v']->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2026-04-10', 'importo_totale' => cdpEuro($totale), 'descrizione' => 'Bonifico', 'eccedenza' => '0.00',
        'dettaglio_pagamenti' => array_map(fn ($r) => ['rata_id' => cdpQuota($s, $r[0], $r[2] ?? null), 'importo' => cdpEuro($r[1])], $righe),
    ])->assertSessionHasNoErrors();
}

/** Il rimborso di `$centesimi` del credito della quota della rata 0, dalla rotta vera (la persona non ha più niente da versare nella gestione). */
function cdpRimborsa($test, array $s, int $centesimi): void
{
    $test->actingAs($test->user)->post(route('admin.gestionale.anagrafiche.rimborsi.store', [$s['c'], $s['v']]), [
        'rata_quote_id' => cdpQuota($s, 0), 'cassa_id' => $s['cassa']->id, 'data_rimborso' => '2026-04-12', 'importo' => number_format($centesimi / 100, 2, ',', ''),
    ])->assertSessionHasNoErrors();
}

/**
 * Il promemoria della rata `$numero` nell'agenda della persona, e le cifre di storico che l'agenda del portale (o la sua dashboard) gli aggiunge.
 *
 * @return array{storico_crediti: int, storico_arretrati: int}
 */
function cdpStoricoDelPromemoria($test, array $s, int $numero, string $pagina = 'agenda'): array
{
    $rata = \App\Models\Gestionale\Rata::where('piano_rate_id', $s['piano']->id)->where('numero_rata', $numero)->firstOrFail();
    $evento = Evento::create([
        'title' => "Scadenza rata {$numero}", 'start_time' => now()->addDays(10)->setTime(0, 0), 'end_time' => now()->addDays(10)->setTime(23, 59), 'created_by' => $test->user->id,
        'visibility' => VisibilityStatus::PRIVATE->value, 'is_approved' => true, 'tipo' => EventoTipo::SCADENZA_RATA_CONDOMINO,
        'meta' => [
            'type' => EventoTipo::SCADENZA_RATA_CONDOMINO->value, 'status' => 'pending', 'importo_originale' => 10000, 'importo_pagato' => 0, 'importo_restante' => 10000,
            'condominio_nome' => $s['c']->nome, 'context' => ['piano_rate_id' => $s['piano']->id, 'rata_id' => $rata->id],
        ],
    ]);
    $evento->anagrafiche()->attach($s['v']->id);
    $evento->condomini()->attach($s['c']->id);

    // La cifra la dice l'agenda, nel promemoria della rata (con i palazzi e i piani degli esercizi aperti). Dalla 1.13.0-beta.5 (tappa 12) la Casa legge
    // le stesse date dell'agenda, con lo stesso calcolo, e della rata mostra l'importo e lo stato: la prova guarda che la rata ci sia e legge la cifra
    // dal promemoria dell'agenda, l'unico posto in cui il condòmino la vede.
    if ($pagina === 'dashboard') {
        $casa = $test->actingAs($s['condomino'])->get(route('user.dashboard'))->assertOk()->viewData('page')['props']['agenda'];
        expect(collect($casa)->pluck('id')->all())->toContain('rata-' . $evento->id);
    }
    $meta = promemoriaNellAgendaDelPortale($s['condomino'])[$evento->id]['meta'];

    return ['storico_crediti' => (int) $meta['storico_crediti'], 'storico_arretrati' => (int) $meta['storico_arretrati']];
}

it('F10, una quota sola: con € 450,00 di credito e € 100,00 usati per la rata 1, il portale dice € 350,00 prima della rata 2, non € 550,00', function () {
    $s = cdpScenario(-45000);
    cdpEmetti($this, $s, [0, 1], '2026-04-30');

    cdpUsaCredito($this, $s, 10000);

    // Il consumo si scrive come pagato negativo sulla quota del credito, e il modello lo toglie: € 450,00 − € 100,00.
    $quota0 = RataQuote::findOrFail(cdpQuota($s, 0));
    expect((int) $quota0->importo)->toBe(-45000)
        ->and((int) $quota0->importo_pagato)->toBe(-10000)
        ->and($quota0->credito_disponibile)->toBe(35000)
        ->and((int) RataQuote::findOrFail(cdpQuota($s, 1))->importo_pagato)->toBe(10000);

    // Il portale, prima della rata 2: il credito che resta, e nessun arretrato (la rata 1 è pagata).
    expect(cdpStoricoDelPromemoria($this, $s, 2))->toBe(['storico_crediti' => 35000, 'storico_arretrati' => 0]);
});

it('F10, una quota sola: la rata 1 pagata in contanti non tocca il credito, e il portale dice tutto il credito', function () {
    $s = cdpScenario(-45000);
    cdpEmetti($this, $s, [0, 1], '2026-04-30');

    cdpVersa($this, $s, [[1, 10000]]);

    expect(cdpStoricoDelPromemoria($this, $s, 2))->toBe(['storico_crediti' => 45000, 'storico_arretrati' => 0]);
});

it('F10, due unità nella stessa rata 0 — senza credito usato il portale dice € 266,66 (il credito di € 350,00 al netto dei € 83,34 da pagare), come prima: la F8 non si tocca', function () {
    $s = cdpScenario(-35000, 8334);
    cdpEmetti($this, $s, [0, 1], '2026-04-30');

    expect((int) RataQuote::findOrFail(cdpQuota($s, 0))->importo)->toBe(-35000)
        ->and((int) RataQuote::findOrFail(cdpQuota($s, 0, $s['seconda']->id))->importo)->toBe(8334);

    // La rata 1 vale € 50,00 per unità: € 100,00, pagati in contanti. Resta la rata 0 da sola: −€ 350,00 + € 83,34.
    cdpVersa($this, $s, [[1, 5000], [1, 5000, $s['seconda']->id]]);

    expect(cdpStoricoDelPromemoria($this, $s, 2))->toBe(['storico_crediti' => 26666, 'storico_arretrati' => 0]);
});

it('F10, due unità nella stessa rata 0 — € 50,00 di credito usati sull\'Interno 1 e i € 83,34 dell\'Interno 2 pagati in contanti: il portale dice € 300,00, non € 233,32', function () {
    $s = cdpScenario(-35000, 8334);
    cdpEmetti($this, $s, [0, 1], '2026-04-30');

    // Interno 1: la sua rata 1 (€ 50,00) è pagata con € 50,00 del suo credito. Interno 2: i € 83,34 della rata 0 e la rata 1 (€ 50,00) in contanti.
    cdpUsaCredito($this, $s, 5000);
    cdpVersa($this, $s, [[0, 8334, $s['seconda']->id], [1, 5000, $s['seconda']->id]]);

    // Per quota: l'Interno 1 ha € 350,00 − € 50,00 = € 300,00 di credito, l'Interno 2 non ha più niente da pagare.
    expect((int) RataQuote::findOrFail(cdpQuota($s, 0))->importo_pagato)->toBe(-5000)
        ->and(RataQuote::findOrFail(cdpQuota($s, 0))->credito_disponibile)->toBe(30000)
        ->and((int) RataQuote::findOrFail(cdpQuota($s, 0, $s['seconda']->id))->importo_pagato)->toBe(8334);

    // Sul totale della rata i pagati fanno −5000 + 8334 = +3334: € 266,66 − € 33,34 = € 233,32, che è sbagliato.
    expect(cdpStoricoDelPromemoria($this, $s, 2))->toBe(['storico_crediti' => 30000, 'storico_arretrati' => 0]);
});

it('F10, due unità nella stessa rata 0 — € 50,00 di credito usati sull\'Interno 1 e i € 83,34 dell\'Interno 2 ancora da pagare: il credito è € 216,66, al netto dei € 83,34 come per il «Salvadanaio»', function () {
    $s = cdpScenario(-35000, 8334);
    cdpEmetti($this, $s, [0, 1], '2026-04-30');

    cdpUsaCredito($this, $s, 5000);
    cdpVersa($this, $s, [[1, 5000, $s['seconda']->id]]);

    // € 350,00 − € 50,00 di credito, meno i € 83,34 che l'Interno 2 deve ancora sulla rata 0: la regola di `CreditoService::nettoSpendibile`.
    expect(cdpStoricoDelPromemoria($this, $s, 2))->toBe(['storico_crediti' => 21666, 'storico_arretrati' => 0]);
});

it('F10, la dashboard del portale legge la stessa cifra dell\'agenda: € 350,00 dopo € 100,00 usati su € 450,00', function () {
    $s = cdpScenario(-45000);
    cdpEmetti($this, $s, [0, 1], '2026-04-30');
    cdpUsaCredito($this, $s, 10000);

    expect(cdpStoricoDelPromemoria($this, $s, 2, 'dashboard'))->toBe(['storico_crediti' => 35000, 'storico_arretrati' => 0]);
});

it('F10, il credito restituito col rimborso si toglie come quello usato: € 100,00 rimborsati su € 450,00, il portale dice € 350,00', function () {
    $s = cdpScenario(-45000, null);
    cdpEmetti($this, $s, [0, 1], '2026-04-30');
    cdpVersa($this, $s, [[1, 10000]]);

    cdpRimborsa($this, $s, 10000);

    // Anche il rimborso scrive il consumo come pagato negativo sulla quota del credito (`RimborsaCreditoAction`).
    expect((int) RataQuote::findOrFail(cdpQuota($s, 0))->importo_pagato)->toBe(-10000)
        ->and(cdpStoricoDelPromemoria($this, $s, 2))->toBe(['storico_crediti' => 35000, 'storico_arretrati' => 0]);
});

/** «Incassato» e saldo della persona nella pagina del piano, come li somma la pagina: il denaro è il pagato meno la parte mossa dal credito. */
function cdpPaginaDelPiano(array $s): array
{
    $rate = collect(app(\App\Services\PianoRateQuoteService::class)->quotePerAnagrafica($s['piano']->fresh(['rate.rateQuote.anagrafica', 'rate.rateQuote.immobile']))->first()['rate']);

    return ['denaro' => (int) $rate->sum(fn ($r) => $r['importo_pagato'] - ($r['credito_mosso'] ?? 0)), 'saldo' => (int) $rate->sum(fn ($r) => $r['importo'] - $r['importo_pagato'])];
}

it('la pagina del piano: il credito usato e quello rimborsato non sono denaro entrato, e il loro storno torna a zero', function () {
    $s = cdpScenario(-50000);
    cdpEmetti($this, $s, range(0, 12), '2026-04-01');
    expect(cdpPaginaDelPiano($s))->toBe(['denaro' => 0, 'saldo' => 70000]);

    // € 60,00 di credito e € 40,00 in contanti sulla rata 1: entrano € 40,00.
    cdpUsaCredito($this, $s, 6000);
    expect(cdpPaginaDelPiano($s))->toBe(['denaro' => 0, 'saldo' => 70000]);
    cdpVersa($this, $s, [[1, 4000]]);
    expect(cdpPaginaDelPiano($s))->toBe(['denaro' => 4000, 'saldo' => 66000]);

    // Pagate tutte in contanti, si rimborsano € 100,00 del credito: l'incassato resta, il saldo risale.
    cdpVersa($this, $s, array_map(fn ($n) => [$n, 10000], range(2, 12)));
    expect(cdpPaginaDelPiano($s))->toBe(['denaro' => 114000, 'saldo' => -44000]);
    cdpRimborsa($this, $s, 10000);
    expect(cdpPaginaDelPiano($s))->toBe(['denaro' => 114000, 'saldo' => -34000]);

    // Lo storno dell'incasso fatto col credito: il credito torna, e di denaro non ne esce.
    $conCredito = (int) DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->where('tipo_movimento', 'storno_credito')->value('scrittura_padre_id');
    $this->actingAs($this->user)->post(route('admin.gestionale.movimenti-rate.storno', [$s['c'], $conCredito]), stornoVersamentoTornato())->assertSessionHasNoErrors();
    expect(cdpPaginaDelPiano($s))->toBe(['denaro' => 114000, 'saldo' => -34000]);
    $rate = collect(app(\App\Services\PianoRateQuoteService::class)->quotePerImmobile($s['piano']->fresh(['rate.rateQuote.anagrafica', 'rate.rateQuote.immobile']))->first()['rate'])->keyBy('numero');
    // Per unità la stessa lettura: la rata 1 ha solo i € 40,00 in contanti, e sulla Rata 0 resta mosso solo il rimborso.
    expect($rate[1]['importo_pagato'] - ($rate[1]['credito_mosso'] ?? 0))->toBe(4000)->and($rate[0]['credito_mosso'])->toBe(-10000);
});

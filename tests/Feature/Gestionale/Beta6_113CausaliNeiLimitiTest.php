<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.6, Coda 1110: le causali del giornale che il programma compone non superano i 255 caratteri della colonna `scritture_contabili.causale`.
 * Su MySQL una causale più lunga era un errore del database al posto della registrazione; qui la suite gira su SQLite, che la lunghezza non la controlla:
 * per questo ogni prova misura la causale scritta.
 *
 * Le strade, una per prova: il rimborso del credito e quello dell'acconto («Rimborso … a» davanti al nome della persona, che arriva a 255), l'acconto
 * senza descrizione («Acconto di …»), lo spostamento dell'acconto sulle rate e come acconto in un'altra gestione («da … a …», con i nomi di due gestioni),
 * lo storno di una delega F24 (il motivo arriva a 1.000 caratteri) e l'emissione di una rata di un piano con un nome lungo («Emissione Rata n.1 - …»).
 */

use App\Actions\Gestionale\Movimenti\ConfermaVersamentoF24Action;
use App\Actions\Gestionale\Movimenti\GeneraDelegheF24Action;
use App\Actions\Gestionale\Movimenti\StornaVersamentoF24Action;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\PianoConto;
use App\Models\Gestionale\ScritturaContabile;
use App\Models\Gestione;
use App\Services\Gestionale\AccontiDellePersone;
use App\Services\Gestionale\CalendarioFiscaleService;
use App\Services\Gestionale\PagamentoFornitoreService;
use App\Services\Gestionale\PlafondRitenuteService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/GestionaleTestHelpers.php';
require_once __DIR__.'/LetturaDebitiProva.php';
require_once __DIR__.'/RimborsoGiaScrittoAiuti.php';
require_once __DIR__.'/Beta3_113ChiusuraScenario.php';
require_once __DIR__.'/Beta52VoceEntrataScenari.php';
require_once __DIR__.'/Beta3_113StagioneScenario.php';
require_once __DIR__.'/../../Support/Gestionale/ChiusuraDiProva.php';

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

/** Un nome lungo `$quanti` caratteri, con le lettere accentate che MySQL conta una per una: «Condòmino … FINE». */
function c55Nome(string $inizio, int $quanti): string
{
    return mb_substr($inizio . ' ' . str_repeat('è', $quanti), 0, $quanti - 4) . 'FINE';
}

/** Le causali di un tipo, dalla più vecchia. */
function c55Causali(string $tipo): array
{
    return DB::table('scritture_contabili')->where('tipo_movimento', $tipo)->orderBy('id')->pluck('causale')->map(fn ($c) => (string) $c)->all();
}

/** Bianchi e Rossi nel riscaldamento 2026 (rate 1 e 2 emesse), la «Facciata» dove Bianchi non ha quote e ha versato un acconto di € 150,00. */
function c55Acconto($test, string $nomeFacciata = 'Facciata 2025', array $acconto = [], ?string $nomeBianchi = null): array
{
    $s = bstCaso($test, ['stagione' => ['2026-01-01', '2026-12-31'], 'esercizi' => [['2026', '2026-01-01', '2026-12-31']], 'rate' => 4, 'prima_scadenza' => '2026-02-15',
        'preventivo' => 72000, 'oggi' => '2026-01-10 10:00:00']);
    $g = Gestione::factory()->create(['condominio_id' => $s['c']->id, 'nome' => $nomeFacciata, 'tipo' => 'straordinaria', 'data_inizio' => '2026-01-01', 'data_fine' => null]);
    $pc = PianoConto::create(['condominio_id' => $s['c']->id, 'gestione_id' => $g->id, 'nome' => 'PC Facciata']);
    $voce = Conto::create(['piano_conto_id' => $pc->id, 'nome' => 'Facciata', 'tipo' => 'spesa', 'natura_spesa' => 'straordinaria', 'importo' => 100000]);
    $tabella = \App\Models\Tabella::create(['condominio_id' => $s['c']->id, 'nome' => 'Tabella Facciata', 'tipo' => 'standard', 'quota' => 'millesimi', 'attiva' => true]);
    DB::table('conto_tabella_millesimale')->insert(['conto_id' => $voce->id, 'tabella_id' => $tabella->id, 'coefficiente' => 100, 'created_at' => now(), 'updated_at' => now()]);
    foreach (['A' => 1000, 'B' => 0] as $interno => $valore) {
        DB::table('quote_tabella')->insert(['tabella_id' => $tabella->id, 'immobile_id' => $s['immobili'][$interno]->id, 'valore' => (float) $valore, 'created_at' => now(), 'updated_at' => now()]);
    }
    $s['facciata'] = $g;
    $test->travelTo('2026-11-20 10:00:00');
    lcdEmetti($test, $s, [1, 2], '2026-11-20');
    $test->travelTo('2026-12-12 10:00:00');
    if ($nomeBianchi !== null) {
        DB::table('anagrafiche')->where('id', $s['persone']['bianchi']->id)->update(['nome' => $nomeBianchi]);
    }
    $test->actingAs($test->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), $acconto + [
        'acconto' => true, 'pagante_id' => $s['persone']['bianchi']->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2026-06-10', 'importo_totale' => '150.00',
        'descrizione' => 'Bonifico', 'gestione_id' => $g->id, 'dettaglio_pagamenti' => [],
    ])->assertSessionHasNoErrors();
    AccontiDellePersone::dimentica();

    return $s;
}

/** La delega F24 di una fattura con ritenuta pagata, versata il 16/04/2026 (lo scenario di `VersamentoF24Test`). */
function c55DelegaVersata(): array
{
    $ctx = setupPagamentiService();
    $ctx[3]->update(['soggetto_ritenuta' => true, 'perc_ritenuta' => 4, 'perc_imponibile_ritenuta' => 100, 'natura_percipiente' => 'persona_fisica_irpef']);
    $ctx[3]->refresh();
    $fattura = registraFatturaServiceTest($ctx, ['applica_ritenuta' => true, 'righe' => [[
        'descrizione' => 'Manutenzione', 'importo_imponibile' => 20_000, 'aliquota_iva' => 22, 'conto_id' => $ctx[5]->id, 'is_sopravvenienza' => false,
    ]]]);
    (new PagamentoFornitoreService)->registraPagamento(datiPagamento($ctx, $fattura, ['data_pagamento' => '2026-03-10']));
    $delega = (new GeneraDelegheF24Action(new PlafondRitenuteService(new CalendarioFiscaleService)))->esegui($ctx[0], $ctx[1]->id)->first();

    return [$ctx, (new ConfermaVersamentoF24Action)->esegui($delega, '2026-04-16', $ctx[4])];
}

it('la regola in un posto: una causale oltre i 255 caratteri diventa di 255, con «…» in fondo; una di 255 resta com\'è; le accentate contano una per una', function () {
    $lunga = str_repeat('à', 300);
    $giusta = str_repeat('x', 255);

    expect(ScritturaContabile::causaleNeiLimiti($lunga))->toBe(str_repeat('à', 254) . '…')
        ->and(mb_strlen(ScritturaContabile::causaleNeiLimiti($lunga)))->toBe(255)
        ->and(ScritturaContabile::causaleNeiLimiti($giusta))->toBe($giusta)
        ->and(ScritturaContabile::causaleNeiLimiti(str_repeat('è', 256)))->toBe(str_repeat('è', 254) . '…')
        ->and(ScritturaContabile::causaleNeiLimiti(null))->toBeNull()
        ->and((new ScritturaContabile(['causale' => $lunga]))->causale)->toBe(str_repeat('à', 254) . '…');
});

it('il rimborso del credito di una persona con un nome di 250 caratteri: «Rimborso credito a …» dentro i 255', function () {
    $s = lcdScenario(['B' => ['bianchi', 1000]], 4, 'rata_zero', [['bianchi', 'B', -20000]]);
    $nome = c55Nome('Condòmino', 250);
    DB::table('anagrafiche')->where('id', $s['persone']['bianchi']->id)->update(['nome' => $nome]);
    lcdEmetti($this, $s, [0], '2026-02-28');

    t4e_rimborsoDiPrima(fn () => $this->actingAs($this->user)->post(route('admin.gestionale.anagrafiche.rimborsi.store', [$s['c'], $s['persone']['bianchi']->id]), [
        'rata_quote_id' => lcdQuota($s, 'bianchi', 0), 'cassa_id' => $s['cassa']->id, 'data_rimborso' => '2026-03-09', 'importo' => '50,00',
    ]))->assertSessionHasNoErrors();

    $causali = c55Causali('rimborso_condomino');
    expect($causali)->toHaveCount(1)->and(mb_strlen($causali[0]))->toBe(255)
        ->and($causali[0])->toStartWith('Rimborso credito a Condòmino')->toEndWith('…')
        // Il nome intero resta sulla persona.
        ->and(DB::table('anagrafiche')->where('id', $s['persone']['bianchi']->id)->value('nome'))->toBe($nome);
});

it('il rimborso dell\'acconto di una persona con un nome di 250 caratteri: «Rimborso acconto a …» dentro i 255', function () {
    $s = c55Acconto($this);
    DB::table('anagrafiche')->where('id', $s['persone']['bianchi']->id)->update(['nome' => c55Nome('Condòmino', 250)]);

    $this->actingAs($this->user)->from('/x')->post(route('admin.gestionale.anagrafiche.acconti.rimborsa', [$s['c'], $s['persone']['bianchi']->id, $s['facciata']->id]),
        ['cassa_id' => $s['cassa']->id, 'importo' => '80,00', 'data' => '2026-12-12', 'nota' => null])->assertSessionHasNoErrors();

    $causali = c55Causali('rimborso_condomino');
    expect($causali)->toHaveCount(1)->and(mb_strlen($causali[0]))->toBe(255)->and($causali[0])->toStartWith('Rimborso acconto a Condòmino')->toEndWith('…');
});

it('l\'acconto senza descrizione di una persona con un nome di 250 caratteri: «Acconto di …» dentro i 255', function () {
    c55Acconto($this, 'Facciata 2025', ['descrizione' => ''], c55Nome('Condòmino', 250));

    $causali = c55Causali('incasso_rata');
    expect($causali)->toHaveCount(1)->and(mb_strlen($causali[0]))->toBe(255)->and($causali[0])->toStartWith('Acconto di Condòmino')->toEndWith('…');
});

it('«Sposta» sulle rate fra due gestioni dai nomi di 240 caratteri: la causale sta nei 255 e nomina tutte e due, accorciate', function () {
    $da = c55Nome('Facciata', 240);
    $a = c55Nome('Riscaldamento', 240);
    $s = c55Acconto($this, $da);
    DB::table('gestioni')->where('id', $s['g']->id)->update(['nome' => $a]);

    $this->actingAs($this->user)->from('/x')->post(route('admin.gestionale.anagrafiche.acconti.sposta', [$s['c'], $s['persone']['bianchi']->id, $s['facciata']->id]),
        ['gestione_id' => $s['g']->id, 'importo' => '150,00', 'data' => '2026-12-12', 'nota' => null])->assertSessionHasNoErrors();

    $causali = c55Causali('spostamento_acconto');
    expect($causali)->toHaveCount(1)->and(mb_strlen($causali[0]))->toBe(255)
        ->and($causali[0])->toStartWith('Acconto spostato da Facciata')->toContain('… a Riscaldamento')->toEndWith('…');
});

it('«Sposta» come acconto in un\'altra gestione: le due scritture legate hanno la stessa causale nei 255; un nome corto resta intero', function () {
    $da = c55Nome('Facciata', 240);
    $s = c55Acconto($this, $da);
    $cortile = Gestione::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Cortile', 'tipo' => 'straordinaria', 'data_inizio' => '2026-01-01', 'data_fine' => null]);
    $pc = PianoConto::create(['condominio_id' => $s['c']->id, 'gestione_id' => $cortile->id, 'nome' => 'PC Cortile']);
    $voce = Conto::create(['piano_conto_id' => $pc->id, 'nome' => 'Cortile', 'tipo' => 'spesa', 'natura_spesa' => 'straordinaria', 'importo' => 100000]);
    $tabella = \App\Models\Tabella::create(['condominio_id' => $s['c']->id, 'nome' => 'Tabella Cortile', 'tipo' => 'standard', 'quota' => 'millesimi', 'attiva' => true]);
    DB::table('conto_tabella_millesimale')->insert(['conto_id' => $voce->id, 'tabella_id' => $tabella->id, 'coefficiente' => 100, 'created_at' => now(), 'updated_at' => now()]);
    foreach (['A' => 600, 'B' => 400] as $interno => $valore) {
        DB::table('quote_tabella')->insert(['tabella_id' => $tabella->id, 'immobile_id' => $s['immobili'][$interno]->id, 'valore' => (float) $valore, 'created_at' => now(), 'updated_at' => now()]);
    }

    $this->actingAs($this->user)->from('/x')->post(route('admin.gestionale.anagrafiche.acconti.sposta', [$s['c'], $s['persone']['bianchi']->id, $s['facciata']->id]),
        ['gestione_id' => $cortile->id, 'importo' => '150,00', 'data' => '2026-12-12', 'nota' => null])->assertSessionHasNoErrors();

    $causali = c55Causali('spostamento_acconto');
    expect($causali)->toHaveCount(2)->and($causali[0])->toBe($causali[1])->and(mb_strlen($causali[0]))->toBe(255)
        ->and($causali[0])->toStartWith('Acconto spostato da Facciata')->toEndWith('… a Cortile');
});

it('lo storno di una delega F24 con un motivo di 300 caratteri: la causale sta nei 255, e il motivo intero resta sulla delega', function () {
    [, $versata] = c55DelegaVersata();
    $motivo = c55Nome('Il conto era sbagliato', 300);

    (new StornaVersamentoF24Action)->esegui($versata, $motivo, '2026-04-20');

    $storno = DB::table('scritture_contabili')->where('tipo_movimento', \App\Enums\TipoMovimentoContabile::STORNO_PAGAMENTO_F24->value)->value('causale');
    expect(mb_strlen((string) $storno))->toBe(255)->and((string) $storno)->toStartWith('Storno versamento F24 — Il conto era sbagliato')->toEndWith('…')
        ->and($versata->fresh()->motivo_annullamento)->toBe($motivo);
});

it('l\'emissione di una rata di un piano con un nome di 250 caratteri: «Emissione Rata n.1 - …» dentro i 255', function () {
    $s = lcdScenario(['B' => ['bianchi', 1000]], 4, 'prima_rata');
    $nome = c55Nome('Preventivo', 250);
    // Come lo scrive la generazione (`GenerateRateQuotesAction`): «Rata n.{numero} - {nome del piano}».
    DB::table('piani_rate')->where('id', $s['piano']->id)->update(['nome' => $nome]);
    foreach (DB::table('rate')->where('piano_rate_id', $s['piano']->id)->get(['id', 'numero_rata']) as $r) {
        DB::table('rate')->where('id', $r->id)->update(['descrizione' => "Rata n.{$r->numero_rata} - {$nome}"]);
    }

    lcdEmetti($this, $s, [1], '2026-01-05');

    $causali = c55Causali('emissione_rata');
    expect($causali)->toHaveCount(1)->and(mb_strlen($causali[0]))->toBe(255)->and($causali[0])->toStartWith('Emissione Rata n.1 - Preventivo')->toEndWith('…');
});

// Scettico della tappa 2: la migrazione che porta a giornale il saldo di apertura delle casse (aggiornamento dalla 1.9) scrive la causale con
// `DB::table()`, senza passare dal model. Il caso: una cassa che si chiama con 250 caratteri; «Saldo di apertura — » davanti fa 270, e su MySQL
// l'aggiornamento si fermava. La causale si accorcia come nel model, con «…».
it('la migrazione dell\'apertura delle casse accorcia la causale con «…» quando il nome della cassa è lungo', function () {
    [$condominio] = setupContabile();
    $nome = 'Conto corrente '.str_repeat('è', 235);
    $contoId = DB::table('conti_contabili')->insertGetId(['condominio_id' => $condominio->id, 'ruolo' => 'conto_bancario', 'codice' => '1010.'.uniqid(),
        'nome' => 'Banca', 'tipo' => 'attivo', 'categoria' => 'liquidita', 'created_at' => now(), 'updated_at' => now()]);
    \App\Models\Gestionale\Cassa::create(['condominio_id' => $condominio->id, 'nome' => $nome, 'tipo' => 'banca', 'conto_contabile_id' => $contoId,
        'saldo_iniziale' => 100_000, 'attiva' => true]);

    (require database_path('migrations/2026_07_24_090100_backfill_apertura_saldi_casse.php'))->up();

    $causale = (string) DB::table('scritture_contabili')->where('tipo_movimento', 'apertura')->value('causale');
    expect(mb_strlen($causale))->toBe(255)
        ->and($causale)->toStartWith('Saldo di apertura — Conto corrente èèè')->toEndWith('…');
});

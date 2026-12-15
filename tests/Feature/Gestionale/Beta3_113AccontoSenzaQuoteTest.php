<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.3, Coda 1078 (decisioni 1354 e 1358): l'acconto dove non ci sono quote. La lettura «senza quote», «Sposta» (sulle rate, o come acconto in
 * un'altra gestione), «Rimborsa», lo storno di tutti e due, e lo storno dell'incasso di un acconto che non c'è più.
 *
 * Il caso: Bianchi e Rossi hanno 500 millesimi nel riscaldamento 2026 (quattro rate da € 90,00 a testa, le prime due emesse e non pagate); nella «Facciata
 * 2025» Bianchi ha 0 millesimi e Rossi 1000; nel «Cortile» Bianchi 400. Bianchi ha versato € 150,00 di acconto nella Facciata il 10/06/2026. Oggi è il
 * 12/12/2026.
 */

use App\Models\Anagrafica;
use App\Models\Esercizio;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\PianoConto;
use App\Models\Gestione;
use App\Services\Gestionale\AccontiDellePersone;
use App\Services\Gestionale\EstrattoContoDellaPersona;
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

/** Una gestione con la sua tabella: `$valori` è [interno => millesimi]. Senza millesimi per un'unità, l'unità non è nella tabella. */
function asqGestione(array $s, string $nome, string $tipo, array $valori, array $campi = []): Gestione
{
    $g = Gestione::factory()->create(['condominio_id' => $s['c']->id, 'nome' => $nome, 'tipo' => $tipo, 'data_inizio' => '2026-01-01', 'data_fine' => null] + $campi);
    if ($tipo === 'ordinaria') {
        legaAEsercizio($s['e'], $g->id);
    }
    $pc = PianoConto::create(['condominio_id' => $s['c']->id, 'gestione_id' => $g->id, 'nome' => 'PC ' . $nome]);
    $voce = Conto::create(['piano_conto_id' => $pc->id, 'nome' => $nome, 'tipo' => 'spesa', 'natura_spesa' => $tipo === 'ordinaria' ? 'ordinaria' : 'straordinaria', 'importo' => 100000]);
    $tabella = \App\Models\Tabella::create(['condominio_id' => $s['c']->id, 'nome' => 'Tabella ' . $nome, 'tipo' => 'standard', 'quota' => 'millesimi', 'attiva' => true]);
    DB::table('conto_tabella_millesimale')->insert(['conto_id' => $voce->id, 'tabella_id' => $tabella->id, 'coefficiente' => 100, 'created_at' => now(), 'updated_at' => now()]);
    foreach ($valori as $interno => $valore) {
        DB::table('quote_tabella')->insert(['tabella_id' => $tabella->id, 'immobile_id' => $s['immobili'][$interno]->id, 'valore' => (float) $valore, 'created_at' => now(), 'updated_at' => now()]);
    }

    return $g;
}

/**
 * Il caso. Opzioni: `emetti` le rate emesse del riscaldamento (di serie la 1 e la 2), `acconto` il versamento di Bianchi nella Facciata in euro (di serie
 * 150,00; vuoto per nessuno), `cortile` la gestione dove Bianchi ha quote e nessuna rata.
 */
function asqCaso($test, array $o = []): array
{
    $s = bstCaso($test, ['stagione' => ['2026-01-01', '2026-12-31'], 'esercizi' => [['2026', '2026-01-01', '2026-12-31']], 'rate' => 4, 'prima_scadenza' => '2026-02-15',
        'preventivo' => 72000, 'oggi' => '2026-01-10 10:00:00']);
    $s['facciata'] = asqGestione($s, 'Facciata 2025', 'straordinaria', ['A' => 1000, 'B' => 0]);
    if ($o['cortile'] ?? false) {
        $s['cortile'] = asqGestione($s, 'Cortile', 'straordinaria', ['A' => 600, 'B' => 400]);
    }
    $test->travelTo('2026-11-20 10:00:00');
    if (($o['emetti'] ?? [1, 2]) !== []) {
        lcdEmetti($test, $s, $o['emetti'] ?? [1, 2], '2026-11-20');
    }
    $test->travelTo('2026-12-12 10:00:00');
    if (($o['acconto'] ?? '150.00') !== '') {
        asqVersa($test, $s, 'bianchi', $o['acconto'] ?? '150.00', $s['facciata']->id)->assertSessionHasNoErrors();
    }
    AccontiDellePersone::dimentica();

    return $s;
}

/** Il versamento dalla rotta della pagina, come «Registra l'acconto»: senza righe, con la gestione. */
function asqVersa($test, array $s, string $chi, string $importo, int $gestioneId, string $data = '2026-06-10', array $in = [])
{
    return $test->actingAs($test->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), $in + [
        'acconto' => true, 'pagante_id' => $s['persone'][$chi]->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => $data, 'importo_totale' => $importo,
        'descrizione' => 'Bonifico', 'gestione_id' => $gestioneId, 'dettaglio_pagamenti' => [],
    ]);
}

function asqSposta($test, array $s, string $chi, int $da, int $a, string $importo, array $in = [])
{
    return $test->actingAs($test->user)->from('/x')->post(route('admin.gestionale.anagrafiche.acconti.sposta', [$s['c'], $s['persone'][$chi]->id, $da]),
        $in + ['gestione_id' => $a, 'importo' => $importo, 'data' => '2026-12-12', 'nota' => null]);
}

function asqRimborsa($test, array $s, string $chi, int $gestioneId, string $importo, ?int $cassaId = null, array $in = [])
{
    return $test->actingAs($test->user)->from('/x')->post(route('admin.gestionale.anagrafiche.acconti.rimborsa', [$s['c'], $s['persone'][$chi]->id, $gestioneId]),
        $in + ['cassa_id' => $cassaId ?? $s['cassa']->id, 'importo' => $importo, 'data' => '2026-12-12', 'nota' => null]);
}

function asqSaldo(array $s, string $chi, int $gestioneId): int
{
    return app(AccontiDellePersone::class)->saldoDi((int) $s['c']->id, $s['persone'][$chi]->id, $gestioneId);
}

function asqStorna($test, array $s, int $scritturaId, array $in = [])
{
    return $test->actingAs($test->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.storno', [$s['c'], $scritturaId]), $in);
}

/** Le scritture di un tipo, dalla più vecchia, non cancellate. */
function asqScritture(string $tipo)
{
    return DB::table('scritture_contabili')->where('tipo_movimento', $tipo)->whereNull('deleted_at')->orderBy('id')->get();
}

function asqRighe(int $scritturaId): array
{
    return DB::table('righe_scritture as rs')->join('conti_contabili as cc', 'cc.id', '=', 'rs.conto_contabile_id')->where('rs.scrittura_id', $scritturaId)->orderBy('rs.id')
        ->get(['cc.ruolo', 'rs.tipo_riga', 'rs.importo', 'rs.anagrafica_id', 'rs.rata_id', 'rs.cassa_id'])
        ->map(fn ($r) => [$r->ruolo, $r->tipo_riga, (int) $r->importo, $r->anagrafica_id === null ? null : (int) $r->anagrafica_id, $r->rata_id === null ? null : (int) $r->rata_id, $r->cassa_id === null ? null : (int) $r->cassa_id])->all();
}

function asqIncassoDellAcconto(): int
{
    return (int) DB::table('scritture_contabili')->where('tipo_movimento', 'incasso_rata')->max('id');
}

/** Le righe dell'estratto conto di Bianchi, con i loro testi. */
function asqEstratto(array $s): \Illuminate\Support\Collection
{
    [$timeline] = app(EstrattoContoDellaPersona::class)->ledger($s['c'], $s['e'], $s['persone']['bianchi']->fresh());

    return collect($timeline);
}

function asqTesti($riga): string
{
    return (string) ($riga['dettagli'][0]['text'] ?? '');
}

// ───────────────────────────── La lettura «senza quote» ─────────────────────────────

it('«senza quote» nei cinque casi: la quota nel piano, i millesimi nella tabella, lo zero, nessuna titolarità, l\'ordinaria senza ancora il piano', function () {
    $s = asqCaso($this, ['acconto' => '']);
    $verdi = bstPersona($s['c'], 'verdi', $s['seq']);
    // L'ordinaria che continua l'anno dopo: Rossi ha la sua tabella, e nessun piano ancora.
    $nuova = asqGestione($s, 'Ordinaria 2027', 'ordinaria', ['A' => 500, 'B' => 500]);
    AccontiDellePersone::dimentica();
    $acconti = app(AccontiDellePersone::class);
    $c = (int) $s['c']->id;
    $bianchi = $s['persone']['bianchi']->id;
    $rossi = $s['persone']['rossi']->id;

    // 1. Ha una quota non nulla in un piano della gestione.
    expect($acconti->senzaQuote($c, $bianchi, $s['g']->id))->toBeFalse()
        // 2. Titolare di un'unità con millesimi nella tabella della gestione, e nessun piano.
        ->and($acconti->senzaQuote($c, $rossi, $s['facciata']->id))->toBeFalse()
        // 3. Titolare, ma con zero millesimi nella tabella della straordinaria.
        ->and($acconti->senzaQuote($c, $bianchi, $s['facciata']->id))->toBeTrue()
        // 4. Né titolare né quote.
        ->and($acconti->senzaQuote($c, $verdi->id, $s['g']->id))->toBeTrue()->and($acconti->senzaQuote($c, $verdi->id, $s['facciata']->id))->toBeTrue()
        // 5. L'ordinaria senza ancora il piano: il titolare non è «senza quote» (la sola quota nel piano lo direbbe).
        ->and($acconti->senzaQuote($c, $bianchi, $nuova->id))->toBeFalse();

    $mappa = $acconti->gestioniConQuote($c);
    expect($mappa[$bianchi])->toContain($s['g']->id)->toContain($nuova->id)->not->toContain($s['facciata']->id)
        ->and($mappa[$rossi])->toContain($s['facciata']->id)
        ->and(array_key_exists($verdi->id, $mappa))->toBeFalse()
        ->and($acconti->gestioniConQuote($c, [$bianchi]))->toBe([$bianchi => $mappa[$bianchi]])
        ->and($acconti->gestioniConQuote($c, []))->toBe([]);
});

it('un\'unità esclusa dalla tabella non dà quote', function () {
    $s = asqCaso($this, ['acconto' => '']);
    DB::table('quote_tabella')->where('immobile_id', $s['immobili']['A']->id)->whereIn('tabella_id', DB::table('tabelle')->where('nome', 'Tabella Facciata 2025')->pluck('id'))->update(['escluso' => true]);
    AccontiDellePersone::dimentica();

    expect(app(AccontiDellePersone::class)->senzaQuote((int) $s['c']->id, $s['persone']['rossi']->id, $s['facciata']->id))->toBeTrue();
});

it('l\'acconto di Bianchi nella Facciata si legge con senza_quote, utile e origine, e la frase si ferma alla data: nessuna rata lo scala', function () {
    $s = asqCaso($this);
    $righe = app(AccontiDellePersone::class)->dellaPersona((int) $s['c']->id, $s['persone']['bianchi']->id);

    expect($righe)->toHaveCount(1)
        ->and($righe[0])->toMatchArray(['gestione_id' => $s['facciata']->id, 'gestione' => 'Facciata 2025', 'saldo' => 15000, 'anno_dopo' => 0, 'utile' => 15000,
            'origine' => 'versamento', 'senza_quote' => true, 'data' => '2026-06-10', 'quanti' => 1])
        ->and($righe[0]['frase'])->toBe('Acconto € 150,00, versato il 10/06/2026');
    // Rossi, che ha quote lì, ha il suo acconto «con quote».
    asqVersa($this, $s, 'rossi', '40.00', $s['facciata']->id)->assertSessionHasNoErrors();
    AccontiDellePersone::dimentica();
    $rossi = app(AccontiDellePersone::class)->dellaPersona((int) $s['c']->id, $s['persone']['rossi']->id)[0];
    expect($rossi['senza_quote'])->toBeFalse()
        // Con le quote la frase dice da dove si scala; senza (Bianchi, sopra) si ferma alla data.
        ->and($rossi['frase'])->toBe('Acconto € 40,00, versato il 10/06/2026: da scalare dalla prima rata della gestione Facciata 2025');

    // La nota della registrazione, la riga dell'estratto conto e la ricevuta: «da scalare dalle rate» solo per chi ha quote.
    $incassi = \App\Models\Gestionale\ScritturaContabile::where('condominio_id', $s['c']->id)->where('tipo_movimento', 'incasso_rata')->where('gestione_id', $s['facciata']->id)->orderBy('id')->get();
    [$diBianchi, $diRossi] = [$incassi->first(), $incassi->last()];
    $nota = fn (\App\Models\Gestionale\ScritturaContabile $sc) => (string) DB::table('righe_scritture')->where('scrittura_id', $sc->id)->where('tipo_riga', 'avere')->value('note');
    $ricevuta = fn (\App\Models\Gestionale\ScritturaContabile $sc) => app(\App\Services\Gestionale\Ricevute\RicevutaIncasso::class)->per($sc)['acconto']['frase'];
    expect($nota($diBianchi))->toBe('Acconto nella gestione «Facciata 2025», dove non ha quote')
        ->and($nota($diRossi))->toBe('Acconto da scalare dalle rate della gestione «Facciata 2025»')
        ->and($ricevuta($diBianchi))->toBe('Acconto nella gestione Facciata 2025: € 150,00')
        ->and($ricevuta($diRossi))->toBe('Acconto, da scalare dalle rate della gestione Facciata 2025: € 40,00')
        ->and(asqTesti(asqEstratto($s)->firstWhere('scrittura_id', $diBianchi->id)))->toBe('Acconto nella gestione Facciata 2025, dove non ha quote');
});

// ───────────────────────────── Il GET della finestra ─────────────────────────────

it('il GET della finestra ha la forma del contratto: persona, acconto, destinazioni con le rate nell\'ordine, casse, oggi, rifiuto', function () {
    $s = asqCaso($this);
    $r1 = lcdRata($s, 1);
    $r2 = lcdRata($s, 2);

    $json = $this->actingAs($this->user)->getJson(route('admin.gestionale.anagrafiche.acconti.finestra', [$s['c'], $s['persone']['bianchi']->id, $s['facciata']->id]))->assertOk()->json();

    expect($json)->toBe([
        'persona'      => ['id' => $s['persone']['bianchi']->id, 'nome' => 'Bianchi'],
        'acconto'      => ['gestione_id' => $s['facciata']->id, 'gestione' => 'Facciata 2025', 'saldo' => 15000, 'anno_dopo' => 0, 'utile' => 15000,
            'data' => '2026-06-10', 'data_formattata' => '10/06/2026', 'senza_quote' => true, 'anno_seguente' => null],
        'destinazioni' => [[
            'gestione_id' => $s['g']->id, 'nome' => 'Riscaldamento', 'esercizio' => 'Esercizio 2026', 'rate_non_emesse' => true, 'rifiuto' => null, 'da_pagare' => 18000,
            'rate' => [
                ['rata_id' => $r1, 'rata_quote_id' => lcdQuota($s, 'bianchi', 1), 'numero' => 1, 'piano' => 'Riscaldamento', 'scadenza' => '2026-02-15', 'importo' => 9000, 'residuo' => 9000, 'pagata_dopo' => false],
                ['rata_id' => $r2, 'rata_quote_id' => lcdQuota($s, 'bianchi', 2), 'numero' => 2, 'piano' => 'Riscaldamento', 'scadenza' => '2026-03-15', 'importo' => 9000, 'residuo' => 9000, 'pagata_dopo' => false],
            ],
        ]],
        'casse'        => [['id' => $s['cassa']->id, 'nome' => 'Banca principale', 'tipo' => 'banca', 'saldo' => 15000]],
        'oggi'         => '2026-12-12',
        // Coda 1092: il giorno delle rate quando la finestra è letta con una data prima di oggi; senza, le rate di oggi.
        'alla'         => null,
        'rifiuto_sposta' => null,
    ]);
});

it('il GET dice perché non si sposta: nessun\'altra gestione con quote, o un versamento per l\'anno dopo', function () {
    $s = asqCaso($this);
    // Rossi non ha un'altra gestione: la Facciata è l'unica oltre al riscaldamento, dove ha quote; con un acconto nel riscaldamento non ha dove andare se escluso.
    $verdi = bstPersona($s['c'], 'verdi', $s['seq']);
    $s['persone']['verdi'] = $verdi;
    $this->actingAs($this->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), [
        'acconto' => true, 'pagante_id' => $verdi->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2026-06-10', 'importo_totale' => '30.00', 'descrizione' => 'Bonifico',
        'gestione_id' => $s['facciata']->id, 'dettaglio_pagamenti' => [],
    ])->assertSessionHasNoErrors();
    AccontiDellePersone::dimentica();

    $json = $this->actingAs($this->user)->getJson(route('admin.gestionale.anagrafiche.acconti.finestra', [$s['c'], $verdi->id, $s['facciata']->id]))->assertOk()->json();
    expect($json['destinazioni'])->toBe([])->and($json['rifiuto_sposta'])->toBe('Verdi non ha quote in nessun\'altra gestione aperta: puoi solo rimborsare.')
        ->and($json['acconto']['senza_quote'])->toBeTrue();
});

it('il GET di una persona di un altro condominio, o di una gestione senza acconto, è un 404', function () {
    $s = asqCaso($this);
    $altro = asqCaso($this, ['acconto' => '']);
    $estranea = $altro['persone']['rossi'];

    $this->actingAs($this->user)->getJson(route('admin.gestionale.anagrafiche.acconti.finestra', [$s['c'], $estranea->id, $s['facciata']->id]))->assertNotFound();
    $this->actingAs($this->user)->getJson(route('admin.gestionale.anagrafiche.acconti.finestra', [$s['c'], $s['persone']['rossi']->id, $s['facciata']->id]))->assertNotFound();
    $this->actingAs($this->user)->getJson(route('admin.gestionale.anagrafiche.acconti.finestra', [$s['c'], $s['persone']['bianchi']->id, $altro['facciata']->id]))->assertNotFound();
    $this->actingAs($this->user)->post(route('admin.gestionale.anagrafiche.acconti.sposta', [$s['c'], $estranea->id, $s['facciata']->id]),
        ['gestione_id' => $s['g']->id, 'importo' => '10,00', 'data' => '2026-12-12'])->assertNotFound();
    $this->actingAs($this->user)->post(route('admin.gestionale.anagrafiche.acconti.rimborsa', [$s['c'], $estranea->id, $s['facciata']->id]),
        ['cassa_id' => $s['cassa']->id, 'importo' => '10,00', 'data' => '2026-12-12'])->assertNotFound();
});

// ───────────────────────────── «Sposta» sulle rate (2a) ─────────────────────────────

it('2a: € 150,00 pagano la rata 1 per € 90,00 e la rata 2 per € 60,00, e restano € 30,00 da pagare; una scrittura nella Facciata', function () {
    $s = asqCaso($this);
    $prima = DB::table('scritture_contabili')->count();

    asqSposta($this, $s, 'bianchi', $s['facciata']->id, $s['g']->id, '150,00', ['nota' => 'Prova'])->assertSessionHasNoErrors()->assertRedirect();

    $sp = asqScritture('spostamento_acconto');
    expect($sp)->toHaveCount(1)->and(DB::table('scritture_contabili')->count())->toBe($prima + 1)
        ->and((int) $sp[0]->gestione_id)->toBe($s['facciata']->id)->and($sp[0]->scrittura_padre_id)->toBeNull()->and(substr((string) $sp[0]->numero_protocollo, 0, 3))->toBe('SPA')
        ->and(substr((string) $sp[0]->data_competenza, 0, 10))->toBe('2026-12-12')
        ->and(asqRighe((int) $sp[0]->id))->toBe([
            ['anticipi_condomini', 'dare', 15000, $s['persone']['bianchi']->id, null, null],
            ['crediti_condomini', 'avere', 9000, $s['persone']['bianchi']->id, lcdRata($s, 1), null],
            ['crediti_condomini', 'avere', 6000, $s['persone']['bianchi']->id, lcdRata($s, 2), null],
        ]);
    $q1 = DB::table('rate_quote')->where('id', lcdQuota($s, 'bianchi', 1))->first();
    $q2 = DB::table('rate_quote')->where('id', lcdQuota($s, 'bianchi', 2))->first();
    expect((int) $q1->importo_pagato)->toBe(9000)->and($q1->stato)->toBe('pagata')
        ->and((int) $q2->importo_pagato)->toBe(6000)->and($q2->stato)->toBe('parzialmente_pagata')
        ->and(DB::table('quota_scrittura')->where('scrittura_contabile_id', $sp[0]->id)->count())->toBe(2)
        ->and(asqSaldo($s, 'bianchi', $s['facciata']->id))->toBe(0)
        // La banca non si è mossa: l'acconto non è denaro che entra o esce.
        ->and(app(\App\Services\Gestionale\SaldoCassaService::class)->saldoDisponibile($s['cassa']))->toBe(15000);

    // La finestra ora dice che alla rata 2 restano € 30,00.
    $dest = app(\App\Services\Gestionale\DestinazioniDellAcconto::class)->rateDaPagare((int) $s['c']->id, $s['persone']['bianchi']->id, $s['g']->id);
    expect(array_column($dest, 'residuo'))->toBe([3000]);
});

it('2a: una rata si paga fino a quanto resta davvero da pagare, con la quota a credito della stessa rata tolta (scettico, 3)', function () {
    $s = asqCaso($this);
    $bianchi = $s['persone']['bianchi']->id;
    $prima = app(\App\Services\Gestionale\DestinazioniDellAcconto::class)->rateDaPagare((int) $s['c']->id, $bianchi, $s['g']->id);
    $rata1 = $prima[0];
    // Una quota a credito di − € 40,00 nella rata 1, come la lascia un credito portato: la rata ha da pagare € 40,00 in meno.
    $credito = \App\Models\Gestionale\RataQuote::find($rata1['rata_quote_id'])->replicate();
    $credito->fill(['importo' => -4000, 'importo_pagato' => 0, 'scrittura_contabile_id' => null])->save();

    $dopo = app(\App\Services\Gestionale\DestinazioniDellAcconto::class)->rateDaPagare((int) $s['c']->id, $bianchi, $s['g']->id);
    expect($dopo[0]['rata_quote_id'])->toBe($rata1['rata_quote_id'])->and($dopo[0]['residuo'])->toBe($rata1['residuo'] - 4000)
        ->and(array_sum(array_column($dopo, 'residuo')))->toBe(array_sum(array_column($prima, 'residuo')) - 4000);
});

it('2a: l\'importo oltre quanto resta da pagare si rifiuta, con la frase, e non scrive niente', function () {
    $s = asqCaso($this, ['acconto' => '250.00']);
    $prima = [DB::table('scritture_contabili')->count(), DB::table('righe_scritture')->count()];

    asqSposta($this, $s, 'bianchi', $s['facciata']->id, $s['g']->id, '200,00')
        ->assertSessionHasErrors(['acconto' => 'In Riscaldamento Bianchi ha da pagare € 180,00: non puoi spostare di più. Il resto dell\'acconto resta nella gestione Facciata 2025.']);

    expect([DB::table('scritture_contabili')->count(), DB::table('righe_scritture')->count()])->toBe($prima)->and(asqSaldo($s, 'bianchi', $s['facciata']->id))->toBe(25000);
    // E fino a quanto resta da pagare si può: € 180,00, il resto dell'acconto rimane lì.
    asqSposta($this, $s, 'bianchi', $s['facciata']->id, $s['g']->id, '180,00')->assertSessionHasNoErrors();
    expect(asqSaldo($s, 'bianchi', $s['facciata']->id))->toBe(7000);
});

it('con le rate non ancora emesse lo spostamento si rifiuta: prima si emettono', function () {
    $s = asqCaso($this, ['emetti' => []]);

    asqSposta($this, $s, 'bianchi', $s['facciata']->id, $s['g']->id, '100,00')
        ->assertSessionHasErrors(['acconto' => 'In Riscaldamento Bianchi ha rate non ancora emesse: emettile prima, poi sposta l\'acconto.']);

    expect(asqScritture('spostamento_acconto'))->toHaveCount(0)->and(asqSaldo($s, 'bianchi', $s['facciata']->id))->toBe(15000);
    $json = $this->actingAs($this->user)->getJson(route('admin.gestionale.anagrafiche.acconti.finestra', [$s['c'], $s['persone']['bianchi']->id, $s['facciata']->id]))->json();
    expect($json['destinazioni'][0])->toMatchArray(['rate_non_emesse' => true, 'rifiuto' => 'In Riscaldamento Bianchi ha rate non ancora emesse: emettile prima, poi sposta l\'acconto.', 'da_pagare' => 0, 'rate' => []]);
});

it('le altre regole dello spostamento: oltre l\'acconto, una gestione senza quote, la data futura, l\'importo a zero', function () {
    $s = asqCaso($this, ['cortile' => true]);

    asqSposta($this, $s, 'bianchi', $s['facciata']->id, $s['g']->id, '151,00')
        ->assertSessionHasErrors(['acconto' => 'Puoi spostare al massimo € 150,00: è quanto resta dell\'acconto di Bianchi nella Facciata 2025.']);
    // Rossi ha quote nel Cortile, Bianchi pure: ma verso la gestione di partenza stessa non si va, e verso una gestione senza quote nemmeno.
    // Una causa per frase (Coda 1088).
    asqSposta($this, $s, 'bianchi', $s['facciata']->id, $s['facciata']->id, '10,00')
        ->assertSessionHasErrors(['acconto' => 'L\'acconto è già nella Facciata 2025: scegli un\'altra gestione.']);
    $senza = asqGestione($s, 'Garage', 'straordinaria', ['A' => 300]);
    asqSposta($this, $s, 'bianchi', $s['facciata']->id, $senza->id, '10,00')
        ->assertSessionHasErrors(['acconto' => 'Bianchi non ha quote in Garage: l\'acconto si sposta solo dove ha delle rate. Scegli una delle gestioni che la finestra propone.']);
    // Il Cortile spento dopo che la finestra si è aperta: Bianchi ci ha quote, ma la gestione non riceve più niente.
    $s['cortile']->update(['attiva' => false]);
    asqSposta($this, $s, 'bianchi', $s['facciata']->id, $s['cortile']->id, '10,00')
        ->assertSessionHasErrors(['acconto' => 'Cortile non riceve più niente: è spenta. Ricarica la finestra «Sposta l\'acconto» e scegli una delle gestioni che propone.']);
    $s['cortile']->update(['attiva' => true]);
    asqSposta($this, $s, 'bianchi', $s['facciata']->id, $s['cortile']->id, '10,00', ['data' => '2027-01-05'])->assertSessionHasErrors('data');
    asqSposta($this, $s, 'bianchi', $s['facciata']->id, $s['cortile']->id, '0,00')->assertSessionHasErrors('importo');
    expect(asqScritture('spostamento_acconto'))->toHaveCount(0);
});

it('senza il conto di sistema «Anticipi da Condomini» «Sposta» e «Rimborsa» lo dicono, con chi lo ripristina, e non scrivono niente (Coda 1088)', function () {
    $s = asqCaso($this, ['cortile' => true]);
    $prima = DB::table('scritture_contabili')->count();
    DB::table('conti_contabili')->where('condominio_id', $s['c']->id)->where('ruolo', \App\Services\Gestionale\AccontiDellePersone::RUOLO)->update(['deleted_at' => now()]);
    $frase = 'Manca il conto di sistema «Anticipi da Condomini» (2101): senza, l\'acconto non ha il conto da cui uscire. Dalle pagine del programma non si ricrea: '
        . 'va ripristinato da chi gestisce l\'installazione.';

    asqSposta($this, $s, 'bianchi', $s['facciata']->id, $s['cortile']->id, '10,00')->assertSessionHasErrors(['acconto' => $frase]);
    asqRimborsa($this, $s, 'bianchi', $s['facciata']->id, '10,00')->assertSessionHasErrors(['acconto' => $frase]);
    expect(DB::table('scritture_contabili')->count())->toBe($prima)
        ->and(\App\Services\Gestionale\AccontiDellePersone::FRASE_SENZA_CREDITI)->toBe('Manca il conto di sistema «Crediti verso Condomini» (1101): senza, la rata non ha il conto da cui prendere il credito. Il programma lo ricrea '
            . 'quando si apre una pagina del gestionale, e qui non c\'è riuscito: va ripristinato da chi gestisce l\'installazione.');
});

// ───────────────────────────── «Sposta» e resta acconto (2b) ─────────────────────────────

it('2b: l\'acconto resta un acconto nel Cortile: saldo Facciata 0, saldo Cortile € 150,00, due scritture legate dal padre, la banca ferma', function () {
    $s = asqCaso($this, ['cortile' => true]);

    asqSposta($this, $s, 'bianchi', $s['facciata']->id, $s['cortile']->id, '150,00')->assertSessionHasNoErrors()->assertRedirect();

    $sp = asqScritture('spostamento_acconto');
    $out = $sp[0];
    $in = $sp[1];
    $bianchi = $s['persone']['bianchi']->id;
    expect($sp)->toHaveCount(2)
        ->and((int) $out->gestione_id)->toBe($s['facciata']->id)->and($out->scrittura_padre_id)->toBeNull()
        ->and((int) $in->gestione_id)->toBe($s['cortile']->id)->and((int) $in->scrittura_padre_id)->toBe((int) $out->id)
        ->and(substr((string) $out->data_competenza, 0, 10))->toBe(substr((string) $in->data_competenza, 0, 10))->and((int) $out->esercizio_id)->toBe((int) $in->esercizio_id)
        ->and(asqRighe((int) $out->id))->toBe([['anticipi_condomini', 'dare', 15000, $bianchi, null, null], ['banca', 'avere', 15000, null, null, $s['cassa']->id]])
        ->and(asqRighe((int) $in->id))->toBe([['banca', 'dare', 15000, null, null, $s['cassa']->id], ['anticipi_condomini', 'avere', 15000, $bianchi, null, null]])
        ->and(asqSaldo($s, 'bianchi', $s['facciata']->id))->toBe(0)->and(asqSaldo($s, 'bianchi', $s['cortile']->id))->toBe(15000)
        ->and(app(\App\Services\Gestionale\SaldoCassaService::class)->saldoDisponibile($s['cassa']))->toBe(15000)
        // Né entrata né uscita di cassa per il tipo.
        ->and(\App\Enums\TipoMovimentoContabile::SPOSTAMENTO_ACCONTO->isEntrataCassa() || \App\Enums\TipoMovimentoContabile::SPOSTAMENTO_ACCONTO->isUscitaCassa())->toBeFalse()
        ->and(\App\Enums\TipoMovimentoContabile::SPOSTAMENTO_ACCONTO->label())->toBe('Spostamento di acconto');

    // Nel Cortile l'acconto ha la sua frase, con la data e la gestione di provenienza.
    $righe = app(AccontiDellePersone::class)->dellaPersona((int) $s['c']->id, $bianchi);
    expect($righe)->toHaveCount(1)->and($righe[0])->toMatchArray(['gestione' => 'Cortile', 'saldo' => 15000, 'origine' => 'spostamento', 'senza_quote' => false, 'data' => '2026-12-12'])
        ->and($righe[0]['frase'])->toBe('Acconto € 150,00, spostato dalla gestione Facciata 2025 il 12/12/2026');
});

it('2b: la cassa è quella dell\'ultimo incasso dell\'acconto, non un\'altra banca', function () {
    $s = asqCaso($this, ['cortile' => true, 'acconto' => '']);
    $conto = ContoContabile::create(['condominio_id' => $s['c']->id, 'codice' => '10.15', 'nome' => 'Banca due', 'tipo' => 'attivo', 'ruolo' => 'banca', 'categoria' => 'liquidita']);
    $due = Cassa::create(['condominio_id' => $s['c']->id, 'conto_contabile_id' => $conto->id, 'nome' => 'Banca due', 'tipo' => 'banca', 'attiva' => true, 'saldo_iniziale' => 0]);
    $this->actingAs($this->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), [
        'acconto' => true, 'pagante_id' => $s['persone']['bianchi']->id, 'cassa_id' => $due->id, 'data_pagamento' => '2026-06-10', 'importo_totale' => '70.00',
        'descrizione' => 'Bonifico', 'gestione_id' => $s['facciata']->id, 'dettaglio_pagamenti' => [],
    ])->assertSessionHasNoErrors();
    AccontiDellePersone::dimentica();

    asqSposta($this, $s, 'bianchi', $s['facciata']->id, $s['cortile']->id, '70,00')->assertSessionHasNoErrors();

    expect(asqRighe((int) asqScritture('spostamento_acconto')[0]->id)[1][5])->toBe((int) $due->id);
});

// ───────────────────────────── L'acconto per l'anno dopo ─────────────────────────────

/** Bianchi nella «Gestione ordinaria» (dove non ha quote): € 100,00 di acconto di sempre e € 50,00 per le rate dell'anno dopo. */
function asqConAnnoDopo($test): array
{
    $s = asqCaso($test, ['acconto' => '']);
    asqVersa($test, $s, 'bianchi', '100.00', $s['ordinaria']->id)->assertSessionHasNoErrors();
    asqVersa($test, $s, 'bianchi', '50.00', $s['ordinaria']->id, '2026-12-10', ['acconto_anno_dopo' => true])->assertSessionHasNoErrors();
    AccontiDellePersone::dimentica();

    return $s;
}

it('l\'anno dopo: «Sposta» rifiuta se l\'acconto è tutto per l\'anno dopo, e altrimenti sposta al massimo la parte utile', function () {
    $s = asqConAnnoDopo($this);
    $o = $s['ordinaria']->id;
    expect(app(AccontiDellePersone::class)->dellaPersona((int) $s['c']->id, $s['persone']['bianchi']->id)[0])->toMatchArray(['saldo' => 15000, 'anno_dopo' => 5000, 'utile' => 10000]);

    asqSposta($this, $s, 'bianchi', $o, $s['g']->id, '120,00')
        ->assertSessionHasErrors(['acconto' => 'Puoi spostare al massimo € 100,00: è quanto resta dell\'acconto di Bianchi nella Gestione ordinaria.']);
    asqSposta($this, $s, 'bianchi', $o, $s['g']->id, '100,00')->assertSessionHasNoErrors();

    $dopo = app(AccontiDellePersone::class)->dellaPersona((int) $s['c']->id, $s['persone']['bianchi']->id)[0];
    expect($dopo)->toMatchArray(['saldo' => 5000, 'anno_dopo' => 5000, 'utile' => 0]);
    asqSposta($this, $s, 'bianchi', $o, $s['g']->id, '10,00')
        ->assertSessionHasErrors(['acconto' => 'È un versamento per le rate dell\'anno dopo: si può solo rimborsare.']);
    $json = $this->actingAs($this->user)->getJson(route('admin.gestionale.anagrafiche.acconti.finestra', [$s['c'], $s['persone']['bianchi']->id, $o]))->json();
    expect($json['rifiuto_sposta'])->toBe('È un versamento per le rate dell\'anno dopo: si può solo rimborsare.')->and($json['acconto']['utile'])->toBe(0);
});

it('l\'anno dopo: «Rimborsa» con la divisione proposta prende prima la parte normale, poi quella per l\'anno dopo con il segno; l\'utile non sparisce', function () {
    $s = asqConAnnoDopo($this);
    $o = $s['ordinaria']->id;
    $acconti = app(AccontiDellePersone::class);

    // Con tutte e due le parti la finestra manda sempre «di cui per il 2027» (decisione 1365 (2)): qui la divisione che propone, prima l'utile.
    // Fino alla parte utile: una scrittura, senza il segno.
    asqRimborsa($this, $s, 'bianchi', $o, '60,00', null, ['di_cui_anno_dopo' => '0,00'])->assertSessionHasNoErrors();
    $r = asqScritture('rimborso_condomino');
    expect($r)->toHaveCount(1)->and((bool) $r[0]->acconto_anno_dopo)->toBeFalse();
    AccontiDellePersone::dimentica();
    $l = $acconti->dellaPersona((int) $s['c']->id, $s['persone']['bianchi']->id)[0];
    expect($l)->toMatchArray(['saldo' => 9000, 'anno_dopo' => 5000, 'utile' => 4000])
        // L'emissione di una rata del 2026 vede solo l'utile: l'anno dopo resta fuori e l'utile non sparisce.
        ->and($acconti->saldoUtilePerLEmissione((int) $s['c']->id, $s['persone']['bianchi']->id, $o, (int) $s['e']->id))->toBe(4000);

    // Oltre la parte utile: due scritture, la seconda con il segno. La proposta: € 40,00 dall'utile, € 20,00 da quello per il 2027.
    asqRimborsa($this, $s, 'bianchi', $o, '60,00', null, ['di_cui_anno_dopo' => '20,00'])->assertSessionHasNoErrors();
    $r = asqScritture('rimborso_condomino');
    expect($r)->toHaveCount(3)->and((bool) $r[1]->acconto_anno_dopo)->toBeFalse()->and((bool) $r[2]->acconto_anno_dopo)->toBeTrue()
        ->and(asqRighe((int) $r[1]->id)[0])->toBe(['anticipi_condomini', 'dare', 4000, $s['persone']['bianchi']->id, null, null])
        ->and(asqRighe((int) $r[2]->id)[0])->toBe(['anticipi_condomini', 'dare', 2000, $s['persone']['bianchi']->id, null, null]);
    AccontiDellePersone::dimentica();
    expect($acconti->dellaPersona((int) $s['c']->id, $s['persone']['bianchi']->id)[0])->toMatchArray(['saldo' => 3000, 'anno_dopo' => 3000, 'utile' => 0]);
});

// ───────────────────────────── «Rimborsa» ─────────────────────────────

it('«Rimborsa» parziale: € 80,00 escono dalla banca, l\'acconto scende a € 70,00, una scrittura rimborso_condomino con la riga di cassa senza persona', function () {
    $s = asqCaso($this);

    asqRimborsa($this, $s, 'bianchi', $s['facciata']->id, '80,00', null, ['nota' => 'Bonifico di ritorno'])->assertSessionHasNoErrors()->assertRedirect();

    $r = asqScritture('rimborso_condomino');
    expect($r)->toHaveCount(1)->and((int) $r[0]->gestione_id)->toBe($s['facciata']->id)->and((bool) $r[0]->acconto_anno_dopo)->toBeFalse()
        ->and(substr((string) $r[0]->numero_protocollo, 0, 3))->toBe('RMB')->and($r[0]->descrizione)->toBe('Bonifico di ritorno')
        ->and(asqRighe((int) $r[0]->id))->toBe([['anticipi_condomini', 'dare', 8000, $s['persone']['bianchi']->id, null, null], ['banca', 'avere', 8000, null, null, $s['cassa']->id]])
        ->and(asqSaldo($s, 'bianchi', $s['facciata']->id))->toBe(7000)
        ->and(app(\App\Services\Gestionale\SaldoCassaService::class)->saldoDisponibile($s['cassa']))->toBe(7000)
        ->and(DB::table('quota_scrittura')->where('scrittura_contabile_id', $r[0]->id)->count())->toBe(0);
    // La frase dice ancora il versamento di prima, per l'importo che resta.
    expect(app(AccontiDellePersone::class)->dellaPersona((int) $s['c']->id, $s['persone']['bianchi']->id)[0]['frase'])
        ->toBe('Acconto € 70,00, versato il 10/06/2026');
});

it('«Rimborsa» totale: l\'acconto sparisce dalla lettura', function () {
    $s = asqCaso($this);

    asqRimborsa($this, $s, 'bianchi', $s['facciata']->id, '150,00')->assertSessionHasNoErrors();

    expect(asqSaldo($s, 'bianchi', $s['facciata']->id))->toBe(0)->and(app(AccontiDellePersone::class)->dellaPersona((int) $s['c']->id, $s['persone']['bianchi']->id))->toBe([])
        ->and(app(\App\Services\Gestionale\SaldoCassaService::class)->saldoDisponibile($s['cassa']))->toBe(0);
});

it('«Rimborsa» oltre il saldo, con l\'importo a zero o con una cassa che non è del condominio: si rifiuta senza scrivere', function () {
    $s = asqCaso($this);
    $altro = asqCaso($this, ['acconto' => '']);
    $prima = DB::table('scritture_contabili')->count();

    asqRimborsa($this, $s, 'bianchi', $s['facciata']->id, '150,01')
        ->assertSessionHasErrors(['importo' => 'Puoi rimborsare al massimo € 150,00: è quanto resta dell\'acconto di Bianchi nella Facciata 2025.']);
    asqRimborsa($this, $s, 'bianchi', $s['facciata']->id, '0,00')->assertSessionHasErrors('importo');
    asqRimborsa($this, $s, 'bianchi', $s['facciata']->id, '10,00', $altro['cassa']->id)->assertSessionHasErrors(['cassa_id' => 'La cassa scelta non è di questo condominio.']);
    // Anche «Sposta» verso una gestione di un altro condominio si ferma già nel modulo (la lente sicurezza della chiusura della beta).
    asqSposta($this, $s, 'bianchi', $s['facciata']->id, $altro['g']->id, '10,00')->assertSessionHasErrors(['gestione_id' => 'La gestione scelta non è di questo condominio.']);

    expect(DB::table('scritture_contabili')->count())->toBe($prima);
});

it('«Rimborsa» con la cassa che non ha la capienza: si rifiuta con la frase', function () {
    $s = asqCaso($this);
    $conto = ContoContabile::create(['condominio_id' => $s['c']->id, 'codice' => '10.16', 'nome' => 'Banca vuota', 'tipo' => 'attivo', 'ruolo' => 'banca', 'categoria' => 'liquidita']);
    $vuota = Cassa::create(['condominio_id' => $s['c']->id, 'conto_contabile_id' => $conto->id, 'nome' => 'Banca vuota', 'tipo' => 'banca', 'attiva' => true, 'saldo_iniziale' => 0]);

    asqRimborsa($this, $s, 'bianchi', $s['facciata']->id, '50,00', $vuota->id)
        ->assertSessionHasErrors(['cassa_id' => 'La cassa «Banca vuota» ha € 0,00: non basta per rimborsare € 50,00.']);

    expect(asqScritture('rimborso_condomino'))->toHaveCount(0)->and(asqSaldo($s, 'bianchi', $s['facciata']->id))->toBe(15000);
});

it('il doppio invio: il secondo rimborso dello stesso acconto trova il saldo già a zero e si rifiuta', function () {
    $s = asqCaso($this);

    asqRimborsa($this, $s, 'bianchi', $s['facciata']->id, '150,00')->assertSessionHasNoErrors();
    asqRimborsa($this, $s, 'bianchi', $s['facciata']->id, '150,00')->assertSessionHasErrors(['acconto']);
    // E il doppio invio dello spostamento.
    $t = asqCaso($this, ['cortile' => true]);
    asqSposta($this, $t, 'bianchi', $t['facciata']->id, $t['cortile']->id, '150,00')->assertSessionHasNoErrors();
    asqSposta($this, $t, 'bianchi', $t['facciata']->id, $t['cortile']->id, '150,00')->assertSessionHasErrors(['acconto']);

    expect(asqScritture('rimborso_condomino'))->toHaveCount(1)->and(asqScritture('spostamento_acconto'))->toHaveCount(2);
});

it('l\'esercizio da aprire si rifiuta come per il rimborso di oggi: con la sua frase, come errore del modulo', function () {
    $s = asqCaso($this);
    $this->travelTo('2027-01-15 10:00:00');

    $r = asqRimborsa($this, $s, 'bianchi', $s['facciata']->id, '10,00', null, ['data' => '2027-01-15']);
    $r->assertSessionHasErrors();

    expect(asqScritture('rimborso_condomino'))->toHaveCount(0);
});

// ───────────────────────────── Lo storno ─────────────────────────────

it('lo storno di 2a toglie i pagamenti delle quote, le rate tornano da pagare e l\'acconto torna nella Facciata', function () {
    $s = asqCaso($this);
    asqSposta($this, $s, 'bianchi', $s['facciata']->id, $s['g']->id, '150,00')->assertSessionHasNoErrors();
    $sp = asqScritture('spostamento_acconto')[0];

    // La conferma dice che cosa farà.
    $anteprima = $this->actingAs($this->user)->getJson(route('admin.gestionale.movimenti-rate.storno.anteprima', [$s['c'], $sp->id]))->assertOk()->json();
    expect($anteprima['scalo'])->toBe(['frase' => 'Con lo storno l\'acconto torna nella gestione Facciata 2025 e le rate 1, 2 tornano da pagare.', 'blocca' => false]);

    asqStorna($this, $s, (int) $sp->id)->assertSessionHasNoErrors();

    $q1 = DB::table('rate_quote')->where('id', lcdQuota($s, 'bianchi', 1))->first();
    $q2 = DB::table('rate_quote')->where('id', lcdQuota($s, 'bianchi', 2))->first();
    expect((int) $q1->importo_pagato)->toBe(0)->and($q1->stato)->toBe('da_pagare')->and((int) $q2->importo_pagato)->toBe(0)->and($q2->stato)->toBe('da_pagare')
        ->and(asqSaldo($s, 'bianchi', $s['facciata']->id))->toBe(15000)
        ->and(DB::table('scritture_contabili')->where('id', $sp->id)->value('stato'))->toBe('annullata')
        ->and(DB::table('scritture_contabili')->where('scrittura_padre_id', $sp->id)->where('tipo_movimento', 'rettifica')->count())->toBe(1);
    // Il secondo «Storna» dice che è già stornato.
    asqStorna($this, $s, (int) $sp->id);
    expect(session('message')['message'])->toContain('già stornato');
});

it('lo storno di 2b rovescia S_out e S_in insieme: l\'acconto torna nella Facciata, il Cortile resta a zero', function () {
    $s = asqCaso($this, ['cortile' => true]);
    asqSposta($this, $s, 'bianchi', $s['facciata']->id, $s['cortile']->id, '150,00')->assertSessionHasNoErrors();
    [$out, $in] = asqScritture('spostamento_acconto')->all();

    asqStorna($this, $s, (int) $out->id)->assertSessionHasNoErrors();

    expect(asqSaldo($s, 'bianchi', $s['facciata']->id))->toBe(15000)->and(asqSaldo($s, 'bianchi', $s['cortile']->id))->toBe(0)
        ->and(DB::table('scritture_contabili')->whereIn('id', [$out->id, $in->id])->pluck('stato')->unique()->all())->toBe(['annullata'])
        ->and(DB::table('scritture_contabili')->where('tipo_movimento', 'rettifica')->whereIn('scrittura_padre_id', [$out->id, $in->id])->count())->toBe(2)
        ->and(app(\App\Services\Gestionale\SaldoCassaService::class)->saldoDisponibile($s['cassa']))->toBe(15000);
    // La figlia da sola non si storna.
    asqStorna($this, $s, (int) $in->id)->assertForbidden();
});

it('lo storno di 2b si rifiuta se l\'acconto arrivato nel Cortile non c\'è più per intero', function () {
    $s = asqCaso($this, ['cortile' => true]);
    asqSposta($this, $s, 'bianchi', $s['facciata']->id, $s['cortile']->id, '150,00')->assertSessionHasNoErrors();
    asqRimborsa($this, $s, 'bianchi', $s['cortile']->id, '40,00')->assertSessionHasNoErrors();
    $out = asqScritture('spostamento_acconto')[0];

    $anteprima = $this->actingAs($this->user)->getJson(route('admin.gestionale.movimenti-rate.storno.anteprima', [$s['c'], $out->id]))->json();
    asqStorna($this, $s, (int) $out->id);

    expect($anteprima['scalo']['blocca'])->toBeTrue()->and($anteprima['scalo']['frase'])->toContain('non c\'è più per intero')
        ->and(session('message')['message'])->toContain('non c\'è più per intero')
        ->and(DB::table('scritture_contabili')->where('id', $out->id)->value('stato'))->toBe('registrata')
        ->and(asqSaldo($s, 'bianchi', $s['cortile']->id))->toBe(11000);
});

it('lo storno del rimborso dell\'acconto lo rimette com\'era, senza quota', function () {
    $s = asqCaso($this);
    asqRimborsa($this, $s, 'bianchi', $s['facciata']->id, '150,00')->assertSessionHasNoErrors();
    $r = asqScritture('rimborso_condomino')[0];

    asqStorna($this, $s, (int) $r->id)->assertSessionHasNoErrors();

    expect(asqSaldo($s, 'bianchi', $s['facciata']->id))->toBe(15000)->and(DB::table('scritture_contabili')->where('id', $r->id)->value('stato'))->toBe('annullata')
        ->and(app(\App\Services\Gestionale\SaldoCassaService::class)->saldoDisponibile($s['cassa']))->toBe(15000);
});

it('lo storno dell\'incasso di un acconto già spostato (2a o 2b) si rifiuta con la frase, nella conferma e nell\'esecuzione', function () {
    foreach (['rate', 'acconto'] as $strada) {
        $s = asqCaso($this, ['cortile' => true]);
        $incasso = asqIncassoDellAcconto();
        $rettifiche = DB::table('scritture_contabili')->where('tipo_movimento', 'rettifica')->count();
        asqSposta($this, $s, 'bianchi', $s['facciata']->id, $strada === 'rate' ? $s['g']->id : $s['cortile']->id, '150,00')->assertSessionHasNoErrors();
        $frase = 'L\'acconto di Bianchi nella gestione Facciata 2025 è già stato spostato o rimborsato: annulla prima lo spostamento o il rimborso dall\'estratto conto, poi storna l\'incasso.';

        $anteprima = $this->actingAs($this->user)->getJson(route('admin.gestionale.movimenti-rate.storno.anteprima', [$s['c'], $incasso]))->json();
        asqStorna($this, $s, $incasso, stornoVersamentoTornato());

        expect($anteprima['scalo'])->toBe(['frase' => $frase, 'blocca' => true])->and(session('message')['message'])->toBe($frase)
            ->and(DB::table('scritture_contabili')->where('id', $incasso)->value('stato'))->toBe('registrata')
            ->and(DB::table('scritture_contabili')->where('tipo_movimento', 'rettifica')->count())->toBe($rettifiche);

        // Annullato lo spostamento, lo storno dell'incasso passa.
        asqStorna($this, $s, (int) asqScritture('spostamento_acconto')->whereNull('scrittura_padre_id')->last()->id)->assertSessionHasNoErrors();
        asqStorna($this, $s, $incasso, stornoVersamentoTornato())->assertSessionHasNoErrors();
        expect(DB::table('scritture_contabili')->where('id', $incasso)->value('stato'))->toBe('annullata')->and(asqSaldo($s, 'bianchi', $s['facciata']->id))->toBe(0);
    }
});

it('lo storno dell\'incasso di un acconto già rimborsato (anche in parte) si rifiuta con la frase', function () {
    $s = asqCaso($this);
    $incasso = asqIncassoDellAcconto();
    asqRimborsa($this, $s, 'bianchi', $s['facciata']->id, '30,00')->assertSessionHasNoErrors();

    $anteprima = $this->actingAs($this->user)->getJson(route('admin.gestionale.movimenti-rate.storno.anteprima', [$s['c'], $incasso]))->json();
    asqStorna($this, $s, $incasso, stornoVersamentoTornato());

    expect($anteprima['scalo']['blocca'])->toBeTrue()->and(session('message')['message'])->toContain('è già stato spostato o rimborsato')
        ->and(DB::table('scritture_contabili')->where('id', $incasso)->value('stato'))->toBe('registrata');
    // Rimborso annullato: lo storno dell'incasso passa.
    asqStorna($this, $s, (int) asqScritture('rimborso_condomino')[0]->id)->assertSessionHasNoErrors();
    asqStorna($this, $s, $incasso, stornoVersamentoTornato())->assertSessionHasNoErrors();
    expect(asqSaldo($s, 'bianchi', $s['facciata']->id))->toBe(0);
});

// ───────────────────────────── L'estratto conto ─────────────────────────────

it('l\'estratto conto dice lo spostamento sulle rate, con «Storna» sulla riga dell\'acconto e mai «Acconto scalato dalla rata»', function () {
    $s = asqCaso($this);
    asqSposta($this, $s, 'bianchi', $s['facciata']->id, $s['g']->id, '150,00')->assertSessionHasNoErrors();
    $sp = asqScritture('spostamento_acconto')[0];

    $righe = asqEstratto($s)->where('scrittura_id', $sp->id)->values();
    $testi = $righe->map(fn ($r) => asqTesti($r))->implode(' || ');

    expect($righe)->toHaveCount(3)->and($testi)->toContain('Acconto spostato dalla gestione Facciata 2025 sulla rata n. 1 (Scad. 15/02/2026)')
        ->toContain('Acconto spostato dalla gestione Facciata 2025 sulla rata n. 2 (Scad. 15/03/2026)')->toContain('Acconto spostato dalla gestione Facciata 2025 a pagare le rate di un\'altra gestione')
        ->not->toContain('Acconto scalato dalla rata')
        ->and($righe->where('stornabile', true))->toHaveCount(1)->and($righe->firstWhere('stornabile', true)['dare'])->toBe(15000)
        // Il pulsante della riga sa che cosa storna: «Storna lo spostamento», non «Storna il rimborso».
        ->and($righe->firstWhere('stornabile', true)['storno_di'])->toBe('spostamento');

    // Stornato, la riga dice ancora da dove è partito: la rettifica dello storno non è «l'altra gestione» dello spostamento.
    asqStorna($this, $s, (int) $sp->id)->assertSessionHasNoErrors();
    $dopo = asqEstratto($s)->where('scrittura_id', $sp->id)->map(fn ($r) => asqTesti($r))->implode(' || ');
    expect($dopo)->toContain('Acconto spostato dalla gestione Facciata 2025 a pagare le rate di un\'altra gestione (stornato)')
        ->not->toContain('nella gestione Facciata 2025 dalla gestione Facciata 2025');
    // E le righe della rettifica sulle rate dicono lo storno dello spostamento, non di un incasso.
    $rettifica = asqEstratto($s)->where('tipo_movimento', 'rettifica')->map(fn ($r) => asqTesti($r))->implode(' || ');
    expect($rettifica)->toContain('Storno dello spostamento su Rata n.1 (Scad. 15/02/2026)')->not->toContain('Storno incasso');
});

it('l\'estratto conto dice lo spostamento «resta acconto» da una parte e dall\'altra, e il rimborso dell\'acconto', function () {
    $s = asqCaso($this, ['cortile' => true]);
    asqSposta($this, $s, 'bianchi', $s['facciata']->id, $s['cortile']->id, '150,00')->assertSessionHasNoErrors();
    asqRimborsa($this, $s, 'bianchi', $s['cortile']->id, '20,00')->assertSessionHasNoErrors();
    [$out, $in] = asqScritture('spostamento_acconto')->all();
    $r = asqScritture('rimborso_condomino')[0];

    $righe = asqEstratto($s);
    $deOut = $righe->firstWhere('scrittura_id', $out->id);
    $deIn = $righe->firstWhere('scrittura_id', $in->id);
    $deRimborso = $righe->firstWhere('scrittura_id', $r->id);

    expect(asqTesti($deOut))->toBe('Acconto spostato nella gestione Cortile dalla gestione Facciata 2025')->and($deOut['stornabile'])->toBeTrue()
        ->and(asqTesti($deIn))->toBe('Acconto spostato dalla gestione Facciata 2025 nella gestione Cortile')->and($deIn['stornabile'])->toBeFalse()
        ->and(asqTesti($deRimborso))->toBe('Rimborso dell\'acconto della gestione Cortile')->and($deRimborso['stornabile'])->toBeTrue()
        ->and($deOut['storno_di'])->toBe('spostamento')
        ->and([$deRimborso['storno_di'], $deRimborso['gestione_detta']])->toBe(['rimborso_acconto', 'gestione Cortile']);

    asqStorna($this, $s, (int) $r->id)->assertSessionHasNoErrors();
    $stornato = asqEstratto($s);
    expect(asqTesti($stornato->firstWhere('scrittura_id', $r->id)))->toContain('(stornato)')->and($stornato->firstWhere('scrittura_id', $r->id)['stornabile'])->toBeFalse()
        ->and(asqTesti($stornato->where('tipo_movimento', 'rettifica')->first()))->toBe('Storno del rimborso: l\'acconto torna disponibile');
});

// ───────────────────────────── L'acconto portato dalla chiusura ─────────────────────────────

it('l\'acconto portato dalla chiusura («Resta un acconto») si legge: frase con l\'anno, origine chiusura, e la riga nell\'estratto conto', function () {
    $s = bstCaso($this, ['stagione' => ['2026-01-01', '2026-12-31'], 'rate' => 4, 'prima_scadenza' => '2026-02-15', 'preventivo' => 72000, 'oggi' => '2026-12-12 10:00:00']);
    $s['facciata'] = asqGestione($s, 'Facciata 2025', 'straordinaria', ['A' => 1000, 'B' => 0]);
    asqVersa($this, $s, 'bianchi', '150.00', $s['facciata']->id)->assertSessionHasNoErrors();
    $e27 = Esercizio::firstOrCreate(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2027'], ['data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => 'aperto']);
    $chiusura = cdpChiusura($s['e'], $e27);
    $conti = DB::table('conti_contabili')->where('condominio_id', $s['c']->id)->pluck('id', 'ruolo');
    $bianchi = $s['persone']['bianchi']->id;
    $scrittura = fn (int $gestione, int $esercizio) => DB::table('scritture_contabili')->insertGetId(['condominio_id' => $s['c']->id, 'gestione_id' => $gestione, 'esercizio_id' => $esercizio,
        'data_registrazione' => '2027-01-01', 'data_competenza' => '2027-01-01', 'numero_protocollo' => 'CHI-' . $gestione, 'causale' => 'Chiusura', 'tipo_movimento' => 'chiusura',
        'stato' => 'registrata', 'chiusura_id' => $chiusura->id, 'created_at' => now(), 'updated_at' => now()]);
    $riga = fn (int $scr, string $ruolo, string $verso) => DB::table('righe_scritture')->insert(['scrittura_id' => $scr, 'conto_contabile_id' => $conti[$ruolo], 'anagrafica_id' => $bianchi,
        'tipo_riga' => $verso, 'importo' => 15000, 'created_at' => now(), 'updated_at' => now()]);
    $s1 = $scrittura($s['facciata']->id, $s['e']->id);
    $riga($s1, 'anticipi_condomini', 'dare');
    $riga($s1, 'passate_gestioni', 'avere');
    $s2 = $scrittura($s['ordinaria']->id, $e27->id);
    $riga($s2, 'passate_gestioni', 'dare');
    $riga($s2, 'anticipi_condomini', 'avere');
    AccontiDellePersone::dimentica();

    $acconti = app(AccontiDellePersone::class);
    $c = (int) $s['c']->id;
    expect($acconti->saldoDi($c, $bianchi, $s['facciata']->id))->toBe(0)->and($acconti->saldoDi($c, $bianchi, $s['ordinaria']->id))->toBe(15000);
    $l = $acconti->dellaPersona($c, $bianchi);
    expect($l)->toHaveCount(1)->and($l[0])->toMatchArray(['gestione' => 'Gestione ordinaria', 'origine' => 'chiusura', 'saldo' => 15000, 'data' => '2027-01-01'])
        ->and($l[0]['frase'])->toBe('Acconto € 150,00, portato con la chiusura del 2026');

    // L'estratto conto legge le righe di chiusura sul conto degli anticipi, e solo quelle.
    $righe = asqEstratto($s);
    expect($righe->where('scrittura_id', $s1))->toHaveCount(1)->and($righe->where('scrittura_id', $s2))->toHaveCount(1)
        ->and(asqTesti($righe->firstWhere('scrittura_id', $s2)))->toBe('Acconto portato con la chiusura dell\'esercizio');
});

// ─────────────── Coda 1092 (1.13.0-beta.4, decisione 1381): lo spostamento con una data prima di un versamento già registrato ───────────────

it('Coda 1092: lo spostamento del 25/11 con «Rimetti in ordine» paga la rata 1, e il versamento del 01/12 passa alla rata 2; senza, paga la rata 2', function () {
    $s = asqCaso($this);
    // Bianchi ha pagato la rata 1 del riscaldamento con un versamento del 01/12/2026, registrato il 12/12.
    $this->actingAs($this->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), [
        'pagante_id' => $s['persone']['bianchi']->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2026-12-01', 'importo_totale' => '90.00', 'descrizione' => 'Bonifico',
        'eccedenza' => '0.00', 'dettaglio_pagamenti' => [['rata_id' => lcdQuota($s, 'bianchi', 1), 'importo' => '90.00']],
    ])->assertSessionHasNoErrors();
    $versamento = DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->where('tipo_movimento', 'incasso_rata')->orderByDesc('id')->first();
    $corpo = ['gestione_id' => $s['g']->id, 'importo' => '90,00', 'data' => '2026-11-25', 'nota' => null];

    // La finestra letta al 25/11: la rata 1 c'è, da pagare quel giorno, e oggi la paga un versamento con una data dopo.
    $finestra = $this->actingAs($this->user)->getJson(route('admin.gestionale.anagrafiche.acconti.finestra', [$s['c'], $s['persone']['bianchi']->id, $s['facciata']->id, 'data' => '2026-11-25']))->json();
    $ordine = $this->actingAs($this->user)->postJson(route('admin.gestionale.anagrafiche.acconti.ordine', [$s['c'], $s['persone']['bianchi']->id, $s['facciata']->id]), $corpo)->assertOk()->json('ordine');
    expect($finestra['alla'])->toBe('2026-11-25')
        ->and($finestra['destinazioni'][0]['rate'][0])->toMatchArray(['numero' => 1, 'residuo' => 9000, 'pagata_dopo' => true])
        ->and(collect($ordine['spostati'])->map(fn ($v) => [$v['data'], array_column($v['prima'], 'numero'), array_column($v['dopo'], 'numero')])->all())->toBe([['2026-12-01', [1], [2]]]);

    asqSposta($this, $s, 'bianchi', $s['facciata']->id, $s['g']->id, '90,00', ['data' => '2026-11-25', 'rimetti_in_ordine' => true, 'impronta_ordine' => $ordine['impronta']])
        ->assertSessionHasNoErrors();

    $rate = fn (int $id) => DB::table('quota_scrittura as qs')->join('rate_quote as q', 'q.id', '=', 'qs.rate_quota_id')->join('rate as r', 'r.id', '=', 'q.rata_id')
        ->where('qs.scrittura_contabile_id', $id)->pluck('r.numero_rata')->map(fn ($n) => (int) $n)->all();
    $diNuovo = DB::table('scritture_contabili')->where('sostituisce_id', $versamento->id)->first();
    $spostamento = DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->where('tipo_movimento', 'spostamento_acconto')->orderByDesc('id')->first();
    expect(DB::table('scritture_contabili')->where('id', $versamento->id)->value('stato'))->toBe('annullata')
        ->and(substr((string) $diNuovo->data_competenza, 0, 10))->toBe('2026-12-01')
        ->and(session('message')['message'])->toBe('Acconto spostato (' . $spostamento->numero_protocollo . '): € 90,00 di Bianchi. Il versamento del 01/12/2026 è stato annullato e '
            . 'registrato di nuovo nell\'ordine delle date: ' . $versamento->numero_protocollo . ' diventa ' . $diNuovo->numero_protocollo . '.')
        ->and($rate((int) $diNuovo->id))->toBe([2])
        ->and($rate((int) $spostamento->id))->toBe([1]);
});

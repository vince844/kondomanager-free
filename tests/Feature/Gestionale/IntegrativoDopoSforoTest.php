<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Quanto chiede il piano integrativo dopo una fattura in sforo con la «Rata integrativa», su una voce con il già versato: la cifra che il modale
 * dello sforo deve dire, e quella che i due piani chiedono insieme.
 *
 * Lo scenario: Ugo (A) e Bice (C) a 500 millesimi; «Spese generali» € 1.200,00; il già versato di Ugo € 300,00 per il 2026; il «Preventivo 2026» sulla
 * voce generato prima della fattura (Ugo € 600,00 − € 300,00 = € 300,00, Bice € 600,00). Poi la fattura da € 6.100,00, con lo sforo a rata integrativa:
 * la voce sale a € 6.100,00. Poi l'«Integrativo 2026» chiede lo sforo, € 4.900,00.
 *
 * Le cifre a mano, dalla regola: il già versato si toglie una volta sola, e tutto, fra i piani della voce nell'esercizio. Ogni piano toglie il già
 * versato che resta (quello che gli altri piani non hanno già tolto) sulla parte della voce che resta da chiedere (la voce meno quello che gli altri
 * piani ne chiedono). Il Preventivo ha già tolto i € 300,00 di Ugo: all'integrativo non resta niente da togliere, e chiede € 4.900,00 (Ugo € 2.450,00,
 * Bice € 2.450,00). I due piani insieme chiedono € 900,00 + € 4.900,00 = € 5.800,00, la spesa meno il già versato. Prima l'integrativo toglieva
 * € 300,00 × 4.900 / 6.100 = € 240,98 a Ugo, già tolti dal Preventivo: € 240,98 che nessun piano chiedeva.
 *
 * Due scenari: il piano base con la voce a € 1.200,00 scritta, e con l'importo vuoto (la voce intera). Con l'importo vuoto, alzata la voce, il base
 * conta già la voce intera (€ 6.100,00): l'integrativo da € 4.900,00 si rifiuta, e ricalcolato il base chiede da solo € 6.100,00 − € 300,00 = € 5.800,00.
 */

use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\ContributoVersato;
use App\Models\Gestionale\PianoConto;
use App\Models\Gestionale\PianoRate;
use App\Models\Tabella;
use App\Services\CondominioService;
use App\Services\PianoRateQuoteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta52VoceEntrataScenari.php';
require_once __DIR__.'/Beta52TotaliScenari.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 4, 15)->setTime(10, 0));
    $this->user = be52Utente();
    b52tSqliteJson();
});

function idsScenario($test): array
{
    static $seq = 700;
    $seq++;
    $c = Condominio::factory()->create();
    app(CondominioService::class)->ensureDefaultConti($c);
    $banca = ContoContabile::where('condominio_id', $c->id)->where('ruolo', 'cassa')->first()
        ?? ContoContabile::create(['condominio_id' => $c->id, 'codice' => '10.10', 'nome' => 'Banca', 'tipo' => 'attivo', 'ruolo' => 'banca', 'categoria' => 'liquidita']);
    $cassa = Cassa::create(['condominio_id' => $c->id, 'conto_contabile_id' => $banca->id, 'nome' => 'Banca principale', 'tipo' => 'banca', 'attiva' => true, 'saldo_iniziale' => 1000000]);
    $tabella = Tabella::create(['condominio_id' => $c->id, 'nome' => 'Proprietà', 'tipo' => 'standard', 'quota' => 'millesimi', 'attiva' => true]);
    $e = Esercizio::create(['condominio_id' => $c->id, 'nome' => 'Esercizio 2026', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31', 'stato' => 'aperto']);
    $g = app(CondominioService::class)->createDefaultGestione($c, $e);

    $s = ['c' => $c, 'cassa' => $cassa, 'tabella' => $tabella, 'e' => $e, 'g' => $g, 'seq' => $seq, 'persone' => [], 'unita' => []];
    be52Unita($s, 'A', 'ugo', $tabella, 500.0);
    be52Unita($s, 'C', 'bice', $tabella, 500.0);
    $s['pc'] = PianoConto::create(['condominio_id' => $c->id, 'gestione_id' => $g->id, 'nome' => 'Piano dei conti']);
    $s['spesa'] = be52Voce($test, $s, $s['pc'], 'Spese generali', 'spesa', '1.200,00');

    $test->actingAs($test->user)->from('/gia-versato')->put(route('admin.gestionale.contributi.update', [$c, $s['spesa']]), [
        'natura' => 'fondo_vincolato', 'vale_per' => $e->id,
        'righe' => [
            ['immobile_id' => $s['unita']['A']->id, 'anagrafica_id' => $s['persone']['ugo']->id, 'gia_versato' => 30000],
            ['immobile_id' => $s['unita']['C']->id, 'anagrafica_id' => $s['persone']['bice']->id, 'gia_versato' => 0],
        ],
        'descrizione' => 'Accantonamento di prima', 'liquidita_stato' => ContributoVersato::LIQUIDITA_GIA_IN_APERTURA, 'cassa_id' => null,
    ])->assertSessionHasNoErrors();

    return $s;
}

function idsFattura($test, array $s): void
{
    \Illuminate\Support\Facades\Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
    $test->actingAs($test->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), be52PayloadFattura($s, be52Fornitore(), $s['spesa']->id, 6100.00, [
        'esercizio_id' => $s['e']->id, 'data_documento' => '2026-03-10', 'data_scadenza' => '2026-04-10',
        'dati_extra' => ['fiscal' => [], 'competenza' => null, 'override_budget' => [
            'motivazione' => 'Sforamento della voce di prova', 'importo_sforo' => 490000, 'strategia_rientro' => 'rata_integrativa',
        ]],
    ], 'FT-2026-610000'))->assertSessionHasNoErrors();
    expect((int) Conto::find($s['spesa']->id)->importo)->toBe(610000);
}

/** Il piano dalla rotta di creazione; restituisce il messaggio d'errore, o null. */
function idsCrea($test, array $s, string $nome, string $importo): ?string
{
    $test->actingAs($test->user)->from('/crea')->post(route('admin.gestionale.esercizi.piani-rate.store', [$s['c'], $s['e']]), [
        'tipo' => 'ordinario', 'gestione_id' => $s['g']->id, 'nome' => $nome, 'metodo_distribuzione' => 'tutte_rate', 'numero_rate' => 12,
        'giorno_scadenza' => 5, 'data_prima_scadenza' => '2026-01-05', 'genera_subito' => 1,
        'capitoli_config' => [['id' => $s['spesa']->id, 'importo' => $importo]],
    ])->assertSessionHasNoErrors();
    $m = session('message');

    return ($m['type'] ?? null) === 'error' ? $m['message'] : null;
}

/** «Ricalcola» dalla pagina del piano. */
function t4mRicalcola($test, array $s, string $nome): void
{
    $piano = PianoRate::where('condominio_id', $s['c']->id)->where('nome', $nome)->firstOrFail();
    $test->actingAs($test->user)->from('/piano')->post(route('admin.gestionale.esercizi.piani-rate.regenerate', [$s['c'], $s['e'], $piano]))->assertRedirect();
    expect(session('message')['type'] ?? null)->not->toBe('error');
}

/** Lo stato del badge del piano: allineato, quota aperta, disallineato. */
function t4mStato(array $s, string $nome): string
{
    return app(PianoRateQuoteService::class)->statoAllineamento(PianoRate::where('condominio_id', $s['c']->id)->where('nome', $nome)->firstOrFail());
}

/** Quanto il piano chiede a ognuno, sommando tutte le rate. */
function idsChiesto(array $s, string $nome): array
{
    $piano = PianoRate::where('condominio_id', $s['c']->id)->where('nome', $nome)->firstOrFail();

    return collect($s['persone'])->map(fn ($a) => (int) DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')
        ->where('rate.piano_rate_id', $piano->id)->where('rate_quote.anagrafica_id', $a->id)->sum('rate_quote.importo'))->all();
}

it('il base con la voce a € 1.200,00 scritta: dopo la fattura da € 6.100,00 in sforo a rata integrativa l\'integrativo chiede € 4.900,00 (Ugo € 2.450,00, Bice € 2.450,00), i due piani € 5.800,00, e tutti e due sono allineati', function () {
    $s = idsScenario($this);
    expect(idsCrea($this, $s, 'Preventivo 2026', '1.200,00'))->toBeNull()
        ->and(idsChiesto($s, 'Preventivo 2026'))->toBe(['ugo' => 30000, 'bice' => 60000]);

    idsFattura($this, $s);
    expect(idsCrea($this, $s, 'Integrativo 2026', '4.900,00'))->toBeNull();

    $integrativo = idsChiesto($s, 'Integrativo 2026');
    expect($integrativo)->toBe(['ugo' => 245000, 'bice' => 245000])
        ->and(array_sum(idsChiesto($s, 'Preventivo 2026')) + array_sum($integrativo))->toBe(580000)
        ->and(t4mStato($s, 'Preventivo 2026'))->toBe(PianoRateQuoteService::ALLINEATO)
        ->and(t4mStato($s, 'Integrativo 2026'))->toBe(PianoRateQuoteService::ALLINEATO);
});

it('«Ricalcola» il Preventivo dopo l\'integrativo non cambia niente: Ugo € 300,00, i due piani € 5.800,00 al centesimo', function () {
    $s = idsScenario($this);
    idsCrea($this, $s, 'Preventivo 2026', '1.200,00');
    idsFattura($this, $s);
    idsCrea($this, $s, 'Integrativo 2026', '4.900,00');

    t4mRicalcola($this, $s, 'Preventivo 2026');
    expect(idsChiesto($s, 'Preventivo 2026'))->toBe(['ugo' => 30000, 'bice' => 60000])
        ->and(array_sum(idsChiesto($s, 'Preventivo 2026')) + array_sum(idsChiesto($s, 'Integrativo 2026')))->toBe(580000);

    t4mRicalcola($this, $s, 'Integrativo 2026');
    expect(idsChiesto($s, 'Integrativo 2026'))->toBe(['ugo' => 245000, 'bice' => 245000])
        ->and(t4mStato($s, 'Preventivo 2026'))->toBe(PianoRateQuoteService::ALLINEATO)
        ->and(t4mStato($s, 'Integrativo 2026'))->toBe(PianoRateQuoteService::ALLINEATO);
});

it('l\'ordine contrario: l\'integrativo prima toglie € 240,98, il Preventivo dopo toglie i € 59,02 che restano (Ugo € 540,98), insieme € 5.800,00', function () {
    $s = idsScenario($this);
    idsFattura($this, $s);
    expect(idsCrea($this, $s, 'Integrativo 2026', '4.900,00'))->toBeNull()
        ->and(idsChiesto($s, 'Integrativo 2026'))->toBe(['ugo' => 220902, 'bice' => 245000]);

    expect(idsCrea($this, $s, 'Preventivo 2026', '1.200,00'))->toBeNull()
        ->and(idsChiesto($s, 'Preventivo 2026'))->toBe(['ugo' => 54098, 'bice' => 60000])
        ->and(array_sum(idsChiesto($s, 'Preventivo 2026')) + array_sum(idsChiesto($s, 'Integrativo 2026')))->toBe(580000)
        ->and(t4mStato($s, 'Preventivo 2026'))->toBe(PianoRateQuoteService::ALLINEATO)
        ->and(t4mStato($s, 'Integrativo 2026'))->toBe(PianoRateQuoteService::ALLINEATO);
});

it('la voce abbassata da € 1.200,00 a € 1.000,00 fra acconto e saldo: il saldo toglie a Ugo i € 150,00 che restano, Ugo € 200,00 in tutto', function () {
    $s = idsScenario($this);
    expect(idsCrea($this, $s, 'Acconto 2026', '600,00'))->toBeNull()
        ->and(idsChiesto($s, 'Acconto 2026'))->toBe(['ugo' => 15000, 'bice' => 30000]);

    $this->actingAs($this->user)->from('/piano-dei-conti')->put(route('admin.gestionale.esercizi.piani-conti.conti.update', [$s['c'], $s['e'], $s['pc'], $s['spesa']]), [
        'nome' => 'Spese generali', 'codice' => '', 'tipo' => 'spesa', 'importo' => '1.000,00', 'descrizione' => '', 'note' => '', 'parent_id' => null,
        'tabella_millesimale_id' => $s['tabella']->id, 'percentuale_proprietario' => 100, 'percentuale_inquilino' => 0, 'percentuale_usufruttuario' => 0,
        'isCapitolo' => false, 'isSottoConto' => false, 'richiedeGiaVersato' => false,
    ])->assertSessionHasNoErrors();
    expect((int) Conto::find($s['spesa']->id)->importo)->toBe(100000);

    expect(idsCrea($this, $s, 'Saldo 2026', '400,00'))->toBeNull()
        ->and(idsChiesto($s, 'Saldo 2026'))->toBe(['ugo' => 5000, 'bice' => 20000])
        ->and(idsChiesto($s, 'Acconto 2026')['ugo'] + idsChiesto($s, 'Saldo 2026')['ugo'])->toBe(20000)
        ->and(t4mStato($s, 'Saldo 2026'))->toBe(PianoRateQuoteService::ALLINEATO);
});

it('controprova: acconto € 400,00 e saldo € 600,00 sulla voce ferma a € 1.000,00 tolgono a Ugo € 120,00 e € 180,00, come prima', function () {
    $s = idsScenario($this);
    DB::table('conti')->where('id', $s['spesa']->id)->update(['importo' => 100000]);
    idsCrea($this, $s, 'Acconto 2026', '400,00');
    idsCrea($this, $s, 'Saldo 2026', '600,00');

    expect(idsChiesto($s, 'Acconto 2026'))->toBe(['ugo' => 8000, 'bice' => 20000])
        ->and(idsChiesto($s, 'Saldo 2026'))->toBe(['ugo' => 12000, 'bice' => 30000])
        ->and(t4mStato($s, 'Acconto 2026'))->toBe(PianoRateQuoteService::ALLINEATO)
        ->and(t4mStato($s, 'Saldo 2026'))->toBe(PianoRateQuoteService::ALLINEATO);
});

it('il base con l\'importo vuoto: dopo la stessa fattura l\'integrativo si rifiuta, perché il base chiede già la voce intera; ricalcolato, il base chiede € 5.800,00', function () {
    $s = idsScenario($this);
    expect(idsCrea($this, $s, 'Preventivo 2026', ''))->toBeNull()
        ->and(idsChiesto($s, 'Preventivo 2026'))->toBe(['ugo' => 30000, 'bice' => 60000]);

    idsFattura($this, $s);
    expect(idsCrea($this, $s, 'Integrativo 2026', '4.900,00'))->toContain('supera il suo budget (€ 6.100,00)');

    $piano = PianoRate::where('condominio_id', $s['c']->id)->where('nome', 'Preventivo 2026')->firstOrFail();
    $this->actingAs($this->user)->from('/piano')->post(route('admin.gestionale.esercizi.piani-rate.regenerate', [$s['c'], $s['e'], $piano]))->assertRedirect();

    expect(idsChiesto($s, 'Preventivo 2026'))->toBe(['ugo' => 275000, 'bice' => 305000]);
});

it('la pagina della fattura manda, per la voce, quello che il «Preventivo 2026» ha già fatto: € 300,00 di già versato tolto e € 1.200,00 chiesti', function () {
    $s = idsScenario($this);
    $vuota = collect($this->actingAs($this->user)->get(route('admin.gestionale.fatture.create', [$s['c']]))->assertOk()->viewData('page')['props']['conti'])->keyBy('id');
    expect((array) $vuota[$s['spesa']->id]['piani_per_esercizio'])->toBe([]);

    idsCrea($this, $s, 'Preventivo 2026', '1.200,00');
    $conti = collect($this->actingAs($this->user)->get(route('admin.gestionale.fatture.create', [$s['c']]))->assertOk()->viewData('page')['props']['conti'])->keyBy('id');

    expect((array) $conti[$s['spesa']->id]['piani_per_esercizio'])->toBe([(string) $s['e']->id => ['tolto' => 30000, 'lordo' => 120000]]);
});

/**
 * I piani generati prima della regola nuova: l'integrativo aveva tolto a Ugo € 240,98 del già versato che il Preventivo aveva già tolto tutto. Il dato
 * si scrive com'era: la riga del già versato dell'integrativo e la quota di Ugo più bassa di € 240,98.
 */
function t4mIntegrativoDiPrima(array $s): PianoRate
{
    $piano = PianoRate::where('condominio_id', $s['c']->id)->where('nome', 'Integrativo 2026')->firstOrFail();
    $ugo = $s['persone']['ugo'];
    DB::table('righe_riparto')->insert([
        'piano_rate_id' => $piano->id, 'tipo' => 'netting', 'anagrafica_id' => $ugo->id, 'immobile_id' => $s['unita']['A']->id,
        'conto_id' => $s['spesa']->id, 'conto_nome' => 'Spese generali', 'conto_radice_id' => $s['spesa']->id, 'conto_radice_nome' => 'Spese generali',
        'riga_descrizione' => \App\Services\CalcoloQuoteService::NETTING_DELLA_PERSONA, 'importo' => -24098, 'versione_calcolo' => (string) DB::table('righe_riparto')->where('piano_rate_id', $piano->id)->value('versione_calcolo'), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $quota = DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $piano->id)
        ->where('rate_quote.anagrafica_id', $ugo->id)->orderBy('rate.numero_rata')->first(['rate_quote.id', 'rate_quote.importo', 'rate_quote.regole_calcolo']);
    $regole = json_decode((string) $quota->regole_calcolo, true) ?: [];
    if (isset($regole['importi']['quota_pura_gestione'])) {
        $regole['importi']['quota_pura_gestione'] -= 24098;
    }
    DB::table('rate_quote')->where('id', $quota->id)->update(['importo' => (int) $quota->importo - 24098, 'regole_calcolo' => json_encode($regole)]);

    return $piano;
}

it('i due piani di prima: la pagina dell\'integrativo dice «€ 240,98 di Ugo», i due piani con il già versato tolto e quello dopo il ricalcolo; ricalcolato, il riquadro sparisce', function () {
    $s = idsScenario($this);
    idsCrea($this, $s, 'Preventivo 2026', '1.200,00');
    idsFattura($this, $s);
    idsCrea($this, $s, 'Integrativo 2026', '4.900,00');
    $integrativo = t4mIntegrativoDiPrima($s);
    $preventivo = PianoRate::where('condominio_id', $s['c']->id)->where('nome', 'Preventivo 2026')->firstOrFail();

    expect(t4mStato($s, 'Integrativo 2026'))->toBe(PianoRateQuoteService::DISALLINEATO)
        ->and(t4mStato($s, 'Preventivo 2026'))->toBe(PianoRateQuoteService::DISALLINEATO);

    $riquadro = $this->actingAs($this->user)->get(route('admin.gestionale.esercizi.piani-rate.show', [$s['c'], $s['e'], $integrativo]))->assertOk()
        ->viewData('page')['props']['gia_versato_tolto_piu_volte'];
    expect($riquadro['stato'])->toBe('bozza')
        ->and($riquadro['voci'])->toHaveCount(1)
        ->and($riquadro['voci'][0]['voce'])->toBe('Spese generali')
        ->and($riquadro['voci'][0]['persone'])->toBe([['nome' => 'Ugo', 'importo' => 24098]])
        ->and(array_map(fn ($p) => [$p['nome'], $p['tolto'], $p['dopo']], $riquadro['voci'][0]['piani']))
        ->toBe([['Preventivo 2026', 30000, 30000], ['Integrativo 2026', 24098, 0]]);

    // Sulla pagina del Preventivo il ricalcolo è il suo: toglierebbe i € 59,02 che l'integrativo ha lasciato.
    $dalPreventivo = $this->actingAs($this->user)->get(route('admin.gestionale.esercizi.piani-rate.show', [$s['c'], $s['e'], $preventivo]))->assertOk()
        ->viewData('page')['props']['gia_versato_tolto_piu_volte'];
    expect(array_map(fn ($p) => [$p['nome'], $p['tolto'], $p['dopo']], $dalPreventivo['voci'][0]['piani']))
        ->toBe([['Preventivo 2026', 30000, 5902], ['Integrativo 2026', 24098, 24098]]);

    t4mRicalcola($this, $s, 'Integrativo 2026');
    expect(idsChiesto($s, 'Integrativo 2026'))->toBe(['ugo' => 245000, 'bice' => 245000])
        ->and(t4mStato($s, 'Integrativo 2026'))->toBe(PianoRateQuoteService::ALLINEATO)
        ->and(t4mStato($s, 'Preventivo 2026'))->toBe(PianoRateQuoteService::ALLINEATO)
        ->and($this->actingAs($this->user)->get(route('admin.gestionale.esercizi.piani-rate.show', [$s['c'], $s['e'], $integrativo]))->assertOk()
            ->viewData('page')['props']['gia_versato_tolto_piu_volte'])->toBeNull();
});

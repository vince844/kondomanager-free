<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.3, tappa 4b: le scritture che «Approva» lascia nel giornale, con le cifre della specifica (sezione 6, casi G1–G27). Per ogni caso: quanto deve
 * la persona fra i «Crediti verso condomini», quanto ha da avere fra i «Riporti da esercizi precedenti», e le stesse cifre dopo che il piano dell'anno dopo ha
 * preso il conguaglio e la rata si è emessa. Dopo ogni prova girano i controlli comuni (`gdcNonTorna`): il giornale, i saldi e le letture per persona.
 */

use App\Actions\PianoRate\GeneratePianoRateAction;
use App\Models\Esercizio;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\RataQuote;
use App\Models\Gestionale\RendicontoVersione;
use App\Models\Saldo;
use App\Services\Gestionale\Esercizi\AggancioDellaGestione;
use App\Services\Gestionale\Esercizi\ChiusuraDellEsercizio;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/Beta3_113ChiusuraScenario.php';
require_once __DIR__.'/AddebitiInOgniCombinazioneScenario.php';
require_once __DIR__.'/Beta51PianoRateScenario.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
});

afterEach(fn () => gdcControllaTutto());

const GDC_PAGATO = ['bianchi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000], 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000]];

/** Una gestione a sé del 2026, senza piano, con una spesa divisa come l'ordinaria. */
function gdcRiscaldamento(array $s, int $spesa, string $nome = 'Riscaldamento 2026'): void
{
    $g = \App\Models\Gestione::factory()->create(['condominio_id' => $s['c']->id, 'nome' => $nome, 'tipo' => 'ordinaria', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31']);
    legaAEsercizio($s['e'], $g->id);
    $pc = \App\Models\Gestionale\PianoConto::create(['condominio_id' => $s['c']->id, 'gestione_id' => $g->id, 'nome' => 'PC riscaldamento']);
    $voce = \App\Models\Gestionale\Conto::create(['piano_conto_id' => $pc->id, 'nome' => 'Gasolio', 'tipo' => 'spesa', 'natura_spesa' => 'ordinaria', 'importo' => 0]);
    $ctm = DB::table('conto_tabella_millesimale')->insertGetId(['conto_id' => $voce->id, 'tabella_id' => DB::table('conto_tabella_millesimale')->where('conto_id', $s['voce']->id)->value('tabella_id'),
        'coefficiente' => 100, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('conto_tabella_ripartizioni')->insert(['conto_tabella_millesimale_id' => $ctm, 'soggetto' => 'proprietario', 'percentuale' => 100, 'created_at' => now(), 'updated_at' => now()]);
    bstSpesa(['g' => $g] + $s, $s['e'], $spesa, '2026-12-10', null, $voce);
}

/** Le quote meno i costi degli esercizi dati, nel giornale: di un anno chiuso e portato tutto è zero, ovunque siano le sue scritture. */
function gdcQuoteMenoCosti(array $s, array $esercizi): int
{
    $costi = (int) DB::table('righe_scritture as r')->join('scritture_contabili as sc', 'sc.id', '=', 'r.scrittura_id')->join('conti_contabili as cc', 'cc.id', '=', 'r.conto_contabile_id')->whereNull('sc.deleted_at')
        ->where('sc.condominio_id', $s['c']->id)->where('cc.tipo', 'costo')->whereIn('sc.esercizio_id', $esercizi)->sum(DB::raw("CASE WHEN r.tipo_riga = 'dare' THEN r.importo ELSE -r.importo END"));

    return -array_sum(array_map(fn (int $e) => gdcConto($s['c']->id, 'gestione_rate', ['esercizio' => $e]), $esercizi)) - $costi;
}

/** Il piano del nuovo esercizio, che prende i saldi; lo scenario con quel piano. */
function gdcPiano(array $s, string $metodo = 'rata_zero', ?Esercizio $e = null, int $rate = 4, string $scadenza = '2027-03-05'): array
{
    $e ??= $s['e27'];
    DB::table('conti')->where('id', $s['voce']->id)->update(['importo' => 240000]);
    $piano = PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $e->id, 'nome' => 'Piano ' . $e->nome, 'stato' => 'approvato', 'tipo' => 'ordinario', 'numero_rate' => $rate,
        'giorno_scadenza' => 5, 'data_prima_scadenza' => $scadenza, 'metodo_distribuzione' => $metodo, 'applica_saldi' => true]);
    app(GeneratePianoRateAction::class)->execute($piano, forzaApplicazioneSaldi: true, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $e);

    return ['piano' => $piano->fresh()] + $s;
}

function gdcNumeri(array $s): array
{
    return DB::table('rate')->where('piano_rate_id', $s['piano']->id)->orderBy('numero_rata')->pluck('numero_rata')->map(fn ($n) => (int) $n)->all();
}

/** Il conto «Riporti da esercizi precedenti» per intero: positivo, ciò che il condominio ha da riconoscere. */
function gdcRiporti(array $s): int
{
    return -gdcConto((int) $s['c']->id, 'passate_gestioni');
}

/** Il risultato dell'anno scritto sulla chiusura: [importo, cause] per gestione. */
function gdcRisultato(ChiusuraEsercizio $chiusura): array
{
    return array_map(fn (array $r) => [$r['importo'], $r['cause']], $chiusura->fresh()->righe['risultato']);
}

/** Una riga della versione senza cifra, come la lascia un passaggio regolato fra le parti. */
function gdcSenzaCifra(RendicontoVersione $versione, int $persona): void
{
    $cifre = $versione->cifre;
    foreach ($cifre['conguaglio']['righe'] as $i => $r) {
        if ((int) $r['anagrafica_id'] === $persona) {
            $cifre['conguaglio']['righe'][$i]['conguaglio'] = null;
            $cifre['conguaglio']['righe'][$i]['non_disponibile'] = 'Il passaggio non ha la cifra.';
        }
    }
    DB::table('rendiconto_versioni')->where('id', $versione->id)->update(['cifre' => json_encode($cifre)]);
}

/** L'esercizio dopo, in corso, e quello di prima terminato e con la sua versione. */
function gdcTermina($test, array $s, Esercizio $e, string $nome, array $date, string $oggi): array
{
    $dopo = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio ' . $nome, 'data_inizio' => $date[0], 'data_fine' => $date[1], 'stato' => 'aperto']);
    AggancioDellaGestione::aggancia($s['g'], $dopo);
    DB::table('esercizi')->where('id', $e->id)->update(['stato' => Esercizio::TERMINATO]);
    $test->travelTo($oggi . ' 10:00:00');

    return [$dopo, cdpVersione($e->fresh())];
}

function gdcApprova($test, array $s, Esercizio $e, array $altre = []): ChiusuraEsercizio
{
    return ChiusuraDellEsercizio::approva($s['c'], $e->fresh(), chiScelte($altre), $test->user);
}

// --- Il conguaglio di ciascuno ------------------------------------------------------------------------------------------------------------------

it('G1 e G2: Bianchi deve € 100,00 di conguaglio e € 200,00 della rata 4, prima e dopo la rata del 2027', function (string $scelta) {
    $s = chiCaso($this);
    $prima = gdcRiporti($s);
    $chiusura = chiApprova($this, $s, ['rate_non_pagate' => $scelta]);
    expect(gdcScritture($s['c']->id))->toBe([['tipo' => 'chiusura', 'causale' => 'Chiusura del 2026, conguagli — Ordinaria 2026', 'data' => '2026-12-31', 'esercizio' => $s['e26']->id,
        'righe' => [['crediti_condomini', 'Bianchi', 10000], ['crediti_condomini', 'Rossi', 10000], ['gestione_rate', null, -20000]]]])
        ->and(gdcPersona($s, 'bianchi'))->toBe([30000, 0])->and(gdcPersona($s, 'rossi'))->toBe([10000, 0])->and(gdcRiporti($s))->toBe($prima)->and(gdcRisultato($chiusura))->toBe([]);
    $sc = DB::table('scritture_contabili')->whereNotNull('chiusura_id')->first();
    expect($sc->numero_protocollo)->toStartWith('CHI-')->and((int) $sc->chiusura_id)->toBe($chiusura->id)->and((int) $sc->gestione_id)->toBe($s['g']->id);

    $s27 = gdcPiano($s);
    expect(gdcPersona($s, 'bianchi'))->toBe([30000, 0])->and(gdcNonTorna($s['c']->id))->toBe([]);
    lcdEmetti($this, $s27, [0], '2027-02-10');
    // La rata zero ha scritto il debito, e la figlia lo ha tolto dalla riga della chiusura.
    $figlia = DB::table('scritture_contabili')->whereNotNull('scrittura_padre_id')->whereNotNull('chiusura_id')->sole();
    expect(gdcPersona($s, 'bianchi'))->toBe([30000, 0])->and(gdcPersona($s, 'rossi'))->toBe([10000, 0])->and(gdcRiporti($s))->toBe($prima)
        ->and((int) $figlia->esercizio_id)->toBe($s['e27']->id)->and(substr($figlia->data_competenza, 0, 10))->toBe('2027-02-10');

    // G15: l'incasso di tutto, poi il suo storno.
    $rataZero = $scelta === 'nel_saldo' ? 30000 : 10000;
    $incasso = lcdIncassa($this, $s27, 'bianchi', [lcdQuota($s27, 'bianchi', 0) => $rataZero], '2027-02-10');
    expect(gdcPersona($s, 'bianchi'))->toBe([30000 - $rataZero, 0])->and(gdcNonTorna($s['c']->id))->toBe([]);
    lcdStorna($this, $s27, $incasso);
    expect(gdcPersona($s, 'bianchi'))->toBe([30000, 0])->and(gdcNonTorna($s['c']->id))->toBe([]);

    // G16: l'emissione si annulla e la figlia con lei; emessa di nuovo, le stesse cifre.
    $this->actingAs($this->user)->delete(route('admin.gestionale.piani-rate.annulla-emissione', [$s['c'], $s27['piano'], lcdRata($s27, 0)]))->assertSessionHasNoErrors()->assertRedirect();
    expect(gdcPersona($s, 'bianchi'))->toBe([30000, 0])->and(count(gdcScritture($s['c']->id)))->toBe(1)->and(gdcNonTorna($s['c']->id))->toBe([]);
    lcdEmetti($this, $s27, gdcNumeri($s27), '2027-02-10');
    expect(gdcPersona($s, 'bianchi'))->toBe([30000 + 120000, 0])->and(gdcRiporti($s))->toBe($prima);
})->with(['restano', 'nel_saldo']);

it('G3: la spesa di una sola unità chiude la riga che la fattura ha scritto, e non si conta due volte', function () {
    $s = chiCaso($this, ['pagate' => GDC_PAGATO, 'prima_di_terminare' => fn (array $s) => bstSpesaPersonale($s, $s['e'], 4000, '2026-11-10', '2')]);
    expect(gdcConto($s['c']->id, 'crediti_condomini', ['persona' => null]))->toBe(4000);
    $chiusura = chiApprova($this, $s);
    expect(gdcPersona($s, 'rossi'))->toBe([14000, 0])->and(gdcPersona($s, 'bianchi'))->toBe([10000, 0])->and(gdcConto($s['c']->id, 'crediti_condomini', ['persona' => null]))->toBe(0)
        ->and(gdcConto($s['c']->id, 'gestione_rate', ['chiusura' => true]))->toBe(-20000)->and(gdcRisultato($chiusura))->toBe([]);
    $s27 = gdcPiano($s);
    lcdEmetti($this, $s27, gdcNumeri($s27), '2027-02-10');
    expect(gdcPersona($s, 'rossi'))->toBe([14000 + 120000, 0])->and(gdcRiporti($s))->toBe(0);
});

it('G4: il conguaglio a credito sta fra i riporti con il nome, la rata lo porta fra i crediti, e il rimborso lo chiude', function (string $metodo) {
    $s = chiCaso($this, ['spesa' => 230000, 'pagate' => GDC_PAGATO]);
    $chiusura = chiApprova($this, $s);
    expect(gdcPersona($s, 'rossi'))->toBe([0, 5000])->and(gdcRiporti($s))->toBe(10000)->and(gdcRisultato($chiusura))->toBe([]);
    $s27 = gdcPiano($s, $metodo);
    lcdEmetti($this, $s27, [gdcNumeri($s27)[0]], '2027-02-10');
    expect(gdcRiporti($s))->toBe(0);
    if ($metodo === 'rata_zero') {
        expect(gdcConto($s['c']->id, 'crediti_condomini', ['persona' => $s['persone']['rossi']->id]))->toBe(-5000);
        $this->actingAs($this->user)->post(route('admin.gestionale.anagrafiche.rimborsi.store', [$s['c'], $s['persone']['rossi']]),
            ['rata_quote_id' => lcdQuota($s27, 'rossi', 0), 'cassa_id' => $s['cassa']->id, 'data_rimborso' => '2027-02-10', 'importo' => '50,00'])->assertSessionHasNoErrors()->assertRedirect();
        expect(gdcConto($s['c']->id, 'crediti_condomini', ['persona' => $s['persone']['rossi']->id]))->toBe(0);
    }
})->with(['rata_zero', 'prima_rata']);

it('G5 e G7: un conguaglio a credito si compensa con la rata portata', function (int $spesa, int $deve) {
    $s = chiCaso($this, ['spesa' => $spesa]);
    chiApprova($this, $s);
    $atteso = [$deve, 0];
    expect(gdcPersona($s, 'bianchi'))->toBe($atteso)->and(chiSaldi($s, 'bianchi'))->toBe($deve === 0 ? [] : [$deve]);
    // Nell'esercizio approvato il credito ha il suo nome; nel nuovo si compensa con le rate.
    expect(gdcScritture($s['c']->id)[1]['esercizio'])->toBe($s['e27']->id)->and(gdcScritture($s['c']->id)[1]['data'])->toBe('2027-02-10');
    $s27 = gdcPiano($s);
    lcdEmetti($this, $s27, gdcNumeri($s27), '2027-02-10');
    expect(gdcPersona($s, 'bianchi')[0])->toBe($deve + 120000)->and(gdcRiporti($s))->toBe(0);
})->with(['G5: € 50,00 a credito con € 200,00 di rata' => [230000, 15000], 'G7: € 200,00 a credito, la rata si paga da sola' => [200000, 0]]);

it('G6: la rata 4 mai emessa, con un acconto di € 100,00, entra nel conguaglio e nel giornale', function () {
    $s = chiCaso($this, ['emesse' => [1, 2, 3], 'pagate' => ['bianchi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 10000], 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000]]]);
    $chiusura = chiApprova($this, $s);
    $righe = gdcScritture($s['c']->id)[0]['righe'];
    expect(gdcPersona($s, 'bianchi'))->toBe([30000, 0])->and(gdcPersona($s, 'rossi'))->toBe([40000, 0])->and(gdcRisultato($chiusura))->toBe([])
        // € 100,00 di conguaglio e € 300,00 della rata a testa; l'acconto è già fra i crediti di Bianchi, con l'incasso.
        ->and($righe)->toBe([['crediti_condomini', 'Bianchi', 40000], ['crediti_condomini', 'Rossi', 40000], ['gestione_rate', null, -20000], ['gestione_rate', null, -60000]]);
    $s27 = gdcPiano($s);
    lcdEmetti($this, $s27, gdcNumeri($s27), '2027-02-10');
    expect(gdcPersona($s, 'bianchi'))->toBe([30000 + 120000, 0])->and(gdcRiporti($s))->toBe(0);
});

// --- L'inquilino ----------------------------------------------------------------------------------------------------------------------------------

it('G8: la rata dell\'inquilino passa ai proprietari anche nel giornale', function () {
    $s = chiRataDellInquilino($this);
    expect(gdcPersona($s, 'verdi'))->toBe([15000, 0]);
    chiApprova($this, $s);
    // La scena gli ha chiesto una rata senza una spesa: il suo conguaglio è € 300,00 a credito, e la rata la devono i proprietari.
    $dopo = collect(gdcScritture($s['c']->id))->firstWhere('esercizio', $s['e27']->id)['righe'];
    expect(gdcPersona($s, 'verdi'))->toBe([0, 30000])->and(collect($dopo)->filter(fn ($r) => $r[1] === 'Verdi')->sum(2))->toBe(-15000)
        ->and($dopo)->toContain(['crediti_condomini', 'Galli', 9000])->and($dopo)->toContain(['crediti_condomini', 'Neri', 6000]);
});

// --- Il risultato dell'anno -----------------------------------------------------------------------------------------------------------------------

it('G9: con il riparto «no» nessun conguaglio nel giornale, e il risultato è quello che resterà dopo averlo riportato', function (int $dopoLaVersione) {
    $s = chiCaso($this, ['versione' => false]);
    cdpVersione($s['e26']->fresh(), ['riparto_approvato' => false]);
    if ($dopoLaVersione !== 0) {
        bstSpesa($s, $s['e26'], $dopoLaVersione, '2026-12-20');
    }
    $chiusura = ChiusuraDellEsercizio::approva($s['c'], $s['e26']->fresh(), [], $this->user);
    $atteso = $dopoLaVersione === 0 ? [] : [[-$dopoLaVersione, ['dopo_la_versione' => -$dopoLaVersione]]];
    expect(gdcPersona($s, 'bianchi'))->toBe([20000, 0])->and(gdcRisultato($chiusura))->toBe($atteso)->and(gdcRiporti($s))->toBe(-$dopoLaVersione);
    $this->travelTo('2027-05-20 10:00:00');
    ChiusuraDellEsercizio::approvaIlRiparto($s['c'], $s['e26']->fresh(), ['data_delibera' => '2027-05-18'], $this->user);
    $chiusura = ChiusuraDellEsercizio::riporta($s['c'], $s['e26']->fresh(), chiScelte(), $this->user);
    expect(gdcPersona($s, 'bianchi'))->toBe([30000, 0])->and(gdcRisultato($chiusura))->toBe($atteso)->and(gdcRiporti($s))->toBe(-$dopoLaVersione)
        ->and(collect(gdcScritture($s['c']->id))->firstWhere('causale', 'Chiusura del 2026, conguagli — Ordinaria 2026')['data'])->toBe('2026-12-31');
})->with([0, 3000]);

it('G10: una fattura registrata dopo la versione è il risultato dell\'anno, con la sua causa; gli interessi di mora non lo cambiano', function (string $interessi) {
    $s = chiCaso($this, ['prima_di_terminare' => $interessi === 'nessuno' ? null : function (array $s) use ($interessi) {
        app(\App\Services\CondominioService::class)->ensureDefaultConti($s['c']);
        $voce = \App\Models\Gestionale\Conto::create(['piano_conto_id' => $s['voce']->piano_conto_id, 'nome' => 'Interessi di mora', 'tipo' => 'entrata', 'importo' => 0]);
        DB::table('conti')->where('id', $voce->id)->update(['conto_contabile_id' => $s['giornale']['costi']]);
        $ctm = DB::table('conto_tabella_millesimale')->insertGetId(['conto_id' => $voce->id, 'tabella_id' => DB::table('conto_tabella_millesimale')->where('conto_id', $s['voce']->id)->value('tabella_id'),
            'coefficiente' => 100, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('conto_tabella_ripartizioni')->insert(['conto_tabella_millesimale_id' => $ctm, 'soggetto' => 'proprietario', 'percentuale' => 100, 'created_at' => now(), 'updated_at' => now()]);
        $rata = aocAddebita($this, ['unita' => $s['immobili']] + $s, [['chi' => 'bianchi', 'unita' => '1', 'euro' => '50,00', 'causale' => 'Interessi di mora', 'natura' => 'accessorio', 'tipo_accessorio' => 'sollecito',
            'base' => 'legge', 'riferimento' => 'artt. 1224 e 1284 c.c.', 'conto_id' => $voce->id, 'scadenza' => '2026-12-20']])->assertCreated()->json('rate.0');
        if ($interessi === 'incassati') {
            lcdIncassa($this, $s, 'bianchi', [(int) aocQuota($rata)->id => 5000], '2026-12-10');
        }
    }]);
    bstSpesa($s, $s['e26'], 3000, '2026-12-20');
    $chiusura = chiApprova($this, $s);
    expect(gdcRisultato($chiusura))->toBe([[-3000, ['dopo_la_versione' => -3000]]])
        ->and(collect(gdcScritture($s['c']->id))->last())->toMatchArray(['causale' => 'Chiusura del 2026, risultato dell\'anno — Ordinaria 2026', 'data' => '2026-12-31',
            'righe' => [['gestione_rate', null, -3000], ['passate_gestioni', null, 3000]]]);
})->with(['nessuno', 'addebitati', 'incassati']);

it('G10 bis: un contributo chiesto a una sola persona senza una fattura alza il risultato', function () {
    $s = chiCaso($this, ['prima_di_terminare' => function (array $s) {
        app(\App\Services\CondominioService::class)->ensureDefaultConti($s['c']);
        aocAddebita($this, ['unita' => $s['immobili']] + $s, [['chi' => 'bianchi', 'unita' => '1', 'euro' => '100,00', 'causale' => 'Contributo', 'natura' => 'contributo', 'scadenza' => '2026-12-20']])->assertCreated();
    }]);
    $chiusura = chiApprova($this, $s, ['rate_non_pagate' => 'restano']);
    expect(gdcRisultato($chiusura))->toBe([[10000, ['contributi_di_una_persona' => 10000]]])->and(gdcRiporti($s))->toBe(10000);
});

it('G10 quater: la rata 4 del 2026 emessa nel 2027 conta nel 2026, e nel 2027 no', function () {
    $s = chiCaso($this, ['emesse' => [1, 2, 3], 'versione' => false, 'pagate' => ['bianchi' => [1 => 30000], 'rossi' => [1 => 30000]]]);
    lcdEmetti($this, $s, [4], '2027-02-10');
    cdpVersione($s['e26']->fresh());
    $chiusura = chiApprova($this, $s, ['rate_non_pagate' => 'restano']);
    expect(gdcRisultato($chiusura))->toBe([])->and(gdcPersona($s, 'bianchi'))->toBe([90000 + 10000, 0]);
    $s27 = gdcPiano($s);
    $this->travelTo('2027-11-10 10:00:00');
    lcdEmetti($this, $s27, gdcNumeri($s27), '2027-11-10');
    bstSpesa($s, $s['e27'], 250000, '2027-11-20');
    gdcTermina($this, $s, $s['e27'], '2028', ['2028-01-01', '2028-12-31'], '2028-02-10');
    $chiusura27 = gdcApprova($this, $s, $s['e27']);
    // G23: il conguaglio del 2027 è quello del 2027, € 50,00 a testa, e non ricomprende il 2026.
    expect(gdcRisultato($chiusura27))->toBe([])->and(collect($chiusura27->righe['persone'])->pluck('conguaglio')->all())->toBe([5000, 5000])
        ->and(gdcPersona($s, 'bianchi'))->toBe([90000 + 10000 + 120000 + 5000, 0])->and(gdcRiporti($s))->toBe(0);
});

it('G11 e G27: la riga rimasta fuori abbassa il risultato; portata dopo lo chiude, o ne esce se un anno dopo è già approvato', function (string $stato27) {
    $s = chiCaso($this, ['pagate' => GDC_PAGATO]);
    gdcSenzaCifra($s['versione'], $s['persone']['rossi']->id);
    $chiusura = chiApprova($this, $s);
    expect(gdcPersona($s, 'rossi'))->toBe([0, 0])->and(gdcRisultato($chiusura))->toBe([[-10000, ['righe_fuori' => -10000]]])->and(gdcRiporti($s))->toBe(-10000);

    if ($stato27 === 'in corso') {
        $this->travelTo('2027-03-05 10:00:00');
        ChiusuraDellEsercizio::riporta($s['c'], $s['e26']->fresh(), [], $this->user);
        expect(gdcPersona($s, 'rossi'))->toBe([10000, 0])->and(gdcRisultato($chiusura))->toBe([])->and(gdcRiporti($s))->toBe(0)
            ->and(collect(gdcScritture($s['c']->id))->pluck('data')->unique()->values()->all())->toBe(['2026-12-31']);

        return;
    }
    $s27 = gdcPiano($s);
    lcdEmetti($this, $s27, gdcNumeri($s27), '2027-02-10');
    bstSpesa($s, $s['e27'], 240000, '2027-11-20');
    [$e28] = gdcTermina($this, $s, $s['e27'], '2028', ['2028-01-01', '2028-12-31'], '2028-02-10');
    gdcApprova($this, $s, $s['e27']);
    ChiusuraDellEsercizio::blocca($s['c'], $s['e27']->fresh(), $this->user, true);
    $foto = fn () => [gdcConto($s['c']->id, 'crediti_condomini', ['fino' => '2026-12-31']), gdcConto($s['c']->id, 'crediti_condomini', ['fino' => '2027-12-31']), gdcConto($s['c']->id, 'passate_gestioni', ['fino' => '2027-12-31']),
        gdcConto($s['c']->id, 'gestione_rate', ['fino' => '2027-12-31'])];
    $prima = $foto();
    ChiusuraDellEsercizio::riporta($s['c'], $s['e26']->fresh(), [], $this->user);
    $ultima = collect(gdcScritture($s['c']->id))->last();
    // Nel 2028, dal risultato del 2026: nessuna cifra del 2026 e del 2027 si muove, e il risultato del 2026 resta quello scritto.
    expect($ultima)->toMatchArray(['esercizio' => $e28->id, 'data' => '2028-02-10', 'righe' => [['crediti_condomini', 'Rossi', 10000], ['passate_gestioni', null, -10000]]])
        ->and($foto())->toBe($prima)->and(gdcRisultato($chiusura))->toBe([[-10000, ['righe_fuori' => -10000]]])->and(gdcRiporti($s))->toBe(0);
})->with(['in corso', 'bloccato']);

// --- La rata che prende il conguaglio ------------------------------------------------------------------------------------------------------------

it('G12: due saldi opposti della stessa persona: la rata li prende tutti e due, anche quando la somma è zero', function (string $metodo) {
    $s = chiCaso($this, ['pagate' => GDC_PAGATO]);
    foreach (['rossi' => '2'] as $chi => $u) {
        Saldo::create(['condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'gestione_id' => $s['g']->id, 'anagrafica_id' => $s['persone'][$chi]->id, 'immobile_id' => $s['immobili'][$u]->id,
            'saldo_iniziale' => -10000, 'origine' => 'manuale', 'is_applicato' => false]);
    }
    $mano = Saldo::where('origine', 'manuale')->sole();
    chiApprova($this, $s, ['saldi' => [$mano->id => 'tieni']]);
    expect(gdcPersona($s, 'rossi'))->toBe([10000, 0]);
    $s27 = gdcPiano($s, $metodo);
    expect(Saldo::where('anagrafica_id', $s['persone']['rossi']->id)->pluck('piano_rate_id')->unique()->all())->toBe([$s27['piano']->id]);
    lcdEmetti($this, $s27, gdcNumeri($s27), '2027-02-10');
    // Il credito scritto a mano non era nel giornale: Rossi deve le sole rate del 2027.
    expect(gdcPersona($s, 'rossi'))->toBe([120000, 0])->and(gdcPersona($s, 'bianchi'))->toBe([10000 + 120000, 0]);
})->with(['rata_zero', 'prima_rata', 'tutte_rate']);

it('G12: il conguaglio a debito di una gestione finita e quello a credito dell\'ordinaria si azzerano nella rata', function () {
    $s = chiCaso($this, ['spesa' => 230000, 'pagate' => GDC_PAGATO, 'prima_di_terminare' => fn (array $s) => gdcRiscaldamento($s, 10000)]);
    $riscaldamento = \App\Models\Gestione::where('nome', 'Riscaldamento 2026')->sole();
    $chiusura = chiApprova($this, $s, ['gestioni' => [$riscaldamento->id => 'ordinaria']]);
    expect(gdcPersona($s, 'rossi'))->toBe([5000, 5000])->and(chiSaldi($s, 'rossi'))->toEqualCanonicalizing([5000, -5000])->and(gdcRisultato($chiusura))->toBe([]);
    $s27 = gdcPiano($s);
    expect(Saldo::whereNull('piano_rate_id')->count())->toBe(0);
    lcdEmetti($this, $s27, gdcNumeri($s27), '2027-02-10');
    expect(gdcPersona($s, 'rossi')[0])->toBe(120000)->and(gdcRiporti($s))->toBe(0)
        // Il debito è uscito dal riscaldamento, dov'era.
        ->and(gdcConto($s['c']->id, 'crediti_condomini', ['gestione' => $riscaldamento->id]))->toBe(0);
});

it('G13: su tutte le rate, la somma delle figlie è il conguaglio al centesimo', function () {
    $s = chiCaso($this, ['pagate' => GDC_PAGATO]);
    chiApprova($this, $s);
    $s27 = gdcPiano($s, 'tutte_rate', rate: 3);
    lcdEmetti($this, $s27, [1], '2027-02-10');
    expect(gdcConto($s['c']->id, 'crediti_condomini', ['persona' => $s['persone']['rossi']->id, 'chiusura' => true]))->toBe(10000 - \App\Actions\PianoRate\GenerateRateQuotesAction::fettina(10000, 3, 1))
        ->and(gdcNonTorna($s['c']->id))->toBe([]);
    lcdEmetti($this, $s27, [2, 3], '2027-02-10');
    expect(gdcPersona($s, 'rossi'))->toBe([10000 + 120000, 0])->and(gdcConto($s['c']->id, 'crediti_condomini', ['persona' => $s['persone']['rossi']->id, 'chiusura' => true]))->toBe(0)->and(gdcRiporti($s))->toBe(0);
});

it('G14: un saldo scritto a mano insieme: la quota è la somma, la figlia il solo conguaglio', function () {
    $s = chiCaso($this);
    $mano = Saldo::create(['condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'gestione_id' => $s['g']->id, 'anagrafica_id' => $s['persone']['bianchi']->id,
        'immobile_id' => $s['immobili']['1']->id, 'saldo_iniziale' => -5000, 'origine' => 'manuale', 'is_applicato' => false]);
    chiApprova($this, $s, ['rate_non_pagate' => 'restano', 'saldi' => [$mano->id => 'tieni']]);
    $s27 = gdcPiano($s);
    lcdEmetti($this, $s27, [0], '2027-02-10');
    expect((int) RataQuote::find(lcdQuota($s27, 'bianchi', 0))->importo)->toBe(5000)->and(gdcPersona($s, 'bianchi'))->toBe([20000 + 5000, 0])
        ->and(gdcConto($s['c']->id, 'crediti_condomini', ['persona' => $s['persone']['bianchi']->id, 'chiusura' => true]))->toBe(0);
});

// --- L'annullamento -------------------------------------------------------------------------------------------------------------------------------

it('G17: «Annulla» e «Rifai le scelte» rimettono ogni conto com\'era, e il clic rifatto scrive le stesse cifre', function (array $o, array $scelte) {
    $s = chiCaso($this, $o);
    $prima = gdcSaldi($s['c']->id);
    chiApprova($this, $s, $scelte);
    $dopo = gdcSaldi($s['c']->id);
    expect($dopo)->not->toBe($prima);
    ChiusuraDellEsercizio::rifai($s['c'], $s['e26']->fresh(), $this->user);
    expect(gdcSaldi($s['c']->id))->toBe($prima)->and(gdcNonTorna($s['c']->id))->toBe([]);
    chiApprova($this, $s, $scelte);
    expect(gdcSaldi($s['c']->id))->toBe($dopo);
    ChiusuraDellEsercizio::annulla($s['c'], $s['e26']->fresh(), ChiusuraEsercizio::ERRORE_MATERIALE, null, $this->user);
    expect(gdcSaldi($s['c']->id))->toBe($prima)
        // Lo storno è una rettifica, figlia della sua scrittura, con la stessa data.
        ->and(DB::table('scritture_contabili as x')->join('scritture_contabili as p', 'p.id', '=', 'x.scrittura_padre_id')->whereNotNull('x.chiusura_id')->where('x.tipo_movimento', 'rettifica')
            ->whereColumn('x.data_competenza', 'p.data_competenza')->whereColumn('x.esercizio_id', 'p.esercizio_id')->whereColumn('x.chiusura_id', 'p.chiusura_id')->count())
        ->toBe(DB::table('scritture_contabili')->whereNotNull('chiusura_id')->where('tipo_movimento', 'chiusura')->count());
})->with([
    'G1' => [[], ['rate_non_pagate' => 'restano']], 'G2' => [[], []], 'G4' => [['spesa' => 230000, 'pagate' => GDC_PAGATO], []], 'G5' => [['spesa' => 230000], []], 'G7' => [['spesa' => 200000], []],
    'rata mai emessa' => [['emesse' => [1, 2, 3], 'pagate' => ['bianchi' => [1 => 30000], 'rossi' => [1 => 30000]]], []],
]);

it('G17: con una gestione agganciata dal clic «Annulla» la sgancia ancora, anche con le scritture di chiusura nel nuovo esercizio', function () {
    $s = chiCaso($this, ['agganciata' => false, 'spesa' => 230000]);
    $prima = gdcSaldi($s['c']->id);
    chiApprova($this, $s, ['gestioni' => [$s['g']->id => 'sua']]);
    $agganciata = fn () => DB::table('esercizio_gestione')->where('esercizio_id', $s['e27']->id)->where('gestione_id', $s['g']->id)->exists();
    expect(gdcPersona($s, 'bianchi'))->toBe([15000, 0])->and($agganciata())->toBeTrue()->and(DB::table('scritture_contabili')->where('esercizio_id', $s['e27']->id)->whereNotNull('chiusura_id')->count())->toBe(1);
    ChiusuraDellEsercizio::annulla($s['c'], $s['e26']->fresh(), ChiusuraEsercizio::ERRORE_MATERIALE, null, $this->user);
    expect($agganciata())->toBeFalse()->and(gdcSaldi($s['c']->id))->toBe($prima);
});

// --- I periodi ------------------------------------------------------------------------------------------------------------------------------------

it('G18: l\'esercizio che chiude il 30 settembre ha le scritture al 30 settembre', function () {
    $s = chiCaso($this, ['anni' => [['2025-10-01', '2026-09-30'], ['2026-10-01', '2027-09-30']], 'giorno' => '2026-09-15']);
    chiApprova($this, $s, ['rate_non_pagate' => 'restano']);
    expect(gdcScritture($s['c']->id))->toHaveCount(1)->and(gdcScritture($s['c']->id)[0])->toMatchArray(['data' => '2026-09-30', 'esercizio' => $s['e26']->id, 'causale' => 'Chiusura del 2025/2026, conguagli — Ordinaria 2026']);
});

it('G19 e G21: un\'opera o una stagione a cavallo ha il risultato nell\'anno in cui finisce, con le spese di tutti e due gli anni', function (bool $opera, int $dopoLaVersione) {
    $s = bstCaso($this);
    if ($opera) {
        DB::table('gestioni')->where('id', $s['g']->id)->update(['tipo' => 'straordinaria', 'nome' => 'Facciata']);
        DB::table('piani_rate')->where('id', $s['piano']->id)->update(['tipo' => 'straordinario', 'data_delibera_assemblea' => '2026-09-20']);
    }
    $this->travelTo('2026-12-15 10:00:00');
    lcdEmetti($this, $s, [1, 2, 3], '2026-12-15');
    bstSpesa($s, $s['e26'], 200000, '2026-12-20');
    $s = chiTermina($this, $s);
    $chiusura26 = chiApprova($this, $s, ['rate_non_pagate' => 'restano']);
    expect(gdcScritture($s['c']->id))->toBe([])->and(gdcRisultato($chiusura26))->toBe([]);
    lcdEmetti($this, $s, [4, 5, 6], '2027-02-10');
    bstSpesa($s, $s['e27'], 500000, '2027-03-20');
    $this->travelTo('2027-12-20 10:00:00');
    gdcTermina($this, $s, $s['e27'], '2028', ['2028-01-01', '2028-12-31'], '2028-02-10');
    if ($dopoLaVersione !== 0) {
        bstSpesa($s, $s['e27'], $dopoLaVersione, '2027-12-20');
    }
    $chiusura27 = gdcApprova($this, $s, $s['e27'], ['rate_non_pagate' => 'restano']);
    // Spese € 7.000,00, rate € 6.000,00: € 500,00 a testa, tutti nel 2027.
    expect(gdcPersona($s, 'bianchi'))->toBe([300000 + 50000, 0])->and(gdcRisultato($chiusura27))->toBe($dopoLaVersione === 0 ? [] : [[-$dopoLaVersione, ['dopo_la_versione' => -$dopoLaVersione]]])
        ->and(collect(gdcScritture($s['c']->id))->pluck('data')->unique()->all())->toBe(['2027-12-31']);
})->with(['la stagione' => [false], 'l\'opera' => [true]])->with([0, 7000]);

it('G20: il piano a saldo dell\'anno dopo conta nell\'anno in cui l\'opera è finita', function () {
    $s = bstCaso($this, ['stagione' => ['2026-03-01', '2026-09-30'], 'rate' => 2, 'prima_scadenza' => '2026-04-15', 'preventivo' => 600000]);
    DB::table('gestioni')->where('id', $s['g']->id)->update(['tipo' => 'straordinaria', 'nome' => 'Facciata']);
    legaAEsercizio($s['e27'], $s['g']->id);
    DB::table('piani_rate')->where('id', $s['piano']->id)->update(['tipo' => 'straordinario', 'data_delibera_assemblea' => '2026-02-20']);
    bstSpesa($s, $s['e26'], 800000, '2026-08-15');
    $this->travelTo('2026-12-10 10:00:00');
    lcdEmetti($this, $s, [1, 2], '2026-12-10');
    $s = chiTermina($this, $s, versione: false);
    DB::table('conti')->where('id', $s['voce']->id)->update(['importo' => 200000]);
    $saldo = PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'nome' => 'Facciata, a saldo', 'stato' => 'approvato', 'tipo' => 'ordinario', 'numero_rate' => 2,
        'giorno_scadenza' => 15, 'data_prima_scadenza' => '2027-06-15', 'metodo_distribuzione' => 'tutte_rate', 'applica_saldi' => false, 'data_delibera_assemblea' => '2027-02-01']);
    app(GeneratePianoRateAction::class)->execute($saldo, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $s['e27']);
    lcdEmetti($this, ['piano' => $saldo] + $s, [1], '2027-02-10');
    cdpVersione($s['e26']->fresh());
    $chiusura = chiApprova($this, $s, ['rate_non_pagate' => 'restano']);
    // Spese € 8.000,00, rate € 6.000,00 nel 2026 e € 2.000,00 nel 2027, di cui € 1.000,00 ancora da emettere: non manca niente.
    expect(gdcRisultato($chiusura))->toBe([])->and(gdcScritture($s['c']->id))->toBe([]);
    $this->travelTo('2027-12-20 10:00:00');
    lcdEmetti($this, ['piano' => $saldo] + $s, [2], '2027-12-20');
    gdcTermina($this, $s, $s['e27'], '2028', ['2028-01-01', '2028-12-31'], '2028-02-10');
    expect(gdcRisultato(gdcApprova($this, $s, $s['e27'], ['rate_non_pagate' => 'restano'])))->toBe([]);
});

// --- I passaggi e gli anni dopo -----------------------------------------------------------------------------------------------------------------

it('G24 e G25: il conguaglio del 2026 in una rata del 2027 mai emessa va nel 2028 una volta sola; e la stessa rata emessa a metà riguarda chi resta', function () {
    $s = chiCaso($this, ['pagate' => GDC_PAGATO]);
    chiApprova($this, $s);
    $s27 = gdcPiano($s);
    $this->travelTo('2027-11-10 10:00:00');
    lcdEmetti($this, $s27, [1, 2, 3, 4], '2027-11-10');
    foreach (['bianchi', 'rossi'] as $chi) {
        foreach ([1, 2, 3, 4] as $n) {
            lcdIncassa($this, $s27, $chi, [lcdQuota($s27, $chi, $n) => 30000], '2027-11-10');
        }
    }
    bstSpesa($s, $s['e27'], 250000, '2027-11-20');
    [$e28, $versione27] = gdcTermina($this, $s, $s['e27'], '2028', ['2028-01-01', '2028-12-31'], '2028-02-10');
    gdcSenzaCifra($versione27, $s['persone']['rossi']->id);
    $chiusura27 = gdcApprova($this, $s, $s['e27']);
    $nel28 = fn (string $chi) => (int) Saldo::where('esercizio_id', $e28->id)->where('anagrafica_id', $s['persone'][$chi]->id)->sum('saldo_iniziale');
    // Bianchi: € 100,00 del 2026 e € 50,00 del 2027, € 150,00 nel giornale e nel saldo. Rossi è rimasto fuori, e ha ancora i soli € 100,00 del 2026.
    expect($nel28('bianchi'))->toBe(15000)->and(gdcPersona($s, 'bianchi'))->toBe([15000, 0])->and(gdcPersona($s, 'rossi'))->toBe([10000, 0])->and(gdcNonTorna($s['c']->id))->toBe([])
        ->and(gdcRisultato($chiusura27))->toBe([[-5000, ['righe_fuori' => -5000]]]);

    // G25: la rata zero del 2027 si emette nel 2028 per il solo Rossi.
    lcdEmetti($this, $s27, [0], '2028-02-10');
    expect(gdcPersona($s, 'bianchi'))->toBe([15000, 0])->and(gdcPersona($s, 'rossi'))->toBe([10000, 0])->and(gdcNonTorna($s['c']->id))->toBe([]);
    ChiusuraDellEsercizio::riporta($s['c'], $s['e27']->fresh(), chiScelte(), $this->user);
    expect($nel28('rossi'))->toBe(15000)->and(gdcPersona($s, 'rossi'))->toBe([15000, 0])->and(gdcRisultato($chiusura27))->toBe([])->and(gdcRiporti($s))->toBe(0);

    // E nel piano del 2028 si chiude tutto.
    $s28 = gdcPiano($s, 'rata_zero', $e28, scadenza: '2028-03-05');
    lcdEmetti($this, $s28, gdcNumeri($s28), '2028-02-10');
    expect(gdcPersona($s, 'bianchi'))->toBe([15000 + 120000, 0])->and(gdcPersona($s, 'rossi'))->toBe([15000 + 120000, 0])->and(gdcRiporti($s))->toBe(0)
        ->and(gdcConto($s['c']->id, 'crediti_condomini', ['persona' => $s['persone']['bianchi']->id, 'chiusura' => true]))->toBe(0);
});

it('G24: «Rifai le scelte» storna anche il conguaglio di prima passato alla rata mai emessa', function () {
    $s = chiCaso($this, ['pagate' => GDC_PAGATO]);
    chiApprova($this, $s);
    $s27 = gdcPiano($s);
    $this->travelTo('2027-11-10 10:00:00');
    lcdEmetti($this, $s27, [1, 2, 3, 4], '2027-11-10');
    bstSpesa($s, $s['e27'], 250000, '2027-11-20');
    gdcTermina($this, $s, $s['e27'], '2028', ['2028-01-01', '2028-12-31'], '2028-02-10');
    $prima = gdcSaldi($s['c']->id);
    gdcApprova($this, $s, $s['e27']);
    $dopo = gdcSaldi($s['c']->id);
    ChiusuraDellEsercizio::rifai($s['c'], $s['e27']->fresh(), $this->user);
    expect(gdcSaldi($s['c']->id))->toBe($prima)->and(gdcNonTorna($s['c']->id))->toBe([]);
    gdcApprova($this, $s, $s['e27']);
    expect(gdcSaldi($s['c']->id))->toBe($dopo);
});

it('G26: la quota a credito mai emessa e già usata su un\'altra rata non si scrive una seconda volta', function () {
    // Rossi ha € 350,00 a credito dall'anno prima, messi nella prima rata da € 300,00: la rata vale −€ 50,00, e il credito si usa sulla seconda.
    $this->travelTo('2026-12-10 10:00:00');
    $s = lcdScenario(['1' => ['bianchi', 500], '2' => ['rossi', 500]], 4, 'prima_rata', [['rossi', '2', -35000]], 240000, '2026-03-05');
    $s['voce'] = \App\Models\Gestionale\Conto::where('nome', 'Spese generali')->latest('id')->first();
    $s['giornale'] = ['costi' => DB::table('conti_contabili')->insertGetId(['condominio_id' => $s['c']->id, 'codice' => '60.10', 'nome' => 'Costi', 'tipo' => 'costo', 'categoria' => 'costi', 'created_at' => now(), 'updated_at' => now()]),
        'debiti' => DB::table('conti_contabili')->insertGetId(['condominio_id' => $s['c']->id, 'codice' => '40.10', 'nome' => 'Debiti', 'tipo' => 'passivo', 'ruolo' => 'debiti_fornitori', 'categoria' => 'debiti', 'created_at' => now(), 'updated_at' => now()])];
    lcdEmetti($this, $s, [2, 3, 4], '2026-12-10');
    $this->actingAs($this->user)->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), ['pagante_id' => $s['persone']['rossi']->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2026-12-10',
        'importo_totale' => '250.00', 'descrizione' => 'Bonifico', 'eccedenza' => '0.00', 'gestione_id' => $s['g']->id,
        'dettaglio_pagamenti' => [['rata_id' => lcdQuota($s, 'rossi', 2), 'importo' => '300.00'], ['rata_id' => lcdQuota($s, 'rossi', 1), 'importo' => '-50.00']]])->assertSessionHasNoErrors();
    bstSpesa($s, $s['e'], 240000, '2026-12-10');
    $s['e26'] = $s['e'];
    $s['e27'] = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => 'aperto']);
    AggancioDellaGestione::aggancia($s['g'], $s['e27']);
    $s = chiTermina($this, $s);
    $chiusura = chiApprova($this, $s);
    expect(chiSaldi($s, 'rossi'))->toBe([60000])->and(gdcPersona($s, 'rossi')[0])->toBe(60000)->and(gdcRisultato($chiusura))->toBe([])->and(lcdLeggi($s, 'rossi')['totali']['rate'] ?? 0)->toBe(0);
});

it('il riparto del 2026 approvato dopo che il 2027 è chiuso: il conguaglio si riporta nel 2028, e sui riporti non resta niente a nessuno', function () {
    $s = chiCaso($this, ['versione' => false, 'pagate' => GDC_PAGATO]);
    cdpVersione($s['e26']->fresh(), ['riparto_approvato' => false]);
    $chiusura = ChiusuraDellEsercizio::approva($s['c'], $s['e26']->fresh(), [], $this->user);
    $s27 = gdcPiano($s);
    lcdEmetti($this, $s27, gdcNumeri($s27), '2027-02-10');
    bstSpesa($s, $s['e27'], 240000, '2027-11-20');
    [$e28] = gdcTermina($this, $s, $s['e27'], '2028', ['2028-01-01', '2028-12-31'], '2028-02-10');
    gdcApprova($this, $s, $s['e27']);
    $legge = fn () => array_intersect_key(app(\App\Services\Gestionale\StatoPatrimonialePaginaService::class)->costruisci($s['c']->fresh(), $e28->fresh()), ['risultato_gestione' => 1, 'raccordo' => 1]);
    $prima = $legge()['risultato_gestione'];

    ChiusuraDellEsercizio::approvaIlRiparto($s['c'], $s['e26']->fresh(), ['data_delibera' => '2028-02-09'], $this->user);
    ChiusuraDellEsercizio::riporta($s['c'], $s['e26']->fresh(), chiScelte(), $this->user);

    // € 2.600,00 di spese e € 2.400,00 di quote: i € 200,00 chiesti nel 2028 chiudono il 2026, che li contava già.
    $tutte = collect(gdcScritture($s['c']->id))->where('esercizio', $e28->id)->values();
    expect($tutte->pluck('righe')->all())->toBe([[['crediti_condomini', 'Bianchi', 10000], ['crediti_condomini', 'Rossi', 10000], ['passate_gestioni', null, -20000]], [['gestione_rate', null, -20000], ['passate_gestioni', null, 20000]]])
        ->and(gdcRiporti($s))->toBe(0)->and(gdcQuoteMenoCosti($s, [$s['e26']->id, $s['e27']->id, $e28->id]))->toBe(0)->and(gdcRisultato($chiusura))->toBe([]);
    // Il risultato del 2028 non si muove, e il raccordo torna: sono riporti da esercizi precedenti.
    $dopo = $legge();
    expect(array_diff_key($dopo['risultato_gestione'], ['cumulato' => 1]))->toBe(array_diff_key($prima, ['cumulato' => 1]))->and($dopo['raccordo']['quadra'])->toBeTrue();
});

it('la rata del 2026 mai emessa, riportata nel 2028, non è una quota del 2028', function () {
    $s = chiCaso($this, ['emesse' => [1, 2, 3], 'pagate' => ['bianchi' => [1 => 30000, 2 => 30000, 3 => 30000], 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000]]]);
    gdcSenzaCifra($s['versione'], $s['persone']['rossi']->id);
    chiApprova($this, $s);
    $s27 = gdcPiano($s);
    lcdEmetti($this, $s27, gdcNumeri($s27), '2027-02-10');
    bstSpesa($s, $s['e27'], 240000, '2027-11-20');
    [$e28] = gdcTermina($this, $s, $s['e27'], '2028', ['2028-01-01', '2028-12-31'], '2028-02-10');
    gdcApprova($this, $s, $s['e27']);
    $s28 = gdcPiano($s, 'rata_zero', $e28, scadenza: '2028-03-05');
    lcdEmetti($this, $s28, gdcNumeri($s28), '2028-02-10');
    $legge = function () use ($s, $e28) {
        $pagina = app(\App\Services\Gestionale\StatoPatrimonialePaginaService::class)->costruisci($s['c']->fresh(), $e28->fresh());
        expect($pagina['raccordo']['quadra'])->toBeTrue()->and(app(\App\Services\Gestionale\StatoPatrimonialePaginaService::class)->risultatoDi($s['c']->fresh(), $e28->fresh()))->toBe($pagina['risultato_gestione']);

        return [$pagina['risultato_gestione']['quote_emesse'], $pagina['risultato_gestione']['risultato'], array_column($pagina['per_gestione']['righe'], 'quote_emesse')];
    };
    $prima = $legge();
    ChiusuraDellEsercizio::riporta($s['c'], $s['e26']->fresh(), chiScelte(), $this->user);
    expect($legge())->toBe($prima)->and(collect(gdcScritture($s['c']->id))->where('esercizio', $e28->id)->pluck('righe')->flatten(1)->contains(['gestione_rate', null, -30000]))->toBeTrue();
});

it('la rata che resta in bozza perché il suo credito è già usato porta lo stesso il conguaglio a debito che ha compensato', function (string $poi) {
    // Il 2026 di Rossi e di Bianchi: € 100,00 a credito sull'ordinaria, € 50,00 a debito sul riscaldamento. La rata zero vale −€ 50,00 a testa.
    $s = chiCaso($this, ['spesa' => 220000, 'pagate' => GDC_PAGATO, 'prima_di_terminare' => fn (array $s) => gdcRiscaldamento($s, 10000)]);
    chiApprova($this, $s, ['gestioni' => [\App\Models\Gestione::where('nome', 'Riscaldamento 2026')->sole()->id => 'ordinaria']]);
    $s27 = gdcPiano($s);
    lcdEmetti($this, $s27, [1], '2027-02-10');
    $foto = gdcSaldi($s['c']->id);
    $usa = function (string $chi) use ($s, $s27) {
        $this->actingAs($this->user)->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), ['pagante_id' => $s['persone'][$chi]->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2027-02-10',
            'importo_totale' => '250.00', 'descrizione' => 'Bonifico', 'eccedenza' => '0.00', 'gestione_id' => $s['g']->id,
            'dettaglio_pagamenti' => [['rata_id' => lcdQuota($s27, $chi, 1), 'importo' => '300.00'], ['rata_id' => lcdQuota($s27, $chi, 0), 'importo' => '-50.00']]])->assertSessionHasNoErrors();

        return (int) DB::table('scritture_contabili')->where('tipo_movimento', 'incasso_rata')->max('id');
    };
    $incassi = [$usa('rossi'), $usa('bianchi')];
    $emetti = fn (array $rate) => $this->actingAs($this->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $s27['piano']]), ['rate_ids' => array_map(fn (int $n) => lcdRata($s27, $n), $rate), 'data_emissione' => '2027-02-10', 'invia_notifiche' => false])->assertSessionHasNoErrors();
    $posizione = fn (string $chi) => collect(app(\App\Services\Gestionale\PosizioniDeiCondomini::class)->posizioni($s['c']->fresh(), $s['e27']->fresh())['righe'])->where('anagrafica_id', $s['persone'][$chi]->id)->map(fn ($r) => [$r['conguagli'], $r['totale']])->values()->all();
    $emetti([0]);
    // Sui riporti la riga della figlia non ha una persona, come quella dell'emissione: il conto intero torna a zero.
    expect(DB::table('rate')->where('id', lcdRata($s27, 0))->value('stato'))->toBe('bozza')->and($posizione('rossi'))->toBe([])->and(gdcPersona($s, 'rossi'))->toBe([0, 5000])->and(gdcRiporti($s))->toBe(0);
    // Un secondo clic non lo scrive due volte.
    $scritte = count(gdcScritture($s['c']->id));
    $emetti([0]);
    expect(count(gdcScritture($s['c']->id)))->toBe($scritte);
    $emetti([2, 3, 4]);
    foreach (['rossi', 'bianchi'] as $chi) {
        expect($posizione($chi))->toBe([[0, 90000]])->and((int) lcdLeggi($s, $chi)['totali']['netto'])->toBe(90000);
    }
    expect(gdcNonTorna($s['c']->id))->toBe([]);

    // Gli incassi stornati: il credito torna nella rata, che adesso si emette, e il conguaglio non passa una seconda volta.
    foreach ($incassi as $i) {
        lcdStorna($this, $s27, $i);
    }
    expect(gdcNonTorna($s['c']->id))->toBe([]);
    $emetti([0]);
    expect(DB::table('rate')->where('id', lcdRata($s27, 0))->value('stato'))->toBe('emessa')->and((int) lcdLeggi($s, 'rossi')['totali']['netto'])->toBe(115000)->and(gdcPersona($s, 'rossi')[0])->toBe(115000)->and(gdcRiporti($s))->toBe(0);

    // Tutto all'indietro: annullate le emissioni e rifatto il piano, il conguaglio è di nuovo fra i crediti della chiusura.
    foreach ([4, 3, 2, 1, 0] as $n) {
        $this->actingAs($this->user)->delete(route('admin.gestionale.piani-rate.annulla-emissione', [$s['c'], $s27['piano'], lcdRata($s27, $n)]))->assertSessionHasNoErrors();
    }
    if ($poi === 'ricalcolato') {
        app(\App\Actions\PianoRate\RigeneraRateTenendoILegami::class)->esegui($s27['piano'], fn () => app(GeneratePianoRateAction::class)->execute($s27['piano'], forzaApplicazioneSaldi: true, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $s['e27']));
    } else {
        DB::table('piani_rate')->where('id', $s27['piano']->id)->update(['stato' => 'bozza']);
        $this->actingAs($this->user)->delete(route('admin.gestionale.esercizi.piani-rate.destroy', [$s['c'], $s['e27'], $s27['piano']]))->assertSessionHasNoErrors();
        expect(PianoRate::whereKey($s27['piano']->id)->exists())->toBeFalse();
        $s27 = gdcPiano($s);
    }
    expect(gdcNonTorna($s['c']->id))->toBe([])->and(gdcPersona($s, 'rossi'))->toBe([5000, 10000]);
    lcdEmetti($this, $s27, [1], '2027-02-10');
    expect(gdcSaldi($s['c']->id))->toBe($foto);
})->with(['ricalcolato', 'eliminato']);

it('una spesa con la voce di una gestione che non è di questo esercizio va nel risultato con la sua causa', function () {
    $s = chiCaso($this, ['versione' => false, 'pagate' => GDC_PAGATO, 'prima_di_terminare' => function (array $s) {
        gdcRiscaldamento($s, 7000, 'Ascensore di prima');
        DB::table('esercizio_gestione')->where('gestione_id', \App\Models\Gestione::where('nome', 'Ascensore di prima')->value('id'))->delete();
    }]);
    cdpVersione($s['e26']->fresh());
    $chiusura = chiApprova($this, $s);
    expect(gdcRisultato($chiusura))->toBe([[-7000, ['altra_gestione' => -7000]]])->and(gdcQuoteMenoCosti($s, [$s['e26']->id]))->toBe(0)->and(gdcRiporti($s))->toBe(-7000);
});

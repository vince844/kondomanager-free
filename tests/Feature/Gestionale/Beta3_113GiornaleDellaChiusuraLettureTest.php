<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.3, tappa 4b: chi legge il giornale dopo che la chiusura ci ha scritto. Il rendiconto di un esercizio si legge senza la sua chiusura, e resta quello
 * che l'assemblea ha votato; la pagina «Stato patrimoniale» mostra il dopo; nel rendiconto dell'anno dopo il conguaglio di prima ha la sua colonna; le letture
 * per persona non lo contano due volte.
 */

use App\Models\Esercizio;
use App\Models\Gestionale\RendicontoVersione;
use App\Models\Saldo;
use App\Services\Gestionale\ConfrontoDelRendiconto;
use App\Services\Gestionale\ConguaglioDelRendiconto;
use App\Services\Gestionale\Esercizi\AggancioDellaGestione;
use App\Services\Gestionale\Esercizi\ChiusuraDellEsercizio;
use App\Services\Gestionale\PosizioniDeiCondomini;
use App\Services\Gestionale\StatoPatrimonialePaginaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/Beta3_113ChiusuraScenario.php';
require_once __DIR__.'/RendicontoViaRomaScenario.php';
require_once __DIR__.'/Beta51PianoRateScenario.php';
require_once __DIR__.'/../Riparto/ConsuntivoPerPersonaPosizioneScenario.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
});

afterEach(fn () => gdcControllaTutto());

/** Via Roma intera (fatture, ritenuta e F24, commissioni, un affitto): il 2026 terminato con la versione approvata, il 2027 in corso. */
function gdlViaRoma($test): array
{
    $s = vrmScenario($test);
    $s['e26'] = $s['e'];
    $s['e27'] = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => 'aperto']);
    AggancioDellaGestione::aggancia($s['g'], $s['e27']);

    return chiTermina($test, $s);
}

/** Le cifre che cambiano fra due letture, con il loro posto. */
final class GdlDiversi
{
    /** @return list<string> */
    public static function fra(mixed $a, mixed $b, string $dove = ''): array
    {
        if (! is_array($a) || ! is_array($b)) {
            return $a === $b ? [] : [$dove . ': ' . json_encode($a, JSON_UNESCAPED_UNICODE) . ' → ' . json_encode($b, JSON_UNESCAPED_UNICODE)];
        }

        return array_merge(...array_map(fn ($k) => self::fra($a[$k] ?? null, $b[$k] ?? null, $dove . '/' . $k), array_values(array_unique([...array_keys($a), ...array_keys($b)]))), ...[[]]);
    }
}

/** Le pagine del rendiconto di un esercizio, com'erano e come sono: ogni cifra. */
function gdlRendiconto(array $s, Esercizio $e): array
{
    $letto = app(ConguaglioDelRendiconto::class)->leggi($e->fresh(), [], true);
    unset($letto['secondi'], $letto['calcolato_il']);

    return json_decode(json_encode([
        'situazione' => app(StatoPatrimonialePaginaService::class)->costruisci($s['c'], $e->fresh()),
        'posizioni' => app(PosizioniDeiCondomini::class)->posizioni($s['c'], $e->fresh()),
        'crediti' => app(PosizioniDeiCondomini::class)->crediti($s['c'], $e->fresh()),
        'controlli' => app(\App\Services\Gestionale\ControlliDelRendiconto::class)->perEsercizio($s['c'], $e->fresh()),
        'conguaglio' => $letto,
        'secondo momento' => app(ConguaglioDelRendiconto::class)->righe($s['c'], $e->fresh(), ['calcolato_il' => 'oggi'] + $letto, [])['secondo_momento'],
    ]), true);
}

it('il rendiconto approvato resta quello votato: pagina per pagina le stesse cifre, e il confronto con la versione non trova differenze', function (string $caso, string $scelta) {
    $s = $caso === 'Via Roma' ? gdlViaRoma($this) : chiCaso($this);
    $prima = gdlRendiconto($s, $s['e26']);
    $chiusura = chiApprova($this, $s, ['rate_non_pagate' => $scelta]);
    $dopo = gdlRendiconto($s, $s['e26']);
    foreach ($prima as $pagina => $cifre) {
        if ($pagina === 'secondo momento') {
            // Con l'approvazione cambia la frase, non le cifre (Coda 1050): «si registra con «Approva il 2026»» diventa «è nei saldi del 2027».
            expect(array_diff_key($dopo[$pagina], ['frase' => true]))->toEqual(array_diff_key($cifre, ['frase' => true]), $pagina)
                ->and($dopo[$pagina]['frase'])->toStartWith('Il conguaglio è nei saldi del 2027')->and($cifre['frase'])->toContain('«Approva il 2026»');

            continue;
        }
        expect($dopo[$pagina])->toEqual($cifre, $pagina);
    }
    $versione = RendicontoVersione::where('esercizio_id', $s['e26']->id)->sole();
    $confronto = app(ConfrontoDelRendiconto::class)->perLaVersione($s['c'], $s['e26']->fresh(), $versione);
    expect($confronto['cambiato'])->toBeFalse()->and($confronto['scritture'])->toBe([])->and($confronto['persone'])->toBe([])
        ->and(ConfrontoDelRendiconto::giornaleCambiato($versione))->toBeFalse()->and(ConfrontoDelRendiconto::avvisoInTesta($s['e26']->fresh()))->toBeNull();

    // La prova morde: nel giornale le scritture ci sono. In Via Roma nessuno ha nel conguaglio la fattura contestata (€ 150,00) e la commissione senza una voce
    // (€ 2,50): sono il risultato dell'anno, con la loro causa.
    expect(array_map(fn ($r) => [$r['importo'], $r['cause']], $chiusura->fresh()->righe['risultato']))->toBe($caso === 'Via Roma' ? [[-15000, ['di_nessuno' => -15000]], [-250, ['senza_voce' => -250]]] : [])
        ->and(count(gdcScritture($s['c']->id)))->toBeGreaterThan(0);
})->with(['Via Roma', 'il caso base'])->with(['nel_saldo', 'restano']);

it('il «secondo momento» del rendiconto è la cifra dei crediti dopo «Approva»', function (string $caso) {
    $s = $caso === 'Via Roma' ? gdlViaRoma($this) : chiCaso($this, $caso === 'a credito' ? ['spesa' => 230000] : ['prima_di_terminare' => fn (array $s) => bstSpesaPersonale($s, $s['e'], 4000, '2026-11-10', '2')]);
    $letto = app(ConguaglioDelRendiconto::class)->leggi($s['e26']->fresh());
    $detto = app(ConguaglioDelRendiconto::class)->righe($s['c'], $s['e26']->fresh(), $letto, [])['secondo_momento'];
    chiApprova($this, $s, ['rate_non_pagate' => 'restano']);
    $aCredito = collect($s['persone'] ?? [])->sum(fn ($p) => -gdcConto($s['c']->id, 'passate_gestioni', ['fino' => '2026-12-31', 'chiusura' => true, 'persona' => (int) $p->id]));
    expect(gdcConto($s['c']->id, 'crediti_condomini', ['fino' => '2026-12-31']))->toBe($detto['crediti_dopo'])->and($aCredito)->toBe($detto['a_credito']);
})->with(['Via Roma', 'con una spesa personale', 'a credito']);

it('la pagina «Stato patrimoniale» di un anno approvato mostra il dopo: crediti e riporti con i conguagli, e il risultato dell\'esercizio resta', function () {
    $s = chiCaso($this, ['spesa' => 260000]);
    bstSpesa($s, $s['e26'], 3000, '2026-12-20');
    $leggi = fn (bool $con) => app(StatoPatrimonialePaginaService::class)->costruisci($s['c'], $s['e26']->fresh(), null, $con);
    $prima = $leggi(true);
    chiApprova($this, $s, ['rate_non_pagate' => 'restano']);
    $dopo = $leggi(true);
    expect($prima['sintesi']['crediti_condomini'])->toBe(20000)->and($dopo['sintesi']['crediti_condomini'])->toBe(40000)->and($dopo['risultato_gestione']['risultato'])->toBe(-23000)
        ->and($prima['risultato_gestione']['risultato'])->toBe(-23000)->and($dopo['risultato_gestione']['costi'])->toBe($prima['risultato_gestione']['costi'])
        // «Da tutti gli esercizi» è ciò che le gestioni non hanno ancora chiuso: € 200,00 sono nei conguagli, € 30,00 nei riporti, e non resta niente.
        ->and([$prima['risultato_gestione']['cumulato'], $dopo['risultato_gestione']['cumulato']])->toBe([-23000, 0])
        ->and($leggi(false)['sintesi'])->toEqual($prima['sintesi'])->and($leggi(false)['risultato_gestione'])->toEqual($prima['risultato_gestione'])
        // La pagina dice quanto erano i crediti nel rendiconto votato, che è la cifra della scheda «Condòmini»; il rendiconto non ne ha bisogno.
        // Coda 1105: la cifra viene dalla versione approvata, con il suo numero.
        ->and([$prima['prima_della_chiusura'], $dopo['prima_della_chiusura'], $leggi(false)['prima_della_chiusura']])
        ->toBe([null, ['crediti_condomini' => 20000, 'versione' => (int) RendicontoVersione::where('esercizio_id', $s['e26']->id)->where('stato', 'approvata')->sole()->numero, 'al' => null], null])
        // I crediti per gestione sono la stessa cifra della foto.
        ->and(array_sum(array_column($dopo['per_gestione']['righe'], 'crediti')))->toBe(40000)->and(array_column($dopo['per_gestione']['righe'], 'costi'))->toBe(array_column($prima['per_gestione']['righe'], 'costi'));
});

it('nel rendiconto dell\'anno dopo il conguaglio di prima ha la sua colonna, finché una rata non lo prende', function () {
    $s = chiCaso($this);
    chiApprova($this, $s, ['rate_non_pagate' => 'restano']);
    $leggi = fn () => app(PosizioniDeiCondomini::class)->posizioni($s['c'], $s['e27']->fresh());
    $p = $leggi();
    $bianchi = collect($p['righe'])->firstWhere('anagrafica_id', $s['persone']['bianchi']->id);
    $rossi = collect($p['righe'])->firstWhere('anagrafica_id', $s['persone']['rossi']->id);
    // Rossi ha pagato tutte le rate: nell'elenco c'è per il solo conguaglio.
    expect($bianchi)->toMatchArray(['precedenti' => 20000, 'conguagli' => 10000, 'totale' => 30000])->and($rossi)->toMatchArray(['precedenti' => 0, 'conguagli' => 10000, 'totale' => 10000])
        ->and($p['mostra']['conguagli'])->toBeTrue()->and($p['riga_crediti']['differenza'])->toBe(0);
    $props = $this->actingAs($this->user)->get(route('admin.gestionale.esercizi.rendiconto.condomini', [$s['c'], $s['e27']]))->assertOk()->viewData('page')['props'];
    expect(json_encode($props))->toContain('"conguagli":10000');
    $stampa = fn (array $p) => view('pdf.gestionale.rendiconto_posizioni', ['condominio' => $s['c'], 'esercizio' => $s['e27'], 'posizioni' => $p])->render();
    expect($stampa(app(PosizioniDeiCondomini::class)->posizioni($s['c'], $s['e27']->fresh())))->toContain('Conguaglio approvato, non ancora in una rata')
        ->and($stampa(app(PosizioniDeiCondomini::class)->posizioni($s['c'], $s['e26']->fresh())))->not->toContain('Conguaglio approvato');

    DB::table('conti')->where('id', $s['voce']->id)->update(['importo' => 240000]);
    $piano = \App\Models\Gestionale\PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'nome' => 'Ordinaria 2027', 'stato' => 'approvato', 'tipo' => 'ordinario', 'numero_rate' => 4,
        'giorno_scadenza' => 5, 'data_prima_scadenza' => '2027-03-05', 'metodo_distribuzione' => 'rata_zero', 'applica_saldi' => true]);
    app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($piano, forzaApplicazioneSaldi: true, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $s['e27']);
    lcdEmetti($this, ['piano' => $piano->fresh()] + $s, [0], '2027-02-10');
    $p = $leggi();
    expect($p['mostra']['conguagli'])->toBeFalse()->and(collect($p['righe'])->firstWhere('anagrafica_id', $s['persone']['rossi']->id)['totale'])->toBe(10000)->and($p['riga_crediti']['differenza'])->toBe(0);
});

it('i conguagli a credito sono detti sotto le posizioni dell\'anno dopo, quanto ce n\'è sui riporti, finché un piano rate non li scala', function () {
    $s = chiCaso($this, ['spesa' => 230000]);
    chiApprova($this, $s, ['rate_non_pagate' => 'restano']);
    $leggi = fn (string $anno = 'e27') => app(PosizioniDeiCondomini::class)->posizioni($s['c'], $s[$anno]->fresh());
    $suiRiporti = -gdcConto($s['c']->id, 'passate_gestioni', ['chiusura' => true]);
    $stampa = fn (array $p) => html_entity_decode(view('pdf.gestionale.rendiconto_posizioni', ['condominio' => $s['c'], 'esercizio' => $s['e27'], 'posizioni' => $p])->render());
    expect($suiRiporti)->toBeGreaterThan(0)->and($leggi()['conguagli_a_credito'])->toBe($suiRiporti)->and($leggi('e26')['conguagli_a_credito'])->toBe(0)
        ->and($stampa($leggi()))->toContain('Conguagli approvati a credito dei condòmini')->and($stampa($leggi('e26')))->not->toContain('Conguagli approvati a credito');

    DB::table('conti')->where('id', $s['voce']->id)->update(['importo' => 240000]);
    $piano = \App\Models\Gestionale\PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'nome' => 'Ordinaria 2027', 'stato' => 'approvato', 'tipo' => 'ordinario', 'numero_rate' => 4,
        'giorno_scadenza' => 5, 'data_prima_scadenza' => '2027-03-05', 'metodo_distribuzione' => 'prima_rata', 'applica_saldi' => true]);
    app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($piano, forzaApplicazioneSaldi: true, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $s['e27']);
    expect($leggi()['conguagli_a_credito'])->toBe(0);
});

it('G10 ter: il «già versato» di Neri abbassa il risultato, perché il denaro era fra i riporti', function () {
    $s = cpcViaVerdi($this, ['gia_versato' => [['U1', 'pulizie', 200000, null]]]);
    cpcRateEIncassiConGiaVersato($this, $s);
    cpcSpese($s);
    // Nella scena il conto dei costi è di un altro tipo: qui serve com'è nel piano dei conti.
    DB::table('conti_contabili')->where('id', $s['giornale']['costi'])->update(['tipo' => 'costo']);
    $s['e26'] = $s['e'];
    $s['e27'] = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => 'aperto']);
    AggancioDellaGestione::aggancia($s['g'], $s['e27']);
    $s = chiTermina($this, $s);
    $usato = -(int) DB::table('righe_riparto')->where('piano_rate_id', $s['piano']->id)->where('tipo', 'netting')->sum('importo');
    $chiusura = chiApprova($this, $s, ['rate_non_pagate' => 'restano']);
    expect($usato)->toBe(150000)->and(array_map(fn ($r) => [$r['importo'], $r['cause']], $chiusura->fresh()->righe['risultato']))->toBe([[-$usato, ['gia_versato' => -$usato]]]);
});

it('G22: Rossi muore dopo il clic e prima del piano: la rata la deve l\'erede, una volta sola, e del defunto non resta niente', function (string $metodo) {
    $this->travelTo('2026-01-10 10:00:00');
    $b = Beta51Scenario::nuovo($this)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($b->c);
    $b->voce('Ordinaria', 'Pulizie', 120000, ['Proprietà' => 100]);
    $b->pianoOrdinario('Preventivo 2026', 'Ordinaria', numeroRate: 4, primaScadenza: '2026-02-05');
    $b->genera('Preventivo 2026');
    $this->travelTo('2026-12-10 10:00:00');
    $b->emetti('Preventivo 2026', '2026-12-31')->assertSessionHasNoErrors();
    $s = ['c' => $b->c, 'e' => $b->e, 'e26' => $b->e, 'g' => $b->gestioni['Ordinaria']['g'], 'immobili' => $b->unita, 'voce' => \App\Models\Gestionale\Conto::where('nome', 'Pulizie')->latest('id')->first(), 'giornale' => [
        'costi' => DB::table('conti_contabili')->insertGetId(['condominio_id' => $b->c->id, 'codice' => '60.99', 'nome' => 'Costi', 'tipo' => 'costo', 'categoria' => 'costi', 'created_at' => now(), 'updated_at' => now()]),
        'debiti' => DB::table('conti_contabili')->insertGetId(['condominio_id' => $b->c->id, 'codice' => '40.99', 'nome' => 'Debiti', 'tipo' => 'passivo', 'categoria' => 'debiti', 'created_at' => now(), 'updated_at' => now()])]];
    bstSpesa($s, $s['e'], 130000, '2026-12-01');
    $s['persone'] = ['rossi' => $b->persona('rossi'), 'verdi' => $b->persona('verdi'), 'bianchi' => $b->persona('bianchi')];
    $s['e27'] = apriIl2027((int) $b->c->id, (int) $s['g']->id, (int) $b->e->id, 'terminato');
    $this->travelTo('2027-02-10 10:00:00');
    cdpVersione($s['e26']->fresh());
    chiApprova($this, $s);
    expect(gdcPersona($s, 'rossi'))->toBe([78000, 0]);
    $this->travelTo('2027-03-10 10:00:00');
    $b->passaggio('successione', '4', 'rossi', null, '2027-03-01', ['eredi' => ['bianchi' => 100], 'arretrato' => 'eredi']);
    DB::table('conti')->where('id', $s['voce']->id)->update(['importo' => 120000]);
    $piano = \App\Models\Gestionale\PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'nome' => 'Preventivo 2027', 'stato' => 'approvato', 'tipo' => 'ordinario',
        'numero_rate' => 4, 'giorno_scadenza' => 5, 'data_prima_scadenza' => '2027-04-05', 'metodo_distribuzione' => $metodo, 'applica_saldi' => true]);
    app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($piano, forzaApplicazioneSaldi: true, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $s['e27']);
    $s27 = ['piano' => $piano->fresh()] + $s;
    lcdEmetti($this, $s27, DB::table('rate')->where('piano_rate_id', $piano->id)->orderBy('numero_rata')->pluck('numero_rata')->all(), '2027-03-10');
    // L'erede: € 780,00 del 2026 e € 720,00 del 2027. Del defunto, con il saldo e la coppia contraria, niente.
    $rossi27 = (int) \App\Models\Gestionale\RataQuote::where('anagrafica_id', $s['persone']['rossi']->id)->whereHas('rata', fn ($q) => $q->where('piano_rate_id', $piano->id))->sum('importo');
    expect(gdcPersona($s, 'rossi')[0])->toBe($rossi27)->and(gdcPersona($s, 'rossi')[0] + gdcPersona($s, 'bianchi')[0])->toBe(78000 + 72000);
})->with(['rata_zero', 'tutte_rate']);

it('il registro di contabilità e il riepilogo finanziario di un anno approvato restano com\'erano; il libro giornale mostra le scritture della chiusura', function () {
    $s = gdlViaRoma($this);
    $pagina = function (string $rotta) use ($s) {
        // Una commissione senza voce non si assegna più in un anno approvato: è lo stato dell'esercizio, non una cifra. Lo stesso la strada della chiusura
        // sopra le schede del rendiconto (tappa 5): con «Approva» passa al passo dopo, e la provano Beta3_113ConguaglioPortatoTest e Beta3_113StradaDellaChiusuraTest.
        $p = $this->actingAs($this->user)->get(route($rotta, [$s['c'], $s['e26']]))->assertOk()->viewData('page')['props'];

        return array_diff_key(json_decode(json_encode($p), true), array_flip(['auth', 'ziggy', 'errors', 'flash', 'back_url', 'commissioni_assegnabili', 'esercizio', 'esercizi', 'condominio', 'condomini', 'strada_chiusura']));
    };
    $uguali = ['admin.gestionale.esercizi.registro-contabilita.index', 'admin.gestionale.esercizi.rendiconto.riepilogo'];
    $prima = array_map($pagina, array_combine($uguali, $uguali));
    $giornale = $pagina('admin.gestionale.esercizi.scritture.index');
    chiApprova($this, $s, ['rate_non_pagate' => 'restano']);
    foreach ($uguali as $rotta) {
        expect(GdlDiversi::fra($prima[$rotta], $pagina($rotta)))->toBe([], $rotta);
    }
    expect(json_encode($giornale, JSON_UNESCAPED_UNICODE))->not->toContain('Chiusura del 2026')
        ->and(json_encode($pagina('admin.gestionale.esercizi.scritture.index'), JSON_UNESCAPED_UNICODE))->toContain('Chiusura del 2026, conguagli');
    $this->get(route('admin.gestionale.esercizi.libro-mastro.print', [$s['c'], $s['e26']]))->assertOk();
});

it('l\'estratto conto e gli interessi non contano il conguaglio due volte: ognuno deve i suoi saldi e le sue rate', function () {
    $s = chiCaso($this);
    chiApprova($this, $s);
    $this->travelTo('2027-06-10 10:00:00');
    $deve = fn (string $chi) => app(\App\Services\Gestionale\EstrattoContoDellaPersona::class)->ledger($s['c'], $s['e27']->fresh(), $s['persone'][$chi]->fresh())[1]['saldo_raw'];
    expect($deve('bianchi'))->toBe(30000)->and($deve('rossi'))->toBe(10000)->and((int) Saldo::sum('saldo_iniziale'))->toBe(40000);
});

it('con 200 unità le scritture non rallentano il clic né l\'emissione', function () {
    $unita = [];
    for ($i = 1; $i <= 200; $i++) {
        $unita[(string) $i] = ["p{$i}", 5];
    }
    $s = chiCaso($this, ['unita' => $unita, 'pagate' => [], 'spesa' => 260000]);
    $t = hrtime(true);
    chiApprova($this, $s);
    $clic = (hrtime(true) - $t) / 1e9;
    DB::table('conti')->where('id', $s['voce']->id)->update(['importo' => 240000]);
    $piano = \App\Models\Gestionale\PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'nome' => 'Ordinaria 2027', 'stato' => 'approvato', 'tipo' => 'ordinario', 'numero_rate' => 4,
        'giorno_scadenza' => 5, 'data_prima_scadenza' => '2027-03-05', 'metodo_distribuzione' => 'tutte_rate', 'applica_saldi' => true]);
    app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($piano, forzaApplicazioneSaldi: true, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $s['e27']);
    $t = hrtime(true);
    lcdEmetti($this, ['piano' => $piano->fresh()] + $s, [1], '2027-02-10');
    $emissione = (hrtime(true) - $t) / 1e9;
    expect($clic)->toBeLessThan(15.0)->and($emissione)->toBeLessThan(10.0)
        // Ognuno ha € 12,00 di rate del 2026 non pagate, € 1,00 di conguaglio e la prima rata del 2027 da € 3,00: il saldo nella rata non si conta due volte.
        ->and(gdcConto($s['c']->id, 'crediti_condomini', ['persona' => $s['persone']['p7']->id]))->toBe(1200 + 100 + 300);
});

it('le rate emesse prima della 1.10, con i saldi fra le quote, non fanno un avanzo finto: la cifra torna fra i riporti, con la sua causa', function () {
    // La prima rata di Bianchi porta € 50,00 di un saldo dell'anno prima, e l'emissione di allora li ha scritti su «Quote emesse» con la spesa.
    $s = chiCaso($this, ['prima_di_terminare' => function (array $s) {
        $quota = \App\Models\Gestionale\RataQuote::findOrFail(lcdQuota($s, 'bianchi', 1));
        $spesa = (int) $quota->importo;
        $quota->update(['importo' => $spesa + 5000, 'regole_calcolo' => ['importi' => ['quota_pura_gestione' => $spesa, 'saldo_usato' => 5000]]]);
        $righe = fn () => DB::table('righe_scritture')->where('scrittura_id', $quota->scrittura_contabile_id);
        $righe()->where('rata_id', $quota->rata_id)->where('anagrafica_id', $quota->anagrafica_id)->increment('importo', 5000);
        $righe()->whereIn('conto_contabile_id', DB::table('conti_contabili')->where('condominio_id', $s['c']->id)->where('ruolo', 'gestione_rate')->pluck('id'))->limit(1)->increment('importo', 5000);
    }]);
    $chiusura = chiApprova($this, $s, ['rate_non_pagate' => 'restano']);
    expect(array_map(fn ($r) => [$r['importo'], $r['cause']], $chiusura->fresh()->righe['risultato']))->toBe([[5000, ['emissioni' => 5000]]])
        ->and(gdcConto($s['c']->id, 'passate_gestioni', ['persona' => null]))->toBe(-5000);
});

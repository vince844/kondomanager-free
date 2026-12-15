<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Services\Gestionale\Esercizi\ProspettoChiusuraApertura;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/Beta4_113CompensaUnitaScenario.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Compensare le unità della stessa persona all'apertura (1.13.0-beta.4, Coda 1057; decisioni 1383, 1385, 1387). Il progetto:
 * `docs/riferimenti/beta4_1_13_lavori/progetto_1057.md`, sezione 6.
 */

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
});

afterEach(function () {
    gdcControllaTutto();
    \Illuminate\Support\Carbon::setTestNow();
});

it('prova B: una sola unità, conguaglio − € 100,00 e la rata non pagata € 100,00 nel saldo, torna nel prospetto anche senza un saldo', function () {
    // Bianchi e Rossi a 500 millesimi, quote da € 300,00; la spesa di € 2.200,00 dà a ognuno − € 100,00. Rossi non paga € 100,00 della rata 4.
    $s = chiCaso($this, ['spesa' => 220000, 'pagate' => ['bianchi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000], 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 20000]]]);
    chiApprova($this, $s);

    expect(chiSaldi($s, 'rossi'))->toBe([]);
    $riga = collect(ProspettoChiusuraApertura::per($s['e26']->fresh())['condomini']['righe'])->firstWhere('anagrafica_id', (int) $s['persone']['rossi']->id);
    expect($riga)->toMatchArray(['approvato' => -10000, 'portato' => -10000, 'torna' => true]);
});

it('1. spenta, identico a oggi: due saldi, − € 50,00 e € 200,00, nessuna compensazione e nessuna scrittura nuova', function () {
    $s = cmpCaso($this);
    $c = chiApprova($this, $s);

    expect(cmpSaldi($s))->toBe(['bianchi|1|Ordinaria 2026' => -12500, 'rossi|2|Ordinaria 2026' => 20000, 'rossi|3|Ordinaria 2026' => -5000])
        ->and(array_column($c->righe['persone'], 'compensato'))->each->toBe(0)
        ->and(cmpScritture($s, 'compensate'))->toBe([])
        ->and(cmpQuoteDelPiano($s, cmpPiano27($s)))->toBe(['bianchi|1' => 120000 - 12500, 'rossi|2' => 48000 + 20000, 'rossi|3' => 72000 - 5000]);
});

it('2. accesa, il caso della Coda: un saldo solo, € 150,00, con la descrizione; la scrittura «unità compensate»; il piano del 2027 dà € 150,00 all\'appartamento', function () {
    $s = cmpCaso($this);
    $c = chiApprova($this, $s, ['compensa' => [cmpScelta($s, 'rossi')]]);

    expect(cmpSaldi($s))->toBe(['bianchi|1|Ordinaria 2026' => -12500, 'rossi|2|Ordinaria 2026' => 15000]);
    $saldo = \App\Models\Saldo::where('esercizio_id', $s['e27']->id)->where('immobile_id', $s['immobili']['2']->id)->firstOrFail();
    expect($saldo->descrizione)->toBe('Dal 2026: conguaglio € 120,00, rate non pagate € 80,00, credito dell\'Int. 3 − € 50,00');
    $righe = collect($c->righe['persone'])->keyBy(fn ($r) => $r['unita']);
    expect($righe['Int. 3'])->toMatchArray(['conguaglio' => -5000, 'compensato' => 5000, 'totale' => 0])
        ->and($righe['Int. 2'])->toMatchArray(['conguaglio' => 12000, 'compensato' => -5000, 'totale' => 15000])
        ->and(cmpScritture($s, 'compensate'))->toBe(['Chiusura del 2026, unità della stessa persona compensate — Ordinaria 2026' => [
            ['passate_gestioni', 'dare', 5000, 'rossi', 3, 'Il credito di Rossi sull\'Int. 3 paga l\'Int. 2'],
            ['crediti_condomini', 'avere', 5000, 'rossi', 2, 'Il credito di Rossi sull\'Int. 3 paga l\'Int. 2'],
        ]])
        ->and(cmpQuoteDelPiano($s, cmpPiano27($s)))->toBe(['bianchi|1' => 120000 - 12500, 'rossi|2' => 48000 + 15000, 'rossi|3' => 72000]);
});

/** La seconda gestione dentro lo scenario, prima della versione; poi, se serve, agganciata al 2027 e la versione. */
function cmpConSeconda($test, array $o, array $seconda, bool $agganciata): array
{
    $s = cmpCaso($test, $o + ['versione' => false, 'prima_di_terminare' => function (array &$s) use ($test, $seconda) { $s = cmpSecondaGestione($test, $s, $seconda); }]);
    if ($agganciata) {
        \App\Services\Gestionale\Esercizi\AggancioDellaGestione::aggancia($s['g2'], $s['e27']);
    }
    $s['versione'] = cdpVersione($s['e26']->fresh());

    return $s;
}

/** La carta delle unità compensate di una lettura, e la persona. */
function cmpCarta(array $s, array $scelte = []): ?array
{
    $r = \App\Services\Gestionale\Esercizi\ChiusuraDellEsercizio::anteprima($s['c'], $s['e26']->fresh(), chiScelte($scelte));

    return $r->compensazione === null || $r->compensazione->persone === [] && $r->compensazione->nonCompaiono === [] ? null : ['persone' => $r->compensazione->persone, 'non' => $r->compensazione->nonCompaiono, 'riporto' => $r];
}

// --- Le trappole ------------------------------------------------------------------------------------------------------------------------------

it('3. le trappole: il box ha solo il conguaglio a credito e nessuna rata da scalare; con la compensazione il saldo non nasce e il giornale torna', function () {
    // Il box (− € 50,00) ha tutte le rate pagate: niente da scalare. La compensazione lo porta a € 0,00: nessun saldo, e la trappola non scatta.
    $s = cmpCaso($this);
    $c = chiApprova($this, $s, ['compensa' => [cmpScelta($s, 'rossi')]]);

    $box = collect($c->righe['persone'])->firstWhere('unita', 'Int. 3');
    expect($box)->toMatchArray(['conguaglio' => -5000, 'non_pagate' => 0, 'compensato' => 5000, 'totale' => 0])
        ->and(\App\Models\Saldo::where('esercizio_id', $s['e27']->id)->where('immobile_id', $s['immobili']['3']->id)->exists())->toBeFalse();
    // gdcControllaTutto, in afterEach, rilegge il giornale.
});

// --- Più unità a debito: la divisione --------------------------------------------------------------------------------------------------------

/** Rossi con il box − € 60,00, l'appartamento € 200,00 e la cantina € 100,00 (decisione 1383 (2)). */
function cmpTreUnita($test, array $personale = ['2' => 24000, '5' => 12000]): array
{
    return cmpCaso($test, ['unita' => ['1' => ['bianchi', 400], '2' => ['rossi', 200], '3' => ['rossi', 300], '5' => ['rossi', 100]], 'spesa' => 220000, 'personale' => $personale,
        'pagate' => ['bianchi' => [1 => 24000, 2 => 24000, 3 => 24000, 4 => 24000], 'rossi' => [1 => 36000, 2 => 36000, 3 => 36000, 4 => 36000]]]);
}
/** La chiave della carta per un'unità dell'ordinaria: «arrivo|unità|origine». */
function cmpChiave(array $s, string $unita): string
{
    return $s['g']->id . '|' . $s['immobili'][$unita]->id . '|' . $s['g']->id;
}

it('6a. più unità a debito: di serie in proporzione ai debiti, € 40,00 e € 20,00, con i campi', function () {
    $s = cmpTreUnita($this);
    $p = cmpCarta($s)['persone'][0];
    expect($p['proposte']['compensa']['importi'])->toBe([cmpChiave($s, '2') => 4000, cmpChiave($s, '5') => 2000])
        ->and($p['proposte']['compensa']['campi'])->toBeTrue()
        ->and($p['proposte']['compensa']['gruppi'][0])->toMatchArray(['totale' => 6000, 'campi' => true, 'frase' => 'Le cifre devono fare € 60,00, il credito dell\'Int. 3.'])
        ->and($p['proposte']['compensa']['testo'])->toBe('Il credito dell\'Int. 3, € 60,00, paga € 40,00 l\'Int. 2 e € 20,00 l\'Int. 5, in proporzione ai debiti. Nel 2027: Int. 3 € 0,00, Int. 2 € 160,00, Int. 5 € 80,00.')
        ->and($p['riassunto'])->toBe('Ordinaria 2026 · Int. 3 − € 60,00 · Int. 2 € 200,00 · Int. 5 € 100,00');

    chiApprova($this, $s, ['compensa' => [cmpScelta($s, 'rossi')]]);
    expect(cmpSaldi($s))->toBe(['bianchi|1|Ordinaria 2026' => -8000, 'rossi|2|Ordinaria 2026' => 16000, 'rossi|5|Ordinaria 2026' => 8000]);
});

it('6b. le cifre scritte: € 0,00 e € 60,00 «come hai scritto tu»', function () {
    $s = cmpTreUnita($this);
    $scelta = cmpScelta($s, 'rossi', 'compensa', [cmpChiave($s, '2') => 0, cmpChiave($s, '5') => 6000]);
    $p = cmpCarta($s, ['compensa' => [$scelta]])['persone'][0];
    expect($p['come_scritto'])->toBeTrue()
        ->and($p['testo'])->toBe('Il credito dell\'Int. 3, € 60,00, paga € 60,00 l\'Int. 5, come hai scritto tu. Nel 2027: Int. 3 € 0,00, Int. 2 € 200,00, Int. 5 € 40,00.');

    chiApprova($this, $s, ['compensa' => [$scelta]]);
    expect(cmpSaldi($s))->toBe(['bianchi|1|Ordinaria 2026' => -8000, 'rossi|2|Ordinaria 2026' => 20000, 'rossi|5|Ordinaria 2026' => 4000]);
});

it('6c. le cifre che non tornano: il clic si ferma, con la frase, e non scrive niente', function () {
    $s = cmpTreUnita($this);
    expect(fn () => chiApprova($this, $s, ['compensa' => [cmpScelta($s, 'rossi', 'compensa', [cmpChiave($s, '2') => 5000, cmpChiave($s, '5') => 2000])]]))
        ->toThrow(\App\Exceptions\Gestionale\ChiusuraRifiutataException::class, 'La divisione del credito di Rossi non torna: € 70,00 su € 60,00. Correggi le cifre nella carta.');
    expect(\App\Models\Saldo::where('esercizio_id', $s['e27']->id)->exists())->toBeFalse();

    expect(fn () => chiApprova($this, $s, ['compensa' => [cmpScelta($s, 'rossi', 'compensa', [cmpChiave($s, '2') => -1000, cmpChiave($s, '5') => 7000])]]))
        ->toThrow(\App\Exceptions\Gestionale\ChiusuraRifiutataException::class, 'La cifra dell\'Int. 2 di Rossi è sotto zero: scrivi € 0,00 o di più.');
});

it('6d. una cifra più grande del debito della sua unità si rifiuta', function () {
    // La cantina ha € 30,00 di debito.
    $s = cmpTreUnita($this, ['2' => 24000, '5' => 5000]);
    expect(fn () => chiApprova($this, $s, ['compensa' => [cmpScelta($s, 'rossi', 'compensa', [cmpChiave($s, '2') => 2000, cmpChiave($s, '5') => 4000])]]))
        ->toThrow(\App\Exceptions\Gestionale\ChiusuraRifiutataException::class, 'L\'Int. 5 di Rossi ha € 30,00 di debito: non può prendere € 40,00 di credito.');
});

it('6e. un credito di un euro si divide in centesimi interi: € 0,67 e € 0,33', function () {
    $s = cmpTreUnita($this, ['2' => 24000, '3' => 5900, '5' => 12000]);
    $p = cmpCarta($s)['persone'][0];
    expect($p['proposte']['compensa']['importi'])->toBe([cmpChiave($s, '2') => 67, cmpChiave($s, '5') => 33]);
});

it('6f. un credito più grande dei debiti: i debiti si pagano tutti, e il resto del credito resta al box', function () {
    $s = cmpTreUnita($this, ['2' => 6000, '5' => 3000]);
    $p = cmpCarta($s)['persone'][0];
    expect($p['proposte']['compensa']['campi'])->toBeFalse();

    chiApprova($this, $s, ['compensa' => [cmpScelta($s, 'rossi')]]);
    expect(cmpSaldi($s))->toBe(['bianchi|1|Ordinaria 2026' => -8000, 'rossi|3|Ordinaria 2026' => -3000]);
});

it('6g. le cifre scritte per righe che non ci sono più (la gestione di arrivo cambiata): valgono come non scritte, e torna la proporzione', function () {
    $s = cmpTreUnita($this);
    $proposta = cmpCarta($s)['persone'][0]['proposte']['compensa']['importi'];
    // Lo scettico: le chiavi hanno dentro la gestione di arrivo; con l'arrivo cambiato le cifre restavano sotto le chiavi vecchie e contavano € 0,00.
    $vecchie = ['999|' . $s['immobili']['2']->id . '|' . $s['g']->id => 0, '999|' . $s['immobili']['5']->id . '|' . $s['g']->id => 6000];
    $p = cmpCarta($s, ['compensa' => [cmpScelta($s, 'rossi', 'compensa', $vecchie)]])['persone'][0];
    expect($p)->toMatchArray(['scelta' => 'compensa', 'importi' => null, 'come_scritto' => false, 'errore' => null])
        ->and($p['proposte']['compensa']['importi'])->toBe($proposta);
    // Una chiave in più o in meno è lo stesso.
    $p = cmpCarta($s, ['compensa' => [cmpScelta($s, 'rossi', 'compensa', [cmpChiave($s, '2') => 6000])]])['persone'][0];
    expect($p)->toMatchArray(['importi' => null, 'come_scritto' => false, 'errore' => null]);
});

// --- Fra gestioni (decisione 1385) ------------------------------------------------------------------------------------------------------------

it('5. il credito dell\'ordinaria per il debito di una straordinaria finita «Su una gestione sua»: solo la casella, che cambia le cifre; «Compensa» non basta', function () {
    // Ordinaria: il box di Rossi a − € 60,00, l'appartamento a € 0,00. Il Tetto, finito: l'appartamento a € 300,00 di spese personali.
    $o = ['personale' => ['2' => 5000, '3' => 1500], 'pagate' => ['bianchi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000], 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000]]];
    $s = cmpConSeconda($this, $o, ['nome' => 'Tetto', 'tipo' => 'straordinaria', 'personale' => ['2' => 30000]], false);
    $g2 = [$s['g2']->id => 'sua'];

    $p = cmpCarta($s, ['gestioni' => $g2])['persone'][0];
    expect($p)->toMatchArray(['ha_stessa' => false, 'ha_fra' => true, 'casella' => 'Usa il credito dell\'Ordinaria 2026 per il Tetto', 'frase_1135' => null,
        'riassunto' => 'Int. 3 − € 60,00 nell\'Ordinaria 2026 · Int. 2 € 300,00 sul Tetto, finito'])
        ->and($p['proposte']['compensa'])->toBeNull();

    // «Compensa» da solo non cambia niente.
    $r = cmpCarta($s, ['gestioni' => $g2, 'compensa' => [cmpScelta($s, 'rossi')]])['riporto'];
    expect($r->compensazione->movimenti)->toBe([]);

    chiApprova($this, $s, ['gestioni' => $g2, 'compensa' => [cmpScelta($s, 'rossi', 'anche_fra_gestioni')]]);
    expect(cmpSaldi($s))->toBe(['bianchi|1|Ordinaria 2026' => -12500, 'rossi|2|Tetto' => 24000])
        ->and(array_keys(cmpScritture($s, 'credito')))->toBe(['Chiusura del 2026, credito passato al Tetto — Ordinaria 2026', 'Chiusura del 2026, credito dall\'Ordinaria 2026 — Tetto']);
    $scritture = cmpScritture($s, 'credito');
    expect($scritture['Chiusura del 2026, credito passato al Tetto — Ordinaria 2026'])->toBe([
        ['passate_gestioni', 'dare', 6000, 'rossi', 3, 'Il credito di Rossi passa al Tetto, scelto dall\'amministratore'],
        ['passate_gestioni', 'avere', 6000, 'rossi', null, 'Il credito di Rossi passa al Tetto, scelto dall\'amministratore'],
    ]);
});

it('5b. la stessa straordinaria «Sull\'ordinaria»: il credito e il debito sono nella stessa gestione, basta «Compensa»; la conferma ha la riga «Compensato con altre gestioni»', function () {
    $o = ['personale' => ['2' => 5000, '3' => 1500], 'pagate' => ['bianchi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000], 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000]]];
    $s = cmpConSeconda($this, $o, ['nome' => 'Tetto', 'tipo' => 'straordinaria', 'personale' => ['2' => 30000]], false);
    $scelte = ['gestioni' => [$s['g2']->id => 'ordinaria'], 'compensa' => [cmpScelta($s, 'rossi')]];

    $p = cmpCarta($s, $scelte)['persone'][0];
    expect($p)->toMatchArray(['ha_stessa' => true, 'ha_fra' => false, 'casella' => null]);

    // La pagina: la colonna dell'ordinaria riprende il credito, quella del Tetto lo toglie.
    $pagina = $this->actingAs($this->user)->get(route('admin.gestionale.esercizi.approvazione', ['condominio' => $s['c']->id, 'esercizio' => $s['e26']->id]) . '?' . http_build_query(['scelte' => json_encode(chiScelte($scelte))]))
        ->assertOk()->viewData('page')['props'];
    $colonne = collect($pagina['conferma']['riporto']['per_gestione'])->keyBy('nome');
    expect($colonne['Ordinaria 2026']['compensato'])->toBe(6000)->and($colonne['Tetto']['compensato'])->toBe(-6000)
        ->and($pagina['conferma']['riporto']['persone_compensate'])->toBe(1)
        ->and($pagina['conferma']['compensa'][0]['chi'])->toBe('Rossi');

    chiApprova($this, $s, $scelte);
    expect(cmpSaldi($s))->toBe(['bianchi|1|Ordinaria 2026' => -12500, 'rossi|2|Ordinaria 2026' => 24000]);
    // Lo scettico: ogni gamba nella gestione d'origine della sua riga. Il Tetto tiene sull'Int. 2 il credito che la rata del saldo chiuderà (€ 240,00); l'ordinaria
    // non ha niente in sospeso. Scritta nella gestione di arrivo, la gamba lasciava € 60,00 aperti nel Tetto e − € 60,00 nell'ordinaria.
    $crediti = DB::table('righe_scritture as rs')->join('scritture_contabili as sc', 'sc.id', '=', 'rs.scrittura_id')->join('conti_contabili as cc', 'cc.id', '=', 'rs.conto_contabile_id')
        ->join('gestioni as g', 'g.id', '=', 'sc.gestione_id')->where('sc.condominio_id', $s['c']->id)->where('cc.ruolo', 'crediti_condomini')->where('rs.anagrafica_id', $s['persone']['rossi']->id)
        ->groupBy('g.nome', 'rs.immobile_id')->selectRaw("g.nome, rs.immobile_id, sum(case when rs.tipo_riga = 'dare' then rs.importo else -rs.importo end) as n")->get()
        ->mapWithKeys(fn ($r) => [$r->nome . '|' . array_search((int) $r->immobile_id, array_map(fn ($i) => (int) $i->id, $s['immobili']), true) => (int) $r->n])->all();
    ksort($crediti);
    expect($crediti)->toBe(['Ordinaria 2026|2' => 0, 'Ordinaria 2026|3' => 0, 'Tetto|2' => 24000, 'Tetto|3' => 0])
        ->and(array_map(fn ($righe) => array_map(fn ($r) => array_slice($r, 0, 5), $righe), cmpScritture($s, 'compensate')))->toBe([
            'Chiusura del 2026, unità della stessa persona compensate — Ordinaria 2026' => [['passate_gestioni', 'dare', 6000, 'rossi', 3], ['passate_gestioni', 'avere', 6000, 'rossi', null]],
            'Chiusura del 2026, unità della stessa persona compensate — Tetto' => [['passate_gestioni', 'dare', 6000, 'rossi', null], ['crediti_condomini', 'avere', 6000, 'rossi', 2]],
        ]);
});

it('7. la stessa unità in due gestioni, con la casella: l\'ordinaria a € 0,00, il Riscaldamento a € 150,00; il risultato dell\'anno non cambia (prova A)', function () {
    $o = ['unita' => ['1' => ['bianchi', 500], '2' => ['rossi', 500]], 'spesa' => 230000, 'personale' => [],
        'pagate' => ['bianchi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000], 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000]]];
    $s = cmpConSeconda($this, $o, ['personale' => ['2' => 20000]], true);

    $p = cmpCarta($s)['persone'][0];
    expect($p)->toMatchArray(['ha_stessa' => false, 'ha_fra' => true, 'casella' => 'Usa il credito dell\'Ordinaria 2026 per il Riscaldamento'])
        ->and($p['proposte']['unita']['testo'])->toBe('Nel 2027: Ordinaria 2026, Int. 2 − € 50,00; Riscaldamento, Int. 2 € 200,00. Come oggi.');

    $senza = cmpCarta($s)['riporto'];
    $con = cmpCarta($s, ['compensa' => [cmpScelta($s, 'rossi', 'anche_fra_gestioni')]])['riporto'];
    expect($con->righe['risultato'] ?? null)->toEqual($senza->righe['risultato'] ?? null);

    chiApprova($this, $s, ['compensa' => [cmpScelta($s, 'rossi', 'anche_fra_gestioni')]]);
    expect(cmpSaldi($s))->toBe(['bianchi|1|Ordinaria 2026' => -5000, 'rossi|2|Riscaldamento' => 15000]);
    $saldo = \App\Models\Saldo::where('esercizio_id', $s['e27']->id)->where('gestione_id', $s['g2']->id)->firstOrFail();
    expect($saldo->descrizione)->toContain('credito dell\'Ordinaria 2026 (Int. 2) − € 50,00');
});

it('7b. il Riscaldamento portato nell\'ordinaria: la stessa unità due volte nella stessa gestione, e la riga che viene dal Riscaldamento lo dice', function () {
    $o = ['unita' => ['1' => ['bianchi', 500], '2' => ['rossi', 500]], 'spesa' => 230000, 'personale' => [],
        'pagate' => ['bianchi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000], 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000]]];
    $s = cmpConSeconda($this, $o, ['personale' => ['2' => 20000]], false);
    $nell = ['gestioni' => [$s['g2']->id => 'ordinaria']];

    $p = cmpCarta($s, $nell)['persone'][0];
    expect($p)->toMatchArray(['ha_stessa' => true, 'ha_fra' => false])
        ->and($p['riassunto'])->toBe('Ordinaria 2026 · Int. 2 − € 50,00 · Int. 2 dal Riscaldamento € 200,00')
        ->and(array_column($p['righe'], 'unita'))->toBe(['Int. 2', 'Int. 2 dal Riscaldamento'])
        ->and($p['proposte']['compensa']['testo'])->toStartWith('Il credito dell\'Int. 2, € 50,00, paga l\'Int. 2 dal Riscaldamento. Nel 2027 l\'Int. 2 parte da € 0,00 e l\'Int. 2 dal Riscaldamento da € 150,00.');

    $senza = cmpCarta($s, $nell)['riporto'];
    $con = cmpCarta($s, $nell + ['compensa' => [cmpScelta($s, 'rossi', 'compensa')]])['riporto'];
    expect($con->righe['risultato'] ?? null)->toEqual($senza->righe['risultato'] ?? null);
});

it('8. con tutte e due: prima la stessa gestione, poi le altre', function () {
    $o = ['spesa' => 210000, 'personale' => ['2' => 12000],
        'pagate' => ['bianchi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000], 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000]]];
    $s = cmpConSeconda($this, $o, ['personale' => ['2' => 20000]], true);

    $p = cmpCarta($s)['persone'][0];
    expect($p)->toMatchArray(['ha_stessa' => true, 'ha_fra' => true, 'casella' => 'Usa il credito dell\'Ordinaria 2026 per il Riscaldamento'])
        ->and($p['proposte']['anche_fra_gestioni']['campi'])->toBeFalse()
        ->and($p['proposte']['anche_fra_gestioni']['testo'])->toBe('Prima € 60,00 all\'Int. 2 nell\'Ordinaria 2026, poi € 30,00 al Riscaldamento. Nel 2027: Ordinaria 2026, Int. 3 € 0,00 e Int. 2 € 0,00; Riscaldamento € 170,00. Il giornale dirà che l\'hai scelto tu.');

    $solo = cmpCarta($s, ['compensa' => [cmpScelta($s, 'rossi')]])['riporto'];
    expect(collect($solo->righe)->where('anagrafica_id', (int) $s['persone']['rossi']->id)->mapWithKeys(fn ($r) => [$r['unita'] . '|' . $r['gestione'] => $r['totale']])->all())
        ->toBe(['Int. 2|Ordinaria 2026' => 0, 'Int. 3|Ordinaria 2026' => -3000, 'Int. 2|Riscaldamento' => 20000]);

    chiApprova($this, $s, ['compensa' => [cmpScelta($s, 'rossi', 'anche_fra_gestioni')]]);
    expect(cmpSaldi($s))->toBe(['bianchi|1|Ordinaria 2026' => -15000, 'rossi|2|Riscaldamento' => 17000]);
});

it('8b. il credito in due gestioni e il debito in una: la casella dice solo il credito che passa all\'altra gestione', function () {
    $o = ['personale' => ['2' => 30000],
        'pagate' => ['bianchi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000], 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000]]];
    $s = cmpConSeconda($this, $o, ['spesa' => 80000], true);

    $p = cmpCarta($s)['persone'][0];
    expect($p)->toMatchArray(['ha_stessa' => true, 'ha_fra' => true, 'casella' => 'Usa il credito del Riscaldamento per l\'Ordinaria 2026']);
});

it('9. il credito di una straordinaria finita, «Su una gestione sua», per l\'ordinaria: la frase sull\'art. 1135', function () {
    $o = ['unita' => ['1' => ['bianchi', 500], '2' => ['rossi', 500]], 'personale' => ['2' => 27500],
        'pagate' => ['bianchi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000], 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000]]];
    $s = cmpConSeconda($this, $o, ['nome' => 'Facciata', 'tipo' => 'straordinaria', 'spesa' => 92000], false);
    $g2 = [$s['g2']->id => 'sua'];

    $p = cmpCarta($s, ['gestioni' => $g2])['persone'][0];
    expect($p['casella'])->toBe('Usa il credito della Facciata per l\'Ordinaria 2026')
        ->and($p['frase_1135'])->toBe('Il credito viene dalla Facciata, finita. Usalo per un\'altra gestione solo se l\'assemblea non ne ha deciso un altro uso (art. 1135 n. 3 c.c.).')
        ->and($p['riassunto'])->toBe('Int. 2 − € 40,00 sulla Facciata, finita · Int. 2 € 150,00 nell\'Ordinaria 2026');

    chiApprova($this, $s, ['gestioni' => $g2, 'compensa' => [cmpScelta($s, 'rossi', 'anche_fra_gestioni')]]);
    expect(cmpSaldi($s))->toBe(['bianchi|1|Facciata' => -4000, 'bianchi|1|Ordinaria 2026' => -12500, 'rossi|2|Ordinaria 2026' => 11000]);
});

// --- Chi non compare ------------------------------------------------------------------------------------------------------------------------

it('4. proprietario di un\'unità e inquilino di un\'altra: non compare, e una scelta mandata a mano non cambia niente', function () {
    // Rossi ha l'appartamento di proprietà (a debito) e il box in affitto (a credito): due ruoli diversi, la carta non lo propone (decisione 1383 (3)).
    $s = cmpCaso($this, ['prima_di_terminare' => function (array &$s) {
        DB::table('anagrafica_immobile')->where('anagrafica_id', $s['persone']['rossi']->id)->where('immobile_id', $s['immobili']['3']->id)->update(['tipologia' => 'inquilino']);
    }]);

    $c = cmpCarta($s);
    expect($c['persone'])->toBe([])
        ->and($c['non'])->toHaveCount(1)
        ->and($c['non'][0]['perche'])->toContain('Int. 2 di proprietà')->toContain('Int. 3 in affitto');
    $senza = array_column(cmpCarta($s)['riporto']->righe, 'totale');
    $con = cmpCarta($s, ['compensa' => [cmpScelta($s, 'rossi')]]);
    expect(array_column($con['riporto']->righe, 'totale'))->toBe($senza)
        ->and($con['riporto']->compensazione->movimenti)->toBe([]);

    chiApprova($this, $s, ['compensa' => [cmpScelta($s, 'rossi')]]);
    expect(cmpScritture($s, 'compensate'))->toBe([]);
});

// --- Il prospetto, la stampa, Annulla ---------------------------------------------------------------------------------------------------------

it('10. il prospetto di chiusura e apertura torna per Rossi, anche quando i saldi vanno a zero', function () {
    $s = cmpCaso($this);
    chiApprova($this, $s, ['compensa' => [cmpScelta($s, 'rossi')]]);
    $riga = collect(ProspettoChiusuraApertura::per($s['e26']->fresh())['condomini']['righe'])->firstWhere('anagrafica_id', (int) $s['persone']['rossi']->id);
    expect($riga['torna'])->toBeTrue();
});

it('10b. il box − € 200,00, l\'appartamento € 100,00 e la rata € 100,00: tutto a zero, nessun saldo, e il prospetto torna', function () {
    // L'appartamento: conguaglio € 120,00 meno € 20,00 di personale in meno = € 100,00; la rata 4 non pagata € 100,00 (due quote parziali).
    $s = cmpCaso($this, ['personale' => ['2' => 15000, '3' => -12500], 'pagate' => ['bianchi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000], 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 20000]]]);
    $prima = cmpCarta($s)['riporto'];
    $rossi = collect($prima->righe)->where('anagrafica_id', (int) $s['persone']['rossi']->id);
    expect((int) $rossi->sum('totale'))->toBe(0);

    chiApprova($this, $s, ['compensa' => [cmpScelta($s, 'rossi')]]);
    expect(chiSaldi($s, 'rossi'))->toBe([]);
    $riga = collect(ProspettoChiusuraApertura::per($s['e26']->fresh())['condomini']['righe'])->firstWhere('anagrafica_id', (int) $s['persone']['rossi']->id);
    expect($riga['torna'])->toBeTrue();
});

it('11. «Annulla l\'approvazione» storna anche la compensazione; «Rifai le scelte» la ripropone', function () {
    $s = cmpCaso($this);
    chiApprova($this, $s, ['compensa' => [cmpScelta($s, 'rossi')]]);
    \App\Services\Gestionale\Esercizi\ChiusuraDellEsercizio::rifai($s['c'], $s['e26']->fresh(), $this->user);

    expect(\App\Models\Saldo::where('esercizio_id', $s['e27']->id)->whereNotNull('chiusura_id')->exists())->toBeFalse();
    $compensate = DB::table('scritture_contabili')->where('esercizio_id', $s['e27']->id)->where('causale', 'like', '%compensate%')->get(['id', 'stornata_da_id']);
    expect($compensate)->not->toBeEmpty();

    $pagina = $this->actingAs($this->user)->get(route('admin.gestionale.esercizi.approvazione', ['condominio' => $s['c']->id, 'esercizio' => $s['e26']->id]))->assertOk()->viewData('page')['props'];
    expect($pagina['scelte']['compensa'] ?? null)->toBe([cmpScelta($s, 'rossi')]);
    $carta = collect($pagina['decidere']['carte'])->firstWhere('chiave', 'compensa');
    expect($carta['persone'][0]['scelta'])->toBe('compensa');
});

it('12. «Aspetta il riparto», poi «Riporta il conguaglio» con la compensazione: il saldo nasce già compensato', function () {
    $s = cmpCaso($this, ['versione' => false]);
    $s['versione'] = cdpVersione($s['e26']->fresh(), ['riparto_approvato' => null]);
    chiApprova($this, $s, ['riparto' => 'aspetta']);

    $anteprima = \App\Services\Gestionale\Esercizi\ChiusuraDellEsercizio::anteprimaDelRiporto($s['c'], $s['e26']->fresh(), chiScelte(['compensa' => [cmpScelta($s, 'rossi')]]));
    expect($anteprima->compensazione->persone[0]['scelta'])->toBe('compensa');

    \App\Services\Gestionale\Esercizi\ChiusuraDellEsercizio::riporta($s['c'], $s['e26']->fresh(), chiScelte(['compensa' => [cmpScelta($s, 'rossi')]]), $this->user);
    expect(cmpSaldi($s))->toBe(['bianchi|1|Ordinaria 2026' => -12500, 'rossi|2|Ordinaria 2026' => 15000])
        ->and(array_keys(cmpScritture($s, 'compensate')))->toBe(['Chiusura del 2026, unità della stessa persona compensate — Ordinaria 2026']);
});

it('13. la stampa del riporto: una sezione per unità, con «+ Passato all\'Int. 2» e «− Credito dell\'Int. 3»', function () {
    $s = cmpCaso($this);
    $c = chiApprova($this, $s, ['compensa' => [cmpScelta($s, 'rossi')]]);
    $voce = collect(\App\Services\Gestionale\Esercizi\StampaDelRiporto::dati($c, [(int) $s['persone']['rossi']->id]))->first();
    $sezioni = collect($voce['sezioni'])->keyBy('titolo');

    expect(collect($sezioni['Int. 3 · Ordinaria 2026']['righe'])->pluck('importo', 'testo')->all())->toMatchArray(['+ Passato all\'Int. 2' => 5000, '= Passa nel 2027' => 0])
        ->and(collect($sezioni['Int. 2 · Ordinaria 2026']['righe'])->pluck('importo', 'testo')->all())->toMatchArray(['− Credito dell\'Int. 3' => 5000, '= Passa nel 2027' => 15000])
        ->and($voce['passa'])->toBe(15000);
});

it('14. un saldo scritto a mano sul box: la carta «Tieni o sostituisci» c\'è anche con la compensazione, perché il box ha un credito che passa all\'appartamento', function () {
    $s = cmpCaso($this);
    $manuale = \App\Models\Saldo::create(['condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'gestione_id' => $s['g']->id, 'anagrafica_id' => $s['persone']['rossi']->id,
        'immobile_id' => $s['immobili']['3']->id, 'saldo_iniziale' => -5000, 'descrizione' => 'Scritto a mano']);
    $compensa = ['compensa' => [cmpScelta($s, 'rossi')]];

    // Lo scettico: prima la carta spariva con la compensazione, il saldo a mano del box restava e il credito di € 50,00 pagava anche l'appartamento.
    expect(array_column(cmpCarta($s)['riporto']->aMano, 'saldo_id'))->toBe([(int) $manuale->id])
        ->and(array_column(cmpCarta($s, $compensa)['riporto']->aMano, 'saldo_id'))->toBe([(int) $manuale->id]);
    expect(fn () => chiApprova($this, $s, $compensa))->toThrow(\App\Exceptions\Gestionale\ChiusuraRifiutataException::class);

    chiApprova($this, $s, $compensa + ['saldi' => [(int) $manuale->id => 'sostituisci']]);
    expect(\App\Models\Saldo::find($manuale->id))->toBeNull()
        ->and(cmpSaldi($s))->toBe(['bianchi|1|Ordinaria 2026' => -12500, 'rossi|2|Ordinaria 2026' => 15000]);
});

// --- La pagina ---------------------------------------------------------------------------------------------------------------------------------

it('15. la pagina: la carta «Persone con un credito e un debito», le cifre in euro come le scrive il campo, e il clic che le porta nei saldi', function () {
    $s = cmpTreUnita($this);
    $url = route('admin.gestionale.esercizi.approvazione', ['condominio' => $s['c']->id, 'esercizio' => $s['e26']->id]);

    $prima = $this->actingAs($this->user)->get($url)->assertOk()->viewData('page')['props'];
    $carta = collect($prima['decidere']['carte'])->firstWhere('chiave', 'compensa');
    // Rossi resta «Per unità»: la conferma lo ricorda in una riga, perché la carta è facoltativa e sta in un passo prima.
    expect($prima['conferma']['compensa_per_unita'])->toBe('Rossi ha un credito e un debito: ogni unità tiene il suo saldo. Il credito può pagare il debito, con una scelta in «Da decidere».');
    expect($carta)->toMatchArray(['titolo' => 'Persone con un credito e un debito', 'facoltativa' => true, 'da_scegliere' => false, 'con_tutti' => false, 'non_compaiono' => null])
        ->and($carta['caso'])->toBe('Rossi ha un credito e un debito, nella stessa gestione. Di serie ogni unità tiene il suo saldo; puoi usare il credito per pagare il debito.')
        ->and($carta['persone'][0]['scelta'])->toBe('unita');

    // Le cifre scritte nella carta arrivano in euro, con la virgola: il server le fa centesimi una volta sola.
    $scelte = chiScelte(['compensa' => [['anagrafica_id' => (int) $s['persone']['rossi']->id, 'scelta' => 'compensa', 'importi' => [cmpChiave($s, '2') => '0,00', cmpChiave($s, '5') => '60,00']]]]);
    $pagina = $this->actingAs($this->user)->get($url . '?' . http_build_query(['scelte' => json_encode($scelte)]))->assertOk()->viewData('page')['props'];
    $p = collect($pagina['decidere']['carte'])->firstWhere('chiave', 'compensa')['persone'][0];
    expect($p)->toMatchArray(['scelta' => 'compensa', 'importi' => [cmpChiave($s, '2') => 0, cmpChiave($s, '5') => 6000], 'come_scritto' => true, 'errore' => null])
        ->and($pagina['conferma']['compensa'])->toHaveCount(1)
        ->and($pagina['conferma']['compensa_per_unita'])->toBeNull();

    // Una divisione che non torna: la conferma la mette fra le scelte che mancano, con il passo dove si corregge.
    $sbagliate = chiScelte(['compensa' => [['anagrafica_id' => (int) $s['persone']['rossi']->id, 'scelta' => 'compensa', 'importi' => [cmpChiave($s, '2') => '50,00', cmpChiave($s, '5') => '20,00']]]]);
    $mancano = $this->actingAs($this->user)->get($url . '?' . http_build_query(['scelte' => json_encode($sbagliate)]))->assertOk()->viewData('page')['props']['conferma']['mancano'];
    expect(collect($mancano)->firstWhere('chiave', 'compensa'))->toMatchArray(['passo' => 'decidere']);
    $this->actingAs($this->user)->post(route('admin.gestionale.esercizi.approvazione.store', ['condominio' => $s['c']->id, 'esercizio' => $s['e26']->id]), ['scelte' => $sbagliate])
        ->assertSessionHasErrors('rifiuto');
    expect(\App\Models\Saldo::where('esercizio_id', $s['e27']->id)->whereNotNull('chiusura_id')->exists())->toBeFalse();

    $this->actingAs($this->user)->post(route('admin.gestionale.esercizi.approvazione.store', ['condominio' => $s['c']->id, 'esercizio' => $s['e26']->id]), ['scelte' => $scelte])->assertRedirect();
    expect(cmpSaldi($s))->toBe(['bianchi|1|Ordinaria 2026' => -8000, 'rossi|2|Ordinaria 2026' => 20000, 'rossi|5|Ordinaria 2026' => 4000]);
});

// --- Due ruoli con un credito e un debito ciascuno (lo scettico) -----------------------------------------------------------------------------------

/** Una riga del riporto fatta a mano, per `CompensazioneDelleUnita::calcola`: immobile, gestione d'origine e di arrivo, totale in centesimi. */
function cmpRiga(int $immobile, string $unita, int $gestione, int $totale): array
{
    return ['anagrafica_id' => 1, 'nome' => 'Mario Rossi', 'immobile_id' => $immobile, 'unita' => $unita, 'gestione_id' => $gestione, 'gestione_di_arrivo' => $gestione,
        'gestione' => 'G' . $gestione, 'totale' => $totale];
}

it('16. proprietario e inquilino con un credito e un debito ciascuno: ogni credito paga solo il debito del suo ruolo', function () {
    $nome = fn (int $g) => 'G' . $g;
    $inquilino = fn (int $aid, int $immobile) => in_array($immobile, [7, 8, 9], true);
    $totali = function (array $righe, string $scelta) use ($nome, $inquilino) {
        \App\Services\Gestionale\Esercizi\CompensazioneDelleUnita::calcola($righe, ['compensa' => [['anagrafica_id' => 1, 'scelta' => $scelta]]], $inquilino, $nome, fn (int $g) => false, '2027');

        return array_column($righe, 'totale', 'unita');
    };

    // Tutto nella stessa gestione: il Box paga l'Appartamento, il Negozio la Cantina.
    $righe = [cmpRiga(3, 'Box 3', 1, -5000), cmpRiga(2, 'Int. 2', 1, 20000), cmpRiga(7, 'Negozio 7', 1, -10000), cmpRiga(8, 'Cantina 8', 1, 3000)];
    expect($totali($righe, 'compensa'))->toBe(['Box 3' => 0, 'Int. 2' => 15000, 'Negozio 7' => -7000, 'Cantina 8' => 0]);

    // Il proprietario ha il credito in G1 e il debito in G2: con «Compensa» resta com'è, e il suo Box non paga l'Ufficio dell'inquilino.
    $righe = [cmpRiga(3, 'Box 3', 1, -10000), cmpRiga(2, 'Int. 2', 2, 8000), cmpRiga(7, 'Negozio 7', 1, -2000), cmpRiga(9, 'Ufficio 9', 1, 6000)];
    expect($totali($righe, 'compensa'))->toBe(['Box 3' => -10000, 'Int. 2' => 8000, 'Negozio 7' => 0, 'Ufficio 9' => 4000]);
    // Con la casella il Box paga l'Int. 2 nell'altra gestione, e ancora niente all'inquilino.
    expect($totali($righe, 'anche_fra_gestioni'))->toBe(['Box 3' => -2000, 'Int. 2' => 0, 'Negozio 7' => 0, 'Ufficio 9' => 4000]);
});

it('16b. le cifre scritte contano solo nei gruppi con i campi: la cifra copiata in un gruppo senza campi segue la proposta, anche quando la proposta cambia', function () {
    // G1: il Box 3 paga l'Int. 2 e la Cantina 4, con i campi. G2: il Box 5 paga l'Int. 6, un debito solo, senza campi. La pagina, al primo campo scritto, copia
    // tutte le cifre della proposta; poi «Vanno nel saldo» porta il credito del Box 5 da € 20,00 a € 5,00, e le chiavi restano le stesse.
    $righe = [cmpRiga(3, 'Box 3', 1, -6000), cmpRiga(2, 'Int. 2', 1, 10000), cmpRiga(4, 'Cantina 4', 1, 3000), cmpRiga(5, 'Box 5', 2, -500), cmpRiga(6, 'Int. 6', 2, 4000)];
    $scritte = ['1|2|1' => 6000, '1|4|1' => 0, '2|6|2' => 2000];
    $c = \App\Services\Gestionale\Esercizi\CompensazioneDelleUnita::calcola($righe, ['compensa' => [['anagrafica_id' => 1, 'scelta' => 'compensa', 'importi' => $scritte]]],
        fn () => false, fn (int $g) => 'G' . $g, fn (int $g) => false, '2027');

    // Lo scettico: prima la cifra copiata, € 20,00, non tornava con il credito di € 5,00, e il gruppo senza campi fermava il clic senza niente da correggere.
    expect($c->errori)->toBe([])
        ->and(array_column($righe, 'totale', 'unita'))->toBe(['Box 3' => 0, 'Int. 2' => 4000, 'Cantina 4' => 3000, 'Box 5' => 0, 'Int. 6' => 3500])
        ->and($c->persone[0]['importi'])->toBe(['1|2|1' => 6000, '1|4|1' => 0, '2|6|2' => 500])
        ->and($c->persone[0]['come_scritto'])->toBeTrue();
});

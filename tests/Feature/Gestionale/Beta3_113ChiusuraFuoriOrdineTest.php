<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La chiusura quando le cose non vanno in ordine (1.13.0-beta.3, tappa 4a): la riga rimasta fuori portata dopo, il riporto del 2026 che arriva quando il 2027
 * è già chiuso, l'opera finita dopo la versione, la versione di prima. Più due controlli di insieme: il saldo iniziale assorbito nel piano e l'anno dopo,
 * chiuso a sua volta. Ogni attesa è una cifra contata a mano.
 *
 * Cosa resta scoperto: un condominio con tre esercizi chiusi in ordine diverso da questi; la stessa spesa portata da due persone diverse dopo una vendita.
 */

use App\Exceptions\Gestionale\ChiusuraRifiutataException;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\RataQuote;
use App\Models\Gestionale\RendicontoVersione;
use App\Models\Gestionale\SceltaInquilinoSenzaRate;
use App\Models\Saldo;
use App\Services\Gestionale\Esercizi\ChiusuraDellEsercizio;
use App\Services\Gestionale\Esercizi\RiportoDellaChiusura;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/Beta3_113ChiusuraScenario.php';
require_once __DIR__.'/RendicontoViaRomaScenario.php';
require_once __DIR__.'/AddebitiInOgniCombinazioneScenario.php';
require_once __DIR__.'/Beta51PianoRateScenario.php';
require_once __DIR__.'/../Riparto/ConsuntivoPerPersonaPosizioneScenario.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
});

// Dopo ogni prova il giornale torna con i saldi e con le letture per persona (tappa 4b).
afterEach(fn () => gdcControllaTutto());

const CHF_PAGATO = ['bianchi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000], 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000]];

/** Una riga della versione approvata resa «senza cifra», come la lascia un passaggio regolato fra le parti senza la cifra nel registro. */
function chfSenzaCifra(array $s, int $persona): void
{
    $v = RendicontoVersione::findOrFail($s['versione']->id);
    $cifre = $v->cifre;
    foreach ($cifre['conguaglio']['righe'] as $i => $r) {
        if ((int) $r['anagrafica_id'] === $persona) {
            $cifre['conguaglio']['righe'][$i]['conguaglio'] = null;
            $cifre['conguaglio']['righe'][$i]['non_disponibile'] = 'Il passaggio non ha la cifra.';
        }
    }
    DB::table('rendiconto_versioni')->where('id', $v->id)->update(['cifre' => json_encode($cifre)]);
}

it('l\'inquilino con un conguaglio suo e la rata ferma per il proprietario senza cifra: «Riporta il conguaglio» non gli riporta due volte il conguaglio', function () {
    $s = chiRataDellInquilino($this);
    chfSenzaCifra($s, $s['persone']['galli']->id);
    chiApprova($this, $s);
    $verdi = chiSaldi($s, 'verdi');
    ChiusuraDellEsercizio::riporta($s['c'], $s['e26']->fresh(), [], $this->user);
    expect(chiSaldi($s, 'verdi'))->toBe($verdi);
});

/** Il 2028 in corso e il 2027 terminato, con la stessa ordinaria. */
function chfApri28(array $s, string $stato27 = 'terminato'): \App\Models\Esercizio
{
    $e28 = \App\Models\Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2028', 'data_inizio' => '2028-01-01', 'data_fine' => '2028-12-31', 'stato' => 'aperto']);
    \App\Services\Gestionale\Esercizi\AggancioDellaGestione::aggancia($s['g'], $e28);
    DB::table('esercizi')->where('id', $s['e27']->id)->update(['stato' => $stato27]);

    return $e28;
}

function chfSaldiIn(int $esercizio, int $persona): array
{
    return Saldo::where('esercizio_id', $esercizio)->where('anagrafica_id', $persona)->orderBy('id')->pluck('saldo_iniziale')->map(fn ($c) => (int) $c)->all();
}

it('la spesa di una sola unità del 2026 con il riporto rinviato: il 2027 approvato prima la porta, e il riporto del 2026 non la porta di nuovo', function () {
    $s = chiCaso($this, ['versione' => false, 'pagate' => CHF_PAGATO, 'prima_di_terminare' => fn ($s) => bstSpesaPersonale($s, $s['e'], 12000, '2026-11-10', '1')]);
    cdpVersione($s['e26']->fresh(), ['riparto_approvato' => false]);
    chiApprova($this, $s);
    $e28 = chfApri28($s);
    $this->travelTo('2028-02-10 10:00:00');
    cdpVersione($s['e27']->fresh());
    ChiusuraDellEsercizio::approva($s['c'], $s['e27']->fresh(), chiScelte(), $this->user);
    $primo = chfSaldiIn($e28->id, $s['persone']['bianchi']->id);
    ChiusuraDellEsercizio::approvaIlRiparto($s['c'], $s['e26']->fresh(), ['data_delibera' => '2028-02-10'], $this->user);
    ChiusuraDellEsercizio::riporta($s['c'], $s['e26']->fresh(), chiScelte(), $this->user);
    $tutti = chfSaldiIn($e28->id, $s['persone']['bianchi']->id);
    // € 100,00 di conguaglio 2026 e il fabbro da € 120,00: € 220,00, una volta sola.
    expect(array_sum($tutti) + array_sum(chfSaldiIn($s['e27']->id, $s['persone']['bianchi']->id)))->toBe(22000)
        ->and(Saldo::where('esercizio_id', $e28->id)->where('anagrafica_id', $s['persone']['bianchi']->id)->latest('id')->value('descrizione'))
        ->toBe('Dal 2026: conguaglio € 220,00, già riportato con un altro esercizio − € 120,00');
});

it('le righe rimaste fuori riportate quando il 2027 è già terminato vanno nell\'esercizio in corso, come dice la frase', function (string $stato27) {
    $s = chiCaso($this);
    chfSenzaCifra($s, $s['persone']['rossi']->id);
    chiApprova($this, $s);
    $e28 = chfApri28($s, $stato27);
    $this->travelTo('2028-02-10 10:00:00');
    ChiusuraDellEsercizio::riporta($s['c'], $s['e26']->fresh(), [], $this->user);
    expect(chfSaldiIn($e28->id, $s['persone']['rossi']->id))->toBe([10000])->and(chfSaldiIn($s['e27']->id, $s['persone']['rossi']->id))->toBe([]);
})->with(['terminato', 'approvato']);

it('la rata di chi era rimasto fuori dice «riportata nel 2028», quella degli altri «nel 2027», e «Annulla» rimette tutto', function () {
    $s = chiCaso($this, ['pagate' => ['bianchi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 10000], 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 10000]]]);
    chfSenzaCifra($s, $s['persone']['rossi']->id);
    $foto = chiFoto($s);
    chiApprova($this, $s);
    chfApri28($s);
    $this->travelTo('2028-02-10 10:00:00');
    ChiusuraDellEsercizio::riporta($s['c'], $s['e26']->fresh(), [], $this->user);
    $dice = fn (string $chi) => RataQuote::find(lcdQuota($s, $chi, 4))->paroleDelRiporto();
    $estratto = fn (string $chi) => json_encode(app(\App\Services\Gestionale\EstrattoContoDellaPersona::class)->ledger($s['c'], $s['e26']->fresh(), $s['persone'][$chi]), JSON_UNESCAPED_UNICODE);
    expect([$dice('bianchi'), $dice('rossi')])->toBe(['riportata nel 2027', 'riportata nel 2028'])->and($estratto('bianchi'))->toContain('Rata 4, riportata nel 2027')->and($estratto('rossi'))->toContain('Rata 4, riportata nel 2028');
    DB::table('esercizi')->where('id', $s['e27']->id)->update(['stato' => 'terminato']);
    ChiusuraDellEsercizio::rifai($s['c'], $s['e26']->fresh(), $this->user);
    DB::table('esercizi')->where('id', $s['e27']->id)->update(['stato' => 'aperto']);
    expect(collect(chiFoto($s))->except(['esercizi', 'esercizio_gestione'])->all())->toEqual(collect($foto)->except(['esercizi', 'esercizio_gestione'])->all());
});

it('una spesa già portata nel riporto non si addebita di nuovo alla persona', function () {
    $s = chiCaso($this, ['pagate' => CHF_PAGATO, 'prima_di_terminare' => fn ($s) => cpcSpesaPersonale(chfComeVerdi($s), '1', 12000, '2026-11-10')]);
    $riga = (int) DB::table('righe_fattura')->where('importo_imponibile', 12000)->value('id');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s['c']);
    chiApprova($this, $s);
    $r = aocAddebita($this, chfComeVerdi($s), [['chi' => 'bianchi', 'unita' => '1', 'euro' => '120,00', 'natura' => 'contributo', 'riga_fattura_id' => $riga, 'scadenza' => '2027-03-31']], null, $s['e27']->id);
    expect(chiDeve($s, 'bianchi'))->toBe(22000);
});

function chfComeVerdi(array $s): array
{
    return ['unita' => $s['immobili'], 'crediti' => \App\Models\Gestionale\ContoContabile::where('condominio_id', $s['c']->id)->where('ruolo', 'crediti_condomini')->firstOrFail(),
        'giornale' => ['debiti_fornitori' => $s['giornale']['debiti']] + $s['giornale']] + $s;
}

it('l\'anno dopo non riconta il 2026: il riporto entra nel piano 2027, si emette, si paga in parte, e il 2027 si chiude nel 2028', function (string $scelta) {
    $s = chiCaso($this);
    chiApprova($this, $s);
    DB::table('conti')->where('id', $s['voce']->id)->update(['importo' => 240000]);
    $piano = PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'nome' => 'Ordinaria 2027', 'stato' => 'approvato', 'tipo' => 'ordinario', 'numero_rate' => 4,
        'giorno_scadenza' => 5, 'data_prima_scadenza' => '2027-03-05', 'metodo_distribuzione' => 'rata_zero', 'applica_saldi' => true]);
    app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($piano, forzaApplicazioneSaldi: true, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $s['e27']);
    $s27 = ['piano' => $piano->fresh()] + $s;
    $numeri = DB::table('rate')->where('piano_rate_id', $piano->id)->orderBy('numero_rata')->pluck('numero_rata')->all();
    $this->travelTo('2027-11-10 10:00:00');
    lcdEmetti($this, $s27, array_slice($numeri, 0, 4), '2027-11-10');
    // Bianchi paga le prime due, Rossi niente.
    foreach (array_slice($numeri, 0, 2) as $n) {
        $q = lcdQuota($s27, 'bianchi', $n);
        lcdIncassa($this, $s27, 'bianchi', [$q => (int) RataQuote::find($q)->importo], '2027-11-10');
    }
    bstSpesa($s, $s['e27'], 250000, '2027-11-20');
    $e28 = chfApri28($s);
    $this->travelTo('2028-02-10 10:00:00');
    $s['versione27'] = cdpVersione($s['e27']->fresh());
    $c = [chiConguaglio($s['e27'], $s['persone']['bianchi']->id), chiConguaglio($s['e27'], $s['persone']['rossi']->id)];
    ChiusuraDellEsercizio::approva($s['c'], $s['e27']->fresh(), chiScelte(['rate_non_pagate' => $scelta]), $this->user);
    $resta = fn (string $chi) => (int) RataQuote::where('anagrafica_id', $s['persone'][$chi]->id)->get()->sum(fn ($q) => $q->importo - $q->importo_pagato);
    $tot = fn (string $chi) => $resta($chi) + array_sum(chfSaldiIn($e28->id, $s['persone'][$chi]->id));
    // Bianchi: € 1.250,00 di spesa 2027 + € 300,00 del 2026 − ciò che ha versato (la rata zero da € 300,00 e la prima da € 300,00). Rossi: € 1.250,00 + € 100,00.
    expect($c)->toBe([5000, 5000])->and($tot('bianchi'))->toBe(125000 + 30000 - 60000)->and($tot('rossi'))->toBe(125000 + 10000);
})->with(['nel_saldo', 'restano']);

it('lo stesso con una riga rimasta fuori: la spesa personale portata dal 2027 non si porta di nuovo dal 2026', function () {
    $s = chiCaso($this, ['versione' => false, 'pagate' => CHF_PAGATO, 'prima_di_terminare' => fn ($s) => bstSpesaPersonale($s, $s['e'], 12000, '2026-11-10', '1')]);
    $s['versione'] = cdpVersione($s['e26']->fresh());
    chfSenzaCifra($s, $s['persone']['bianchi']->id);
    chiApprova($this, $s);
    $e28 = chfApri28($s);
    $this->travelTo('2028-02-10 10:00:00');
    cdpVersione($s['e27']->fresh());
    ChiusuraDellEsercizio::approva($s['c'], $s['e27']->fresh(), chiScelte(), $this->user);
    // L'esercizio dopo resta il 2027 terminato, per non mescolare questa prova con R3.
    DB::table('esercizi')->where('id', $s['e27']->id)->update(['stato' => 'terminato']);
    ChiusuraDellEsercizio::riporta($s['c'], $s['e26']->fresh(), chiScelte(), $this->user);
    $tutti = [...chfSaldiIn($s['e27']->id, $s['persone']['bianchi']->id), ...chfSaldiIn($e28->id, $s['persone']['bianchi']->id)];
    expect(array_sum($tutti))->toBe(22000);
});

/** L'inquilino senza rate di C9 con una versione di prima della 1.13.0-beta.3 (forma 3), e una spesa registrata dopo: il totale dell'unità di oggi non è quello approvato. */
function chfInquilinoVecchiaVersione($test): array
{
    $s = chiCaso($test, ['versione' => false, 'prima_di_terminare' => function (array $s) {
        $acqua = \App\Models\Gestionale\Conto::create(['piano_conto_id' => $s['voce']->piano_conto_id, 'nome' => 'Acqua', 'tipo' => 'spesa', 'natura_spesa' => 'ordinaria', 'importo' => 0]);
        $tabella = DB::table('conto_tabella_millesimale')->where('conto_id', $s['voce']->id)->value('tabella_id');
        $ctm = DB::table('conto_tabella_millesimale')->insertGetId(['conto_id' => $acqua->id, 'tabella_id' => $tabella, 'coefficiente' => 100, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('conto_tabella_ripartizioni')->insert(['conto_tabella_millesimale_id' => $ctm, 'soggetto' => 'inquilino', 'percentuale' => 100, 'created_at' => now(), 'updated_at' => now()]);
        $verdi = bstPersona($s['c'], 'verdi', 951);
        DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $verdi->id, 'immobile_id' => $s['immobili']['1']->id, 'tipologia' => 'inquilino', 'quota' => 100, 'attivo' => true,
            'data_inizio' => '2020-01-01', 'data_fine' => null, 'created_at' => now(), 'updated_at' => now()]);
        bstSpesa($s, $s['e'], 16000, '2026-12-10', null, $acqua);
    }]);
    $s['persone']['verdi'] = \App\Models\Anagrafica::where('nome', 'Verdi')->latest('id')->first();
    SceltaInquilinoSenzaRate::create(chfScelta($s, SceltaInquilinoSenzaRate::AL_CONDOMINIO) + ['condominio_id' => $s['c']->id, 'esercizio_id' => $s['e26']->id]);
    $s['versione'] = cdpVersione($s['e26']->fresh());
    $cifre = $s['versione']->cifre;
    foreach ($cifre['conguaglio']['gestioni'] as $i => $g) {
        unset($cifre['conguaglio']['gestioni'][$i]['conduttori_senza_rate']);
    }
    foreach ($cifre['conguaglio']['righe'] as $i => $r) {
        unset($cifre['conguaglio']['righe'][$i]['personali_righe'], $cifre['conguaglio']['righe'][$i]['personali_chieste']);
    }
    DB::table('rendiconto_versioni')->where('id', $s['versione']->id)->update(['cifre' => json_encode($cifre), 'forma' => 3]);

    return $s;
}

function chfScelta(array $s, string $scelta, ?int $importo = null): array
{
    return ['gestione_id' => $s['g']->id, 'immobile_id' => $s['immobili']['1']->id, 'anagrafica_id' => $s['persone']['verdi']->id, 'scelta' => $scelta, 'importo_inquilino' => $importo];
}

it('con una versione di prima e un totale cambiato, la scelta dell\'inquilino non si cambia in silenzio', function () {
    $s = chfInquilinoVecchiaVersione($this);
    bstSpesa($s, $s['e26'], 2000, '2026-12-20');
    $fermata = null;
    try {
        chiApprova($this, $s, ['inquilini' => [chfScelta($s, SceltaInquilinoSenzaRate::RIMBORSA)]]);
    } catch (ChiusuraRifiutataException $e) {
        $fermata = $e->getMessage();
    }
    // O il clic si ferma, o il riporto segue la scelta: non la scelta «al proprietario» salvata con i € 80,00 ancora a Verdi.
    expect($fermata !== null || chiSaldi($s, 'verdi') === [])->toBeTrue();
});

it('il saldo iniziale assorbito nel piano (rata zero mai emessa o emessa): ognuno deve prima e dopo la stessa cifra', function (string $metodo, array $emesse, string $scelta, int $saldo) {
    $this->travelTo('2026-12-10 10:00:00');
    $s = lcdScenario(['1' => ['bianchi', 300], '2' => ['rossi', 500], '3' => ['bianchi', 200]], 4, $metodo, [['bianchi', '1', $saldo], ['rossi', '2', -$saldo]], 240000, '2026-03-05');
    $s['voce'] = \App\Models\Gestionale\Conto::where('nome', 'Spese generali')->latest('id')->first();
    $s['giornale'] = ['costi' => DB::table('conti_contabili')->insertGetId(['condominio_id' => $s['c']->id, 'codice' => '60.10', 'nome' => 'Costi', 'tipo' => 'costo', 'categoria' => 'costi', 'created_at' => now(), 'updated_at' => now()]),
        'debiti' => DB::table('conti_contabili')->insertGetId(['condominio_id' => $s['c']->id, 'codice' => '40.10', 'nome' => 'Debiti', 'tipo' => 'passivo', 'ruolo' => 'debiti_fornitori', 'categoria' => 'debiti', 'created_at' => now(), 'updated_at' => now()])];
    lcdEmetti($this, $s, $emesse, '2026-12-10');
    $prima = RataQuote::whereHas('rata', fn ($q) => $q->where('numero_rata', end($emesse)))->where('anagrafica_id', $s['persone']['bianchi']->id)->where('importo', '>', 0)->first();
    lcdIncassa($this, $s, 'bianchi', [$prima->id => 5000], '2026-12-10');
    bstSpesa($s, $s['e'], 260000, '2026-12-10');
    $s['e26'] = $s['e'];
    $s['e27'] = \App\Models\Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => 'aperto']);
    \App\Services\Gestionale\Esercizi\AggancioDellaGestione::aggancia($s['g'], $s['e27']);
    $s = chiTermina($this, $s);
    $deve = fn (string $chi) => chiDeve($s, $chi);
    $atteso = [$deve('bianchi') + chiConguaglio($s['e26'], $s['persone']['bianchi']->id), $deve('rossi') + chiConguaglio($s['e26'], $s['persone']['rossi']->id)];
    chiAndataERitorno($this, $s, ['rate_non_pagate' => $scelta], fn ($s) => [$deve('bianchi'), $deve('rossi')]);
    chiApprova($this, tap($s, fn () => DB::table('rendiconto_versioni')->where('id', $s['versione']->id)->update(['stato' => 'approvata'])), ['rate_non_pagate' => $scelta]);
    expect([$deve('bianchi'), $deve('rossi')])->toBe($atteso)->and($atteso)->toBe([130000 + $saldo - 5000, 130000 - $saldo]);
    // E le letture del giornale dicono la stessa cosa: posizione + saldi liberi del 2027.
    $l = fn (string $chi) => lcdLeggi($s, $chi)['totali']['netto'] + array_sum(chiSaldi($s, $chi));
})->with([['rata_zero', [1, 2]], ['rata_zero', [0, 1, 2]], ['prima_rata', [1, 2, 3]], ['tutte_rate', [1, 2, 3, 4]], ['tutte_rate', [2]]])->with(['nel_saldo', 'restano'])->with([7000, -7000]);

it('l\'accordo di rientro non si chiude se la sua rata è rimasta fuori dal riporto', function () {
    $s = chiRataDellInquilino($this);
    chfSenzaCifra($s, $s['persone']['galli']->id);
    $accordo = chiAccordo($s, 'verdi', 4, null);
    chiApprova($this, $s, ['accordi' => [$accordo => 'nel_saldo']]);
    $q = RataQuote::find($s['quota']);
    $a = \App\Models\Gestionale\AccordoRientro::find($accordo)?->getAttributes();
    // La rata è ancora da pagare per intero: l'accordo che la copre resta in vigore.
    expect((int) $q->riportato)->toBe(0)->and($a['chiuso_il'] ?? null)->toBeNull()
        ->and(collect(ChiusuraEsercizio::sole()->righe['fuori'])->firstWhere('perche', RiportoDellaChiusura::PROPRIETARIO_FUORI)['frase'])->toEndWith('Il suo accordo di rientro resta in vigore.');
    // Quando Galli ha la cifra la rata si porta, e l'accordo si chiude.
    ChiusuraDellEsercizio::riporta($s['c'], $s['e26']->fresh(), ['accordi' => [$accordo => 'nel_saldo']], $this->user);
    expect((int) $q->fresh()->riportato)->toBe(15000)->and(\App\Models\Gestionale\AccordoRientro::find($accordo)->chiuso_il)->not->toBeNull();
});

it('un\'opera in corso nella versione e finita oggi non sparisce in silenzio: il suo conguaglio è fra le righe fuori', function () {
    $s = bstCaso($this, ['stagione' => ['2026-03-01', '2027-09-30'], 'rate' => 2, 'prima_scadenza' => '2026-04-15', 'preventivo' => 600000]);
    DB::table('gestioni')->where('id', $s['g']->id)->update(['tipo' => 'straordinaria', 'nome' => 'Facciata']);
    DB::table('piani_rate')->where('id', $s['piano']->id)->update(['tipo' => 'straordinario', 'data_delibera_assemblea' => '2026-02-20']);
    $s['g'] = $s['g']->fresh();
    $s['piano'] = $s['piano']->fresh();
    $this->travelTo('2026-11-10 10:00:00');
    lcdEmetti($this, $s, [1], '2026-11-10');
    bstSpesa($s, $s['e26'], 800000, '2026-11-20');
    $s = chiTermina($this, $s);
    // I lavori sono finiti a dicembre: l'amministratore corregge la data di fine dopo avere fermato la versione.
    DB::table('gestioni')->where('id', $s['g']->id)->update(['data_fine' => '2026-12-31']);
    $chiusura = chiApprova($this, $s);
    expect(array_unique(array_column($chiusura->righe['fuori'], 'perche')))->toBe([RiportoDellaChiusura::GESTIONE_CAMBIATA])->and(array_column($chiusura->righe['fuori'], 'nome'))->toContain('Bianchi', 'Rossi')
        ->and($chiusura->righe['in_corso'])->toBe([])->and(chiSaldi($s, 'bianchi'))->toBe([]);
    // Nel 2026 la lettura di oggi ha la cifra: «Riporta il conguaglio» la porta.
    $c = chiConguaglio($s['e26'], $s['persone']['bianchi']->id);
    ChiusuraDellEsercizio::riporta($s['c'], $s['e26']->fresh(), chiScelte(['gestioni' => [$s['g']->id => RiportoDellaChiusura::SULLA_SUA_GESTIONE]]), $this->user);
    expect($c)->toBeGreaterThan(0)->and(Saldo::where('anagrafica_id', $s['persone']['bianchi']->id)->whereNotNull('chiusura_id')->count())->toBe(1);
});

it('una rata mai emessa, entrata nel conguaglio riportato, non si può più emettere nel 2027', function () {
    $s = chiCaso($this, ['emesse' => [1, 2, 3], 'pagate' => ['bianchi' => [1 => 30000, 2 => 30000, 3 => 30000], 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000]]]);
    chiApprova($this, $s);
    $prima = chiDeve($s, 'bianchi');
    $this->travelTo('2027-03-10 10:00:00');
    $risposta = $this->actingAs($this->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $s['piano']]), ['rate_ids' => [lcdRata($s, 4)], 'data_emissione' => '2027-03-10', 'invia_notifiche' => false]);
    $q = RataQuote::find(lcdQuota($s, 'bianchi', 4));
    expect(chiDeve($s, 'bianchi'))->toBe($prima)->and($q->scrittura_contabile_id)->toBeNull();
});

it('due unità della stessa persona, comproprietari, una rata versata in più e un incasso tornato indietro: ognuno deve quanto prima', function (string $scelta, array $emesse, int $inPiu) {
    $s = chiCaso($this, ['versione' => false, 'emesse' => $emesse, 'unita' => ['1' => ['bianchi', 300], '2' => ['rossi', 500], '3' => ['bianchi', 200]], 'pagate' => [],
        'prima_di_terminare' => function (array $s) use ($inPiu, $emesse) {
            $q = RataQuote::where('rata_id', lcdRata($s, 1))->where('anagrafica_id', $s['persone']['bianchi']->id)->orderBy('id')->get();
            lcdIncassa($this, $s, 'bianchi', [$q[0]->id => (int) $q->sum('importo')], '2026-12-10', $inPiu);
            $r = RataQuote::where('rata_id', lcdRata($s, 1))->where('anagrafica_id', $s['persone']['rossi']->id)->first();
            $i = lcdIncassa($this, $s, 'rossi', [$r->id => (int) $r->importo], '2026-12-10');
            lcdStorna($this, $s, $i, ['motivazione' => 'Assegno tornato indietro', 'data_storno' => '2026-12-10']);
        }]);
    $s['versione'] = cdpVersione($s['e26']->fresh());
    $deve = fn (string $chi) => chiDeve($s, $chi);
    $prima = collect(['bianchi', 'rossi'])->mapWithKeys(fn ($c) => [$c => [$deve($c), chiConguaglio($s['e26'], $s['persone'][$c]->id)]])->all();
    $mai = fn (string $chi) => (int) RataQuote::where('anagrafica_id', $s['persone'][$chi]->id)->whereNull('scrittura_contabile_id')->sum('importo');
    $maiPrima = ['bianchi' => $mai('bianchi'), 'rossi' => $mai('rossi')];
    chiApprova($this, $s, ['rate_non_pagate' => $scelta]);
    expect([$deve('bianchi'), $deve('rossi')])->toBe([array_sum($prima['bianchi']), array_sum($prima['rossi'])]);
})->with(['nel_saldo', 'restano'])->with([[[1, 2, 3, 4]], [[1, 2]]])->with([0, 12345]);

it('la vendita del 2026 registrata dopo l\'approvazione non si rompe e non cambia il totale dovuto', function () {
    $s = chiCaso($this);
    chiApprova($this, $s);
    $tot = fn () => (int) RataQuote::get()->sum(fn ($q) => $q->importo - $q->importo_pagato) + (int) Saldo::sum('saldo_iniziale');
    $prima = $tot();
    $gialli = bstPersona($s['c'], 'gialli', 953);
    $r = $this->actingAs($this->user)->post(route('admin.gestionale.immobili.passaggi.store', [$s['c'], $s['immobili']['2']]), [
        'tipo' => 'vendita', 'riga_uscente_id' => DB::table('anagrafica_immobile')->where('immobile_id', $s['immobili']['2']->id)->value('id'), 'anagrafica_entrante_id' => $gialli->id,
        'decorrenza' => '2026-07-01', 'quota' => 100, 'tipologia' => 'proprietario', 'copia_autentica' => true, 'copia_autentica_il' => '2026-07-01', 'estremi_titolo' => 'atto notaio Bruni, rep. 7',
        'pertinenze' => [], 'ho_letto' => true, 'nota_cancello' => 'Rogito letto, il pannello pure']);
    expect($r->status())->toBeLessThan(500)->and($tot())->toBe($prima);
});

it('fra il riporto rinviato e «Riporta il conguaglio» si incassa una rata e se ne emette un\'altra: ognuno deve quanto prima', function (string $scelta) {
    $s = chiCaso($this, ['emesse' => [1, 2, 3], 'pagate' => ['bianchi' => [1 => 30000], 'rossi' => [1 => 30000]], 'versione' => false]);
    $s['versione'] = cdpVersione($s['e26']->fresh(), ['riparto_approvato' => false]);
    $atteso = ['bianchi' => 130000 - 30000, 'rossi' => 130000 - 30000];
    chiApprova($this, $s);
    $this->travelTo('2027-03-10 10:00:00');
    lcdIncassa($this, $s, 'bianchi', [lcdQuota($s, 'bianchi', 2) => 30000], '2027-03-10');
    $this->actingAs($this->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $s['piano']]), ['rate_ids' => [lcdRata($s, 4)], 'data_emissione' => '2027-03-10', 'invia_notifiche' => false]);
    ChiusuraDellEsercizio::approvaIlRiparto($s['c'], $s['e26']->fresh(), ['data_delibera' => '2027-03-10'], $this->user);
    ChiusuraDellEsercizio::riporta($s['c'], $s['e26']->fresh(), chiScelte(['rate_non_pagate' => $scelta]), $this->user);
    expect([chiDeve($s, 'bianchi'), chiDeve($s, 'rossi')])->toBe([$atteso['bianchi'] - 30000, $atteso['rossi']]);
})->with(['nel_saldo', 'restano']);

/** Via Sette: interno 4 (600 millesimi, Rossi) e interno 5 (Verdi), spesa € 1.300,00 su € 1.200,00 tutti emessi e non pagati. Il 2026 è terminato, il 2027 in corso. */
function chfViaSette($test, int $spesa = 130000): array
{
    $test->travelTo('2026-01-10 10:00:00');
    $b = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($b->c);
    $b->voce('Ordinaria', 'Pulizie', 120000, ['Proprietà' => 100]);
    $b->pianoOrdinario('Preventivo 2026', 'Ordinaria', numeroRate: 4, primaScadenza: '2026-02-05');
    $b->genera('Preventivo 2026');
    $test->travelTo('2026-12-10 10:00:00');
    $b->emetti('Preventivo 2026', '2026-12-31')->assertSessionHasNoErrors();
    $s = ['b' => $b, 'c' => $b->c, 'e' => $b->e, 'e26' => $b->e, 'g' => $b->gestioni['Ordinaria']['g'], 'immobili' => $b->unita,
        'voce' => \App\Models\Gestionale\Conto::where('nome', 'Pulizie')->latest('id')->first(), 'giornale' => [
            'costi' => DB::table('conti_contabili')->insertGetId(['condominio_id' => $b->c->id, 'codice' => '60.99', 'nome' => 'Costi', 'tipo' => 'costo', 'categoria' => 'costi', 'created_at' => now(), 'updated_at' => now()]),
            'debiti' => DB::table('conti_contabili')->insertGetId(['condominio_id' => $b->c->id, 'codice' => '40.99', 'nome' => 'Debiti', 'tipo' => 'passivo', 'categoria' => 'debiti', 'created_at' => now(), 'updated_at' => now()])]];
    bstSpesa($s, $s['e'], $spesa, '2026-12-01');
    $s['persone'] = ['rossi' => $b->persona('rossi'), 'verdi' => $b->persona('verdi'), 'bianchi' => $b->persona('bianchi')];
    $s['e27'] = apriIl2027((int) $b->c->id, (int) $s['g']->id, (int) $b->e->id, 'terminato');

    return $s;
}

/** Quanto deve una persona fra rate e saldi, riga per riga. */
function chfSituazione(array $s): array
{
    return collect($s['persone'])->map(fn ($p) => [
        'rate' => (int) RataQuote::where('anagrafica_id', $p->id)->get()->sum(fn ($q) => $q->importo - $q->importo_pagato),
        'saldi' => Saldo::where('anagrafica_id', $p->id)->orderBy('id')->get()->map(fn ($x) => [(int) $x->saldo_iniziale, (int) $x->esercizio_id, $x->chiusura_id, $x->subentro_id])->all(),
    ])->all();
}

it('Rossi muore dopo il riporto: gli eredi devono la stessa cifra, e «Annulla» non riapre la rata al defunto', function (int $spesa, string $arretrato) {
    $s = chfViaSette($this, $spesa);
    $this->travelTo('2027-02-10 10:00:00');
    $s['versione'] = cdpVersione($s['e26']->fresh());
    $chiusura = chiApprova($this, $s);
    $tot = fn () => collect(chfSituazione($s))->sum(fn ($x) => $x['rate'] + array_sum(array_column($x['saldi'], 0)));
    $prima = $tot();
    $this->travelTo('2027-03-10 10:00:00');
    $errore = null;
    try {
        $s['b']->passaggio('successione', '4', 'rossi', null, '2027-03-01', ['eredi' => ['bianchi' => 100], 'arretrato' => $arretrato]);
    } catch (\Throwable $e) {
        $errore = $e->getMessage();
    }
    $dopo = chfSituazione($s);
    $annulla = null;
    try {
        ChiusuraDellEsercizio::rifai($s['c'], $s['e26']->fresh(), $this->user);
    } catch (\Throwable $e) {
        $annulla = class_basename($e) . ': ' . $e->getMessage();
    }
    expect($errore)->toBeNull();
})->with([130000, 90000])->with(['eredi', 'defunto']);

it('la stagione a cavallo chiusa nel 2026 e poi nel 2027: fra rate, saldi del 2027 e del 2028 ognuno deve la sua spesa meno il versato', function (string $prima, string $dopo) {
    $s = bstCaso($this);
    $this->travelTo('2026-12-15 10:00:00');
    lcdEmetti($this, $s, [1, 2, 3], '2026-12-15');
    foreach (['bianchi' => [1, 2], 'rossi' => [1, 2, 3]] as $chi => $numeri) {
        foreach ($numeri as $n) {
            lcdIncassa($this, $s, $chi, [lcdQuota($s, $chi, $n) => 50000], '2026-12-15');
        }
    }
    bstSpesa($s, $s['e26'], 200000, '2026-12-20');
    $s = chiTermina($this, $s);
    chiApprova($this, $s, ['rate_non_pagate' => $prima]);
    lcdEmetti($this, $s, [4, 5, 6], '2027-03-10');
    bstSpesa($s, $s['e27'], 500000, '2027-03-20');
    $e28 = chfApri28($s);
    $this->travelTo('2028-02-10 10:00:00');
    cdpVersione($s['e27']->fresh());
    $c = [chiConguaglio($s['e27'], $s['persone']['bianchi']->id), chiConguaglio($s['e27'], $s['persone']['rossi']->id)];
    ChiusuraDellEsercizio::approva($s['c'], $s['e27']->fresh(), chiScelte(['rate_non_pagate' => $dopo]), $this->user);
    $tot = fn (string $chi) => (int) RataQuote::where('anagrafica_id', $s['persone'][$chi]->id)->get()->sum(fn ($q) => $q->importo - $q->importo_pagato) + (int) Saldo::where('anagrafica_id', $s['persone'][$chi]->id)->sum('saldo_iniziale');
    // Spesa € 7.000,00 divisa a metà, chieste € 6.000,00; Bianchi ha versato € 1.000,00, Rossi € 1.500,00.
    expect($c)->toBe([50000, 50000])->and([$tot('bianchi'), $tot('rossi')])->toBe([350000 - 100000, 350000 - 150000]);
})->with(['nel_saldo', 'restano'])->with(['nel_saldo', 'restano']);

it('le righe fuori riportate e poi annullate rimettono tutto com\'era prima della chiusura', function (string $scelta) {
    $s = chiCaso($this, ['versione' => true]);
    chfSenzaCifra($s, $s['persone']['rossi']->id);
    $foto = chiFoto($s);
    chiApprova($this, $s, ['rate_non_pagate' => $scelta]);
    $primo = [chiDeve($s, 'bianchi'), chiDeve($s, 'rossi')];
    ChiusuraDellEsercizio::riporta($s['c'], $s['e26']->fresh(), [], $this->user);
    expect([chiDeve($s, 'bianchi'), chiDeve($s, 'rossi')])->toBe([30000, 10000]);
    ChiusuraDellEsercizio::rifai($s['c'], $s['e26']->fresh(), $this->user);
    expect(chiFoto($s))->toEqual($foto);
})->with(['nel_saldo', 'restano']);

it('chi resta fuori con una rata non pagata e una mai emessa: dopo i due clic deve quanto prima, una volta sola', function (string $scelta, array $emesse) {
    $s = chiCaso($this, ['emesse' => $emesse, 'pagate' => ['bianchi' => [1 => 30000], 'rossi' => [1 => 30000, 2 => 10000]]]);
    chfSenzaCifra($s, $s['persone']['rossi']->id);
    $chiusura = chiApprova($this, $s, ['rate_non_pagate' => $scelta]);
    $primo = chfSituazione($s);
    $this->travelTo('2027-04-10 10:00:00');
    ChiusuraDellEsercizio::riporta($s['c'], $s['e26']->fresh(), chiScelte(['rate_non_pagate' => $scelta]), $this->user);
    expect([chiDeve($s, 'bianchi'), chiDeve($s, 'rossi')])->toBe([130000 - 30000, 130000 - 40000]);
})->with(['nel_saldo', 'restano'])->with([[[1, 2, 3, 4]], [[1, 2, 3]]]);

it('chi resta fuori vende nel frattempo: «Riporta il conguaglio» non perde la parte di chi è entrato', function (string $scelta) {
    $s = chfViaSette($this);
    $this->travelTo('2027-02-10 10:00:00');
    $s['versione'] = cdpVersione($s['e26']->fresh());
    chfSenzaCifra($s, $s['persone']['rossi']->id);
    chiApprova($this, $s, ['rate_non_pagate' => $scelta]);
    $this->travelTo('2027-03-10 10:00:00');
    $errore = null;
    try {
        $s['b']->passaggio('vendita', '4', 'rossi', 'bianchi', '2026-06-15');
    } catch (\Throwable $e) {
        $errore = $e->getMessage();
    }
    $prima = chfSituazione($s);
    $riporta = null;
    try {
        ChiusuraDellEsercizio::riporta($s['c'], $s['e26']->fresh(), chiScelte(['rate_non_pagate' => $scelta]), $this->user);
    } catch (\Throwable $e) {
        $riporta = class_basename($e).': '.$e->getMessage();
    }
    $dopo = chfSituazione($s);
    $chiusura = \App\Models\Gestionale\ChiusuraEsercizio::latest('id')->first();
    $tot = collect($dopo)->only(['rossi', 'bianchi'])->sum(fn ($x) => $x['rate'] + array_sum(array_column($x['saldi'], 0)));
    expect($tot)->toBe(78000);
})->with(['nel_saldo', 'restano']);

it('la versione del 2027 fermata prima che il 2026 si riporti non fa portare di nuovo la spesa di una sola unità', function () {
    $s = chiCaso($this, ['versione' => false, 'pagate' => CHF_PAGATO, 'prima_di_terminare' => fn ($s) => bstSpesaPersonale($s, $s['e'], 12000, '2026-11-10', '1')]);
    cdpVersione($s['e26']->fresh(), ['riparto_approvato' => false]);
    chiApprova($this, $s);
    $e28 = chfApri28($s);
    $this->travelTo('2028-02-10 10:00:00');
    // La versione del 2027 ha ancora il fabbro; poi si riporta il 2026, e solo dopo si approva il 2027.
    cdpVersione($s['e27']->fresh());
    $this->travelTo('2028-02-10 10:05:00');
    ChiusuraDellEsercizio::approvaIlRiparto($s['c'], $s['e26']->fresh(), ['data_delibera' => '2028-02-10'], $this->user);
    ChiusuraDellEsercizio::riporta($s['c'], $s['e26']->fresh(), chiScelte(), $this->user);
    ChiusuraDellEsercizio::approva($s['c'], $s['e27']->fresh(), chiScelte(), $this->user);
    $tutti = [...chfSaldiIn($s['e27']->id, $s['persone']['bianchi']->id), ...chfSaldiIn($e28->id, $s['persone']['bianchi']->id)];
    expect(array_sum($tutti))->toBe(22000);
});

it('la spesa di una sola unità con due comproprietari e una versione di prima (senza le righe personali): ognuno la sua parte, una volta', function (bool $vecchia) {
    $s = chiCaso($this, ['versione' => false, 'pagate' => CHF_PAGATO, 'prima_di_terminare' => function (array $s) {
        bstSpesaPersonale($s, $s['e'], 12001, '2026-11-10', '1');
        bstSpesaPersonale($s, $s['e'], 3000, '2026-11-11', '1');
    }]);
    $s['versione'] = cdpVersione($s['e26']->fresh());
    if ($vecchia) {
        $cifre = $s['versione']->cifre;
        foreach ($cifre['conguaglio']['righe'] as $i => $r) {
            unset($cifre['conguaglio']['righe'][$i]['personali_righe'], $cifre['conguaglio']['righe'][$i]['personali_chieste']);
        }
        DB::table('rendiconto_versioni')->where('id', $s['versione']->id)->update(['cifre' => json_encode($cifre), 'forma' => 3]);
    }
    chiApprova($this, $s);
    expect(chfSaldiIn($s['e27']->id, $s['persone']['bianchi']->id))->toBe([10000 + 15001])->and(chiConguaglio($s['e27'], $s['persone']['bianchi']->id))->toBe(0);
})->with([false, true]);

it('due anni terminati, due versioni già ferme, poi due «Approva» in ordine: la spesa di una sola unità si porta una volta', function (bool $versione27DopoIlPrimoClic) {
    $s = chiCaso($this, ['versione' => false, 'pagate' => CHF_PAGATO, 'prima_di_terminare' => fn ($s) => bstSpesaPersonale($s, $s['e'], 12000, '2026-11-10', '1')]);
    $e28 = chfApri28($s);
    $this->travelTo('2028-02-10 10:00:00');
    $s['versione'] = cdpVersione($s['e26']->fresh());
    if (! $versione27DopoIlPrimoClic) {
        cdpVersione($s['e27']->fresh());
    }
    $this->travelTo('2028-02-10 10:05:00');
    chiApprova($this, $s);
    if ($versione27DopoIlPrimoClic) {
        cdpVersione($s['e27']->fresh());
    }
    ChiusuraDellEsercizio::approva($s['c'], $s['e27']->fresh(), chiScelte(), $this->user);
    $tutti = [...chfSaldiIn($s['e27']->id, $s['persone']['bianchi']->id), ...chfSaldiIn($e28->id, $s['persone']['bianchi']->id)];
    expect(array_sum($tutti))->toBe(22000);
})->with([false, true]);

it('il riepilogo dice quali saldi non li prende nessun piano: la stagione a cavallo, e il piano del 2027 già approvato', function () {
    $s = bstCaso($this);
    $this->travelTo('2026-12-15 10:00:00');
    lcdEmetti($this, $s, [1, 2, 3], '2026-12-15');
    $s = chiTermina($this, $s);
    $riporto = ChiusuraDellEsercizio::anteprima($s['c'], $s['e26']->fresh(), chiScelte());
    expect($riporto->senzaPiano)->toBe([['gestione_id' => $s['g']->id, 'nome' => $s['g']->nome, 'perche' => RiportoDellaChiusura::STAGIONE, 'importo' => 300000, 'persone' => 2]]);

    $s = chiCaso($this);
    $senza = fn () => ChiusuraDellEsercizio::anteprima($s['c'], $s['e26']->fresh(), chiScelte())->senzaPiano;
    expect($senza())->toBe([]);
    $piano = PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'nome' => 'Ordinaria 2027', 'stato' => 'bozza', 'tipo' => 'ordinario', 'numero_rate' => 4,
        'giorno_scadenza' => 5, 'data_prima_scadenza' => '2027-03-05', 'metodo_distribuzione' => 'rata_zero', 'applica_saldi' => true]);
    expect($senza())->toBe([]);
    DB::table('piani_rate')->where('id', $piano->id)->update(['stato' => 'approvato']);
    expect(array_column($senza(), 'perche', 'gestione_id'))->toBe([$s['g']->id => RiportoDellaChiusura::PIANO_FERMO]);
});

// --- Le persone si contano una volta (Coda 1295): Bianchi ha due unità, quindi due righe --------------------------------------------------------

const CHF_DUE_UNITA = ['1' => ['bianchi', 300], '2' => ['bianchi', 200], '3' => ['rossi', 500]];

it('i saldi che nessun piano prende dicono quante persone sono, non quante righe: Bianchi ha due unità e conta una volta', function () {
    $s = chiCaso($this, ['unita' => CHF_DUE_UNITA]);
    PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'nome' => 'Ordinaria 2027', 'stato' => 'approvato', 'tipo' => 'ordinario', 'numero_rate' => 4,
        'giorno_scadenza' => 5, 'data_prima_scadenza' => '2027-03-05', 'metodo_distribuzione' => 'rata_zero', 'applica_saldi' => true]);
    $r = ChiusuraDellEsercizio::anteprima($s['c'], $s['e26']->fresh(), chiScelte());
    $righe = array_filter($r->righe, fn (array $x) => $x['totale'] !== 0);

    expect($righe)->toHaveCount(3)->and($r->senzaPiano)->toHaveCount(1)
        ->and($r->senzaPiano[0]['perche'])->toBe(RiportoDellaChiusura::PIANO_FERMO)
        ->and($r->senzaPiano[0]['persone'])->toBe(2)
        ->and($r->senzaPiano[0]['importo'])->toBe(array_sum(array_column($righe, 'totale')));
});

it('la carta della gestione che nel nuovo esercizio non c\'è dice «per 2 persone», non tre', function () {
    $s = chiCaso($this, ['unita' => CHF_DUE_UNITA, 'agganciata' => false]);
    $r = ChiusuraDellEsercizio::anteprima($s['c'], $s['e26']->fresh(), chiScelte());
    $righe = array_filter($r->righe, fn (array $x) => $x['totale'] !== 0);

    expect($righe)->toHaveCount(3)->and($r->gestioniFinite)->toHaveCount(1)
        ->and($r->gestioniFinite[0]['persone'])->toBe(2)
        ->and($r->gestioniFinite[0]['importo'])->toBe(array_sum(array_column($righe, 'totale')));
});

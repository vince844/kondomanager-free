<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.3, tappa 4a: i casi della chiusura oltre il caso di base, con le cifre della specifica (sezione 6). Le stagioni e le opere in corso, l'anno a
 * cavallo, chi ha venduto, l'inquilino senza rate, le righe senza cifra, e ciò che succede fra la versione approvata e il clic. Il caso di base (C1–C8, C17–C20,
 * C28) è in `Beta3_113ChiusuraCifreTest`.
 */

use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\RataQuote;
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

/** Tutte e due le persone hanno pagato le quattro rate. */
const CHC_PAGATO = ['bianchi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000], 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000]];

/** La riga di una persona nel riporto scritto, fra le riportate o fra quelle fuori. */
function chcRiga(ChiusuraEsercizio $chiusura, string $nome, string $dove = 'persone', ?int $gestioneId = null): ?array
{
    return collect($chiusura->fresh()->righe[$dove])->first(fn (array $r) => $r['nome'] === $nome && ($gestioneId === null || $r['gestione_id'] === $gestioneId));
}

// --- C9 e C10: l'inquilino senza rate, la riga senza cifra ------------------------------------------------------------------------------------

/** C9: l'acqua da € 160,00 è tutta degli inquilini; nell'interno 1 c'è Verdi, senza rate: la sua parte è € 80,00, e nella versione è sua. */
function chcInquilinoSenzaRate($test, string $scelta = SceltaInquilinoSenzaRate::AL_CONDOMINIO): array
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
    SceltaInquilinoSenzaRate::create(chcScelta($s, $scelta) + ['condominio_id' => $s['c']->id, 'esercizio_id' => $s['e26']->id]);
    $s['versione'] = cdpVersione($s['e26']->fresh());

    return $s;
}

function chcScelta(array $s, string $scelta, ?int $importo = null): array
{
    return ['gestione_id' => $s['g']->id, 'immobile_id' => $s['immobili']['1']->id, 'anagrafica_id' => $s['persone']['verdi']->id, 'scelta' => $scelta, 'importo_inquilino' => $importo];
}

it('C9: la scelta dell\'inquilino senza rate può cambiare al clic, e il riporto la segue', function (string $scelta, ?int $importo, array $verdi, array $bianchi) {
    $s = chcInquilinoSenzaRate($this);
    $altre = $scelta === SceltaInquilinoSenzaRate::AL_CONDOMINIO ? [] : ['inquilini' => [chcScelta($s, $scelta, $importo)]];
    chiApprova($this, $s, $altre);
    // Bianchi: conguaglio € 100,00 e € 200,00 della rata 4, più la parte di Verdi che la scelta gli dà.
    expect(chiSaldi($s, 'verdi'))->toBe($verdi)->and(chiSaldi($s, 'bianchi'))->toBe($bianchi)->and(chiSaldi($s, 'rossi'))->toBe([18000]);
    $salvata = SceltaInquilinoSenzaRate::where('esercizio_id', $s['e26']->id)->firstOrFail();
    expect($salvata->scelta)->toBe($scelta)->and($salvata->importo_inquilino)->toBe($importo)->and(SceltaInquilinoSenzaRate::count())->toBe(1);
})->with(['com\'era nella versione' => [SceltaInquilinoSenzaRate::AL_CONDOMINIO, null, [8000], [30000]], 'la paga il proprietario' => [SceltaInquilinoSenzaRate::RIMBORSA, null, [], [38000]],
    'due importi' => [SceltaInquilinoSenzaRate::DUE_IMPORTI, 5000, [5000], [33000]]]);

it('C9: andata e ritorno, la scelta di prima torna com\'era', function () {
    $s = chcInquilinoSenzaRate($this);
    chiAndataERitorno($this, $s, ['inquilini' => [chcScelta($s, SceltaInquilinoSenzaRate::DUE_IMPORTI, 5000)]], fn ($s) => [chiSaldi($s, 'verdi'), chiSaldi($s, 'bianchi')]);
    expect(SceltaInquilinoSenzaRate::sole()->scelta)->toBe(SceltaInquilinoSenzaRate::AL_CONDOMINIO);
});

it('C9: senza una scelta il clic si ferma e dice chi', function () {
    $s = chcInquilinoSenzaRate($this);
    // Una scelta mandata che non esiste vale come nessuna, anche se ce n'è una salvata.
    expect(fn () => chiApprova($this, $s, ['inquilini' => [chcScelta($s, 'non esiste')]]))->toThrow(\App\Exceptions\Gestionale\ChiusuraRifiutataException::class, 'Verdi');
    SceltaInquilinoSenzaRate::query()->delete();
    $prima = chiFoto($s);
    expect(fn () => chiApprova($this, $s))->toThrow(\App\Exceptions\Gestionale\ChiusuraRifiutataException::class, 'Scegli a chi si chiede la parte di chi è senza rate: Verdi');
    expect(chiFoto($s))->toEqual($prima)->and(ChiusuraEsercizio::count())->toBe(0);
});

it('C10: la riga senza cifra resta fuori con il nome e la spesa; quando la cifra c\'è, «Riporta il conguaglio» la porta', function () {
    $s = chiCaso($this, ['versione' => false, 'prima_di_terminare' => function (array $s) {
        $s['persone']['gialli'] = bstPersona($s['c'], 'gialli', 952);
        $this->actingAs($this->user)->post(route('admin.gestionale.immobili.passaggi.store', [$s['c'], $s['immobili']['2']]), [
            'tipo' => 'vendita', 'riga_uscente_id' => DB::table('anagrafica_immobile')->where('immobile_id', $s['immobili']['2']->id)->value('id'), 'anagrafica_entrante_id' => $s['persone']['gialli']->id,
            'decorrenza' => '2026-07-01', 'quota' => 100, 'tipologia' => 'proprietario', 'copia_autentica' => true, 'copia_autentica_il' => '2026-07-01', 'estremi_titolo' => 'atto notaio Bruni, rep. 7',
            'pertinenze' => [], 'ho_letto' => true, 'nota_cancello' => 'Rogito letto, il pannello pure', 'rinuncia_conguaglio' => true, 'nota_conguaglio' => 'Regolato nel rogito del 01/07/2026',
        ])->assertSessionHasNoErrors()->assertRedirect();
    }]);
    $s['persone']['gialli'] = \App\Models\Anagrafica::where('nome', 'Gialli')->latest('id')->first();
    $passaggio = \App\Models\Gestionale\Subentro::latest('id')->first();
    $registro = $passaggio->registro;
    DB::table('subentri')->where('id', $passaggio->id)->update(['registro' => json_encode(array_diff_key($registro, ['regolato_fuori' => true]))]);
    cdpVersione($s['e26']->fresh());

    $chiusura = chiApprova($this, $s);
    $rossi = chcRiga($chiusura, 'Rossi', 'fuori');
    $gialli = chcRiga($chiusura, 'Gialli', 'fuori');
    expect($rossi['perche'])->toBe(RiportoDellaChiusura::SENZA_CIFRA)->and($rossi['conguaglio'])->toBeNull()->and($rossi['spesa'] + $gialli['spesa'])->toBe(130000)
        ->and(chiSaldi($s, 'rossi'))->toBe([])->and(chiSaldi($s, 'gialli'))->toBe([])->and(chiSaldi($s, 'bianchi'))->toBe([30000]);
    // «Blocca» si ferma e dice chi; «Riporta il conguaglio» non ha ancora una cifra.
    expect(fn () => ChiusuraDellEsercizio::blocca($s['c'], $s['e26']->fresh(), $this->user))->toThrow(\App\Exceptions\Gestionale\ChiusuraRifiutataException::class, 'Restano fuori dal riporto: ')
        ->and(fn () => ChiusuraDellEsercizio::riporta($s['c'], $s['e26']->fresh(), [], $this->user))->toThrow(\App\Exceptions\Gestionale\ChiusuraRifiutataException::class, 'manca ancora la cifra');

    DB::table('subentri')->where('id', $passaggio->id)->update(['registro' => json_encode($registro)]);
    $this->travelTo('2027-03-05 10:00:00');
    $attesi = [chiConguaglio($s['e26'], $s['persone']['rossi']->id), chiConguaglio($s['e26'], $s['persone']['gialli']->id)];
    ChiusuraDellEsercizio::riporta($s['c'], $s['e26']->fresh(), [], $this->user);
    expect(array_sum($attesi))->toBe(10000)->and([array_sum(chiSaldi($s, 'rossi')), array_sum(chiSaldi($s, 'gialli'))])->toBe($attesi)->and(chiSaldi($s, 'bianchi'))->toBe([30000])
        ->and($chiusura->fresh()->righe['fuori'])->toBe([])->and(chcRiga($chiusura, 'Rossi')['letta_il'])->toBe('2027-03-05')->and(ChiusuraEsercizio::count())->toBe(1);
    expect(fn () => ChiusuraDellEsercizio::riporta($s['c'], $s['e26']->fresh(), [], $this->user))->toThrow(\App\Exceptions\Gestionale\ChiusuraRifiutataException::class, 'è già tutto nel 2027');
});

// --- C11 e C12: le spese di una sola unità ------------------------------------------------------------------------------------------------------

/** La nota di credito di una spesa personale, scritta in un esercizio: la riga in meno, e il giornale al contrario. */
function chcNotaDiCredito(array $s, \App\Models\Esercizio $e, int $fattura, int $importo, string $giorno, string $unita = '1'): void
{
    chcInNota(bstSpesaPersonale($s, $e, -$importo, $giorno, $unita), $fattura, $importo);
}

function chcInNota(int $nota, int $fattura, int $importo): void
{
    DB::table('fatture_passive')->where('id', $nota)->update(['tipo_documento' => 'nota_credito', 'fattura_rettificata_id' => $fattura]);
    $sc = DB::table('fattura_scrittura')->where('fattura_passiva_id', $nota)->value('scrittura_contabile_id');
    foreach (DB::table('righe_scritture')->where('scrittura_id', $sc)->get() as $r) {
        DB::table('righe_scritture')->where('id', $r->id)->update(['importo' => $importo, 'tipo_riga' => $r->tipo_riga === 'dare' ? 'avere' : 'dare']);
    }
}

it('C11: la nota di credito del nuovo esercizio su una spesa già portata va a credito per intero', function () {
    $fattura = null;
    $s = chiCaso($this, ['pagate' => CHC_PAGATO, 'prima_di_terminare' => function ($s) use (&$fattura) {
        $fattura = bstSpesaPersonale($s, $s['e'], 12000, '2026-11-10', '1');
    }]);
    chiApprova($this, $s);
    expect(chiSaldi($s, 'bianchi'))->toBe([22000]);
    $this->travelTo('2027-06-10 10:00:00');
    chcNotaDiCredito($s, $s['e27'], $fattura, 4000, '2027-06-10');
    $l = app(\App\Services\Gestionale\ConguaglioDelRendiconto::class)->leggi($s['e27']->fresh());
    expect(bstRiga($l, $s, 'bianchi')['personali'])->toBe(-4000);
});

/** Lo scenario con i nomi che `cpcSpesaPersonale` e `aocAddebita` si aspettano: la spesa di una sola unità anticipata dal condominio. */
function chcComeVerdi(array $s): array
{
    return ['unita' => $s['immobili'], 'crediti' => \App\Models\Gestionale\ContoContabile::where('condominio_id', $s['c']->id)->where('ruolo', 'crediti_condomini')->firstOrFail(),
        'giornale' => ['debiti_fornitori' => $s['giornale']['debiti']] + $s['giornale']] + $s;
}

it('una fattura e la sua nota portate riga per riga, con una parte chiesta dopo la versione: nel nuovo esercizio non resta niente', function () {
    // Fattura € 120,00 e nota −€ 40,00 nel 2026, niente chiesto: la versione ha due righe. Poi un addebito da € 50,00: il riporto è 100 + 80 − 50.
    $s = chiCaso($this, ['pagate' => CHC_PAGATO, 'prima_di_terminare' => function ($s) {
        $fattura = (int) DB::table('righe_fattura')->where('id', cpcSpesaPersonale(chcComeVerdi($s), '1', 12000, '2026-11-10'))->value('fattura_passiva_id');
        chcInNota((int) DB::table('righe_fattura')->where('id', cpcSpesaPersonale(chcComeVerdi($s), '1', -4000, '2026-11-20'))->value('fattura_passiva_id'), $fattura, 4000);
    }]);
    $riga = (int) DB::table('righe_fattura')->where('importo_imponibile', 12000)->value('id');
    $this->travelTo('2027-02-20 10:00:00');
    aocAddebita($this, chcComeVerdi($s), [['chi' => 'bianchi', 'unita' => '1', 'euro' => '50,00', 'natura' => 'contributo', 'riga_fattura_id' => $riga, 'scadenza' => '2027-03-31']])->assertCreated();
    $chiusura = chiApprova($this, $s, ['rate_non_pagate' => 'restano']);
    expect(chiSaldi($s, 'bianchi'))->toBe([13000])->and(chcRiga($chiusura, 'Bianchi')['chiesto_dopo'])->toBe(5000);
    $this->travelTo('2027-12-31 10:00:00');
    $l = app(\App\Services\Gestionale\ConguaglioDelRendiconto::class)->leggi($s['e27']->fresh());
    expect(bstRiga($l, $s, 'bianchi')['personali'])->toBe(0);
});

it('C12: il rimborso scritto su una gestione che il 2026 non ha si riporta con le altre cifre', function () {
    $s = chiCaso($this, ['pagate' => CHC_PAGATO, 'prima_di_terminare' => function ($s) {
        $tetto = \App\Models\Gestione::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Tetto 2024', 'tipo' => 'straordinaria', 'data_inizio' => '2024-01-01', 'data_fine' => '2024-12-31']);
        $altrove = ['g' => $tetto] + $s;
        chcNotaDiCredito($altrove, $s['e'], bstSpesaPersonale($altrove, $s['e'], 0, '2026-10-01', '1'), 3000, '2026-11-10');
    }]);
    expect(fn () => chiApprova($this, $s))->toThrow(\App\Exceptions\Gestionale\ChiusuraRifiutataException::class, 'Il 2027 non ha «Tetto 2024»');
    $tetto = (int) DB::table('gestioni')->where('nome', 'Tetto 2024')->value('id');
    chiApprova($this, $s, ['gestioni' => [$tetto => 'ordinaria']]);
    expect(chiSaldi($s, 'bianchi'))->toBe([10000, -3000])->and(Saldo::where('saldo_iniziale', -3000)->value('descrizione'))->toBe('Dal 2026, Tetto 2024: conguaglio − € 30,00');
});

// --- C13–C15: la stagione, l'opera, l'anno a cavallo -----------------------------------------------------------------------------------------------

it('C13: di una stagione in corso si portano le sole rate emesse e non pagate, e la cifra «a oggi» non entra', function (string $scelta, array $saldi, int $resta) {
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
    $chiusura = chiApprova($this, $s, ['rate_non_pagate' => $scelta]);
    expect(chiSaldi($s, 'bianchi'))->toBe($saldi)->and(chiSaldi($s, 'rossi'))->toBe([])->and(chiResta($s, 'bianchi', 3))->toBe($resta)->and(chiResta($s, 'bianchi', 6))->toBe(50000)
        ->and(RataQuote::whereNull('scrittura_contabile_id')->whereNotNull('chiusura_id')->count())->toBe(0);
    if ($saldi !== []) {
        expect(chcRiga($chiusura, 'Bianchi'))->toMatchArray(['conguaglio' => 0, 'mai_emesse' => 0, 'non_pagate' => 50000])
            ->and(Saldo::where('chiusura_id', $chiusura->id)->value('gestione_id'))->toBe($s['g']->id);
    }
    // La rata di marzo si emette nel 2027 come sempre.
    lcdEmetti($this, $s, [6], '2027-02-10');
    expect(DB::table('rate')->where('id', lcdRata($s, 6))->value('stato'))->toBe('emessa');
})->with(['nel saldo' => ['nel_saldo', [50000], 0], 'restano' => ['restano', [], 50000]]);

it('C14: di un\'opera in corso non si tocca niente, con tutte e due le scelte', function (string $scelta) {
    $s = bstCaso($this, ['stagione' => ['2026-03-01', '2027-09-30'], 'rate' => 2, 'prima_scadenza' => '2026-04-15', 'preventivo' => 600000]);
    DB::table('gestioni')->where('id', $s['g']->id)->update(['tipo' => 'straordinaria', 'nome' => 'Facciata']);
    DB::table('piani_rate')->where('id', $s['piano']->id)->update(['tipo' => 'straordinario', 'data_delibera_assemblea' => '2026-02-20']);
    $s['g'] = $s['g']->fresh();
    $s['piano'] = $s['piano']->fresh();
    $this->travelTo('2026-11-10 10:00:00');
    lcdEmetti($this, $s, [1], '2026-11-10');
    bstSpesa($s, $s['e26'], 800000, '2026-11-20');
    $s = chiTermina($this, $s);
    $chiusura = chiApprova($this, $s, ['rate_non_pagate' => $scelta]);
    expect(Saldo::count())->toBe(0)->and(RataQuote::whereNotNull('chiusura_id')->count())->toBe(0)->and(chiResta($s, 'bianchi', 1))->toBe(150000)
        ->and($chiusura->righe['persone'])->toBe([])->and($chiusura->righe['in_corso'])->toBe([['gestione_id' => $s['g']->id, 'nome' => 'Facciata']])->and($s['e26']->fresh()->stato)->toBe('approvato');
})->with(['nel_saldo', 'restano']);

it('C15: l\'esercizio a cavallo di due anni: le cifre di C2, e le frasi dicono «2025/2026»', function () {
    $s = chiCaso($this, ['anni' => [['2025-10-01', '2026-09-30'], ['2026-10-01', '2027-09-30']], 'giorno' => '2026-09-20']);
    $chiusura = chiApprova($this, $s);
    expect(chiSaldi($s, 'bianchi'))->toBe([30000])->and(chiResta($s, 'bianchi', 4))->toBe(0)
        ->and(Saldo::where('anagrafica_id', $s['persone']['bianchi']->id)->value('descrizione'))->toBe('Dal 2025/2026: conguaglio € 100,00, rate non pagate € 200,00')
        ->and(RataQuote::find(lcdQuota($s, 'bianchi', 4))->fraseDelVersatoERiportato())->toBe('€ 100,00 pagati, € 200,00 riportati nel 2026/2027');
    expect(fn () => ChiusuraDellEsercizio::approva($s['c'], $s['e26']->fresh(), [], $this->user))->toThrow(\App\Exceptions\Gestionale\ChiusuraRifiutataException::class, 'L\'«Esercizio 2025/2026» è approvato');
    expect($chiusura->nuovo_esercizio_id)->toBe($s['e27']->id);
});

// --- C16 e C24: i passaggi ----------------------------------------------------------------------------------------------------------------------

it('C16: chi ha venduto ha il suo saldo sulla sua vecchia unità, e il piano del nuovo esercizio lo chiede a lui', function () {
    $s = chiCaso($this, ['pagate' => ['bianchi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000], 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000]], 'versione' => false, 'prima_di_terminare' => function (array $s) {
        $gialli = bstPersona($s['c'], 'gialli', 953);
        $this->actingAs($this->user)->post(route('admin.gestionale.immobili.passaggi.store', [$s['c'], $s['immobili']['2']]), [
            'tipo' => 'vendita', 'riga_uscente_id' => DB::table('anagrafica_immobile')->where('immobile_id', $s['immobili']['2']->id)->value('id'), 'anagrafica_entrante_id' => $gialli->id,
            'decorrenza' => '2026-07-01', 'quota' => 100, 'tipologia' => 'proprietario', 'copia_autentica' => true, 'copia_autentica_il' => '2026-07-01', 'estremi_titolo' => 'atto notaio Bruni, rep. 7',
            'pertinenze' => [], 'ho_letto' => true, 'nota_cancello' => 'Rogito letto, il pannello pure',
        ])->assertSessionHasNoErrors()->assertRedirect();
    }]);
    $coppie = Saldo::whereNotNull('subentro_id')->orderBy('id')->get()->map(fn ($x) => [(int) $x->esercizio_id, (int) $x->anagrafica_id, (int) $x->saldo_iniziale])->all();
    $s['versione'] = cdpVersione($s['e26']->fresh());
    $rossi = chiConguaglio($s['e26'], $s['persone']['rossi']->id);
    $chiusura = chiApprova($this, $s);
    $riga = chcRiga($chiusura, 'Rossi');
    $saldo = Saldo::where('chiusura_id', $chiusura->id)->where('anagrafica_id', $s['persone']['rossi']->id)->sole();
    // Il conguaglio di chi ha venduto più la sua quarta rata non pagata, sull'interno 2 che non è più suo.
    expect($riga['conguaglio'])->toBe($rossi)->and($rossi)->toBeGreaterThan(0)->and($riga['non_pagate'])->toBe(30000)->and((int) $saldo->saldo_iniziale)->toBe($rossi + 30000)
        ->and((int) $saldo->immobile_id)->toBe($s['immobili']['2']->id)->and(Saldo::whereNotNull('subentro_id')->count())->toBe(count($coppie));

    $piano = chcPiano27($s);
    $quote = RataQuote::whereHas('rata', fn ($q) => $q->where('piano_rate_id', $piano->id))->where('anagrafica_id', $s['persone']['rossi']->id)->get();
    // Insieme al riporto il piano prende la coppia del passaggio, ancora libera nel 2026: Rossi ha versato € 900,00 e la sua spesa è € 644,66, quindi ha € 255,34.
    $coppia = (int) Saldo::whereNotNull('subentro_id')->where('anagrafica_id', $s['persone']['rossi']->id)->sum('saldo_iniziale');
    expect((int) $quote->sum('importo'))->toBe($rossi + 30000 + $coppia)->toBe(64466 - 90000)->and((int) $saldo->fresh()->piano_rate_id)->toBe($piano->id);
});

/** Il piano del nuovo esercizio sulla stessa ordinaria, con i saldi: € 2.400,00 in quattro rate. */
function chcPiano27(array $s, string $nome = 'Ordinaria 2027'): PianoRate
{
    DB::table('conti')->where('id', $s['voce']->id)->update(['importo' => 240000]);
    $piano = PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'nome' => $nome, 'stato' => 'bozza', 'tipo' => 'ordinario', 'numero_rate' => 4,
        'giorno_scadenza' => 5, 'data_prima_scadenza' => '2027-03-05', 'metodo_distribuzione' => 'prima_rata', 'applica_saldi' => true]);
    app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($piano, forzaApplicazioneSaldi: true, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $s['e27']);

    return $piano->fresh();
}

/** Interno 4 (600 millesimi, Rossi) e interno 5 (Verdi): preventivo € 1.200,00, spesa € 1.300,00, le rate tutte emesse. Il 2026 è terminato. */
function chcViaSette($test, int $spesa = 130000): array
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

it('C24: la vendita registrata l\'anno dopo è del 2026: il riporto è di ognuno, e il 2027 non restituisce la coppia', function () {
    $s = chcViaSette($this);
    $this->travelTo('2027-02-10 10:00:00');
    $s['b']->passaggio('vendita', '4', 'rossi', 'bianchi', '2026-06-15');
    $s['versione'] = cdpVersione($s['e26']->fresh());
    $coppie = Saldo::whereNotNull('subentro_id')->orderBy('id')->get();
    expect($coppie->pluck('saldo_iniziale')->map(fn ($c) => abs((int) $c))->unique()->all())->toBe([39452]);
    $chiusura = chiApprova($this, $s, ['rate_non_pagate' => 'restano']);
    expect(chcRiga($chiusura, 'Bianchi')['totale'] ?? null)->toBe(3288)->and(chcRiga($chiusura, 'Rossi')['totale'] ?? null)->toBe(2712);
    $this->travelTo('2027-12-31 10:00:00');
    expect([chiConguaglio($s['e27'], $s['persone']['bianchi']->id), chiConguaglio($s['e27'], $s['persone']['rossi']->id)])->toBe([0, 0]);
});

it('la vendita registrata dopo la versione, con le rate già emesse: la versione resta quella approvata, e la coppia sposta la cifra', function () {
    $s = chcViaSette($this);
    $this->travelTo('2027-02-10 10:00:00');
    $s['versione'] = cdpVersione($s['e26']->fresh());
    $s['b']->passaggio('vendita', '4', 'rossi', 'bianchi', '2026-06-15');
    $chiusura = chiApprova($this, $s, ['rate_non_pagate' => 'restano']);
    // Il conguaglio approvato è € 60,00 a Rossi: la coppia del passaggio è un saldo suo, e non cambia il chiesto.
    expect(chcRiga($chiusura, 'Rossi')['totale'])->toBe(6000)->and(chcRiga($chiusura, 'Bianchi'))->toBeNull()->and($chiusura->righe['fuori'])->toBe([]);
});

// --- Ciò che succede fra la versione e il clic -------------------------------------------------------------------------------------------------------

it('C21: la spesa di una sola unità addebitata dopo la versione non si conta due volte', function (string $scelta, int $saldo, int $resta) {
    $s = vrmBase($this);
    vrmGiorno($this, '2026-12-10');
    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), be52PayloadFattura($s, $s['fornitore'], 0, 0, [
        'data_documento' => '2026-12-10', 'data_scadenza' => '2027-01-10',
        'righe' => [['descrizione' => 'Fabbro, serratura di C', 'importo_imponibile' => 120.00, 'aliquota_iva' => 0, 'conto_id' => null, 'immobile_id' => $s['unita']['C']->id,
            'is_sopravvenienza' => true, 'concorre_base_ritenuta' => true]],
    ], 'FT-FABBRO'))->assertSessionHasNoErrors();
    $riga = (int) DB::table('righe_fattura as rf')->join('fatture_passive as fp', 'fp.id', '=', 'rf.fattura_passiva_id')->where('fp.numero_documento', 'FT-FABBRO')->value('rf.id');
    // Le rate del 2026 sono pagate, così sul conto di Bice resta solo l'addebito.
    lcdIncassa($this, $s, 'bice', RataQuote::where('anagrafica_id', $s['persone']['bice']->id)->get()->mapWithKeys(fn ($q) => [$q->id => (int) $q->importo])->all(), '2026-12-10');
    $s['e26'] = $s['e'];
    $s['e27'] = \App\Models\Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => 'aperto']);
    \App\Services\Gestionale\Esercizi\AggancioDellaGestione::aggancia($s['g'], $s['e27']);
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'terminato']);
    vrmGiorno($this, '2027-02-10');
    $s['versione'] = cdpVersione($s['e26']->fresh());
    $approvato = chiConguaglio($s['e26'], $s['persone']['bice']->id);
    expect($approvato)->toBe(-193500);
    vrmGiorno($this, '2027-04-10');
    $rata = aocAddebita($this, $s, [['chi' => 'bice', 'unita' => 'C', 'euro' => '120,00', 'causale' => 'Fabbro', 'natura' => 'contributo', 'riga_fattura_id' => $riga, 'scadenza' => '2027-04-30']])->assertCreated()->json('rate.0');
    $chiusura = chiApprova($this, $s, ['rate_non_pagate' => $scelta]);
    $bice = collect($chiusura->righe['persone'])->firstWhere('anagrafica_id', $s['persone']['bice']->id);
    expect($bice['conguaglio'])->toBe($approvato)->and($bice['chiesto_dopo'])->toBe(12000)->and($bice['totale'])->toBe($approvato + $saldo)->and(chiSaldi($s, 'bice'))->toBe([$approvato + $saldo])
        ->and((int) aocQuota($rata)->importo - (int) aocQuota($rata)->importo_pagato)->toBe($resta)->and($bice['descrizione'])->toContain('già chiesto dopo il rendiconto − € 120,00');
    // Qualunque sia la scelta, Bice deve il conguaglio approvato e niente di più; e il 2027 non chiede di nuovo il fabbro.
    expect(array_sum(chiSaldi($s, 'bice')) + $resta)->toBe($approvato);
    vrmGiorno($this, '2027-12-31');
    $l = app(\App\Services\Gestionale\ConguaglioDelRendiconto::class)->leggi($s['e27']->fresh());
    expect(bstRiga($l, $s, 'bice')['personali'])->toBe(0);
})->with(['nel saldo' => ['nel_saldo', 0, 0], 'restano' => ['restano', -12000, 12000]]);

it('C22: il piano a saldo di un\'opera finita, fatto dopo la versione: nessun saldo, e le rate restano come sono', function () {
    $s = bstCaso($this, ['stagione' => ['2026-03-01', '2026-09-30'], 'rate' => 2, 'prima_scadenza' => '2026-04-15', 'preventivo' => 600000]);
    DB::table('gestioni')->where('id', $s['g']->id)->update(['tipo' => 'straordinaria', 'nome' => 'Facciata']);
    legaAEsercizio($s['e27'], $s['g']->id);
    DB::table('piani_rate')->where('id', $s['piano']->id)->update(['tipo' => 'straordinario', 'data_delibera_assemblea' => '2026-02-20']);
    bstSpesa($s, $s['e26'], 800000, '2026-08-15');
    $this->travelTo('2026-12-10 10:00:00');
    lcdEmetti($this, $s, [1, 2], '2026-12-10');
    $s = chiTermina($this, $s);
    $this->travelTo('2027-03-10 10:00:00');
    DB::table('conti')->where('id', $s['voce']->id)->update(['importo' => 200000]);
    $p27 = PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'nome' => 'Facciata, a saldo', 'stato' => 'approvato',
        'tipo' => 'ordinario', 'numero_rate' => 2, 'giorno_scadenza' => 15, 'data_prima_scadenza' => '2027-06-15', 'metodo_distribuzione' => 'tutte_rate', 'applica_saldi' => false, 'data_delibera_assemblea' => '2027-03-01']);
    app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($p27, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $s['e27']);
    $suo = fn () => (int) RataQuote::whereHas('rata', fn ($q) => $q->where('piano_rate_id', $p27->id))->where('anagrafica_id', $s['persone']['rossi']->id)->get()->sum(fn ($q) => $q->importo - $q->importo_pagato);
    expect($suo())->toBe(100000);
    $chiusura = chiApprova($this, $s, ['rate_non_pagate' => 'restano']);
    expect(chcRiga($chiusura, 'Rossi'))->toMatchArray(['conguaglio' => 100000, 'chiesto_dopo' => 100000, 'totale' => 0, 'saldo_id' => null])->and(chiSaldi($s, 'rossi'))->toBe([])->and($suo())->toBe(100000)
        ->and(RataQuote::whereNotNull('chiusura_id')->count())->toBe(0);
});

it('C23: un piano del 2026 fatto dopo l\'approvazione e mai emesso: il riporto è il conguaglio approvato, una volta sola', function () {
    $s = chcViaSette($this);
    $this->travelTo('2027-02-10 10:00:00');
    $s['versione'] = cdpVersione($s['e26']->fresh());
    $b = $s['b'];
    $b->voce('Ordinaria', 'Saldo pulizie', 10000, ['Proprietà' => 100]);
    $b->pianoOrdinario('A saldo', 'Ordinaria', numeroRate: 1, primaScadenza: '2026-12-31');
    $b->piano('A saldo')->capitoli()->attach((int) DB::table('conti')->where('nome', 'Saldo pulizie')->value('id'), ['importo' => 10000]);
    $b->genera('A saldo');
    $quote = RataQuote::whereHas('rata', fn ($q) => $q->where('piano_rate_id', $b->piano('A saldo')->id))->where('anagrafica_id', $s['persone']['rossi']->id);
    expect((int) $quote->sum('importo'))->toBe(6000);
    $chiusura = chiApprova($this, $s, ['rate_non_pagate' => 'restano']);
    expect(chcRiga($chiusura, 'Rossi'))->toMatchArray(['conguaglio' => 6000, 'chiesto_dopo' => 6000, 'mai_emesse' => 6000, 'totale' => 6000])->and(chiSaldi($s, 'rossi'))->toBe([6000])
        ->and((int) $quote->get()->sum(fn ($q) => $q->importo - $q->importo_pagato))->toBe(0);
});

it('C25: la spesa di una sola unità di una stagione a cavallo si porta una volta, e il 2027 dà zero', function () {
    $s = bstCaso($this);
    bstSpesaPersonale($s, $s['e26'], 4000, '2026-11-10');
    $s = chiTermina($this, $s);
    $chiusura = chiApprova($this, $s, ['rate_non_pagate' => 'restano']);
    expect(chiSaldi($s, 'rossi'))->toBe([4000])->and(chcRiga($chiusura, 'Rossi')['personali'][0]['importo'])->toBe(4000);
    $this->travelTo('2027-12-31 10:00:00');
    $l = app(\App\Services\Gestionale\ConguaglioDelRendiconto::class)->leggi($s['e27']->fresh());
    expect(bstRiga($l, $s, 'rossi')['personali'])->toBe(0);
});

it('C26: la spesa personale di una gestione che il 2027 non ha è zero nel 2027 e nel 2028, con tutte e due le strade', function (string $scelta) {
    $s = chiCaso($this, ['agganciata' => false, 'pagate' => CHC_PAGATO, 'prima_di_terminare' => fn ($s) => bstSpesaPersonale($s, $s['e'], 12000, '2026-11-10', '1')]);
    chiApprova($this, $s, ['gestioni' => [$s['g']->id => $scelta]]);
    expect(chiSaldi($s, 'bianchi'))->toBe([22000]);
    $e28 = \App\Models\Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2028', 'data_inizio' => '2028-01-01', 'data_fine' => '2028-12-31', 'stato' => 'aperto']);
    app(\App\Services\CondominioService::class)->createDefaultGestione($s['c'], $e28);
    foreach ([[$s['e27'], '2027-12-31'], [$e28, '2028-12-31']] as [$e, $giorno]) {
        $this->travelTo($giorno . ' 10:00:00');
        $l = app(\App\Services\Gestionale\ConguaglioDelRendiconto::class)->leggi($e->fresh());
        $personali = (int) collect($l['persone'])->sum(fn ($p) => collect($p[$s['persone']['bianchi']->id] ?? [])->sum('personali.non_chieste'));
        expect($personali)->toBe(0)->and($l['da_altre_gestioni']['persone'][$s['persone']['bianchi']->id] ?? [])->toBe([]);
    }
})->with(['ordinaria', 'sua']);

it('C27: gli accessori non pagati (interessi, solleciti) restano sulla loro rata anche con «nel saldo»', function () {
    $rata = null;
    $s = chiCaso($this, ['prima_di_terminare' => function (array $s) use (&$rata) {
        app(\App\Services\CondominioService::class)->ensureDefaultConti($s['c']);
        $voce = \App\Models\Gestionale\Conto::create(['piano_conto_id' => $s['voce']->piano_conto_id, 'nome' => 'Spese postali', 'tipo' => 'spesa', 'importo' => 0]);
        DB::table('conti')->where('id', $voce->id)->update(['conto_contabile_id' => $s['giornale']['costi']]);
        DB::table('conto_tabella_millesimale')->insert(['conto_id' => $voce->id, 'tabella_id' => DB::table('conto_tabella_millesimale')->where('conto_id', $s['voce']->id)->value('tabella_id'),
            'coefficiente' => 100, 'created_at' => now(), 'updated_at' => now()]);
        $rata = aocAddebita($this, chcComeVerdi($s), [['chi' => 'bianchi', 'unita' => '1', 'euro' => '25,00', 'causale' => 'Spese di sollecito', 'natura' => 'accessorio', 'tipo_accessorio' => 'sollecito',
            'base' => 'delibera', 'riferimento' => 'del 14/03/2026, verbale n. 1', 'conto_id' => $voce->id, 'scadenza' => '2026-12-31']])->assertCreated()->json('rate.0');
    }]);
    chiApprova($this, $s);
    $q = aocQuota($rata);
    expect($q->tipo)->toBe(RataQuote::TIPO_ACCESSORIO)->and($q->chiusura_id)->toBeNull()->and((int) $q->importo - (int) $q->importo_pagato)->toBe(2500)->and(chiResta($s, 'bianchi', 4))->toBe(0)
        ->and(array_sum(chiSaldi($s, 'bianchi')))->toBe(30000);
});

it('C29: la rata di un inquilino uscito prima della scadenza va lo stesso ai proprietari', function () {
    $s = chiRataDellInquilino($this, '2026-05-31'); // la quarta rata scade il 05/06/2026
    expect(substr((string) RataQuote::find($s['quota'])->getRawOriginal('data_scadenza'), 0, 10))->toBe('2026-06-05');
    $chiusura = chiApprova($this, $s);
    expect(chcRiga($chiusura, 'Galli')['non_pagate'])->toBe(9000)->and(chcRiga($chiusura, 'Neri')['non_pagate'])->toBe(6000)->and((int) RataQuote::find($s['quota'])->riportato)->toBe(15000);
});

it('C30: la fattura registrata dopo la versione non è nel riporto, e la chiede il nuovo esercizio', function () {
    $s = chiCaso($this, ['pagate' => CHC_PAGATO]);
    $this->travelTo('2027-02-20 10:00:00');
    bstSpesaPersonale($s, $s['e26'], 5000, '2026-12-20', '1');
    chiApprova($this, $s);
    expect(chiSaldi($s, 'bianchi'))->toBe([10000]);
    $this->travelTo('2027-12-31 10:00:00');
    $l = app(\App\Services\Gestionale\ConguaglioDelRendiconto::class)->leggi($s['e27']->fresh());
    expect(bstRiga($l, $s, 'bianchi')['personali'])->toBe(5000);
});

// --- Chi legge i saldi del riporto insieme agli altri ------------------------------------------------------------------------------------------------

it('il riporto a debito conta fra i crediti dei condòmini: nella pagina della fattura e nel buco di un debito vecchio', function () {
    $s = chiCaso($this);
    chiApprova($this, $s);
    $props = $this->actingAs($this->user)->get(route('admin.gestionale.fatture.create', $s['c']->id))->assertOk()->viewData('page')['props'];
    expect((int) $props['capienza_rata_zero'])->toBe(40000);

    \App\Models\CategoriaEvento::firstOrCreate(['name' => 'Scadenze amministrative'], ['description' => 'prova']);
    $debito = DB::table('saldi')->insertGetId(['condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'gestione_id' => $s['g']->id, 'fornitore_id' => $s['giornale']['fornitore'],
        'saldo_iniziale' => -50000, 'is_applicato' => false, 'created_at' => now(), 'updated_at' => now()]);
    $fattura = \App\Models\Gestionale\FatturaPassiva::create(['condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'gestione_id' => $s['g']->id, 'fornitore_id' => $s['giornale']['fornitore'],
        'numero_documento' => 'VECCHIA', 'data_documento' => '2025-12-01', 'data_scadenza' => '2025-12-31', 'is_pregresso' => true, 'saldo_patrimoniale_id' => $debito,
        'importo_imponibile' => 50000, 'importo_iva' => 0, 'importo_ritenuta' => 0, 'totale_documento' => 50000, 'netto_a_pagare' => 50000, 'stato_approvazione' => 'approvata', 'stato_pagamento' => 'aperta', 'tipo_documento' => 'fattura']);
    \App\Models\Gestionale\FatturaCopertura::create(['fattura_passiva_id' => $fattura->id, 'tipo_copertura' => 'rata_0', 'importo' => 50000, 'fonte_id' => $debito]);
    (new \App\Listeners\Gestionale\SyncScadenziarioWithFattura)->handle(new \App\Events\Gestionale\FatturaRegistrata($fattura, $this->user->id));
    $evento = \App\Models\Evento::where('meta->type', 'pianifica_ripianamento_deficit')->sole();
    // € 500,00 di debito, meno € 400,00 che i condòmini devono dal 2026.
    expect((int) $evento->meta['importo_buco'])->toBe(10000)->and(\App\Services\Gestionale\RipianamentoDelDeficit::cifraDiOggi($evento->fresh())['parte'] ?? null)->toBe(10000);
});

it('il «secondo momento» del 2027 parte dai crediti del 2026 approvato: la rata portata non si conta due volte', function (string $scelta) {
    $s = chiCaso($this);
    $leggi = function (\App\Models\Esercizio $e) use ($s) {
        $letto = app(\App\Services\Gestionale\ConguaglioDelRendiconto::class)->leggi($e->fresh());

        return app(\App\Services\Gestionale\ConguaglioDelRendiconto::class)->righe($s['c'], $e->fresh(), $letto, [])['secondo_momento'];
    };
    expect($leggi($s['e26'])['crediti_dopo'])->toBe(40000);
    chiApprova($this, $s, ['rate_non_pagate' => $scelta]);
    $dopo = $leggi($s['e27']);
    // I € 400,00 del 2026 sono fra i crediti di oggi (la tappa 4b li ha messi nel giornale) e nei saldi del 2027: si contano una volta. Con «restano» i € 200,00
    // della rata di Bianchi non sono nel saldo, e resta da togliere il solo conguaglio.
    expect($dopo['crediti_dopo'])->toBe(40000)->and($dopo['crediti_oggi'])->toBe(40000)->and($dopo['riportato'])->toBe($scelta === 'nel_saldo' ? -40000 : -20000)
        ->and($dopo['frase'])->not->toContain('non ancora a giornale');
})->with(['nel_saldo', 'restano']);

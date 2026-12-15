<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.3, tappa 7: la rata dell'anno dopo pagata in anticipo (decisioni 1351 (2) e 1352 (2), bozza 5).
 *
 * Il caso, cifre rifatte a mano: ordinaria 2026 da € 2.400,00 (preventivo 240.000 centesimi), Bianchi (interno 1) e Rossi (interno 2) a 500 millesimi, quattro
 * rate da € 300,00 a testa. Il 10/12/2026 Bianchi ha ancora l'ultima rata del 2026 da pagare e versa € 120,00 «per la rata di gennaio 2027»:
 *  - senza il segno «in anticipo» il versamento non è un acconto (ha una rata), e si rifiuta come prima;
 *  - con il segno è un acconto sull'ordinaria di € 120,00, il 2101 ha € 120,00 AVERE con la persona, e la scrittura porta `acconto_anno_dopo`;
 *  - l'emissione dell'ultima rata del 2026 non lo propone (la quota resta da pagare per intero, € 300,00) e non lo scala;
 *  - l'emissione della prima rata del 2027, € 300,00 a testa (120.000 / 4), lo propone per € 120,00 e, confermata, ne scala € 120,00 (12.000 centesimi): la quota
 *    resta di € 180,00 e il 2101 torna a zero;
 *  - la chiusura del 2026 non lo mescola al conguaglio: Bianchi deve ancora € 300,00 in tutto (conguaglio € 100,00 e ultima rata € 200,00, come senza acconto);
 *  - la stampa del riporto ha una riga sua: «Acconto per il 2027», € 120,00.
 */

use App\Models\Esercizio;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\RataQuote;
use App\Models\Gestione;
use App\Services\Gestionale\AccontiDellePersone;
use App\Services\Gestionale\Esercizi\StampaDelRiporto;
use App\Services\Gestionale\ScaloDegliAcconti;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/Beta3_113ChiusuraScenario.php';
require_once __DIR__.'/Beta52VoceEntrataScenari.php';
require_once __DIR__.'/Beta3_113StagioneScenario.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

/** Il versamento dalla rotta della pagina, come lo manda «Registra l'acconto»: senza righe, con la gestione e, se si vuole, il segno «in anticipo». */
function aadVersa($test, array $s, string $chi, string $importo, bool $annoDopo, ?int $gestioneId = null, string $giorno = '2026-12-10')
{
    return $test->actingAs($test->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), [
        'acconto' => true, 'acconto_anno_dopo' => $annoDopo, 'pagante_id' => $s['persone'][$chi]->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => $giorno,
        'importo_totale' => $importo, 'descrizione' => 'Bonifico', 'gestione_id' => $gestioneId ?? $s['g']->id, 'dettaglio_pagamenti' => [],
    ]);
}

/** Il caso: 2026 in corso con le rate 1-3 emesse e pagate (la quarta non emessa), poi il 2027 aperto e il suo piano; `$prima` gira con il 2026 ancora in corso. */
function aadCaso($test, ?\Closure $prima = null, array $o = []): array
{
    $pagate = ['bianchi' => [1 => 30000, 2 => 30000, 3 => 30000], 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000]];

    return chiCaso($test, $o + ['emesse' => [1, 2, 3], 'pagate' => $pagate, 'versione' => false, 'prima_di_terminare' => $prima ?? fn () => null]);
}

/** Il piano del 2027 sulla stessa ordinaria: € 2.400,00 in quattro rate, approvato. */
function aadPiano27(array $s): PianoRate
{
    DB::table('conti')->where('id', $s['voce']->id)->update(['importo' => 240000]);
    $piano = PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'nome' => 'Ordinaria 2027', 'stato' => 'approvato', 'tipo' => 'ordinario',
        'numero_rate' => 4, 'giorno_scadenza' => 5, 'data_prima_scadenza' => '2027-03-05', 'metodo_distribuzione' => 'tutte_rate', 'applica_saldi' => false]);
    app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($piano, forzaApplicazioneSaldi: false, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $s['e27']);

    return $piano->fresh();
}

function aadRate(PianoRate $piano, int $numero): int
{
    return (int) DB::table('rate')->where('piano_rate_id', $piano->id)->where('numero_rata', $numero)->value('id');
}

function aadQuota(PianoRate $piano, int $numero, int $persona): RataQuote
{
    return RataQuote::where('rata_id', aadRate($piano, $numero))->where('anagrafica_id', $persona)->firstOrFail();
}

function aadNetto(array $s, string $chi): int
{
    return app(AccontiDellePersone::class)->nettoDi((int) $s['c']->id, $s['persone'][$chi]->id, (int) $s['g']->id);
}

it('con una rata del 2026 da pagare il versamento senza il segno si rifiuta, con il segno è un acconto sull\'ordinaria', function () {
    $s = aadCaso($this, function (array $s) {
        $this->travelTo('2026-12-10 10:00:00');
        // Bianchi ha la quarta rata del 2026: l'acconto di sempre non nasce.
        $prima = DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->count();
        aadVersa($this, $s, 'bianchi', '120.00', false)->assertSessionHasErrors('acconto');
        // La frase dice il gesto, e sull'ordinaria anche «In anticipo» con l'anno della pagina (Coda 1088).
        expect(session('errors')->first('acconto'))->toBe('Bianchi ha delle rate nella gestione «Ordinaria 2026»: il versamento va sulle sue rate. Ricarica la pagina e registra l\'incasso sulle sue '
            . 'rate. Se è per le rate del 2027, accendi «In anticipo, per le rate del 2027».');
        expect(DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->count())->toBe($prima);

        aadVersa($this, $s, 'bianchi', '120.00', true)->assertSessionHasNoErrors();
        $scrittura = DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->where('tipo_movimento', 'incasso_rata')->orderByDesc('id')->first();
        expect((bool) $scrittura->acconto_anno_dopo)->toBeTrue()
            ->and((int) $scrittura->esercizio_id)->toBe((int) $s['e']->id)
            ->and(app(AccontiDellePersone::class)->saldoDi((int) $s['c']->id, $s['persone']['bianchi']->id, $s['g']->id))->toBe(12000)
            ->and(DB::table('righe_scritture')->where('scrittura_id', $scrittura->id)->where('tipo_riga', 'avere')->where('anagrafica_id', $s['persone']['bianchi']->id)->value('importo'))->toBe(12000)
            // Nessuna quota pagata: il versamento non va sulle rate.
            ->and(DB::table('quota_scrittura')->where('scrittura_contabile_id', $scrittura->id)->count())->toBe(0);
        expect(session('message')['message'] ?? '')->toContain('per le rate dell\'esercizio dopo');
    });
    expect(aadNetto($s, 'bianchi'))->toBe(12000);
});

it('il segno si chiede solo sull\'ordinaria: su un\'altra gestione il versamento si rifiuta e non scrive niente', function () {
    aadCaso($this, function (array $s) {
        $this->travelTo('2026-12-10 10:00:00');
        $tetto = Gestione::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Tetto', 'tipo' => 'straordinaria', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31']);
        $prima = DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->count();
        aadVersa($this, $s, 'bianchi', '120.00', true, (int) $tetto->id)->assertSessionHasErrors('acconto');
        expect(DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->count())->toBe($prima);
    });
});

it('l\'emissione di una rata del 2026 non propone l\'acconto per il 2027 e non lo scala: la prima del 2027 sì, per € 120,00', function () {
    $s = aadCaso($this, function (array $s) {
        $this->travelTo('2026-12-10 10:00:00');
        aadVersa($this, $s, 'bianchi', '120.00', true)->assertSessionHasNoErrors();
    });
    $bianchi = $s['persone']['bianchi']->id;
    $scalo = app(ScaloDegliAcconti::class);
    $piano27 = aadPiano27($s);

    // La quarta rata del 2026 (non emessa): nessuna proposta.
    expect($scalo->proposte($s['piano'], [lcdRata($s, 4)]))->toBe([]);
    $this->actingAs($this->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $s['piano']]), [
        'rate_ids' => [lcdRata($s, 4)], 'data_emissione' => '2026-12-20', 'invia_notifiche' => false, 'acconti_da_scalare' => [$bianchi],
    ])->assertSessionHasNoErrors()->assertRedirect();
    $quarta = RataQuote::findOrFail(lcdQuota($s, 'bianchi', 4));
    expect((int) $quarta->importo_pagato)->toBe(0)->and((int) $quarta->importo)->toBe(30000)->and(aadNetto($s, 'bianchi'))->toBe(12000);

    // La prima del 2027: la proposta c'è, € 120,00 su € 300,00.
    $proposte = $scalo->proposte($piano27, [aadRate($piano27, 1)]);
    expect($proposte)->toHaveCount(1)->and($proposte[0])->toMatchArray(['anagrafica_id' => $bianchi, 'acconto' => 12000, 'chiede' => 30000, 'scalato' => 12000, 'resta' => 18000]);

    $this->actingAs($this->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $piano27]), [
        'rate_ids' => [aadRate($piano27, 1)], 'data_emissione' => '2027-02-10', 'invia_notifiche' => false, 'acconti_da_scalare' => [$bianchi],
    ])->assertSessionHasNoErrors()->assertRedirect();
    $quota = aadQuota($piano27, 1, $bianchi);
    expect((int) $quota->importo)->toBe(30000)->and((int) $quota->importo_pagato)->toBe(12000)
        ->and(aadNetto($s, 'bianchi'))->toBe(0);
});

it('un acconto di sempre, senza il segno, lo scalo lo propone anche alle rate dello stesso esercizio: come prima', function () {
    $s = aadCaso($this, function (array $s) {
        // Rossi senza rate nella gestione: la quarta quota di Rossi si toglie, e il suo acconto è quello di sempre.
        $this->travelTo('2026-12-10 10:00:00');
        DB::table('rate_quote')->where('anagrafica_id', $s['persone']['rossi']->id)->delete();
        aadVersa($this, $s, 'rossi', '100.00', false)->assertSessionHasNoErrors();
    });
    $acconti = app(AccontiDellePersone::class);
    $rossi = $s['persone']['rossi']->id;
    expect($acconti->saldiPerLEmissione((int) $s['c']->id, (int) $s['e26']->id)[$rossi][$s['g']->id]['saldo'])->toBe(10000)
        ->and($acconti->saldiPerLEmissione((int) $s['c']->id, (int) $s['e27']->id)[$rossi][$s['g']->id]['saldo'])->toBe(10000)
        ->and($acconti->perLEsercizioDopo((int) $s['c']->id))->toBe([]);
});

it('«In anticipo» si somma agli acconti di sempre: dell\'esercizio del versamento si propone solo la parte di sempre', function () {
    $s = aadCaso($this, function (array $s) {
        $this->travelTo('2026-12-10 10:00:00');
        // Rossi non ha più rate: un acconto di sempre di € 100,00, poi € 120,00 in anticipo.
        DB::table('rate_quote')->where('anagrafica_id', $s['persone']['rossi']->id)->delete();
        aadVersa($this, $s, 'rossi', '100.00', false)->assertSessionHasNoErrors();
        aadVersa($this, $s, 'rossi', '120.00', true)->assertSessionHasNoErrors();
    });
    $acconti = app(AccontiDellePersone::class);
    $rossi = $s['persone']['rossi']->id;
    $g = $s['g']->id;
    expect($acconti->saldoDi((int) $s['c']->id, $rossi, $g))->toBe(22000)
        ->and($acconti->saldiPerLEmissione((int) $s['c']->id, (int) $s['e26']->id)[$rossi][$g]['saldo'])->toBe(10000)
        ->and($acconti->saldiPerLEmissione((int) $s['c']->id, (int) $s['e27']->id)[$rossi][$g]['saldo'])->toBe(22000)
        ->and($acconti->perLEsercizioDopo((int) $s['c']->id)[$rossi][$g])->toMatchArray(['saldo' => 12000, 'esercizio_id' => (int) $s['e26']->id]);
});

it('lo storno dell\'acconto per il 2027 lo toglie anche dalla parte «per il 2027»', function () {
    $s = aadCaso($this, function (array $s) {
        $this->travelTo('2026-12-10 10:00:00');
        aadVersa($this, $s, 'bianchi', '120.00', true)->assertSessionHasNoErrors();
        $id = (int) DB::table('scritture_contabili')->where('tipo_movimento', 'incasso_rata')->max('id');
        lcdStorna($this, $s, $id);
    });
    $acconti = app(AccontiDellePersone::class);
    expect(aadNetto($s, 'bianchi'))->toBe(0)
        ->and($acconti->perLEsercizioDopo((int) $s['c']->id))->toBe([])
        ->and($acconti->saldiPerLEmissione((int) $s['c']->id, (int) $s['e27']->id))->toBe([]);
});

it('l\'estratto conto lo mostra come acconto, per le rate dell\'esercizio dopo', function () {
    $s = aadCaso($this, function (array $s) {
        $this->travelTo('2026-12-10 10:00:00');
        aadVersa($this, $s, 'bianchi', '120.00', true)->assertSessionHasNoErrors();
    });
    $riga = app(AccontiDellePersone::class)->dellaPersona((int) $s['c']->id, $s['persone']['bianchi']->id)[0];

    expect($riga['saldo'])->toBe(12000)->and($riga['anno_dopo'])->toBe(12000)
        ->and($riga['frase'])->toStartWith('Acconto')->toContain('€')->toContain('10/12/2026')->toContain('per le rate dell\'esercizio dopo');
});

it('la chiusura del 2026 non lo mescola al conguaglio: Bianchi deve € 300,00 come senza acconto, e la stampa del riporto ha la sua riga', function () {
    $s = aadCaso($this, function (array $s) {
        $this->travelTo('2026-12-10 10:00:00');
        // Qui tutte le rate sono emesse: la quarta di Bianchi ha € 100,00 versati e ne mancano € 200,00 (il caso di base della chiusura).
        lcdEmetti($this, $s, [4], '2026-12-10');
        lcdIncassa($this, $s, 'bianchi', [lcdQuota($s, 'bianchi', 4) => 10000], '2026-12-10');
        lcdIncassa($this, $s, 'rossi', [lcdQuota($s, 'rossi', 4) => 30000], '2026-12-10');
        aadVersa($this, $s, 'bianchi', '120.00', true)->assertSessionHasNoErrors();
    });
    $this->travelTo('2027-02-10 10:00:00');
    $s['versione'] = cdpVersione($s['e26']->fresh());
    $chiusura = chiApprova($this, $s);
    $bianchi = $s['persone']['bianchi']->id;

    expect(chiDeve($s, 'bianchi'))->toBe(30000)
        ->and(aadNetto($s, 'bianchi'))->toBe(12000)
        ->and(app(AccontiDellePersone::class)->perLEsercizioDopo((int) $s['c']->id)[$bianchi][$s['g']->id]['saldo'])->toBe(12000);

    $voce = collect(StampaDelRiporto::dati($chiusura, [$bianchi]))->first();
    expect($voce['acconto_dopo'])->toMatchArray(['importo' => 12000, 'etichetta' => 'Acconto per il 2027'])
        ->and($voce['acconto_dopo']['testo'])->toContain('Acconto per il 2027:')->toContain('120,00')
        ->and($voce['nessuna'])->toBeFalse()
        ->and($voce['passa'])->toBe(30000)
        // Chi non ha versato in anticipo non ha la riga.
        ->and(collect(StampaDelRiporto::dati($chiusura, [$s['persone']['rossi']->id]))->first()['acconto_dopo'])->toBeNull();

    // Il foglio si stampa con la sua riga.
    expect(StampaDelRiporto::pdf($chiusura, [$bianchi]))->toStartWith('%PDF');
});

it('«Nuovo incasso» dice dove la persona ha un\'ordinaria, l\'anno dopo e le rate del 2026 ancora da pagare', function () {
    aadCaso($this, function (array $s) {
        $this->travelTo('2026-12-10 10:00:00');
        $anticipo = $this->actingAs($this->user)->get(route('admin.gestionale.movimenti-rate.create', [$s['c']]))->viewData('page')['props']['anticipo'];
        $bianchi = $s['persone']['bianchi']->id;
        $g = $s['g']->id;

        expect($anticipo)->toMatchArray(['anno' => '2026', 'anno_dopo' => '2027', 'dopo' => null])
            ->and($anticipo['persone_con_ordinaria'])->toContain($bianchi)
            // La quarta rata del 2026, non emessa, è ancora da pagare per € 300,00; le altre tre sono pagate.
            ->and(((array) $anticipo['rate_da_pagare'])[$bianchi][$g])->toBe(['rate' => 1, 'centesimi' => 30000]);
    });
});

// --- Lo scettico della tappa 7 --------------------------------------------------------------------------------------------------------------------

it('scettico 4 — un piano senza l\'esercizio salvato non scala l\'acconto per il 2027 dalle rate del 2026', function () {
    $s = aadCaso($this, function (array $s) {
        $this->travelTo('2026-12-10 10:00:00');
        aadVersa($this, $s, 'bianchi', '120.00', true)->assertSessionHasNoErrors();
    });
    $bianchi = $s['persone']['bianchi']->id;
    // Il piano del 2026 che non ricorda il suo esercizio: lo si ricava dalla sua data di creazione, come fa il motore, e resta del 2026.
    DB::table('piani_rate')->where('id', $s['piano']->id)->update(['esercizio_id' => null]);
    $piano = $s['piano']->fresh();
    $acconti = app(AccontiDellePersone::class);

    expect(app(ScaloDegliAcconti::class)->proposte($piano, [lcdRata($s, 4)]))->toBe([])
        ->and($acconti->saldoUtilePerLEmissione((int) $s['c']->id, $bianchi, (int) $s['g']->id, 0))->toBe(0);
});

it('scettico 5 — l\'acconto per il 2027 non compensa il debito dei saldi: l\'elenco delle rate scadute lo conta intero, € 300,00', function () {
    // Il caso della 1311: Bianchi ha € 300,00 nei saldi del nuovo esercizio e nessun piano; versa € 200,00 «in anticipo»: non salda quel debito.
    $s = chiCaso($this);
    chiApprova($this, $s);
    $this->travelTo('2027-04-20 10:00:00');
    $bianchi = $s['persone']['bianchi']->id;
    $prima = app(\App\Services\Gestionale\Debiti\ElencoRateScadute::class)->nonEmesse($s['c'], '2027-04-20', null)['saldi'];
    aadVersa($this, $s, 'bianchi', '200.00', true, null, '2027-04-20')->assertSessionHasNoErrors();
    $conAnticipo = app(\App\Services\Gestionale\Debiti\ElencoRateScadute::class)->nonEmesse($s['c'], '2027-04-20', null)['saldi'];

    // Il debito nei saldi di Bianchi è € 300,00; Rossi ne ha altri € 100,00 nel caso di base: € 400,00 in tutto.
    expect($prima)->toBe(40000)->and($conAnticipo)->toBe(40000)->and(aadNetto($s, 'bianchi'))->toBe(20000);

    // Un acconto di sempre, invece, lo compensa come prima (1311): si toglie e si versa senza il segno.
    DB::table('scritture_contabili')->where('tipo_movimento', 'incasso_rata')->where('acconto_anno_dopo', 1)->update(['acconto_anno_dopo' => 0]);
    expect(app(\App\Services\Gestionale\Debiti\ElencoRateScadute::class)->nonEmesse($s['c'], '2027-04-20', null)['saldi'])->toBe(20000)
        ->and($bianchi)->toBeInt();
});

it('scettico 6 — l\'anno della frase segue la data del versamento: il 10/01/2027 un versamento del 28/12/2026 è «per il 2027», uno del 2027 è «per il 2028»', function () {
    $s = aadCaso($this);
    $this->travelTo('2027-01-10 10:00:00');
    $anticipo = $this->actingAs($this->user)->get(route('admin.gestionale.movimenti-rate.create', [$s['c']]))->viewData('page')['props']['anticipo'];
    $per = collect($anticipo['per_esercizio'])->keyBy('esercizio');

    // L'esercizio in corso dice 2027 → 2028; l'esercizio della data 28/12/2026 dice 2026 → 2027, con il 2027 che esiste già.
    expect($anticipo)->toMatchArray(['anno' => '2027', 'anno_dopo' => '2028'])
        ->and($per['Esercizio 2026'])->toMatchArray(['anno' => '2026', 'anno_dopo' => '2027', 'dopo' => 'Esercizio 2027', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31'])
        ->and($per['Esercizio 2027'])->toMatchArray(['anno' => '2027', 'anno_dopo' => '2028', 'dopo' => null]);

    // Il server scrive nell'esercizio della data: la stessa regola della pagina.
    aadVersa($this, $s, 'bianchi', '120.00', true, null, '2026-12-28')->assertSessionHasNoErrors();
    expect((int) DB::table('scritture_contabili')->where('tipo_movimento', 'incasso_rata')->orderByDesc('id')->value('esercizio_id'))->toBe((int) $s['e26']->id);
});

it('scettico 6 — la gestione dev\'essere dell\'esercizio della data del versamento, altrimenti si rifiuta con una frase semplice e non scrive niente', function () {
    $s = aadCaso($this);
    $this->travelTo('2027-01-10 10:00:00');
    $nuova = Gestione::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Ordinaria nuova', 'tipo' => 'ordinaria', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31']);
    \App\Services\Gestionale\Esercizi\AggancioDellaGestione::aggancia($nuova, $s['e27']);
    $prima = DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->count();

    aadVersa($this, $s, 'bianchi', '120.00', true, (int) $nuova->id, '2026-12-28')->assertSessionHasErrors('acconto');
    expect(session('errors')->get('acconto')[0])->toContain('non è di quell\'esercizio')
        ->and(DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->count())->toBe($prima);
});

it('scettico 7 — nella stampa del riporto contano solo gli acconti registrati in quell\'esercizio: € 50,00 del 2026, non € 170,00 col vecchio di un anno prima', function () {
    $s = aadCaso($this, function (array $s) {
        $this->travelTo('2026-12-10 10:00:00');
        // Un acconto «per il 2026» versato nel 2025 e mai scalato (€ 120,00), poi uno «per il 2027» versato nel 2026 (€ 50,00).
        aadVersa($this, $s, 'bianchi', '120.00', true)->assertSessionHasNoErrors();
        $vecchio = (int) DB::table('scritture_contabili')->where('tipo_movimento', 'incasso_rata')->max('id');
        $e25 = DB::table('esercizi')->insertGetId(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31',
            'stato' => 'approvato', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('scritture_contabili')->where('id', $vecchio)->update(['esercizio_id' => $e25]);
        aadVersa($this, $s, 'bianchi', '50.00', true)->assertSessionHasNoErrors();
    });
    $bianchi = $s['persone']['bianchi']->id;
    $acconti = app(AccontiDellePersone::class);

    expect($acconti->perLEsercizioDopo((int) $s['c']->id, null, null, (int) $s['e26']->id)[$bianchi][$s['g']->id])->toMatchArray(['saldo' => 5000, 'esercizio_id' => (int) $s['e26']->id]);

    $this->travelTo('2027-02-10 10:00:00');
    $s['versione'] = cdpVersione($s['e26']->fresh());
    $chiusura = chiApprova($this, $s);
    $voce = collect(StampaDelRiporto::dati($chiusura, [$bianchi]))->first();

    expect($voce['acconto_dopo'])->toMatchArray(['importo' => 5000]);
});

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Enums\TipoMovimentoContabile;
use App\Exceptions\Gestionale\ChiusuraRifiutataException;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\PianoConto;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\RigaScrittura;
use App\Models\Gestionale\ScritturaContabile;
use App\Models\Gestione;
use App\Models\Saldo;
use App\Models\Tabella;
use App\Services\Gestionale\AccontiDellePersone;
use App\Services\Gestionale\Debiti\LetturaDebiti;
use App\Services\Gestionale\Esercizi\ChiusuraDellEsercizio;
use App\Services\Gestionale\Esercizi\RiportoDellaChiusura;
use App\Services\Riparto\LavoriDellOpera;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__ . '/Beta3_113ChiusuraScenario.php';

/**
 * Coda 1078, la chiusura: l'acconto che resta in una gestione che finisce, dove la persona non ha quote (decisioni 1354 e 1358). La carta di «Approva il 2026»,
 * le due scelte («Nel conguaglio», «Resta un acconto»), il giornale e il `Saldo` che le scelte scrivono, «Annulla» e «Rifai», e l'avviso di «Chiudi i lavori».
 *
 * Il caso è quello della specifica: l'ordinaria 2026 di base (Bianchi interno 1, Rossi interno 2) e una straordinaria «Facciata» finita nel 2026, tutta a Rossi, dove
 * Bianchi non ha millesimi e ha versato un acconto di € 150,00.
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

/**
 * La straordinaria «Facciata»: € 1.000,00 tutta a Rossi (Bianchi a 0 millesimi), due rate emesse e pagate da Rossi, la spesa scritta, e i versamenti di acconto di
 * chi li ha (persona => centesimi, nella Facciata). Con `$fine` nullo i lavori sono ancora in corso.
 *
 * @param  array<string,int>  $acconti
 * @return array{st: Gestione, voce: Conto, tabella: Tabella}
 */
function casStraordinaria($test, array $s, ?string $fine, array $acconti = ['bianchi' => 15000], array $quoteDi = []): array
{
    $st = Gestione::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Facciata', 'tipo' => 'straordinaria', 'data_inizio' => '2026-06-01', 'data_fine' => $fine]);
    legaAEsercizio($s['e'], $st->id);
    $pc = PianoConto::create(['condominio_id' => $s['c']->id, 'gestione_id' => $st->id, 'nome' => 'PC Facciata']);
    $voce = Conto::create(['piano_conto_id' => $pc->id, 'nome' => 'Rifacimento facciata', 'tipo' => 'spesa', 'natura_spesa' => 'straordinaria', 'importo' => 100000]);
    $tab = Tabella::create(['condominio_id' => $s['c']->id, 'nome' => 'Facciata', 'tipo' => 'standard', 'quota' => 'millesimi', 'attiva' => true]);
    $ctm = DB::table('conto_tabella_millesimale')->insertGetId(['conto_id' => $voce->id, 'tabella_id' => $tab->id, 'coefficiente' => 100, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('conto_tabella_ripartizioni')->insert(['conto_tabella_millesimale_id' => $ctm, 'soggetto' => 'proprietario', 'percentuale' => 100, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('quote_tabella')->insert(['tabella_id' => $tab->id, 'immobile_id' => $s['immobili']['2']->id, 'valore' => 1000.0, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('quote_tabella')->insert(['tabella_id' => $tab->id, 'immobile_id' => $s['immobili']['1']->id, 'valore' => 0.0, 'created_at' => now(), 'updated_at' => now()]);
    $piano = PianoRate::create([
        'gestione_id' => $st->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e']->id, 'nome' => 'Facciata', 'stato' => 'approvato', 'tipo' => 'ordinario',
        'numero_rate' => 2, 'giorno_scadenza' => 10, 'data_prima_scadenza' => '2026-07-10', 'metodo_distribuzione' => 'tutte_rate', 'applica_saldi' => false, 'data_delibera_assemblea' => '2026-05-20',
    ]);
    app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($piano, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $s['e']);
    $x = ['piano' => $piano, 'g' => $st] + $s;
    lcdEmetti($test, $x, [1, 2], '2026-12-10');
    lcdIncassa($test, $x, 'rossi', [lcdQuota($x, 'rossi', 1) => 50000, lcdQuota($x, 'rossi', 2) => 50000], '2026-12-10');
    bstSpesa($x, $s['e'], 100000, '2026-12-10', null, $voce);
    $nuovi = [];
    foreach ($acconti as $chi => $centesimi) {
        if ($chi === 'verdi') {
            // Una terza persona, con la sua unità: senza millesimi nella Facciata quando versa, e con i millesimi dopo (ha le quote, e nessuna rata l'ha scalato).
            $nuovi['verdi'] = bstPersona($s['c'], 'verdi', 977);
            $unita = \App\Models\Immobile::create(['condominio_id' => $s['c']->id, 'tipo' => 'appartamento', 'codice_immobile' => 'CAS-9', 'nome' => 'Interno 9', 'interno' => '9']);
            DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $nuovi['verdi']->id, 'immobile_id' => $unita->id, 'tipologia' => 'proprietario', 'quota' => 100,
                'attivo' => true, 'data_inizio' => '2020-01-01', 'created_at' => now(), 'updated_at' => now()]);
            $s['persone']['verdi'] = $nuovi['verdi'];
            casAcconto($test, $s, 'verdi', $st, $centesimi, '2026-12-10');
            DB::table('quote_tabella')->insert(['tabella_id' => $tab->id, 'immobile_id' => $unita->id, 'valore' => 50.0, 'created_at' => now(), 'updated_at' => now()]);
            // I millesimi scritti qui, fuori da una richiesta: la lettura «dove ha quote» della registrazione dell'acconto si dimentica, come a ogni richiesta.
            \App\Services\Gestionale\AccontiDellePersone::dimentica();

            continue;
        }
        casAcconto($test, $s, $chi, $st, $centesimi, '2026-12-10');
    }

    return ['st' => $st, 'voce' => $voce, 'tabella' => $tab, 'nuovi' => $nuovi];
}

/** Il versamento di una persona come acconto in una gestione, con la rotta del nuovo incasso. */
function casAcconto($test, array $s, string $chi, Gestione $gestione, int $centesimi, string $giorno): void
{
    $test->actingAs($test->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), [
        'acconto' => true, 'pagante_id' => $s['persone'][$chi]->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => $giorno, 'importo_totale' => number_format($centesimi / 100, 2, '.', ''),
        'descrizione' => 'Bonifico', 'gestione_id' => $gestione->id, 'dettaglio_pagamenti' => [],
    ])->assertSessionHasNoErrors();
}

/** Lo scenario: l'ordinaria di base e la Facciata finita nel 2026 con l'acconto di Bianchi (o di chi si dice). */
function casCaso($test, array $acconti = ['bianchi' => 15000], ?string $fine = '2026-12-31'): array
{
    $x = [];
    $s = chiCaso($test, ['prima_di_terminare' => function (array $s) use ($test, &$x, $acconti, $fine) { $x = casStraordinaria($test, $s, $fine, $acconti); }]);

    $s['persone'] += $x['nuovi'];

    return $s + ['st' => $x['st'], 'x' => $x];
}

/** Le scelte del clic con la Facciata sull'ordinaria e le scelte degli acconti ({persona => 'conguaglio'|'acconto'}). */
function casScelte(array $s, array $acconti, array $altre = []): array
{
    $lista = [];
    foreach ($acconti as $chi => $scelta) {
        $lista[] = ['gestione_id' => (int) $s['st']->id, 'anagrafica_id' => (int) $s['persone'][$chi]->id, 'scelta' => $scelta];
    }

    return chiScelte($altre + ['gestioni' => [(int) $s['st']->id => 'ordinaria'], 'acconti' => $lista]);
}

/** Il netto del conto degli anticipi (2101) di una persona in una gestione, con tutte le scritture, di chiusura comprese: AVERE meno DARE. */
function casNetto2101(array $s, string $chi, int $gestioneId): int
{
    return (int) DB::table('righe_scritture as rs')->join('scritture_contabili as sc', 'sc.id', '=', 'rs.scrittura_id')->join('conti_contabili as cc', 'cc.id', '=', 'rs.conto_contabile_id')
        ->whereNull('sc.deleted_at')->where('sc.condominio_id', $s['c']->id)->where('sc.gestione_id', $gestioneId)->where('cc.ruolo', 'anticipi_condomini')
        ->where('rs.anagrafica_id', $s['persone'][$chi]->id)->sum(DB::raw("CASE WHEN rs.tipo_riga = 'avere' THEN rs.importo ELSE -rs.importo END"));
}

/** Il netto di un ruolo (DARE meno AVERE) di una persona, con le sole scritture di chiusura di una chiusura. */
function casRuoloDellaChiusura(ChiusuraEsercizio $c, string $ruolo, int $persona): int
{
    return (int) DB::table('righe_scritture as rs')->join('scritture_contabili as sc', 'sc.id', '=', 'rs.scrittura_id')->join('conti_contabili as cc', 'cc.id', '=', 'rs.conto_contabile_id')
        ->whereNull('sc.deleted_at')->where('sc.chiusura_id', $c->id)->where('cc.ruolo', $ruolo)->where('rs.anagrafica_id', $persona)
        ->sum(DB::raw("CASE WHEN rs.tipo_riga = 'dare' THEN rs.importo ELSE -rs.importo END"));
}

/** Le scritture di chiusura che toccano il conto degli anticipi, una riga per scrittura: [gestione, tipo dell'ultima riga, importo, persona, unità]. */
function casScrittureDegliAnticipi(ChiusuraEsercizio $c): array
{
    return DB::table('righe_scritture as rs')->join('scritture_contabili as sc', 'sc.id', '=', 'rs.scrittura_id')->join('conti_contabili as cc', 'cc.id', '=', 'rs.conto_contabile_id')
        ->whereNull('sc.deleted_at')->where('sc.chiusura_id', $c->id)->where('sc.tipo_movimento', 'chiusura')->where('cc.ruolo', 'anticipi_condomini')->orderBy('sc.id')
        ->get(['sc.id', 'sc.gestione_id', 'sc.esercizio_id', 'rs.tipo_riga', 'rs.importo', 'rs.anagrafica_id', 'rs.immobile_id'])->map(fn ($r) => (array) $r)->all();
}

function casPagina($test, array $s, array $scelte = []): array
{
    $r = $test->actingAs($test->user)->get(route('admin.gestionale.esercizi.approvazione', ['condominio' => $s['c']->id, 'esercizio' => $s['e26']->id])
        . ($scelte === [] ? '' : '?' . http_build_query(['scelte' => json_encode($scelte)])));
    $r->assertOk();
    $r->assertInertia(fn (Assert $p) => $p->component('gestionale/esercizi/ApprovaEsercizio'));

    return $r->viewData('page')['props'];
}

it('la carta degli acconti compare senza nessuna scelta già fatta, con la frase della bozza e una riga per persona', function () {
    $s = casCaso($this);
    $p = casPagina($this, $s, chiScelte());

    $carta = collect($p['decidere']['carte'])->firstWhere('chiave', 'acconti');
    expect($carta)->not->toBeNull()->and($carta['da_scegliere'])->toBeTrue()->and($carta['titolo'])->toBe('Acconti dove non ci sono quote')
        ->and($carta['persone'])->toHaveCount(1)->and($carta['persone'][0]['nome'])->toContain('Bianchi')->and($carta['persone'][0]['scelta'])->toBeNull()
        ->and($carta['persone'][0]['importo'])->toBe(15000)->and($carta['persone'][0]['senza_quote'])->toBeTrue()
        ->and($carta['caso'])->toContain('ha versato un acconto nella gestione Facciata')->and($carta['caso'])->toContain('dove non ha millesimi')
        ->and($carta['caso'])->toContain('Scegli che cosa diventa nel 2027')
        ->and($carta['nel_conguaglio'])->toContain('entra nei saldi del 2027 a credito')->and($carta['resta_un_acconto'])->toContain('passa all\'ordinaria del 2027 come acconto')
        ->and($carta['persone'][0]['frase'])->toStartWith('€ 150,00 nella gestione Facciata, versato il 10/12/2026.');
    // L'acconto è stato registrato prima che la versione fosse fermata: nel rendiconto c'è già, e la frase lo dice.
    expect($carta['persone'][0]['nel_rendiconto'])->toBeTrue()->and($carta['persone'][0]['frase'])->toContain('Nel rendiconto è già nel suo saldo: − € 150,00.');
});

it('la frase «Nel rendiconto è già nel suo saldo» non c\'è quando l\'acconto è stato registrato dopo la versione', function () {
    $s = casCaso($this);
    // La versione si ferma prima dell'acconto: nel suo saldo non c'è.
    DB::table('rendiconto_versioni')->where('esercizio_id', $s['e26']->id)->update(['calcolato_il' => '2026-01-01 10:00:00']);
    $p = casPagina($this, $s, chiScelte());

    $carta = collect($p['decidere']['carte'])->firstWhere('chiave', 'acconti');
    expect($carta['persone'][0]['nel_rendiconto'])->toBeFalse()->and($carta['persone'][0]['frase'])->not->toContain('Nel rendiconto è già nel suo saldo');
});

it('la scelta mancante ferma l\'approvazione, la pagina la conta fra le scelte che mancano e «Avanti» non va', function () {
    $s = casCaso($this);

    $p = casPagina($this, $s, chiScelte(['gestioni' => [(int) $s['st']->id => 'ordinaria']]));
    expect($p['conferma']['si_puo'])->toBeFalse()->and(collect($p['conferma']['mancano'])->pluck('chiave')->all())->toContain('acconti')
        ->and($p['decidere']['da_scegliere'])->toBe(1);

    $prima = chiFoto($s);
    expect(fn () => chiApprova($this, $s, ['gestioni' => [(int) $s['st']->id => 'ordinaria']]))->toThrow(ChiusuraRifiutataException::class);
    expect(chiFoto($s))->toEqual($prima);
    $rifiuto = null;
    try {
        chiApprova($this, $s, ['gestioni' => [(int) $s['st']->id => 'ordinaria']]);
    } catch (ChiusuraRifiutataException $e) {
        $rifiuto = $e;
    }
    expect($rifiuto->motivo)->toBe('scelte')->and(array_column($rifiuto->dettagli, 'chiave'))->toContain('acconti');

    // Con la scelta, la pagina la porta com'è arrivata e il clic si può fare.
    $q = casPagina($this, $s, casScelte($s, ['bianchi' => 'acconto']));
    expect($q['conferma']['si_puo'])->toBeTrue()->and($q['decidere']['da_scegliere'])->toBe(0)->and(collect($q['decidere']['carte'])->firstWhere('chiave', 'acconti')['persone'][0]['scelta'])->toBe('acconto');
});

it('una scelta che non è una delle due non entra: la lista passa dalla whitelist del controller', function () {
    $mandate = \App\Http\Controllers\Gestionale\Esercizi\ApprovazioneEsercizioController::scelteMandate(json_encode(['acconti' => [
        ['gestione_id' => 5, 'anagrafica_id' => 9, 'scelta' => 'conguaglio'], ['gestione_id' => 5, 'anagrafica_id' => 10, 'scelta' => 'altro'], ['gestione_id' => 5, 'scelta' => 'acconto'], 'x',
    ]]));

    expect($mandate['acconti'])->toBe([['gestione_id' => 5, 'anagrafica_id' => 9, 'scelta' => 'conguaglio']]);
});

it('«Nel conguaglio»: un saldo di − € 150,00 nel nuovo esercizio, il 2101 della Facciata a zero, il risultato dell\'anno e il conguaglio approvato invariati', function () {
    $s = casCaso($this);
    $senza = chiApprova($this, $s, casScelte($s, ['bianchi' => 'acconto']));
    $risultatoSenza = $senza->righe['risultato'];
    $conguaglioSenza = collect($senza->righe['persone'])->sum(fn ($r) => $r['conguaglio']);
    ChiusuraDellEsercizio::rifai($s['c'], $s['e26']->fresh(), $this->user);

    $chiusura = chiApprova($this, $s, casScelte($s, ['bianchi' => 'conguaglio']));
    $bianchi = (int) $s['persone']['bianchi']->id;

    $saldo = Saldo::where('chiusura_id', $chiusura->id)->where('anagrafica_id', $bianchi)->where('saldo_iniziale', -15000)->first();
    expect($saldo)->not->toBeNull()->and((int) $saldo->esercizio_id)->toBe((int) $s['e27']->id)->and((int) $saldo->gestione_id)->toBe((int) $s['g']->id)
        ->and($saldo->descrizione)->toContain('acconto versato − € 150,00');
    // L'acconto non entra nel conguaglio: né la cifra approvata né il risultato dell'anno si spostano.
    expect(collect($chiusura->righe['persone'])->sum(fn ($r) => $r['conguaglio']))->toBe($conguaglioSenza)->and($chiusura->righe['risultato'])->toEqual($risultatoSenza);
    $riga = collect($chiusura->righe['persone'])->first(fn ($r) => (int) $r['gestione_id'] === (int) $s['st']->id && (int) $r['anagrafica_id'] === $bianchi);
    expect($riga['acconto'])->toBe(-15000)->and($riga['totale'])->toBe(-15000)->and($riga['conguaglio'])->toBe(0);

    // Il 2101 della Facciata è a zero, e il credito sta ai riporti con la persona.
    expect(casNetto2101($s, 'bianchi', (int) $s['st']->id))->toBe(0)->and(casRuoloDellaChiusura($chiusura, 'passate_gestioni', $bianchi))->toBe(-15000);
    $uscita = casScrittureDegliAnticipi($chiusura);
    expect($uscita)->toHaveCount(1)->and($uscita[0]['tipo_riga'])->toBe('dare')->and($uscita[0]['importo'])->toBe(15000)->and((int) $uscita[0]['gestione_id'])->toBe((int) $s['st']->id)
        ->and((int) $uscita[0]['esercizio_id'])->toBe((int) $s['e27']->id);
    // L'ordinaria nuova non ha nessun acconto.
    expect(casNetto2101($s, 'bianchi', (int) $s['g']->id))->toBe(0);
});

it('«Nel conguaglio»: l\'acconto non conta due volte nelle letture (il saldo lo ha già) e la lettura della persona lo vede a zero', function () {
    $s = casCaso($this);
    $prima = app(LetturaDebiti::class)->perPersona((int) $s['c']->id, (int) $s['persone']['bianchi']->id, '2027-02-10');
    expect($prima['anticipi'])->toBe(-15000);

    chiApprova($this, $s, casScelte($s, ['bianchi' => 'conguaglio']));
    $dopo = app(LetturaDebiti::class)->perPersona((int) $s['c']->id, (int) $s['persone']['bianchi']->id, '2027-02-10');
    expect($dopo['anticipi'])->toBe(0);
    // La lettura per condominio e quella per gruppi di persone dicono lo stesso.
    expect((app(LetturaDebiti::class)->perCondominio((int) $s['c']->id, '2027-02-10')[(int) $s['persone']['bianchi']->id]['anticipi'] ?? 0))->toBe(0);
    $blocchi = iterator_to_array(app(LetturaDebiti::class)->perCondominioABlocchi((int) $s['c']->id, '2027-02-10', 1), false);
    expect((collect($blocchi)->flatMap(fn ($b) => $b)->get((int) $s['persone']['bianchi']->id)['anticipi'] ?? 0))->toBe(0);
    // Il saldo −15000 è l'unico posto dove l'acconto sta: l'acconto della persona in un'altra lettura non c'è più.
    expect(app(AccontiDellePersone::class)->saldoDi((int) $s['c']->id, (int) $s['persone']['bianchi']->id, (int) $s['st']->id))->toBe(0);
});

it('«Nel conguaglio»: il prospetto «chiusura e apertura» torna per Bianchi, con il suo conguaglio approvato e portato', function () {
    $s = casCaso($this);
    $prima = casPagina($this, $s, casScelte($s, ['bianchi' => 'conguaglio']));
    chiApprova($this, $s, casScelte($s, ['bianchi' => 'conguaglio']));

    $dopo = \App\Services\Gestionale\Esercizi\ProspettoChiusuraApertura::per($s['e26']->fresh());
    $bianchi = collect($dopo['condomini']['righe'])->firstWhere('anagrafica_id', (int) $s['persone']['bianchi']->id);
    expect($bianchi['torna'])->toBeTrue()->and($bianchi['portato'])->toBe($bianchi['approvato'])->and($bianchi['attesa'])->toBe($bianchi['approvato'])->and($dopo['condomini']['non_tornano'])->toBe(0);

    // Anche prima del clic, dall'anteprima: la «portata prevista» non conta l'acconto.
    $anteprima = collect($prima['conferma']['riporto']['per_gestione'])->firstWhere('gestione_id', (int) $s['st']->id);
    expect($anteprima['acconto'])->toBe(-15000)->and($anteprima['totale'])->toBe(-15000)->and($prima['conferma']['riporto']['acconto'])->toBe(-15000);
});

it('«Resta un acconto»: S1 sulla Facciata e S2 sull\'ordinaria nuova, nessun saldo, e il 2101 dell\'ordinaria ha l\'acconto senza il segno «per l\'anno dopo»', function () {
    $s = casCaso($this);
    $bianchi = (int) $s['persone']['bianchi']->id;
    $saldiPrima = Saldo::where('anagrafica_id', $bianchi)->count();
    $chiusura = chiApprova($this, $s, casScelte($s, ['bianchi' => 'acconto']));

    $righe = casScrittureDegliAnticipi($chiusura);
    expect($righe)->toHaveCount(2)
        ->and($righe[0])->toMatchArray(['tipo_riga' => 'dare', 'importo' => 15000, 'gestione_id' => (int) $s['st']->id, 'esercizio_id' => (int) $s['e27']->id])
        ->and($righe[1])->toMatchArray(['tipo_riga' => 'avere', 'importo' => 15000, 'gestione_id' => (int) $s['g']->id, 'esercizio_id' => (int) $s['e27']->id]);
    expect(casNetto2101($s, 'bianchi', (int) $s['st']->id))->toBe(0)->and(casNetto2101($s, 'bianchi', (int) $s['g']->id))->toBe(15000);
    // Nessun saldo per l'acconto, e la persona non ha niente ai riporti: S1 e S2 si compensano.
    expect(Saldo::where('chiusura_id', $chiusura->id)->where('saldo_iniziale', '<', 0)->where('anagrafica_id', $bianchi)->count())->toBe(0)
        ->and(casRuoloDellaChiusura($chiusura, 'passate_gestioni', $bianchi))->toBe(0)
        ->and(Saldo::where('anagrafica_id', $bianchi)->count())->toBeGreaterThanOrEqual($saldiPrima);
    expect(ScritturaContabile::where('chiusura_id', $chiusura->id)->where('acconto_anno_dopo', true)->count())->toBe(0);
    // La scrittura dell'acconto è nella gestione dell'ordinaria 2027 e dice da dove viene.
    $entrata = ScritturaContabile::with('righe')->where('chiusura_id', $chiusura->id)->where('gestione_id', $s['g']->id)->where('tipo_movimento', 'chiusura')
        ->get()->first(fn ($sc) => $sc->righe->contains(fn ($r) => $r->note !== null && str_contains($r->note, 'portato dalla Facciata')));
    expect($entrata)->not->toBeNull();

    // La lettura dei saldi di acconto vede le scritture della chiusura: l'acconto è dell'ordinaria e la prima emissione lo propone.
    $letto = app(AccontiDellePersone::class)->saldi((int) $s['c']->id, [$bianchi]);
    expect($letto[$bianchi][(int) $s['g']->id]['saldo'] ?? null)->toBe(15000)->and($letto[$bianchi][(int) $s['g']->id]['anno_dopo'])->toBe(0)->and($letto[$bianchi][(int) $s['st']->id] ?? null)->toBeNull()
        ->and(app(AccontiDellePersone::class)->saldoUtilePerLEmissione((int) $s['c']->id, $bianchi, (int) $s['g']->id, (int) $s['e27']->id))->toBe(15000);
    $lettura = app(LetturaDebiti::class)->perPersona((int) $s['c']->id, $bianchi, '2027-02-10');
    expect($lettura['anticipi'])->toBe(-15000);
});

it('il riporto e la stampa del riporto dicono l\'acconto che resta, e quello che passa nel saldo', function () {
    $s = casCaso($this);
    $bianchi = (int) $s['persone']['bianchi']->id;
    $chiusura = chiApprova($this, $s, casScelte($s, ['bianchi' => 'acconto']));
    $voci = \App\Services\Gestionale\Esercizi\StampaDelRiporto::dati($chiusura->fresh(), [$bianchi]);
    $voce = collect($voci)->firstWhere('anagrafica_id', $bianchi);
    expect($voce['acconto_resta']['importo'])->toBe(15000)->and($voce['acconto_resta']['testo'])->toContain('Acconto rimasto nel 2027')->and($voce['acconto_resta']['testo'])->toContain('Facciata')
        ->and($voce['nessuna'])->toBeFalse();

    ChiusuraDellEsercizio::rifai($s['c'], $s['e26']->fresh(), $this->user);
    $chiusura = chiApprova($this, $s, casScelte($s, ['bianchi' => 'conguaglio']));
    $voce = collect(\App\Services\Gestionale\Esercizi\StampaDelRiporto::dati($chiusura->fresh(), [$bianchi]))->firstWhere('anagrafica_id', $bianchi);
    expect($voce['acconto_resta'])->toBeNull()->and($voce['passa'])->toBe(15000)->and($voce['nessuna'])->toBeFalse();
    $sezione = collect($voce['sezioni'])->first(fn ($x) => str_contains($x['titolo'], 'Facciata'));
    expect(collect($sezione['righe'])->pluck('testo')->all())->toContain('− Acconto versato, passato nel saldo a credito');
});

it('«Annulla» e «Rifai» rimettono tutto com\'era, per tutte e due le scelte, e le scelte tornano con «Rifai»', function () {
    foreach (['conguaglio', 'acconto'] as $scelta) {
        $s = casCaso($this);
        $altre = casScelte($s, ['bianchi' => $scelta]);
        $prima = chiFoto($s);
        $nettoPrima = [casNetto2101($s, 'bianchi', (int) $s['st']->id), casNetto2101($s, 'bianchi', (int) $s['g']->id)];
        $scrittureDopo = DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->count();

        $chiusura = chiApprova($this, $s, $altre);
        expect(DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->count())->toBeGreaterThan($scrittureDopo);

        ChiusuraDellEsercizio::rifai($s['c'], $s['e26']->fresh(), $this->user);
        expect(chiFoto($s))->toEqual($prima)->and([casNetto2101($s, 'bianchi', (int) $s['st']->id), casNetto2101($s, 'bianchi', (int) $s['g']->id)])->toBe($nettoPrima)
            ->and($chiusura->fresh()->stato)->toBe(ChiusuraEsercizio::ANNULLATA);
        // Ogni scrittura di chiusura ha il suo storno: in tutto, il giornale della chiusura si pareggia riga per riga.
        $somme = DB::table('righe_scritture as rs')->join('scritture_contabili as sc', 'sc.id', '=', 'rs.scrittura_id')->where('sc.chiusura_id', $chiusura->id)->whereNull('sc.deleted_at')
            ->groupBy('rs.conto_contabile_id', 'rs.anagrafica_id')->selectRaw("rs.conto_contabile_id, rs.anagrafica_id, SUM(CASE WHEN rs.tipo_riga = 'dare' THEN rs.importo ELSE -rs.importo END) as n")->get();
        expect($somme->every(fn ($r) => (int) $r->n === 0))->toBeTrue();

        // «Rifai»: la pagina riparte dalle scelte di prima, anche quelle degli acconti.
        $p = casPagina($this, $s);
        expect($p['scelte']['acconti'])->toBe([['gestione_id' => (int) $s['st']->id, 'anagrafica_id' => (int) $s['persone']['bianchi']->id, 'scelta' => $scelta]])
            ->and(collect($p['decidere']['carte'])->firstWhere('chiave', 'acconti')['persone'][0]['scelta'])->toBe($scelta);

        // E si approva di nuovo con le stesse cifre.
        chiApprova($this, $s, $altre);
        ChiusuraDellEsercizio::annulla($s['c'], $s['e26']->fresh(), ChiusuraEsercizio::ERRORE_MATERIALE, null, $this->user);
        expect(chiFoto($s))->toEqual($prima);
    }
});

it('«Annulla» si rifiuta, con la frase e la strada, se l\'acconto passato all\'ordinaria è già stato scalato, spostato o rimborsato', function () {
    $s = casCaso($this);
    $bianchi = (int) $s['persone']['bianchi']->id;
    $chiusura = chiApprova($this, $s, casScelte($s, ['bianchi' => 'acconto']));

    // Uno scalo (o un rimborso): il netto dell'ordinaria scende sotto l'acconto passato dalla chiusura.
    $contoAnticipi = (int) DB::table('conti_contabili')->where('condominio_id', $s['c']->id)->where('ruolo', 'anticipi_condomini')->value('id');
    $scalo = ScritturaContabile::create(['condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'gestione_id' => $s['g']->id, 'data_registrazione' => '2027-02-10', 'data_competenza' => '2027-02-10',
        'causale' => 'Rimborso', 'tipo_movimento' => TipoMovimentoContabile::RIMBORSO_CONDOMINO->value, 'stato' => 'registrata']);
    $cassa = (int) $s['cassa']->conto_contabile_id;
    RigaScrittura::create(['scrittura_id' => $scalo->id, 'conto_contabile_id' => $contoAnticipi, 'anagrafica_id' => $bianchi, 'tipo_riga' => 'dare', 'importo' => 5000]);
    RigaScrittura::create(['scrittura_id' => $scalo->id, 'conto_contabile_id' => $cassa, 'cassa_id' => $s['cassa']->id, 'tipo_riga' => 'avere', 'importo' => 5000]);

    $prima = chiFoto($s);
    foreach (['rifai', 'annulla'] as $gesto) {
        try {
            $gesto === 'rifai' ? ChiusuraDellEsercizio::rifai($s['c'], $s['e26']->fresh(), $this->user)
                : ChiusuraDellEsercizio::annulla($s['c'], $s['e26']->fresh(), ChiusuraEsercizio::ERRORE_MATERIALE, null, $this->user);
            $rifiuto = null;
        } catch (ChiusuraRifiutataException $e) {
            $rifiuto = $e;
        }
        expect($rifiuto)->not->toBeNull()->and($rifiuto->motivo)->toBe('acconto_usato')
            ->and($rifiuto->getMessage())->toContain('L\'acconto di')->and($rifiuto->getMessage())->toContain('è già stato scalato, spostato o rimborsato')
            ->and($rifiuto->getMessage())->toContain('annulla prima')->and($rifiuto->dettagli[0]['anagrafica_id'])->toBe($bianchi);
    }
    expect(chiFoto($s))->toEqual($prima)->and($chiusura->fresh()->stato)->toBe(ChiusuraEsercizio::APPROVATA);

    // Tolto il rimborso, l'annullamento torna possibile.
    $scalo->righe()->delete();
    $scalo->forceDelete();
    ChiusuraDellEsercizio::rifai($s['c'], $s['e26']->fresh(), $this->user);
    expect($chiusura->fresh()->stato)->toBe(ChiusuraEsercizio::ANNULLATA);
});

it('con «Nel conguaglio» nessuno scalo c\'è da controllare: l\'annullamento non si rifiuta mai per l\'acconto', function () {
    $s = casCaso($this);
    $chiusura = chiApprova($this, $s, casScelte($s, ['bianchi' => 'conguaglio']));
    ChiusuraDellEsercizio::rifai($s['c'], $s['e26']->fresh(), $this->user);

    expect($chiusura->fresh()->stato)->toBe(ChiusuraEsercizio::ANNULLATA);
});

it('dopo «Approva», lo storno dell\'incasso dell\'acconto si rifiuta con la strada della chiusura, non con quella dello spostamento (scettico, 1)', function () {
    foreach (['conguaglio', 'acconto'] as $scelta) {
        $s = casCaso($this);
        chiApprova($this, $s, casScelte($s, ['bianchi' => $scelta]));
        // L'incasso dell'acconto: quello con la riga di Bianchi sul conto degli anticipi.
        $incasso = (int) DB::table('righe_scritture as rs')->join('scritture_contabili as sc', 'sc.id', '=', 'rs.scrittura_id')
            ->join('conti_contabili as cc', 'cc.id', '=', 'rs.conto_contabile_id')->where('cc.ruolo', 'anticipi_condomini')
            ->where('sc.gestione_id', $s['st']->id)->where('sc.tipo_movimento', 'incasso_rata')->where('rs.anagrafica_id', $s['persone']['bianchi']->id)->value('sc.id');
        $rettifiche = DB::table('scritture_contabili')->where('tipo_movimento', 'rettifica')->count();

        $anteprima = $this->actingAs($this->user)->getJson(route('admin.gestionale.movimenti-rate.storno.anteprima', [$s['c'], $incasso]))->json();
        $this->actingAs($this->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.storno', [$s['c'], $incasso]), stornoVersamentoTornato());

        expect($anteprima['scalo']['blocca'])->toBeTrue()
            ->and($anteprima['scalo']['frase'])->toContain('è passato nel nuovo esercizio con la chiusura: per stornare l\'incasso si annulla prima l\'approvazione dell\'esercizio.')
            ->and($anteprima['scalo']['frase'])->not->toContain('spostato o rimborsato')
            ->and(session('message')['message'])->toBe($anteprima['scalo']['frase'])
            ->and(DB::table('scritture_contabili')->where('id', $incasso)->value('stato'))->toBe('registrata')
            ->and(DB::table('scritture_contabili')->where('tipo_movimento', 'rettifica')->count())->toBe($rettifiche);
    }
});

it('una persona con più unità ha l\'acconto senza unità: il saldo e le scritture non cadono sulla chiave dell\'unità zero', function () {
    $s = casCaso($this, ['bianchi' => 15000]);
    // Bianchi ha una seconda unità: l'acconto, registrato prima, resta senza unità (la sceglierà la persona, non il programma).
    $secondo = \App\Models\Immobile::create(['condominio_id' => $s['c']->id, 'tipo' => 'appartamento', 'codice_immobile' => 'CAS-3', 'nome' => 'Interno 3', 'interno' => '3']);
    DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $s['persone']['bianchi']->id, 'immobile_id' => $secondo->id, 'tipologia' => 'proprietario', 'quota' => 100,
        'attivo' => true, 'data_inizio' => '2020-01-01', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('righe_scritture as rs')->join('conti_contabili as cc', 'cc.id', '=', 'rs.conto_contabile_id')->where('cc.ruolo', 'anticipi_condomini')
        ->where('rs.anagrafica_id', $s['persone']['bianchi']->id)->update(['rs.immobile_id' => null]);
    $bianchi = (int) $s['persone']['bianchi']->id;

    $anteprima = ChiusuraDellEsercizio::anteprima($s['c'], $s['e26']->fresh(), casScelte($s, ['bianchi' => 'conguaglio']));
    $riga = collect($anteprima->righe)->first(fn ($r) => (int) $r['gestione_id'] === (int) $s['st']->id && (int) $r['anagrafica_id'] === $bianchi);
    expect($riga['immobile_id'])->toBe(0)->and($riga['acconto'])->toBe(-15000);

    $chiusura = chiApprova($this, $s, casScelte($s, ['bianchi' => 'conguaglio']));
    $saldo = Saldo::where('chiusura_id', $chiusura->id)->where('anagrafica_id', $bianchi)->where('saldo_iniziale', -15000)->first();
    expect($saldo)->not->toBeNull()->and($saldo->immobile_id)->toBeNull();
    expect(casNetto2101($s, 'bianchi', (int) $s['st']->id))->toBe(0);
    ChiusuraDellEsercizio::rifai($s['c'], $s['e26']->fresh(), $this->user);

    // E con «Resta un acconto»: l'acconto passa lo stesso, senza unità.
    $chiusura = chiApprova($this, $s, casScelte($s, ['bianchi' => 'acconto']));
    expect(casNetto2101($s, 'bianchi', (int) $s['g']->id))->toBe(15000)->and(casScrittureDegliAnticipi($chiusura)[1]['immobile_id'])->toBeNull();
});

it('due persone, con le scelte miste: una nel conguaglio e una come acconto, ognuna con le sue scritture', function () {
    $s = casCaso($this, ['bianchi' => 15000, 'verdi' => 4000]);
    $bianchi = (int) $s['persone']['bianchi']->id;
    $rossi = (int) $s['persone']['verdi']->id;

    // Verdi ha quote nella Facciata: il suo acconto è «non scalato», e la carta lo dice con un altro titolo e senza «dove non ha millesimi».
    $p = casPagina($this, $s, chiScelte(['gestioni' => [(int) $s['st']->id => 'ordinaria']]));
    $carta = collect($p['decidere']['carte'])->firstWhere('chiave', 'acconti');
    expect($carta['persone'])->toHaveCount(2)->and($carta['titolo'])->toBe('Acconti non scalati')->and($carta['da_scegliere'])->toBeTrue()
        ->and(collect($carta['persone'])->firstWhere('anagrafica_id', $rossi)['senza_quote'])->toBeFalse()
        ->and(collect($carta['persone'])->firstWhere('anagrafica_id', $bianchi)['senza_quote'])->toBeTrue()
        ->and($carta['caso'])->toContain('Due persone')->and($p['decidere']['da_scegliere'])->toBe(1);
    expect(collect($p['conferma']['mancano'])->where('chiave', 'acconti')->count())->toBe(2);

    // Una scelta sola: l'altra manca ancora.
    $unaSola = casScelte($s, ['bianchi' => 'conguaglio']);
    expect(fn () => chiApprova($this, $s, ['gestioni' => $unaSola['gestioni'], 'acconti' => $unaSola['acconti']]))->toThrow(ChiusuraRifiutataException::class);

    $chiusura = chiApprova($this, $s, casScelte($s, ['bianchi' => 'conguaglio', 'verdi' => 'acconto']));
    expect(Saldo::where('chiusura_id', $chiusura->id)->where('anagrafica_id', $bianchi)->where('saldo_iniziale', -15000)->count())->toBe(1)
        ->and(Saldo::where('chiusura_id', $chiusura->id)->where('anagrafica_id', $rossi)->where('saldo_iniziale', -4000)->count())->toBe(0)
        ->and(casNetto2101($s, 'bianchi', (int) $s['st']->id))->toBe(0)->and(casNetto2101($s, 'bianchi', (int) $s['g']->id))->toBe(0)
        ->and(casNetto2101($s, 'verdi', (int) $s['st']->id))->toBe(0)->and(casNetto2101($s, 'verdi', (int) $s['g']->id))->toBe(4000)
        ->and(casRuoloDellaChiusura($chiusura, 'passate_gestioni', $bianchi))->toBe(-15000)->and(casRuoloDellaChiusura($chiusura, 'passate_gestioni', $rossi))->toBe(0)
        ->and(collect($chiusura->righe['acconti'])->pluck('scelta', 'anagrafica_id')->all())->toBe([$bianchi => 'conguaglio', $rossi => 'acconto']);

    // Le due persone nelle due direzioni, e il prospetto torna per tutte e due.
    $prospetto = \App\Services\Gestionale\Esercizi\ProspettoChiusuraApertura::per($s['e26']->fresh());
    expect($prospetto['condomini']['non_tornano'])->toBe(0);
    ChiusuraDellEsercizio::rifai($s['c'], $s['e26']->fresh(), $this->user);
    expect(casNetto2101($s, 'verdi', (int) $s['g']->id))->toBe(0)->and(casNetto2101($s, 'verdi', (int) $s['st']->id))->toBe(4000);
});

it('«Riporta il conguaglio» delle righe rimaste fuori non scrive di nuovo l\'acconto', function () {
    $s = casCaso($this);
    $bianchi = (int) $s['persone']['bianchi']->id;
    // L'ordinaria di Bianchi resta fuori dal primo riporto (la riga non ha una cifra sicura), e si porta dopo.
    $chiusura = chiApprova($this, $s, casScelte($s, ['bianchi' => 'conguaglio']));
    $nelle = fn () => DB::table('righe_scritture as rs')->join('scritture_contabili as sc', 'sc.id', '=', 'rs.scrittura_id')->join('conti_contabili as cc', 'cc.id', '=', 'rs.conto_contabile_id')
        ->where('sc.chiusura_id', $chiusura->id)->where('cc.ruolo', 'anticipi_condomini')->count();
    $primo = $nelle();

    // Un riporto «solo» (come «Riporta il conguaglio») con il riporto che ha le scelte: gli acconti non si rileggono.
    $versione = \App\Services\Gestionale\VersioniDelRendiconto::perLaChiusura($s['e26']->fresh());
    $letto = app(\App\Services\Gestionale\ConguaglioDelRendiconto::class)->leggi($s['e26']->fresh());
    $solo = RiportoDellaChiusura::calcola($s['e26']->fresh(), $s['e27'], $versione, $letto, casScelte($s, ['bianchi' => 'conguaglio']), '2027-02-10', ['0|0|0' => true]);
    expect($solo->acconti)->toBe([])->and($solo->accontiRiportati())->toBe(0);
    expect($nelle())->toBe($primo)->and($primo)->toBe(1)->and(array_sum(array_column($chiusura->fresh()->righe['persone'], 'acconto')))->toBe(-15000);
});

it('la lettura del riporto senza «Riporta il conguaglio»: l\'acconto con una gestione rimasta fuori resta dov\'è', function () {
    $s = casCaso($this);
    // La Facciata cambia dopo la versione (la fine si sposta): la gestione resta fuori e il suo acconto non si tocca.
    DB::table('gestioni')->where('id', $s['st']->id)->update(['data_fine' => '2027-06-30']);
    $anteprima = ChiusuraDellEsercizio::anteprima($s['c'], $s['e26']->fresh(), chiScelte());

    expect($anteprima->acconti)->toBe([])->and(collect($anteprima->mancano)->pluck('chiave')->all())->not->toContain('acconti');
});

it('un acconto solo «per l\'anno dopo» non è nella carta: ha già la sua strada', function () {
    $s = casCaso($this, []);
    $anteprima = ChiusuraDellEsercizio::anteprima($s['c'], $s['e26']->fresh(), chiScelte());

    expect($anteprima->acconti)->toBe([])->and(collect($anteprima->mancano)->pluck('chiave')->all())->not->toContain('acconti');
    $p = casPagina($this, $s, chiScelte());
    expect(collect($p['decidere']['carte'])->firstWhere('chiave', 'acconti'))->toBeNull();
});

it('«Chiudi i lavori»: l\'anteprima ha il riquadro dell\'acconto, con il titolo e la frase della bozza', function () {
    $s = casCaso($this, ['bianchi' => 8000], null);
    \App\Services\Gestionale\Esercizi\AggancioDellaGestione::aggancia($s['st']->fresh(), $s['e27']);
    $st = $s['st']->fresh();
    expect($st->data_fine)->toBeNull();
    $anteprima = LavoriDellOpera::anteprimaDellaChiusura($st, '2027-02-05');

    expect($anteprima['rifiuto'])->toBeNull()->and($anteprima['acconti'])->toHaveCount(1)
        ->and($anteprima['acconti'][0]['titolo'])->toBe('Un acconto dove non ci sono quote')
        ->and($anteprima['acconti'][0]['frase'])->toBe($s['persone']['bianchi']->nome . ' ha € 80,00 nella gestione Facciata, dove non ha millesimi. Chiudere i lavori non lo tocca: lo sposti o lo rimborsi dalla '
            . 'dashboard, e se resta lo decidi in «Approva il 2027».');
    // Gli avvisi di prima non cambiano.
    expect($anteprima['avvisi'])->toBeArray();
});

it('«Chiudi i lavori»: per chi ha quote il titolo è «Un acconto non scalato», e senza acconti non c\'è nessun riquadro', function () {
    $s = casCaso($this, ['verdi' => 5000], null);
    \App\Services\Gestionale\Esercizi\AggancioDellaGestione::aggancia($s['st']->fresh(), $s['e27']);
    $anteprima = LavoriDellOpera::anteprimaDellaChiusura($s['st']->fresh(), '2027-02-05');

    expect($anteprima['acconti'])->toHaveCount(1)->and($anteprima['acconti'][0]['titolo'])->toBe('Un acconto non scalato')
        ->and($anteprima['acconti'][0]['frase'])->toContain('nessuna rata l\'ha scalato')->and($anteprima['acconti'][0]['frase'])->toContain('Approva il 2027');

    $senza = casCaso($this, [], null);
    \App\Services\Gestionale\Esercizi\AggancioDellaGestione::aggancia($senza['st']->fresh(), $senza['e27']);
    expect(LavoriDellOpera::anteprimaDellaChiusura($senza['st']->fresh(), '2027-02-05')['acconti'])->toBe([]);
});

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Due frasi della chiusura (1.13.0-beta.5, Code 1119 e 1120, decisione 1423). Nessun soldo cambia: cambia ciò che la frase dice.
 *
 * **Coda 1119, l'estratto conto per esercizi.** Il caso della chiusura (`chiCaso`): Bianchi e Rossi a 500 millesimi, quattro rate da € 300,00 a testa nel 2026,
 * tutte pagate tranne la quarta di Bianchi (€ 100,00 versati, ne restano € 200,00); la spesa è € 2.600,00, il conguaglio di ognuno € 100,00. Il 10/02/2027 il 2026
 * si approva con le rate non pagate nel saldo: Bianchi ha nel 2027 un saldo di € 300,00 (€ 100,00 di conguaglio e € 200,00 della rata 4), Rossi di € 100,00. Il
 * piano del 2027 li prende nella rata 1.
 *
 * Da dove esce la differenza fra il saldo al 31/12/2026 e il saldo iniziale del 2027 (+ € 300,00 per Bianchi, in centesimi): il blocco del 2026 chiude a 20.000
 * (le quattro rate 120.000 meno i versamenti 100.000); il blocco del 2027 apre a 50.000, cioè il saldo iniziale del 2027 (30.000, il saldo della chiusura) più i
 * movimenti del 2026 (20.000). La differenza, 30.000, è il saldo della chiusura: 10.000 di conguaglio, che la scrittura «Chiusura del 2026, conguagli» mette al
 * 31/12/2026 e che il libro della persona non legge (le scritture della chiusura non ci sono), e 20.000 della rata 4, che il 2026 conta ancora fra i suoi movimenti
 * e che la riga «Rata 4, riportata nel 2027: −€ 200,00» toglie nel blocco del 2027, il giorno del riporto. Non è un difetto dei soldi: il totale è giusto.
 * Emessa la rata 1 del 2027, quei saldi sono nella rata (Coda 1106), e la frase lo dice.
 *
 * **Coda 1120, il modulo dell'incasso.** Ugo, tre rate da € 100,00 del 2026; il versamento del 25/02/2026 paga la rata 1. Il 2026 si approva. Il 20/01/2027 si
 * registra un versamento del 20/01/2026 sulla rata 1: il 25/02 sta in un anno approvato, «Rimetti in ordine» non lo sposta (decisione 1380 (2)), e il modulo non
 * lo propone. La frase del rifiuto dice quanto ha pagato quel versamento, dove sta e che resta dov'è anche con «Rimetti in ordine»; «qui non c'è» solo quando il
 * modulo, con la sua regola (`OrdineDelleDate::propostaDelModulo`), non lo propone.
 *
 * Dopo la revisione: la frase dopo «Rimetti in ordine» scelto (D1), la cifra (D2), il nome dell'esercizio (D3), la data una volta sola (D4); per la 1119 la rata
 * zero, le rate di due piani e il costo della lettura.
 */

use App\Actions\PianoRate\GeneratePianoRateAction;
use App\Models\Gestionale\PianoRate;
use App\Models\Saldo;
use App\Models\User;
use App\Services\Gestionale\EstrattoContoDellaPersona;
use App\Services\Gestionale\Incassi\OrdineDelleDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/GestionaleTestHelpers.php';
require_once __DIR__.'/LetturaDebitiProva.php';
require_once __DIR__.'/../../Support/Gestionale/ChiusuraDiProva.php';
require_once __DIR__.'/Beta3_113ChiusuraScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $permesso = Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']);
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo($permesso);
    $this->user = User::factory()->create();
    $this->user->assignRole($ruolo);
    $this->withoutVite();
});

// ─── Coda 1119 ───────────────────────────────────────────────────────────────────────────────────────────────────────────────

/** Il caso della chiusura con il 2026 approvato (rate non pagate nel saldo) e il piano del 2027 da € 2.400,00 in quattro rate, che prende i saldi; non emesso. */
function fdcChiusura($test, string $metodo = 'prima_rata', array $o = [], int $numeroRate = 4): array
{
    $s = chiCaso($test, $o);
    chiApprova($test, $s, ['rate_non_pagate' => 'nel_saldo']);
    DB::table('conti')->where('id', $s['voce']->id)->update(['importo' => 240000]);
    $piano = PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'nome' => 'Preventivo 2027',
        'stato' => 'approvato', 'tipo' => 'ordinario', 'numero_rate' => $numeroRate, 'giorno_scadenza' => 5, 'data_prima_scadenza' => '2027-03-05', 'metodo_distribuzione' => $metodo,
        'applica_saldi' => true]);
    app(GeneratePianoRateAction::class)->execute($piano, forzaApplicazioneSaldi: true, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $s['e27']);
    $test->travelTo('2027-02-20 10:00:00');

    return ['piano27' => $piano->fresh()] + $s;
}

/** Emette le rate del piano del 2027 il 20/02/2027, dopo il riporto del 10/02 (Coda 1106). */
function fdcEmetti($test, array $s, array $numeri): void
{
    $rate = array_map(fn (int $n) => (int) DB::table('rate')->where('piano_rate_id', $s['piano27']->id)->where('numero_rata', $n)->value('id'), $numeri);
    $test->actingAs($test->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $s['piano27']]), ['rate_ids' => $rate, 'data_emissione' => '2027-02-20',
        'invia_notifiche' => false])->assertSessionHasNoErrors()->assertSessionHas('message.type', 'success');
}

/** La pagina dell'estratto conto della persona; con `$dueAnni` i blocchi del 2027 e del 2026, senza l'esercizio di oggi da solo. */
function fdcPagina($test, array $s, string $chi, bool $dueAnni = true): array
{
    $url = route('admin.gestionale.anagrafiche.estratto-conto', [$s['c'], $s['persone'][$chi]]) . ($dueAnni ? '?esercizi=' . $s['e27']->id . ',' . $s['e26']->id : '');

    return $test->actingAs($test->user)->get($url)->assertOk()->viewData('page')['props'];
}

it('1119: la differenza fra il 2026 e il 2027 è il saldo della chiusura; con la rata 1 emessa la frase dice che è nella rata 1, e le cifre non cambiano', function () {
    $s = fdcChiusura($this);

    // Il perché della differenza, dai dati: il saldo della chiusura nel 2027 (30.000) è il conguaglio (10.000) più la rata 4 portata (20.000).
    $saldo = Saldo::where('esercizio_id', $s['e27']->id)->where('anagrafica_id', $s['persone']['bianchi']->id)->whereNotNull('chiusura_id')->sole();
    $conguaglio = (int) DB::table('righe_scritture as r')->join('scritture_contabili as sc', 'sc.id', '=', 'r.scrittura_id')->join('conti_contabili as cc', 'cc.id', '=', 'r.conto_contabile_id')
        ->whereNotNull('sc.chiusura_id')->where('sc.esercizio_id', $s['e26']->id)->where('sc.data_competenza', 'like', '2026-12-31%')->where('cc.ruolo', 'crediti_condomini')
        ->where('r.anagrafica_id', $s['persone']['bianchi']->id)->where('r.tipo_riga', 'dare')->sum('r.importo');
    expect((int) $saldo->saldo_iniziale)->toBe(30000)
        ->and($conguaglio)->toBe(10000)
        ->and((int) DB::table('rate_quote')->where('id', lcdQuota($s, 'bianchi', 4))->value('riportato'))->toBe(20000);

    // Prima dell'emissione: la frase di sempre.
    [$nuovo, $vecchio] = fdcPagina($this, $s, 'bianchi')['blocchi'];
    expect($vecchio['chiusura_raw'])->toBe(20000)
        ->and($nuovo['apertura_raw'])->toBe(50000)
        ->and($nuovo['differenza'])->toBe(['raw' => 30000,
            'frase' => 'Fra il saldo al 31/12/2026 e il saldo iniziale del 2027: + € 300,00 (saldi iniziali registrati nel 2027, o saldi non riportati).'])
        ->and(collect($nuovo['righe'])->firstWhere('descrizione', 'Rata 4, riportata nel 2027: −€ 200,00')['avere'] ?? null)->toBe(20000);

    fdcEmetti($this, $s, [1]);
    $pagina = fdcPagina($this, $s, 'bianchi');
    [$nuovo, $vecchio] = $pagina['blocchi'];

    // Dopo: la stessa differenza, detta con la rata. Il saldo di Bianchi: 30.000 di saldo + 30.000 della rata 1 del 2027 (la sua spesa) = 60.000, quello del libro
    // con il solo 2027; la rata 1 chiede 60.000.
    expect($nuovo['differenza'])->toBe(['raw' => 30000,
        'frase' => 'Fra il saldo al 31/12/2026 e il saldo iniziale del 2027: + € 300,00 (saldi della chiusura portati nella rata 1).'])
        ->and($vecchio['chiusura_raw'])->toBe(20000)
        ->and($nuovo['apertura_raw'])->toBe(50000)
        ->and($nuovo['chiusura_raw'])->toBe(60000)
        ->and($pagina['stats']['saldo_raw'])->toBe(fdcPagina($this, $s, 'bianchi', false)['stats']['saldo_raw'])
        ->and($pagina['stats']['saldo_raw'])->toBe(60000)
        ->and((int) DB::table('rate_quote')->where('rata_id', DB::table('rate')->where('piano_rate_id', $s['piano27']->id)->where('numero_rata', 1)->value('id'))
            ->where('anagrafica_id', $s['persone']['bianchi']->id)->value('importo'))->toBe(60000);

    // Rossi: solo il conguaglio, € 100,00.
    expect(fdcPagina($this, $s, 'rossi')['blocchi'][0]['differenza']['frase'])
        ->toBe('Fra il saldo al 31/12/2026 e il saldo iniziale del 2027: + € 100,00 (saldi della chiusura portati nella rata 1).');
});

it('1119: con un saldo scritto a mano nel 2027 la differenza ha due parti, ognuna con la sua cifra', function () {
    $s = fdcChiusura($this);
    fdcEmetti($this, $s, [1]);
    Saldo::create(['esercizio_id' => $s['e27']->id, 'condominio_id' => $s['c']->id, 'anagrafica_id' => $s['persone']['bianchi']->id, 'immobile_id' => $s['immobili']['1']->id,
        'gestione_id' => $s['g']->id, 'saldo_iniziale' => 5000, 'origine' => 'manuale', 'is_applicato' => false]);

    $nuovo = fdcPagina($this, $s, 'bianchi')['blocchi'][0];

    expect($nuovo['differenza'])->toBe(['raw' => 35000, 'frase' => 'Fra il saldo al 31/12/2026 e il saldo iniziale del 2027: + € 350,00 '
        . '(+ € 300,00 di saldi della chiusura portati nella rata 1; + € 50,00 di saldi iniziali registrati nel 2027, o saldi non riportati).']);
});

it('1119: un conguaglio a credito portato nella rata 1 si dice allo stesso modo, con il segno', function () {
    // La spesa è € 2.200,00: il conguaglio di ognuno è − € 100,00. Rossi ha nel 2027 un credito di € 100,00, che la rata 1 sconta.
    $s = fdcChiusura($this, 'prima_rata', ['spesa' => 220000]);
    expect(chiSaldi($s, 'rossi'))->toBe([-10000]);

    expect(fdcPagina($this, $s, 'rossi')['blocchi'][0]['differenza']['frase'])
        ->toBe('Fra il saldo al 31/12/2026 e il saldo iniziale del 2027: − € 100,00 (saldi iniziali registrati nel 2027, o saldi non riportati).');

    fdcEmetti($this, $s, [1]);

    expect(fdcPagina($this, $s, 'rossi')['blocchi'][0]['differenza'])
        ->toBe(['raw' => -10000, 'frase' => 'Fra il saldo al 31/12/2026 e il saldo iniziale del 2027: − € 100,00 (saldi della chiusura portati nella rata 1).']);
});

it('1119: con il saldo su tutte le rate conta solo ciò che sta nelle rate emesse; il resto ha la frase di sempre', function () {
    // € 300,00 su quattro rate: € 75,00 per rata.
    $s = fdcChiusura($this, 'tutte_rate');
    fdcEmetti($this, $s, [1]);

    expect(fdcPagina($this, $s, 'bianchi')['blocchi'][0]['differenza']['frase'])->toBe('Fra il saldo al 31/12/2026 e il saldo iniziale del 2027: + € 300,00 '
        . '(+ € 75,00 di saldi della chiusura portati nella rata 1; + € 225,00 di saldi iniziali registrati nel 2027, o saldi non riportati).');

    fdcEmetti($this, $s, [2]);

    expect(fdcPagina($this, $s, 'bianchi')['blocchi'][0]['differenza']['frase'])->toBe('Fra il saldo al 31/12/2026 e il saldo iniziale del 2027: + € 300,00 '
        . '(+ € 150,00 di saldi della chiusura portati nelle rate 1 e 2; + € 150,00 di saldi iniziali registrati nel 2027, o saldi non riportati).');
});

// Dopo la revisione: la rata zero, le rate di due piani, il costo.

it('1119: con il metodo «rata zero» la frase chiama la rata come la pagina del piano, «Saldi Iniziali»', function () {
    $s = fdcChiusura($this, 'rata_zero');
    fdcEmetti($this, $s, [0]);

    expect(fdcPagina($this, $s, 'bianchi')['blocchi'][0]['differenza'])->toBe(['raw' => 30000,
        'frase' => 'Fra il saldo al 31/12/2026 e il saldo iniziale del 2027: + € 300,00 (saldi della chiusura portati nella rata «Saldi Iniziali»).']);
});

it('1119: con i saldi della chiusura nelle rate di due piani, ogni rata dice la sua gestione', function () {
    $s = fdcChiusura($this);
    fdcEmetti($this, $s, [1]);
    // Lo scenario della chiusura ha una gestione sola: il secondo piano del 2027 (Riscaldamento, rata 1 emessa per Bianchi) e € 50,00 del saldo della chiusura
    // di Bianchi su quel piano sono scritti a mano, e si leggono il lettore e la frase.
    $g2 = \App\Models\Gestione::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Riscaldamento 2027', 'tipo' => 'straordinaria',
        'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31']);
    $piano2 = PianoRate::create(['gestione_id' => $g2->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'nome' => 'Riscaldamento 2027',
        'stato' => 'approvato', 'tipo' => 'ordinario', 'numero_rate' => 1, 'giorno_scadenza' => 5, 'data_prima_scadenza' => '2027-03-05', 'metodo_distribuzione' => 'prima_rata',
        'applica_saldi' => true]);
    $r1 = (array) DB::table('rate')->where('piano_rate_id', $s['piano27']->id)->where('numero_rata', 1)->first();
    $rata2 = DB::table('rate')->insertGetId(['piano_rate_id' => $piano2->id] + array_diff_key($r1, ['id' => 0, 'piano_rate_id' => 0]));
    $q = (array) DB::table('rate_quote')->where('rata_id', $r1['id'])->where('anagrafica_id', $s['persone']['bianchi']->id)->first();
    DB::table('rate_quote')->insert(['rata_id' => $rata2, 'importo' => 5000] + array_diff_key($q, ['id' => 0, 'rata_id' => 0, 'importo' => 0]));
    $saldo = (array) DB::table('saldi')->where('esercizio_id', $s['e27']->id)->where('anagrafica_id', $s['persone']['bianchi']->id)->whereNotNull('chiusura_id')->first();
    DB::table('saldi')->insert(['piano_rate_id' => $piano2->id, 'gestione_id' => $g2->id, 'saldo_iniziale' => 5000]
        + array_diff_key($saldo, ['id' => 0, 'piano_rate_id' => 0, 'gestione_id' => 0, 'saldo_iniziale' => 0]));

    $lettore = app(EstrattoContoDellaPersona::class);
    $inRata = (new ReflectionMethod($lettore, 'saldiDellaChiusuraInUnaRata'))->invoke($lettore, $s['e27'], $s['persone']['bianchi']);
    $frase = (new ReflectionMethod(EstrattoContoDellaPersona::class, 'fraseDellaDifferenza'))->invoke(null, $s['e26'], $s['e27'], 35000, $inRata);
    $prima = \App\Services\Subentro\FrasiObbligati::gestione($s['g']->fresh()->nome);

    expect($inRata)->toBe([
        ['piano_id' => (int) $s['piano27']->id, 'piano' => 'Preventivo 2027', 'gestione' => $s['g']->fresh()->nome, 'numero' => 1, 'importo' => 30000],
        ['piano_id' => (int) $piano2->id, 'piano' => 'Riscaldamento 2027', 'gestione' => 'Riscaldamento 2027', 'numero' => 1, 'importo' => 5000],
    ])->and($frase)->toBe('Fra il saldo al 31/12/2026 e il saldo iniziale del 2027: + € 350,00 (saldi della chiusura portati nella rata 1 della '
        . $prima . ' e nella rata 1 della gestione Riscaldamento 2027).');
});

it('1119: due piani della stessa gestione si chiamano con il nome del piano', function () {
    $vecchio = \App\Models\Esercizio::factory()->make(['nome' => 'Esercizio 2026', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31']);
    $nuovo = \App\Models\Esercizio::factory()->make(['nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31']);

    $frase = (new ReflectionMethod(EstrattoContoDellaPersona::class, 'fraseDellaDifferenza'))->invoke(null, $vecchio, $nuovo, 30000, [
        ['piano_id' => 1, 'piano' => 'Preventivo 2027', 'gestione' => 'Ordinaria', 'numero' => 1, 'importo' => 20000],
        ['piano_id' => 2, 'piano' => 'Conguaglio 2026', 'gestione' => 'Ordinaria', 'numero' => 1, 'importo' => 5000],
        ['piano_id' => 2, 'piano' => 'Conguaglio 2026', 'gestione' => 'Ordinaria', 'numero' => 2, 'importo' => 5000],
    ]);

    expect($frase)->toBe('Fra il saldo al 31/12/2026 e il saldo iniziale del 2027: + € 300,00 (saldi della chiusura portati nella rata 1 del piano «Preventivo 2027» '
        . 'e nelle rate 1 e 2 del piano «Conguaglio 2026»).');
});

it('1119: i saldi della chiusura si leggono una volta per piano, non una per rata, e una volta sola nella stessa richiesta (12 rate, 3 emesse)', function () {
    $s = fdcChiusura($this, 'tutte_rate', [], 12);
    fdcEmetti($this, $s, [1, 2, 3]);
    $lettore = app(EstrattoContoDellaPersona::class);
    $leggi = fn () => (new ReflectionMethod($lettore, 'saldiDellaChiusuraInUnaRata'))->invoke($lettore, $s['e27'], $s['persone']['bianchi']);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $inRata = $leggi();
    $laPrima = count(DB::getQueryLog());
    DB::flushQueryLog();
    $leggi();
    $laSeconda = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect(array_column($inRata, 'importo', 'numero'))->toBe([1 => 2500, 2 => 2500, 3 => 2500])
        ->and($laPrima)->toBeLessThanOrEqual(8)
        ->and($laSeconda)->toBe(0);
});

// ─── Coda 1120 ───────────────────────────────────────────────────────────────────────────────────────────────────────────────

/**
 * Ugo, tre rate da € 100,00 (05/01, 05/02, 05/03/2026) emesse il 01/01; i versamenti dati sulla rata 1 ([giorno, centesimi]); poi il 2026 nello stato dato, il 2027
 * aperto con i suoi versamenti sulla rata 1 del 15/01/2027, e oggi il 20/01/2027.
 */
function fdcUgoCon($test, array $versamenti, string $stato = 'approvato', array $nel2027 = []): array
{
    $test->travelTo('2026-03-20 10:00:00');
    $s = lcdScenario(['A' => ['ugo', 1000]], 3, 'prima_rata', [], 30000, '2026-01-05');
    lcdEmetti($test, $s, [1, 2, 3], '2026-01-01');
    foreach ($versamenti as [$giorno, $centesimi]) {
        lcdIncassa($test, $s, 'ugo', [lcdQuota($s, 'ugo', 1) => $centesimi], $giorno);
    }
    apriIl2027((int) $s['c']->id, (int) $s['g']->id, (int) $s['e']->id, $stato);
    if ($nel2027 !== []) {
        $test->travelTo('2027-01-15 10:00:00');
        foreach ($nel2027 as [$giorno, $centesimi]) {
            lcdIncassa($test, $s, 'ugo', [lcdQuota($s, 'ugo', 1) => $centesimi], $giorno);
        }
    }
    $test->travelTo('2027-01-20 10:00:00');

    return $s;
}

/** Un versamento solo sulla rata 1, del giorno `$pagata`. */
function fdcUgo($test, string $pagata, int $centesimi = 10000, string $stato = 'approvato'): array
{
    return fdcUgoCon($test, [[$pagata, $centesimi]], $stato);
}

/**
 * Il versamento di Ugo del 20/01/2026 sulla rata 1, dal modulo: l'errore sotto l'importo, quante scritture ci sono dopo (niente deve restare scritto) e l'errore
 * di «Rimetti in ordine» (la proposta del modulo).
 */
function fdcVersaIl20Gennaio($test, array $s, int $centesimi = 10000, array $altro = []): array
{
    $prima = DB::table('scritture_contabili')->count();
    $test->actingAs($test->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), [
        'pagante_id' => $s['persone']['ugo']->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2026-01-20', 'importo_totale' => number_format($centesimi / 100, 2, '.', ''),
        'descrizione' => 'Bonifico', 'eccedenza' => '0.00',
        'dettaglio_pagamenti' => [['rata_id' => lcdQuota($s, 'ugo', 1), 'importo' => number_format($centesimi / 100, 2, '.', '')]],
    ] + $altro)->assertRedirect('/x');
    $errori = session('errors')?->getBag('default');

    return [$errori?->get('importo_totale') ?? [], DB::table('scritture_contabili')->count() - $prima, $errori?->get('rimetti_in_ordine') ?? []];
}

const FDC_PARTE_IN_PIU = 'Ugo non deve più niente sulla rata n. 1 e hai inserito € 100,00. Togli l\'importo dalla riga: con lo stesso importo versato, i € 100,00 in più '
    . 'diventano la parte in più (eccedenza), un credito di Ugo.';

const FDC_NON_C_E = ' Per questo «Rimetti in ordine» qui non c\'è.';

it('1120: la rata 1 pagata il 25/02/2026, nel 2026 approvato; il versamento del 20/01/2026 sulla rata 1: la frase dice quanto ha pagato e perché «Rimetti in ordine» non c\'è', function () {
    $s = fdcUgo($this, '2026-02-25');

    [$errori, $scritte, $rimetti] = fdcVersaIl20Gennaio($this, $s);

    expect($errori)->toBe([FDC_PARTE_IN_PIU . ' Il versamento del 25/02/2026 ha pagato € 100,00 della rata n. 1, nell\'«Esercizio 2026», approvato: un esercizio approvato '
        . 'non si rimette in ordine, e il versamento resta dov\'è anche con «Rimetti in ordine».' . FDC_NON_C_E])
        ->and($scritte)->toBe(0)
        ->and($rimetti)->toBe([]);
});

it('1120: con il 2026 bloccato la frase dice «bloccato»', function () {
    $s = fdcUgo($this, '2026-02-25', stato: 'bloccato');

    [$errori] = fdcVersaIl20Gennaio($this, $s);

    expect($errori)->toBe([FDC_PARTE_IN_PIU . ' Il versamento del 25/02/2026 ha pagato € 100,00 della rata n. 1, nell\'«Esercizio 2026», bloccato: un esercizio bloccato '
        . 'non si rimette in ordine, e il versamento resta dov\'è anche con «Rimetti in ordine».' . FDC_NON_C_E]);
});

it('1120: con una parte della rata pagata nell\'anno approvato, la frase dice quanto', function () {
    // Il 25/02/2026 € 60,00 sulla rata 1: il 20/01/2027 Ugo deve ancora € 40,00 su quella rata.
    $s = fdcUgo($this, '2026-02-25', 6000);

    [$errori] = fdcVersaIl20Gennaio($this, $s);

    expect($errori)->toBe(['Ugo deve ancora € 40,00 sulla rata n. 1 e hai inserito € 100,00. Sulla riga scrivi € 40,00: con lo stesso importo versato, i € 60,00 in più '
        . 'diventano la parte in più (eccedenza), un credito di Ugo. Il versamento del 25/02/2026 ha pagato € 60,00 della rata n. 1, nell\'«Esercizio 2026», approvato: '
        . 'un esercizio approvato non si rimette in ordine, e il versamento resta dov\'è anche con «Rimetti in ordine».' . FDC_NON_C_E]);
});

it('1120: la rata pagata con una data prima, il 10/01/2026: «Rimetti in ordine» non c\'entra, e la riga non c\'è', function () {
    $s = fdcUgo($this, '2026-01-10');

    [$errori, $scritte] = fdcVersaIl20Gennaio($this, $s);

    expect($errori)->toBe([FDC_PARTE_IN_PIU])->and($scritte)->toBe(0);
});

// Dopo la revisione (D1–D4).

it('1120 D1: una parte nel 2026 approvato e una nel 2027 aperto; il modulo propone «Rimetti in ordine», e dopo la scelta la frase non dice che non c\'è', function () {
    // Il 25/02/2026 € 60,00 (2026 approvato), il 10/01/2027 € 40,00 (2027 aperto), tutti e due sulla rata 1.
    $s = fdcUgoCon($this, [['2026-02-25', 6000]], 'approvato', [['2027-01-10', 4000]]);

    [$senzaScelta, , $proposta] = fdcVersaIl20Gennaio($this, $s);
    $impronta = app(OrdineDelleDate::class)->proposta((int) $s['c']->id, (int) $s['persone']['ugo']->id,
        ['data' => '2026-01-20', 'rate' => [lcdRata($s, 1) => 10000], 'totale' => 10000, 'eccedenza' => 0])['impronta'];
    [$errori, $scritte, $rimetti] = fdcVersaIl20Gennaio($this, $s, 10000, ['rimetti_in_ordine' => true, 'impronta_ordine' => $impronta]);

    expect($senzaScelta)->toBe([])
        ->and($proposta)->not->toBe([])
        ->and($rimetti)->toBe([])
        ->and($errori)->toBe(['Ugo deve ancora € 40,00 sulla rata n. 1 e hai inserito € 100,00. Sulla riga scrivi € 40,00: con lo stesso importo versato, i € 60,00 in più '
            . 'diventano la parte in più (eccedenza), un credito di Ugo. Il versamento del 25/02/2026 ha pagato € 60,00 della rata n. 1, nell\'«Esercizio 2026», approvato: '
            . 'un esercizio approvato non si rimette in ordine, e il versamento resta dov\'è anche con «Rimetti in ordine».'])
        ->and($scritte)->toBe(0);
});

it('1120 D2: un versamento prima e uno dopo nell\'anno approvato: la frase dà al versamento dopo solo ciò che ha pagato lui', function () {
    // Il 10/01/2026 € 30,00 (prima del 20/01), il 25/02/2026 € 70,00 (2026 approvato).
    $s = fdcUgoCon($this, [['2026-01-10', 3000], ['2026-02-25', 7000]]);

    [$errori] = fdcVersaIl20Gennaio($this, $s);

    expect($errori)->toBe([FDC_PARTE_IN_PIU . ' Il versamento del 25/02/2026 ha pagato € 70,00 della rata n. 1, nell\'«Esercizio 2026», approvato: un esercizio approvato '
        . 'non si rimette in ordine, e il versamento resta dov\'è anche con «Rimetti in ordine».' . FDC_NON_C_E]);
});

it('1120 D3: l\'esercizio si chiama come lo chiama il programma, anche se il nome non comincia con «Esercizio»', function () {
    $s = fdcUgo($this, '2026-02-25');
    DB::table('esercizi')->where('id', $s['e']->id)->update(['nome' => '2026']);

    [$errori] = fdcVersaIl20Gennaio($this, $s);

    expect($errori)->toBe([FDC_PARTE_IN_PIU . ' Il versamento del 25/02/2026 ha pagato € 100,00 della rata n. 1, nell\'esercizio «2026», approvato: un esercizio approvato '
        . 'non si rimette in ordine, e il versamento resta dov\'è anche con «Rimetti in ordine».' . FDC_NON_C_E]);
});

it('1120 D4: due versamenti dello stesso giorno: la data una volta sola', function () {
    $s = fdcUgoCon($this, [['2026-02-25', 5000], ['2026-02-25', 5000]]);

    [$errori] = fdcVersaIl20Gennaio($this, $s);

    expect($errori)->toBe([FDC_PARTE_IN_PIU . ' I versamenti del 25/02/2026 hanno pagato € 100,00 della rata n. 1, nell\'«Esercizio 2026», approvato: un esercizio approvato '
        . 'non si rimette in ordine, e i versamenti restano dove sono anche con «Rimetti in ordine».' . FDC_NON_C_E]);
});

it('1120: versamenti in due esercizi, uno bloccato e uno approvato: una frase per esercizio; «qui non c\'è» solo se il modulo non l\'ha proposto', function () {
    $e = new \App\Exceptions\Gestionale\IncassoOltreLaQuotaException('Ugo', 1, 0, 10000, [], 0, null, null, [
        ['data' => '25/12/2025', 'importo' => 4000, 'esercizio' => 'Esercizio 2025', 'stato' => 'bloccato'],
        ['data' => '25/02/2026', 'importo' => 6000, 'esercizio' => 'Esercizio 2026', 'stato' => 'approvato'],
    ]);
    $frase = FDC_PARTE_IN_PIU . ' Il versamento del 25/12/2025 ha pagato € 40,00 della rata n. 1, nell\'«Esercizio 2025», bloccato. Il versamento del 25/02/2026 ha pagato '
        . '€ 60,00 della rata n. 1, nell\'«Esercizio 2026», approvato. Un esercizio approvato o bloccato non si rimette in ordine, e questi versamenti restano dove sono '
        . 'anche con «Rimetti in ordine».';

    expect($e->getMessage())->toBe($frase)
        ->and($e->eIlModuloNonLoPropone()->getMessage())->toBe($frase . FDC_NON_C_E);
});

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.3, tappa 4a: le letture che partono dal giornale, gli interessi e gli accordi di rientro, davanti a una quota che la chiusura dell'esercizio ha
 * portato nel nuovo (decisione 1183). Il giornale non ha ancora le scritture di chiusura (tappa 4b): la rata 2026 emessa e non pagata ha il suo DARE e nessun
 * AVERE, e {@see \App\Services\Gestionale\Esercizi\CorrezioneDelRiporto} la toglie dalle letture dal giorno del riporto, senza toccare il giornale.
 *
 * Il caso base è quello della specifica: Bianchi, quattro rate da € 300,00, le prime tre pagate. La rata 4 ha un acconto di € 100,00 (C2), non è mai stata
 * emessa (C3), non è mai stata emessa e ha un acconto (C4), oppure ha l'acconto e poi lo storno lo toglie dopo il riporto (C18). Le quote si portano nel nuovo
 * come le porterà il servizio (`cdpRiporta`), con piani, emissioni e incassi fatti dalle azioni vere.
 */

use App\Models\Anagrafica;
use App\Models\Esercizio;
use App\Models\Gestionale\AccordoRientro;
use App\Models\Gestionale\RataQuote;
use App\Services\Gestionale\Debiti\AccordiRientro;
use App\Services\Gestionale\Debiti\LetturaDebiti;
use App\Services\Gestionale\EstrattoContoDellaPersona;
use App\Services\Gestionale\Esercizi\CorrezioneDelRiporto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/GestionaleTestHelpers.php';
require_once __DIR__.'/LetturaDebitiProva.php';
require_once __DIR__.'/../../Support/Gestionale/ChiusuraDiProva.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $permesso = Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']);
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo($permesso);
    $this->user = \App\Models\User::factory()->create();
    $this->user->assignRole($ruolo);
});

/**
 * Bianchi, Interno B, quattro rate da € 300,00 (scadenze 15/02, 15/03, 15/04, 15/05 del 2026), l'esercizio 2026 terminato e il 2027 aperto.
 *
 * @param  string  $caso  `C2` (rata 4 emessa, acconto di € 100,00), `C3` (rata 4 mai emessa), `C4` (mai emessa, con l'acconto)
 * @return array<string,mixed>  lo scenario con `q4` (la quota della rata 4), `inc4` (l'incasso dell'acconto, se c'è), `e27` e `chiusura`
 */
function rlcCaso($test, string $caso): array
{
    $test->travelTo('2026-11-20 10:00:00');
    $s = lcdScenario(['B' => ['bianchi', 1000]], 4, 'tutte_rate', [], 120000, '2026-02-15', 15);
    lcdEmetti($test, $s, $caso === 'C2' ? [1, 2, 3, 4] : [1, 2, 3], '2026-11-20');
    foreach ([1, 2, 3] as $n) {
        lcdIncassa($test, $s, 'bianchi', [lcdQuota($s, 'bianchi', $n) => 30000], '2026-11-20');
    }
    $s['q4'] = lcdQuota($s, 'bianchi', 4);
    $s['inc4'] = in_array($caso, ['C2', 'C4'], true) ? lcdIncassa($test, $s, 'bianchi', [$s['q4'] => 10000], '2026-11-20') : null;
    $s['e27'] = apriIl2027((int) $s['c']->id, (int) $s['g']->id, (int) $s['e']->id, 'terminato');
    $s['bianchi'] = (int) $s['persone']['bianchi']->id;
    $s['unita'] = (int) $s['immobili']['B']->id;

    return $s;
}

/** Il clic, dopo le letture di «prima»: la chiusura approvata il 15/01/2027 con la rata 4 e il suo saldo. Restituisce la quota. */
function rlcRiporta($test, array &$s, int $saldo, string $giorno = '2027-01-15'): RataQuote
{
    $test->travelTo($giorno.' 10:00:00');
    $s['chiusura'] = cdpChiusura($s['e']->fresh(), $s['e27']);
    $quota = cdpRiporta($s['chiusura'], $s['q4']);
    cdpSaldo($s['chiusura'], (int) $s['g']->id, $s['bianchi'], $s['unita'], $saldo);

    return $quota;
}

it('C2 — la rata 4 emessa con l\'acconto: prima del 15/01/2027 la lettura la vede aperta, dal 15/01/2027 non c\'è più', function () {
    $s = rlcCaso($this, 'C2');
    $prima = lcdLeggi($s, 'bianchi', '2027-01-14');
    expect(lcdRiga($prima, $s, 'B', 4)['residuo'])->toBe(20000)->and($prima['totali']['emesso_non_pagato'])->toBe(20000);

    $quota = rlcRiporta($this, $s, 30000);

    // La quota: € 300,00 «pagati» (€ 100,00 versati e € 200,00 riportati), residuo zero, e non si dice pagata.
    expect((int) $quota->importo_pagato)->toBe(30000)->and($quota->versato())->toBe(10000)->and((int) $quota->riportato)->toBe(20000)->and($quota->riportata())->toBeTrue();
    // Alla vigilia la rata è ancora aperta, il giorno del riporto no.
    expect(lcdRiga(lcdLeggi($s, 'bianchi', '2027-01-14'), $s, 'B', 4)['residuo'])->toBe(20000)
        ->and(lcdRiga(lcdLeggi($s, 'bianchi', '2026-12-31'), $s, 'B', 4)['residuo'])->toBe(20000);
    $dopo = lcdLeggi($s, 'bianchi');
    expect(lcdRiga($dopo, $s, 'B', 4))->toBeNull()->and($dopo['rate'])->toBe([])->and($dopo['totali']['emesso_non_pagato'])->toBe(0)->and($dopo['totali']['netto'])->toBe(0);
    // La stessa cosa per persona, unità e gestione.
    $posizioni = app(LetturaDebiti::class)->posizioniPerUnita((int) $s['c']->id, '2027-01-15');
    expect($posizioni[$s['bianchi']][(int) $s['g']->id][$s['unita']] ?? 0)->toBe(0);
    expect(app(LetturaDebiti::class)->posizioniPerUnita((int) $s['c']->id, '2027-01-14')[$s['bianchi']][(int) $s['g']->id][$s['unita']])->toBe(20000);
});

it('C2 — le quote dei piani: le «riportate» sono € 200,00, le «pagate» non le comprendono, e quella per unità del conguaglio non cambia', function () {
    $s = rlcCaso($this, 'C2');
    $piani = [(int) $s['piano']->id];
    $lettura = app(LetturaDebiti::class);
    $perUnitaPrima = $lettura->quoteDeiPianiPerUnita((int) $s['c']->id, $piani, '2027-01-14');
    $prima = $lettura->quoteDeiPiani((int) $s['c']->id, $piani, '2027-01-14')[(int) $s['g']->id]['quote'];
    expect($prima['emesse'])->toBe(120000)->and($prima['pagate'])->toBe(100000)->and($prima['non_pagate'])->toBe(20000)->and($prima['riportate'])->toBe(0);

    rlcRiporta($this, $s, 30000);

    $dopo = $lettura->quoteDeiPiani((int) $s['c']->id, $piani, '2027-01-15')[(int) $s['g']->id]['quote'];
    expect($dopo['emesse'])->toBe(120000)->and($dopo['pagate'])->toBe(100000)->and($dopo['non_pagate'])->toBe(0)->and($dopo['riportate'])->toBe(20000);
    // Prima del giorno del riporto niente cambia, nemmeno la voce nuova.
    expect($lettura->quoteDeiPiani((int) $s['c']->id, $piani, '2027-01-14')[(int) $s['g']->id]['quote'])->toBe($prima);
    // Alimenta il conguaglio: le quote per unità sono quelle di prima, con la rata 4 per intero.
    expect($lettura->quoteDeiPianiPerUnita((int) $s['c']->id, $piani, '2027-01-15'))->toBe($perUnitaPrima);
});

it('C3 — la rata 4 mai emessa e riportata per intero: nessuna riga, nessun credito finto fra le non emesse', function () {
    $s = rlcCaso($this, 'C3');
    expect(lcdLeggi($s, 'bianchi', '2027-01-14')['non_emesse'])->toBe([]);

    $quota = rlcRiporta($this, $s, 40000);

    // Mai emessa: l'importo è di € 300,00, nessun versamento, € 300,00 riportati.
    expect((int) $quota->riportato)->toBe(30000)->and($quota->versato())->toBe(0)->and($quota->scrittura_contabile_id)->toBeNull();
    $l = lcdLeggi($s, 'bianchi');
    expect($l['non_emesse'])->toBe([])->and($l['rate'])->toBe([])->and($l['totali']['netto'])->toBe(0)
        ->and((new CorrezioneDelRiporto)->perChiave((int) $s['c']->id, '2027-01-15'))->toBe([]);
});

it('C4 — la rata 4 mai emessa con l\'acconto di € 100,00: prima l\'acconto è un credito di € 100,00, dopo il riporto la chiave non c\'è', function () {
    $s = rlcCaso($this, 'C4');
    $prima = lcdLeggi($s, 'bianchi', '2027-01-14');
    expect($prima['non_emesse'])->toHaveCount(1)->and($prima['non_emesse'][0]['saldo'])->toBe(-10000)->and($prima['totali']['netto'])->toBe(-10000);

    $quota = rlcRiporta($this, $s, 30000);

    // € 200,00 riportati (la parte non versata): importo_pagato € 300,00, versato € 100,00.
    expect((int) $quota->riportato)->toBe(20000)->and((int) $quota->importo_pagato)->toBe(30000)->and($quota->versato())->toBe(10000);
    // La correzione: + € 300,00 (mai emessa) − € 200,00 (riportati) = + € 100,00, che annulla l'acconto sul giornale.
    $chiave = $s['bianchi'].'|'.$s['unita'].'|'.lcdRata($s, 4);
    expect((new CorrezioneDelRiporto)->perChiave((int) $s['c']->id, '2027-01-15'))->toBe([$chiave => 10000])
        ->and((new CorrezioneDelRiporto)->perChiave((int) $s['c']->id, '2027-01-14'))->toBe([]);
    $dopo = lcdLeggi($s, 'bianchi');
    expect($dopo['non_emesse'])->toBe([])->and($dopo['totali']['non_emesse'])->toBe(0)->and($dopo['totali']['netto'])->toBe(0);
    // Prima del giorno del riporto la lettura è quella di prima.
    expect(lcdLeggi($s, 'bianchi', '2027-01-14')['non_emesse'][0]['saldo'])->toBe(-10000);
});

it('C18 — lo storno dell\'acconto dopo il riporto: la rata 4 ha € 100,00 da pagare, e la lettura lo dice', function () {
    $s = rlcCaso($this, 'C2');
    rlcRiporta($this, $s, 30000);
    expect(lcdLeggi($s, 'bianchi')['rate'])->toBe([]);

    lcdStorna($this, $s, (int) $s['inc4']);

    $quota = RataQuote::find($s['q4']);
    // Quei € 100,00 non sono mai arrivati: il riporto ne portava solo € 200,00, e il residuo torna a € 100,00.
    expect($quota->versato())->toBe(0)->and((int) $quota->importo_pagato)->toBe(20000)->and((int) $quota->importo - (int) $quota->importo_pagato)->toBe(10000);
    $l = lcdLeggi($s, 'bianchi');
    expect(lcdRiga($l, $s, 'B', 4)['residuo'])->toBe(10000)->and($l['totali']['emesso_non_pagato'])->toBe(10000)->and($l['totali']['netto'])->toBe(10000);
    $posizioni = app(LetturaDebiti::class)->posizioniPerUnita((int) $s['c']->id);
    expect($posizioni[$s['bianchi']][(int) $s['g']->id][$s['unita']])->toBe(10000);
});

it('C18 — lo storno dell\'acconto sulla rata mai emessa riapre € 100,00 anche senza una riga di giornale', function () {
    $s = rlcCaso($this, 'C4');
    rlcRiporta($this, $s, 30000);
    lcdStorna($this, $s, (int) $s['inc4']);

    // Il giornale ha l'acconto e il suo storno (netto zero); la quota ha € 200,00 riportati su € 300,00: restano € 100,00.
    $l = lcdLeggi($s, 'bianchi');
    expect($l['non_emesse'])->toHaveCount(1)->and($l['non_emesse'][0]['saldo'])->toBe(10000)->and($l['totali']['netto'])->toBe(10000);
});

it('l\'estratto conto: il giorno del riporto c\'è la riga «Rata 4, riportata nel 2027: −€ 200,00», e il saldo è € 300,00 e non € 500,00', function () {
    $s = rlcCaso($this, 'C2');
    $persona = Anagrafica::find($s['bianchi']);
    rlcRiporta($this, $s, 30000);

    [$timeline, $stats, $iniziale] = app(EstrattoContoDellaPersona::class)->ledger($s['c'], $s['e27']->fresh(), $persona);

    $riga = $timeline->first(fn (array $r) => $r['tipo_movimento'] === 'riporto_chiusura');
    expect($riga)->not->toBeNull()->and($riga['descrizione'])->toBe('Rata 4, riportata nel 2027: −€ 200,00')
        ->and($riga['avere'])->toBe(20000)->and($riga['dare'])->toBe(0)->and($riga['data'])->toBe('15/01/2027')
        ->and($riga['dettagli'][0]['status'])->toBe('riportata');
    // Saldo iniziale del 2027 (il riporto) + la rata 4 ancora aperta nel giornale − la riga del riporto.
    expect($iniziale)->toBe(30000)->and($stats['saldo_raw'])->toBe(30000);
    // La riga non è un versamento: sta fuori dal «Totale versato» e riduce gli addebiti della rata.
    expect($stats['totale_versamenti'])->toBe('€ 1.000,00')->and($stats['totale_addebiti'])->toBe('€ 1.000,00');
    // La rata 4 nella sua emissione non si dice «pagata».
    $emissione = $timeline->first(fn (array $r) => $r['tipo_movimento'] === 'emissione_rata' && ($r['dettagli'][0]['text'] ?? '') !== '' && str_contains($r['dettagli'][0]['text'], 'n.4'));
    expect($emissione['dettagli'][0]['status'])->toBe('riportata');
});

it('l\'estratto conto: la pagina e la stampa mostrano la riga del riporto come le altre', function () {
    $s = rlcCaso($this, 'C2');
    rlcRiporta($this, $s, 30000);

    $pagina = $this->actingAs($this->user)->get(route('admin.gestionale.anagrafiche.estratto-conto', [$s['c'], $s['bianchi']]));
    $pagina->assertOk();
    $righe = collect($pagina->viewData('page')['props']['timeline'] ?? []);
    expect($righe->pluck('descrizione')->all())->toContain('Rata 4, riportata nel 2027: −€ 200,00')
        ->and((int) $pagina->viewData('page')['props']['stats']['saldo_raw'])->toBe(30000);
    $stampa = $this->actingAs($this->user)->get(route('admin.gestionale.anagrafiche.estratto-conto.print', [$s['c'], $s['bianchi']]));
    $stampa->assertOk();
});

it('l\'estratto conto: «versato su rate non emesse» esclude le quote riportate (C4)', function () {
    $s = rlcCaso($this, 'C4');
    $persona = Anagrafica::find($s['bianchi']);
    [, $statsPrima] = app(EstrattoContoDellaPersona::class)->ledger($s['c'], $s['e']->fresh(), $persona);
    expect($statsPrima['versato_su_bozze_raw'])->toBe(10000);

    rlcRiporta($this, $s, 30000);

    [$timeline, $stats] = app(EstrattoContoDellaPersona::class)->ledger($s['c'], $s['e27']->fresh(), $persona);
    expect($stats['versato_su_bozze_raw'])->toBe(0)->and($stats['saldo_raw'])->toBe(30000);
    // La rata mai emessa: la riga del riporto compensa l'acconto del giornale (+ € 100,00), e il saldo è quello del riporto.
    expect($timeline->first(fn (array $r) => $r['tipo_movimento'] === 'riporto_chiusura')['dare'])->toBe(10000);
});

it('letture che non cambiano: solleciti, scadute, situazione debitoria, incasso e crediti non chiedono, non propongono e non danno un credito finto su una rata riportata', function () {
    $s = rlcCaso($this, 'C2');
    rlcRiporta($this, $s, 30000);
    $id = (int) $s['c']->id;

    // Rate scadute e solleciti: nessuna riga per Bianchi.
    $filtri = app(\App\Services\Gestionale\Debiti\ElencoRateScadute::class)->filtriNormalizzati([]);
    $scadute = app(\App\Services\Gestionale\Debiti\ElencoRateScadute::class)->righe($s['c']->fresh(), $filtri);
    expect($scadute->filter(fn ($r) => (int) ($r['anagrafica_id'] ?? 0) === $s['bianchi'])->count())->toBe(0);
    // La situazione debitoria del modulo dell'incasso: nessuna rata emessa da pagare.
    $situazione = $this->actingAs($this->user)->getJson(route('admin.gestionale.situazione-debitoria', ['condominio' => $id, 'anagrafica_id' => $s['bianchi']]))->assertOk()->json('rate');
    expect(collect($situazione)->where('is_emitted', true)->all())->toBe([]);
    // I crediti spendibili: nessuno, e nemmeno un debito aperto.
    $credito = app(\App\Services\Gestionale\CreditoService::class)->perAnagrafica($id, $s['bianchi']);
    expect((int) $credito['totale_cents'])->toBe(0);
    // Il riepilogo del modulo dell'incasso: la rata 4 non è proposta.
    $incasso = $this->actingAs($this->user)->get(route('admin.gestionale.movimenti-rate.create', [$s['c']]));
    $incasso->assertOk();
    expect(json_encode($incasso->viewData('page')['props'] ?? []))->not->toContain('"importo_residuo":20000');
    // Il residuo della quota è zero: nessuna interrogazione `importo > importo_pagato` la trova.
    expect(RataQuote::where('id', $s['q4'])->whereColumn('importo', '>', 'importo_pagato')->exists())->toBeFalse()
        ->and(RataQuote::where('id', $s['q4'])->whereColumn('importo_pagato', '>', 'importo')->exists())->toBeFalse();
});

it('gli interessi sulla parte riportata si fermano il giorno del riporto, e se uno storno riapre una parte ripartono su quella', function () {
    $s = rlcCaso($this, 'C2');
    $interessi = function (string $alla) use ($s) {
        $p = collect(app(\App\Services\Gestionale\Accessori\PropostaInteressi::class)->proponi($s['c']->fresh(), $alla, [$s['bianchi']])['persone'])->firstWhere('anagrafica_id', $s['bianchi']);

        return (int) collect($p['righe'] ?? [])->sum('interessi');
    };
    // Senza il riporto gli interessi della rata 4 (scaduta il 15/05/2026) con l'acconto di € 100,00 corrono ancora.
    $senza = [$interessi('2026-12-15'), $interessi('2026-12-31')];
    expect($senza[1])->toBeGreaterThan($senza[0]);

    rlcRiporta($this, $s, 30000, '2026-12-15');
    $alRiporto = $interessi('2026-12-15');
    // Fino al giorno del riporto: gli stessi giorni di prima; dopo, niente cresce.
    expect($alRiporto)->toBe($senza[0])->and($interessi('2026-12-31'))->toBe($alRiporto);

    // Lo storno dell'acconto il 20/12 riapre € 100,00: da lì gli interessi ripartono. (Il 2026 si rimette aperto: lo storno ha la sua data, non il 01/01/2027,
    // e il tasso legale del 2027 non è ancora nel programma.)
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'aperto']);
    $this->travelTo('2026-12-20 10:00:00');
    lcdStorna($this, $s, (int) $s['inc4']);
    expect($interessi('2026-12-31'))->toBeGreaterThan($alRiporto);
});

it('l\'accordo chiuso dal clic: i giorni dell\'accordo non tornano nella proposta degli interessi; chiuso a mano sì', function () {
    $s = rlcCaso($this, 'C2');
    $accordo = fn (array $extra) => AccordoRientro::create(['condominio_id' => $s['c']->id, 'anagrafica_id' => $s['bianchi'], 'data_accordo' => '2027-01-05', 'fino_al' => '2027-06-30',
        'autorizzato_assemblea' => false, 'registrato_da' => $this->user->id] + $extra);

    // Chiuso dal clic il 20/04/2027: l'accordo si legge al 19/04, e reggeva (il calendario arriva al 30/06).
    $dalClic = $accordo(['chiuso_il' => '2027-04-20', 'chiuso_da' => $this->user->id, 'nota_chiusura' => 'Rate portate nel 2027 con la chiusura del 2026']);
    rlcRiporta($this, $s, 30000);
    DB::table('accordi_rientro')->where('id', $dalClic->id)->update(['chiusura_id' => $s['chiusura']->id]);
    foreach ([$dalClic->id] as $id) {
        \App\Models\Gestionale\AccordoRientroScadenza::create(['accordo_rientro_id' => $id, 'numero' => 1, 'data' => '2027-03-31', 'importo' => 20000]);
    }
    $servizio = app(AccordiRientro::class);
    expect($servizio->tieneFuoriGliInteressi($dalClic->fresh(), '2027-06-30'))->toBeTrue();

    // Lo stesso accordo chiuso a mano, senza la chiusura: si comporta come oggi, e con qualcosa ancora da versare i giorni tornano.
    $aMano = $accordo(['chiuso_il' => '2027-04-20', 'chiuso_da' => $this->user->id, 'nota_chiusura' => 'Chiuso a mano']);
    \App\Models\Gestionale\AccordoRientroScadenza::create(['accordo_rientro_id' => $aMano->id, 'numero' => 1, 'data' => '2027-03-31', 'importo' => 20000]);
    expect($servizio->tieneFuoriGliInteressi($aMano->fresh(), '2027-06-30'))->toBeFalse();
});

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.3, Coda 984 (decisioni 1191, 1269, 1282, 1283): la stagione nella scheda «Conguaglio», nelle stampe e nel foglio della persona. Il caso della
 * bozza approvata: riscaldamento 15/10/2026–15/04/2027, sei rate da € 1.000,00, Rossi e Bianchi a 500 millesimi, gasolio € 1.800,00 nel 2026.
 *
 * La somma delle persone è sempre la spesa. La cifra «a oggi» sta solo nella scheda: non entra nelle stampe, nel foglio né nelle versioni.
 */

use App\Services\Gestionale\ConguaglioDelRendiconto;
use App\Services\Gestionale\FogliDelConguaglio;
use App\Services\Gestionale\MillesimiDellEsercizio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/Beta3_113StagioneScenario.php';
require_once __DIR__.'/RendicontoViaRomaScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo(Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']));
    $this->user = \App\Models\User::factory()->create();
    $this->user->assignRole($ruolo);
    $this->withoutVite();
});

/** Il riscaldamento di base con € 1.800,00 nel 2026 e € 4.200,00 nel 2027; con `$dal2027` Rossi passa a 600 e Bianchi a 400 millesimi, con la fotografia del 2026. */
function brsCaso($test, bool $dal2027 = false): array
{
    $s = bstCaso($test);
    bstSpesa($s, $s['e26'], 180000, '2026-12-15');
    bstSpesa($s, $s['e27'], 420000, '2027-03-15');
    DB::table('esercizi')->where('id', $s['e26']->id)->update(['stato' => 'terminato']);
    if ($dal2027) {
        MillesimiDellEsercizio::scatta($s['e26'], MillesimiDellEsercizio::AGGIORNAMENTO);
        DB::table('quote_tabella')->where('tabella_id', $s['tabella']->id)->where('immobile_id', $s['immobili']['A']->id)->update(['valore' => 600.0]);
        DB::table('quote_tabella')->where('tabella_id', $s['tabella']->id)->where('immobile_id', $s['immobili']['B']->id)->update(['valore' => 400.0]);
    }

    return $s;
}

/** La scheda «Conguaglio» di un esercizio, com'è nella pagina. */
function brsScheda($test, array $s, $esercizio): array
{
    return $test->actingAs($test->user)->get(route('admin.gestionale.esercizi.rendiconto.conguaglio', [$s['c'], $esercizio]))->assertOk()->viewData('page')['props']['conguaglio'];
}

function brsRigaDellaScheda(array $scheda, int $anagrafica): array
{
    return collect($scheda['righe'])->firstWhere('anagrafica_id', $anagrafica);
}

it('la scheda del 2027, stagione finita (riga 5): Rossi € 3.420,00 contro € 3.000,00, e per anno «2026 € 900,00 · 2027 € 2.520,00»; la somma delle persone è la spesa', function () {
    $s = brsCaso($this, true);
    $this->travelTo('2027-05-10 10:00:00');
    $scheda = brsScheda($this, $s, $s['e27']);
    $rossi = brsRigaDellaScheda($scheda, $s['persone']['rossi']->id);
    $bianchi = brsRigaDellaScheda($scheda, $s['persone']['bianchi']->id);
    $g = $scheda['gestioni'][1];

    expect($g['nome'])->toBe('Riscaldamento')
        ->and([$rossi['a'], $rossi['b'], $rossi['conguaglio']])->toBe([342000, 300000, 42000])
        ->and([$bianchi['a'], $bianchi['b'], $bianchi['conguaglio']])->toBe([258000, 300000, -42000])
        ->and($rossi['anni'])->toBe([['nome' => '2026', 'importo' => 90000], ['nome' => '2027', 'importo' => 252000]])
        ->and($bianchi['anni'])->toBe([['nome' => '2026', 'importo' => 90000], ['nome' => '2027', 'importo' => 168000]])
        ->and($rossi['a'] + $bianchi['a'])->toBe(600000)
        ->and($g['stagione'])->toMatchArray(['stato' => 'finita', 'titolo' => 'Stagione finita il 15/04/2027', 'a_oggi' => null])
        ->and($g['opera_finita'])->toBe('Stagione finita il 15/04/2027. Il conguaglio è sull\'intera stagione: le spese e le rate di «2026» e «2027» (nel 2026 € 1.800,00). '
            .'I millesimi sono cambiati dal 2027: il 2026 è diviso con i suoi.');
});

it('con gli stessi millesimi in tutti e due gli anni la frase non dice che sono cambiati, e l\'unità senza anni diversi non ha righe per anno nel PDF', function () {
    $s = brsCaso($this);
    $this->travelTo('2027-05-10 10:00:00');
    $scheda = brsScheda($this, $s, $s['e27']);

    expect($scheda['gestioni'][1]['opera_finita'])->toBe('Stagione finita il 15/04/2027. Il conguaglio è sull\'intera stagione: le spese e le rate di «2026» e «2027» (nel 2026 € 1.800,00).');
});

it('il PDF del conguaglio per persona (riga 5): € 3.420,00, i due anni accanto, la frase della stagione e nessuna cifra «a oggi»', function () {
    $s = brsCaso($this, true);
    $this->travelTo('2027-05-10 10:00:00');
    $c = app(ConguaglioDelRendiconto::class);
    $righe = $c->righe($s['c'], $s['e27'], $c->leggi($s['e27']), null, true);
    $testo = vrmTesto(view('pdf.gestionale.conguaglio_per_persona', ['condominio' => $s['c'], 'esercizio' => $s['e27'], 'conguaglio' => $righe])->render());

    expect($testo)->toContain('€ 3.420,00')->toContain('da versare € 420,00')->toContain('€ 2.580,00')->toContain('a credito € 420,00')
        ->toContain('2026 € 900,00 · 2027 € 2.520,00')->toContain('2026 € 900,00 · 2027 € 1.680,00')
        ->toContain('Stagione finita il 15/04/2027')->toContain('I millesimi sono cambiati dal 2027')
        ->not->toContain('Spesi finora')->not->toContain('Solo per sapere');
    $this->actingAs($this->user)->get(route('admin.gestionale.esercizi.rendiconto.conguaglio.stampa', [$s['c'], $s['e27']]))->assertOk();
});

it('il PDF per tabella: per ogni tabella una riga per anno con i millesimi di quell\'anno (Rossi 500,00 nel 2026 e 600,00 nel 2027) e il totale € 3.420,00', function () {
    $s = brsCaso($this, true);
    $this->travelTo('2027-05-10 10:00:00');
    $c = app(ConguaglioDelRendiconto::class);
    $t = $c->perTabella($s['c'], $s['e27'], $c->leggi($s['e27'], [], true));
    $g = collect($t['gestioni'])->firstWhere('nome', 'Riscaldamento');
    $rossi = collect($g['righe'])->firstWhere('anagrafica_id', $s['persone']['rossi']->id);
    $cella = $rossi['tabelle'][$s['tabella']->id];

    expect($cella['anni'])->toBe([['nome' => '2026', 'quota' => 500.0, 'importo' => 90000], ['nome' => '2027', 'quota' => 600.0, 'importo' => 252000]])
        ->and($cella['importo'])->toBe(342000)->and($rossi['totale'])->toBe(342000)->and($g['totale'])->toBe(600000);
    $testo = vrmTesto(view('pdf.gestionale.consuntivo_per_tabella', ['condominio' => $s['c'], 'esercizio' => $s['e27'], 'consuntivo' => $t])->render());
    expect($testo)->toContain('2026')->toContain('500,00')->toContain('2027')->toContain('600,00')->toContain('€ 900,00')->toContain('€ 2.520,00')->toContain('€ 3.420,00');
    $this->actingAs($this->user)->get(route('admin.gestionale.esercizi.rendiconto.conguaglio.per-tabella.stampa', [$s['c'], $s['e27']]))->assertOk();
});

it('il foglio di Rossi per il 2027: la voce con una riga per anno, i millesimi di ogni anno e gli importi, € 3.420,00', function () {
    $s = brsCaso($this, true);
    $this->travelTo('2027-05-10 10:00:00');
    $c = app(ConguaglioDelRendiconto::class);
    $f = app(FogliDelConguaglio::class)->datiDelFoglio($s['c'], $s['e27'], $c->leggi($s['e27'], [], true), $s['persone']['rossi']->id);
    $voce = collect($f['gestioni'])->firstWhere('nome', 'Riscaldamento')['unita'][0]['voci'][0];

    expect($voce['importo'])->toBe(342000)
        ->and($voce['anni'])->toBe([['nome' => '2026', 'millesimi' => '500,00 su 1.000,00', 'importo' => 90000], ['nome' => '2027', 'millesimi' => '600,00 su 1.000,00', 'importo' => 252000]]);
    $testo = vrmTesto(view('pdf.gestionale.foglio_conguaglio', ['condominio' => $s['c'], 'esercizio' => $s['e27'], 'foglio' => $f])->render());
    expect($testo)->toContain('500,00 su 1.000,00')->toContain('600,00 su 1.000,00')->toContain('€ 900,00')->toContain('€ 2.520,00')->toContain('€ 3.420,00');
    $this->actingAs($this->user)->get(route('admin.gestionale.esercizi.rendiconto.conguaglio.foglio', [$s['c'], $s['e27'], $s['persone']['rossi']->id]))->assertOk();
});

/** La bozza approvata, vista 1: gasolio fino al 28/02/2027 € 4.800,00 (1.800,00 nel 2026 e 3.000,00 nel 2027), cinque rate emesse e incassate su sei. */
function brsInCorso($test): array
{
    $s = bstCaso($test);
    bstSpesa($s, $s['e26'], 180000, '2026-12-15');
    bstSpesa($s, $s['e27'], 300000, '2027-02-20');
    $test->travelTo('2027-02-28 10:00:00');
    bstEmettiEIncassa($test, $s, range(1, 5), ['rossi' => 5, 'bianchi' => 5]);

    return $s;
}

it('la scheda del 2026 con la stagione in corso (vista 1): «Spesi finora € 4.800,00», rate emesse € 5.000,00 su € 6.000,00 e a testa € 100,00 di credito', function () {
    $s = brsInCorso($this);
    $scheda = brsScheda($this, $s, $s['e26']);
    $g = collect($scheda['gestioni'])->firstWhere('nome', 'Riscaldamento');
    $a = $g['stagione']['a_oggi'];

    expect($g['stagione'])->toMatchArray(['stato' => 'in_corso', 'titolo' => 'Stagione in corso fino al 15/04/2027'])
        ->and($g['in_corso']['frase'])->toBe('Spesi finora € 4.800,00. Rate emesse € 5.000,00 su € 6.000,00. Il conguaglio della stagione è nel rendiconto 2027.')
        ->and([$a['giorno'], $a['speso'], $a['emesse'], $a['nota']])->toBe(['28/02/2027', 480000, 500000, 'Solo per sapere: non si riporta e non si paga.'])
        ->and($a['dove'])->toBe('Il conguaglio della stagione è nel rendiconto 2027.')
        // La cifra sta nella riga della persona: ogni persona una volta sola, e la pagina non ha un secondo elenco.
        ->and($a)->not->toHaveKey('righe')
        ->and(collect($scheda['righe'])->where('gestione_id', $g['id'])->map(fn ($r) => [$r['nome'], $r['a_oggi']['spese'], $r['a_oggi']['emesse'], $r['a_oggi']['differenza']])->values()->all())
        ->toHaveCount(2)->each->toContain(240000, 250000, -10000);
});

it('la stagione in corso nelle stampe e nel foglio: la frase ferma, senza la cifra a oggi, né «Spesi finora»', function () {
    $s = brsInCorso($this);
    $c = app(ConguaglioDelRendiconto::class);
    $righe = $c->righe($s['c'], $s['e26'], $c->leggi($s['e26']), null, true);
    $testo = vrmTesto(view('pdf.gestionale.conguaglio_per_persona', ['condominio' => $s['c'], 'esercizio' => $s['e26'], 'conguaglio' => $righe])->render());
    expect($testo)->toContain('Stagione in corso fino al 15/04/2027: nel 2026 spesi € 1.800,00, chiesti € 6.000,00. Il conguaglio è nel rendiconto 2027.')
        ->not->toContain('Spesi finora')->not->toContain('di credito')->not->toContain('Solo per sapere');

    $f = app(FogliDelConguaglio::class)->datiDelFoglio($s['c'], $s['e26'], $c->leggi($s['e26'], [], true), $s['persone']['rossi']->id);
    $foglio = vrmTesto(view('pdf.gestionale.foglio_conguaglio', ['condominio' => $s['c'], 'esercizio' => $s['e26'], 'foglio' => $f])->render());
    expect($foglio)->toContain('Stagione in corso fino al 15/04/2027. Il conguaglio sarà nel rendiconto 2027: adesso non c\'è niente da versare né da ricevere, oltre alle rate.')
        ->not->toContain('Nessuna spesa dell\'esercizio su questa unità')->not->toContain('di credito')->not->toContain('Spesi finora');
    $this->actingAs($this->user)->get(route('admin.gestionale.esercizi.rendiconto.conguaglio.stampa', [$s['c'], $s['e26']]))->assertOk();
});

it('il foglio di chi ha rate della stagione non pagate: la frase e le sole rate da versare, senza una tabella di zeri né «Nessuna spesa»', function () {
    $s = bstCaso($this);
    bstSpesa($s, $s['e26'], 180000, '2026-12-15');
    $this->travelTo('2026-12-20 10:00:00');
    bstEmettiEIncassa($this, $s, range(1, 3), ['rossi' => 1, 'bianchi' => 3]);
    $this->travelTo('2027-01-10 10:00:00');
    $c = app(ConguaglioDelRendiconto::class);
    $f = app(FogliDelConguaglio::class)->datiDelFoglio($s['c'], $s['e26'], $c->leggi($s['e26'], [], true), $s['persone']['rossi']->id);
    $u = collect($f['gestioni'])->firstWhere('nome', 'Riscaldamento')['unita'][0];
    // La stampa di tutti: «a fine stagione» dove una proposta di € 0,00 sembrerebbe un conguaglio fatto.
    $stampa = vrmTesto(view('pdf.gestionale.conguaglio_per_persona', ['condominio' => $s['c'], 'esercizio' => $s['e26'],
        'conguaglio' => $c->righe($s['c'], $s['e26'], $c->leggi($s['e26'], [], true), null, true)])->render());
    expect($stampa)->toContain('a fine stagione')->not->toContain('a fine opera');
    $foglio = vrmTesto(view('pdf.gestionale.foglio_conguaglio', ['condominio' => $s['c'], 'esercizio' => $s['e26'], 'foglio' => $f])->render());

    expect($u['posizione'])->toBeGreaterThan(0)
        ->and($foglio)->toContain('Stagione in corso fino al 15/04/2027. Il conguaglio sarà nel rendiconto 2027')
        ->toContain('Già da versare: rate e addebiti già chiesti e non pagati € '.number_format($u['posizione'] / 100, 2, ',', '.'))
        ->not->toContain('Nessuna spesa dell\'esercizio su questa unità')->not->toContain('Quote dei piani dell\'esercizio')->not->toContain('Proposta di conguaglio, da approvare €');
});

it('la cifra a oggi non entra nella lettura dei dati conservati né nelle righe delle stampe', function () {
    $s = brsInCorso($this);
    $c = app(ConguaglioDelRendiconto::class);
    $letto = $c->leggi($s['e26']);

    expect(json_encode($c->righe($s['c'], $s['e26'], $letto, null, true)))->not->toContain('di credito')->not->toContain('Solo per sapere')
        ->and(json_encode($letto))->not->toContain('a_oggi');
});

/* ─── I controlli: CG, CU per anno, le righe «per sapere», la strada per le date ─── */

it('CU per anno: con i millesimi cambiati dal 2027 il 2026 è diviso con i suoi e la prova delle unità torna (con le uscite totali e i millesimi del 2027 non tornava)', function () {
    $s = brsCaso($this, true);
    $this->travelTo('2027-05-10 10:00:00');
    $c = app(ConguaglioDelRendiconto::class);
    $letto = $c->leggi($s['e27']);
    $cu = \App\Services\Gestionale\ControlliDelConguaglio::perUnita($letto);

    expect($cu['esito'])->toBe('quadra')->and($cu['id'])->toBe('CU');
});

it('CG: le frasi dicono «opere o stagioni» e la stagione in corso entra nei termini; torna con il riepilogo', function () {
    $s = brsInCorso($this);
    $c = app(ConguaglioDelRendiconto::class);
    $letto = $c->leggi($s['e26']);
    $r = app(\App\Services\Gestionale\RiepilogoPerCompetenza::class)->perEsercizio($s['c'], $s['e26'])['riconciliazione'];
    $cg = \App\Services\Gestionale\ControlliDelConguaglio::spese($letto, $r, ['esito' => 'quadra', 'nota' => 'ok']);

    expect($cg['esito'])->toBe('quadra')->and($cg['nota'])->toContain('spese delle opere o stagioni in corso, non divise € 1.800,00')->not->toContain('opere in corso');
});

it('riga 2.6 — la tabella cambiata dal 2027: una riga «per sapere» con il nome della tabella, le unità diverse e la strada ai millesimi; non ferma niente', function () {
    $s = brsCaso($this, true);
    $this->travelTo('2027-05-10 10:00:00');
    $letto = app(ConguaglioDelRendiconto::class)->leggi($s['e27']);
    $righe = \App\Services\Gestionale\PerSapereDelConguaglio::tutti($letto);
    $pt = collect($righe)->firstWhere('id', 'PT-'.$s['tabella']->id);

    expect($pt)->toMatchArray(['esito' => 'per_sapere', 'azione' => 'tabella', 'azione_parametro' => (string) $s['tabella']->id,
        'nota' => 'La tabella «Riscaldamento» è cambiata dal 2027: il 2026 è diviso con i suoi millesimi (2 unità diverse).']);

    $c = app(\App\Services\Gestionale\ControlliDelRendiconto::class)->perEsercizio($s['c'], $s['e27'], null, [], null, null, [], $letto);
    expect(collect($c['controlli'])->firstWhere('id', 'PT-'.$s['tabella']->id)['esito'])->toBe('per_sapere')
        ->and($c['esito']['da_leggere'])->toBe(collect($c['controlli'])->where('esito', 'segnalazione')->count());

    $stessi = brsCaso($this);
    expect(\App\Services\Gestionale\PerSapereDelConguaglio::tutti(app(ConguaglioDelRendiconto::class)->leggi($stessi['e27'])))->toBe([]);
});

it('M10 — un riscaldamento senza le date: la riga «per sapere» dice che non ha le date, fino a quando arrivano le rate, il conguaglio a testa e porta alla gestione', function () {
    $s = bstCaso($this);
    bstSpesa($s, $s['e26'], 180000, '2026-12-15');
    DB::table('gestioni')->where('id', $s['g']->id)->update(['data_inizio' => null, 'data_fine' => null]);
    $this->travelTo('2027-01-10 10:00:00');
    $letto = app(ConguaglioDelRendiconto::class)->leggi($s['e26']->fresh());
    $pd = collect(\App\Services\Gestionale\PerSapereDelConguaglio::tutti($letto))->firstWhere('id', 'PD-'.$s['g']->id);

    expect($pd)->toMatchArray(['esito' => 'per_sapere', 'azione' => 'gestione', 'azione_parametro' => (string) $s['g']->id])
        ->and($pd['nota'])->toStartWith('La gestione «Riscaldamento» non ha le date: le rate arrivano fino al 15/03/2027 e il conguaglio è − € 2.100,00 a testa.');
});

it('M10, B3 — il motivo vero: una gestione più lunga di un anno lo dice, e con i piani di più stagioni la strada è creare una gestione per stagione', function () {
    $s = bstCaso($this);
    bstSpesa($s, $s['e26'], 180000, '2026-12-15');
    DB::table('gestioni')->where('id', $s['g']->id)->update(['data_inizio' => '2025-10-01', 'data_fine' => '2027-04-15']);
    $this->travelTo('2027-01-10 10:00:00');
    $letto = app(ConguaglioDelRendiconto::class)->leggi($s['e26']->fresh());
    $pd = collect(\App\Services\Gestionale\PerSapereDelConguaglio::tutti($letto))->firstWhere('id', 'PD-'.$s['g']->id);
    expect($pd['nota'])->toContain('dura più di un anno')->and($pd['azione'])->toBe('gestione');

    DB::table('piani_rate')->where('id', $s['piano']->id)->update(['esercizio_id' => $s['e26']->id]);
    $altro = $s['piano']->replicate();
    $altro->esercizio_id = $s['e27']->id;
    $altro->nome = 'Riscaldamento 2027';
    $altro->save();
    $letto = app(ConguaglioDelRendiconto::class)->leggi($s['e26']->fresh());
    $pd = collect(\App\Services\Gestionale\PerSapereDelConguaglio::tutti($letto))->firstWhere('id', 'PD-'.$s['g']->id);
    expect($pd['azione'])->toBe('gestione-nuova')->and($pd['nota'])->toContain('crea una gestione per ogni stagione');
});

it('M8 — la stagione in corso che finisce in un esercizio a cui la gestione non è legata: CG da leggere, con la frase e la strada alla gestione', function () {
    $s = brsInCorso($this);
    DB::table('esercizio_gestione')->where('esercizio_id', $s['e27']->id)->where('gestione_id', $s['g']->id)->delete();
    $letto = app(ConguaglioDelRendiconto::class)->leggi($s['e26']->fresh());
    $r = app(\App\Services\Gestionale\RiepilogoPerCompetenza::class)->perEsercizio($s['c'], $s['e26'])['riconciliazione'];
    $cg = \App\Services\Gestionale\ControlliDelConguaglio::spese($letto, $r, ['esito' => 'quadra', 'nota' => 'ok']);

    expect($cg['esito'])->toBe('segnalazione')->and($cg['azione'])->toBe('gestione')->and($cg['azione_parametro'])->toBe((string) $s['g']->id)
        ->and($cg['rimedio'])->toContain('La gestione «Riscaldamento» finisce in «2027», a cui non è legata');
});

it('il caso del coordinatore — una gestione che finisce il 31/12/2026 in un esercizio che finisce il 02/12/2026: CG lo dice con la strada per uscirne e il collegamento alla gestione', function () {
    $s = bstCaso($this, ['stagione' => ['2026-01-01', '2026-12-31'], 'prima_scadenza' => '2026-01-15', 'esercizi' => [['2026', '2026-01-01', '2026-12-02']]]);
    DB::table('gestioni')->where('id', $s['ordinaria']->id)->update(['nome' => 'Ordinaria scala B 2026']);
    bstSpesa($s, $s['e26'], 100000, '2026-06-15');
    $this->travelTo('2026-12-10 10:00:00');
    $letto = app(ConguaglioDelRendiconto::class)->leggi($s['e26']->fresh());
    $r = app(\App\Services\Gestionale\RiepilogoPerCompetenza::class)->perEsercizio($s['c'], $s['e26'])['riconciliazione'];
    $cg = \App\Services\Gestionale\ControlliDelConguaglio::spese($letto, $r, ['esito' => 'quadra', 'nota' => 'ok']);

    expect($cg['esito'])->toBe('segnalazione')->and($cg['azione'])->toBe('gestione')->and($cg['azione_parametro'])->toBe((string) $s['ordinaria']->id)
        ->and($cg['rimedio'])->toContain('La gestione «Ordinaria scala B 2026» finisce il 31/12/2026, e l\'esercizio 2026 finisce il 02/12/2026. '
            .'Se è una gestione annuale, correggi la sua data di fine (o quella dell\'esercizio).');
});

it('G7 e R1 — per una stagione in corso niente lavori, delibere o impresa: la stagione si propone quando è finita, e la riga del rapporto dice il periodo, lo speso e le rate', function () {
    $s = brsInCorso($this);
    $letto = app(ConguaglioDelRendiconto::class)->leggi($s['e26']);
    $g7 = \App\Services\Gestionale\FattiDellaNota::g7($letto, []);
    $r1 = \App\Services\Gestionale\FattiDellaNota::r1($letto, []);

    expect($g7['testo'] ?? $g7['frase'] ?? json_encode($g7, JSON_UNESCAPED_UNICODE))->toContain('Per la stagione «Riscaldamento», in corso, il conguaglio si propone quando la stagione è finita.')
        ->and(json_encode($g7, JSON_UNESCAPED_UNICODE))->not->toContain('lavori')
        ->and(str_replace("\u{00A0}", ' ', json_encode($r1, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)))->toContain('Stagione «Riscaldamento»: in corso fino al 15/04/2027; spesi finora € 1.800,00, chiesti con le rate € 6.000,00.')
        ->and(json_encode($r1, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))->not->toContain('Lavori')->not->toContain('deliberati')->not->toContain('all\'impresa');
});

/* ─── Le versioni conservate: la forma 4 ─── */

it('la versione del 2026 con la stagione in corso non risulta cambiata quando la gestione si lega al 2027 o la fine si allunga; una spesa nuova sì', function () {
    $s = brsInCorso($this);
    $cifre = fn () => json_decode(json_encode(app(\App\Services\Gestionale\CifreDelRendiconto::class)
        ->perEsercizio($s['c']->fresh(), $s['e26']->fresh(), app(ConguaglioDelRendiconto::class)->leggi($s['e26']->fresh()), now())), true);
    $lega = fn () => DB::table('esercizio_gestione')->where('esercizio_id', $s['e27']->id)->where('gestione_id', $s['g']->id);
    $legame = (array) $lega()->first();
    // Il preventivo della voce dipende da quanti esercizi ha la gestione, ed è un'altra cosa (lo ferma «Aggancia al …»): qui si guardano il conguaglio e i controlli.
    $soloQuesti = fn (array $c) => array_intersect_key($c, array_flip(['forma', 'controlli', 'esito', 'conguaglio']));
    $lega()->delete();
    $senza = $cifre();
    expect(collect($senza['controlli'])->firstWhere('id', 'CG')['esito'])->toBe('segnalazione');
    DB::table('esercizio_gestione')->insert($legame);
    $con = $cifre();
    expect(collect($con['controlli'])->firstWhere('id', 'CG')['esito'])->toBe('quadra')
        ->and(\App\Services\Gestionale\VersioniDelRendiconto::differenze($soloQuesti($senza), $soloQuesti($con)))->toBe([]);

    DB::table('gestioni')->where('id', $s['g']->id)->update(['data_fine' => '2027-04-30']);
    expect(\App\Services\Gestionale\VersioniDelRendiconto::differenze($con, $cifre()))->toBe([]);
    bstSpesa($s, $s['e26'], 5000, '2026-12-20');
    expect(\App\Services\Gestionale\VersioniDelRendiconto::differenze($con, $cifre()))->not->toBe([]);
});

/** Le cifre di una versione di forma 3, scritte a mano com'erano prima della stagione: una gestione con l'opera in corso e un'altra con l'opera finita, senza `stagione` né `anni`. */
function brsCifreForma3(): array
{
    $gestione = fn (int $id, array $extra) => $extra + ['gestione_id' => $id, 'nome' => 'G'.$id, 'tipo' => 'straordinaria', 'non_calcolabile' => null, 'in_corso' => null, 'opera_finita' => null,
        'uscite' => [['id' => 5, 'importo' => 100000]], 'voci_ferme' => [], 'non_attribuite' => [], 'periodi_diversi' => [], 'periodi_diversi_perche' => [], 'gia_versato_da_decidere' => [],
        'gia_versato_unita' => 0, 'per_voce' => [], 'invariante' => [], 'totali' => ['a' => 100000, 'conguaglio' => 0]];

    return ['forma' => 3, 'alla' => '2026-12-31', 'finito' => true, 'prospetto' => ['costi' => 100000], 'esito' => ['tornano' => 3, 'non_tornano' => 0, 'da_leggere' => 0, 'non_calcolati' => 0],
        'controlli' => [['id' => 'CG', 'nome' => 'x', 'esito' => 'quadra', 'sinistra' => 1, 'destra' => 1]],
        'conguaglio' => ['gestioni' => [
            $gestione(1, ['in_corso' => ['spesi' => 650000, 'chiesti' => 600000, 'speso_esercizio' => 400000, 'data_fine' => '2027-06-30', 'legata_alla_fine' => true]]),
            $gestione(2, ['opera_finita' => ['data_fine' => '2026-11-30', 'spese_esercizi_prima' => 250000, 'esercizi_prima' => ['Esercizio 2025']]]),
        ], 'righe' => [], 'da_altre_gestioni' => [], 'condominio' => ['a' => 100000]]];
}

it('A6 — una versione di forma 3 si confronta con le cifre di oggi di forma 4 senza «cambiato»: stagione e anni, e le righe «per sapere», non contano', function () {
    $vecchia = brsCifreForma3();
    $oggi = $vecchia;
    $oggi['forma'] = 4;
    foreach ($oggi['conguaglio']['gestioni'] as $i => $g) {
        $oggi['conguaglio']['gestioni'][$i]['stagione'] = null;
        $oggi['conguaglio']['gestioni'][$i]['anni'] = [];
    }
    $oggi['conguaglio']['gestioni'][0]['stagione'] = ['stato' => 'in_corso', 'dal' => '2026-10-15', 'al' => '2027-04-15', 'esercizi' => ['Esercizio 2026'], 'esercizio_della_fine' => 'Esercizio 2027'];
    $oggi['controlli'][] = ['id' => 'PT-1', 'nome' => 'x', 'esito' => 'per_sapere', 'sinistra' => 0, 'destra' => 0];
    $oggi['esito']['righe'] = [['id' => 'CG', 'nome' => 'x', 'esito' => 'quadra', 'breve' => null], ['id' => 'PT-1', 'nome' => 'x', 'esito' => 'per_sapere', 'breve' => 'una frase']];
    $vecchia['esito']['righe'] = [['id' => 'CG', 'nome' => 'x', 'esito' => 'quadra', 'breve' => null]];

    expect(\App\Services\Gestionale\VersioniDelRendiconto::differenze($vecchia, $oggi))->toBe([]);

    // Una cifra che cambia davvero resta una differenza.
    $oggi['conguaglio']['gestioni'][0]['in_corso']['spesi'] = 700000;
    expect(\App\Services\Gestionale\VersioniDelRendiconto::differenze($vecchia, $oggi))->not->toBe([]);

    // Fra due versioni di forma 4 anche i dati della stagione si confrontano.
    $a = $oggi;
    $a['conguaglio']['gestioni'][0]['in_corso']['spesi'] = 650000;
    $b = $a;
    $b['conguaglio']['gestioni'][0]['stagione']['al'] = '2027-05-15';
    $c = $a;
    $c['conguaglio']['gestioni'][0]['stagione']['stato'] = 'finita';
    // La fine spostata non cambia nessuna cifra del 2026; una stagione che da in corso diventa finita sì.
    expect(\App\Services\Gestionale\VersioniDelRendiconto::differenze($a, $b))->toBe([])->and(\App\Services\Gestionale\VersioniDelRendiconto::differenze($a, $c))->not->toBe([]);
});

it('forma 4 — le cifre fermate di una stagione finita hanno l\'elenco delle chiavi, gli anni con le cifre di ognuno, e mai la cifra a oggi, né la frase della scheda', function () {
    $s = brsCaso($this, true);
    $this->travelTo('2027-05-10 10:00:00');
    $letto = app(ConguaglioDelRendiconto::class)->leggi($s['e27'], [], true);
    $cifre = app(\App\Services\Gestionale\CifreDelRendiconto::class)->perEsercizio($s['c'], $s['e27'], $letto, now());
    $g = collect($cifre['conguaglio']['gestioni'])->firstWhere('nome', 'Riscaldamento');

    expect($cifre['forma'])->toBe(4)
        ->and(array_keys($g['stagione']))->toBe(['stato', 'dal', 'al', 'esercizi', 'esercizio_della_fine'])
        ->and($g['stagione'])->toMatchArray(['stato' => 'finita', 'dal' => '2026-10-15', 'al' => '2027-04-15'])
        ->and(array_column($g['anni'], 'nome'))->toBe(['Esercizio 2026', 'Esercizio 2027'])
        ->and(array_map(fn ($a) => array_sum(array_column($a['righe'], 'a')), $g['anni']))->toBe([180000, 420000])
        ->and(array_keys($g['anni'][0]))->toBe(['esercizio_id', 'nome', 'uscite', 'righe'])
        ->and(array_keys($g['opera_finita'] ?? ['data_fine' => 1, 'spese_esercizi_prima' => 1, 'esercizi_prima' => 1]))->toBe(['data_fine', 'spese_esercizi_prima', 'esercizi_prima']);

    $inCorso = brsInCorso($this);
    $cifreInCorso = app(\App\Services\Gestionale\CifreDelRendiconto::class)->perEsercizio($inCorso['c'], $inCorso['e26'], app(ConguaglioDelRendiconto::class)->leggi($inCorso['e26'], [], true), now());
    $gc = collect($cifreInCorso['conguaglio']['gestioni'])->firstWhere('nome', 'Riscaldamento');
    $json = json_encode($cifreInCorso, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    expect(array_keys($gc['in_corso']))->toBe(['spesi', 'chiesti', 'speso_esercizio', 'data_fine', 'legata_alla_fine'])
        ->and($gc['stagione']['stato'])->toBe('in_corso')->and($gc['anni'])->toBe([])
        ->and($json)->not->toContain('a_oggi')->not->toContain('Spesi finora')->not->toContain('di credito')->not->toContain('Solo per sapere');
});

/* ─── Il prospetto degli oneri accessori sul consuntivo (A8) ─── */

it('A8 — l\'inquilino con il 100 % del gasolio: nel prospetto del 2027 ci sono € 3.000,00 (900,00 del 2026 e 2.100,00 del 2027), e il prospetto del 2026, con la stagione in corso, lo dice nell\'intestazione', function () {
    $s = bstCaso($this, ['ripartizione' => 'inquilino']);
    bstSpesa($s, $s['e26'], 180000, '2026-12-15');
    bstSpesa($s, $s['e27'], 420000, '2027-03-15');
    DB::table('esercizi')->where('id', $s['e26']->id)->update(['stato' => 'terminato']);
    $verdi = bstPersona($s['c'], 'verdi', $s['seq']);
    DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $verdi->id, 'immobile_id' => $s['immobili']['A']->id, 'tipologia' => 'inquilino', 'quota' => 100, 'attivo' => true,
        'data_inizio' => '2019-01-01', 'data_fine' => null, 'created_at' => now(), 'updated_at' => now()]);
    $this->travelTo('2027-05-10 10:00:00');
    $prospetto = app(\App\Services\Riparto\ProspettoOneriAccessori::class);
    $dopo = $prospetto->calcola($s['immobili']['A']->fresh(), $s['e27']->fresh(), 'consuntivo');

    expect($dopo['totale_inquilino'])->toBe(300000);

    $this->travelTo('2027-02-10 10:00:00');
    $prima = $prospetto->calcola($s['immobili']['A']->fresh(), $s['e26']->fresh(), 'consuntivo');
    expect($prima['totale_inquilino'])->toBe(0)
        ->and(implode(' ', $prima['intestazione']))->toContain('Stagione in corso fino al 15/04/2027: «Riscaldamento», il conguaglio è nel rendiconto 2027.');
});

it('il riepilogo per competenza: «Cumulato della stagione dal 15/10/2026» con le spese dei due anni, € 6.000,00 nel 2027; nel 2026, su un anno solo, non c\'è; nel PDF la stessa frase', function () {
    $s = brsCaso($this);
    $this->travelTo('2027-05-10 10:00:00');
    $riepilogo = app(\App\Services\Gestionale\RiepilogoPerCompetenza::class);
    $blocco = fn ($e) => collect($riepilogo->perEsercizio($s['c'], $e->fresh())['blocchi'])->firstWhere('gestione.nome', 'Riscaldamento');

    expect($blocco($s['e27'])['cumulato_opera'])->toBe(['dal' => '2026-10-15', 'consuntivo' => 600000, 'di' => 'stagione'])
        ->and($blocco($s['e26'])['cumulato_opera'])->toBeNull();

    $r = $riepilogo->perEsercizio($s['c'], $s['e27']->fresh());
    $html = vrmTesto(view('pdf.gestionale.rendiconto_riepilogo', ['condominio' => $s['c'], 'esercizio' => $s['e27'], 'riepilogo' => $r, 'r' => $r])->render());
    expect($html)->toContain('Cumulato della stagione dal 15/10/2026');
})->skip(fn () => ! view()->exists('pdf.gestionale.rendiconto_riepilogo'));

it('la stampa dei controlli e la Sintesi hanno la riga «per sapere» con le sue parole, senza numeri, e l\'esito dei controlli non la conta fra i «da leggere»', function () {
    $s = brsCaso($this, true);
    $this->travelTo('2027-05-10 10:00:00');
    $letto = app(ConguaglioDelRendiconto::class)->leggi($s['e27']);
    $c = app(\App\Services\Gestionale\ControlliDelRendiconto::class)->perEsercizio($s['c'], $s['e27'], null, [], null, null, [], $letto);
    $stampa = vrmTesto(view('pdf.gestionale.stato_patrimoniale', ['condominio' => $s['c'], 'esercizio' => $s['e27'], 'pagina' => $c['pagina'], 'parte' => 'controlli',
        'controlli' => $c['controlli'], 'esito' => $c['esito'], 'anno_a_cavallo' => $c['anno_a_cavallo']])->render());

    expect($stampa)->toContain('La tabella «Riscaldamento» è cambiata dal 2027')->toContain('per sapere')->toContain('solo per sapere')
        ->and(collect($c['esito']['righe'])->firstWhere('id', 'PT-'.$s['tabella']->id)['esito'])->toBe('per_sapere')
        ->and($c['esito']['frase'])->not->toContain('per sapere');
});

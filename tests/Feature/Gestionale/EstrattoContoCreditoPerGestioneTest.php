<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il riquadro del credito dell'estratto conto, con credito e debito su gestioni diverse: separato per gestione, non il netto unico.
 *
 * Bice ha € 120,00 di credito sulla gestione ordinaria (una rata emessa da € 100,00 pagata € 220,00) e € 200,00 di rate emesse da pagare sui
 * «Lavori straordinari». Il riquadro diceva «€ 80,00 da versare»: il credito dell'ordinaria toglieva dal debito della straordinaria. Il credito
 * di una gestione copre da sé solo le rate della sua, quindi il riquadro dice «€ 200,00 da versare» sui lavori e «€ 120,00 di credito»
 * sull'ordinaria. Dentro la stessa gestione il netto resta (`CreditoDisponibileNettoTest`). Il pregresso della rata 0 (saldi iniziali, riporti)
 * sta nella gestione del suo piano: un piano ha sempre la sua gestione.
 *
 * Lo scenario è quello di `Beta59EstrattoScenari.php` (il piano ordinario generato resta in bozza e non pesa), con le rate emesse scritte
 * nelle tabelle delle rate: il netto della persona legge le quote, non il giornale. Cifre in centesimi. Prefisso `ecpg`.
 */

use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\Rata;
use App\Models\Gestionale\RataQuote;
use App\Models\Gestione;
use App\Services\Gestionale\CreditoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta59EstrattoScenari.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

/** Una rata emessa del piano dato con la quota di Bice sull'Interno A: `$importo` e `$pagato` in centesimi. */
function ecpgRata(array $s, ?int $gestioneId, string $piano, int $importo, int $pagato): RataQuote
{
    $p = PianoRate::forceCreate(['condominio_id' => $s['c']->id, 'gestione_id' => $gestioneId, 'nome' => $piano, 'numero_rate' => 1]);
    $r = Rata::create(['piano_rate_id' => $p->id, 'numero_rata' => 1, 'data_scadenza' => '2026-06-05', 'importo_totale' => $importo, 'stato' => 'emessa']);

    return RataQuote::create(['rata_id' => $r->id, 'anagrafica_id' => $s['mario']->id, 'immobile_id' => $s['unita']->id, 'importo' => $importo,
        'importo_pagato' => $pagato, 'stato' => $pagato >= $importo ? 'pagata' : 'da_pagare', 'data_scadenza' => '2026-06-05']);
}

function ecpgScenario($test): array
{
    $s = b59eScenario($test);
    DB::table('anagrafiche')->where('id', $s['mario']->id)->update(['nome' => 'Bice Neri']);
    $s['lavori'] = Gestione::create(['condominio_id' => $s['c']->id, 'nome' => 'Lavori straordinari', 'tipo' => 'straordinaria', 'data_inizio' => '2026-01-01']);
    $s['lavori']->esercizi()->attach($s['e']->id, ['attiva' => true]);
    ecpgRata($s, (int) $s['g']->id, 'Conguaglio ordinaria', 10000, 22000);
    ecpgRata($s, (int) $s['lavori']->id, 'Rifacimento tetto', 20000, 0);

    return $s;
}

function ecpgStats($test, array $s): array
{
    return $test->actingAs($s['admin'])->get(route('admin.gestionale.anagrafiche.estratto-conto', [$s['c'], $s['mario']]))->assertOk()->viewData('page')['props']['stats'];
}

it('Bice: «€ 200,00 da versare» sui lavori straordinari e «€ 120,00 di credito» sull\'ordinaria, non «€ 80,00 da versare»', function () {
    $s = ecpgScenario($this);

    $netto = app(CreditoService::class)->nettoDellaPersona((int) $s['c']->id, (int) $s['mario']->id);
    expect($netto['netto_cents'])->toBe(12000)->and($netto['da_versare_cents'])->toBe(20000);

    $stats = ecpgStats($this, $s);
    expect($stats['credito_disponibile_raw'])->toBe(12000)
        ->and($stats['credito_disponibile'])->toBe('€ 120,00')
        ->and($stats['credito_da_versare_raw'])->toBe(20000)
        ->and($stats['credito_da_versare'])->toBe('€ 200,00');

    $righe = collect($stats['credito_per_gestione'])->keyBy('gestione_nome');
    // Prima la gestione con qualcosa da versare, poi quella a credito.
    expect($righe->keys()->all())->toBe(['Lavori straordinari', (string) $s['g']->nome])
        ->and($righe['Lavori straordinari']['da_versare_cents'])->toBe(20000)
        ->and($righe['Lavori straordinari']['credito_cents'])->toBe(0)
        ->and($righe['Lavori straordinari']['frase'])->toBe('€ 200,00 da versare')
        ->and($righe[$s['g']->nome]['credito_cents'])->toBe(12000)
        ->and($righe[$s['g']->nome]['da_versare_cents'])->toBe(0)
        ->and($righe[$s['g']->nome]['frase'])->toBe('€ 120,00 di credito');
});

it('Bice nel PDF: le due righe per gestione, con le stesse cifre della pagina', function () {
    $s = ecpgScenario($this);

    $testo = b59ePdf($s)['testo'];

    expect($testo)->toContain('Lavori straordinari: € 200,00 da versare')
        ->and($testo)->toContain($s['g']->nome.': € 120,00 di credito');
});

it('dentro la stessa gestione il netto resta: € 120,00 di credito e € 200,00 di debito sull\'ordinaria sono € 80,00 da versare', function () {
    $s = b59eScenario($this);
    ecpgRata($s, (int) $s['g']->id, 'Conguaglio ordinaria', 10000, 22000);
    ecpgRata($s, (int) $s['g']->id, 'Seconda ordinaria', 20000, 0);

    $stats = ecpgStats($this, $s);
    expect($stats['credito_disponibile_raw'])->toBe(0)
        ->and($stats['credito_da_versare_raw'])->toBe(8000)
        ->and(collect($stats['credito_per_gestione'])->pluck('frase')->all())->toBe(['€ 80,00 da versare']);
});

it('il pregresso della rata 0 (un saldo iniziale, un riporto) sta nella riga della gestione del suo piano, e si netta lì', function () {
    // Un piano ha sempre la sua gestione (`piani_rate.gestione_id` non è nullo): il saldo iniziale a credito di € 50,00 della rata 0 dei lavori,
    // ancora in bozza, toglie dai € 200,00 dei lavori, non dall'ordinaria. A mano: lavori 20000 − 5000 = 15000 da versare; ordinaria 12000 di credito.
    $s = ecpgScenario($this);
    $piano = PianoRate::where('nome', 'Rifacimento tetto')->firstOrFail();
    $zero = Rata::create(['piano_rate_id' => $piano->id, 'numero_rata' => 0, 'data_scadenza' => '2026-01-01', 'importo_totale' => -5000, 'stato' => 'bozza', 'descrizione' => 'Saldo Pregresso']);
    RataQuote::create(['rata_id' => $zero->id, 'anagrafica_id' => $s['mario']->id, 'immobile_id' => $s['unita']->id, 'importo' => -5000, 'importo_pagato' => 0,
        'stato' => 'credito', 'tipo' => 'saldo_iniziale', 'data_scadenza' => '2026-01-01']);

    $stats = ecpgStats($this, $s);
    $righe = collect($stats['credito_per_gestione'])->keyBy('gestione_nome');
    expect($stats['credito_disponibile_raw'])->toBe(12000)
        ->and($stats['credito_da_versare_raw'])->toBe(15000)
        ->and($righe['Lavori straordinari']['frase'])->toBe('€ 150,00 da versare')
        ->and($righe[$s['g']->nome]['frase'])->toBe('€ 120,00 di credito');
});

// Coda 848 (3): di una rata non ancora emessa conta la sola parte già nei conti, il riporto da un esercizio passato: a credito è quello che «Rimborsa»
// offre, a debito è quello che il saldo dell'estratto conta già.

/** Una quota su una rata ancora in bozza (la 2) del piano di una gestione nuova: `$spesa` è la spesa dell'anno, il resto dell'importo è il riporto. */
function ecpg848Bozza(array $s, string $gestione, int $importo, int $spesa, int $pagato = 0): RataQuote
{
    $g = Gestione::create(['condominio_id' => $s['c']->id, 'nome' => $gestione, 'tipo' => 'straordinaria', 'data_inizio' => '2026-01-01']);
    $g->esercizi()->attach($s['e']->id, ['attiva' => true]);
    $p = PianoRate::forceCreate(['condominio_id' => $s['c']->id, 'gestione_id' => $g->id, 'nome' => 'Piano '.$gestione, 'numero_rate' => 2]);
    $r = Rata::create(['piano_rate_id' => $p->id, 'numero_rata' => 2, 'data_scadenza' => '2026-06-05', 'importo_totale' => $importo, 'stato' => 'bozza']);

    return RataQuote::create(['rata_id' => $r->id, 'anagrafica_id' => $s['mario']->id, 'immobile_id' => $s['unita']->id, 'importo' => $importo,
        'importo_pagato' => $pagato, 'stato' => $importo < 0 ? 'credito' : 'da_pagare', 'data_scadenza' => '2026-06-05',
        'regole_calcolo' => ['importi' => ['quota_pura_gestione' => $spesa]]]);
}

function ecpg848Netto(array $s): array
{
    return app(CreditoService::class)->nettoDellaPersona((int) $s['c']->id, (int) $s['mario']->id);
}

it('848: il riporto a credito su una rata in bozza sta nella scheda come in «Rimborsa», in pagina e nel PDF', function () {
    $s = ecpgScenario($this);
    $quota = ecpg848Bozza($s, 'Riscaldamento', -5000, 0);

    expect($quota->fresh()->creditoRimborsabile(null))->toBe(5000)
        ->and(ecpg848Netto($s)['netto_cents'])->toBe(17000);

    $stats = ecpgStats($this, $s);
    expect($stats['credito_disponibile_raw'])->toBe(17000)
        ->and(collect($stats['credito_per_gestione'])->firstWhere('gestione_nome', 'Riscaldamento')['frase'])->toBe('€ 50,00 di credito')
        ->and(b59ePdf($s)['testo'])->toContain('Riscaldamento: € 50,00 di credito');
});

it('848: le entrate dell\'anno della stessa quota aspettano l\'emissione, conta il solo riporto', function () {
    $s = b59eScenario($this);
    // € 30,00 di riporto e € 20,00 di entrate dell'anno (la spesa dell'anno è −€ 20,00).
    ecpg848Bozza($s, 'Riscaldamento', -5000, -2000);

    expect(ecpg848Netto($s)['netto_cents'])->toBe(3000);
});

it('848: il riporto a debito su una rata in bozza è «da versare», la spesa dell\'anno no; quello già versato si toglie', function () {
    $s = b59eScenario($this);
    // Rata in bozza da € 550,00: € 500,00 di spesa dell'anno e € 50,00 di riporto.
    ecpg848Bozza($s, 'Riscaldamento', 55000, 50000);
    expect(ecpg848Netto($s)['da_versare_cents'])->toBe(5000)->and(ecpg848Netto($s)['netto_cents'])->toBe(0);

    // Con € 20,00 già versati sulla rata non emessa, il riporto che resta è di € 30,00.
    $t = b59eScenario($this);
    ecpg848Bozza($t, 'Riscaldamento', 55000, 50000, 2000);
    expect(ecpg848Netto($t)['da_versare_cents'])->toBe(3000);
});

it('848: il saldo iniziale distribuito sulle rate in bozza dà lo stesso «da versare» del saldo dell\'estratto, e lo stesso «di credito» di «Rimborsa»', function () {
    $debito = b59eScenario($this, 60000);
    expect(ecpg848Netto($debito)['da_versare_cents'])->toBe(60000)
        ->and(ecpgStats($this, $debito)['saldo_raw'])->toBe(60000);

    $credito = b59eScenario($this, -900000);
    $rimborsabile = RataQuote::where('anagrafica_id', $credito['mario']->id)->get()->sum(fn (RataQuote $q) => $q->creditoRimborsabile(
        \App\Models\Gestionale\ContoContabile::where('condominio_id', $credito['c']->id)->where('ruolo', 'passate_gestioni')->value('id')));
    expect($rimborsabile)->toBe(300000)
        ->and(ecpg848Netto($credito)['netto_cents'])->toBe(300000);
});

it('848: il versato in più su una rata in bozza è nella scheda come in «Rimborsa», in pagina e nel PDF', function () {
    $s = ecpgScenario($this);
    // Rata in bozza da € 100,00, versati € 150,00: € 50,00 di credito, quello che «Rimborsa» offre. Con i € 120,00 dell'ordinaria sono € 170,00.
    $quota = ecpg848Bozza($s, 'Riscaldamento', 10000, 10000, 15000);

    expect($quota->fresh()->creditoRimborsabile(null))->toBe(5000)
        ->and(ecpg848Netto($s)['netto_cents'])->toBe(17000)
        ->and(ecpg848Netto($s)['da_versare_cents'])->toBe(20000);

    $stats = ecpgStats($this, $s);
    expect($stats['credito_disponibile_raw'])->toBe(17000)
        ->and(collect($stats['credito_per_gestione'])->firstWhere('gestione_nome', 'Riscaldamento')['frase'])->toBe('€ 50,00 di credito')
        ->and(b59ePdf($s)['testo'])->toContain('Riscaldamento: € 50,00 di credito');
});

it('848: il riporto a debito resta «da versare» anche con le entrate dell\'anno, qualunque sia il segno della quota', function (int $importo, int $spesa) {
    $s = b59eScenario($this);
    // € 5,00 di riporto a debito; le entrate dell'anno (spesa negativa) aspettano l'emissione.
    ecpg848Bozza($s, 'Riscaldamento', $importo, $spesa);

    expect(ecpg848Netto($s)['da_versare_cents'])->toBe(500)->and(ecpg848Netto($s)['netto_cents'])->toBe(0);
})->with(['quota negativa' => [-1500, -2000], 'quota a zero' => [0, -500], 'quota più piccola del riporto' => [300, -200]]);

it('848: dalle pagine, con il saldo iniziale e una voce di entrata, «da versare» è il saldo dell\'estratto', function (string $entrata) {
    $s = b59eScenario($this, 60000);
    $this->actingAs($s['admin'])->put(route('admin.gestionale.piani-rate.update-stato', [$s['c'], $s['e'], $s['piano']]), ['approvato' => false])->assertSessionHasNoErrors();
    $this->actingAs($s['admin'])->delete(route('admin.gestionale.esercizi.piani-rate.destroy', [$s['c'], $s['e'], $s['piano']]))->assertRedirect();
    $this->actingAs($s['admin'])->post(route('admin.gestionale.esercizi.piani-conti.conti.store', [$s['c'], $s['e'], $s['pc']]), [
        'nome' => 'Affitto antenna', 'codice' => '', 'default_fornitore_id' => null, 'tipo_spesa' => 'standard', 'tipo' => 'entrata', 'importo' => $entrata,
        'descrizione' => '', 'note' => '', 'parent_id' => null, 'tabella_millesimale_id' => $s['tabella']->id, 'percentuale_proprietario' => 100,
        'percentuale_inquilino' => 0, 'percentuale_usufruttuario' => 0, 'isCapitolo' => false, 'isSottoConto' => false, 'richiedeGiaVersato' => false,
    ])->assertSessionHasNoErrors();
    $this->actingAs($s['admin'])->post(route('admin.gestionale.esercizi.piani-rate.store', [$s['c'], $s['e']]), [
        'tipo' => 'ordinario', 'gestione_id' => $s['g']->id, 'nome' => 'Con l\'entrata', 'metodo_distribuzione' => 'tutte_rate', 'numero_rate' => 12,
        'giorno_scadenza' => 5, 'data_prima_scadenza' => '2026-01-05', 'genera_subito' => 1,
    ])->assertSessionHasNoErrors();

    expect(ecpgStats($this, $s)['saldo_raw'])->toBe(60000)
        ->and(ecpg848Netto($s)['da_versare_cents'])->toBe(60000)
        ->and(ecpg848Netto($s)['netto_cents'])->toBe(0);
})->with(['quote negative' => ['8.400,00'], 'quote a zero' => ['6.600,00'], 'quote più piccole del riporto' => ['6.240,00'], 'quote a debito' => ['5.400,00']]);

it('798 (1): un versamento oltre una quota ridotta dalle entrate non rende rimborsabili le entrate, che aspettano l\'emissione', function () {
    $s = b59eScenario($this);
    // € 5,00 di riporto a debito e € 2,00 di entrate: la quota è € 3,00. Versati € 5,00, quelli già nei conti: niente da rimborsare.
    $quota = ecpg848Bozza($s, 'Riscaldamento', 300, -200, 500);
    expect($quota->fresh()->creditoRimborsabile(null))->toBe(0)
        ->and(ecpg848Netto($s)['netto_cents'])->toBe(0)
        ->and(ecpg848Netto($s)['da_versare_cents'])->toBe(0);

    // Versati € 6,00: € 1,00 oltre ciò che è nei conti.
    $quota->fresh()->update(['importo_pagato' => 600]);
    expect($quota->fresh()->creditoRimborsabile(null))->toBe(100)
        ->and(ecpg848Netto($s)['netto_cents'])->toBe(100);
});

/**
 * Mario con l'Interno A e un secondo box, un saldo iniziale su ciascuno (centesimi, positivo = debito) nella gestione ordinaria, e il piano in 12 rate
 * che li distribuisce: tutto dalle pagine. Il piano dell'Interno A dello scenario si toglie e si rifà con il box.
 */
function ecpgDueUnita($test, int $saldoA, int $saldoBox, string $metodo): array
{
    $s = b59eScenario($test);
    $admin = $s['admin'];
    $test->actingAs($admin)->put(route('admin.gestionale.piani-rate.update-stato', [$s['c'], $s['e'], $s['piano']]), ['approvato' => false])->assertSessionHasNoErrors();
    $test->actingAs($admin)->delete(route('admin.gestionale.esercizi.piani-rate.destroy', [$s['c'], $s['e'], $s['piano']]))->assertRedirect();

    $box = \App\Models\Immobile::create(['condominio_id' => $s['c']->id, 'tipo' => 'box', 'codice_immobile' => "ECPG-{$s['seq']}-B", 'nome' => 'Box B', 'interno' => 'B']);
    DB::table('quote_tabella')->insert(['tabella_id' => $s['tabella']->id, 'immobile_id' => $box->id, 'valore' => 1000, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $s['mario']->id, 'immobile_id' => $box->id, 'tipologia' => 'proprietario', 'quota' => 100,
        'attivo' => true, 'data_inizio' => '2019-01-01', 'data_fine' => null, 'created_at' => now(), 'updated_at' => now()]);
    foreach ([[$s['unita']->id, $saldoA], [$box->id, $saldoBox]] as [$unita, $saldo]) {
        $test->actingAs($admin)->post(route('admin.gestionale.saldi.store', [$s['c']]), ['anagrafica_id' => $s['mario']->id, 'immobile_id' => $unita,
            'gestione_id' => $s['g']->id, 'saldo_iniziale' => $saldo])->assertSessionHasNoErrors();
    }
    $test->actingAs($admin)->post(route('admin.gestionale.esercizi.piani-rate.store', [$s['c'], $s['e']]), ['tipo' => 'ordinario', 'gestione_id' => $s['g']->id,
        'nome' => 'Preventivo con il box', 'metodo_distribuzione' => $metodo, 'numero_rate' => 12, 'giorno_scadenza' => 5, 'data_prima_scadenza' => '2026-01-05',
        'genera_subito' => 1])->assertSessionHasNoErrors();
    $s['piano'] = PianoRate::where('condominio_id', $s['c']->id)->where('nome', 'Preventivo con il box')->firstOrFail();
    $test->actingAs($admin)->put(route('admin.gestionale.piani-rate.update-stato', [$s['c'], $s['e'], $s['piano']]), ['approvato' => true, 'data_delibera_assemblea' => '2026-01-02'])
        ->assertSessionHasNoErrors();

    return $s;
}

// La stessa persona con un riporto a debito su un'unità e uno a credito sull'altra, nella stessa gestione: il credito sta dentro quote a debito, e si
// compensano rata per rata. La scheda deve dire quello che dice il saldo dell'estratto, senza le entrate o le spese dell'anno delle rate non emesse.
it('848: due unità con saldi iniziali opposti, in bozza e con la prima rata emessa, «da versare» torna col saldo', function (int $saldoA, int $saldoBox, string $metodo, int $inBozza, int $emessa) {
    $s = ecpgDueUnita($this, $saldoA, $saldoBox, $metodo);

    expect(ecpgStats($this, $s)['saldo_raw'])->toBe($inBozza)
        ->and(ecpg848Netto($s)['da_versare_cents'])->toBe($inBozza)
        ->and(ecpg848Netto($s)['netto_cents'])->toBe(0);

    b59eEmetti($s, [1], '2026-10-30');
    expect(ecpgStats($this, $s)['saldo_raw'])->toBe($emessa)
        ->and(ecpg848Netto($s)['da_versare_cents'])->toBe($emessa)
        ->and(ecpg848Netto($s)['netto_cents'])->toBe(0);
})->with([
    // € 600,00 a debito e € 600,00 a credito: niente da versare; con la rata 1 (€ 300,00 + € 200,00) € 500,00.
    'pari, su tutte le rate' => [60000, -60000, 'tutte_rate', 0, 50000],
    'pari, sulla prima rata' => [60000, -60000, 'prima_rata', 0, 50000],
    // € 600,00 a debito e € 400,00 a credito: € 200,00; con la rata 1 € 700,00.
    'debito più del credito' => [60000, -40000, 'tutte_rate', 20000, 70000],
]);

it('848: il credito scontato dentro le quote di una gestione non toglie dal «da versare» di un\'altra', function () {
    $s = b59eScenario($this);
    // € 50,00 di riporto a debito sul riscaldamento; € 50,00 di riporto a credito dentro una quota a debito dei lavori.
    ecpg848Bozza($s, 'Riscaldamento', 55000, 50000);
    ecpg848Bozza($s, 'Lavori', 44900, 49900);

    expect(ecpg848Netto($s)['da_versare_cents'])->toBe(5000)
        ->and(collect(ecpg848Netto($s)['netto_per_gestione'])->pluck('gestione_nome')->all())->toBe(['Riscaldamento']);
});

it('848: un rimborso scritto su una rata in bozza (il versato negativo su una quota di spesa) consuma il credito, come nel saldo', function () {
    $s = ecpgScenario($this);
    $credito = ecpg848Bozza($s, 'Riscaldamento', -5000, 0);
    $prima = ecpg848Netto($s)['netto_cents'];
    // Nella stessa gestione, € 10,00 usciti e scritti sulla quota di spesa di un'altra rata non emessa: il credito scende di € 10,00 anche se la rata aspetta.
    $r = Rata::create(['piano_rate_id' => $credito->rata->piano_rate_id, 'numero_rata' => 3, 'data_scadenza' => '2026-07-05', 'importo_totale' => 2000, 'stato' => 'bozza']);
    RataQuote::create(['rata_id' => $r->id, 'anagrafica_id' => $s['mario']->id, 'immobile_id' => $s['unita']->id, 'importo' => 2000, 'importo_pagato' => -1000,
        'stato' => 'da_pagare', 'data_scadenza' => '2026-07-05', 'regole_calcolo' => ['importi' => ['quota_pura_gestione' => 2000]]]);

    expect($prima - ecpg848Netto($s)['netto_cents'])->toBe(1000);
});

it('848: il credito che le rate non emesse hanno già scontato non è disponibile, e la scheda lo riceve (decisione 870)', function () {
    $s = ecpgScenario($this);
    // La spesa dell'anno € 500,00 meno € 50,00 di credito riportato: la quota in bozza è di € 450,00.
    ecpg848Bozza($s, 'Riscaldamento', 45000, 50000);

    expect(ecpg848Netto($s)['scontato_cents'])->toBe(5000)
        ->and(ecpgStats($this, $s)['credito_scontato_raw'])->toBe(5000);
});

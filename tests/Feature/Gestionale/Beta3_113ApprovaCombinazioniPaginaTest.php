<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Esercizio;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Saldo;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/Beta3_113ApprovaCombinazioniScenario.php';

/**
 * Le stesse combinazioni di `Beta3_113ApprovaCombinazioniTest` e `Beta3_113ApprovaSecondoCasoTest` lette dalla pagina «Approva il 2026» (1.13.0-beta.3, tappa 5):
 * prima del clic la pagina dice che non manca nessuna scelta e il totale che il clic scrive (le cifre sono scritte a mano in {@see apcAttese()} e {@see apcAtteseB()}),
 * e il totale è davvero la somma dei saldi scritti. Il caso B aggiunge le scelte dell'accordo e del saldo a mano, e i fondi che fermano la conferma.
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->user = be52Utente();
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

it('la pagina «Approva il 2026» dice, prima del clic, le stesse cifre che il clic scrive: nessuna scelta che manca, il totale, le gestioni finite', function (array $c) {
    $s = apcCasoA($this, ['emetti_tetto' => $c['mai_emesse'] === 'adesso']);
    $p = apcPagina($this, $s, apcScelte($s, $c));
    apcControllaLaConferma($p, $c);
    $dove = $c['gestione'] === 'ordinaria' ? 'sull\'ordinaria «Ordinaria 2026»' : 'su una gestione sua';
    expect($p['conferma']['gestioni_finite'])->toHaveCount(1)->and($p['conferma']['gestioni_finite'][0]['nome'])->toBe('Tetto 2026')->and($p['conferma']['gestioni_finite'][0]['dove'])->toBe($dove);
    // Il totale della pagina è la somma dei saldi che il clic scrive.
    apcApprova($this, $s, apcScelte($s, $c));
    expect((int) Saldo::where('esercizio_id', $s['e27']->id)->whereNotNull('chiusura_id')->sum('saldo_iniziale'))->toBe($p['conferma']['riporto']['totale']);
})->with(fn () => apcCombinazioni());

it('la pagina con «Aspetta il riparto» dice che il conguaglio resta una proposta, con il totale di «Riporta»', function () {
    $c = ['riparto' => 'aspetta', 'inquilino' => 'rimborsa', 'mai_emesse' => 'conguaglio', 'gestione' => 'ordinaria', 'non_pagate' => 'nel_saldo'];
    $s = apcCasoA($this);
    $p = apcPagina($this, $s, apcScelte($s, $c));
    $a = apcAttese($c);
    expect($p['delibera']['riparto']['esito'])->toBe('non_detto')->and($p['conferma']['rinviato'])->toBeTrue()->and($p['conferma']['mancano'])->toBe([])->and($p['conferma']['si_puo'])->toBeTrue()
        ->and($p['conferma']['riporto'])->toBeNull()->and($p['conferma']['proposta']['totale'])->toBe($a['riporto'])->and($p['conferma']['proposta']['persone'])->toBe(3);  // con «Rimborsa» Verdi non ha niente: Rossi, Bianchi e Galli
    // Senza la scelta del riparto la pagina la chiede, e mostra le schede con le cifre di «Riporta».
    $senza = apcPagina($this, $s, array_diff_key(apcScelte($s, $c), ['riparto' => 1]));
    expect(array_column($senza['conferma']['mancano'], 'chiave'))->toBe(['riparto'])->and($senza['conferma']['si_puo'])->toBeFalse();
});

it('caso B: la pagina chiede la scelta del saldo a mano e dell\'accordo, e con tutte le scelte il totale è quello del clic', function (array $c) {
    [$s, $accordo, $mano] = apcCasoB($this);
    $scelte = apcScelteB($s, $accordo, $mano, $c);
    $a = apcAtteseB($c);
    $p = apcPagina($this, $s, $scelte);
    // Il totale: il conguaglio di ognuno (€ 100,00) più la parte delle rate non pagate che si porta; il saldo a mano non è del riporto.
    $riporto = array_sum($a['bianchi']) + $a['rossi'] - ($c['a_mano'] === 'tieni' ? APC_B_A_MANO : 0);
    expect($p['conferma']['mancano'])->toBe([])->and($p['conferma']['si_puo'])->toBeTrue()->and($p['conferma']['riporto']['totale'])->toBe($riporto)->and($p['conferma']['riporto']['persone'])->toBe(2);
    // Senza la scelta del saldo a mano la conferma non è possibile; l'accordo si chiede solo con «Nel saldo».
    $senzaSaldo = apcPagina($this, $s, array_diff_key($scelte, ['saldi' => 1]));
    expect($senzaSaldo['conferma']['si_puo'])->toBeFalse();
    $senzaAccordo = apcPagina($this, $s, array_diff_key($scelte, ['accordi' => 1]));
    expect($senzaAccordo['conferma']['si_puo'])->toBe($c['non_pagate'] === 'restano');
    apcApprova($this, $s, $scelte);
    expect((int) Saldo::where('esercizio_id', $s['e27']->id)->whereNotNull('chiusura_id')->sum('saldo_iniziale'))->toBe($p['conferma']['riporto']['totale']);
})->with(fn () => apcCombinazioniB());

it('i fondi da riallineare fermano la conferma della pagina, e dopo «Riallinea i fondi» non mancano più', function () {
    $s = chiCaso($this);
    apsFondoPagina($s);
    $prima = apcPagina($this, $s, chiScelte());
    expect(array_column($prima['conferma']['mancano'], 'chiave'))->toContain('fondi')->and($prima['conferma']['si_puo'])->toBeFalse();
    $this->actingAs($this->user)->post(route('admin.gestionale.giroconti.riallinea', $s['c']))->assertSessionHasNoErrors();
    $dopo = apcPagina($this, $s, chiScelte());
    expect($dopo['conferma']['mancano'])->toBe([])->and($dopo['conferma']['si_puo'])->toBeTrue();
});

/** Una registrazione storica sul fondo di riserva, come nelle prove del clic. */
function apsFondoPagina(array $s): void
{
    $conto = DB::table('conti_contabili')->insertGetId(['condominio_id' => $s['c']->id, 'codice' => '10.99', 'nome' => 'Fondo di riserva', 'tipo' => 'attivo', 'categoria' => 'liquidita', 'created_at' => now(), 'updated_at' => now()]);
    \App\Models\Gestionale\Cassa::create(['condominio_id' => $s['c']->id, 'nome' => 'Fondo di riserva', 'tipo' => 'fondo', 'conto_contabile_id' => $conto, 'saldo_iniziale' => 100000, 'attiva' => true, 'sottotipo_fondo' => 'generico']);
    $sc = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $s['c']->id, 'esercizio_id' => $s['e26']->id, 'gestione_id' => $s['g']->id, 'data_registrazione' => '2026-06-10', 'data_competenza' => '2026-06-10',
        'causale' => 'Dal fondo', 'tipo_movimento' => 'fattura_acquisto', 'numero_protocollo' => 'FONDO-1', 'stato' => 'registrata', 'created_at' => now(), 'updated_at' => now()]);
    foreach ([[$conto, 'dare'], [$s['giornale']['costi'], 'avere']] as [$id, $lato]) {
        DB::table('righe_scritture')->insert(['scrittura_id' => $sc, 'conto_contabile_id' => $id, 'tipo_riga' => $lato, 'importo' => 30000, 'created_at' => now(), 'updated_at' => now()]);
    }
}

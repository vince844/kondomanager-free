<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'estratto conto della persona dopo un passaggio di proprietà, e con un versamento su una rata non ancora emessa.
 *
 * (1) La scheda «Credito disponibile» (il netto della persona) conta il conguaglio del passaggio, che sta nei saldi della gestione finché un
 * piano non lo assorbe: prima diceva «€ 60,00 da versare» a chi, con il conguaglio, è a credito, mentre il saldo dell'estratto lo contava.
 * La riga «compreso il conguaglio del passaggio» dice quanto pesa. La conferma «Rimborsi lo stesso?» parte dalla stessa cifra.
 * (2) Finché la rata è in bozza, l'estratto conta il versamento e non la rata (una bozza non pesa): sotto il saldo finale, in pagina e nel PDF,
 * la riga «di cui € X versati su una rata non ancora emessa».
 *
 * Lo scenario: Ugo proprietario dell'Interno 1 (1000 millesimi), preventivo di € 1.200,00 in 12 rate da € 100,00 dal 05/01/2026, tutte in
 * bozza. Ugo versa € 40,00 il 03/01 sulla rata 1; il 04/01 vende a Bice (o muore, con Bice erede e l'arretrato agli eredi).
 *
 * Le cifre a mano. Vendita del 04/01: Ugo è titolare 3 giorni su 365 (01–03/01): doveva 120000 × 3 / 365 = 986 (arrotondato), e la rata 1 (10000)
 * resta sua; il conguaglio gli rende 10000 − 986 = 9014 (in saldi −9014, a Bice +9014). Con la rata 1 emessa Ugo deve ancora 6000 sulla rata
 * e ha 9014 di conguaglio: è a credito di 3014, come il saldo dell'estratto (10000 − 4000 − 9014 = −3014). Prima dell'emissione l'estratto conta
 * il versamento e non la rata: −4000 − 9014 = −13014, «di cui € 40,00 versati su una rata non ancora emessa».
 * Successione: i 6000 rimasti della rata 1 passano a Bice (Ugo −6000, Bice +6000): con la rata 1 emessa Ugo non ha niente da versare né credito.
 */

use App\Actions\Gestionale\Movimenti\StoreIncassoRateAction;
use App\Actions\PianoRate\GeneratePianoRateAction;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\PianoConto;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\Subentro;
use App\Models\Gestione;
use App\Models\Immobile;
use App\Models\Tabella;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/GestionaleTestHelpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-01-20 10:00:00');
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $permesso = Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']);
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo($permesso);
    $this->user = User::factory()->create();
    $this->user->assignRole($ruolo);
});

// ─── Aiuti (prefisso t4e_cg) ─────────────────────────────────────────────────────────────────────────────────────────────────

function t4e_cgScenario(): array
{
    static $seq = 0;
    $seq++;
    $c = Condominio::factory()->create();
    $e = Esercizio::factory()->create(['condominio_id' => $c->id, 'nome' => 'Esercizio 2026', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31', 'stato' => 'aperto']);
    $g = Gestione::factory()->create(['condominio_id' => $c->id, 'nome' => 'Ordinaria 2026', 'tipo' => 'ordinaria', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31']);
    legaAEsercizio($e, $g->id);
    $pc = PianoConto::create(['condominio_id' => $c->id, 'gestione_id' => $g->id, 'nome' => 'PC']);
    $conto = Conto::create(['piano_conto_id' => $pc->id, 'nome' => 'Spese generali', 'tipo' => 'spesa', 'natura_spesa' => 'ordinaria', 'importo' => 120000]);
    $tabella = Tabella::create(['condominio_id' => $c->id, 'nome' => 'Proprietà', 'tipo' => 'standard', 'quota' => 'millesimi', 'attiva' => true]);
    $ctm = DB::table('conto_tabella_millesimale')->insertGetId(['conto_id' => $conto->id, 'tabella_id' => $tabella->id, 'coefficiente' => 100, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('conto_tabella_ripartizioni')->insert(['conto_tabella_millesimale_id' => $ctm, 'soggetto' => 'proprietario', 'percentuale' => 100, 'created_at' => now(), 'updated_at' => now()]);
    $unita = Immobile::create(['condominio_id' => $c->id, 'tipo' => 'appartamento', 'codice_immobile' => "T4ECG-{$seq}", 'nome' => 'Interno 1', 'interno' => '1']);
    DB::table('quote_tabella')->insert(['tabella_id' => $tabella->id, 'immobile_id' => $unita->id, 'valore' => 1000.0, 'created_at' => now(), 'updated_at' => now()]);

    $banca = ContoContabile::create(['condominio_id' => $c->id, 'codice' => '10.10', 'nome' => 'Banca', 'tipo' => 'attivo', 'ruolo' => 'banca', 'categoria' => 'liquidita']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '10.20', 'nome' => 'Crediti verso condomini', 'tipo' => 'attivo', 'ruolo' => 'crediti_condomini', 'categoria' => 'crediti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '20.10', 'nome' => 'Anticipi', 'tipo' => 'passivo', 'ruolo' => 'anticipi_condomini', 'categoria' => 'debiti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '20.20', 'nome' => 'Gestione rate', 'tipo' => 'passivo', 'ruolo' => 'gestione_rate', 'categoria' => 'debiti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '30.10', 'nome' => 'Passate gestioni', 'tipo' => 'passivo', 'ruolo' => 'passate_gestioni', 'categoria' => 'debiti']);
    $cassa = Cassa::create(['condominio_id' => $c->id, 'conto_contabile_id' => $banca->id, 'nome' => 'Banca principale', 'tipo' => 'banca', 'attiva' => true, 'saldo_iniziale' => 0]);

    $ugo = Anagrafica::forceCreate(['nome' => 'Ugo Venditore', 'email' => "t4ecg-u{$seq}@test.it", 'indirizzo' => 'Via Roma 1', 'codice_fiscale' => 'T4ECGUGOXXX' . str_pad((string) $seq, 5, '0', STR_PAD_LEFT)]);
    $bice = Anagrafica::forceCreate(['nome' => 'Bice Nuova', 'email' => "t4ecg-b{$seq}@test.it", 'indirizzo' => 'Via Roma 1', 'codice_fiscale' => 'T4ECGBICEXX' . str_pad((string) $seq, 5, '0', STR_PAD_LEFT)]);
    $ugo->condomini()->syncWithoutDetaching([$c->id]);
    $bice->condomini()->syncWithoutDetaching([$c->id]);
    $riga = DB::table('anagrafica_immobile')->insertGetId(['anagrafica_id' => $ugo->id, 'immobile_id' => $unita->id, 'tipologia' => 'proprietario', 'quota' => 100, 'attivo' => true, 'data_inizio' => '2019-01-01', 'data_fine' => null, 'created_at' => now(), 'updated_at' => now()]);

    $piano = PianoRate::create([
        'gestione_id' => $g->id, 'condominio_id' => $c->id, 'esercizio_id' => $e->id, 'nome' => 'Preventivo 2026', 'stato' => 'approvato', 'tipo' => 'ordinario',
        'numero_rate' => 12, 'giorno_scadenza' => 5, 'data_prima_scadenza' => '2026-01-05', 'metodo_distribuzione' => 'prima_rata', 'applica_saldi' => true,
    ]);
    app(GeneratePianoRateAction::class)->execute($piano, forzaApplicazioneSaldi: true, esercizio: $e);

    return compact('c', 'e', 'g', 'unita', 'ugo', 'bice', 'riga', 'piano', 'cassa');
}

function t4e_cgRata(array $s, int $n): int
{
    return (int) DB::table('rate')->where('piano_rate_id', $s['piano']->id)->where('numero_rata', $n)->value('id');
}

/** Ugo versa `$euro` sulla rata 1, in bozza. */
function t4e_cgVersa(array $s, float $euro, string $il = '2026-01-03'): void
{
    $quota = (int) DB::table('rate_quote')->where('rata_id', t4e_cgRata($s, 1))->where('anagrafica_id', $s['ugo']->id)->value('id');
    app(StoreIncassoRateAction::class)->execute([
        'pagante_id' => $s['ugo']->id, 'cassa_id' => $s['cassa']->id, 'gestione_id' => $s['g']->id, 'data_pagamento' => $il, 'importo_totale' => $euro,
        'descrizione' => 'Rata 1', 'dettaglio_pagamenti' => [['rata_id' => $quota, 'importo' => $euro]],
    ], $s['c'], $s['e']);
}

function t4e_cgVendita($test, array $s, string $il): void
{
    $test->actingAs($test->user)->post(route('admin.gestionale.immobili.passaggi.store', [$s['c'], $s['unita']]), [
        'tipo' => 'vendita', 'riga_uscente_id' => $s['riga'], 'anagrafica_entrante_id' => $s['bice']->id, 'decorrenza' => $il,
        'quota' => 100, 'tipologia' => 'proprietario', 'copia_autentica' => true, 'copia_autentica_il' => $il,
        'estremi_titolo' => 'atto notaio Verdi, rep. 12345', 'pertinenze' => [], 'ho_letto' => true, 'nota_cancello' => 'Rogito letto',
    ])->assertSessionHasNoErrors()->assertRedirect();
}

function t4e_cgSuccessione($test, array $s, string $il): void
{
    $test->actingAs($test->user)->post(route('admin.gestionale.immobili.passaggi.store', [$s['c'], $s['unita']]), [
        'tipo' => 'successione', 'riga_uscente_id' => $s['riga'], 'decorrenza' => $il, 'quota' => 100, 'tipologia' => 'proprietario',
        'eredi' => [['anagrafica_id' => $s['bice']->id, 'quota' => 100]], 'arretrato' => Subentro::ARRETRATO_AGLI_EREDI,
        'erede_di_riferimento' => $s['bice']->id, 'copia_autentica' => false, 'estremi_titolo' => 'dichiarazione di successione n. 1', 'pertinenze' => [],
        'ho_letto' => true, 'nota_cancello' => 'Dichiarazione di successione letta',
    ])->assertSessionHasNoErrors()->assertRedirect();
}

function t4e_cgEmetti($test, array $s, array $numeri): void
{
    $test->actingAs($test->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $s['piano']]), [
        'rate_ids' => array_map(fn ($n) => t4e_cgRata($s, $n), $numeri), 'data_emissione' => '2026-01-10', 'invia_notifiche' => false,
    ])->assertSessionHasNoErrors();
}

function t4e_cgStats($test, array $s, Anagrafica $chi): array
{
    return $test->actingAs($test->user)->get(route('admin.gestionale.anagrafiche.estratto-conto', [$s['c'], $chi]))->assertOk()->viewData('page')['props']['stats'];
}

/** Il testo del PDF dell'estratto, senza i tag. */
function t4e_cgPdf($test, array $s, Anagrafica $chi): string
{
    $html = view('pdf.gestionale.estratto_conto_anagrafica', (function () use ($s, $chi) {
        [$timeline, $stats, $saldoIniziale] = app(\App\Services\Gestionale\EstrattoContoDellaPersona::class)->ledger($s['c'], $s['e'], $chi);
        $chi->load(['immobili' => fn ($q) => $q->where('condominio_id', $s['c']->id)]);

        return ['condominio' => $s['c'], 'esercizio' => $s['e'], 'anagrafica' => $chi, 'timeline' => $timeline, 'stats' => $stats, 'saldoInizialeCents' => $saldoIniziale,
            'solidarieta' => [], 'versamentiPerAltri' => []];
    })())->render();

    return preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html)));
}

// ─── (1) Il conguaglio nella scheda ──────────────────────────────────────────────────────────────────────────────────────────

it('vendita del 04/01 con € 40,00 versati e la rata 1 emessa: la scheda dice il credito di € 30,14, come il saldo, e non «€ 60,00 da versare»', function () {
    $s = t4e_cgScenario();
    t4e_cgVersa($s, 40.00);
    t4e_cgVendita($this, $s, '2026-01-04');
    t4e_cgEmetti($this, $s, [1]);

    $stats = t4e_cgStats($this, $s, $s['ugo']);
    expect([$stats['saldo_raw'], $stats['credito_disponibile_raw'], $stats['credito_da_versare_raw']])->toBe([-3014, 3014, 0])
        ->and([$stats['credito_conguaglio_raw'], $stats['credito_conguaglio']])->toBe([-9014, '− € 90,14']);

    // Bice entra con il conguaglio a debito: la sua scheda dice € 90,14 da versare, come il suo saldo.
    $bice = t4e_cgStats($this, $s, $s['bice']);
    expect([$bice['saldo_raw'], $bice['credito_da_versare_raw'], $bice['credito_conguaglio_raw']])->toBe([9014, 9014, 9014]);
});

it('successione con un erede e l\'arretrato agli eredi, € 40,00 versati e la rata 1 emessa: il defunto non ha niente da versare, come il suo saldo', function () {
    $s = t4e_cgScenario();
    t4e_cgVersa($s, 40.00);
    t4e_cgSuccessione($this, $s, '2026-01-04');
    t4e_cgEmetti($this, $s, [1]);

    $stats = t4e_cgStats($this, $s, $s['ugo']);
    expect([$stats['saldo_raw'], $stats['credito_disponibile_raw'], $stats['credito_da_versare_raw']])->toBe([0, 0, 0]);
});

it('controprova: senza passaggio la scheda resta quella di prima, € 60,00 da versare sulla rata 1 emessa, e nessun conguaglio', function () {
    $s = t4e_cgScenario();
    t4e_cgVersa($s, 40.00);
    t4e_cgEmetti($this, $s, [1]);

    $stats = t4e_cgStats($this, $s, $s['ugo']);
    expect([$stats['saldo_raw'], $stats['credito_da_versare_raw'], $stats['credito_conguaglio_raw']])->toBe([6000, 6000, 0]);
});

// ─── (2) Il versamento su una rata non ancora emessa ─────────────────────────────────────────────────────────────────────────

it('€ 40,00 versati sulla rata 1 in bozza: il saldo resta −€ 40,00, con la riga «di cui € 40,00 versati su una rata non ancora emessa», in pagina e nel PDF', function () {
    $s = t4e_cgScenario();
    t4e_cgVersa($s, 40.00);

    $stats = t4e_cgStats($this, $s, $s['ugo']);
    expect([$stats['saldo_raw'], $stats['versato_su_bozze_raw'], $stats['versato_su_bozze_frase']])
        ->toBe([-4000, 4000, 'di cui € 40,00 versati su una rata non ancora emessa']);
    expect(t4e_cgPdf($this, $s, $s['ugo']))->toContain('di cui € 40,00 versati su una rata non ancora emessa');

    // Emessa la rata, la riga sparisce: il saldo dice € 60,00 da versare.
    t4e_cgEmetti($this, $s, [1]);
    $stats = t4e_cgStats($this, $s, $s['ugo']);
    expect([$stats['saldo_raw'], $stats['versato_su_bozze_raw'], $stats['versato_su_bozze_frase']])->toBe([6000, 0, null]);
    expect(t4e_cgPdf($this, $s, $s['ugo']))->not->toContain('versati su una rata non ancora emessa');
});

it('vendita del 04/01 con la rata 1 ancora in bozza: saldo −€ 130,14, di cui € 40,00 versati sulla rata non emessa; la scheda dice il conguaglio', function () {
    $s = t4e_cgScenario();
    t4e_cgVersa($s, 40.00);
    t4e_cgVendita($this, $s, '2026-01-04');

    $stats = t4e_cgStats($this, $s, $s['ugo']);
    expect([$stats['saldo_raw'], $stats['versato_su_bozze_raw'], $stats['credito_disponibile_raw'], $stats['credito_conguaglio_raw']])->toBe([-13014, 4000, 9014, -9014]);
});

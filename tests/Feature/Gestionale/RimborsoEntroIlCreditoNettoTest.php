<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il rimborso di una persona non supera il suo credito netto nella gestione (decisione 880 (2)), nel riquadro «Rimborsa» e nell'azione: la stessa lettura
 * della card «Credito disponibile» (`CreditoService::nettoDellaPersona`).
 *
 * Lo scenario è quello del laboratorio sulla 1.12.0-beta.16: Ugo proprietario dell'Interno 1, preventivo di € 1.200,00 in 12 rate da € 100,00 dal 05/01/2026.
 * Emesse le rate 1–4, Ugo le paga (€ 400,00) e il 1° maggio vende a Elsa. Per i suoi 120 giorni doveva 120000 × 120 / 365 = 39452: il conguaglio gli rende
 * 548 (nei saldi della gestione: Ugo −548, Elsa +548). Elsa paga la rata 5 e i € 5,48 del conguaglio insieme, € 105,48: sulla quota della rata 5 restano
 * € 5,48 in più. Prima il riquadro glieli offriva e li pagava, e lei risultava con € 5,48 da versare. Le cifre sono in centesimi.
 *
 * Il netto della gestione si distribuisce fra le quote offerte: la somma dei massimi non lo supera mai (il caso di Ugo con due quote a credito).
 *
 * Cosa resta scoperto: la corsa fra due rimborsi insieme (il blocco delle quote non si vede su SQLite; lo stallo qui è simulato) e MySQL; la pagina a
 * video (le frasi nel vitest dell'estratto conto).
 */

use App\Actions\Gestionale\Movimenti\StoreIncassoRateAction;
use App\Actions\Gestionale\Rimborsi\RimborsaCreditoAction;
use App\Actions\PianoRate\GeneratePianoRateAction;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\PianoConto;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\Rata;
use App\Models\Gestionale\RataQuote;
use App\Models\Gestionale\ScritturaContabile;
use App\Models\Gestione;
use App\Models\Immobile;
use App\Models\Saldo;
use App\Models\Tabella;
use App\Models\User;
use App\Services\Gestionale\CreditoService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/GestionaleTestHelpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-05-20 10:00:00');
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $permesso = Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']);
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo($permesso);
    $this->user = User::factory()->create();
    $this->user->assignRole($ruolo);
});

// ─── Aiuti (prefisso renc) ───────────────────────────────────────────────────────────────────────────────────────────────────

function rencScenario(): array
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
    $unita = Immobile::create(['condominio_id' => $c->id, 'tipo' => 'appartamento', 'codice_immobile' => "RENC-{$seq}", 'nome' => 'Interno 1', 'interno' => '1']);
    DB::table('quote_tabella')->insert(['tabella_id' => $tabella->id, 'immobile_id' => $unita->id, 'valore' => 1000.0, 'created_at' => now(), 'updated_at' => now()]);

    $banca = ContoContabile::create(['condominio_id' => $c->id, 'codice' => '10.10', 'nome' => 'Banca', 'tipo' => 'attivo', 'ruolo' => 'banca', 'categoria' => 'liquidita']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '10.20', 'nome' => 'Crediti verso condomini', 'tipo' => 'attivo', 'ruolo' => 'crediti_condomini', 'categoria' => 'crediti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '20.10', 'nome' => 'Anticipi', 'tipo' => 'passivo', 'ruolo' => 'anticipi_condomini', 'categoria' => 'debiti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '20.20', 'nome' => 'Gestione rate', 'tipo' => 'passivo', 'ruolo' => 'gestione_rate', 'categoria' => 'debiti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '30.10', 'nome' => 'Passate gestioni', 'tipo' => 'passivo', 'ruolo' => 'passate_gestioni', 'categoria' => 'debiti']);
    $cassa = Cassa::create(['condominio_id' => $c->id, 'conto_contabile_id' => $banca->id, 'nome' => 'Banca principale', 'tipo' => 'banca', 'attiva' => true, 'saldo_iniziale' => 100000]);

    $ugo = Anagrafica::forceCreate(['nome' => 'Ugo Venditore', 'email' => "renc-u{$seq}@test.it", 'indirizzo' => 'Via Roma 1', 'codice_fiscale' => 'RENCUGOXXXX' . str_pad((string) $seq, 5, '0', STR_PAD_LEFT)]);
    $elsa = Anagrafica::forceCreate(['nome' => 'Elsa Acquirente', 'email' => "renc-e{$seq}@test.it", 'indirizzo' => 'Via Roma 1', 'codice_fiscale' => 'RENCELSAXXX' . str_pad((string) $seq, 5, '0', STR_PAD_LEFT)]);
    $ugo->condomini()->syncWithoutDetaching([$c->id]);
    $elsa->condomini()->syncWithoutDetaching([$c->id]);
    $riga = DB::table('anagrafica_immobile')->insertGetId(['anagrafica_id' => $ugo->id, 'immobile_id' => $unita->id, 'tipologia' => 'proprietario', 'quota' => 100, 'attivo' => true, 'data_inizio' => '2019-01-01', 'data_fine' => null, 'created_at' => now(), 'updated_at' => now()]);

    $piano = PianoRate::create([
        'gestione_id' => $g->id, 'condominio_id' => $c->id, 'esercizio_id' => $e->id, 'nome' => 'Preventivo 2026', 'stato' => 'approvato', 'tipo' => 'ordinario',
        'numero_rate' => 12, 'giorno_scadenza' => 5, 'data_prima_scadenza' => '2026-01-05', 'metodo_distribuzione' => 'prima_rata', 'applica_saldi' => true,
    ]);
    app(GeneratePianoRateAction::class)->execute($piano, forzaApplicazioneSaldi: true, esercizio: $e);

    return compact('c', 'e', 'g', 'unita', 'ugo', 'elsa', 'riga', 'piano', 'cassa');
}

function rencEmetti($test, array $s, array $numeri): void
{
    $test->actingAs($test->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $s['piano']]), [
        'rate_ids' => array_map(fn ($n) => Rata::where('piano_rate_id', $s['piano']->id)->where('numero_rata', $n)->value('id'), $numeri),
        'data_emissione' => '2026-01-10', 'invia_notifiche' => false,
    ])->assertSessionHasNoErrors();
}

function rencQuota(array $s, Anagrafica $chi, int $n): RataQuote
{
    $rata = Rata::where('piano_rate_id', $s['piano']->id)->where('numero_rata', $n)->firstOrFail();

    return RataQuote::where('rata_id', $rata->id)->where('anagrafica_id', $chi->id)->firstOrFail();
}

/**
 * Un versamento di `$chi` sulle rate date, in centesimi: sulla riga va quello che la quota deve ancora, il di più è l'eccedenza e resta sulla quota.
 *
 * @param array<int,int> $rate [numero rata => centesimi versati]
 */
function rencIncassa(array $s, Anagrafica $chi, array $rate, string $il): void
{
    $righe = [];
    $eccedenza = 0;
    foreach ($rate as $n => $versato) {
        $quota = rencQuota($s, $chi, $n);
        $sullaRiga = min($versato, (int) $quota->importo - (int) $quota->importo_pagato);
        $righe[] = ['rata_id' => $quota->id, 'importo' => $sullaRiga / 100];
        $eccedenza += $versato - $sullaRiga;
    }
    app(StoreIncassoRateAction::class)->execute([
        'pagante_id' => $chi->id, 'cassa_id' => $s['cassa']->id, 'gestione_id' => $s['g']->id, 'data_pagamento' => $il, 'importo_totale' => array_sum($rate) / 100,
        'descrizione' => 'Bonifico', 'eccedenza' => $eccedenza / 100, 'dettaglio_pagamenti' => $righe,
    ], $s['c'], $s['e']);
}

/** Il caso del laboratorio fino al versamento di Elsa sulla rata 5. */
function rencCasoElsa($test, int $versatoElsa): array
{
    $s = rencScenario();
    rencEmetti($test, $s, [1, 2, 3, 4]);
    rencIncassa($s, $s['ugo'], [1 => 10000, 2 => 10000, 3 => 10000, 4 => 10000], '2026-04-20');
    $test->actingAs($test->user)->post(route('admin.gestionale.immobili.passaggi.store', [$s['c'], $s['unita']]), [
        'tipo' => 'vendita', 'riga_uscente_id' => $s['riga'], 'anagrafica_entrante_id' => $s['elsa']->id, 'decorrenza' => '2026-05-01',
        'quota' => 100, 'tipologia' => 'proprietario', 'copia_autentica' => true, 'copia_autentica_il' => '2026-05-06',
        'estremi_titolo' => 'atto notaio Verdi, rep. 12345', 'pertinenze' => [], 'ho_letto' => true, 'nota_cancello' => 'Rogito letto',
    ])->assertSessionHasNoErrors()->assertRedirect();
    expect((int) Saldo::where('anagrafica_id', $s['elsa']->id)->whereNotNull('subentro_id')->sum('saldo_iniziale'))->toBe(548);
    rencEmetti($test, $s, [5]);
    rencIncassa($s, $s['elsa'], [5 => $versatoElsa], '2026-05-18');

    return $s;
}

function rencPagina($test, array $s, Anagrafica $chi): array
{
    return $test->actingAs($test->user)->get(route('admin.gestionale.anagrafiche.estratto-conto', [$s['c'], $chi]))->assertOk()->viewData('page')['props'];
}

function rencRimborsa($test, array $s, Anagrafica $chi, RataQuote $da, string $euro)
{
    return $test->actingAs($test->user)->post(route('admin.gestionale.anagrafiche.rimborsi.store', [$s['c'], $chi]), [
        'rata_quote_id' => $da->id, 'cassa_id' => $s['cassa']->id, 'data_rimborso' => '2026-05-19', 'importo' => $euro,
    ]);
}

function rencRimborsi(array $s): int
{
    return DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->where('tipo_movimento', 'rimborso_condomino')->count();
}

// ─── Il caso di Elsa ─────────────────────────────────────────────────────────────────────────────────────────────────────────

it('Elsa ha pagato la rata 5 con i € 5,48 del conguaglio: il credito netto è zero, il riquadro non offre niente e il rimborso si rifiuta senza scrivere', function () {
    $s = rencCasoElsa($this, 10548);
    $quota = rencQuota($s, $s['elsa'], 5);
    expect([(int) $quota->importo, (int) $quota->importo_pagato, $quota->credito_disponibile])->toBe([10000, 10548, 548]);

    $pagina = rencPagina($this, $s, $s['elsa']);
    expect([$pagina['stats']['saldo_raw'], $pagina['stats']['credito_disponibile_raw'], $pagina['stats']['credito_da_versare_raw']])->toBe([0, 0, 0])
        ->and($pagina['rimborso']['quote'])->toBe([])
        ->and($pagina['rimborso']['frase_coperto'])->toBe('€ 5,48 di credito sulle quote non si rimborsano: coprono quello che Elsa Acquirente ha ancora da versare nella stessa gestione (rate non pagate o conguaglio di un passaggio).');

    rencRimborsa($this, $s, $s['elsa'], $quota, '5,48')->assertSessionHasErrors([
        'importo' => 'Non puoi rimborsare questo credito: Elsa Acquirente nella gestione «Ordinaria 2026» ha da versare almeno altrettanto, fra rate non pagate e conguaglio di un passaggio.',
    ]);
    // Il conguaglio da versare è di Elsa; quello di Ugo è a credito, e non si cita come dovuto.
    $conguaglio = fn (Anagrafica $chi) => app(CreditoService::class)->gestioniConConguaglioDaVersare($s['c']->id, $chi->id);
    expect($conguaglio($s['elsa']))->toBe([$s['g']->id])->and($conguaglio($s['ugo']))->toBe([]);
    expect(rencRimborsi($s))->toBe(0)
        ->and((int) $quota->fresh()->importo_pagato)->toBe(10548)
        // Ugo resta con il suo credito di € 5,48 dal conguaglio, nei saldi.
        ->and(rencPagina($this, $s, $s['ugo'])['stats']['saldo_raw'])->toBe(-548);
});

it('rimborso parziale: Elsa versa € 120,00, il conguaglio ne copre € 5,48 e si rimborsano solo € 14,52', function () {
    $s = rencCasoElsa($this, 12000);
    $quota = rencQuota($s, $s['elsa'], 5);
    expect($quota->credito_disponibile)->toBe(2000);

    $rimborso = rencPagina($this, $s, $s['elsa'])['rimborso'];
    expect(collect($rimborso['quote'])->pluck('credito_cents')->all())->toBe([1452])
        ->and($rimborso['quote'][0]['credito_euro'])->toBe('14,52')
        ->and($rimborso['quote'][0]['frase_limite'])->toBe('Di questo credito di € 20,00 si rimborsano € 14,52: il resto copre quello che Elsa Acquirente ha ancora da versare nella stessa gestione.')
        ->and($rimborso['frase_coperto'])->toStartWith('€ 5,48 di credito sulle quote non si rimborsano');

    rencRimborsa($this, $s, $s['elsa'], $quota, '14,53')->assertSessionHasErrors([
        'importo' => 'Puoi rimborsare al massimo € 14,52: è il credito di Elsa Acquirente nella gestione «Ordinaria 2026», tolto quello che ha ancora da versare lì.',
    ]);
    expect(rencRimborsi($s))->toBe(0);

    rencRimborsa($this, $s, $s['elsa'], $quota, '14,52')->assertSessionHasNoErrors();
    expect(rencRimborsi($s))->toBe(1)
        ->and($quota->fresh()->credito_disponibile)->toBe(548);

    // Dopo, il netto è zero: niente altro da offrire, e il saldo non ha niente da versare né da avere.
    $dopo = rencPagina($this, $s, $s['elsa']);
    expect($dopo['rimborso']['quote'])->toBe([])
        ->and([$dopo['stats']['saldo_raw'], $dopo['stats']['credito_disponibile_raw'], $dopo['stats']['credito_da_versare_raw']])->toBe([0, 0, 0]);
});

// ─── Senza debiti, e il debito che conta ─────────────────────────────────────────────────────────────────────────────────────

it('controprova senza debiti: Ugo versa € 120,00 sulla rata 1, e i € 20,00 in più si offrono e si rimborsano per intero, senza frasi di limite', function () {
    $s = rencScenario();
    rencEmetti($this, $s, [1]);
    rencIncassa($s, $s['ugo'], [1 => 12000], '2026-01-20');
    $quota = rencQuota($s, $s['ugo'], 1);

    $rimborso = rencPagina($this, $s, $s['ugo'])['rimborso'];
    expect(collect($rimborso['quote'])->pluck('credito_cents')->all())->toBe([2000])
        ->and($rimborso['quote'][0]['frase_limite'])->toBeNull()
        ->and($rimborso['frase_coperto'])->toBeNull();

    rencRimborsa($this, $s, $s['ugo'], $quota, '20,00')->assertSessionHasNoErrors();
    expect(rencRimborsi($s))->toBe(1)
        ->and($quota->fresh()->credito_disponibile)->toBe(0);
});

it('una rata emessa e non pagata della stessa gestione toglie dal rimborsabile; quella di un\'altra gestione no', function () {
    $s = rencScenario();
    rencEmetti($this, $s, [1, 2]);
    rencIncassa($s, $s['ugo'], [1 => 13000], '2026-01-20');
    $quota = rencQuota($s, $s['ugo'], 1);

    // € 30,00 in più sulla rata 1, € 100,00 della rata 2 da pagare: niente rimborso. Ugo non ha passaggi: il conguaglio non si cita.
    $rimborso = rencPagina($this, $s, $s['ugo'])['rimborso'];
    expect($rimborso['quote'])->toBe([])
        ->and($rimborso['frase_coperto'])->toBe('€ 30,00 di credito sulle quote non si rimborsano: coprono quello che Ugo Venditore ha ancora da versare nella stessa gestione (rate non pagate).');
    rencRimborsa($this, $s, $s['ugo'], $quota, '30,00')->assertSessionHasErrors([
        'importo' => 'Non puoi rimborsare questo credito: Ugo Venditore nella gestione «Ordinaria 2026» ha da versare almeno altrettanto, in rate non pagate.',
    ]);
    expect(rencRimborsi($s))->toBe(0);

    // Pagata la rata 2, il debito dei lavori (un'altra gestione, € 500,00 emessi e non pagati) non lo ferma: il credito di una gestione non copre l'altra.
    rencIncassa($s, $s['ugo'], [2 => 10000], '2026-02-20');
    $lavori = Gestione::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Lavori tetto', 'tipo' => 'straordinaria', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31']);
    legaAEsercizio($s['e'], $lavori->id);
    $pianoLavori = PianoRate::create(['condominio_id' => $s['c']->id, 'gestione_id' => $lavori->id, 'esercizio_id' => $s['e']->id, 'nome' => 'Tetto', 'numero_rate' => 1, 'stato' => 'approvato', 'tipo' => 'straordinario']);
    $rata = Rata::create(['piano_rate_id' => $pianoLavori->id, 'numero_rata' => 1, 'data_scadenza' => '2026-03-31', 'data_emissione' => '2026-03-01', 'importo_totale' => 50000, 'stato' => 'emessa']);
    RataQuote::create(['rata_id' => $rata->id, 'anagrafica_id' => $s['ugo']->id, 'immobile_id' => $s['unita']->id, 'importo' => 50000, 'importo_pagato' => 0, 'stato' => 'da_pagare', 'data_scadenza' => '2026-03-31']);

    expect(collect(rencPagina($this, $s, $s['ugo'])['rimborso']['quote'])->pluck('credito_cents')->all())->toBe([3000]);
    rencRimborsa($this, $s, $s['ugo'], $quota, '30,00')->assertSessionHasNoErrors();
    expect(rencRimborsi($s))->toBe(1);
});

// ─── Più quote a credito nella stessa gestione ───────────────────────────────────────────────────────────────────────────────

/** Ugo: rate 1–3 emesse da € 100,00, € 200,00 versati sulla rata 1 e altri € 200,00 sulla rata 2; con `$terza` ne paga una parte della rata 3. */
function rencDueQuoteACredito($test, int $terza = 0): array
{
    $s = rencScenario();
    rencEmetti($test, $s, [1, 2, 3]);
    rencIncassa($s, $s['ugo'], [1 => 20000], '2026-01-20');
    rencIncassa($s, $s['ugo'], [2 => 20000], '2026-02-20');
    if ($terza > 0) {
        rencIncassa($s, $s['ugo'], [3 => $terza], '2026-03-20');
    }
    expect([rencQuota($s, $s['ugo'], 1)->credito_disponibile, rencQuota($s, $s['ugo'], 2)->credito_disponibile])->toBe([10000, 10000]);

    return $s;
}

/** [rata => centesimi offerti] nel riquadro «Rimborsa». */
function rencOfferte(array $pagina): array
{
    return collect($pagina['rimborso']['quote'])->mapWithKeys(fn (array $q) => [$q['rata'] => $q['credito_cents']])->all();
}

it('Ugo ha € 100,00 di credito sulla rata 1 e € 100,00 sulla 2, e deve la 3: il riquadro offre in tutto € 100,00, il netto', function () {
    $s = rencDueQuoteACredito($this);

    $pagina = rencPagina($this, $s, $s['ugo']);
    expect($pagina['stats']['credito_disponibile_raw'])->toBe(10000)
        ->and(rencOfferte($pagina))->toBe([1 => 10000])
        ->and(array_sum(rencOfferte($pagina)))->toBeLessThanOrEqual(app(CreditoService::class)->tettoDelRimborso($s['c']->id, $s['ugo']->id)[$s['g']->id])
        ->and($pagina['rimborso']['quote'][0]['frase_limite'])->toBeNull()
        ->and($pagina['rimborso']['frase_coperto'])->toBe('€ 100,00 di credito sulle quote non si rimborsano: coprono quello che Ugo Venditore ha ancora da versare nella stessa gestione (rate non pagate).');

    // Il massimo offerto si rimborsa per intero; dopo non si offre più niente, e la seconda quota si rifiuta con la frase senza conguaglio.
    rencRimborsa($this, $s, $s['ugo'], rencQuota($s, $s['ugo'], 1), '100,00')->assertSessionHasNoErrors();
    expect(rencPagina($this, $s, $s['ugo'])['rimborso']['quote'])->toBe([]);
    rencRimborsa($this, $s, $s['ugo'], rencQuota($s, $s['ugo'], 2), '100,00')->assertSessionHasErrors([
        'importo' => 'Non puoi rimborsare questo credito: Ugo Venditore nella gestione «Ordinaria 2026» ha da versare almeno altrettanto, in rate non pagate.',
    ]);
    expect(rencRimborsi($s))->toBe(1);
});

it('il netto diviso fra due quote: € 100,00 e € 50,00 offerti, la somma è il netto, e la frase dice che il massimo è della gestione', function () {
    // La rata 3 pagata per metà: restano da versare € 50,00, e il netto è € 150,00.
    $s = rencDueQuoteACredito($this, 5000);

    $pagina = rencPagina($this, $s, $s['ugo']);
    expect(rencOfferte($pagina))->toBe([1 => 10000, 2 => 5000])
        ->and(array_sum(rencOfferte($pagina)))->toBe(app(CreditoService::class)->tettoDelRimborso($s['c']->id, $s['ugo']->id)[$s['g']->id])
        ->and($pagina['rimborso']['quote'][0]['frase_limite'])->toBeNull()
        ->and($pagina['rimborso']['quote'][1]['frase_limite'])->toBe('Di questo credito di € 100,00 qui si offrono € 50,00: fra tutte le sue quote in questa gestione si rimborsano al massimo € 150,00, perché il resto del credito copre quello che Ugo Venditore ha ancora da versare lì.')
        ->and($pagina['rimborso']['frase_coperto'])->toStartWith('€ 50,00 di credito sulle quote non si rimborsano');

    // Rimborsati i due massimi offerti, il netto è finito: niente altro da offrire.
    rencRimborsa($this, $s, $s['ugo'], rencQuota($s, $s['ugo'], 2), '50,00')->assertSessionHasNoErrors();
    expect(rencOfferte(rencPagina($this, $s, $s['ugo'])))->toBe([1 => 10000]);
    rencRimborsa($this, $s, $s['ugo'], rencQuota($s, $s['ugo'], 1), '100,00')->assertSessionHasNoErrors();
    expect(rencRimborsi($s))->toBe(2)
        ->and(rencPagina($this, $s, $s['ugo'])['rimborso']['quote'])->toBe([]);
});

// ─── Lo stallo con un incasso ────────────────────────────────────────────────────────────────────────────────────────────────

it('uno stallo al primo tentativo non fa fallire il rimborso: riparte da capo e scrive una volta sola', function () {
    // Il nuovo tentativo c'è solo per la transazione più esterna, e quella della prova la avvolgerebbe: un database a parte, senza niente attorno.
    $diSerie = config('database.default');
    config(['database.connections.stallo' => ['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true], 'database.default' => 'stallo']);
    try {
        Artisan::call('migrate', ['--force' => true]);
        $s = rencScenario();
        $quota = rencQuota($s, $s['ugo'], 1);
        Rata::whereKey($quota->rata_id)->update(['stato' => 'emessa']);
        $quota->forceFill(['importo_pagato' => 12000])->save();
        expect(DB::transactionLevel())->toBe(0);

        $tentativi = 0;
        ScritturaContabile::created(function () use (&$tentativi) {
            if (++$tentativi === 1) {
                throw new \PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction');
            }
        });

        app(RimborsaCreditoAction::class)->execute($s['c'], $s['e'], $quota, $s['cassa'], CarbonImmutable::parse('2026-05-19'), 2000, null);

        expect($tentativi)->toBe(2)
            ->and(rencRimborsi($s))->toBe(1)
            ->and($quota->fresh()->credito_disponibile)->toBe(0);
    } finally {
        config(['database.default' => $diSerie]);
        DB::purge('stallo');
    }
});

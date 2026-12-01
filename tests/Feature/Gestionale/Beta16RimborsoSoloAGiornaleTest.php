<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il rimborso del credito si ferma a ciò che è già nei conti (`RataQuote::creditoRimborsabile`): il riporto da un esercizio passato (sta fra
 * le «Passate gestioni» dal saldo di apertura), l'eccedenza di un versamento (l'incasso l'ha scritta fra i crediti verso condomini) e ogni
 * credito di una quota già a giornale. Le entrate dell'anno di una quota non ancora a giornale aspettano l'emissione della rata: prima di
 * allora sono una previsione, e il condominio darebbe denaro che non ha ancora ricevuto.
 *
 * Lo scenario: «Spese generali» € 1.200,00 su «Proprietà» (A di Ugo 500, C di Bice 500) e «Proventi antenna», di tipo entrata, € 240,00 su
 * «Antenna» (A 500, box B di Bice 500), 12 rate «tutte le rate» dal 05/01/2026, tutte in bozza. Per rata, a mano: A 5000 − 1000 = 4000,
 * C 5000, il box −1000 (la sola spesa negativa delle entrate). Con un credito di Bice sul box di € 60,00 dal 2025, il box porta anche
 * −500 di riporto per rata: −1500, di cui 500 rimborsabili subito e 1000 dopo l'emissione. Le cifre sono in centesimi.
 */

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
use App\Models\Gestione;
use App\Models\Immobile;
use App\Models\Saldo;
use App\Models\Tabella;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/GestionaleTestHelpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-03-01 12:00:00'));
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $permesso = Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']);
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo($permesso);
    $this->user = User::factory()->create();
    $this->user->assignRole($ruolo);
});

// ─── Aiuti (prefisso t4e_rsg) ────────────────────────────────────────────────────────────────────────────────────────────────

function t4e_rsgCondominio(): array
{
    static $seq = 0;
    $seq++;
    $c = Condominio::factory()->create();
    $e = Esercizio::factory()->create(['condominio_id' => $c->id, 'nome' => 'Esercizio 2026', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31', 'stato' => 'aperto']);
    $g = Gestione::factory()->create(['condominio_id' => $c->id, 'nome' => 'Ordinaria 2026', 'tipo' => 'ordinaria', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31']);
    legaAEsercizio($e, $g->id);
    $pc = PianoConto::create(['condominio_id' => $c->id, 'gestione_id' => $g->id, 'nome' => 'PC']);
    $banca = ContoContabile::create(['condominio_id' => $c->id, 'codice' => '10.10', 'nome' => 'Banca', 'tipo' => 'attivo', 'ruolo' => 'banca', 'categoria' => 'liquidita']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '10.20', 'nome' => 'Crediti verso condomini', 'tipo' => 'attivo', 'ruolo' => 'crediti_condomini', 'categoria' => 'crediti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '20.10', 'nome' => 'Anticipi', 'tipo' => 'passivo', 'ruolo' => 'anticipi_condomini', 'categoria' => 'debiti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '20.20', 'nome' => 'Gestione rate', 'tipo' => 'passivo', 'ruolo' => 'gestione_rate', 'categoria' => 'debiti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '30.10', 'nome' => 'Passate gestioni', 'tipo' => 'passivo', 'ruolo' => 'passate_gestioni', 'categoria' => 'debiti']);
    $cassa = Cassa::create(['condominio_id' => $c->id, 'conto_contabile_id' => $banca->id, 'nome' => 'Banca principale', 'tipo' => 'banca', 'attiva' => true, 'saldo_iniziale' => 500000]);

    return ['c' => $c, 'e' => $e, 'g' => $g, 'pc' => $pc, 'cassa' => $cassa, 'seq' => $seq, 'persone' => [], 'unita' => []];
}

function t4e_rsgUnita(array &$s, string $codice, string $chi, string $nome): void
{
    $s['unita'][$codice] = Immobile::create(['condominio_id' => $s['c']->id, 'tipo' => 'appartamento', 'codice_immobile' => "T4ERSG-{$s['seq']}-{$codice}", 'nome' => "Interno {$codice}", 'interno' => $codice]);
    if (! isset($s['persone'][$chi])) {
        $s['persone'][$chi] = Anagrafica::forceCreate(['nome' => $nome, 'email' => "t4ersg-{$chi}{$s['seq']}@test.it", 'indirizzo' => 'Via Roma 1', 'codice_fiscale' => strtoupper(str_pad("RSG{$chi}{$s['seq']}", 16, 'X'))]);
        $s['persone'][$chi]->condomini()->syncWithoutDetaching([$s['c']->id]);
    }
    DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $s['persone'][$chi]->id, 'immobile_id' => $s['unita'][$codice]->id, 'tipologia' => 'proprietario', 'quota' => 100, 'attivo' => true, 'data_inizio' => '2019-01-01', 'created_at' => now(), 'updated_at' => now()]);
}

function t4e_rsgVoce(array $s, string $nome, string $tipo, int $importo, array $millesimi): void
{
    $conto = Conto::create(['piano_conto_id' => $s['pc']->id, 'nome' => $nome, 'tipo' => $tipo, 'natura_spesa' => 'ordinaria', 'importo' => $importo]);
    $t = Tabella::create(['condominio_id' => $s['c']->id, 'nome' => "Tabella {$nome}", 'tipo' => 'standard', 'quota' => 'millesimi', 'attiva' => true]);
    $ctm = DB::table('conto_tabella_millesimale')->insertGetId(['conto_id' => $conto->id, 'tabella_id' => $t->id, 'coefficiente' => 100, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('conto_tabella_ripartizioni')->insert(['conto_tabella_millesimale_id' => $ctm, 'soggetto' => 'proprietario', 'percentuale' => 100, 'created_at' => now(), 'updated_at' => now()]);
    foreach ($millesimi as $codice => $valore) {
        DB::table('quote_tabella')->insert(['tabella_id' => $t->id, 'immobile_id' => $s['unita'][$codice]->id, 'valore' => (float) $valore, 'created_at' => now(), 'updated_at' => now()]);
    }
}

function t4e_rsgSaldo(array $s, string $chi, string $codice, int $importo): void
{
    Saldo::create(['esercizio_id' => $s['e']->id, 'condominio_id' => $s['c']->id, 'anagrafica_id' => $s['persone'][$chi]->id, 'immobile_id' => $s['unita'][$codice]->id,
        'gestione_id' => $s['g']->id, 'saldo_iniziale' => $importo, 'origine' => 'manuale', 'is_applicato' => false]);
}

function t4e_rsgPiano(array $s, string $metodo): array
{
    $s['piano'] = PianoRate::create([
        'gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e']->id, 'nome' => 'Preventivo 2026', 'stato' => 'approvato', 'tipo' => 'ordinario',
        'numero_rate' => 12, 'giorno_scadenza' => 5, 'data_prima_scadenza' => '2026-01-05', 'metodo_distribuzione' => $metodo, 'applica_saldi' => true,
    ]);
    app(GeneratePianoRateAction::class)->execute($s['piano'], forzaApplicazioneSaldi: true, esercizio: $s['e']);

    return $s;
}

/** Lo scenario dell'antenna; con `$saldoBox` il credito di Bice sul box dal 2025. */
function t4e_rsgEntrata(int $saldoBox = 0): array
{
    $s = t4e_rsgCondominio();
    t4e_rsgUnita($s, 'A', 'ugo', 'Ugo Uno');
    t4e_rsgUnita($s, 'C', 'bice', 'Bice Due');
    t4e_rsgUnita($s, 'B', 'bice', 'Bice Due');
    t4e_rsgVoce($s, 'Spese generali', 'spesa', 120000, ['A' => 500, 'C' => 500]);
    t4e_rsgVoce($s, 'Proventi antenna', 'entrata', 24000, ['A' => 500, 'B' => 500]);
    if ($saldoBox !== 0) {
        t4e_rsgSaldo($s, 'bice', 'B', $saldoBox);
    }

    return t4e_rsgPiano($s, 'tutte_rate');
}

/** € 1.200,00 su «Proprietà» (A di Ugo, B di Bice, 500 a testa) e un credito di Ugo dal 2025, con il metodo dato. */
function t4e_rsgRiporto(string $metodo, int $saldoUgo): array
{
    $s = t4e_rsgCondominio();
    t4e_rsgUnita($s, 'A', 'ugo', 'Ugo Uno');
    t4e_rsgUnita($s, 'B', 'bice', 'Bice Due');
    t4e_rsgVoce($s, 'Spese generali', 'spesa', 120000, ['A' => 500, 'B' => 500]);
    t4e_rsgSaldo($s, 'ugo', 'A', $saldoUgo);

    return t4e_rsgPiano($s, $metodo);
}

function t4e_rsgQuota(array $s, string $chi, string $codice, int $n): RataQuote
{
    $rata = Rata::where('piano_rate_id', $s['piano']->id)->where('numero_rata', $n)->firstOrFail();

    return RataQuote::where('rata_id', $rata->id)->where('anagrafica_id', $s['persone'][$chi]->id)->where('immobile_id', $s['unita'][$codice]->id)->firstOrFail();
}

function t4e_rsgPassateId(array $s): int
{
    return (int) ContoContabile::where('condominio_id', $s['c']->id)->where('ruolo', 'passate_gestioni')->value('id');
}

function t4e_rsgRimborsa($test, array $s, string $chi, RataQuote $da, int $importo, string $il = '2026-02-20')
{
    return $test->actingAs($test->user)->post(route('admin.gestionale.anagrafiche.rimborsi.store', [$s['c'], $s['persone'][$chi]]), [
        'rata_quote_id' => $da->id, 'cassa_id' => $s['cassa']->id, 'data_rimborso' => $il, 'importo' => number_format($importo / 100, 2, ',', ''),
    ]);
}

function t4e_rsgEmetti($test, array $s, array $numeri, string $il): void
{
    $test->actingAs($test->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $s['piano']]), [
        'rate_ids' => array_map(fn ($n) => Rata::where('piano_rate_id', $s['piano']->id)->where('numero_rata', $n)->value('id'), $numeri),
        'data_emissione' => $il, 'invia_notifiche' => false,
    ])->assertSessionHasNoErrors();
}

function t4e_rsgRimborsi(array $s): int
{
    return (int) DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->where('tipo_movimento', 'rimborso_condomino')->count();
}

function t4e_rsgModulo($test, array $s, string $chi): array
{
    return $test->actingAs($test->user)->get(route('admin.gestionale.anagrafiche.estratto-conto', [$s['c'], $s['persone'][$chi]]))
        ->assertOk()->viewData('page')['props']['rimborso'];
}

/** [ruolo, verso, importo] delle righe di una scrittura, in ordine. */
function t4e_rsgRighe(int $scritturaId): array
{
    return DB::table('righe_scritture')->join('conti_contabili', 'conti_contabili.id', '=', 'righe_scritture.conto_contabile_id')
        ->where('righe_scritture.scrittura_id', $scritturaId)->get(['conti_contabili.ruolo', 'righe_scritture.tipo_riga', 'righe_scritture.importo'])
        ->map(fn ($r) => [$r->ruolo, $r->tipo_riga, (int) $r->importo])->sortBy(fn ($r) => sprintf('%s|%s|%012d', ...$r))->values()->all();
}

function t4e_rsgUltimoRimborso(array $s): int
{
    return (int) DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->where('tipo_movimento', 'rimborso_condomino')->max('id');
}

// ─── Il metodo, sulle quattro origini ────────────────────────────────────────────────────────────────────────────────────────

it('le entrate dell\'anno su una rata in bozza non si rimborsano; emessa la rata, si rimborsano per intero', function () {
    $s = t4e_rsgEntrata();
    $box1 = t4e_rsgQuota($s, 'bice', 'B', 1);
    expect([(int) $box1->credito_disponibile, $box1->creditoRimborsabile(t4e_rsgPassateId($s))])->toBe([1000, 0]);

    t4e_rsgEmetti($this, $s, [1], '2026-02-10');
    expect($box1->fresh()->creditoRimborsabile(t4e_rsgPassateId($s)))->toBe(1000);
});

it('il riporto del 2025 si rimborsa anche con la rata in bozza: sulla rata 0 (metodo «rata zero») e sulla rata 1 (metodo «prima rata»)', function () {
    // Rata zero: Ugo ha −3000 di riporto sulla rata 0, nessuna spesa. Prima rata: la rata 1 di Ugo è 5000 − 6000 = −1000.
    $zero = t4e_rsgRiporto('rata_zero', -3000);
    $prima = t4e_rsgRiporto('prima_rata', -6000);

    expect(t4e_rsgQuota($zero, 'ugo', 'A', 0)->creditoRimborsabile(t4e_rsgPassateId($zero)))->toBe(3000)
        ->and(t4e_rsgQuota($prima, 'ugo', 'A', 1)->creditoRimborsabile(t4e_rsgPassateId($prima)))->toBe(1000);
});

it('la quota ferma, senza il dettaglio del calcolo, è tutta riporto e si rimborsa; l\'eccedenza su una rata in bozza si rimborsa', function () {
    $zero = t4e_rsgRiporto('rata_zero', -3000);
    $ferma = t4e_rsgQuota($zero, 'ugo', 'A', 0);
    DB::table('rate_quote')->where('id', $ferma->id)->update(['regole_calcolo' => null]);
    expect($ferma->fresh()->fermaSenzaDettaglio())->toBeTrue()
        ->and($ferma->fresh()->creditoRimborsabile(t4e_rsgPassateId($zero)))->toBe(3000);

    // L'eccedenza dei dati di prima: € 60,00 versati sulla rata 1 di C (5000), in bozza.
    $s = t4e_rsgEntrata();
    $c1 = t4e_rsgQuota($s, 'bice', 'C', 1);
    DB::table('rate_quote')->where('id', $c1->id)->update(['importo_pagato' => 6000]);
    expect($c1->fresh()->creditoRimborsabile(t4e_rsgPassateId($s)))->toBe(1000);
});

// ─── Dalla rotta ─────────────────────────────────────────────────────────────────────────────────────────────────────────────

it('dalla rotta: il rimborso delle entrate su una rata in bozza si rifiuta con la frase, e non scrive niente', function () {
    $s = t4e_rsgEntrata();
    $box1 = t4e_rsgQuota($s, 'bice', 'B', 1);

    t4e_rsgRimborsa($this, $s, 'bice', $box1, 1000)->assertSessionHasErrors([
        'importo' => '€ 10,00 di questo credito sono entrate dell\'anno sulla rata 1, ancora da emettere: si rimborsano quando la rata sarà emessa.',
    ]);
    expect(t4e_rsgRimborsi($s))->toBe(0)
        ->and((int) $box1->fresh()->credito_disponibile)->toBe(1000);
});

it('dalla rotta: la quota mista del box (−1000 di entrate e −500 di riporto) rimborsa € 5,00 ora, da «Passate gestioni», e il resto dopo l\'emissione', function () {
    $s = t4e_rsgEntrata(saldoBox: -6000);
    $box1 = t4e_rsgQuota($s, 'bice', 'B', 1);
    expect($box1->componenti())->toBe(['spesa' => -1000, 'riporto' => -500, 'dettaglio' => true]);

    t4e_rsgRimborsa($this, $s, 'bice', $box1, 1500)->assertSessionHasErrors([
        'importo' => 'Puoi rimborsare al massimo € 5,00: gli altri € 10,00 sono entrate dell\'anno sulla rata 1, ancora da emettere. Si rimborsano quando la rata sarà emessa.',
    ]);
    expect(t4e_rsgRimborsi($s))->toBe(0);

    t4e_rsgRimborsa($this, $s, 'bice', $box1, 500)->assertSessionHasNoErrors();
    expect(t4e_rsgRighe(t4e_rsgUltimoRimborso($s)))->toBe([['banca', 'avere', 500], ['passate_gestioni', 'dare', 500]])
        ->and((int) $box1->fresh()->credito_disponibile)->toBe(1000)
        ->and($box1->fresh()->creditoRimborsabile(t4e_rsgPassateId($s)))->toBe(0);

    // La catena fino all'emissione: la rata 1 va a giornale, e il box scrive le entrate in AVERE su «Crediti verso condomini» (il riporto è già
    // uscito tutto da «Passate gestioni»). Ora i € 10,00 sono nei conti, e si rimborsano da lì.
    t4e_rsgEmetti($this, $s, [1], '2026-02-25');
    expect($box1->fresh()->creditoRimborsabile(t4e_rsgPassateId($s)))->toBe(1000);
    t4e_rsgRimborsa($this, $s, 'bice', $box1, 1000, '2026-02-28')->assertSessionHasNoErrors();
    expect(t4e_rsgRighe(t4e_rsgUltimoRimborso($s)))->toBe([['banca', 'avere', 1000], ['crediti_condomini', 'dare', 1000]])
        ->and((int) $box1->fresh()->credito_disponibile)->toBe(0);

    // A mano, sul mastrino di Bice («Crediti verso condomini» a suo nome): C 5000 della rata 1, box −1000, rimborso +1000 = 5000. «Passate
    // gestioni»: il riporto rimborsato, 500 in DARE.
    $mastrino = (int) DB::table('righe_scritture')->join('conti_contabili', 'conti_contabili.id', '=', 'righe_scritture.conto_contabile_id')
        ->where('conti_contabili.ruolo', 'crediti_condomini')->where('righe_scritture.anagrafica_id', $s['persone']['bice']->id)
        ->selectRaw("COALESCE(SUM(CASE WHEN tipo_riga = 'dare' THEN righe_scritture.importo ELSE -righe_scritture.importo END), 0) AS n")->value('n');
    $passate = (int) DB::table('righe_scritture')->where('conto_contabile_id', t4e_rsgPassateId($s))
        ->selectRaw("COALESCE(SUM(CASE WHEN tipo_riga = 'dare' THEN importo ELSE -importo END), 0) AS n")->value('n');
    expect([$mastrino, $passate])->toBe([5000, 500]);
});

it('dalla rotta: il riporto sulla rata 1 in bozza (metodo «prima rata») si rimborsa da «Passate gestioni»', function () {
    $s = t4e_rsgRiporto('prima_rata', -6000);
    t4e_rsgRimborsa($this, $s, 'ugo', t4e_rsgQuota($s, 'ugo', 'A', 1), 1000)->assertSessionHasNoErrors();

    expect(t4e_rsgRighe(t4e_rsgUltimoRimborso($s)))->toBe([['banca', 'avere', 1000], ['passate_gestioni', 'dare', 1000]]);
});

// ─── Il modulo dell'estratto conto ───────────────────────────────────────────────────────────────────────────────────────────

it('il modulo offre il rimborsabile, dice quanto aspetta l\'emissione, e non offre una quota che oggi non rimborsa niente', function () {
    $s = t4e_rsgEntrata(saldoBox: -6000);
    $box1 = t4e_rsgQuota($s, 'bice', 'B', 1);

    $modulo = t4e_rsgModulo($this, $s, 'bice');
    $nelModulo = collect($modulo['quote'])->firstWhere('id', $box1->id);
    expect($nelModulo)->not->toBeNull()
        ->and([$nelModulo['credito_cents'], $nelModulo['credito_euro'], $nelModulo['in_attesa_cents']])->toBe([500, '5,00', 1000])
        ->and($nelModulo['frase_in_attesa'])->toBe('€ 10,00 delle entrate dell\'anno sulla rata 1: dopo l\'emissione si rimborsano per la parte che supera quello che resta da pagare nella gestione.')
        ->and(count($modulo['quote']))->toBe(12)
        // Le dodici quote del box: 12 × 1000 di entrate in attesa.
        ->and($modulo['in_attesa_cents'])->toBe(12000);

    // Senza riporto, nessuna quota si offre: le entrate aspettano tutte l'emissione, e il modulo lo dice.
    $soloEntrate = t4e_rsgEntrata();
    $modulo = t4e_rsgModulo($this, $soloEntrate, 'bice');
    expect($modulo['quote'])->toBe([])
        ->and($modulo['in_attesa_cents'])->toBe(12000);

    // Emessa la rata 1, la sua quota del box è nei conti, ma Bice deve ancora la quota C della stessa rata (€ 50,00): il credito la copre e non si offre
    // (decisione 880 (2)).
    t4e_rsgEmetti($this, $soloEntrate, [1], '2026-02-10');
    $modulo = t4e_rsgModulo($this, $soloEntrate, 'bice');
    expect($modulo['quote'])->toBe([])
        ->and($modulo['in_attesa_cents'])->toBe(11000);

    // Pagata la quota C, la quota del box si offre per intero.
    app(\App\Actions\Gestionale\Movimenti\StoreIncassoRateAction::class)->execute([
        'pagante_id' => $soloEntrate['persone']['bice']->id, 'cassa_id' => $soloEntrate['cassa']->id, 'gestione_id' => $soloEntrate['g']->id,
        'data_pagamento' => '2026-02-12', 'importo_totale' => 50.00, 'descrizione' => 'Rata 1',
        'dettaglio_pagamenti' => [['rata_id' => t4e_rsgQuota($soloEntrate, 'bice', 'C', 1)->id, 'importo' => 50.00]],
    ], $soloEntrate['c'], $soloEntrate['e']);
    $modulo = t4e_rsgModulo($this, $soloEntrate, 'bice');
    expect(collect($modulo['quote'])->pluck('credito_cents')->all())->toBe([1000])
        ->and($modulo['in_attesa_cents'])->toBe(11000);
});

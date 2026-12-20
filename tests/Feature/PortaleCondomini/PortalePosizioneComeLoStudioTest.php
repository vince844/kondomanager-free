<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «La mia posizione» con le cifre dell'estratto conto dello studio (1.13.0-beta.5; decisioni 1513 e 1514).
 *
 * Il riepilogo scrive «Resta da pagare» e «Credito a tuo favore» affiancati: il credito, con il conguaglio dei passaggi, non si sottrae dal da pagare,
 * e da pagare meno credito è la posizione dell'estratto conto dello studio (`EstrattoContoDellaPersona`: «da versare» meno «credito disponibile»).
 * Il conguaglio a debito non ancora in una rata ha una riga sua, «Conguaglio del passaggio del 15/11/2026», senza scadenza, ed entra nel da pagare.
 * Il versato su una rata non ancora emessa non è credito.
 *
 * I casi del cantiere, rifatti con le loro cifre e le rate emesse dalla rotta vera (lo scenario dei passaggi, rate da € 100,00):
 * - Cecilia Angeli (anagrafica 11): € 1,09 da pagare su una rata scaduta e € 359,28 di conguaglio a credito; l'estratto dice € 358,19 di credito.
 * - Massimo Bagnara (12): € 65,58 da pagare e il conguaglio di una successione che fa € 65,58 a credito; l'estratto è in pareggio.
 * - Tobia Cecchino (13): € 96,25 da pagare e € 424,86 di conguaglio a debito; l'estratto dice € 521,11 da versare.
 * - Rita Sala (1100, palazzo 163): tre rate da € 100,00 non pagate e € 904,11 di conguaglio a credito; l'estratto dice € 604,11 di credito.
 * - Una vendita vera dello scenario dei passaggi, con la coppia del conguaglio scritta dal passaggio: chi vende e chi compra.
 *
 * Cifre in centesimi. Prefisso `ppls`.
 */

use App\Enums\Role;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\ContoContabile;
use App\Models\ImpostazioniCondominio;
use App\Models\Saldo;
use App\Models\User;
use App\Services\Gestionale\CreditoService;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/../Gestionale/Support/ScenariPassaggi.php';
require_once __DIR__ . '/../Gestionale/AddebitiScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-12-17 10:00:00');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    adbAdmin($this);
});

afterEach(function () {
    Carbon::setTestNow();
});

function pplsCondomino($anagrafica): User
{
    $u = User::factory()->create(['email_verified_at' => now()]);
    $u->assignRole(Role::UTENTE->value);
    $anagrafica->forceFill(['user_id' => $u->id])->save();

    return $u;
}

/** Lo scenario dei passaggi con i conti e la cassa che l'emissione e l'incasso chiedono, il palazzo acceso e il condòmino di chi vende. */
function pplsScenario(): array
{
    $s = ruScenario('rata_zero', 0);
    $c = $s['c'];
    $banca = ContoContabile::create(['condominio_id' => $c->id, 'codice' => '10.10', 'nome' => 'Banca', 'tipo' => 'attivo', 'ruolo' => 'banca', 'categoria' => 'liquidita']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '10.20', 'nome' => 'Crediti verso condomini', 'tipo' => 'attivo', 'ruolo' => 'crediti_condomini', 'categoria' => 'crediti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '20.10', 'nome' => 'Anticipi', 'tipo' => 'passivo', 'ruolo' => 'anticipi_condomini', 'categoria' => 'debiti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '20.20', 'nome' => 'Gestione rate', 'tipo' => 'passivo', 'ruolo' => 'gestione_rate', 'categoria' => 'debiti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '30.10', 'nome' => 'Passate gestioni', 'tipo' => 'passivo', 'ruolo' => 'passate_gestioni', 'categoria' => 'debiti']);
    $s['cassa'] = Cassa::create(['condominio_id' => $c->id, 'conto_contabile_id' => $banca->id, 'nome' => 'Banca principale', 'tipo' => 'banca', 'attiva' => true, 'saldo_iniziale' => 0]);
    $s['condomino'] = pplsCondomino($s['v']);
    ImpostazioniCondominio::updateOrCreate(['condominio_id' => $c->id], ['portale_mostra_situazione' => true]);

    return $s;
}

function pplsEmetti($test, array $s, array $numeri): void
{
    $test->actingAs($test->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $s['piano']]), [
        'rate_ids' => array_map(fn ($n) => (int) DB::table('rate')->where('piano_rate_id', $s['piano']->id)->where('numero_rata', $n)->value('id'), $numeri),
        'data_emissione' => '2026-01-02', 'invia_notifiche' => false,
    ])->assertSessionHasNoErrors();
}

/** Un versamento di chi vende sulla rata `$numero`, dalla rotta vera. */
function pplsVersa($test, array $s, int $numero, int $centesimi): void
{
    $quota = (int) DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $s['piano']->id)
        ->where('rate.numero_rata', $numero)->where('rate_quote.anagrafica_id', $s['v']->id)->value('rate_quote.id');
    $euro = sprintf('%d.%02d', intdiv($centesimi, 100), $centesimi % 100);
    $test->actingAs($test->user)->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), [
        'pagante_id' => $s['v']->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2026-01-20', 'importo_totale' => $euro, 'descrizione' => 'Bonifico',
        'eccedenza' => '0.00', 'dettaglio_pagamenti' => [['rata_id' => $quota, 'importo' => $euro]],
    ])->assertSessionHasNoErrors();
}

/** Le righe del conguaglio di un passaggio del 15/11/2026 a nome di chi vende, come le scrive il passaggio: `$importi` con il segno dei saldi. */
function pplsConguaglio(array $s, array $importi): void
{
    $passaggio = DB::table('subentri')->insertGetId(['condominio_id' => $s['c']->id, 'immobile_id' => $s['unita']->id, 'tipologia' => 'proprietario', 'tipo_passaggio' => 'vendita',
        'decorrenza' => '2026-11-15', 'data_atto' => '2026-11-15', 'created_at' => now(), 'updated_at' => now()]);
    foreach ($importi as $importo) {
        Saldo::create(['esercizio_id' => $s['e']->id, 'condominio_id' => $s['c']->id, 'anagrafica_id' => $s['v']->id, 'immobile_id' => $s['unita']->id, 'gestione_id' => $s['g']->id,
            'saldo_iniziale' => $importo, 'origine' => 'automatico', 'is_applicato' => false, 'subentro_id' => $passaggio, 'descrizione' => 'Conguaglio passaggio del 15 novembre 2026']);
    }
}

/** Il riepilogo e le righe della pagina, e le cifre dell'estratto conto dello studio per la stessa persona. */
function pplsConfronto($test, array $s, $anagrafica, User $condomino): array
{
    $props = $test->actingAs($condomino)->get(route('user.posizione', ['condominio' => $s['c']->id]))->assertOk()->viewData('page')['props'];
    $stats = $test->actingAs($test->user)->get(route('admin.gestionale.anagrafiche.estratto-conto', [$s['c'], $anagrafica]))->assertOk()->viewData('page')['props']['stats'];

    return [
        'riepilogo' => $props['palazzi'][0]['riepilogo'],
        'righe' => collect($props['posizione']['unita'])->flatMap(fn ($u) => $u['rate'])->values(),
        'estratto' => ['credito' => (int) $stats['credito_disponibile_raw'], 'da_versare' => (int) $stats['credito_da_versare_raw']],
    ];
}

test('Cecilia: «Resta da pagare € 1,09» e «Credito a tuo favore € 359,28»; la differenza è il credito di € 358,19 dell\'estratto', function () {
    $s = pplsScenario();
    pplsEmetti($this, $s, [1]);
    pplsVersa($this, $s, 1, 10000 - 109);
    pplsConguaglio($s, [-35928]);

    $c = pplsConfronto($this, $s, $s['v'], $s['condomino']);

    expect([$c['riepilogo']['da_pagare'], $c['riepilogo']['credito']])->toBe([109, 35928])
        ->and($c['estratto'])->toBe(['credito' => 35819, 'da_versare' => 0])
        ->and($c['riepilogo']['da_pagare'] - $c['riepilogo']['credito'])->toBe($c['estratto']['da_versare'] - $c['estratto']['credito'])
        // Il conguaglio a credito non è una riga: sta nel credito.
        ->and($c['righe']->filter(fn ($r) => str_starts_with($r['id'], 'conguaglio-'))->all())->toBe([])
        // La prossima rata è la scaduta da pagare (D3), non «nessuna rata».
        ->and($c['riepilogo']['prossima_rata'])->toMatchArray(['numero' => 1, 'scadenza' => '2026-01-05', 'importo' => 109, 'emessa' => true, 'scaduta' => true]);
});

test('Massimo Bagnara: € 65,58 da pagare e € 65,58 di credito dal conguaglio della successione; l\'estratto è in pareggio', function () {
    $s = pplsScenario();
    pplsEmetti($this, $s, [1]);
    pplsVersa($this, $s, 1, 10000 - 6558);
    // Le quattro righe del passaggio del cantiere (626, 628, 630, 632): 729,44 − 54,70 − 370,16 − 370,16 = −65,58.
    pplsConguaglio($s, [72944, -5470, -37016, -37016]);

    $c = pplsConfronto($this, $s, $s['v'], $s['condomino']);

    expect([$c['riepilogo']['da_pagare'], $c['riepilogo']['credito']])->toBe([6558, 6558])
        ->and($c['estratto'])->toBe(['credito' => 0, 'da_versare' => 0])
        ->and($c['riepilogo']['da_pagare'] - $c['riepilogo']['credito'])->toBe(0)
        ->and($c['righe']->filter(fn ($r) => str_starts_with($r['id'], 'conguaglio-'))->all())->toBe([]);
});

test('Tobia Cecchino: il conguaglio a debito ha una riga sua, senza scadenza e non scaduta, e «Resta da pagare» fa € 521,11 come l\'estratto', function () {
    $s = pplsScenario();
    pplsEmetti($this, $s, [1]);
    pplsVersa($this, $s, 1, 10000 - 9625);
    pplsConguaglio($s, [42486]);

    $c = pplsConfronto($this, $s, $s['v'], $s['condomino']);
    $riga = $c['righe']->first(fn ($r) => str_starts_with($r['id'], 'conguaglio-'));

    expect([$c['riepilogo']['da_pagare'], $c['riepilogo']['credito']])->toBe([52111, 0])
        ->and($c['estratto'])->toBe(['credito' => 0, 'da_versare' => 52111])
        ->and($riga)->not->toBeNull()
        ->and(collect($riga)->only(['titolo', 'scadenza', 'dovuto', 'versato', 'residuo', 'stato', 'giorni_ritardo', 'pregresso'])->all())
        ->toBe(['titolo' => 'Conguaglio del passaggio del 15/11/2026', 'scadenza' => null, 'dovuto' => 42486, 'versato' => 0, 'residuo' => 42486, 'stato' => 'da_pagare',
            'giorni_ritardo' => null, 'pregresso' => true])
        // Lo scaduto resta quello delle rate: la riga del conguaglio non ha scadenza.
        ->and($c['riepilogo']['scaduto'])->toBe(9625);
});

test('Rita Sala: € 300,00 da pagare e € 904,11 di conguaglio a credito, affiancati; la differenza è il credito di € 604,11 dell\'estratto', function () {
    $s = pplsScenario();
    pplsEmetti($this, $s, [1, 2, 3]);
    pplsConguaglio($s, [-45206, -45205]);

    $c = pplsConfronto($this, $s, $s['v'], $s['condomino']);

    expect([$c['riepilogo']['da_pagare'], $c['riepilogo']['credito'], $c['riepilogo']['scaduto']])->toBe([30000, 90411, 30000])
        ->and($c['estratto'])->toBe(['credito' => 60411, 'da_versare' => 0])
        ->and($c['riepilogo']['da_pagare'] - $c['riepilogo']['credito'])->toBe(-60411);
});

test('il versato su una rata non ancora emessa non è credito: la rata ha il suo versato e la nota dell\'estratto, il credito resta zero', function () {
    $s = pplsScenario();
    pplsEmetti($this, $s, [1]);
    // Un acconto sulla rata 2, non ancora emessa, insieme alla rata 1.
    $quota = fn (int $n) => (int) DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $s['piano']->id)
        ->where('rate.numero_rata', $n)->where('rate_quote.anagrafica_id', $s['v']->id)->value('rate_quote.id');
    $this->actingAs($this->user)->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), [
        'pagante_id' => $s['v']->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2026-01-20', 'importo_totale' => '135.95', 'descrizione' => 'Bonifico',
        'eccedenza' => '0.00', 'dettaglio_pagamenti' => [['rata_id' => $quota(1), 'importo' => '100.00'], ['rata_id' => $quota(2), 'importo' => '35.95']],
    ])->assertSessionHasNoErrors();

    $c = pplsConfronto($this, $s, $s['v'], $s['condomino']);
    $rata2 = $c['righe']->first(fn ($r) => $r['numero'] === 2);

    expect([$rata2['stato'], $rata2['versato'], $rata2['nota']])->toBe(['non_emessa', 3595, 'versato su una rata non ancora emessa'])
        ->and([$c['riepilogo']['da_pagare'], $c['riepilogo']['credito']])->toBe([0, 0])
        ->and($c['riepilogo']['da_pagare'] - $c['riepilogo']['credito'])->toBe($c['estratto']['da_versare'] - $c['estratto']['credito']);
});

test('una vendita vera dello scenario dei passaggi: per chi vende e per chi compra da pagare meno credito è la posizione dell\'estratto', function () {
    $s = pplsScenario();
    pplsEmetti($this, $s, [1, 2, 3, 4]);
    pplsVersa($this, $s, 1, 10000);
    ruRegistra($this, $s, [
        'tipo' => 'vendita', 'riga_uscente_id' => $s['rigaV'], 'anagrafica_entrante_id' => $s['a']->id, 'decorrenza' => '2026-05-01', 'quota' => 100, 'tipologia' => 'proprietario',
        'copia_autentica' => true, 'copia_autentica_il' => '2026-05-06', 'estremi_titolo' => 'rep. 1', 'pertinenze' => [], 'ho_letto' => true, 'nota_cancello' => 'Vendita piena, rogito letto',
    ]);
    [$debitoDiChiCompra, $creditoDiChiVende] = ruCoppia($s);
    $acquirente = pplsCondomino($s['a']);

    $venditore = pplsConfronto($this, $s, $s['v'], $s['condomino']);
    $compra = pplsConfronto($this, $s, $s['a'], $acquirente);
    $studio = app(CreditoService::class)->nettoDellaPersona((int) $s['c']->id, (int) $s['a']->id);

    expect($debitoDiChiCompra)->toBeGreaterThan(0)
        ->and($creditoDiChiVende)->toBe(-$debitoDiChiCompra)
        ->and($venditore['riepilogo']['da_pagare'] - $venditore['riepilogo']['credito'])->toBe($venditore['estratto']['da_versare'] - $venditore['estratto']['credito'])
        ->and($compra['riepilogo']['da_pagare'] - $compra['riepilogo']['credito'])->toBe($compra['estratto']['da_versare'] - $compra['estratto']['credito'])
        ->and($compra['estratto']['da_versare'] - $compra['estratto']['credito'])->toBe($studio['da_versare_cents'] - $studio['netto_cents'])
        // Il conguaglio a debito di chi compra, se nessun piano l'ha ancora assorbito, è la sua riga.
        ->and((int) $compra['righe']->filter(fn ($r) => str_starts_with($r['id'], 'conguaglio-'))->sum('residuo'))->toBe(max(0, (int) $studio['conguaglio_cents']));
});

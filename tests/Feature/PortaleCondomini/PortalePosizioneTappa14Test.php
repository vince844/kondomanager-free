<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «La mia posizione» nella forma P4 (1.13.0-beta.5, tappa 14; decisioni 1497, 1521 e 1525, scelte D6–D13), dalle rotte vere.
 *
 * - **Il credito al netto dello scaduto** (D6): credito meno scaduto, mai sotto zero, fatto dal server. Cecilia Angeli: € 1,09 scaduti e € 359,28 di
 *   credito, € 358,19 a suo favore, la stessa cifra dell'estratto conto dello studio.
 * - **«Da pagare adesso»** (D10): le scadute e la prossima, come «Da fare per te», con il badge e il piede sommati dal server e la frase del credito.
 * - **La regola 1525 (2)**: quando il credito copre tutto lo scaduto, le rate scadute non sono in «Da fare per te» della Casa; restano scadute nella
 *   linea del tempo e in «Da pagare adesso». Se il credito copre solo una parte restano tutte; la prossima non scaduta resta sempre.
 * - **«Le scadenze dell'anno»**: la posizione ha la stessa linea del tempo della Casa.
 * - **La riga sotto «Totale»** (D9): quando il versato dell'anno non è il versato sulle rate, la differenza e dove sta.
 * - **Più palazzi** (decisione 1497, D11, D13; 1533 (1)): ogni palazzo ha il suo riepilogo, e il credito di un palazzo non si toglie dal debito
 *   dell'altro. La visione d'insieme in cima non c'è più (1533 (1)): la pagina ha il menu del palazzo della Casa, e il server non manda
 *   `riepilogo_panoramica` (tappa 16).
 *
 * Cifre in centesimi. Prefisso `pt14`.
 */

use App\Actions\PianoRate\GeneratePianoRateAction;
use App\Enums\Role;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\ContoContabile;
use App\Models\ImpostazioniCondominio;
use App\Models\Saldo;
use App\Models\User;
use App\Support\Portale\PosizioneDelPortale;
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

function pt14Condomino($anagrafica): User
{
    $u = User::factory()->create(['email_verified_at' => now()]);
    $u->assignRole(Role::UTENTE->value);
    $anagrafica->forceFill(['user_id' => $u->id])->save();

    return $u;
}

/** I conti e la cassa che l'emissione e l'incasso chiedono, e il palazzo acceso. */
function pt14Conti(array $s): array
{
    $c = $s['c'];
    $banca = ContoContabile::create(['condominio_id' => $c->id, 'codice' => '10.10', 'nome' => 'Banca', 'tipo' => 'attivo', 'ruolo' => 'banca', 'categoria' => 'liquidita']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '10.20', 'nome' => 'Crediti verso condomini', 'tipo' => 'attivo', 'ruolo' => 'crediti_condomini', 'categoria' => 'crediti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '20.10', 'nome' => 'Anticipi', 'tipo' => 'passivo', 'ruolo' => 'anticipi_condomini', 'categoria' => 'debiti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '20.20', 'nome' => 'Gestione rate', 'tipo' => 'passivo', 'ruolo' => 'gestione_rate', 'categoria' => 'debiti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '30.10', 'nome' => 'Passate gestioni', 'tipo' => 'passivo', 'ruolo' => 'passate_gestioni', 'categoria' => 'debiti']);
    $s['cassa'] = Cassa::create(['condominio_id' => $c->id, 'conto_contabile_id' => $banca->id, 'nome' => 'Banca principale', 'tipo' => 'banca', 'attiva' => true, 'saldo_iniziale' => 0]);
    ImpostazioniCondominio::updateOrCreate(['condominio_id' => $c->id], ['portale_mostra_situazione' => true]);

    return $s;
}

/**
 * Lo scenario dei passaggi (rate da € 100,00 dal 05/01/2026) con i conti, la cassa e il condòmino di chi vende. Con `$primaScadenza` e `$numeroRate`
 * le rate cambiano: due rate dal 05/12/2026 sono una scaduta e una da pagare entro il 05/01/2027.
 */
function pt14Scenario(string $primaScadenza = '2026-01-05', int $numeroRate = 12): array
{
    $s = pt14Conti(ruScenario('rata_zero', 0, primaScadenza: $primaScadenza, numeroRate: $numeroRate));
    $s['condomino'] = pt14Condomino($s['v']);

    return $s;
}

function pt14Emetti($test, array $s, array $numeri): void
{
    $test->actingAs($test->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $s['piano']]), [
        'rate_ids' => array_map(fn ($n) => (int) DB::table('rate')->where('piano_rate_id', $s['piano']->id)->where('numero_rata', $n)->value('id'), $numeri),
        'data_emissione' => '2026-01-02', 'invia_notifiche' => true,
    ])->assertSessionHasNoErrors();
}

/** Un versamento di `$s['v']` sulla rata `$numero`, dalla rotta vera. */
function pt14Versa($test, array $s, int $numero, int $centesimi, array $altre = []): void
{
    $quota = fn (int $piano, int $n) => (int) DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $piano)
        ->where('rate.numero_rata', $n)->where('rate_quote.anagrafica_id', $s['v']->id)->value('rate_quote.id');
    $euro = fn (int $c) => sprintf('%d.%02d', intdiv($c, 100), $c % 100);
    $dettaglio = [['rata_id' => $quota((int) $s['piano']->id, $numero), 'importo' => $euro($centesimi)]];
    foreach ($altre as [$piano, $n, $c]) {
        $dettaglio[] = ['rata_id' => $quota($piano, $n), 'importo' => $euro($c)];
    }
    $test->actingAs($test->user)->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), [
        'pagante_id' => $s['v']->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2026-01-20',
        'importo_totale' => $euro($centesimi + array_sum(array_map(fn ($a) => $a[2], $altre))),
        'descrizione' => 'Bonifico', 'eccedenza' => '0.00', 'dettaglio_pagamenti' => $dettaglio,
    ])->assertSessionHasNoErrors();
}

/** Il conguaglio di un passaggio del 15/11/2026 a nome di chi vende, come lo scrive il passaggio: `$importo` con il segno dei saldi. */
function pt14Conguaglio(array $s, int $importo): void
{
    $passaggio = DB::table('subentri')->insertGetId(['condominio_id' => $s['c']->id, 'immobile_id' => $s['unita']->id, 'tipologia' => 'proprietario', 'tipo_passaggio' => 'vendita',
        'decorrenza' => '2026-11-15', 'data_atto' => '2026-11-15', 'created_at' => now(), 'updated_at' => now()]);
    Saldo::create(['esercizio_id' => $s['e']->id, 'condominio_id' => $s['c']->id, 'anagrafica_id' => $s['v']->id, 'immobile_id' => $s['unita']->id, 'gestione_id' => $s['g']->id,
        'saldo_iniziale' => $importo, 'origine' => 'automatico', 'is_applicato' => false, 'subentro_id' => $passaggio, 'descrizione' => 'Conguaglio passaggio del 15 novembre 2026']);
}

function pt14Pagina($test, User $u, array $query = []): array
{
    return $test->actingAs($u)->get(route('user.posizione', $query))->assertOk()->viewData('page')['props'];
}

function pt14RateDellaCasa($test, User $u): array
{
    $props = $test->actingAs($u)->get(route('user.dashboard'))->assertOk()->viewData('page')['props'];

    return ['da_fare' => collect($props['da_fare'])->where('tipo', 'rata')->values()->all(), 'rate_grafico' => $props['rate_grafico']];
}

/** Cecilia Angeli: la rata 1 emessa e pagata tranne € 1,09, e € 359,28 di conguaglio a credito. */
function pt14Cecilia($test, int $credito = 35928): array
{
    $s = pt14Scenario();
    pt14Emetti($test, $s, [1]);
    pt14Versa($test, $s, 1, 10000 - 109);
    if ($credito > 0) {
        pt14Conguaglio($s, -$credito);
    }

    return $s;
}

test('Cecilia: € 1,09 scaduti e € 359,28 di credito fanno € 358,19 a suo favore, come l\'estratto conto dello studio', function () {
    $s = pt14Cecilia($this);

    $p = pt14Pagina($this, $s['condomino'], ['condominio' => $s['c']->id]);
    $r = $p['palazzi'][0]['riepilogo'];
    $stats = $this->actingAs($this->user)->get(route('admin.gestionale.anagrafiche.estratto-conto', [$s['c'], $s['v']]))->assertOk()->viewData('page')['props']['stats'];

    expect([$r['scaduto'], $r['credito'], $r['credito_netto']])->toBe([109, 35928, 35819])
        ->and($r['credito_netto'])->toBe((int) $stats['credito_disponibile_raw'])
        // Il credito resta quello della casella, accanto al da pagare (1513): il netto è solo la riga sotto.
        ->and($r['da_pagare'])->toBe(109);
});

test('il credito al netto dello scaduto non va mai sotto zero, e senza scaduto è tutto il credito', function () {
    $poco = pt14Cecilia($this, credito: 50);
    $niente = pt14Cecilia($this, credito: 0);
    $pagata = pt14Scenario();
    pt14Emetti($this, $pagata, [1]);
    pt14Versa($this, $pagata, 1, 10000);
    pt14Conguaglio($pagata, -35928);

    $r = fn (array $s) => pt14Pagina($this, $s['condomino'], ['condominio' => $s['c']->id])['palazzi'][0]['riepilogo'];

    expect([$r($poco)['scaduto'], $r($poco)['credito'], $r($poco)['credito_netto']])->toBe([109, 50, 0])
        ->and([$r($niente)['credito'], $r($niente)['credito_netto']])->toBe([0, 0])
        ->and([$r($pagata)['scaduto'], $r($pagata)['credito'], $r($pagata)['credito_netto']])->toBe([0, 35928, 35928]);
});

test('Cecilia, «Da pagare adesso»: la rata scaduta con l\'unità, il piano e i giorni; badge e piede sommati dal server; il credito «lo copre»', function () {
    $s = pt14Cecilia($this);

    $d = pt14Pagina($this, $s['condomino'], ['condominio' => $s['c']->id])['posizione']['da_pagare_adesso'];

    expect($d)->toMatchArray(['scadute' => 1, 'scaduto' => 109, 'totale' => 109, 'copre' => 'tutto'])
        ->and($d['rate'])->toHaveCount(1)
        ->and($d['rate'][0])->toMatchArray([
            'titolo' => 'Rata 1', 'unita' => 'Interno 1', 'gestione' => 'Ordinaria 2026', 'scadenza' => '2026-01-05', 'scaduta' => true, 'residuo' => 109,
        ])
        // Dal 05/01 al 17/12: 346 giorni, come la lettura comune.
        ->and($d['rate'][0]['giorni_ritardo'])->toBe(346)
        // Il credito copre tutto: la rata non chiede «Ho fatto il bonifico» (decisione 1536); il promemoria resta, per «Dettaglio».
        ->and($d['rate'][0]['segnalabile'])->toBeFalse()
        ->and($d['rate'][0]['promemoria'])->not->toBeNull();
});

test('regola 1525 (2): il credito di Cecilia copre lo scaduto, e in «Da fare per te» non c\'è nessuna rata; la linea la tiene scaduta', function () {
    $s = pt14Cecilia($this);

    $casa = pt14RateDellaCasa($this, $s['condomino']);
    $punto = collect($casa['rate_grafico'])->firstWhere('etichetta', '05/01');

    expect($casa['da_fare'])->toBe([])
        ->and($punto['stato'])->toBe('scaduta')
        // Nel cassetto del punto (decisione 1533 (5)) la rata scaduta ha l'unità e i giorni di ritardo di «Da pagare adesso».
        ->and(collect($punto['parti'])->map(fn ($p) => [$p['titolo'], $p['unita'], $p['stato'], $p['giorni_ritardo']])->all())
        ->toBe([['Rata 1', 'Interno 1', 'scaduta', 346]])
        // In «La mia posizione» la rata resta, con la frase del credito.
        ->and(pt14Pagina($this, $s['condomino'], ['condominio' => $s['c']->id])['posizione']['da_pagare_adesso']['rate'])->toHaveCount(1);
});

test('regola 1525 (2): se il credito copre solo una parte dello scaduto, la rata resta in «Da fare per te», e il credito «ne copre una parte»', function () {
    $s = pt14Cecilia($this, credito: 50);

    $casa = pt14RateDellaCasa($this, $s['condomino']);
    $d = pt14Pagina($this, $s['condomino'], ['condominio' => $s['c']->id])['posizione']['da_pagare_adesso'];

    // Dalla 1.13.0-beta.6 (cifra unica, Coda 1054) la voce della Casa dice la cifra da versare: € 1,09 meno € 0,50 del credito, € 0,59.
    expect($casa['da_fare'])->toHaveCount(1)
        ->and($casa['da_fare'][0])->toMatchArray(['stato' => 'scaduta', 'importo' => 59])
        ->and($d['copre'])->toBe('parte')
        // Con il credito che copre una parte «Ho fatto il bonifico» resta (decisione 1536).
        ->and($d['rate'][0]['segnalabile'])->toBeTrue();
});

test('senza credito la rata scaduta è in «Da fare per te» e «Da pagare adesso» non ha la frase del credito', function () {
    $s = pt14Cecilia($this, credito: 0);

    expect(pt14RateDellaCasa($this, $s['condomino'])['da_fare'])->toHaveCount(1)
        ->and(pt14Pagina($this, $s['condomino'], ['condominio' => $s['c']->id])['posizione']['da_pagare_adesso']['copre'])->toBeNull();
});

test('regola 1525 (2): con lo scaduto coperto dal credito la prossima rata non scaduta resta in «Da fare per te»; «Da pagare adesso» le ha tutte e due', function () {
    // Due rate da € 600,00: la prima scaduta il 05/12, la seconda entro il 05/01/2027.
    $s = pt14Scenario('2026-12-05', 2);
    pt14Emetti($this, $s, [1, 2]);
    pt14Versa($this, $s, 1, 60000 - 109);
    pt14Conguaglio($s, -35928);

    $casa = pt14RateDellaCasa($this, $s['condomino']);
    $d = pt14Pagina($this, $s['condomino'], ['condominio' => $s['c']->id])['posizione']['da_pagare_adesso'];

    // Dalla 1.13.0-beta.6 (cifra unica): una voce per il palazzo con la cifra di serie, € 1,09 + € 600,00 − € 359,28 del credito = € 241,81; il
    // credito paga lo scaduto, e il badge resta «da pagare» entro il 05/01. Prima la cifra era € 600,00 (la rata di gennaio, senza il credito).
    expect(array_map(fn ($v) => [$v['giorno'], $v['stato'], $v['importo'], $v['titolo']], $casa['da_fare']))->toBe([['2027-01-05', 'da_pagare', 24181, 'Da versare entro il 05/01']])
        ->and(array_map(fn ($r) => [$r['scadenza'], $r['scaduta'], $r['residuo'], $r['giorni_ritardo']], $d['rate']))
        ->toBe([['2026-12-05', true, 109, 12], ['2027-01-05', false, 60000, null]])
        ->and([$d['scadute'], $d['scaduto'], $d['totale'], $d['copre']])->toBe([1, 109, 60109, 'parte']);
});

test('una rata scaduta col bonifico in verifica: fuori da «Da fare per te», in «Da pagare adesso» con la sua segnalazione; badge e casella dicono la stessa cifra', function () {
    $s = pt14Scenario('2026-10-05', 3);
    pt14Emetti($this, $s, [1, 2, 3]);
    $rata = (int) DB::table('rate')->where('piano_rate_id', $s['piano']->id)->where('numero_rata', 1)->value('id');
    $evento = \App\Models\Evento::query()->where('meta->context->rata_id', $rata)->firstOrFail();
    $evento->update(['meta' => array_merge($evento->meta, ['status' => 'reported', 'reported_at' => '2026-12-10 09:00:00'])]);

    $casa = pt14RateDellaCasa($this, $s['condomino']);
    $pagina = pt14Pagina($this, $s['condomino'], ['condominio' => $s['c']->id]);
    $d = $pagina['posizione']['da_pagare_adesso'];

    // Dalla 1.13.0-beta.6 (cifra unica): una voce per il palazzo, con le due rate non segnalate; quella in verifica non entra nella cifra.
    expect(array_map(fn ($v) => $v['giorno'], $casa['da_fare']))->toBe(['2026-11-05'])
        ->and(array_map(fn ($r) => [$r['scadenza'], $r['scaduta'], $r['segnalazione']], $d['rate']))
        ->toBe([['2026-10-05', true, 'in_verifica'], ['2026-11-05', true, null], ['2026-12-05', true, null]])
        ->and($d['scadute'])->toBe(3)
        ->and($d['scaduto'])->toBe($pagina['posizione']['palazzo']['riepilogo']['scaduto'])
        ->and($d['rate'][0]['segnalabile'])->toBeFalse();
});

test('«Le scadenze dell\'anno»: la posizione ha la stessa linea del tempo della Casa', function () {
    $s = pt14Cecilia($this);

    expect(pt14Pagina($this, $s['condomino'], ['condominio' => $s['c']->id])['posizione']['rate_grafico'])
        ->toBe(pt14RateDellaCasa($this, $s['condomino'])['rate_grafico'])
        ->and(pt14Pagina($this, $s['condomino'], ['condominio' => $s['c']->id])['posizione']['rate_grafico'])->toHaveCount(12);
});

test('la riga sotto «Totale»: niente quando il versato dell\'anno è quello delle rate, la differenza quando una parte è su una rata non ancora emessa', function () {
    $cecilia = pt14Cecilia($this);
    expect(pt14Pagina($this, $cecilia['condomino'], ['condominio' => $cecilia['c']->id])['posizione']['differenza_versato'])->toBeNull();

    $s = pt14Scenario();
    $bozza = \App\Models\Gestionale\PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e']->id, 'nome' => 'Integrativo pulizie',
        'stato' => 'bozza', 'tipo' => 'ordinario', 'numero_rate' => 1, 'giorno_scadenza' => 5, 'data_prima_scadenza' => '2026-01-05', 'metodo_distribuzione' => 'rata_zero', 'applica_saldi' => false]);
    $rata = DB::table('rate')->insertGetId(['piano_rate_id' => $bozza->id, 'numero_rata' => 1, 'data_scadenza' => '2026-01-05', 'importo_totale' => 1080, 'stato' => 'bozza',
        'created_at' => now(), 'updated_at' => now()]);
    DB::table('rate_quote')->insert(['rata_id' => $rata, 'anagrafica_id' => $s['v']->id, 'immobile_id' => $s['unita']->id, 'importo' => 1080, 'importo_pagato' => 0,
        'stato' => 'da_pagare', 'tipo' => 'ordinaria', 'created_at' => now(), 'updated_at' => now()]);
    pt14Emetti($this, $s, [1]);
    pt14Versa($this, $s, 1, 10000, [[(int) $bozza->id, 1, 1080]]);

    $p = pt14Pagina($this, $s['condomino'], ['condominio' => $s['c']->id])['posizione'];

    expect($p['versato_anno'])->toBe(11080)
        ->and($p['differenza_versato'])->toBe(['differenza' => 1080, 'verso' => 'anno', 'rate_non_emesse' => 1]);
});

/**
 * Due palazzi per la stessa persona: il primo è il caso di Cecilia (€ 1,09 scaduti, € 359,28 di credito); nel secondo la stessa persona ha l'unità
 * dello scenario, con la rata 1 emessa e non pagata (€ 100,00 scaduti) e la rata 2 emessa e non ancora pagata.
 */
function pt14DuePalazzi($test): array
{
    $a = pt14Cecilia($test);
    $b = pt14Conti(ruScenario('rata_zero', 0, genera: false));
    DB::table('anagrafica_immobile')->where('id', $b['rigaV'])->update(['anagrafica_id' => $a['v']->id]);
    $a['v']->condomini()->syncWithoutDetaching([$b['c']->id]);
    $b['v'] = $a['v'];
    app(GeneratePianoRateAction::class)->execute($b['piano'], forzaApplicazioneSaldi: true, esercizio: $b['e']);
    pt14Emetti($test, $b, [1, 2]);

    return [$a, $b];
}

test('due palazzi: ogni palazzo con il suo riepilogo, il credito non si toglie dal debito dell\'altro; la visione d\'insieme non arriva più', function () {
    [$a, $b] = pt14DuePalazzi($this);

    $p = pt14Pagina($this, $a['condomino']);
    $palazzi = collect($p['palazzi'])->keyBy('id');
    $ra = $palazzi[$a['c']->id]['riepilogo'];
    $rb = $palazzi[$b['c']->id]['riepilogo'];

    expect($p['palazzi'])->toHaveCount(2)
        // Il credito resta nel suo palazzo: il da pagare dell'altro non lo sottrae.
        ->and([$ra['da_pagare'], $ra['scaduto'], $ra['credito']])->toBe([109, 109, 35928])
        ->and([$rb['da_pagare'], $rb['scaduto'], $rb['credito']])->toBe([20000, 20000, 0])
        // La visione d'insieme in cima non c'è più (decisione 1533 (1)): la pagina non la leggeva.
        ->and($p)->not->toHaveKey('riepilogo_panoramica')
        // Il dettaglio del palazzo scelto: senza nessuna scelta, il primo.
        ->and($p['scelto'])->toBe($p['palazzi'][0]['id'])
        ->and($p['posizione'])->not->toBeNull();
});

test('due palazzi: con un palazzo scelto il dettaglio è il suo; il vecchio «?vista=tutti» porta al palazzo scelto; nessuna visione d\'insieme', function () {
    [$a, $b] = pt14DuePalazzi($this);

    $scelto = pt14Pagina($this, $a['condomino'], ['condominio' => $b['c']->id]);
    $vecchio = pt14Pagina($this, $a['condomino'], ['vista' => 'tutti']);

    expect($scelto['scelto'])->toBe((int) $b['c']->id)
        ->and($scelto['posizione']['palazzo']['id'])->toBe((int) $b['c']->id)
        ->and($scelto)->not->toHaveKey('riepilogo_panoramica')
        ->and($vecchio['scelto'])->not->toBeNull()
        ->and($vecchio['posizione'])->not->toBeNull()
        ->and($vecchio)->not->toHaveKey('riepilogo_panoramica');
});

test('un palazzo solo: nessuna visione d\'insieme', function () {
    $s = pt14Cecilia($this);

    expect(pt14Pagina($this, $s['condomino']))->not->toHaveKey('riepilogo_panoramica')
        ->and(pt14Pagina($this, $s['condomino'], ['vista' => 'tutti']))->not->toHaveKey('riepilogo_panoramica');
});

test('le somme della visione d\'insieme non si fanno più: il server non ha più il calcolo (decisione 1533 (1))', function () {
    expect(method_exists(PosizioneDelPortale::class, 'panoramica'))->toBeFalse();
});

/** Le rate dell'agenda del palazzo, nella casella «Le mie rate», con i promemoria pubblicati come quando lo studio manda le rate. */
function pt14RateDellAgenda($test, User $u, int $condominio): array
{
    foreach (App\Models\Evento::query()->where('meta->type', 'scadenza_rata_condomino')->get() as $e) {
        $e->forceFill(['visibility' => 'private', 'meta' => array_merge((array) $e->meta, ['is_published' => true])])->save();
    }
    $props = $test->actingAs($u)->get(route('user.eventi.index', ['condominio' => $condominio, 'filtro' => 'rate']))->assertOk()->viewData('page')['props'];

    return collect($props['voci'])->where('tipo', 'rata')->values()->all();
}

test('decisione 1538: nell\'agenda la rata di Cecilia ha il nome della posizione e, coperta dal credito, «Dettaglio» al posto del bonifico', function () {
    $s = pt14Cecilia($this);

    $rate = pt14RateDellAgenda($this, $s['condomino'], $s['c']->id);
    $prima = collect($rate)->firstWhere('giorno', '2026-01-05');

    // Il nome come in «La mia posizione», con il suo piano; la rata scaduta coperta non chiede il bonifico e lo dice sotto il titolo.
    expect($prima)->toMatchArray([
        'titolo' => 'Rata 1 · ordinaria 2026', 'stato_rata' => 'scaduta', 'coperta' => true, 'segnalabile' => false,
        'dettaglio' => 'Interno 1 · coperta dal tuo credito',
    ])->and($prima['promemoria'])->not->toBeNull();
});

test('decisione 1538: con il credito che copre solo una parte la rata dell\'agenda chiede ancora il bonifico', function () {
    $s = pt14Cecilia($this, credito: 50);

    $prima = collect(pt14RateDellAgenda($this, $s['condomino'], $s['c']->id))->firstWhere('giorno', '2026-01-05');

    expect($prima)->toMatchArray(['titolo' => 'Rata 1 · ordinaria 2026', 'stato_rata' => 'scaduta', 'coperta' => false, 'segnalabile' => true, 'dettaglio' => 'Interno 1']);
});

test('decisione 1538: una rata versata tutta con lo stato di una vecchia segnalazione rifiutata è pagata, non «da rivedere» da € 0,00', function () {
    $s = pt14Scenario();
    pt14Emetti($this, $s, [1]);
    pt14Versa($this, $s, 1, 10000);
    $rataId = (int) DB::table('rate')->where('piano_rate_id', $s['piano']->id)->where('numero_rata', 1)->value('id');
    foreach (App\Models\Evento::query()->where('meta->context->rata_id', $rataId)->get() as $e) {
        $e->forceFill(['meta' => array_merge((array) $e->meta, ['status' => 'rejected', 'rejection_reason' => 'Prova'])])->save();
    }

    $prima = collect(pt14RateDellAgenda($this, $s['condomino'], $s['c']->id))->firstWhere('giorno', '2026-01-05');

    expect($prima)->toMatchArray(['stato_rata' => null, 'importo' => 10000, 'dettaglio' => 'Interno 1 · pagata', 'segnalabile' => false, 'coperta' => false]);
});

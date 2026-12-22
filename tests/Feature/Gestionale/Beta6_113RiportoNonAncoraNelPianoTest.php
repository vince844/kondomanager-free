<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.6, Coda 903 (decisione 1662): il riporto di «Approva il …», e ogni saldo che nessun piano rate ha ancora preso, stanno nella cifra del portale e
 * nella scheda del credito dello studio. Prima ci stava solo il conguaglio dei passaggi: chi doveva € 564,02 leggeva € 255,62, e lo studio offriva un rimborso
 * a chi era in debito.
 *
 * Il caso: Conti 417.35 e Riva 582.65, preventivo € 1.837,40 in tre rate, speso nel 2026 € 1.963,90. Conti: preventivo € 766,84, spesa € 819,63, conguaglio
 * € 52,79, e la rata 3 (€ 255,61) non pagata. Riva: € 1.070,56 e € 1.144,27, conguaglio € 73,71, tutto pagato. Il 2027 ha già la rata 1 emessa: Conti € 255,62
 * da pagare; Riva l'ha pagata con € 31,15 in più.
 */

use App\Enums\Role;
use App\Models\Gestionale\PianoRate;
use App\Models\ImpostazioniCondominio;
use App\Models\Saldo;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/Beta6_113PassaggiScenario.php';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
});

/** Il 2026 finito, con le rate pagate come nel caso. `$rata27`: il 2027 ha il suo piano con la rata 1 emessa prima di «Approva». */
function b6rpCaso($test, bool $rata27 = true, int $spesa = 196390, bool $approva = true): PassaggiNelConguaglio
{
    $x = new PassaggiNelConguaglio($test);
    $x->il('2026-01-07');
    $s = $x->s = Beta51Scenario::nuovo($test);
    $x->e[2026] = $s->e;
    $s->admin->givePermissionTo(\Spatie\Permission\Models\Permission::where('guard_name', 'web')->get());
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->tabella('Proprietà', ['1' => 417.35, '2' => 582.65])->titolare('1', 'conti')->titolare('2', 'riva')->gestione('Ordinaria')
        ->voce('Ordinaria', 'Servizi', 183740, ['Proprietà' => 100]);
    ImpostazioniCondominio::updateOrCreate(['condominio_id' => $s->c->id], ['portale_mostra_situazione' => true]);
    foreach (['conti', 'riva'] as $chi) {
        $u = User::factory()->create(['email_verified_at' => now()]);
        $u->assignRole(Role::UTENTE->value);
        $s->persona($chi)->forceFill(['user_id' => $u->id])->save();
    }
    $p26 = $x->piano(2026, 'Preventivo 2026', '2026-03-31', 3);
    $x->emette($p26, visibili: true);
    $x->il('2026-10-05');
    $x->incassa('conti', $p26, [1, 2]);
    $x->incassa('riva', $p26);
    $x->il('2026-12-20');
    $x->fattura(2026, $spesa, '2026-12-20');
    $x->il('2027-01-08');
    $x->apri(2027);
    if ($rata27) {
        $p27 = $x->piano(2027, 'Preventivo 2027', '2027-02-28', 3);
        $x->emette($p27, [1], true);
        $x->il('2027-02-01');
        b6rpVersa($test, $x, 'riva', b6rpQuote($x, $p27, 'riva', [1]), 3115);
    }
    if ($approva) {
        $x->il('2027-03-15');
        $x->approva(2026);
    }

    return $x;
}

/** @return array<int, int> quota => centesimi ancora da pagare */
function b6rpQuote(PassaggiNelConguaglio $x, PianoRate $p, string $chi, array $numeri): array
{
    return DB::table('rate_quote as q')->join('rate as r', 'r.id', '=', 'q.rata_id')->where('r.piano_rate_id', $p->id)->whereIn('r.numero_rata', $numeri)
        ->where('q.anagrafica_id', $x->id($chi))->pluck('q.importo', 'q.id')->map(fn ($c) => (int) $c)->all();
}

/** Un versamento dalla rotta vera: sulle quote date, con una parte in più; senza quote è un acconto. */
function b6rpVersa($test, PassaggiNelConguaglio $x, string $chi, array $quote, int $inPiu = 0, array $altro = []): void
{
    app()->forgetScopedInstances();
    $euro = fn (int $c) => Beta51Scenario::euro($c);
    $test->actingAs($x->s->admin)->post(route('admin.gestionale.movimenti-rate.store', [$x->s->c]), $altro + ['pagante_id' => $x->id($chi), 'cassa_id' => $x->s->cassa()->id,
        'data_pagamento' => now()->toDateString(), 'importo_totale' => $euro(array_sum($quote) + $inPiu), 'descrizione' => 'Bonifico', 'eccedenza' => $euro($inPiu), 'gestione_id' => $x->g(),
        'dettaglio_pagamenti' => array_map(fn ($id, $c) => ['rata_id' => $id, 'importo' => $euro($c)], array_keys($quote), array_values($quote))])->assertSessionHasNoErrors();
    session()->flush();
}

function b6rpAcconto($test, PassaggiNelConguaglio $x, string $chi, int $centesimi): void
{
    b6rpVersa($test, $x, $chi, [], 0, ['importo_totale' => Beta51Scenario::euro($centesimi), 'descrizione' => 'Acconto', 'acconto' => true, 'acconto_anno_dopo' => false]);
}

/** Le cifre che la persona legge nel portale e quelle dello studio per la stessa persona. */
function b6rpGuarda($test, PassaggiNelConguaglio $x, string $chi): array
{
    app()->forgetScopedInstances();
    $utente = User::find($x->s->persona($chi)->fresh()->user_id);
    $portale = $test->actingAs($utente)->get(route('user.posizione', ['condominio' => $x->s->c->id]))->assertOk()->viewData('page')['props'];
    app()->forgetScopedInstances();
    $studio = $test->actingAs($x->s->admin)->get(route('admin.gestionale.anagrafiche.estratto-conto', [$x->s->c, $x->s->persona($chi)]))->assertOk()->viewData('page')['props'];
    $r = $portale['palazzi'][0]['riepilogo'] ?? null;

    return [
        'portale' => $r === null ? null : [$r['da_pagare'], $r['credito']],
        'studio' => [(int) $studio['stats']['credito_da_versare_raw'], (int) $studio['stats']['credito_disponibile_raw']],
        'saldo' => (int) $studio['stats']['saldo_raw'],
        'righe' => collect($portale['posizione']['unita'] ?? [])->flatMap(fn ($u) => $u['rate'])->values(),
        'numero_rate' => collect($portale['posizione']['unita'] ?? [])->flatMap(fn ($u) => $u['gestioni'])->pluck('numero_rate')->all(),
        'riepilogo' => $r,
        'stats' => $studio['stats'],
        'rimborso' => $studio['rimborso'],
        'fuori' => (int) $studio['conguaglio_fuori_dal_saldo'],
    ];
}

/** La riga della pagina del portale con il titolo dato. */
function b6rpRiga(array $w, string $titolo): ?array
{
    $r = $w['righe']->firstWhere('titolo', $titolo);

    return $r === null ? null : collect($r)->only(['scadenza', 'dovuto', 'versato', 'residuo', 'stato', 'giorni_ritardo'])->all();
}

it('D1 — Conti deve € 564,02: il portale e la scheda dello studio dicono € 564,02, non € 255,62, con una riga per il saldo del 2026', function () {
    $x = b6rpCaso($this);
    $w = b6rpGuarda($this, $x, 'conti');

    expect($w['saldo'])->toBe(56402)
        ->and($w['portale'])->toBe([56402, 0])
        ->and($w['studio'])->toBe([56402, 0])
        ->and(b6rpRiga($w, 'Saldo del 2026'))->toBe(['scadenza' => null, 'dovuto' => 30840, 'versato' => 0, 'residuo' => 30840, 'stato' => 'da_pagare', 'giorni_ritardo' => null])
        // Senza scadenza, quindi mai scaduto: lo scaduto resta quello delle rate.
        ->and($w['riepilogo']['scaduto'])->toBe(25562)
        // Tre rate e il saldo: la riga del saldo non è una rata.
        ->and($w['numero_rate'])->toBe([3]);
});

it('D1 — Conti paga la cifra della rata: non legge € 0,00, legge i € 308,40 che deve ancora', function () {
    $x = b6rpCaso($this);
    b6rpVersa($this, $x, 'conti', b6rpQuote($x, PianoRate::where('nome', 'Preventivo 2027')->latest('id')->first(), 'conti', [1]));
    $w = b6rpGuarda($this, $x, 'conti');

    expect([$w['saldo'], $w['portale'], $w['studio']])->toBe([30840, [30840, 0], [30840, 0]]);
});

it('D1 — senza ancora un piano del 2027 il portale mostra i € 308,40 riportati', function () {
    $w = b6rpGuarda($this, b6rpCaso($this, rata27: false), 'conti');

    expect([$w['saldo'], $w['portale'], $w['studio']])->toBe([30840, [30840, 0], [30840, 0]]);
});

it('D2 — Riva deve € 42,56: il portale non le dà solo un credito, lo studio non offre il rimborso e la rotta lo rifiuta', function () {
    $x = b6rpCaso($this);
    $w = b6rpGuarda($this, $x, 'riva');

    // Affiancate (decisione 1513): € 73,71 da pagare e € 31,15 di credito, € 42,56 in tutto; lo studio dice la differenza.
    expect($w['saldo'])->toBe(4256)
        ->and($w['portale'])->toBe([7371, 3115])
        ->and($w['studio'])->toBe([4256, 0])
        ->and($w['rimborso']['quote'])->toBe([])
        ->and($w['rimborso']['frase_coperto'])->toContain('€ 31,15 di credito sulle quote non si rimborsano')->toContain('un saldo non ancora in un piano rate');

    $quota = array_key_first(b6rpQuote($x, PianoRate::where('nome', 'Preventivo 2027')->latest('id')->first(), 'riva', [1]));
    app()->forgetScopedInstances();
    $this->actingAs($x->s->admin)->post(route('admin.gestionale.anagrafiche.rimborsi.store', [$x->s->c, $x->s->persona('riva')]), ['rata_quote_id' => $quota, 'cassa_id' => $x->s->cassa()->id,
        'data_rimborso' => '2027-03-15', 'importo' => '31,15'])->assertSessionHasErrors('importo');
    expect(DB::table('scritture_contabili')->where('condominio_id', $x->s->c->id)->where('tipo_movimento', 'rimborso_condomino')->count())->toBe(0);
});

it('il debito vecchio scritto a mano in «Saldi iniziali» (Coda 903): € 73,71 nel portale e nella scheda anche senza nessuna chiusura', function () {
    $x = b6rpCaso($this, rata27: false, approva: false);
    $this->actingAs($x->s->admin)->post(route('admin.gestionale.saldi.store', [$x->s->c]), ['anagrafica_id' => $x->id('riva'), 'immobile_id' => $x->s->unita['2']->id, 'gestione_id' => $x->g(),
        'saldo_iniziale' => 7371, 'descrizione' => 'Debito vecchio'])->assertSessionHasNoErrors();
    session()->flush();
    $w = b6rpGuarda($this, $x, 'riva');

    expect([$w['saldo'], $w['portale'], $w['studio']])->toBe([7371, [7371, 0], [7371, 0]])
        ->and(b6rpRiga($w, 'Situazione a inizio gestione'))->toMatchArray(['dovuto' => 7371, 'residuo' => 7371, 'scadenza' => null])
        ->and($w['stats']['credito_conguaglio_origine'])->toBe(['frase' => 'Saldo iniziale del 2027', 'nei_saldi' => 'del 2027']);
});

it('l\'acconto già versato si toglie dal saldo riportato: € 100,00 ne lasciano € 208,40, e con tutto versato non si chiede più niente', function () {
    $x = b6rpCaso($this, rata27: false);
    $x->il('2027-03-20');
    b6rpAcconto($this, $x, 'conti', 10000);
    $w = b6rpGuarda($this, $x, 'conti');
    expect([$w['saldo'], $w['portale'], $w['studio']])->toBe([20840, [20840, 0], [20840, 0]])
        ->and(b6rpRiga($w, 'Saldo del 2026'))->toMatchArray(['dovuto' => 30840, 'versato' => 10000, 'residuo' => 20840, 'stato' => 'parziale']);

    b6rpAcconto($this, $x, 'conti', 20840);
    $w = b6rpGuarda($this, $x, 'conti');
    expect([$w['saldo'], $w['portale'], $w['studio']])->toBe([0, [0, 0], [0, 0]])
        ->and(b6rpRiga($w, 'Saldo del 2026'))->toMatchArray(['dovuto' => 30840, 'versato' => 30840, 'residuo' => 0, 'stato' => 'pagata']);
});

it('l\'acconto resta contato anche quando il piano ha preso il saldo ma non ha ancora emesso le rate', function () {
    $x = b6rpCaso($this, rata27: false);
    $x->il('2027-03-20');
    b6rpAcconto($this, $x, 'conti', 30840);
    $p = $x->piano(2027, 'Preventivo 2027', '2027-04-30', 3);
    $w = b6rpGuarda($this, $x, 'conti');

    expect($w['saldo'])->toBe(0)->and($w['portale'])->toBe([0, 0])->and($w['studio'])->toBe([0, 0]);
    expect((int) Saldo::where('piano_rate_id', $p->id)->where('anagrafica_id', $x->id('conti'))->sum('saldo_iniziale'))->toBe(30840);
});

it('un riporto a credito sta nel credito, nel portale e nello studio, e copre la rata della sua gestione', function () {
    // Spesa € 1.700,00: Conti 709,50 (709,495) contro 766,84, meno la rata 3 di € 255,61 che non ha pagato; Riva 990,50 (990,505) contro 1.070,56: − € 80,06 o − € 80,05.
    $x = b6rpCaso($this, spesa: 170000);
    $credito = -(int) Saldo::where('condominio_id', $x->s->c->id)->where('anagrafica_id', $x->id('riva'))->whereNotNull('chiusura_id')->sum('saldo_iniziale');
    $w = b6rpGuarda($this, $x, 'riva');

    expect($credito)->toBeGreaterThanOrEqual(8005)->toBeLessThanOrEqual(8006)
        ->and($w['saldo'])->toBe(-($credito + 3115))
        ->and($w['portale'])->toBe([0, $credito + 3115])
        ->and($w['studio'])->toBe([0, $credito + 3115])
        // Sulla quota ci sono € 31,15: il rimborso offre quelli, non il credito che sta ancora nei saldi.
        ->and(array_column($w['rimborso']['quote'], 'credito_cents'))->toBe([3115]);
});

it('quando un piano prende il saldo la cifra non raddoppia: € 564,02 con il piano dei saldi in bozza, approvato ed emesso', function () {
    $x = b6rpCaso($this);
    $x->il('2027-04-02');
    $p = $x->piano(2027, 'Saldi 2026', '2027-04-30', 1, ['origine' => 'saldi']);
    $w = b6rpGuarda($this, $x, 'conti');
    expect([$w['saldo'], $w['portale'], $w['studio']])->toBe([56402, [56402, 0], [56402, 0]]);

    $x->emette($p, [1], true);
    $w = b6rpGuarda($this, $x, 'conti');
    expect([$w['saldo'], $w['portale'], $w['studio']])->toBe([56402, [56402, 0], [56402, 0]])
        ->and(b6rpRiga($w, 'Saldo del 2026'))->toBeNull();
});

it('un saldo che un piano ha già assorbito senza scriverlo (1.7.x e 1.8.x) non si conta una seconda volta', function () {
    $x = b6rpCaso($this);
    $x->il('2027-04-02');
    $p = $x->piano(2027, 'Saldi 2026', '2027-04-30', 1, ['origine' => 'saldi']);
    $x->emette($p, [1], true);
    // Com'erano i saldi dopo la migrazione del 01/03/2026: nelle quote, ma con `is_applicato` falso e senza il piano.
    DB::table('saldi')->where('piano_rate_id', $p->id)->update(['is_applicato' => false, 'piano_rate_id' => null, 'created_at' => '2026-01-01 00:00:00']);
    $w = b6rpGuarda($this, $x, 'conti');

    expect([$w['saldo'], $w['portale'], $w['studio']])->toBe([56402, [56402, 0], [56402, 0]]);
});

it('la scheda del credito dice da dove viene la cifra, e non la chiama conguaglio di un passaggio', function () {
    $x = b6rpCaso($this);
    $w = b6rpGuarda($this, $x, 'conti');
    expect($w['stats']['credito_conguaglio_origine'])->toBe(['frase' => 'Saldo del 2026', 'nei_saldi' => 'del 2027'])
        ->and($w['stats']['credito_conguaglio_raw'])->toBe(30840)
        ->and($w['stats']['credito_conguaglio_dei_passaggi'])->toBeFalse()
        ->and($w['fuori'])->toBe(0);

});

it('un debito rimasto nei saldi del 2026, mai messo in un piano, conta anche dopo «Approva il 2026»: una volta sola, fuori dal saldo del 2027', function () {
    $x = b6rpCaso($this, rata27: false, approva: false);
    Saldo::create(['esercizio_id' => $x->e[2026]->id, 'condominio_id' => $x->s->c->id, 'anagrafica_id' => $x->id('conti'), 'immobile_id' => $x->s->unita['1']->id, 'gestione_id' => $x->g(),
        'saldo_iniziale' => 9400, 'origine' => 'manuale', 'is_applicato' => false, 'descrizione' => 'Debito del 2025']);
    $x->il('2027-03-15');
    $x->approva(2026);
    $w = b6rpGuarda($this, $x, 'conti');

    // Il riporto porta il conguaglio e la rata 3, € 308,40, non i € 94,00, che restano dove sono.
    expect([$w['saldo'], $w['portale'], $w['studio'], $w['fuori']])->toBe([30840, [40240, 0], [40240, 0], 9400])
        ->and($w['stats']['credito_conguaglio_origine'])->toBe(['frase' => '2 saldi non ancora in un piano rate', 'nei_saldi' => null])
        ->and($w['righe']->pluck('residuo', 'titolo')->only(['Saldo del 2026', 'Situazione a inizio gestione'])->sortKeys()->all())
        ->toBe(['Saldo del 2026' => 30840, 'Situazione a inizio gestione' => 9400]);
});

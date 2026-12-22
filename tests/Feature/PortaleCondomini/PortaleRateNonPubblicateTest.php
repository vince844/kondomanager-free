<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le rate emesse con «Rendi visibili ai condòmini» spento non si vedono nel portale finché lo studio non le pubblica (1.13.0-beta.6, Coda 1218, decisione
 * 1665), e «Pubblica nascoste» lascia in verifica il bonifico già segnalato (Coda 1158). Prima «La mia posizione» e la Casa chiedevano a Sala € 1.281,75
 * per le rate 1, 2 e 3 mentre l'agenda le nascondeva, e dopo la pubblicazione i € 1.281,75 già segnalati tornavano da pagare.
 *
 * Il palazzo di Sala è in `tests/Support/palazzoDiSala.php`. Cifre in centesimi: le rate 1, 2 e 3 sono di € 427,25, la 4 di € 427,24.
 */

use App\Enums\EventoTipo;
use App\Enums\Role;
use App\Models\Evento;
use App\Models\Gestionale\Rata;
use App\Models\ImpostazioniCondominio;
use App\Models\User;
use App\Services\Gestionale\CreditoService;
use App\Services\Gestionale\EventiRataCondomino;
use App\Services\PDF\PdfService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/../../Support/palazzoDiSala.php';
require_once __DIR__ . '/../Gestionale/Beta6_113PassaggiScenario.php';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
});

/** Le rate 1, 2 e 3 emesse il 10/10, tutte già scadute, senza renderle visibili. */
function rnpNascoste($test): PalazzoDiSala
{
    $x = new PalazzoDiSala($test);
    $x->il('2026-10-10')->emette([1, 2, 3], visibili: false);

    return $x;
}

/** I numeri delle rate che la persona trova nel portale: nella linea dell'anno, in «Tutte le rate», nella Casa e nell'agenda. */
function rnpDove(PalazzoDiSala $x): array
{
    $p = $x->posizione()['posizione'];
    $rate = fn ($testo) => collect(preg_match_all('/Rata (\d)/', json_encode($testo, JSON_UNESCAPED_UNICODE), $m) ? $m[1] : [])->unique()->sort()->map(fn ($n) => (int) $n)->values()->all();

    return [
        'linea' => array_map(fn ($r) => [$r['etichetta'], $r['stato']], $p['rate_grafico']),
        'tutte' => $rate($p['unita']),
        'casa' => $rate($x->pagina('user.dashboard')['da_fare']),
        'agenda' => $rate($x->pagina('user.eventi.index', 'sala', ['condominio' => $x->s->c->id, 'filtro' => 'rate'])['voci'] ?? []),
    ];
}

/** Che cosa la stampa dell'estratto conto del portale scrive: gli addebiti, il versato, il saldo, il versato su rate non emesse, il credito, le righe. */
function rnpEstratto(PalazzoDiSala $x, $test): array
{
    $spia = new class extends PdfService
    {
        public array $dati = [];

        public function generate(string $view, array $data = [], array $config = []): \Mpdf\Mpdf
        {
            $this->dati = $data;

            return parent::generate($view, $data, $config);
        }
    };
    app()->forgetScopedInstances();
    app()->instance(PdfService::class, $spia);
    $test->actingAs($x->utente())->get(route('user.estratto-conto', ['condominio' => $x->s->c->id]))->assertOk();
    app()->forgetInstance(PdfService::class);
    $dati = $spia->dati;
    $s = $dati['stats'];

    return [$s['totale_addebiti'], $s['totale_versamenti'], $s['saldo_raw'], $s['versato_su_bozze_frase'], $s['credito_disponibile_raw'], $s['credito_da_versare_raw'], count($dati['timeline'])];
}

it('la finestra di una rata visibile non chiede e non nomina le rate nascoste, finché non si pubblicano', function () {
    $x = rnpNascoste($this);
    $x->emette([4]);
    $storico = function () use ($x) {
        $trovati = [];
        $cerca = function ($nodo) use (&$cerca, &$trovati) {
            if (is_array($nodo)) {
                if (array_key_exists('storico_arretrati', $nodo) && (int) ($nodo['context']['rata_id'] ?? 0) === (int) DB::table('rate')->where('numero_rata', 4)->value('id')) {
                    $trovati[] = [$nodo['storico_arretrati'], $nodo['storico_rate_rif']];
                }
                array_map($cerca, $nodo);
            }
        };
        // Come le legge il browser: agenda, «La mia posizione» e Casa.
        $cerca(json_decode(json_encode([$x->pagina('user.eventi.index', 'sala', ['condominio' => $x->s->c->id, 'filtro' => 'rate']), $x->posizione(), $x->pagina('user.dashboard')]), true));

        return collect($trovati)->unique()->values()->all();
    };
    expect($storico())->toBe([[0, '']]);
    $x->pubblica();
    expect($storico())->toBe([[128175, '#1, #2, #3']]);
});

it('1218 — le rate 1, 2 e 3 emesse e non pubblicate non si vedono in nessuna pagina, e non chiedono niente', function () {
    $x = rnpNascoste($this);

    expect($x->cifre())->toBe([0, 0, 0])
        ->and($x->posizione()['palazzi'][0]['riepilogo']['scaduto'])->toBe(0)
        ->and(rnpDove($x))->toBe(['linea' => [['30/06', 'non_emessa']], 'tutte' => [4], 'casa' => [], 'agenda' => [4]])
        // La posizione dello studio è quella di sempre.
        ->and(app(CreditoService::class)->nettoDellaPersona($x->s->c->id, $x->id('sala'))['da_versare_cents'])->toBe(128175);
});

it('1218 — l\'estratto conto che si scarica dal portale non le ha, e quello dello studio sì', function () {
    $x = rnpNascoste($this);

    expect(rnpEstratto($x, $this))->toBe(['€ 0,00', '€ 0,00', 0, null, 0, 0, 0]);
    [, $studio] = app(\App\Services\Gestionale\EstrattoContoDellaPersona::class)->ledger($x->s->c, $x->s->e, $x->s->persona('sala')->fresh());
    expect([$studio['totale_addebiti'], $studio['saldo_raw'], $studio['credito_da_versare_raw']])->toBe(['€ 1.281,75', 128175, 128175]);
});

it('1218 — su una rata nascosta non si segnala un bonifico, nemmeno con una richiesta scritta a mano', function () {
    $x = rnpNascoste($this);
    $prima = $x->promemoria(1);

    $this->actingAs($x->utente())->post(route('user.posizione.bonifico'), ['condominio' => $x->s->c->id, 'promemoria' => [$prima->id], 'importo' => 42725])->assertNotFound();
    $this->actingAs($x->utente())->post(route('user.eventi.report_payment', $prima))->assertNotFound();
    expect(Evento::where('tipo', EventoTipo::VERIFICA_PAGAMENTO->value)->count())->toBe(0);
});

it('1218 — «Pubblica nascoste» le mostra tutte insieme, con le stesse cifre dell\'emissione visibile', function () {
    $x = rnpNascoste($this);
    $x->pubblica();

    expect($x->cifre())->toBe([128175, 128175, 0])
        ->and($x->rate())->toBe(['Rata 1' => [42725, null, 0, 42725], 'Rata 2' => [42725, null, 0, 42725], 'Rata 3' => [42725, null, 0, 42725]])
        ->and(rnpDove($x)['tutte'])->toBe([1, 2, 3, 4])
        ->and(rnpEstratto($x, $this))->toBe(['€ 1.281,75', '€ 0,00', 128175, null, 0, 128175, 6]);
});

it('1218 — lo studio carica un pagamento di prima su una rata nascosta: il versamento si vede, la rata no, e non diventa un credito', function () {
    $x = rnpNascoste($this);
    $x->incassa([1 => 42725], '2026-04-02');

    $p = $x->posizione();
    expect($x->cifre())->toBe([0, 0, 0])
        ->and($p['palazzi'][0]['riepilogo']['credito'])->toBe(0)
        ->and(array_map(fn ($v) => [$v['importo'], $v['descrizione']], $p['posizione']['versamenti']))->toBe([[42725, 'Bonifico · versato su una rata non ancora emessa']])
        ->and(array_slice(rnpEstratto($x, $this), 0, 6))->toBe(['€ 0,00', '€ 427,25', -42725, 'di cui € 427,25 versati su una rata non ancora emessa', 0, 0]);

    $x->pubblica();
    expect($x->cifre())->toBe([85450, 85450, 0])
        ->and($x->posizione()['posizione']['versamenti'][0]['descrizione'])->toBe('Bonifico · rata 1');
});

it('1218 — con la rata 4 visibile e le altre nascoste si chiede solo la rata 4', function () {
    $x = rnpNascoste($this);
    $x->emette([4]);

    expect($x->cifre())->toBe([42724, 42724, 0])
        ->and($x->rate())->toBe(['Rata 4' => [42724, null, 0, 42724]])
        ->and($x->casa())->toBe([['Da versare', 42724]]);
});

it('1218 — il promemoria nato su una rata nascosta è nascosto come gli altri', function () {
    $x = rnpNascoste($this);
    $x->promemoria(1)->delete();
    $rata = Rata::with('rateQuote', 'pianoRate')->findOrFail(DB::table('rate')->where('piano_rate_id', $x->p->id)->where('numero_rata', 1)->value('id'));

    app(EventiRataCondomino::class)->creaQuelliCheMancano($rata->pianoRate, $rata, $x->s->c, $x->s->admin->id);

    expect($x->promemoria(1)->visibility)->toBe('hidden')
        ->and($x->cifre())->toBe([0, 0, 0]);
    $x->pubblica();
    expect($x->cifre())->toBe([128175, 128175, 0]);
});

it('1158 — Sala ha segnalato € 1.281,75 e lo studio annulla l\'emissione e la rifà senza renderla visibile: pubblicate, le rate sono in verifica', function () {
    $x = new PalazzoDiSala($this);
    $x->il('2026-10-10')->emette([1, 2, 3]);
    $x->segnala();
    expect($x->cifre())->toBe([128175, 0, 128175]);

    $x->annullaLEmissione([1, 2, 3]);
    $x->emette([1, 2, 3], visibili: false);
    $x->emette([4]);
    // Nascoste: il bonifico si dice ancora, ed è delle rate 1, 2 e 3; la rata 4 si chiede.
    expect($x->cifre())->toBe([42724, 42724, 128175]);

    $x->pubblica();
    expect($x->cifre())->toBe([170899, 42724, 128175])
        ->and($x->rate())->toBe(['Rata 1' => [42725, 'in_verifica', 0, 42725], 'Rata 2' => [42725, 'in_verifica', 0, 42725], 'Rata 3' => [42725, 'in_verifica', 0, 42725],
            'Rata 4' => [42724, null, 0, 42724]]);
});

it('1158 — segnalate quando il portale le mostrava lo stesso (prima della 1.13.0-beta.6): pubblicate, restano in verifica', function () {
    $x = new PalazzoDiSala($this);
    $x->il('2026-10-10')->emette([1, 2, 3]);
    $x->segnala();
    // Com'era con le versioni di prima: il promemoria nascosto e già segnalato.
    foreach ([1, 2, 3] as $n) {
        $e = $x->promemoria($n);
        $e->update(['visibility' => 'hidden', 'meta' => ['is_published' => false] + $e->meta]);
    }
    $x->pubblica();

    expect($x->cifre())->toBe([128175, 0, 128175])
        ->and($x->promemoria(1)->meta['status'])->toBe('reported');
});

/**
 * Conti (417.35) non paga la rata 3 del 2026, € 255,61; «Approva il 2026» la porta nel saldo con il conguaglio (€ 52,79): € 308,40. Il 02/04 il piano del 2027
 * prende il saldo, e lo studio emette le sue prime rate senza renderle visibili.
 */
it('1218 — il debito del 2026 che la rata nascosta porta con sé si vede come il giorno prima dell\'emissione; la rata no', function (string $saldi, array $emesse) {
    $x = new PassaggiNelConguaglio($this);
    $x->il('2026-01-07');
    $s = $x->s = Beta51Scenario::nuovo($this);
    $x->e[2026] = $s->e;
    $s->admin->givePermissionTo(\Spatie\Permission\Models\Permission::where('guard_name', 'web')->get());
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->tabella('Proprietà', ['1' => 417.35, '2' => 582.65])->titolare('1', 'conti')->titolare('2', 'riva')->gestione('Ordinaria')
        ->voce('Ordinaria', 'Servizi', 183740, ['Proprietà' => 100]);
    ImpostazioniCondominio::updateOrCreate(['condominio_id' => $s->c->id], ['portale_mostra_situazione' => true]);
    $u = User::factory()->create(['email_verified_at' => now()]);
    $u->assignRole(Role::UTENTE->value);
    $s->persona('conti')->forceFill(['user_id' => $u->id])->save();
    $p26 = $x->piano(2026, 'Preventivo 2026', '2026-03-31', 3);
    $x->emette($p26);
    $x->il('2026-10-05');
    $x->incassa('conti', $p26, [1, 2]);
    $x->incassa('riva', $p26);
    $x->il('2026-12-20');
    $x->fattura(2026, 196390, '2026-12-20');
    $x->il('2027-01-08');
    $x->apri(2027);
    $x->il('2027-03-15');
    $x->approva(2026);
    $x->il('2027-04-02');
    $p27 = $x->piano(2027, 'Preventivo 2027', '2027-04-30', 3, ['metodo_distribuzione' => $saldi]);
    $legge = function () use ($x, $u) {
        app()->forgetScopedInstances();
        $p = $this->actingAs($u)->get(route('user.posizione', ['condominio' => $x->s->c->id]))->assertOk()->viewData('page')['props'];

        return [$p['palazzi'][0]['riepilogo']['da_pagare'] - $p['palazzi'][0]['riepilogo']['credito'], $p['posizione']['da_pagare_adesso']['cifra'],
            collect($p['posizione']['unita'])->flatMap(fn ($v) => $v['rate'])->map(fn ($r) => [$r['titolo'], $r['residuo']])->all()];
    };
    [$deve] = $legge();
    expect($deve)->toBe(30840);

    app()->forgetScopedInstances();
    $this->actingAs($s->admin)->post(route('admin.gestionale.piani-rate.emetti', [$s->c, $p27]), ['data_emissione' => '2027-04-02', 'invia_notifiche' => false,
        'rate_ids' => DB::table('rate')->where('piano_rate_id', $p27->id)->whereIn('numero_rata', $emesse)->pluck('id')->all()])->assertSessionHasNoErrors();
    session()->flush();
    [$deve, $adesso, $righe] = $legge();
    expect([$deve, $adesso])->toBe([30840, 0])
        ->and($righe)->toBe([['Debito non ancora in una rata emessa', 30840], ['Rata 2', 25561], ['Rata 3', 25561]]);

    app()->forgetScopedInstances();
    $this->actingAs($s->admin)->post(route('admin.gestionale.piani-rate.publish-silent', [$s->c, $x->e[2027], $p27]))->assertSessionHasNoErrors();
    session()->flush();
    expect(array_slice($legge(), 0, 2))->toBe([56402, 56402]);
})->with(['nella rata 0' => ['rata_zero', [0, 1]], 'nella rata 1' => ['prima_rata', [1]]]);

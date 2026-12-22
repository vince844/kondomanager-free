<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Un bonifico segnalato dal portale resta «in verifica» finché lo studio non lo registra o lo rifiuta, qualunque cosa succeda alla rata (1.13.0-beta.6,
 * Coda 1219, decisione 1666), anche con due unità (Coda 1221, decisione 1669). Prima bastava che la rata segnalata cambiasse, e il portale chiedeva di nuovo
 * lo stesso denaro: € 564,02 invece di € 308,41 dopo «Approva il 2026» con «nel saldo», € 427,25 invece di € 0,00 dopo «Rimetti in ordine».
 *
 * Il palazzo di Sala è in `tests/Support/palazzoDiSala.php`; il caso dell'approvazione è quello di Conti (Coda 903). Cifre in centesimi, fatte a mano.
 */

use App\Enums\EventoTipo;
use App\Enums\Role;
use App\Http\Controllers\Portale\BonificoDelPortaleController;
use App\Models\Evento;
use App\Models\ImpostazioniCondominio;
use App\Models\User;
use App\Services\Gestionale\RispostePromemoria;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/../../Support/palazzoDiSala.php';
require_once __DIR__ . '/../Gestionale/Beta6_113PassaggiScenario.php';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
});

/** Le quattro rate emesse; pagate la 1, la 2 e, con un bonifico più vecchio registrato dopo, la 4: resta la 3, € 427,25. Il 10/10 Sala segnala. */
function bivFuoriOrdine($test): array
{
    $x = new PalazzoDiSala($test);
    $x->il('2026-03-01')->emette([1, 2, 3, 4]);
    $x->il('2026-10-10');
    $x->incassa([1 => 42725], '2026-04-12');
    $x->incassa([2 => 42725], '2026-07-20');
    $x->incassa([4 => 42724], '2026-05-18');
    expect($x->cifre())->toBe([42725, 42725, 0]);

    return [$x, $x->segnala()];
}

/** Pagate la 1 e la 2; Sala segnala la sola rata 3, € 427,25, e la 4 (€ 427,24) resta da versare. */
function bivSoloLaTerza($test): array
{
    $x = new PalazzoDiSala($test);
    $x->il('2026-03-01')->emette([1, 2, 3, 4]);
    $x->il('2026-10-10');
    $x->incassa([1 => 42725], '2026-04-12');
    $x->incassa([2 => 42725], '2026-07-20');
    expect($x->cifre())->toBe([85449, 85449, 0]);
    $compito = $x->segnala([3]);
    expect($x->cifre())->toBe([85449, 42724, 42725]);

    return [$x, $compito];
}

// --- Coda 1221: due unità ----------------------------------------------------------------------------------------------------------------------------

it('1221 — l\'interno 2 è pagato e il resto del box è segnalato: in verifica € 127,25, e né il bollettino né la Casa lo chiedono di nuovo', function () {
    $x = new PalazzoDiSala($this);
    $x->il('2026-03-01')->emette([1]);
    // € 300,00: l'interno 2 (€ 227,63) è pagato, del box (€ 199,62) restano € 127,25.
    $x->il('2026-04-10')->incassa([1 => 30000], '2026-04-10');
    expect($x->cifre())->toBe([12725, 12725, 0]);
    $x->segnala();

    expect($x->cifre())->toBe([12725, 0, 12725])
        ->and($x->rate())->toBe(['Rata 1' => [12725, 'in_verifica', 0, 12725]])
        ->and($x->casa())->toBe([]);
    $x->provaASegnalare([1])->assertSessionHasErrors(['bonifico' => BonificoDelPortaleController::GIA_SEGNALATA]);
});

it('1221 — lo stesso, e lo studio rifiuta il bonifico: il bollettino e la Casa dicono «Da rivedere», con il motivo', function () {
    $x = new PalazzoDiSala($this);
    $x->il('2026-03-01')->emette([1]);
    $x->il('2026-04-10')->incassa([1 => 30000], '2026-04-10');
    $compito = $x->segnala();
    $x->risponde($compito, RispostePromemoria::NON_SERVE, 'Non c\'è sull\'estratto conto');

    $rata = $x->bonifico()['rate'][0];
    expect($x->cifre())->toBe([12725, 12725, 0])
        ->and([$rata['segnalazione'], $rata['motivo']])->toBe(['rifiutata', 'Non c\'è sull\'estratto conto'])
        ->and(collect($x->pagina('user.dashboard')['da_fare'])->firstWhere('tipo', 'rata')['stato'])->toBe('da_rivedere');
});

// --- Coda 1219: la rata segnalata cambia --------------------------------------------------------------------------------------------------------------

it('1219 — «Rimetti in ordine» sposta i versamenti: i € 427,25 segnalati restano in verifica, e non c\'è niente da versare', function () {
    [$x] = bivFuoriOrdine($this);
    expect($x->cifre())->toBe([42725, 0, 42725]);
    $x->rimetteInOrdine();

    // Il debito è lo stesso, su due rate diverse: € 0,01 sulla 3 e € 427,24 sulla 4. Il bonifico è sempre in viaggio.
    expect([$x->resta(3), $x->resta(4)])->toBe([1, 42724])
        ->and($x->cifre())->toBe([42725, 0, 42725])
        ->and($x->rate())->toBe(['Rata 3' => [1, 'in_verifica', 0, 1], 'Rata 4' => [42724, 'in_verifica', 0, 42724]])
        ->and($x->casa())->toBe([]);
    // Una seconda segnalazione dello stesso denaro è rifiutata, dalla pagina e dalla finestra della rata nell'agenda.
    $x->provaASegnalare([4])->assertSessionHasErrors(['bonifico' => BonificoDelPortaleController::GIA_SEGNALATA]);
    app()->forgetScopedInstances();
    $this->actingAs($x->utente())->post(route('user.eventi.report_payment', $x->promemoria(4)));
    expect(Evento::where('tipo', EventoTipo::VERIFICA_PAGAMENTO->value)->count())->toBe(1);
});

it('1219 — dopo «Rimetti in ordine» l\'agenda dice «Bonifico in verifica» sulla rata 4, e non la chiede', function () {
    [$x] = bivFuoriOrdine($this);
    $x->rimetteInOrdine();

    $voci = collect($x->pagina('user.eventi.index', 'sala', ['condominio' => $x->s->c->id, 'filtro' => 'rate'])['voci'] ?? [])->where('tipo', 'rata');
    $quarta = $voci->first(fn ($v) => str_starts_with($v['titolo'], 'Rata 4'));
    expect($quarta)->not->toBeNull()
        ->and([$quarta['stato_rata'], $quarta['segnalabile'], $quarta['promemoria']['meta']['status']])->toBe(['in_verifica', false, 'reported']);
});

it('1219 — lo studio registra il bonifico dal suo compito: niente in verifica e niente da versare', function () {
    [$x, $compito] = bivFuoriOrdine($this);
    $x->rimetteInOrdine();
    $x->incassa([3 => 1, 4 => 42724], '2026-10-10', ['related_task_id' => $compito->id]);

    expect($compito->fresh()->is_completed)->toBeTrue()
        ->and($x->cifre())->toBe([0, 0, 0]);
});

it('1219 — lo studio rifiuta il bonifico: i € 427,25 si chiedono di nuovo', function () {
    [$x, $compito] = bivFuoriOrdine($this);
    $x->rimetteInOrdine();
    $x->risponde($compito, RispostePromemoria::NON_SERVE, 'Il bonifico non è arrivato');

    expect($x->cifre())->toBe([42725, 42725, 0]);
});

it('1219 — lo studio registra un altro bonifico, del 15/09, sulla rata segnalata: quello del 10/10 resta in verifica e paga la rata 4', function () {
    [$x] = bivSoloLaTerza($this);
    $x->incassa([3 => 42725], '2026-09-15');

    // Sala deve € 427,24 e ha segnalato € 427,25: niente da versare adesso.
    expect($x->cifre())->toBe([42724, 0, 42725])
        ->and($x->rate())->toBe(['Rata 4' => [42724, 'in_verifica', 0, 42724]]);
});

it('1219 — lo studio registra il bonifico segnalato dalla pagina degli incassi, senza passare dal compito: la rata 4 si chiede lo stesso', function () {
    [$x, $compito] = bivSoloLaTerza($this);
    $x->il('2026-10-13')->incassa([3 => 42725], '2026-10-09');

    // Il compito è ancora aperto, ma il denaro segnalato è già nei conti: non si toglie due volte.
    expect($compito->fresh()->is_completed)->toBeFalse()
        ->and($x->cifre())->toBe([42724, 42724, 0]);
});

it('1219 — due segnalazioni registrate con un incasso solo, a mano: niente resta in verifica', function () {
    $x = new PalazzoDiSala($this);
    $x->il('2026-03-01')->emette([1, 2, 3, 4]);
    $x->il('2026-10-10');
    $x->segnala([1]);
    $x->segnala([2]);
    expect($x->cifre())->toBe([170899, 85449, 85450]);
    $x->il('2026-10-13')->incassa([1 => 42725, 2 => 42725], '2026-10-10');

    expect($x->cifre())->toBe([85449, 85449, 0]);
});

it('1219 — «Rimetti in ordine» registra di nuovo un incasso di prima con la stessa cifra: non è il bonifico segnalato', function () {
    $x = new PalazzoDiSala($this);
    $x->il('2026-03-01')->emette([1, 2, 3, 4]);
    // Il 05/10 paga la rata 1 e il 06/10 si registra un bonifico più vecchio, sulla 2; il 10/10 Sala segnala la rata 3.
    $x->il('2026-10-05')->incassa([1 => 42725], '2026-10-05');
    $x->il('2026-10-06')->incassa([3 => 42725], '2026-10-04');
    $x->il('2026-10-10')->segnala([2]);
    expect($x->cifre())->toBe([85449, 42724, 42725]);
    $x->rimetteInOrdine();

    expect($x->cifre())->toBe([85449, 42724, 42725]);
});

it('1219 — un incasso di € 100,00 sulla rata segnalata: la rata resta in verifica e quella dopo si chiede intera', function () {
    [$x] = bivSoloLaTerza($this);
    $x->il('2026-10-13')->incassa([3 => 10000], '2026-10-12');

    expect($x->cifre())->toBe([75449, 42724, 42725])
        ->and($x->rate())->toBe(['Rata 3' => [32725, 'in_verifica', 0, 32725], 'Rata 4' => [42724, null, 0, 42724]]);
});

// --- Coda 1219: «Approva il 2026» con «nel saldo» -----------------------------------------------------------------------------------------------------

/**
 * Conti (417.35) deve la rata 3 del 2026, € 255,61; il 10/03/2027 la segnala. Il 15/03 «Approva il 2026» porta la rata e il conguaglio (€ 52,79) nel saldo:
 * € 308,40. Il 02/04 il piano del 2027 mette il saldo nella rata 0 e si emettono la 0 e la 1 (€ 255,62).
 */
function bivApprovato($test, bool $registraPrima = false, string $saldi = 'rata_zero'): PassaggiNelConguaglio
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
    $u = User::factory()->create(['email_verified_at' => now()]);
    $u->assignRole(Role::UTENTE->value);
    $s->persona('conti')->forceFill(['user_id' => $u->id])->save();
    $p26 = $x->piano(2026, 'Preventivo 2026', '2026-03-31', 3);
    $x->emette($p26, visibili: true);
    $x->il('2026-10-05');
    $x->incassa('conti', $p26, [1, 2]);
    $x->incassa('riva', $p26);
    $x->il('2026-12-20');
    $x->fattura(2026, 196390, '2026-12-20');
    $x->il('2027-01-08');
    $x->apri(2027);
    $x->il('2027-03-10');
    bivSegnala($test, $x);
    expect(bivCifre($test, $x))->toBe([0, 25561]);
    $x->il('2027-03-15');
    $x->approva(2026);
    if ($registraPrima) {
        $x->il('2027-03-18');
        app()->forgetScopedInstances();
        $test->actingAs($s->admin)->post(route('admin.gestionale.movimenti-rate.store', [$s->c]), ['pagante_id' => $x->id('conti'), 'cassa_id' => $s->cassa()->id, 'data_pagamento' => '2027-03-10',
            'importo_totale' => '255.61', 'descrizione' => 'Acconto', 'eccedenza' => '0.00', 'gestione_id' => $x->g(), 'dettaglio_pagamenti' => [], 'acconto' => true, 'acconto_anno_dopo' => false])
            ->assertSessionHasNoErrors();
        session()->flush();
    }
    $x->il('2027-04-02');
    $p27 = $x->piano(2027, 'Preventivo 2027', '2027-04-30', 3, ['metodo_distribuzione' => $saldi]);
    app()->forgetScopedInstances();
    $test->actingAs($s->admin)->post(route('admin.gestionale.piani-rate.emetti', [$s->c, $p27]), ['rate_ids' => DB::table('rate')->where('piano_rate_id', $p27->id)->whereIn('numero_rata', [0, 1])->pluck('id')->all(),
        'data_emissione' => '2027-04-02', 'invia_notifiche' => true] + ($registraPrima ? ['acconti_da_scalare' => [$x->id('conti')]] : []))->assertSessionHasNoErrors();
    session()->flush();

    return $x;
}

function bivPosizione($test, PassaggiNelConguaglio $x): array
{
    app()->forgetScopedInstances();

    return $test->actingAs(User::find($x->s->persona('conti')->fresh()->user_id))->get(route('user.posizione', ['condominio' => $x->s->c->id]))->assertOk()->viewData('page')['props']['posizione'];
}

/** [da versare adesso, in verifica]. */
function bivCifre($test, PassaggiNelConguaglio $x): array
{
    $adesso = bivPosizione($test, $x)['da_pagare_adesso'];

    return [$adesso['cifra'], array_sum(array_column($adesso['in_verifica'], 'importo'))];
}

function bivSegnala($test, PassaggiNelConguaglio $x): Evento
{
    $b = bivPosizione($test, $x)['bonifici'][0];
    app()->forgetScopedInstances();
    $test->actingAs(User::find($x->s->persona('conti')->fresh()->user_id))->post(route('user.posizione.bonifico'), ['condominio' => $x->s->c->id,
        'promemoria' => array_column(array_filter($b['rate'], fn ($r) => $r['di_serie']), 'chiave'), 'importo' => $b['cifra']])->assertSessionHasNoErrors();
    session()->flush();

    return Evento::where('tipo', EventoTipo::VERIFICA_PAGAMENTO->value)->latest('id')->firstOrFail();
}

it('1219 — la rata segnalata va nel saldo del 2027: da versare € 308,41, non € 564,02, e la rata 0 dice € 255,61 già segnalati', function () {
    $x = bivApprovato($this);

    expect(bivCifre($this, $x))->toBe([30841, 25561]);
    $b = bivPosizione($this, $x)['bonifici'][0];
    expect(array_map(fn ($r) => [$r['numero'] ?? $r['nome'], $r['residuo'], $r['gia_segnalato'], $r['da_versare'], $r['di_serie']], $b['rate']))->toBe([
        [$b['rate'][0]['nome'], 30840, 25561, 5279, true], [$b['rate'][1]['nome'], 25562, 0, 25562, true]]);
});

it('1219 — lo stesso con il saldo nella prima rata, da € 564,02: € 255,61 già segnalati, da versare € 308,41', function () {
    $x = bivApprovato($this, saldi: 'prima_rata');

    expect(bivCifre($this, $x))->toBe([30841, 25561]);
    $rata = bivPosizione($this, $x)['bonifici'][0]['rate'][0];
    expect([$rata['residuo'], $rata['gia_segnalato'], $rata['da_versare']])->toBe([56402, 25561, 30841]);
});

it('1219 — Conti segnala i € 308,41 che restano: due bonifici in verifica, niente da versare; lo studio li registra in qualunque ordine', function () {
    $x = bivApprovato($this);
    $primo = Evento::where('tipo', EventoTipo::VERIFICA_PAGAMENTO->value)->sole();
    $secondo = bivSegnala($this, $x);

    expect((int) $secondo->meta['importo_dichiarato'])->toBe(30841)
        ->and($secondo->description)->toContain('€ 308,40 (€ 255,61 già segnalati)')
        ->and(bivCifre($this, $x))->toBe([0, 56402]);

    // Lo studio registra prima il secondo, dal suo compito: il primo resta in viaggio, e non si chiede di nuovo.
    $x->il('2027-04-05');
    $quote = DB::table('rate_quote as q')->join('rate as r', 'r.id', '=', 'q.rata_id')->join('piani_rate as p', 'p.id', '=', 'r.piano_rate_id')->where('p.nome', 'Preventivo 2027')
        ->where('q.anagrafica_id', $x->id('conti'))->whereIn('r.numero_rata', [0, 1])->orderBy('r.numero_rata')->pluck('q.id')->all();
    $registra = function (array $righe, Evento $compito) use ($x) {
        app()->forgetScopedInstances();
        $e = fn (int $c) => number_format($c / 100, 2, '.', '');
        $this->actingAs($x->s->admin)->post(route('admin.gestionale.movimenti-rate.store', [$x->s->c]), ['pagante_id' => $x->id('conti'), 'cassa_id' => $x->s->cassa()->id, 'data_pagamento' => '2027-04-02',
            'importo_totale' => $e(array_sum($righe)), 'descrizione' => 'Bonifico', 'eccedenza' => '0.00', 'gestione_id' => $x->g(), 'related_task_id' => $compito->id,
            'dettaglio_pagamenti' => array_map(fn ($q, $c) => ['rata_id' => $q, 'importo' => $e($c)], array_keys($righe), array_values($righe))])->assertSessionHasNoErrors();
        session()->flush();
    };
    $registra([$quote[0] => 30840, $quote[1] => 1], $secondo);
    expect(bivCifre($this, $x))->toBe([0, 25561]);
    $registra([$quote[1] => 25561], $primo);
    expect(bivCifre($this, $x))->toBe([0, 0]);
});

it('1219 — lo studio registra il bonifico come acconto prima del piano, senza passare dal compito: non si toglie due volte', function () {
    $x = bivApprovato($this, registraPrima: true);
    $p = bivPosizione($this, $x);

    // Deve € 308,40 + € 255,62, e € 255,61 li ha già versati: il compito è ancora aperto, ma il bonifico è nei conti.
    expect(Evento::where('tipo', EventoTipo::VERIFICA_PAGAMENTO->value)->sole()->is_completed)->toBeFalse()
        ->and($p['da_pagare_adesso']['in_verifica'])->toBe([])
        ->and($p['da_pagare_adesso']['cifra'])->toBe(30841);
});

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 1106 (1.13.0-beta.4): l'emissione di una rata che porta i saldi di una chiusura non si data prima del giorno del riporto
 * ({@see \App\Services\Gestionale\Esercizi\EmissioneDopoIlRiporto}).
 *
 * Il caso (quello della Coda 1101): Bianchi, quattro rate da € 300,00 del 2026, le prime tre pagate; la rata 4 (15/05/2026) no. Il 2026 si approva e il
 * 15/01/2027 la rata 4 passa nel saldo del 2027, che il piano del 2027 prende. Emessa con una data del 05/01/2027, prima del riporto, gli stessi € 300,00
 * conterebbero sulla rata 4 fino al 15/01 e sulla rata del 2027 dal 05/01: il rifiuto lo impedisce, sotto la data, con il giorno da cui si può emettere.
 * Il giorno è quello della riga del riporto che ha scritto il saldo; queste prove lo scrivono a mano nella chiusura, come lo scrive «Approva il …».
 */

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/GestionaleTestHelpers.php';
require_once __DIR__.'/LetturaDebitiProva.php';
require_once __DIR__.'/../../Support/Gestionale/ChiusuraDiProva.php';
require_once __DIR__.'/Beta3_113ChiusuraScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $permesso = Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']);
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo($permesso);
    $this->user = User::factory()->create();
    $this->user->assignRole($ruolo);
});

/**
 * Il caso fino al piano del 2027, generato e non emesso. Con `$riporta` falso il saldo della chiusura è solo conguaglio: nessuna rata portata. `$righe` dà il
 * giorno di ogni riga del riporto, per saldo: [giorno del primo saldo, giorno del secondo]; con un secondo giorno nasce un secondo saldo della stessa persona,
 * € 50,00 di conguaglio, riportato più tardi.
 *
 * @return array<string, mixed> lo scenario, con `piano27`, `e27`, `chiusura` e `saldi`
 */
function edrCaso($test, string $metodo = 'prima_rata', int $numeroRate = 1, bool $riporta = true, array $righe = ['2027-01-15'], ?string $ultimoRiporto = null): array
{
    $test->travelTo('2026-11-20 10:00:00');
    $s = lcdScenario(['B' => ['bianchi', 1000]], 4, 'tutte_rate', [], 120000, '2026-02-15', 15);
    lcdEmetti($test, $s, [1, 2, 3, 4], '2026-11-20');
    foreach ([1, 2, 3] as $n) {
        lcdIncassa($test, $s, 'bianchi', [lcdQuota($s, 'bianchi', $n) => 30000], '2026-11-20');
    }

    $e27 = apriIl2027((int) $s['c']->id, (int) $s['g']->id, (int) $s['e']->id, 'terminato');
    $test->travelTo('2027-01-15 10:00:00');
    $chiusura = cdpChiusura($s['e']->fresh(), $e27);
    if ($riporta) {
        cdpRiporta($chiusura, lcdQuota($s, 'bianchi', 4));
    }
    $persona = (int) $s['persone']['bianchi']->id;
    $saldi = [cdpSaldo($chiusura, (int) $s['g']->id, $persona, (int) $s['immobili']['B']->id, 30000)];
    if (isset($righe[1])) {
        $saldi[] = cdpSaldo($chiusura, (int) $s['g']->id, $persona, (int) $s['immobili']['B']->id, 5000, ['descrizione' => 'Dal 2026: conguaglio riportato dopo']);
    }
    $chiusura->forceFill([
        'righe' => ['persone' => array_map(fn ($saldo, $giorno) => ['anagrafica_id' => $persona, 'immobile_id' => (int) $s['immobili']['B']->id, 'gestione_id' => (int) $s['g']->id,
            'gestione_di_arrivo' => (int) $s['g']->id, 'totale' => (int) $saldo->saldo_iniziale, 'saldo_id' => (int) $saldo->id, 'letta_il' => $giorno], $saldi, array_slice($righe, 0, count($saldi)))],
        'riportata_il' => $ultimoRiporto ?? end($righe) . ' 10:00:00',
    ])->save();
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'approvato']);

    $piano = \App\Models\Gestionale\PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $e27->id, 'nome' => 'Preventivo 2027',
        'stato' => 'approvato', 'tipo' => 'ordinario', 'numero_rate' => $numeroRate, 'giorno_scadenza' => 15, 'data_prima_scadenza' => '2027-02-15', 'metodo_distribuzione' => $metodo,
        'applica_saldi' => true]);
    app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($piano, forzaApplicazioneSaldi: true, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $e27);
    $test->travelTo('2027-03-20 10:00:00');
    // I saldi della chiusura sono dentro il piano: senza, le prove che lasciano emettere passerebbero per niente.
    expect(DB::table('saldi')->where('chiusura_id', $chiusura->id)->pluck('piano_rate_id')->unique()->map(fn ($id) => (int) $id)->all())->toBe([(int) $piano->id]);

    return $s + ['piano27' => $piano->fresh(), 'e27' => $e27, 'chiusura' => $chiusura->fresh(), 'saldi' => $saldi];
}

function edrRata(array $s, int $numero): int
{
    return (int) DB::table('rate')->where('piano_rate_id', $s['piano27']->id)->where('numero_rata', $numero)->value('id');
}

function edrEmetti($test, array $s, array $numeri, string $data, array $altro = [])
{
    return $test->actingAs($test->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $s['piano27']]),
        ['rate_ids' => array_map(fn (int $n) => edrRata($s, $n), $numeri), 'data_emissione' => $data, 'invia_notifiche' => false, ...$altro]);
}

/** Le quote del piano del 2027 andate a giornale. */
function edrEmissioni(array $s): int
{
    return (int) DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $s['piano27']->id)->whereNotNull('rate_quote.scrittura_contabile_id')->count();
}

const EDR_PERCHE = 'Fino a quel giorno quei saldi erano ancora nell\'anno chiuso, e una data di prima li conterebbe in tutti e due gli anni.';

it('1106: la rata del 2027 con il saldo della chiusura non si emette al 05/01/2027, prima del riporto del 15/01: l\'errore sta sotto la data, e niente va a giornale', function () {
    $s = edrCaso($this);

    edrEmetti($this, $s, [1], '2027-01-05')
        ->assertSessionHasErrors(['data_emissione' => 'La rata 1 ha dentro i saldi che la chiusura del 2026 ha portato nel 2027 il 15/01/2027: emettila con una data dal 15/01/2027. ' . EDR_PERCHE]);

    expect(edrEmissioni($s))->toBe(0)
        ->and(DB::table('rate')->where('id', edrRata($s, 1))->value('stato'))->not->toBe('emessa');
});

it('1106: dal giorno del riporto si emette: al 15/01/2027', function () {
    $s = edrCaso($this);

    edrEmetti($this, $s, [1], '2027-01-15')->assertSessionHasNoErrors()->assertSessionHas('message.type', 'success');

    expect(edrEmissioni($s))->toBe(1);
});

it('1106: un saldo della chiusura fatto solo di conguaglio, o di un acconto messo nel conguaglio, vale lo stesso: prima del riporto non c\'era', function () {
    $s = edrCaso($this, riporta: false);

    edrEmetti($this, $s, [1], '2027-01-05')->assertSessionHasErrors('data_emissione');
    edrEmetti($this, $s, [1], '2027-01-15')->assertSessionHasNoErrors();

    expect(edrEmissioni($s))->toBe(1);
});

it('1106: con il saldo nella prima rata, la seconda si emette al 05/01; la prima no', function () {
    $s = edrCaso($this, 'prima_rata', 2);

    edrEmetti($this, $s, [2], '2027-01-05')->assertSessionHasNoErrors();
    edrEmetti($this, $s, [1], '2027-01-05')->assertSessionHasErrors(['data_emissione' => 'La rata 1 ha dentro i saldi che la chiusura del 2026 ha portato nel 2027 il 15/01/2027: emettila con una data dal 15/01/2027. ' . EDR_PERCHE]);

    expect(edrEmissioni($s))->toBe(1);
});

it('1106: il saldo su tutte le rate: la frase le dice tutte', function () {
    $s = edrCaso($this, 'tutte_rate', 3);

    edrEmetti($this, $s, [1, 2, 3], '2027-01-05')
        ->assertSessionHasErrors(['data_emissione' => 'Le rate 1, 2 e 3 hanno dentro i saldi che la chiusura del 2026 ha portato nel 2027 il 15/01/2027: emettile con una data dal 15/01/2027. ' . EDR_PERCHE]);
    expect(edrEmissioni($s))->toBe(0);
});

it('1106: la Rata 0 del pregresso, con il saldo della chiusura, vale lo stesso', function () {
    $s = edrCaso($this, 'rata_zero', 2);

    edrEmetti($this, $s, [0], '2027-01-05')->assertSessionHasErrors(['data_emissione' => 'La rata 0 ha dentro i saldi che la chiusura del 2026 ha portato nel 2027 il 15/01/2027: emettila con una data dal 15/01/2027. ' . EDR_PERCHE]);
    edrEmetti($this, $s, [1, 2], '2027-01-05')->assertSessionHasNoErrors();
    edrEmetti($this, $s, [0], '2027-01-15')->assertSessionHasNoErrors();
});

it('1106: annullata l\'emissione del 15/01, la rata non si riemette con la data vecchia del 05/01', function () {
    $s = edrCaso($this);
    edrEmetti($this, $s, [1], '2027-01-15')->assertSessionHasNoErrors();

    $this->actingAs($this->user)->delete(route('admin.gestionale.piani-rate.annulla-emissione', [$s['c'], $s['piano27'], edrRata($s, 1)]))->assertSessionHas('message.type', 'success');
    expect(edrEmissioni($s))->toBe(0);

    edrEmetti($this, $s, [1], '2027-01-05')->assertSessionHasErrors('data_emissione');
    expect(edrEmissioni($s))->toBe(0);
});

it('1106: con due riporti in due giorni ogni saldo ha il suo: il secondo, del 01/02, ferma la rata che lo porta fino al 01/02', function () {
    $s = edrCaso($this, righe: ['2027-01-15', '2027-02-01']);

    edrEmetti($this, $s, [1], '2027-01-20')
        ->assertSessionHasErrors(['data_emissione' => 'La rata 1 ha dentro i saldi che la chiusura del 2026 ha portato nel 2027 il 01/02/2027: emettila con una data dal 01/02/2027. ' . EDR_PERCHE]);
    edrEmetti($this, $s, [1], '2027-02-01')->assertSessionHasNoErrors();
});

it('1106: il giorno è quello della riga del saldo, non l\'ultimo riporto della chiusura', function () {
    // La chiusura ha riportato ancora il 01/02 (altre righe), ma il saldo di questa rata è della riga del 15/01.
    $s = edrCaso($this, ultimoRiporto: '2027-02-01 10:00:00');

    edrEmetti($this, $s, [1], '2027-01-20')->assertSessionHasNoErrors();
    expect(edrEmissioni($s))->toBe(1);
});

it('1106: dalla finestra della dashboard l\'errore torna alla dashboard, sotto la data', function () {
    $s = edrCaso($this);

    edrEmetti($this, $s, [1], '2027-01-05', ['da' => 'dashboard'])
        ->assertRedirect(route('admin.gestionale.index', $s['c']))
        ->assertSessionHasErrors('data_emissione');
});

it('1106: un riporto fatto dopo la fine dell\'esercizio in corso: la frase dice di aprire il nuovo', function () {
    $s = edrCaso($this, righe: ['2028-01-10']);

    edrEmetti($this, $s, [1], '2027-03-01')
        ->assertSessionHasErrors(['data_emissione' => 'La rata 1 ha dentro i saldi che la chiusura del 2026 ha portato nel 2027 il 10/01/2028: emettila con una data dal 10/01/2028, nel nuovo esercizio, che prima va aperto. ' . EDR_PERCHE]);
});

it('1106: con «Approva il …» vero il giorno è quello della riga del riporto: la Rata 0 del 2027 non si emette il 05/02, il 10/02 sì', function () {
    $s = chiCaso($this);
    $chiusura = chiApprova($this, $s, ['rate_non_pagate' => 'nel_saldo']);
    $righe = collect((array) $chiusura->fresh()->righe['persone'])->filter(fn (array $r) => ($r['saldo_id'] ?? null) !== null);
    expect($righe)->not->toBeEmpty()
        ->and($righe->map(fn (array $r) => substr((string) $r['letta_il'], 0, 10))->unique()->values()->all())->toBe(['2027-02-10']);

    DB::table('conti')->where('id', $s['voce']->id)->update(['importo' => 240000]);
    $piano = \App\Models\Gestionale\PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'nome' => 'Piano 2027',
        'stato' => 'approvato', 'tipo' => 'ordinario', 'numero_rate' => 4, 'giorno_scadenza' => 5, 'data_prima_scadenza' => '2027-03-05', 'metodo_distribuzione' => 'rata_zero', 'applica_saldi' => true]);
    app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($piano, forzaApplicazioneSaldi: true, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $s['e27']);
    $this->travelTo('2027-02-20 10:00:00');
    $s27 = ['piano27' => $piano->fresh()] + $s;

    edrEmetti($this, $s27, [0], '2027-02-05')
        ->assertSessionHasErrors(['data_emissione' => 'La rata 0 ha dentro i saldi che la chiusura del 2026 ha portato nel 2027 il 10/02/2027: emettila con una data dal 10/02/2027. ' . EDR_PERCHE]);
    expect(edrEmissioni($s27))->toBe(0);

    edrEmetti($this, $s27, [0], '2027-02-10')->assertSessionHasNoErrors();
    expect(edrEmissioni($s27))->toBeGreaterThan(0);
});

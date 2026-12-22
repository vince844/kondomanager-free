<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il credito degli anni prima già messo nelle rate, nel portale (1.13.0-beta.6, decisione 1537 (2), con il credito «a esaurimento» della PR 86).
 *
 * Il caso: Mario Rossi, oggi 17/12/2026, ha € 100,00 di credito fra i saldi della gestione e rate da € 83,00 (05/12, 05/01, 05/02); il piano scala il
 * credito «a esaurimento». La rata 1 ha la quota a zero, la rata 2 € 66,00, la rata 3 € 83,00. Prima la rata 1 spariva dal portale (tutte le cifre a
 * zero) e la rata 2 diceva € 66,00 senza dire perché. Ora la rata 1 resta e dice «Coperta dal tuo credito»; la rata 2 dice € 66,00 e «€ 17,00 già
 * scalati dal tuo credito», in «La mia posizione», in «Da pagare adesso», nella linea del tempo, nella Casa e nell'agenda.
 *
 * Il credito mostrato è quello dell'estratto conto dello studio, che non conta il credito già nelle rate: la frase «si compensa con le prossime rate»
 * vale solo per quello che avanza. Vale per ogni regola dei crediti (anche «Prima rata», «Una rata a scelta», «Tutte le rate in parti uguali» e i piani
 * di prima), non per la rata 0, che ha il suo trattamento. Cifre in centesimi. Prefisso `pcr`.
 */

use App\Actions\PianoRate\GeneratePianoRateAction;
use App\Enums\Role;
use App\Models\Gestionale\Conto;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

require_once __DIR__ . '/../../Support/portaleCreditoPerGestione.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-12-17 10:00:00');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    Notification::fake();
    adbAdmin($this);
});
afterEach(fn () => Carbon::setTestNow());

/**
 * Mario Rossi nel palazzo dello scenario dei passaggi: il saldo di prima dato fra i saldi della gestione, la spesa dell'anno di € 249,00 in tre rate da
 * € 83,00 dal giorno dato, il palazzo acceso e il suo accesso al portale. Con `$crediti` il piano ha le regole distinte della PR 86 (i debiti nella
 * rata 0); senza, è un piano di prima con il `metodo_distribuzione` dato.
 */
function pcrRossi(string $primaScadenza, int $saldo = -10000, ?array $crediti = ['modo' => 'esaurimento'], string $metodo = 'rata_zero'): array
{
    $s = ruScenario($metodo, $saldo, primaScadenza: $primaScadenza, numeroRate: 3, genera: false);
    $s['v']->forceFill(['nome' => 'Mario Rossi'])->save();
    $s['cassa'] = pcgContiECassa($s['c']);
    $u = User::factory()->create(['email_verified_at' => now()]);
    $u->assignRole(Role::UTENTE->value);
    $s['v']->forceFill(['user_id' => $u->id])->save();
    $s['condomino'] = $u;
    Conto::query()->whereHas('pianoConto', fn ($q) => $q->where('gestione_id', $s['g']->id))->update(['importo' => 24900]);
    if ($crediti !== null) {
        $s['piano']->update(['regole_rate' => ['v' => 1, 'pregresso' => ['debiti' => ['modo' => 'rata_zero'], 'crediti' => $crediti]]]);
    }
    app(GeneratePianoRateAction::class)->execute($s['piano']->fresh(), forzaApplicazioneSaldi: true, esercizio: $s['e']);

    return $s;
}

/** Le righe di «Tutte le rate» per titolo: [dovuto, versato, resto, credito, già dal credito di prima, stato, nota]. */
function pcrRighe($test, array $s): array
{
    return pcgPosizione($test, $s)['righe']->mapWithKeys(fn ($r) => [$r['titolo'] => [$r['dovuto'], $r['versato'], $r['residuo'], $r['credito'], $r['dal_credito'] ?? null,
        $r['stato'], $r['nota']]])->all();
}

test('1537 (2): la rata 1 coperta dal credito di prima resta in «La mia posizione», la rata 2 dice € 66,00 e € 17,00 dal credito', function () {
    $s = pcrRossi('2026-12-05');
    pcgEmetti($this, $s, [1, 2]);

    $p = pcgPosizione($this, $s);
    expect(pcrRighe($this, $s))->toBe([
        // Prima la riga non c'era: dovuto, versato, resto e credito a zero.
        'Rata 1' => [0, 0, 0, 0, 8300, 'pagata', null],
        'Rata 2' => [6600, 0, 6600, 0, 1700, 'da_pagare', 'fra 19 giorni'],
        'Rata 3' => [8300, 0, 8300, 0, 0, 'non_emessa', 'lo studio la chiederà più avanti'],
    ])
        ->and([$p['riepilogo']['rate_pagate'], $p['riepilogo']['rate_totali']])->toBe([1, 3])
        // «Da pagare adesso»: la rata 2, € 66,00, con la parte già scalata.
        ->and(array_map(fn ($r) => [$r['titolo'], $r['residuo'], $r['dal_credito'] ?? null], $p['adesso']['rate']))->toBe([['Rata 2', 6600, 1700]])
        ->and($p['adesso']['totale'])->toBe(6600);

    // La linea del tempo: il punto del 05/12 c'è, a € 0,00 e pagato, e il cassetto sa che l'ha pagato il credito.
    $linea = collect($this->actingAs($s['condomino'])->get(route('user.posizione', ['condominio' => $s['c']->id]))->viewData('page')['props']['posizione']['rate_grafico'])
        ->keyBy('giorno');
    expect($linea->keys()->all())->toBe(['2026-12-05', '2027-01-05', '2027-02-05'])
        ->and([$linea['2026-12-05']['importo'], $linea['2026-12-05']['stato'], $linea['2026-12-05']['parti'][0]['dal_credito'] ?? null])->toBe([0, 'pagata', 8300])
        ->and([$linea['2027-01-05']['importo'], $linea['2027-01-05']['parti'][0]['dal_credito'] ?? null])->toBe([6600, 1700]);
});

test('1537 (2): prima dell\'emissione la rata coperta tutta non dice «lo studio la chiederà più avanti»', function () {
    $s = pcrRossi('2027-01-05');

    expect(pcrRighe($this, $s))->toBe([
        'Rata 1' => [0, 0, 0, 0, 8300, 'non_emessa', null],
        'Rata 2' => [6600, 0, 6600, 0, 1700, 'non_emessa', 'lo studio la chiederà più avanti'],
        'Rata 3' => [8300, 0, 8300, 0, 0, 'non_emessa', 'lo studio la chiederà più avanti'],
    ]);
});

test('1537 (2): nella Casa e nell\'agenda la rata 1 è «coperta dal tuo credito» (era «€ 0,00 · pagata») e la rata 2 dice i € 17,00', function () {
    $s = pcrRossi('2027-01-05');
    pcgEmetti($this, $s, [1, 2]);

    $casa = collect(pcgCasa($this, $s)['agenda'])->keyBy('data');
    expect($casa['2027-01-05']['dettaglio'])->toBe('coperta dal tuo credito')
        ->and($casa['2027-02-05']['dettaglio'])->toBe('€ 66,00 · da pagare · € 17,00 già scalati dal tuo credito');

    $agenda = collect($this->actingAs($s['condomino'])->get(route('user.eventi.index', ['condominio' => $s['c']->id, 'filtro' => 'rate', 'mesi' => 'tutti']))
        ->assertOk()->viewData('page')['props']['voci'])->keyBy('giorno');
    expect([$agenda['2027-01-05']['dettaglio'], $agenda['2027-01-05']['importo'], $agenda['2027-01-05']['segnalabile']])
        ->toBe(['Interno 1 · coperta dal tuo credito', 0, false])
        ->and([$agenda['2027-02-05']['dettaglio'], $agenda['2027-02-05']['importo'], $agenda['2027-02-05']['segnalabile']])
        ->toBe(['Interno 1 · € 17,00 già scalati dal tuo credito', 6600, true]);
    // «Da fare per te» chiede solo la rata 2, con i suoi € 66,00.
    expect(array_map(fn ($v) => $v['importo'], pcgCasa($this, $s)['da_fare']))->toBe([6600]);
});

test('1537 (2): il credito già nelle rate non è nel credito della pagina, che resta quello dello studio; la frase della compensazione non vale per lui', function (array $emesse) {
    $s = pcrRossi('2026-12-05');
    if ($emesse !== []) {
        pcgEmetti($this, $s, $emesse);
    }

    $p = pcgPosizione($this, $s);
    // Nessun credito «a tuo favore»: la pagina scrive «niente da compensare», non «si compensa con le prossime rate».
    expect([$p['riepilogo']['credito'], $p['riepilogo']['credito_netto'], $p['estratto']['credito']])->toBe([0, 0, 0])
        ->and([$p['adesso']['copre'], $p['adesso']['credito']])->toBe([null, 0]);
})->with([
    'nessuna rata emessa' => [[]],
    'la rata 1 emessa' => [[1]],
    'le rate 1 e 2 emesse' => [[1, 2]],
    'tutte emesse' => [[1, 2, 3]],
]);

test('1537 (2): con € 300,00 di credito avanzano € 51,00 sull\'ultima rata; la riga e la pagina dicono quelli (la riga non emessa diceva € 102,00)', function (array $emesse, string $ultima) {
    $s = pcrRossi('2026-12-05', -30000);
    pcgEmetti($this, $s, $emesse);

    $p = pcgPosizione($this, $s);
    expect(pcrRighe($this, $s))->toBe([
        'Rata 1' => [0, 0, 0, 0, 8300, 'pagata', null],
        'Rata 2' => [0, 0, 0, 0, 8300, 'pagata', null],
        // Coperta, e a credito di € 51,00: il credito che avanza.
        'Rata 3' => [0, 0, 0, 5100, 8300, $ultima, null],
    ])
        ->and([$p['riepilogo']['credito'], $p['estratto']['credito']])->toBe([5100, 5100]);
})->with([
    'l\'ultima non emessa' => [[1, 2], 'credito'],
    'tutte emesse' => [[1, 2, 3], 'credito'],
]);

test('1537 (2): ogni regola dei crediti, e i piani di prima, dicono la parte già scalata; la rata 0 resta com\'era', function (?array $crediti, string $metodo, int $saldo, array $attese) {
    $s = pcrRossi('2026-12-05', $saldo, $crediti, $metodo);
    pcgEmetti($this, $s, [1, 2, 3]);

    $righe = array_map(fn (array $r) => [$r[0], $r[3], $r[4]], pcrRighe($this, $s));
    expect($righe)->toBe($attese);
})->with([
    // [dovuto, credito, già dal credito di prima] per rata
    'Prima rata' => [['modo' => 'prima_rata'], 'rata_zero', -5000,
        ['Rata 1' => [3300, 0, 5000], 'Rata 2' => [8300, 0, 0], 'Rata 3' => [8300, 0, 0]]],
    'Una rata a scelta, oltre la rata' => [['modo' => 'rata', 'rata' => 2], 'rata_zero', -10000,
        ['Rata 1' => [8300, 0, 0], 'Rata 2' => [0, 1700, 8300], 'Rata 3' => [8300, 0, 0]]],
    'Tutte le rate in parti uguali' => [['modo' => 'tutte_rate'], 'rata_zero', -6000,
        ['Rata 1' => [6300, 0, 2000], 'Rata 2' => [6300, 0, 2000], 'Rata 3' => [6300, 0, 2000]]],
    'piano di prima, «Prima rata»' => [null, 'prima_rata', -5000,
        ['Rata 1' => [3300, 0, 5000], 'Rata 2' => [8300, 0, 0], 'Rata 3' => [8300, 0, 0]]],
    'piano di prima, «Tutte le rate»' => [null, 'tutte_rate', -6000,
        ['Rata 1' => [6300, 0, 2000], 'Rata 2' => [6300, 0, 2000], 'Rata 3' => [6300, 0, 2000]]],
    'la rata 0 a credito' => [['modo' => 'rata_zero'], 'rata_zero', -6000,
        ['Situazione a inizio gestione' => [0, 6000, 0], 'Rata 1' => [8300, 0, 0], 'Rata 2' => [8300, 0, 0], 'Rata 3' => [8300, 0, 0]]],
]);

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il credito del portale vale per gestione, come nello studio (1.13.0-beta.5, decisione 1554 (4)): il credito di una gestione copre solo le rate di
 * quella gestione. Lo studio non compensa da solo una gestione con l'altra (`CreditoService::nettoDellaPersona`, «decide l'amministratore»).
 *
 * - **Anna Rossi**: € 500,00 di credito sull'ordinaria e € 300,00 scaduti sui lavori della facciata. Il portale diceva «€ 200,00 a tuo favore, al netto
 *   dello scaduto», «il credito lo copre» e toglieva «Ho fatto il bonifico». Ora vede € 300,00 da pagare sui lavori, con «Ho fatto il bonifico», e il
 *   suo credito di € 500,00; il netto è € 500,00, gestione per gestione.
 * - **Una gestione sola**: gli stessi numeri di prima. Il credito di € 200,00 copre le due rate scadute da € 100,00: «lo copre», niente pulsanti, e il
 *   server rifiuta una segnalazione scritta a mano senza scrivere nessun compito (lente decide, R4).
 * - **Il credito che copre metà delle rate della sua gestione**: € 200,00 sull'ordinaria per quattro rate scadute da € 100,00, e € 500,00 sui lavori,
 *   che non hanno rate da pagare. «Ne copre una parte», con il nome della gestione; i pulsanti restano (decisione 1536) e le rate restano in «Da fare».
 * - **La Casa e l'agenda** (lente denaro, catena 6): la rata non ancora scaduta che il credito copre dice «coperta dal tuo credito» in tutte e due, per
 *   gestione.
 *
 * Le cifre tornano con l'estratto conto dello studio: da pagare meno credito del portale è «da versare» meno «credito disponibile». Cifre in centesimi.
 * Prefisso `pcg`.
 */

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

afterEach(function () {
    Carbon::setTestNow();
});

test('Anna: € 500,00 di credito sull\'ordinaria non coprono € 300,00 scaduti sui lavori; «Ho fatto il bonifico» resta, e le cifre tornano con l\'estratto', function () {
    $s = pcgAnna();
    $lavori = pcgLavori($this, $s, ['2026-09-05', '2026-10-05', '2026-11-05']);
    pcgConguaglio($s, $s['g']->id, -50000);

    $p = pcgPosizione($this, $s);

    expect([$p['riepilogo']['da_pagare'], $p['riepilogo']['scaduto'], $p['riepilogo']['credito']])->toBe([30000, 30000, 50000])
        // Il netto gestione per gestione: € 500,00 − € 0,00 sull'ordinaria, e niente sui lavori (max(0, € 0,00 − € 300,00)). Era € 200,00.
        ->and($p['riepilogo']['credito_netto'])->toBe(50000)
        // Lo studio: € 500,00 di credito sull'ordinaria e € 300,00 da versare sui lavori, non compensati.
        ->and($p['estratto'])->toBe(['credito' => 50000, 'da_versare' => 30000])
        ->and($p['riepilogo']['da_pagare'] - $p['riepilogo']['credito'])->toBe($p['estratto']['da_versare'] - $p['estratto']['credito'])
        // «Da pagare adesso»: le tre rate dei lavori, € 300,00; nessun credito le copre (era «tutto»), e ognuna chiede «Ho fatto il bonifico».
        ->and([$p['adesso']['totale'], $p['adesso']['copre'], $p['adesso']['credito']])->toBe([30000, null, 0])
        ->and(array_map(fn ($r) => [$r['gestione'], $r['residuo'], $r['segnalabile']], $p['adesso']['rate']))
        ->toBe(array_fill(0, 3, ['Lavori facciata · straordinaria', 10000, true]));

    // La Casa: le tre rate sono in «Da fare per te», con «Ho fatto il bonifico» (prima ne uscivano: il credito «copriva» lo scaduto). Dalla
    // 1.13.0-beta.6 (cifra unica, Coda 1054) una voce sola per il palazzo, con la cifra di serie: € 300,00, dalla scadenza più vecchia.
    $casa = pcgCasa($this, $s);
    expect(array_map(fn ($v) => [$v['giorno'], $v['importo'], collect($v['azioni'])->pluck('etichetta')->all()], $casa['da_fare']))->toBe([
        ['2026-09-05', 30000, ['portale.casa.azioni.come_pagare', 'portale.rate.segnala']],
    ]);

    // Il server accetta la segnalazione: è un bonifico vero, che il credito dell'ordinaria non paga.
    $this->actingAs($s['condomino'])->post(route('user.eventi.report_payment', pcgPromemoria($lavori['piano'], 1)))->assertSessionHasNoErrors();
    expect(pcgCompiti())->toBe(1);
});

test('una gestione sola dà i numeri di prima: € 200,00 di credito coprono le due rate scadute; il server rifiuta il bonifico scritto a mano, senza compito', function () {
    $s = pcgAnna();
    pcgEmetti($this, $s, [1, 2, 3]);
    pcgIncassa($this, $s, $s['v']->id, [1 => 10000], '2026-01-20');
    pcgConguaglio($s, $s['g']->id, -20000);

    $p = pcgPosizione($this, $s);

    expect([$p['riepilogo']['da_pagare'], $p['riepilogo']['scaduto'], $p['riepilogo']['credito'], $p['riepilogo']['credito_netto']])->toBe([20000, 20000, 20000, 0])
        ->and($p['estratto'])->toBe(['credito' => 0, 'da_versare' => 0])
        ->and([$p['adesso']['totale'], $p['adesso']['copre'], $p['adesso']['credito'], $p['adesso']['gestione']])->toBe([20000, 'tutto', 20000, null])
        ->and(array_column($p['adesso']['rate'], 'segnalabile'))->toBe([false, false])
        // Anche in «Tutte le rate» la rata coperta non chiede il bonifico.
        ->and($p['righe']->whereIn('numero', [2, 3])->pluck('segnalabile')->all())->toBe([false, false])
        ->and(pcgCasa($this, $s)['da_fare'])->toBe([]);

    // Una richiesta scritta a mano sulla rata 2, coperta dal credito: rifiutata, nessun compito, la rata resta com'era (lente decide, R4).
    $rata = pcgPromemoria($s['piano'], 2);
    $this->actingAs($s['condomino'])->post(route('user.eventi.report_payment', $rata))->assertSessionHasErrors('evento');
    expect(pcgCompiti())->toBe(0)
        ->and($rata->fresh()->meta['status'] ?? 'pending')->toBe('pending');
    // Anche con «usa il credito»: il credito della gestione copre già la rata, e lo studio lo compensa da sé.
    $this->actingAs($s['condomino'])->post(route('user.eventi.report_payment', $rata), ['intent_usa_credito' => true, 'credito_richiesto' => 1])
        ->assertSessionHasErrors('evento');
    expect(pcgCompiti())->toBe(0);
});

test('il credito dell\'ordinaria copre metà delle sue rate: «ne copre una parte» con il nome della gestione, i pulsanti restano, e il credito dei lavori non conta', function () {
    $s = pcgAnna();
    pcgEmetti($this, $s, [1, 2, 3, 4]);
    pcgConguaglio($s, $s['g']->id, -20000);
    $lavori = pcgLavori($this, $s, ['2027-02-05', '2027-03-05', '2027-04-05'], emetti: false);
    pcgConguaglio($s, $lavori['g']->id, -50000);

    $p = pcgPosizione($this, $s);

    expect([$p['riepilogo']['da_pagare'], $p['riepilogo']['scaduto'], $p['riepilogo']['credito']])->toBe([40000, 40000, 70000])
        // Gestione per gestione: max(0, € 200,00 − € 400,00) + max(0, € 500,00 − € 0,00). Era € 300,00 (€ 700,00 − € 400,00).
        ->and($p['riepilogo']['credito_netto'])->toBe(50000)
        // Lo studio: € 200,00 da versare sull'ordinaria (€ 400,00 − € 200,00), € 500,00 di credito sui lavori.
        ->and($p['estratto'])->toBe(['credito' => 50000, 'da_versare' => 20000])
        ->and($p['riepilogo']['da_pagare'] - $p['riepilogo']['credito'])->toBe($p['estratto']['da_versare'] - $p['estratto']['credito'])
        // Il credito che copre l'elenco è solo quello dell'ordinaria (era «tutto», con € 700,00).
        ->and([$p['adesso']['totale'], $p['adesso']['copre'], $p['adesso']['credito'], $p['adesso']['gestione']])->toBe([40000, 'parte', 20000, 'Ordinaria 2026'])
        // Il credito copre solo una parte delle rate della sua gestione: i pulsanti restano (decisione 1536).
        ->and(array_column($p['adesso']['rate'], 'segnalabile'))->toBe([true, true, true, true]);

    // La Casa: il credito dell'ordinaria non copre il suo scaduto, e le quattro rate restano in «Da fare per te» (1525 (2), per gestione). Dalla
    // 1.13.0-beta.6 (cifra unica) in una voce sola per il palazzo: € 400,00 meno € 200,00 del credito dell'ordinaria, che paga le due rate più
    // vecchie; il badge dice la più vecchia che chiede un versamento, quella del 05/03.
    expect(array_map(fn ($v) => [$v['giorno'], $v['stato'], $v['importo']], pcgCasa($this, $s)['da_fare']))
        ->toBe([['2026-03-05', 'scaduta', 20000]]);

    // Il server accetta la segnalazione di una delle quattro.
    $this->actingAs($s['condomino'])->post(route('user.eventi.report_payment', pcgPromemoria($s['piano'], 1)))->assertSessionHasNoErrors();
    expect(pcgCompiti())->toBe(1);
});

test('la rata non ancora scaduta coperta dal credito dice «coperta dal tuo credito» nella Casa come nell\'agenda, e non è in «Da fare per te»', function () {
    // Due rate da € 600,00: la prima scaduta il 05/12, la seconda entro il 05/01/2027; € 1.200,00 di credito le coprono tutte e due.
    $s = pcgAnna('2026-12-05', 2);
    pcgEmetti($this, $s, [1, 2]);
    pcgConguaglio($s, $s['g']->id, -120000);

    $agenda = collect(pcgAgenda($this, $s))->keyBy('giorno');
    $casa = pcgCasa($this, $s);
    $nellaCasa = collect($casa['agenda'])->keyBy('data');

    expect([$agenda['2027-01-05']['coperta'], $agenda['2027-01-05']['segnalabile']])->toBe([true, false])
        ->and($agenda['2027-01-05']['dettaglio'])->toBe('Interno 1 · coperta dal tuo credito')
        // Era «€ 600,00 · da pagare».
        ->and($nellaCasa['2027-01-05']['dettaglio'])->toBe('€ 600,00 · coperta dal tuo credito')
        // Prima la rata di gennaio restava in «Da fare per te» con «Ho fatto il bonifico», che il server adesso rifiuta.
        ->and($casa['da_fare'])->toBe([]);
});

test('per gestione: la rata dell\'ordinaria coperta dal suo credito è «coperta» nella Casa e nell\'agenda, le rate dei lavori no', function () {
    // L'ordinaria: la rata 2 da € 600,00, entro il 05/01/2027, emessa; € 700,00 di credito sull'ordinaria. I lavori: tre rate scadute da € 100,00,
    // nessun credito.
    $s = pcgAnna('2026-12-05', 2);
    pcgEmetti($this, $s, [2]);
    pcgConguaglio($s, $s['g']->id, -70000);
    $lavori = pcgLavori($this, $s, ['2026-09-05', '2026-10-05', '2026-11-05']);

    $p = pcgPosizione($this, $s);
    $agenda = collect(pcgAgenda($this, $s))->keyBy('giorno');
    $casa = pcgCasa($this, $s);

    // Dalla 1.13.0-beta.6 (cifra unica, 1611 (1)) «Da pagare adesso» sono le scadute e il prossimo giorno con qualcosa da versare: la rata coperta
    // del 05/01 non è il «prossimo giorno» (non c'è niente da versare) e resta in «Tutte le rate» e nell'agenda, «coperta dal tuo credito». Prima
    // era nell'elenco con € 600,00 e la frase del credito «ne copre una parte».
    expect([$p['adesso']['totale'], $p['adesso']['copre'], $p['adesso']['credito'], $p['adesso']['gestione']])->toBe([30000, null, 0, null])
        ->and(array_map(fn ($r) => [$r['scadenza'], $r['segnalabile']], $p['adesso']['rate']))
        ->toBe([['2026-09-05', true], ['2026-10-05', true], ['2026-11-05', true]])
        ->and($agenda->map(fn ($v) => [$v['coperta'], $v['segnalabile']])->all())->toBe([
            '2026-09-05' => [false, true], '2026-10-05' => [false, true], '2026-11-05' => [false, true], '2027-01-05' => [true, false],
        ])
        ->and(collect($casa['agenda'])->keyBy('data')['2027-01-05']['dettaglio'])->toBe('€ 600,00 · coperta dal tuo credito')
        // In «Da fare per te» le tre rate dei lavori, non quella coperta: una voce sola per il palazzo, € 300,00 (cifra unica).
        ->and(array_map(fn ($v) => [$v['giorno'], $v['importo']], $casa['da_fare']))->toBe([['2026-09-05', 30000]]);

    // Il server: rifiuta la rata coperta, accetta quella dei lavori.
    $this->actingAs($s['condomino'])->post(route('user.eventi.report_payment', pcgPromemoria($s['piano'], 2)))->assertSessionHasErrors('evento');
    expect(pcgCompiti())->toBe(0);
    $this->actingAs($s['condomino'])->post(route('user.eventi.report_payment', pcgPromemoria($lavori['piano'], 1)))->assertSessionHasNoErrors();
    expect(pcgCompiti())->toBe(1);
});

test('la finestra della rata: il promemoria della rata coperta porta `coperta` dal server, in «La mia posizione» e nell\'agenda; le altre no', function () {
    // Il caso di prima: la rata 2 dell'ordinaria da € 600,00 coperta da € 700,00 sull'ordinaria; i lavori, tre rate scadute senza credito.
    $s = pcgAnna('2026-12-05', 2);
    pcgEmetti($this, $s, [2]);
    pcgConguaglio($s, $s['g']->id, -70000);
    pcgLavori($this, $s, ['2026-09-05', '2026-10-05', '2026-11-05']);

    $p = pcgPosizione($this, $s);
    $agenda = collect(pcgAgenda($this, $s))->keyBy('giorno');
    $nellaPosizione = $p['righe']->keyBy('scadenza');

    // Due gestioni nel palazzo: la frase nomina quella del credito.
    expect($nellaPosizione['2027-01-05']['promemoria']['coperta'])->toBe(['credito' => 70000, 'gestione' => 'Ordinaria 2026'])
        ->and($agenda['2027-01-05']['promemoria']['coperta'])->toBe(['credito' => 70000, 'gestione' => 'Ordinaria 2026'])
        // Le rate dei lavori non sono coperte: la finestra resta con i suoi pulsanti.
        ->and($nellaPosizione['2026-09-05']['promemoria'])->not->toHaveKey('coperta')
        ->and($agenda['2026-09-05']['promemoria'])->not->toHaveKey('coperta');
});

test('la finestra della rata, una gestione sola: `coperta` con il credito e senza il nome della gestione', function () {
    $s = pcgAnna('2026-12-05', 2);
    pcgEmetti($this, $s, [1, 2]);
    pcgConguaglio($s, $s['g']->id, -120000);

    $nellaPosizione = pcgPosizione($this, $s)['righe']->keyBy('scadenza');
    $agenda = collect(pcgAgenda($this, $s))->keyBy('giorno');

    expect($nellaPosizione['2026-12-05']['promemoria']['coperta'])->toBe(['credito' => 120000, 'gestione' => null])
        ->and($nellaPosizione['2027-01-05']['promemoria']['coperta'])->toBe(['credito' => 120000, 'gestione' => null])
        ->and($agenda['2027-01-05']['promemoria']['coperta'])->toBe(['credito' => 120000, 'gestione' => null]);
});

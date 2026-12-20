<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il credito di una gestione si confronta con tutte le sue rate emesse e non pagate, non solo con quelle di «Da pagare adesso» (1.13.0-beta.5,
 * decisione 1556, dalla lente denaro del secondo giro, R1 e R2). Se le copre tutte, nessuna chiede «Ho fatto il bonifico», nell'agenda, nella Casa e
 * nel server; se ne copre solo una parte, i pulsanti restano su tutte (1536): decide lo studio quando usarlo.
 *
 * Il caso: Anna Rossi, via Roma, 17/12/2026. Ordinaria con tre rate da € 400,00 (05/12, 05/01, 05/02); lavori con L1 (06/12) e L2 (05/03) da € 100,00.
 * Con € 2.500,00 di credito sui lavori L1 e L2 sono coperte tutte e due: prima la L2 chiedeva il bonifico, perché fra le rate da pagare adesso c'è
 * una sola rata non scaduta per palazzo, la rata 3 dell'ordinaria. Con € 150,00 nessuna delle due. La Casa chiama la rata «Rata L2», come l'agenda.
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
afterEach(fn () => Carbon::setTestNow());

function ldAgendaTutta($t, array $s)
{
    return collect($t->actingAs($s['condomino'])->get(route('user.eventi.index', ['condominio' => $s['c']->id, 'filtro' => 'rate', 'mesi' => 'tutti']))
        ->assertOk()->viewData('page')['props']['voci'])->where('tipo', 'rata')->values();
}

function ldPosRighe($t, array $s): array
{
    $props = $t->actingAs($s['condomino'])->get(route('user.posizione', ['condominio' => $s['c']->id]))->assertOk()->viewData('page')['props'];

    return collect($props['posizione']['unita'])->flatMap(fn ($u) => $u['rate'])->values()->all();
}

/** Anna: ordinaria rate da € 400,00 (05/12, 05/01, 05/02), lavori L1 06/12 e L2 05/03 da € 100,00 con € 2.500,00 di credito sui lavori. */
function ldAnnaAgenda($t): array
{
    $s = pcgAnna('2026-12-05', 3);
    pcgEmetti($t, $s, [1, 2, 3]);
    pcgIncassa($t, $s, $s['v']->id, [1 => 1234, 2 => 40000, 3 => 5055], '2026-12-10');
    $l = pcgLavori($t, $s, ['2026-12-06', '2027-03-05']);
    pcgConguaglio($s, $l['g']->id, -250000);

    return [$s, $l];
}

test('catena 6: cifra e stato delle rate nell\'agenda e nella Casa = quelli di «La mia posizione» (scaduta in parte, versata tutta, parziale)', function () {
    [$s] = ldAnnaAgenda($this);
    $agenda = ldAgendaTutta($this, $s)->keyBy('giorno');
    $pos = collect(ldPosRighe($this, $s))->keyBy('scadenza');

    // la scaduta in parte: il resto, non l'importo intero
    expect([$agenda['2026-12-05']['importo'], $agenda['2026-12-05']['stato_rata']])->toBe([$pos['2026-12-05']['residuo'], 'scaduta'])->toBe([38766, 'scaduta']);
    // versata tutta: «Pagata», la cifra è quella della rata, nessun pulsante
    expect([$agenda['2027-01-05']['importo'], $agenda['2027-01-05']['stato_rata'], $agenda['2027-01-05']['dettaglio'], $agenda['2027-01-05']['segnalabile']])
        ->toBe([40000, null, 'Interno 1 · pagata', false]);
    // parziale
    expect([$agenda['2027-02-05']['importo'], $agenda['2027-02-05']['stato_rata']])->toBe([$pos['2027-02-05']['residuo'], 'parziale'])->toBe([34945, 'parziale']);
    // la rata coperta dal credito della sua gestione è «Dettaglio»: nessun pulsante, frase della copertura
    expect([$agenda['2026-12-06']['coperta'], $agenda['2026-12-06']['segnalabile'], $agenda['2026-12-06']['dettaglio']])->toBe([true, false, 'Interno 1 · coperta dal tuo credito']);
    $casa = collect(pcgCasa($this, $s)['agenda'])->keyBy('data');
    expect($casa['2027-01-05']['dettaglio'])->toBe('€ 400,00 · pagata')->and($casa['2027-02-05']['dettaglio'])->toBe('€ 349,45 · pagata in parte');
});

test('catena 6 / 1554 (4): la seconda rata dei lavori (L2, 05/03) è coperta dal credito dei lavori (€ 2.500,00 per € 200,00) come la prima: agenda, Casa e server', function () {
    [$s, $l] = ldAnnaAgenda($this);
    $agenda = ldAgendaTutta($this, $s)->keyBy('giorno');
    $casa = collect(pcgCasa($this, $s)['agenda'])->keyBy('data');

    // La prima dei lavori lo è.
    expect($agenda['2026-12-06']['coperta'])->toBeTrue();
    // La seconda no: non è fra «le rate da pagare adesso» (la prossima non scaduta del palazzo è la rata 3 dell'ordinaria).
    expect($agenda['2027-03-05']['coperta'])->toBeTrue()
        ->and($agenda['2027-03-05']['segnalabile'])->toBeFalse()
        ->and($casa['2027-03-05']['dettaglio'])->toBe('€ 100,00 · coperta dal tuo credito');
    $this->actingAs($s['condomino'])->post(route('user.eventi.report_payment', pcgPromemoria($l['piano'], 2)))->assertSessionHasErrors('evento');
    expect(pcgCompiti())->toBe(0);
});

test('catena 6 (basso): la rata L2 dei lavori ha lo stesso nome nell\'agenda, in «La mia posizione» e nella Casa', function () {
    [$s] = ldAnnaAgenda($this);
    $agenda = ldAgendaTutta($this, $s)->keyBy('giorno');
    $casa = collect(pcgCasa($this, $s)['agenda'])->keyBy('data');
    $pos = collect(ldPosRighe($this, $s))->keyBy('scadenza');

    // «La mia posizione» scrive «Rata » con la sigla della rata.
    expect($pos['2027-03-05']['sigla'])->toBe('L2');
    expect($agenda['2027-03-05']['titolo'])->toContain('Rata L2')
        ->and($casa['2027-03-05']['titolo'])->toContain('Rata L2');
});

test('1556: con € 150,00 di credito sui lavori e € 200,00 di rate dei lavori emesse, nessuna è coperta e i pulsanti restano su tutte e due', function () {
    $s = pcgAnna('2026-12-05', 3);
    pcgEmetti($this, $s, [1, 2, 3]);
    pcgIncassa($this, $s, $s['v']->id, [1 => 1234, 2 => 40000, 3 => 5055], '2026-12-10');
    $l = pcgLavori($this, $s, ['2026-12-06', '2027-03-05']);
    pcgConguaglio($s, $l['g']->id, -15000);

    $agenda = ldAgendaTutta($this, $s)->keyBy('giorno');
    // Prima la L1, unica dei lavori fra le rate da pagare adesso, era coperta: € 150,00 bastano per lei, non per le due.
    expect([$agenda['2026-12-06']['coperta'], $agenda['2026-12-06']['segnalabile']])->toBe([false, true])
        ->and([$agenda['2027-03-05']['coperta'], $agenda['2027-03-05']['segnalabile']])->toBe([false, true]);
    $p = pcgPosizione($this, $s);
    expect($p['adesso']['copre'])->toBe('parte')
        ->and(collect($p['adesso']['rate'])->firstWhere('scadenza', '2026-12-06')['segnalabile'])->toBeTrue();
});

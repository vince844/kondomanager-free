<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il punto della linea del tempo della Casa e di «La mia posizione» prende il colore della rata più grave del giorno (1.13.0-beta.5, decisione 1555 (2),
 * che cambia la «meno pagata» della 1508): scaduta, poi pagata in parte, poi da pagare, poi non ancora richiesta. Il caso: il 05/05 Anna Rossi ha la
 * rata 5 dell'ordinaria scaduta, con € 90,00 versati su € 100,00, e la rata S1 dei lavori della facciata non ancora richiesta. Il punto era grigio
 * (`non_emessa`, la meno pagata) e la scaduta non si vedeva; ora è rosso (`scaduta`). In un giorno con qualcosa da pagare la cifra conta solo le rate
 * già richieste (1.13.0-beta.6, decisione 1672). Cifre in centesimi. Prefisso `pdl`.
 */

use App\Support\Portale\PosizioneDelPortale;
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

/** Una rata della lettura, scritta a mano come la manda `PosizioneDelPortale::insieme()`. */
function pdlRata(int $id, string $giorno, string $stato, int $dovuto, int $versato, int $piano = 1): array
{
    return ['rata_id' => $id, 'numero' => $id, 'titolo' => 'Rata ' . $id, 'sigla' => 'R' . $id, 'scadenza' => $giorno, 'piano_id' => $piano, 'gestione_id' => $piano,
        'pregresso' => false, 'emessa' => $stato !== 'non_emessa', 'dovuto' => $dovuto, 'versato' => $versato,
        'residuo' => in_array($stato, ['pagata', 'credito'], true) ? 0 : $dovuto - $versato, 'credito' => 0, 'scaduta' => $stato === 'scaduta', 'segnalazione' => null,
        'promemoria' => null, 'segnalabile' => false, 'stato' => $stato, 'pagata_il' => $stato === 'pagata' ? $giorno : null];
}

/** Il punto di un giorno con queste rate. */
function pdlTutto(array ...$rate): array
{
    $lettura = ['riepilogo' => ['alla' => '2026-12-17'], 'insieme' => $rate, 'righe' => [],
        'info_piani' => [1 => ['nome' => 'Ordinaria 2026', 'principale' => true], 2 => ['nome' => 'Lavori facciata', 'principale' => false]]];

    return PosizioneDelPortale::rateDelGrafico($lettura)[0];
}

/** Lo stato del punto di un giorno con queste rate. */
function pdlPunto(array ...$rate): string
{
    return pdlTutto(...$rate)['stato'];
}

/** La cifra e il versato del punto, e quante rate ha il cassetto. */
function pdlCifre(array ...$rate): array
{
    $punto = pdlTutto(...$rate);

    return [$punto['importo'], $punto['versato'], count($punto['parti'])];
}

test('l\'ordine della gravità: scaduta, pagata in parte, da pagare, non ancora richiesta; «pagata» solo se lo sono tutte', function () {
    // Il caso di Anna: la scaduta con € 90,00 versati su € 100,00 è più pagata della S1, ma è più grave. Era `non_emessa`.
    expect(pdlPunto(pdlRata(1, '2026-05-05', 'scaduta', 10000, 9000), pdlRata(2, '2026-05-05', 'non_emessa', 2500, 0, 2)))->toBe('scaduta')
        // La pagata in parte prima della da pagare, anche se è più pagata (€ 90,00 su € 100,00 contro € 0,00 su € 25,00). Lo stesso colore, l'ambra.
        ->and(pdlPunto(pdlRata(1, '2027-02-05', 'da_pagare', 2500, 0, 2), pdlRata(2, '2027-02-05', 'parziale', 10000, 9000)))->toBe('parziale')
        // La da pagare prima della non ancora richiesta: era `non_emessa`.
        ->and(pdlPunto(pdlRata(1, '2027-02-05', 'da_pagare', 10000, 0), pdlRata(2, '2027-02-05', 'non_emessa', 2500, 0, 2)))->toBe('da_pagare')
        // Una pagata e una non richiesta: grigio, come il 05/01 di Cecilia (1533 (5)).
        ->and(pdlPunto(pdlRata(1, '2026-01-05', 'pagata', 10000, 10000), pdlRata(2, '2026-01-05', 'non_emessa', 2500, 662, 2)))->toBe('non_emessa')
        ->and(pdlPunto(pdlRata(1, '2026-01-05', 'pagata', 10000, 10000), pdlRata(2, '2026-01-05', 'pagata', 2500, 2500, 2)))->toBe('pagata');
});

test('la cifra di un giorno con qualcosa da pagare conta solo le rate già richieste, e il cassetto le ha tutte', function () {
    // Il 05/01 di Cecilia: la P2 da € 60,00 richiesta e la rata 3 da € 120,00 non ancora emessa. Il punto diceva € 180,00.
    expect(pdlCifre(pdlRata(2, '2027-01-05', 'da_pagare', 6000, 0, 2), pdlRata(3, '2027-01-05', 'non_emessa', 12000, 0)))->toBe([6000, 0, 2])
        // Anche il versato della rata non richiesta resta fuori: l'arco verde è di ciò che è nella cifra.
        ->and(pdlCifre(pdlRata(1, '2026-05-05', 'scaduta', 10000, 9000), pdlRata(2, '2026-05-05', 'non_emessa', 2500, 662, 2)))->toBe([10000, 9000, 2])
        // La pagata è già richiesta: resta nella cifra accanto alla da pagare.
        ->and(pdlCifre(pdlRata(1, '2027-02-05', 'pagata', 10000, 10000), pdlRata(2, '2027-02-05', 'da_pagare', 2500, 0, 2), pdlRata(3, '2027-02-05', 'non_emessa', 700, 0, 2)))
        ->toBe([12500, 10000, 3])
        // Il giorno grigio, niente da pagare, conta tutto come prima.
        ->and(pdlCifre(pdlRata(1, '2026-01-05', 'pagata', 10000, 10000), pdlRata(2, '2026-01-05', 'non_emessa', 2500, 662, 2)))->toBe([12500, 10662, 2])
        ->and(pdlCifre(pdlRata(1, '2027-03-05', 'non_emessa', 10000, 0), pdlRata(2, '2027-03-05', 'non_emessa', 2500, 0, 2)))->toBe([12500, 0, 2]);
});

test('Anna nel portale: il 05/05 il punto è rosso nella Casa e in «La mia posizione», e il cassetto mostra le due rate', function () {
    $s = pcgAnna();
    pcgEmetti($this, $s, [1, 2, 3, 4, 5]);
    pcgIncassa($this, $s, $s['v']->id, [1 => 10000, 2 => 10000, 3 => 10000, 4 => 10000, 5 => 9000], '2026-05-01');
    pcgLavori($this, $s, ['2026-05-05', '2026-06-05'], emetti: false);

    $casa = collect($this->actingAs($s['condomino'])->get(route('user.dashboard'))->assertOk()->viewData('page')['props']['rate_grafico'])->keyBy('giorno');
    $posizione = collect($this->actingAs($s['condomino'])->get(route('user.posizione', ['condominio' => $s['c']->id]))->assertOk()
        ->viewData('page')['props']['posizione']['rate_grafico'])->keyBy('giorno');

    expect([$casa['2026-05-05']['stato'], $casa['2026-05-05']['importo'], $casa['2026-05-05']['versato']])->toBe(['scaduta', 10000, 9000])
        ->and(array_map(fn ($p) => [$p['stato'], $p['residuo']], $casa['2026-05-05']['parti']))->toBe([['non_emessa', 10000], ['scaduta', 1000]])
        ->and($posizione['2026-05-05']['stato'])->toBe('scaduta')
        // Il giorno dopo: la rata 6 non emessa e la S2 non richiesta, grigio come prima.
        ->and($casa['2026-06-05']['stato'])->toBe('non_emessa');
});

test('il caso di Cecilia: i punti da pagare della linea fanno la cifra del bonifico, e la Casa dice quanto è già scaduto (decisione 1672)', function () {
    // Le rate 1 e 2 dell'ordinaria scadute il 05/10 e il 05/11; il 05/01 scadono la S1 dei lavori, richiesta, e la rata 4 dell'ordinaria, non ancora emessa.
    $s = pcgAnna('2026-10-05');
    pcgEmetti($this, $s, [1, 2]);
    pcgLavori($this, $s, ['2027-01-05', '2027-02-05'], emetti: false);
    $lavori = App\Models\Gestionale\PianoRate::where('nome', 'Lavori facciata')->firstOrFail();
    $this->actingAs($this->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $lavori]), [
        'rate_ids' => [(int) DB::table('rate')->where('piano_rate_id', $lavori->id)->where('numero_rata', 1)->value('id')], 'data_emissione' => '2026-01-02', 'invia_notifiche' => true,
    ])->assertSessionHasNoErrors();

    $casa = $this->actingAs($s['condomino'])->get(route('user.dashboard'))->assertOk()->viewData('page')['props'];
    $punti = collect($casa['rate_grafico'])->keyBy('giorno');
    $voce = collect($casa['da_fare'])->firstWhere('bonifico', 'palazzo');

    expect([$punti['2027-01-05']['stato'], $punti['2027-01-05']['importo'], count($punti['2027-01-05']['parti'])])->toBe(['da_pagare', 10000, 2])
        ->and($punti->whereIn('stato', ['scaduta', 'parziale', 'da_pagare'])->sum(fn ($p) => $p['importo'] - $p['versato']))->toBe(30000)
        ->and([$voce['importo'], $voce['stato'], $voce['spaccato']])->toBe([30000, 'scaduta', ['scaduto' => 20000, 'resto' => 10000, 'entro' => '2027-01-05']]);
});

test('lo spaccato c\'è solo con una parte scaduta e una no', function () {
    $s = pcgAnna('2026-10-05');
    pcgEmetti($this, $s, [1, 2]);
    $soloScadute = collect(pcgCasa($this, $s)['da_fare'])->firstWhere('bonifico', 'palazzo');

    expect([$soloScadute['titolo'], $soloScadute['importo'], $soloScadute['spaccato']])->toBe(['Da versare', 20000, null]);

    pcgIncassa($this, $s, $s['v']->id, [1 => 10000, 2 => 10000]);
    pcgEmetti($this, $s, [4]);
    $soloDaScadere = collect(pcgCasa($this, $s)['da_fare'])->firstWhere('bonifico', 'palazzo');

    expect([$soloDaScadere['titolo'], $soloDaScadere['importo'], $soloDaScadere['spaccato']])->toBe(['Da versare entro il 05/01', 10000, null]);
});

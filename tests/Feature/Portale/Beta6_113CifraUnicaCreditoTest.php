<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La cifra unica del portale: la regola della cifra e il credito (1.13.0-beta.6, Coda 1054, decisioni 1316, 1318, 1537 e 1611).
 *
 * Anna Rossi, il 17/12/2026, ha due gestioni nello stesso palazzo: l'ordinaria, con le rate da € 100,00 del 05/01 e del 05/02/2027, e i lavori della
 * facciata, con le rate da € 100,00 dello stesso 05/01 e del 05/02. Tutte emesse.
 *
 * - **La regola (1611 (1))**: le scadute e **tutte** le rate del prossimo giorno di scadenza. Prima «la prossima» era una rata sola e i lavori del
 *   05/01 restavano fuori: Anna faceva un bonifico da € 200,00 e lo segnalava due volte. Ora il bonifico del palazzo ha € 200,00, 2 rate, entro il
 *   05/01; le rate del 05/02 si possono aggiungere.
 * - **Il credito (1611 (2), 30.11)**: € 50,00 di credito sull'ordinaria pagano € 50,00 della rata dell'ordinaria, non i lavori: € 150,00.
 * - **In verifica**: una rata già segnalata resta nell'elenco ma non nella cifra.
 * - **Coperta (1536)**: una rata che il credito della sua gestione copre tutta non è nella cifra, e non fa il «prossimo giorno».
 * - **La Casa**: una voce per palazzo con la cifra, e «Ho fatto il bonifico» porta alla finestra (`?bonifico=palazzo`).
 * - **La causale**: «Anna Rossi, int. 1, rate 1 e …», al massimo 140 caratteri con «e altre N».
 *
 * Cifre in centesimi. Prefisso `cuc`.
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

/** Anna, con l'ordinaria (rate 1 e 2 del 05/01 e del 05/02/2027) e i lavori (le due rate negli stessi giorni), tutte emesse. */
function cucAnna($test): array
{
    $s = pcgAnna('2027-01-05', 12);
    pcgEmetti($test, $s, [1, 2]);
    $s['lavori'] = pcgLavori($test, $s, ['2027-01-05', '2027-02-05']);

    return $s;
}

/** Le props di «La mia posizione» di Anna. */
function cucPagina($test, array $s, array $query = []): array
{
    return $test->actingAs($s['condomino'])->get(route('user.posizione', ['condominio' => $s['c']->id] + $query))->assertOk()->viewData('page')['props'];
}

test('la regola: le due gestioni del 05/01 in un bonifico solo, € 200,00, 2 rate; le rate del 05/02 si possono aggiungere', function () {
    $s = cucAnna($this);
    $p = cucPagina($this, $s)['posizione'];
    $b = $p['bonifici'][0];

    expect([$b['chiave'], $b['a_parte'], $b['entro'], $b['cifra'], $b['numero_rate']])->toBe(['palazzo', false, '2027-01-05', 20000, 2])
        ->and(array_map(fn ($r) => [$r['scadenza'], $r['gestione'], $r['da_versare'], $r['di_serie'], $r['segnalabile']], $b['rate']))->toBe([
            ['2027-01-05', 'Ordinaria 2026', 10000, true, true],
            ['2027-01-05', 'Lavori facciata · straordinaria', 10000, true, true],
            ['2027-02-05', 'Ordinaria 2026', 10000, false, true],
            ['2027-02-05', 'Lavori facciata · straordinaria', 10000, false, true],
        ])
        // La chiave di ogni rata è il promemoria: quella che la finestra manda al server.
        ->and($b['rate'][0]['chiave'])->toBe((int) pcgPromemoria($s['piano'], 1)->id)
        ->and($b['rate'][1]['chiave'])->toBe((int) pcgPromemoria($s['lavori']['piano'], 1)->id)
        // «Da pagare adesso» ha le stesse due rate e la stessa cifra.
        ->and([$p['da_pagare_adesso']['cifra'], $p['da_pagare_adesso']['entro'], $p['da_pagare_adesso']['numero_rate']])->toBe([20000, '2027-01-05', 2])
        ->and(array_column($p['da_pagare_adesso']['rate'], 'scadenza'))->toBe(['2027-01-05', '2027-01-05'])
        // La causale è quella delle rate di serie, con i pezzi per la finestra.
        ->and($b['causale']['nome'])->toBe('Anna Rossi')
        ->and($b['causale']['testo'])->toStartWith('Anna Rossi, int. 1, rate 1 e ')
        ->and($p['come_pagare'])->toBeNull();
});

test('il credito dell\'ordinaria paga la sua rata, non i lavori: € 50,00 di credito, la cifra è € 150,00', function () {
    $s = cucAnna($this);
    pcgConguaglio($s, $s['g']->id, -5000);
    $p = cucPagina($this, $s)['posizione'];
    $b = $p['bonifici'][0];

    expect([$b['cifra'], $b['numero_rate']])->toBe([15000, 2])
        ->and(array_map(fn ($r) => [$r['gestione'], $r['residuo'], $r['dal_credito_ora'], $r['da_versare']], array_slice($b['rate'], 0, 2)))->toBe([
            ['Ordinaria 2026', 10000, 5000, 5000],
            ['Lavori facciata · straordinaria', 10000, 0, 10000],
        ])
        ->and([$p['da_pagare_adesso']['cifra'], $p['da_pagare_adesso']['dal_credito_ora']])->toBe([15000, 5000]);
});

test('una rata già segnalata resta nell\'elenco, ma non nella cifra; il bonifico in verifica ha la cifra e il giorno', function () {
    $s = cucAnna($this);
    $ordinaria = pcgPromemoria($s['piano'], 1);
    $lavori = pcgPromemoria($s['lavori']['piano'], 1);
    $this->actingAs($s['condomino'])->post(route('user.posizione.bonifico'), ['condominio' => $s['c']->id, 'promemoria' => [$ordinaria->id, $lavori->id], 'importo' => 20000])
        ->assertSessionHasNoErrors();
    $p = cucPagina($this, $s)['posizione'];
    $b = $p['bonifici'][0];

    expect([$b['cifra'], $b['numero_rate'], $b['entro']])->toBe([0, 0, '2027-01-05'])
        ->and($b['in_verifica'])->toBe([['importo' => 20000, 'giorno' => '2026-12-17', 'numero_rate' => 2, 'credito' => false, 'dal_credito' => 0, 'rate' => []]])
        ->and(array_map(fn ($r) => [$r['segnalazione'], $r['di_serie'], $r['segnalabile']], array_slice($b['rate'], 0, 2)))
        ->toBe([['in_verifica', false, false], ['in_verifica', false, false]])
        // «Da pagare adesso» le tiene, con la segnalazione: «Il bonifico di € 200,00 del 17/12 è in verifica».
        ->and(array_column($p['da_pagare_adesso']['rate'], 'segnalazione'))->toBe(['in_verifica', 'in_verifica'])
        ->and($p['da_pagare_adesso']['in_verifica'])->toBe([['importo' => 20000, 'giorno' => '2026-12-17', 'numero_rate' => 2, 'credito' => false, 'dal_credito' => 0, 'rate' => []]])
        // La Casa non ha voci da pagare: la cifra è zero.
        ->and(pcgCasa($this, $s)['da_fare'])->toBe([]);
});

test('una rata coperta dal credito della sua gestione non è nella cifra, e non fa il «prossimo giorno»', function () {
    // Solo l'ordinaria, € 250,00 di credito: copre tutte e due le rate (€ 200,00). I lavori del 05/02 restano.
    $s = pcgAnna('2027-01-05', 12);
    pcgEmetti($this, $s, [1, 2]);
    $lavori = pcgLavori($this, $s, ['2027-02-05']);
    pcgConguaglio($s, $s['g']->id, -25000);
    $b = cucPagina($this, $s)['posizione']['bonifici'][0];

    expect([$b['entro'], $b['cifra'], $b['numero_rate']])->toBe(['2027-02-05', 10000, 1])
        ->and(array_map(fn ($r) => [$r['scadenza'], $r['gestione'], $r['coperta'], $r['di_serie'], $r['segnalabile']], $b['rate']))->toBe([
            ['2027-01-05', 'Ordinaria 2026', true, false, false],
            // Nello stesso giorno, prima il numero più basso: la rata 1 dei lavori, poi la 2 dell'ordinaria.
            ['2027-02-05', 'Lavori facciata · straordinaria', false, true, true],
            ['2027-02-05', 'Ordinaria 2026', true, false, false],
        ]);
});

test('la Casa: una voce per il palazzo con la cifra, e «Ho fatto il bonifico» apre la finestra del bonifico del palazzo', function () {
    $s = cucAnna($this);
    $voci = pcgCasa($this, $s)['da_fare'];

    expect($voci)->toHaveCount(1)
        ->and([$voci[0]['titolo'], $voci[0]['importo'], $voci[0]['stato'], $voci[0]['giorno'], $voci[0]['bonifico']])->toBe(['Da versare entro il 05/01', 20000, 'da_pagare', '2027-01-05', 'palazzo'])
        ->and($voci[0]['testo'])->toEndWith('in un bonifico solo.')
        ->and(collect($voci[0]['azioni'])->firstWhere('etichetta', 'portale.rate.segnala')['href'])
        ->toBe(route('user.posizione', ['condominio' => $s['c']->id, 'bonifico' => 'palazzo']));

    // La pagina che arriva da lì apre la finestra; con l'id di un promemoria, la finestra con quella rata sola.
    $lavori = pcgPromemoria($s['lavori']['piano'], 2);
    expect(cucPagina($this, $s, ['bonifico' => 'palazzo'])['posizione']['apri_bonifico'])->toBe(['chiave' => 'palazzo', 'promemoria' => null])
        ->and(cucPagina($this, $s, ['bonifico' => (string) $lavori->id])['posizione']['apri_bonifico'])->toBe(['chiave' => 'palazzo', 'promemoria' => (int) $lavori->id])
        ->and(cucPagina($this, $s, ['bonifico' => 'qualcosa'])['posizione']['apri_bonifico'])->toBeNull()
        ->and(cucPagina($this, $s)['posizione']['apri_bonifico'])->toBeNull();
});

test('la causale: nome, interni e sigle; oltre 140 caratteri le ultime sigle diventano «e altre N»', function () {
    expect(PosizioneDelPortale::testoDellaCausale('Mario Rossi', ['8', '12'], ['1', 'R3']))->toBe('Mario Rossi, int. 8 e 12, rate 1 e R3')
        ->and(PosizioneDelPortale::testoDellaCausale('Mario Rossi', ['8'], ['F2']))->toBe('Mario Rossi, int. 8, rata F2')
        ->and(PosizioneDelPortale::testoDellaCausale('Condominio Via Roma', [], ['situazione a inizio gestione']))->toBe('Condominio Via Roma, rata situazione a inizio gestione');

    $sigle = array_map(fn ($n) => 'A' . $n, range(1, 40));
    $lunga = PosizioneDelPortale::testoDellaCausale('Mario Rossi', ['8', '12'], $sigle);
    expect(mb_strlen($lunga))->toBeLessThanOrEqual(140)
        ->and($lunga)->toStartWith('Mario Rossi, int. 8 e 12, rate A1, A2, ')
        ->and($lunga)->toMatch('/ e altre \d+$/');
});

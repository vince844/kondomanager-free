<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2 (S02, decisione 1105): la pagina dei saldi mostra anche l'esercizio terminato, in lettura e correzione.
 *
 * Il caso (laboratorio, K44): il saldo iniziale 2026 di Rossi è € 320,00; il 10/02/2027, con il 2026 terminato e il 2027 in corso, si scopre che era
 * € 230,00. La pagina si apre sull'in corso come prima e offre i due esercizi; scelto il 2026, mostra il saldo di Rossi con la frase del terminato, non
 * offre «Rendi incassabili» (un piano nuovo nel terminato non si crea), e la correzione da € 320,00 a € 230,00 passa. Un esercizio approvato, o di un
 * altro condominio, non si sceglie: la pagina resta sull'in corso. Il rifiuto del saldo preso da un piano e quello dell'approvato e del bloccato stanno
 * in `Beta2_113SaldiNellAnnoChiusoTest.php`.
 */

use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/Beta51PianoRateScenario.php';
require_once __DIR__.'/GestionaleTestHelpers.php';

uses(RefreshDatabase::class);

/** Rossi sull'Interno 4 con il saldo di € 320,00 nel 2026; il 2026 nello stato dato e il 2027 in corso; oggi il 10/02/2027. */
function b2stpScenario($test, string $stato2026 = 'terminato'): array
{
    $test->travelTo('2026-12-30 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 1000])->titolare('4', 'rossi')->gestione('Ordinaria');
    $saldo = $s->saldo('rossi', '4', 'Ordinaria', 32000);
    $e2027 = apriIl2027((int) $s->c->id, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->e->id, $stato2026);
    $test->travelTo('2027-02-10 10:00:00');

    return [$s, $e2027, $saldo];
}

/** Le props della pagina dei saldi, con l'esercizio scelto nell'indirizzo se c'è. */
function b2stpPagina($test, Beta51Scenario $s, ?int $esercizio = null): array
{
    $url = route('admin.gestionale.saldi.index', [$s->c]) . ($esercizio === null ? '' : '?esercizio=' . $esercizio);

    return $test->actingAs($s->admin)->get($url)->assertOk()->viewData('page')['props'];
}

/** I saldi che la pagina mostra, per unità: [nome dell'unità => [saldo_iniziale, …]]. */
function b2stpSaldi(array $props): array
{
    return collect($props['immobili'])->mapWithKeys(fn ($i) => [$i['nome'] => collect($i['saldi'])->pluck('saldo_iniziale')->map(fn ($v) => (int) $v)->all()])
        ->filter()->all();
}

it('S02 — senza scelta la pagina resta sull\'in corso, e offre i due esercizi: il 2027 in corso e il 2026 terminato', function () {
    [$s, $e2027] = b2stpScenario($this);

    $props = b2stpPagina($this, $s);

    expect((int) $props['esercizio']['id'])->toBe((int) $e2027->id)
        ->and($props['terminato'])->toBeFalse()
        ->and($props['frase_del_terminato'])->toBeNull()
        ->and(b2stpSaldi($props))->toBe([])
        ->and($props['esercizi_della_pagina'])->toBe([
            ['id' => (int) $e2027->id, 'nome' => 'Esercizio 2027', 'stato' => 'in corso', 'scelto' => true],
            ['id' => (int) $s->e->id, 'nome' => $s->e->nome, 'stato' => 'terminato', 'scelto' => false],
        ]);
});

it('S02 — scelto il 2026 terminato, la pagina mostra il saldo di Rossi di € 320,00 con la frase, senza «Rendi incassabili»; la correzione a € 230,00 passa', function () {
    [$s, $e2027, $saldo] = b2stpScenario($this);

    $props = b2stpPagina($this, $s, (int) $s->e->id);

    expect((int) $props['esercizio']['id'])->toBe((int) $s->e->id)
        ->and($props['terminato'])->toBeTrue()
        ->and(array_values(b2stpSaldi($props)))->toBe([[32000]])
        ->and($props['saldi_incassabili'])->toBe([])
        ->and(collect($props['gestioni'])->pluck('nome')->all())->toContain('Ordinaria')
        ->and(collect($props['esercizi_della_pagina'])->firstWhere('scelto', true)['id'])->toBe((int) $s->e->id)
        ->and($props['frase_del_terminato'])->toBe('Saldi dell\'«' . $s->e->nome . '», terminato: si correggono finché nessun piano li ha presi, e quelli presi da un '
            . 'piano si correggono dal piano. Un saldo nuovo si scrive nell\'«Esercizio 2027», in corso. Nella creazione di un suo piano rate i saldi liberi di '
            . 'qui sono a parte, e il piano li prende se restano spuntati.');

    $this->actingAs($s->admin)->from(route('admin.gestionale.saldi.index', [$s->c]) . '?esercizio=' . $s->e->id)
        ->put(route('admin.gestionale.saldi.update', [$s->c, $saldo]), ['saldo_iniziale' => 23000, 'gestione_id' => $s->gestioni['Ordinaria']['g']->id])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.gestionale.saldi.index', [$s->c]) . '?esercizio=' . $s->e->id);
    expect((int) $saldo->fresh()->saldo_iniziale)->toBe(23000)
        ->and((int) $saldo->fresh()->esercizio_id)->toBe((int) $s->e->id);
});

it('S02 — un 2026 approvato non si sceglie, né l\'esercizio di un altro condominio: la pagina resta sull\'in corso, senza la scelta', function () {
    [$s, $e2027] = b2stpScenario($this, 'approvato');
    $altro = \App\Models\Esercizio::factory()->create(['nome' => 'Esercizio 2026', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31', 'stato' => 'terminato']);

    foreach ([(int) $s->e->id, (int) $altro->id] as $id) {
        $props = b2stpPagina($this, $s, $id);
        expect((int) $props['esercizio']['id'])->toBe((int) $e2027->id)
            ->and($props['terminato'])->toBeFalse()
            ->and($props['esercizi_della_pagina'])->toBe([])
            ->and(b2stpSaldi($props))->toBe([]);
    }
});

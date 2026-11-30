<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il riquadro «Crediti da riallineare» in sola lettura si chiude, per l'utente che lo chiude e per quel condominio (tabella `riquadri_chiusi`), e
 * torna aperto quando le voci che restano cambiano. Due invii uguali scrivono una riga sola. Il riquadro con scritture da fare non si chiude.
 *
 * Il caso: i dati di un piano della 1.7, la quota a credito di Ugo senza il dettaglio del calcolo, rimasta fuori dalla rata 3 emessa: il riquadro
 * elenca la voce e non ha niente da scrivere.
 *
 * Che cosa NON copre: il disegno e le frasi della pagina (`IncassoRateListRiallineamento.test.ts`); la migrazione rieseguita a metà
 * (`UpgradeMigrationsRerunTest`).
 */

use App\Models\RiquadroChiuso;
use App\Models\User;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/GestionaleTestHelpers.php';
require_once __DIR__.'/SeiMesiPerAgireScenario.php';

beforeEach(function () {
    $this->user = smaUtente();
    $this->withoutVite();
    $this->travelTo('2026-03-20 10:00:00');
});

/** Il condominio con la quota ferma di Ugo sulla rata 3 (la 4 pronta per aggiungerne un'altra). */
function t4i_conUnaQuotaFerma($test): array
{
    $s = lcdScenario(['A' => ['ugo', 500], 'B' => ['bice', 500]], 12, 'tutte_rate', [['ugo', 'A', -150000]]);
    DB::table('rate_quote')->whereIn('rata_id', DB::table('rate')->where('piano_rate_id', $s['piano']->id)->pluck('id'))->update(['regole_calcolo' => null]);
    DB::table('saldi')->where('condominio_id', $s['c']->id)->update(['is_applicato' => false, 'piano_rate_id' => null]);
    lcdEmetti($test, $s, [3], '2026-03-20');

    return $s;
}

/** Le due prop della pagina «Incassi rate»: il riquadro e lo stato della chiusura per chi guarda. */
function t4i_pagina($test, array $s, ?User $chi = null): array
{
    $props = $test->actingAs($chi ?? $test->user)->get(route('admin.gestionale.movimenti-rate.index', [$s['c']]))->assertOk()->viewData('page')['props'];

    return [$props['riallineamento_crediti'], $props['riquadro_crediti']];
}

function t4i_chiudi($test, array $s, ?string $impronta, ?User $chi = null)
{
    return $test->actingAs($chi ?? $test->user)->from(route('admin.gestionale.movimenti-rate.index', [$s['c']]))
        ->post(route('admin.gestionale.riallinea-crediti.chiudi', [$s['c']]), $impronta === null ? [] : ['impronta' => $impronta]);
}

it('chiuso dall\'utente, resta chiuso per lui e per quel condominio; due invii uguali scrivono una riga sola', function () {
    $s = t4i_conUnaQuotaFerma($this);
    [$card, $riquadro] = t4i_pagina($this, $s);
    expect($card['restano'])->toHaveCount(1)
        ->and($riquadro['impronta'])->toMatch('/^[0-9a-f]{64}$/')
        ->and($riquadro['chiuso'])->toBeFalse();

    t4i_chiudi($this, $s, $riquadro['impronta'])->assertRedirect()->assertSessionHasNoErrors();
    t4i_chiudi($this, $s, $riquadro['impronta'])->assertRedirect()->assertSessionHasNoErrors();

    expect(RiquadroChiuso::query()->count())->toBe(1);
    $riga = RiquadroChiuso::query()->first();
    expect([$riga->user_id, $riga->condominio_id, $riga->riquadro, $riga->impronta])
        ->toBe([$this->user->id, $s['c']->id, 'crediti_da_riallineare', $riquadro['impronta']])
        ->and($riga->chiuso_il?->format('Y-m-d H:i'))->toBe('2026-03-20 10:00');

    // Il riquadro resta nella pagina (la riga «Mostra» lo riapre): cambia solo lo stato.
    [$card, $riquadro] = t4i_pagina($this, $s);
    expect($card['restano'])->toHaveCount(1)->and($riquadro['chiuso'])->toBeTrue();

    // Un altro utente dello studio lo vede aperto, e in un altro condominio non è chiuso.
    expect(t4i_pagina($this, $s, smaUtente())[1]['chiuso'])->toBeFalse();
    $altro = t4i_conUnaQuotaFerma($this);
    expect(t4i_pagina($this, $altro)[1]['chiuso'])->toBeFalse();
});

it('quando le voci cambiano il riquadro torna aperto, e chiuderlo di nuovo aggiorna la stessa riga', function () {
    $s = t4i_conUnaQuotaFerma($this);
    $prima = t4i_pagina($this, $s)[1]['impronta'];
    t4i_chiudi($this, $s, $prima)->assertSessionHasNoErrors();

    lcdEmetti($this, $s, [4], '2026-03-20');
    [$card, $riquadro] = t4i_pagina($this, $s);
    expect($card['restano'])->toHaveCount(2)
        ->and($riquadro['impronta'])->not->toBe($prima)
        ->and($riquadro['chiuso'])->toBeFalse();

    t4i_chiudi($this, $s, $riquadro['impronta'])->assertSessionHasNoErrors();
    expect(RiquadroChiuso::query()->count())->toBe(1)
        ->and(t4i_pagina($this, $s)[1]['chiuso'])->toBeTrue();
});

it('con una scrittura da fare o una rata da emettere il riquadro non si chiude', function () {
    // La rata zero di soli crediti, segnata «emessa» senza righe come la scriveva la 1.10: da emettere dalla pagina del piano.
    $s = lcdScenario(['A' => ['ugo', 1000]], 12, 'rata_zero', [['ugo', 'A', -20000]]);
    DB::table('rate')->where('id', lcdRata($s, 0))->update(['stato' => 'emessa']);

    [$card, $riquadro] = t4i_pagina($this, $s);
    expect($card['da_emettere'])->not->toBe([])
        ->and($riquadro['impronta'])->toBeNull()
        ->and($riquadro['chiuso'])->toBeFalse();
});

it('senza riquadro non c\'è niente da chiudere, e la prop è nulla', function () {
    $s = lcdScenario(['A' => ['ugo', 1000]], 2, 'prima_rata');

    expect(t4i_pagina($this, $s))->toBe([null, null]);
});

it('l\'impronta è obbligatoria e di forma giusta', function () {
    $s = t4i_conUnaQuotaFerma($this);

    t4i_chiudi($this, $s, null)->assertSessionHasErrors('impronta');
    t4i_chiudi($this, $s, 'chiudi tutto')->assertSessionHasErrors('impronta');
    expect(RiquadroChiuso::query()->count())->toBe(0);
});

it('chi non ha il pannello non chiude niente', function () {
    $s = t4i_conUnaQuotaFerma($this);
    $impronta = t4i_pagina($this, $s)[1]['impronta'];

    t4i_chiudi($this, $s, $impronta, User::factory()->create())->assertForbidden();
    expect(RiquadroChiuso::query()->count())->toBe(0);
});

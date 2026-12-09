<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, decisione 1231 (2), la (hh) della prova insieme: l'errore di quota in un anno chiuso si pareggia nell'anno in corso con due saldi, un
 * credito a chi ha pagato troppo e un debito a chi ha pagato poco, ciascuno con la sua nota (1234). Il saldo negativo si accetta, e la nota resta sul saldo.
 */

use App\Models\Saldo;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__ . '/Beta53SaldoLegatoScenari.php';
require_once __DIR__ . '/Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

it('(hh) Rossi −€ 600,00 e Verdi +€ 600,00 con la nota: tutti e due si scrivono, e la nota resta', function () {
    $s = Beta51Scenario::nuovo($this)->tabella('Proprietà', ['A' => 1000])->gestione('Ordinaria 2026')
        ->voce('Ordinaria 2026', 'Spese generali', 120000, ['Proprietà' => 100]);
    $s->titolare('A', 'ugo');
    $nota = 'Quota del 2026 al 50 %';

    foreach (['ugo' => -60000, 'anna' => 60000] as $chi => $cents) {
        $this->actingAs($s->admin)->from('/saldi')->post(route('admin.gestionale.saldi.store', [$s->c]), [
            'anagrafica_id' => $s->persona($chi)->id, 'immobile_id' => $s->unita['A']->id, 'gestione_id' => $s->gestioni['Ordinaria 2026']['g']->id,
            'saldo_iniziale' => $cents, 'descrizione' => $nota,
        ])->assertSessionHasNoErrors();
    }

    expect(Saldo::where('condominio_id', $s->c->id)->where('origine', 'manuale')->orderBy('saldo_iniziale')->get(['saldo_iniziale', 'descrizione'])->toArray())
        ->toBe([['saldo_iniziale' => -60000, 'descrizione' => $nota], ['saldo_iniziale' => 60000, 'descrizione' => $nota]]);
});

it('(hh) senza nota il saldo resta senza, come prima', function () {
    $s = Beta51Scenario::nuovo($this)->tabella('Proprietà', ['A' => 1000])->gestione('Ordinaria 2026')
        ->voce('Ordinaria 2026', 'Spese generali', 120000, ['Proprietà' => 100]);
    $s->titolare('A', 'ugo');

    $this->actingAs($s->admin)->from('/saldi')->post(route('admin.gestionale.saldi.store', [$s->c]), [
        'anagrafica_id' => $s->persona('ugo')->id, 'immobile_id' => $s->unita['A']->id, 'gestione_id' => $s->gestioni['Ordinaria 2026']['g']->id,
        'saldo_iniziale' => 1500, 'descrizione' => '   ',
    ])->assertSessionHasNoErrors();

    expect(Saldo::where('condominio_id', $s->c->id)->where('origine', 'manuale')->value('descrizione'))->toBeNull();
});

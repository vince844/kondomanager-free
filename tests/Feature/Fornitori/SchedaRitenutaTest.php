<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La scheda del fornitore in sola lettura dice la ritenuta che il programma applica alle sue fatture: la legge dal motore che la applica
 * (`RitenutaService::calcola`), non dai campi grezzi. Con il regime nuovo i campi `perc_ritenuta` e `codice_tributo` restano vuoti (il regime li
 * ricava), e la scheda stampava «Aliquota 0%» e «Tributo —» per un fornitore a cui le fatture applicano il 20 % con il 1040.
 *
 * Le cifre: lavoro autonomo 20 % sull'intero, codice 1040 per una persona fisica; appalto 4 %, codice 1020 per un soggetto IRES e da decidere
 * senza la natura; un fornitore di prima del regime con la sua percentuale scritta, 4 %.
 *
 * Che cosa non copre: la pagina di modifica, che ha i suoi campi; l'elenco dei fornitori.
 */

use App\Models\Fornitore;
use App\Models\User;

beforeEach(function () {
    $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole('amministratore');
});

function srScheda($test, array $campi): array
{
    $f = Fornitore::create(array_merge([
        'ragione_sociale' => 'Studio Bianchi '.uniqid(), 'stato' => 'attivo', 'giorni_scadenza' => 30, 'modalita_pagamento_default' => 'bonifico',
        'soggetto_ritenuta' => true, 'perc_imponibile_ritenuta' => 100,
    ], $campi));

    return $test->actingAs($test->admin)->get(route('admin.fornitori.show', $f))->assertOk()->viewData('page')['props']['fornitore'];
}

it('lavoro autonomo con la natura: 20 % sull\'intero, codice 1040, anche con i campi grezzi vuoti', function () {
    $p = srScheda($this, ['tipo_ritenuta' => 'lavoro_autonomo_20', 'natura_percipiente' => 'persona_fisica_irpef', 'perc_ritenuta' => null, 'codice_tributo' => null]);

    expect($p['ritenuta_applicata'])->toMatchArray(['regime' => 'Lavoro autonomo — 20%', 'aliquota' => 20.0, 'base' => 100.0, 'codice_tributo' => '1040',
        'mancante' => null, 'esclusa' => null]);
});

it('appalto con un soggetto IRES: 4 %, codice 1020; senza la natura il codice è da decidere, non «—»', function () {
    expect(srScheda($this, ['tipo_ritenuta' => 'appalto_4', 'natura_percipiente' => 'soggetto_ires'])['ritenuta_applicata'])
        ->toMatchArray(['aliquota' => 4.0, 'codice_tributo' => '1020']);

    expect(srScheda($this, ['tipo_ritenuta' => 'appalto_4', 'natura_percipiente' => null, 'codice_tributo' => null])['ritenuta_applicata'])
        ->toMatchArray(['aliquota' => 4.0, 'codice_tributo' => 'Da decidere: serve la natura del percipiente']);
});

it('un vecchio fornitore con la percentuale scritta e nessun regime: la sua percentuale; con il regime nuovo vale il regime, non la percentuale vecchia', function () {
    expect(srScheda($this, ['tipo_ritenuta' => null, 'perc_ritenuta' => 4, 'codice_tributo' => '1019'])['ritenuta_applicata'])
        ->toMatchArray(['aliquota' => 4.0, 'codice_tributo' => '1019']);

    expect(srScheda($this, ['tipo_ritenuta' => 'lavoro_autonomo_20', 'natura_percipiente' => 'persona_fisica_irpef', 'perc_ritenuta' => 4])['ritenuta_applicata'])
        ->toMatchArray(['aliquota' => 20.0, 'codice_tributo' => '1040']);
});

it('soggetto senza aliquota da nessuna parte: «Aliquota mancante»; forfetario: la ritenuta esclusa; non soggetto: niente', function () {
    expect(srScheda($this, ['tipo_ritenuta' => null, 'perc_ritenuta' => null])['ritenuta_applicata'])
        ->toMatchArray(['aliquota' => null, 'mancante' => 'Aliquota mancante']);

    expect(srScheda($this, ['tipo_ritenuta' => 'lavoro_autonomo_20', 'natura_percipiente' => 'persona_fisica_irpef', 'regime_forfetario' => true])['ritenuta_applicata']['esclusa'])
        ->toBe(\App\Enums\Fiscale\MotivoEsclusioneRitenuta::FORFETARIO->label());

    expect(srScheda($this, ['soggetto_ritenuta' => false])['ritenuta_applicata'])->toBeNull();
});

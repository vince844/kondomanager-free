<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2: la data dopo oggi di un versamento delle rate e di un pagamento al fornitore. La frase era quella generica di Laravel, con il
 * nome del campo e la data come la scrive il database («data pagamento deve essere una data antecedente o uguale a 2026-12-07»): dice la data in
 * gg/mm/aaaa, in italiano semplice, con il nome del campo della pagina. Lo stesso per il giroconto, l'incasso da terzi e la regolazione, che dicevano
 * «Non è possibile registrare un movimento con data futura.» senza il giorno.
 */

use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/GestionaleTestHelpers.php';
require_once __DIR__.'/RendicontoViaRomaScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = be52Utente();
});

it('un versamento delle rate con la data dopo oggi: la frase dice oggi in gg/mm/aaaa', function () {
    $s = be52Condominio();
    vrmGiorno($this, '2026-12-07');

    $this->actingAs($this->user)->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), ['data_pagamento' => '2026-12-08'])
        ->assertSessionHasErrors(['data_pagamento' => 'La data del versamento non può essere dopo oggi, 07/12/2026.']);
});

it('un pagamento al fornitore con la data dopo oggi: la stessa frase, per il pagamento', function () {
    $s = be52Condominio();
    vrmGiorno($this, '2026-12-07');

    $this->actingAs($this->user)->post(route('admin.gestionale.pagamenti-fornitori.store', [$s['c']]), ['data_pagamento' => '2026-12-08'])
        ->assertSessionHasErrors(['data_pagamento' => 'La data del pagamento non può essere dopo oggi, 07/12/2026.']);
});

it('un giroconto, un incasso da terzi e una regolazione con la data dopo oggi: la stessa frase, con il nome dell\'operazione', function (string $rotta, string $frase) {
    $s = be52Condominio();
    vrmGiorno($this, '2026-12-07');

    $this->actingAs($this->user)->post(route($rotta, [$s['c']]), ['data_operazione' => '2026-12-08'])
        ->assertSessionHasErrors(['data_operazione' => $frase]);
})->with([
    'giroconto' => ['admin.gestionale.giroconti.store', 'La data del giroconto non può essere dopo oggi, 07/12/2026.'],
    'incasso da terzi' => ['admin.gestionale.incassi-da-terzi.store', 'La data dell\'incasso non può essere dopo oggi, 07/12/2026.'],
    'regolazione' => ['admin.gestionale.regolazioni-immediate.store', 'La data della regolazione non può essere dopo oggi, 07/12/2026.'],
]);

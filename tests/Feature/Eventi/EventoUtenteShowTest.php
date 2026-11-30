<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le pagine che nessuno ha scritto non rispondono più con una pagina bianca (200 e il corpo vuoto): il singolo evento del
 * portale, un utente, un ruolo, la propria anagrafica oltre al primo inserimento. La risposta è una pagina d'errore: 404
 * dove sull'indirizzo non resta nessun verbo, 405 dove restano la modifica o l'eliminazione.
 */

use App\Models\Anagrafica;
use App\Models\User;

test('gli indirizzi delle pagine mai scritte rispondono con un errore e non con una pagina bianca', function (string $indirizzo, int $esito) {
    $condomino = User::factory()->create(['email_verified_at' => now()]);
    $anagrafica = Anagrafica::factory()->create(['user_id' => $condomino->id]);

    $risposta = $this->actingAs($condomino)->get(str_replace('{io}', (string) $anagrafica->id, $indirizzo));

    $risposta->assertStatus($esito);
    expect(trim((string) $risposta->getContent()))->not->toBe('');
})->with([
    'un evento del portale' => ['/user/eventi/1', 405],
    'la propria anagrafica, elenco' => ['/user/anagrafiche', 405],
    'la propria anagrafica, scheda' => ['/user/anagrafiche/{io}', 404],
    'la propria anagrafica, modifica' => ['/user/anagrafiche/{io}/edit', 404],
    'un utente' => ['/utenti/1', 405],
    'un ruolo' => ['/ruoli/1', 405],
]);

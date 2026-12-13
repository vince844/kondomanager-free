<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le due bonifiche del §0 di `calendario_rate.md`.
 *
 * Sono indipendenti fra loro e dal resto della funzione, e valgono a prescindere: la
 * specifica le mette per prime proprio perché non aspettano nessuna decisione.
 *
 *  1. **Il giorno di scadenza nasce a 1 invece che a 5.** `PianoRateCreatorService` scrive
 *     `$data['giorno_scadenza'] ?? 1`, mentre lo schema dichiara `default('5')` — verificato a
 *     database. Il `?? 1` non lascia mai parlare il default: chi non indica il giorno ottiene
 *     un piano che scade il primo del mese invece che il cinque.
 *
 *  2. **Il controllo anti-duplicato degli eventi chiude sulla data.** In
 *     `SyncScadenziarioWithPianoRate` l'esistenza di un evento si verifica su
 *     `start_time` **più** `rata_id` **più** anagrafica. Il `rata_id` da solo identifica già
 *     la rata: aggiungere la data significa che, il giorno in cui una scadenza si sposta, il
 *     controllo non riconosce più l'evento che c'era e ne crea un secondo. Oggi è latente
 *     perché le date non si spostano; questa beta è la beta che le fa spostare.
 */

use App\Services\PianoRateCreatorService;

require_once __DIR__.'/GestionaleTestHelpers.php';

// ════════════════════════════════════════════════════════════════════════════
// 1. Il giorno di scadenza: parla il default del database
// ════════════════════════════════════════════════════════════════════════════

test('senza giorno indicato il piano nasce al giorno dichiarato dallo schema, non a 1', function () {
    [$condominio, $esercizio, $gestione] = setupContabile();

    $piano = (new PianoRateCreatorService)->creaPianoRate([
        'gestione_id' => $gestione->id,
        'nome' => 'Piano senza giorno',
        'numero_rate' => 4,
        // `giorno_scadenza` volutamente assente: deve decidere il database.
    ], $condominio);

    // Il 5 è quello che la migrazione dichiara — `integer('giorno_scadenza')->default(5)`.
    // Volevo leggerlo dallo schema per tenere il test agganciato alla migrazione, ma
    // l'introspezione del default non è portabile: su MySQL torna `'5'`, sulla suite che gira
    // su SQLite torna vuota. Meglio un numero scritto qui, che è vero e si vede, di
    // un'introspezione che sul motore dei test non prova niente.
    expect((int) $piano->giorno_scadenza)->toEqual(5);
});

test('il giorno indicato dall utente vince comunque sul default', function () {
    [$condominio, $esercizio, $gestione] = setupContabile();

    $piano = (new PianoRateCreatorService)->creaPianoRate([
        'gestione_id' => $gestione->id,
        'nome' => 'Piano con giorno scelto',
        'numero_rate' => 4,
        'giorno_scadenza' => 20,
    ], $condominio);

    expect((int) $piano->giorno_scadenza)->toEqual(20);
});

/**
 * Il caso che il `?? 1` nascondeva: chiedere esplicitamente il giorno 1 è legittimo, e non
 * deve diventare indistinguibile dal «non l'ho indicato».
 */
test('chiedere esplicitamente il giorno 1 resta possibile', function () {
    [$condominio, $esercizio, $gestione] = setupContabile();

    $piano = (new PianoRateCreatorService)->creaPianoRate([
        'gestione_id' => $gestione->id,
        'nome' => 'Piano al primo',
        'numero_rate' => 4,
        'giorno_scadenza' => 1,
    ], $condominio);

    expect((int) $piano->giorno_scadenza)->toEqual(1);
});

// ════════════════════════════════════════════════════════════════════════════
// 2. Il controllo anti-duplicato non deve dipendere dalla data
// ════════════════════════════════════════════════════════════════════════════

/**
 * Se fra le condizioni che riconoscono il promemoria c'è la data, spostare la scadenza rende quello che c'è già invisibile al controllo, e ne nasce un altro per
 * la stessa rata e la stessa persona. Il controllo sta in `EventiRataCondomino::creaQuelliCheMancano`, per la coda e per l'emissione (Coda 873).
 */
test('l esistenza di un evento si verifica su rata e persona, non sulla data', function () {
    [$condominio, , $gestione] = setupContabile();
    $piano = (new PianoRateCreatorService)->creaPianoRate(['gestione_id' => $gestione->id, 'nome' => 'Piano', 'numero_rate' => 1, 'giorno_scadenza' => 10], $condominio);
    $rata = \App\Models\Gestionale\Rata::create(['piano_rate_id' => $piano->id, 'numero_rata' => 1, 'data_scadenza' => '2026-03-10', 'descrizione' => 'Rata 1', 'importo_totale' => 10000, 'stato' => 'bozza']);
    $persona = \App\Models\Anagrafica::factory()->create();
    \App\Models\Gestionale\RataQuote::create(['rata_id' => $rata->id, 'anagrafica_id' => $persona->id, 'importo' => 10000, 'data_scadenza' => '2026-03-10', 'stato' => 'da_pagare']);
    $chi = \App\Models\User::factory()->create();
    $eventi = app(\App\Services\Gestionale\EventiRataCondomino::class);

    expect($eventi->creaQuelliCheMancano($piano, $rata->fresh(), $condominio, $chi->id))->toHaveCount(1);

    // La scadenza si sposta sul promemoria: alla seconda passata è ancora riconosciuto.
    \App\Services\Gestionale\EventiRataCondomino::delleRate([$rata->id])->firstOrFail()->update(['start_time' => '2026-04-15 00:00:00', 'end_time' => '2026-04-15 23:59:00']);

    expect($eventi->creaQuelliCheMancano($piano, $rata->fresh(), $condominio, $chi->id))->toHaveCount(0)
        ->and(\App\Services\Gestionale\EventiRataCondomino::delleRate([$rata->id])->count())->toBe(1);
});

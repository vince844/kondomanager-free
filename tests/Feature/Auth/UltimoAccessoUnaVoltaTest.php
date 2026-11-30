<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'ultimo accesso si scrive una volta per ogni accesso: ogni ascoltatore di `Login` è iscritto una volta sola. Laravel
 * trova da sé gli ascoltatori di `app/Listeners`, e una seconda iscrizione a mano li fa girare due volte.
 */

use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

test('un accesso scrive l\'ultimo accesso una volta sola', function () {
    $utente = User::factory()->create();
    $scritture = 0;

    DB::listen(function ($query) use (&$scritture) {
        if (str_starts_with(strtolower($query->sql), 'update') && str_contains($query->sql, 'last_login_at')) {
            $scritture++;
        }
    });

    Auth::login($utente);

    expect($scritture)->toBe(1)
        ->and($utente->fresh()->last_login_at)->not->toBeNull();
});

test('ogni ascoltatore dell\'accesso è iscritto una volta sola', function () {
    $classi = collect(Event::getRawListeners()[Login::class] ?? [])
        ->map(fn ($a) => is_array($a) ? $a[0] : explode('@', (string) $a)[0])
        ->values()->all();

    expect($classi)->toContain(\App\Listeners\AggiornaUltimoAccesso::class)
        ->and(array_values(array_filter(array_count_values($classi), fn ($quante) => $quante > 1)))->toBe([]);
});

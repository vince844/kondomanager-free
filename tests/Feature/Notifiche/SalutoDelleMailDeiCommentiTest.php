<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # La mail «Nuovo commento su: …» saluta per nome (19/12/2026, prova a video della 1.13.0-beta.5)
 *
 * Dalla 1.9.1 la mail di un commento nuovo, su una segnalazione o su una comunicazione, cominciava con «Salve!»; le altre mail
 * delle comunicazioni («nuova», «aggiornata») dicono «Salve Giulia Ferrari». Adesso anche questa porta il nome di chi la riceve,
 * con la regola dei nomi delle altre mail (`TestoScrittoDaAltri::nomeComeTesto()`).
 *
 * Cosa NON copre: chi riceve la mail e quando (`NotificheCommentiTest`, `CommentiSegnalazioniRegolaNuovaTest`).
 */

use App\Models\Commento;
use App\Models\Comunicazione;
use App\Models\Condominio;
use App\Models\Segnalazione;
use App\Models\User;
use App\Notifications\Commenti\NuovoCommentoNotification;

test('la mail di un commento nuovo saluta per nome chi la riceve, su una segnalazione e su una comunicazione', function (string $tipo) {
    $giulia = User::factory()->create(['name' => 'Giulia Ferrari']);
    $paola = User::factory()->create(['name' => 'Paola Neri']);
    $palazzo = Condominio::factory()->create();
    $commentato = $tipo === 'segnalazione'
        ? Segnalazione::factory()->create(['condominio_id' => $palazzo->id])
        : Comunicazione::factory()->create();
    $commento = Commento::factory()->create([
        'commentable_type' => $commentato::class,
        'commentable_id' => $commentato->id,
        'user_id' => $paola->id,
        'corpo' => 'Ho visto la macchia anche io.',
    ]);

    $mail = (new NuovoCommentoNotification($commento))->toMail($giulia);

    expect($mail->greeting)->toBe('Salve Giulia Ferrari');
})->with(['segnalazione', 'comunicazione']);

test('il nome nel saluto resta testo: niente collegamenti scritti nel nome', function () {
    $giulia = User::factory()->create(['name' => 'Giulia [Ferrari](https://altrove.example/x)']);
    $segnalazione = Segnalazione::factory()->create(['condominio_id' => Condominio::factory()->create()->id]);
    $commento = Commento::factory()->create(['commentable_id' => $segnalazione->id, 'corpo' => 'Un commento.']);

    $saluto = (new NuovoCommentoNotification($commento))->toMail($giulia)->greeting;

    // La regola delle altre mail: via i caratteri che fanno un collegamento, il testo resta (`NomiNelleMailDegliAccountTest`).
    expect($saluto)->toBe('Salve ' . NuovoCommentoNotification::nomeComeTesto($giulia->name))
        ->and($saluto)->not->toContain('[')
        ->and($saluto)->not->toContain('](');
});

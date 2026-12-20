<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Comunicazioni;

use App\Models\User;
use App\Notifications\Comunicazioni\NewComunicazioneNotification;
use Illuminate\Notifications\Events\NotificationSent;

/**
 * Il giorno dell'email di una comunicazione per persona (1.13.0-beta.5, scelta delegata B3, `comunicazione_letture.email_il`): quando l'email
 * «Nuova comunicazione» o «Comunicazione da confermare» è davvero partita verso un account (dopo la coda, dopo le email ferme), la riga di quell'account
 * riceve il giorno. Un'email trattenuta o fermata (l'account sospeso) non scrive niente; chi non ha l'account riceve all'anagrafica e non ha una riga
 * di lettura, come per le aperture. La scheda del portale lo dice in «Per email · mandata il …».
 *
 * Registrato in {@see \App\Providers\AvvisiServiceProvider}, fuori da `app/Listeners` perché la scoperta automatica non lo registri due volte.
 */
final class SegnaLEmailDellaComunicazione
{
    public function handle(NotificationSent $event): void
    {
        if ($event->channel !== 'mail' || ! $event->notifiable instanceof User || ! $event->notification instanceof NewComunicazioneNotification) {
            return;
        }
        $comunicazione = $event->notification->comunicazione;
        if ($comunicazione === null || $comunicazione->getKey() === null) {
            return;
        }
        LettureComunicazione::segnaEmail((int) $comunicazione->getKey(), (int) $event->notifiable->getKey());
    }
}

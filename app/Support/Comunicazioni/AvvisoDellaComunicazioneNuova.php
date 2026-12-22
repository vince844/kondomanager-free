<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Comunicazioni;

use App\Enums\NotificationType;
use App\Models\Comunicazione;
use App\Notifications\Comunicazioni\ComunicazioneDaConfermareNotification;
use App\Notifications\Comunicazioni\NewComunicazioneNotification;

/**
 * Quale avviso porta una comunicazione nuova ai condòmini (1.13.0-beta.5, tappa 12): «Comunicazione da confermare» (`COMMUNICATION_TO_CONFIRM`)
 * quando lo studio chiede la conferma di lettura, altrimenti «Nuova comunicazione» (`NEW_COMMUNICATION`). Uno solo dei due, mai insieme: la
 * preferenza che si legge e la classe che parte vengono da qui, per ogni punto che manda l'avviso «nuova» ai condòmini (la pubblicazione dal pannello,
 * l'approvazione, la pubblicazione programmata, la comunicazione nata approvata dal portale) e per il conto delle email ferme.
 *
 * Il tipo della conferma eredita la scelta salvata di «Nuova comunicazione» (`eredita` in `config/notifications.php`): chi l'aveva spenta resta senza.
 * Lo studio (chi riceve dal pannello per il suo permesso) riceve sempre «Nuova comunicazione»: la conferma la dà il condòmino.
 */
final class AvvisoDellaComunicazioneNuova
{
    public static function chiedeLaConferma(Comunicazione $comunicazione): bool
    {
        return (bool) $comunicazione->chiedi_presa_visione;
    }

    /** Il tipo della preferenza da leggere per i condòmini. */
    public static function tipo(Comunicazione $comunicazione): string
    {
        return self::chiedeLaConferma($comunicazione)
            ? NotificationType::COMMUNICATION_TO_CONFIRM->value
            : NotificationType::NEW_COMMUNICATION->value;
    }

    /** @return class-string<NewComunicazioneNotification> */
    public static function classe(Comunicazione $comunicazione): string
    {
        return self::chiedeLaConferma($comunicazione) ? ComunicazioneDaConfermareNotification::class : NewComunicazioneNotification::class;
    }

    public static function per(Comunicazione $comunicazione): NewComunicazioneNotification
    {
        $classe = self::classe($comunicazione);

        return new $classe($comunicazione);
    }

    /** Coda 1251: la conferma chiesta dopo la pubblicazione, per chi la comunicazione la vedeva già. */
    public static function giaInBacheca(Comunicazione $comunicazione): ComunicazioneDaConfermareNotification
    {
        return new ComunicazioneDaConfermareNotification($comunicazione, giaInBacheca: true);
    }

    /** La conferma si chiede ancora, e la comunicazione è in bacheca: si guarda quando l'avviso esce dalla coda. */
    public static function laConfermaSiChiede(object $oggetto): bool
    {
        return $oggetto instanceof Comunicazione && self::chiedeLaConferma($oggetto) && $oggetto->is_published && $oggetto->is_approved;
    }
}

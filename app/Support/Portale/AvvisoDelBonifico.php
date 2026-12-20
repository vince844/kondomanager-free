<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Portale;

use App\Enums\NotificationType;
use App\Models\Anagrafica;
use App\Models\Evento;
use App\Notifications\Portale\BonificoRivistoNotification;
use App\Support\Notifiche\DestinatariDelPortale;
use App\Traits\FilterByNotificationPreference;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * L'avviso «Bonifico rivisto» (`TRANSFER_REVIEWED`, 1.13.0-beta.5, tappa 12) alle persone della rata che il condòmino ha segnalato come pagata dal
 * portale, quando lo studio chiude il compito della segnalazione: «registrato» (l'incasso da «Registra l'incasso», o «Fatto» con l'incasso già scritto:
 * {@see \App\Services\Gestionale\SegnalazioneDelBonifico::chiusa()}), «rifiutato» («Non serve» con il motivo:
 * {@see \App\Services\Gestionale\RispostePromemoria::nonServeDelCompito()}).
 *
 * Come gli altri avvisi del portale (decisioni 1477–1479): le persone della rata con l'avviso acceso ({@see \App\Support\Notifiche\PreferenzeDegliAvvisi},
 * acceso di serie, e a portale spento solo per chi l'ha acceso lui), all'email del loro account ({@see DestinatariDelPortale}), una email per persona
 * anche se l'anagrafica non ha un'email sua. Chi non ha l'account non riceve: la segnalazione l'ha fatta un account. Parte dopo che la risposta è salvata
 * (`DB::afterCommit`): se la risposta non va, l'email non parte. Un errore dell'email non ferma la risposta dello studio.
 */
final class AvvisoDelBonifico
{
    use FilterByNotificationPreference;

    public static function manda(Evento $rata, string $esito, ?string $nota = null): void
    {
        $anagraficaIds = $rata->anagrafiche()->pluck('anagrafiche.id')->all();
        if ($anagraficaIds === []) {
            return;
        }
        $titolo = (string) $rata->title;

        DB::afterCommit(function () use ($anagraficaIds, $esito, $nota, $titolo) {
            rescue(function () use ($anagraficaIds, $esito, $nota, $titolo) {
                $anagrafiche = (new self)->filterByNotificationPreference(Anagrafica::whereIn('id', $anagraficaIds), NotificationType::TRANSFER_REVIEWED->value)
                    ->get()->values();
                if ($anagrafiche->isNotEmpty()) {
                    Notification::send(DestinatariDelPortale::degliAccount($anagrafiche), new BonificoRivistoNotification($esito, $titolo, $nota));
                }
            });
        });
    }
}

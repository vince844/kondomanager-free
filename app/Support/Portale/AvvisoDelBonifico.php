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
        self::mandaPerLeRate(collect([$rata]), $esito, $nota);
    }

    /**
     * L'avviso di una segnalazione di più rate (1.13.0-beta.6, cifra unica, Coda 1054): **una** email per persona per la segnalazione, non una per rata,
     * con i titoli delle rate uniti («Scadenza rata 1 - Ordinaria 2027» e «Scadenza rata 3 - Riscaldamento 2026-2027»). Mario Rossi ha segnalato la rata 1
     * e la R3 con un bonifico; lo studio registra l'incasso, e Mario riceve un «Il tuo bonifico è stato registrato», non due.
     *
     * @param  \Illuminate\Support\Collection<int, Evento>  $rate
     */
    public static function mandaPerLeRate(\Illuminate\Support\Collection $rate, string $esito, ?string $nota = null): void
    {
        if ($rate->isEmpty()) {
            return;
        }
        $anagraficaIds = $rate->flatMap(fn (Evento $r) => $r->anagrafiche()->pluck('anagrafiche.id')->all())->unique()->values()->all();
        if ($anagraficaIds === []) {
            return;
        }
        // La richiesta «Usa il credito» (rilievo V1 della tappa 5): il segno sulle rate, e l'email non parla di un bonifico.
        $delCredito = $rate->every(fn (Evento $r) => BonificoSegnalabile::richiestaDelCredito(is_array($r->meta) ? $r->meta : []));
        // La riga dell'email mette il titolo fra «»: con più rate i titoli si chiudono e si riaprono, «A» e «B».
        $titoli = $rate->map(fn (Evento $r) => (string) $r->title)->unique()->values()->all();
        $titolo = count($titoli) === 1 ? $titoli[0] : implode('», «', array_slice($titoli, 0, -1)) . '» e «' . $titoli[count($titoli) - 1];

        DB::afterCommit(function () use ($anagraficaIds, $esito, $nota, $titolo, $delCredito) {
            rescue(function () use ($anagraficaIds, $esito, $nota, $titolo, $delCredito) {
                $anagrafiche = (new self)->filterByNotificationPreference(Anagrafica::whereIn('id', $anagraficaIds), NotificationType::TRANSFER_REVIEWED->value)
                    ->get()->values();
                if ($anagrafiche->isNotEmpty()) {
                    Notification::send(DestinatariDelPortale::degliAccount($anagrafiche), new BonificoRivistoNotification($esito, $titolo, $nota, $delCredito));
                }
            });
        });
    }
}

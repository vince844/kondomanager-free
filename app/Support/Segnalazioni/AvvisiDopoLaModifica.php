<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Segnalazioni;

use App\Events\Notifiche\DestinatariDaAvvisare;
use App\Models\Anagrafica;
use App\Models\Segnalazione;
use App\Services\Notifiche\DestinatariNotifica;
use Illuminate\Support\Collection;

/**
 * Chi va avvisato dopo una modifica della segnalazione, e con quale dei due avvisi. Era un metodo privato di
 * `SegnalazioneController`; sta qui perché lo usano anche le azioni in blocco dell'elenco (decisione 943), che devono
 * avvisare come la scheda.
 *
 * Gemella di `Comunicazioni\ComunicazioneController::avvisaDopoLaModifica()`, dove sta la spiegazione per esteso: i nuovi
 * arrivati ricevono l'avviso di *creazione* sempre, chi c'era già riceve quello di *modifica* solo se l'amministratore
 * spunta la casella. L'autore non è mai fra i nuovi arrivati: non riceve «nuova segnalazione» della propria, come
 * all'approvazione (`SendApprovedSegnalazioneNotificationToUser`).
 */
final class AvvisiDopoLaModifica
{
    /** I destinatari prima della modifica: si leggono prima di salvare e si passano a `avvisa()`. */
    public static function destinatariPrima(Segnalazione $segnalazione): Collection
    {
        return app(DestinatariNotifica::class)->perModello($segnalazione);
    }

    /**
     * @param  Collection<int, int>  $destinatariPrima
     * @param  array<string, mixed>  $validated
     */
    public static function avvisa(Segnalazione $oggetto, Collection $destinatariPrima, array $validated): void
    {
        $destinatariDopo = app(DestinatariNotifica::class)->perModello($oggetto->fresh());

        $dellAutore = $oggetto->created_by === null
            ? collect()
            : Anagrafica::where('user_id', $oggetto->created_by)->pluck('id');

        $nuovi = $destinatariDopo->diff($destinatariPrima)->diff($dellAutore)->values()->all();

        if ($nuovi !== []) {
            DestinatariDaAvvisare::dispatch($oggetto, $nuovi, 'nuovo');
        }

        if (! ($validated['avvisa_destinatari'] ?? false)) {
            return;
        }

        $giaDestinatari = $destinatariDopo->intersect($destinatariPrima)->values()->all();

        if ($giaDestinatari !== []) {
            DestinatariDaAvvisare::dispatch($oggetto, $giaDestinatari, 'aggiornato');
        }
    }
}

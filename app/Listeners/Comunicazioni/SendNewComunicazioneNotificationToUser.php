<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Listeners\Comunicazioni;

use App\Support\Comunicazioni\AvvisoDellaComunicazioneNuova;
use App\Support\Notifiche\DestinatariDelPortale;
use App\Events\Comunicazioni\NotifyUserOfCreatedComunicazione;
use App\Models\Anagrafica;
use App\Services\Notifiche\DestinatariNotifica;
use App\Traits\FilterByNotificationPreference;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;

class SendNewComunicazioneNotificationToUser implements ShouldQueue
{
    use FilterByNotificationPreference;

    /**
     * La platea è quella di `DestinatariNotifica`, letta dall'archivio e non dai dati del modulo:
     * una bozza o una comunicazione in moderazione non avvisa nessuno (Coda 198); l'avviso
     * parte alla prima pubblicazione, dalla modifica o dall'approvazione. La mail parte solo per
     * ciò che il destinatario può aprire. Di quella platea solo chi c'era già alla creazione: chi è
     * aggiunto mentre l'avviso aspetta in coda ha il suo dalla modifica.
     */
    public function handle(NotifyUserOfCreatedComunicazione $event): void
    {
        try {
            $platea = NotifyUserOfCreatedComunicazione::soloDiAllora($event, app(DestinatariNotifica::class)->perModello($event->comunicazione));

            if ($platea->isEmpty()) {
                return;
            }

            $query = Anagrafica::whereIn('id', $platea);

            // Chi lo crea non riceve l'annuncio della propria (Coda 302): la creazione dal pannello passa di
            // qui, e chi ha anche un'anagrafica nel palazzo era nella platea. L'approvazione e la
            // creazione dal portale lo escludono già (`SendApprovedComunicazioneNotificationToUser`).
            $creatore = $event->comunicazione->created_by;

            // «Comunicazione da confermare» al posto di «Nuova comunicazione» quando lo studio chiede la conferma di lettura: uno dei due, mai insieme.
            $anagrafiche = $this->filterByNotificationPreference($query, AvvisoDellaComunicazioneNuova::tipo($event->comunicazione))
                ->get()
                ->reject(fn (Anagrafica $a) => $creatore !== null && (int) $a->user_id === (int) $creatore)
                ->values();

            if ($anagrafiche->isNotEmpty()) {
                // All'email dell'account di chi ce l'ha, non a quella dell'anagrafica (decisione 1477, `DestinatariDelPortale`).
                Notification::send(DestinatariDelPortale::degliAccount($anagrafiche), AvvisoDellaComunicazioneNuova::per($event->comunicazione));
            }

        } catch (\Exception $e) {
            Log::error("NotifyUsersOfNewComunicazione error for comunicazione ID {$event->comunicazione->id}: " . $e->getMessage());
        }
    }
}

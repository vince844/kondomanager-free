<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Listeners\Comunicazioni;

use App\Support\Comunicazioni\AvvisoDellaComunicazioneNuova;
use App\Support\Notifiche\DestinatariDelPortale;
use App\Enums\NotificationType;
use App\Events\Comunicazioni\NotifyUserOfApprovedComunicazione;
use App\Models\Anagrafica;
use App\Models\User;
use App\Notifications\Comunicazioni\ApprovedComunicazioneNotification;
use App\Services\Notifiche\DestinatariNotifica;
use App\Traits\FilterByNotificationPreference;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;

class SendApprovedComunicazioneNotificationToUser implements ShouldQueue
{
    use FilterByNotificationPreference;

    public function handle(NotifyUserOfApprovedComunicazione $event): void
    {
        $comunicazione = $event->comunicazione;
        $user = $event->user;

        try {
            $creator = $comunicazione->createdBy;

            if ($creator && $this->isUserEligibleForNotification($creator, NotificationType::APPROVED_COMMUNICATION->value)) {
                Notification::send($creator, new ApprovedComunicazioneNotification($comunicazione, $user));
            }

            // Coda 302 (e 198): la platea è quella di `DestinatariNotifica`, la stessa dell'elenco
            // del portale: le persone collegate se è indirizzata a qualcuno, i condomìni collegati
            // se non lo è a nessuno, l'autore e le persone collegate se è privata. Il creatore
            // riceve l'avviso «approvata» qui sopra.
            $platea = app(DestinatariNotifica::class)->perModello($comunicazione);

            if ($platea->isNotEmpty()) {
                $query = Anagrafica::whereIn('id', $platea);

                // «Comunicazione da confermare» al posto di «Nuova comunicazione» quando lo studio chiede la conferma di lettura: uno dei due.
                $anagrafiche = $this->filterByNotificationPreference($query, AvvisoDellaComunicazioneNuova::tipo($comunicazione))
                    ->get();

                if ($creator !== null) {
                    $anagrafiche = $anagrafiche->reject(fn ($a) => $a->user_id === $creator->id);
                }

                $anagrafiche = $anagrafiche->values();

                if ($anagrafiche->isNotEmpty()) {
                    // All'email dell'account di chi ce l'ha, non a quella dell'anagrafica (decisione 1477, `DestinatariDelPortale`).
                    Notification::send(DestinatariDelPortale::degliAccount($anagrafiche), AvvisoDellaComunicazioneNuova::per($comunicazione));
                }
            }

        } catch (\Exception $e) {
            Log::error("NotifyUsersOfApprovedComunicazione error for comunicazione ID {$comunicazione->id}: " . $e->getMessage());
        }
    }

    private function isUserEligibleForNotification(User $user, string $notificationType): bool
    {
        return $this->filterByNotificationPreference(
            User::where('id', $user->id),
            $notificationType
        )->exists();
    }
}

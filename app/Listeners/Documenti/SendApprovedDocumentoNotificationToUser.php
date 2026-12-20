<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Listeners\Documenti;

use App\Support\Notifiche\DestinatariDelPortale;
use App\Enums\NotificationType;
use App\Events\Documenti\NotifyUserOfApprovedDocumento;
use App\Models\Anagrafica;
use App\Models\User;
use App\Notifications\Documenti\ApprovedDocumentoNotification;
use App\Notifications\Documenti\NewDocumentoNotification;
use App\Services\Notifiche\DestinatariNotifica;
use App\Traits\FilterByNotificationPreference;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Log;

class SendApprovedDocumentoNotificationToUser implements ShouldQueue
{
    use FilterByNotificationPreference;

    /**
     * Handle the event.
     */
    public function handle(NotifyUserOfApprovedDocumento $event): void
    {

        $documento = $event->documento;
        $user = $event->user;


        try {
            $creator = $documento->createdBy;

            if ($creator && $this->isUserEligibleForNotification($creator, NotificationType::APPROVED_ARCHIVE_DOCUMENT->value)) {
                Notification::send($creator, new ApprovedDocumentoNotification($documento, $user));
            }

            // Coda 198: la platea è quella di `DestinatariNotifica`, la stessa della creazione e della
            // modifica: le persone collegate se il documento è indirizzato a qualcuno, altrimenti i
            // condomìni collegati.
            // Il creatore riceve l'avviso «approvato» qui sopra.
            $platea = ! $documento->is_private
                ? app(DestinatariNotifica::class)->perModello($documento)
                : collect();

            if ($platea->isNotEmpty()) {
                $query = Anagrafica::whereIn('id', $platea);

                $anagrafiche = $this->filterByNotificationPreference($query, NotificationType::NEW_ARCHIVE_DOCUMENT->value)
                    ->get();

                if ($creator !== null) {
                    $anagrafiche = $anagrafiche->reject(fn ($a) => $a->user_id === $creator->id);
                }

                $anagrafiche = $anagrafiche->values();

                if ($anagrafiche->isNotEmpty()) {
                    // All'email dell'account di chi ce l'ha, non a quella dell'anagrafica (decisione 1477, `DestinatariDelPortale`).
                    Notification::send(DestinatariDelPortale::degliAccount($anagrafiche), new NewDocumentoNotification($documento));
                }
            }

        } catch (\Exception $e) {
            Log::error("NotifyUsersOfApprovedDocumento error for documento ID {$documento->id}: " . $e->getMessage());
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

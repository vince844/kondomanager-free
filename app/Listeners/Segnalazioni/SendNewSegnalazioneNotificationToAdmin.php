<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Listeners\Segnalazioni;

use App\Support\Notifiche\DestinatariDelPortale;
use App\Enums\NotificationType;
use App\Enums\Permission;
use App\Events\Segnalazioni\NotifyAdminOfCreatedSegnalazione;
use App\Models\Anagrafica;
use App\Models\Segnalazione;
use App\Models\User;
use App\Notifications\Segnalazioni\ApproveSegnalazioneNotification;
use App\Notifications\Segnalazioni\NewSegnalazioneNotification;
use App\Services\Notifiche\DestinatariNotifica;
use App\Traits\FilterByNotificationPreference;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Collection;

class SendNewSegnalazioneNotificationToAdmin implements ShouldQueue
{
    use FilterByNotificationPreference;

    /**
     * Handle the NotifyAdminOfCreatedSegnalazione event.
     *
     * This method notifies administrators and potentially other users (Anagrafiche)
     * when a new Segnalazione is created, based on its approval and privacy status.
     * 
     * - If the Segnalazione is approved and private, only admins are notified.
     * - If it's approved and public, both admins and eligible Anagrafiche are notified.
     * - If not approved, admins receive a notification to approve the Segnalazione.
     * 
     * All notifications respect individual users' notification preferences.
     *
     * @param  \App\Events\NotifyAdminOfCreatedSegnalazione  $event The event containing the Segnalazione and validated data.
     * @return void
     */
    public function handle(NotifyAdminOfCreatedSegnalazione $event): void
    {
        try {

            $segnalazione = $event->segnalazione;

            $adminQuery = User::permission(Permission::ACCESS_ADMIN_PANEL->value);

            $admins = $this->filterByNotificationPreference(
                $adminQuery,
                NotificationType::NEW_TICKET->value
            )->get();

            if ($segnalazione->is_approved) {

                if ($segnalazione->is_private) {

                    Notification::send($admins, new NewSegnalazioneNotification($segnalazione));

                } else {

                    $anagrafiche = $this->getAnagrafiche($segnalazione);

                    // Le persone del palazzo all'email del loro account, non a quella dell'anagrafica (decisione 1477, `DestinatariDelPortale`);
                    // chi è fra gli amministratori e ha anche un'anagrafica nel palazzo riceve una volta sola.
                    $recipients = $admins->concat(DestinatariDelPortale::degliAccount($anagrafiche))
                        ->unique(fn ($chi) => $chi::class . ':' . $chi->getKey())
                        ->values();

                    Notification::send($recipients, new NewSegnalazioneNotification($segnalazione));
                }

            } else {

                Notification::send($admins, new ApproveSegnalazioneNotification($segnalazione));
                
            }
        
        } catch (\Exception $e) {
            Log::error("NotifyAdminsOfNewSegnalazione error for comunicazione ID {$event->segnalazione->id}: " . $e->getMessage());
        }
    }

    /**
     * Retrieve a filtered collection of Anagrafica records related to the given Segnalazione.
     *
     * La platea è quella di `DestinatariNotifica` (Coda 302): chi trova la segnalazione nell'elenco
     * del portale, filtrata per le preferenze del tipo NEW_TICKET, senza il creatore, con la stessa
     * regola dell'elenco. Gli indirizzi doppi li toglie `DestinatariDelPortale::degliAccount()`.
     *
     * @param  \App\Models\Segnalazione $segnalazione The Segnalazione instance to base the filtering on.
     * @return \Illuminate\Support\Collection A collection of filtered Anagrafica models.
     */
    private function getAnagrafiche(Segnalazione $segnalazione): Collection
    {

        $anagraficheQuery = Anagrafica::whereIn('id', app(DestinatariNotifica::class)->perModello($segnalazione));

        $filtered = $this->filterByNotificationPreference($anagraficheQuery, NotificationType::NEW_TICKET->value)->get();

        return $filtered
            ->reject(fn ($a) => $a->user_id === $segnalazione->created_by)
            ->values();
   
    }
}

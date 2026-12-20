<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Listeners\Comunicazioni;

use App\Support\Comunicazioni\AvvisoDellaComunicazioneNuova;
use App\Support\Notifiche\DestinatariDelPortale;
use App\Enums\NotificationType;
use App\Enums\Permission;
use App\Events\Comunicazioni\NotifyAdminOfCreatedComunicazione;
use App\Models\Anagrafica;
use App\Models\Comunicazione;
use App\Models\User;
use App\Notifications\Comunicazioni\ApproveComunicazioneNotification;
use App\Notifications\Comunicazioni\NewComunicazioneNotification;
use App\Services\Notifiche\DestinatariNotifica;
use App\Traits\FilterByNotificationPreference;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Collection;
use Illuminate\Contracts\Queue\ShouldQueue;

class SendNewComunicazioneNotificationToAdmin implements ShouldQueue
{
    use FilterByNotificationPreference;

    public function handle(NotifyAdminOfCreatedComunicazione $event): void
    {
        try {

            $comunicazione = $event->comunicazione;
            $validated = $event->validated;

            $adminQuery = $comunicazione->is_approved
                ? User::permission(Permission::APPROVE_COMUNICAZIONI->value)
                : User::permission(Permission::PUBLISH_COMUNICAZIONI->value);

            $admins = $this->filterByNotificationPreference(
                $adminQuery,
                NotificationType::NEW_COMMUNICATION->value
            )->get();

            if ($comunicazione->is_approved) {

                if ($comunicazione->is_private) {

                    Notification::send($admins, new NewComunicazioneNotification($comunicazione));

                } else {

                    $anagrafiche = $this->getAnagrafiche($comunicazione, $validated);

                    // Le persone del palazzo all'email del loro account, non a quella dell'anagrafica (decisione 1477, `DestinatariDelPortale`);
                    // chi è fra gli amministratori e ha anche un'anagrafica nel palazzo riceve una volta sola.
                    $palazzo = DestinatariDelPortale::degliAccount($anagrafiche);

                    if (AvvisoDellaComunicazioneNuova::chiedeLaConferma($comunicazione)) {
                        // Lo studio riceve «Nuova comunicazione», le persone del palazzo «Comunicazione da confermare»: chi è in tutte e due una sola.
                        $chiave = fn ($chi) => $chi::class . ':' . $chi->getKey();
                        $soloStudio = $admins->reject(fn ($chi) => $palazzo->contains(fn ($p) => $chiave($p) === $chiave($chi)))->values();
                        Notification::send($soloStudio, new NewComunicazioneNotification($comunicazione));
                        Notification::send($palazzo, AvvisoDellaComunicazioneNuova::per($comunicazione));
                    } else {
                        $recipients = $admins->concat($palazzo)
                            ->unique(fn ($chi) => $chi::class . ':' . $chi->getKey())
                            ->values();

                        Notification::send($recipients, new NewComunicazioneNotification($comunicazione));
                    }

                }

            } else {

                Notification::send($admins, new ApproveComunicazioneNotification($comunicazione));
                
            }

        } catch (\Exception $e) {
            Log::error("NotifyAdminsOfNewComunicazione error for comunicazione ID {$event->comunicazione->id}: " . $e->getMessage());
        }
    }

    /**
     * La platea è quella di `DestinatariNotifica` (Coda 302), letta dall'archivio: la stessa
     * dell'elenco del portale, senza il creatore.
     */
    private function getAnagrafiche(Comunicazione $comunicazione, array $validated): Collection
    {
        $query = Anagrafica::whereIn('id', app(DestinatariNotifica::class)->perModello($comunicazione));

        $filtered = $this->filterByNotificationPreference($query, AvvisoDellaComunicazioneNuova::tipo($comunicazione))->get();
        
        return $filtered
            ->reject(fn ($a) => $a->user_id === $validated['created_by'])
            ->values();
    }
}

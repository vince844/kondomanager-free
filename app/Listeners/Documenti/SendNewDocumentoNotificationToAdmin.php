<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Listeners\Documenti;

use App\Support\Notifiche\DestinatariDelPortale;
use App\Enums\NotificationType;
use App\Enums\Permission;
use App\Events\Documenti\NotifyAdminOfCreatedDocumento;
use App\Models\Anagrafica;
use App\Models\Documento;
use App\Models\User;
use App\Notifications\Documenti\ApproveDocumentoNotification;
use App\Notifications\Documenti\NewDocumentoNotification;
use App\Services\Notifiche\DestinatariNotifica;
use App\Traits\FilterByNotificationPreference;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

class SendNewDocumentoNotificationToAdmin implements ShouldQueue
{
    use FilterByNotificationPreference;

    /**
     * Handle the event.
     */
    public function handle(NotifyAdminOfCreatedDocumento $event): void
    {
         try {

            $documento = $event->documento;
            $validated = $event->validated;

            $adminQuery = $documento->is_approved
                ? User::permission(Permission::APPROVE_ARCHIVE_DOCUMENTS->value)
                : User::permission(Permission::PUBLISH_ARCHIVE_DOCUMENTS->value);

            $admins = $this->filterByNotificationPreference(
                $adminQuery,
                NotificationType::NEW_ARCHIVE_DOCUMENT->value
            )->get();

            if ($documento->is_approved) {

                if ($documento->is_private) {

                    Notification::send($admins, new NewDocumentoNotification($documento));

                } else {

                    $anagrafiche = $this->getAnagrafiche($documento, $validated);

                    // Le persone del palazzo all'email del loro account, non a quella dell'anagrafica (decisione 1477, `DestinatariDelPortale`);
                    // chi è fra gli amministratori e ha anche un'anagrafica nel palazzo riceve una volta sola.
                    $recipients = $admins->concat(DestinatariDelPortale::degliAccount($anagrafiche))
                        ->unique(fn ($chi) => $chi::class . ':' . $chi->getKey())
                        ->values();

                    Notification::send($recipients, new NewDocumentoNotification($documento));

                }

            } else {

                Notification::send($admins, new ApproveDocumentoNotification($documento, $event->fileCambiato));
                
            }

        } catch (\Exception $e) {
            Log::error("NotifyAdminsOfNewDocumento error for documento ID {$event->documento->id}: " . $e->getMessage());
        }
    }

    /**
     * La platea è quella di `DestinatariNotifica` (Coda 302), letta dall'archivio: la stessa
     * dell'elenco del portale, senza il creatore.
     */
    private function getAnagrafiche(Documento $documento, array $validated): Collection
    {
        $query = Anagrafica::whereIn('id', app(DestinatariNotifica::class)->perModello($documento));

        $filtered = $this->filterByNotificationPreference($query, NotificationType::NEW_ARCHIVE_DOCUMENT->value)->get();
        
        return $filtered
            ->reject(fn ($a) => $a->user_id === $validated['created_by'])
            ->values();
    }
}

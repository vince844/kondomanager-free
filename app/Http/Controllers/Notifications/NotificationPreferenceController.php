<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Notifications;

use App\Support\Notifiche\PreferenzeDegliAvvisi;
use App\Http\Controllers\Controller;
use App\Models\NotificationPreference;
use App\Services\NotificationPreferenceService;
use App\Traits\HandleFlashMessages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class NotificationPreferenceController extends Controller
{
    use HandleFlashMessages;

    /**
     * Displays the notification preferences settings page for the authenticated user.
     *
     * This method retrieves the available notification types for the user, considering their roles and permissions.
     * It fetches the configuration for both common and admin notification types and merges them if the user is an admin.
     * The saved notification preferences are loaded and then mapped to include the type, label, description, and the 
     * current enabled status for each notification. The result is passed to the view for rendering.
     *
     * @return \Inertia\Response The response object for rendering the notification preferences page.
     * 
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException If there is an issue with loading user notification preferences.
     */
    public function index(NotificationPreferenceService $service): Response
    {

        $user = Auth::user();

        $types = $service->getVisibleNotificationTypes($user);

        $saved = $user->notificationPreferences()
            ->pluck('enabled', 'type')
            ->toArray();

        $preferences = collect($types)->map(function ($meta, $type) use ($saved, $user) {
            $labelKey = "settings.notification_types.{$type}.label";
            $descKey = "settings.notification_types.{$type}.description";

            return [
                'type' => $type,
                'label' => __($labelKey),
                'description' => __($descKey),
                // Senza una scelta salvata, il predefinito del tipo (decisione 1479): la pagina dice ciò che parte.
                'enabled' => $saved[$type] ?? PreferenzeDegliAvvisi::accesa($user, $type),
            ];
        })->values();

        return Inertia::render('settings/Notifications', [
            'preferences' => $preferences,
        ]);

    }

    /**
     * Update the notification preferences for the authenticated user.
     *
     * This method accepts a request containing the user's notification preferences,
     * validates the data, and updates or creates the preference records for the user.
     *
     * @param \Illuminate\Http\Request $request The incoming request containing the user's preferences.
     * 
     * @return \Illuminate\Http\RedirectResponse A redirect response to the previous page.
     */
    public function update(Request $request, NotificationPreferenceService $service): RedirectResponse
    {
        $user = Auth::user();

        try {

            // Validate the incoming request data
            $data = $request->validate([
                'preferences' => 'required|array',
                'preferences.*.type' => 'required|string',
                'preferences.*.enabled' => 'required|boolean',
            ]);

            // Le voci riservate agli amministratori, mandate da chi non lo è, non si scrivono (decisione 884 (2)): le altre si salvano, anche da una
            // pagina aperta prima che la voce sparisse.
            $negati = $service->tipiRiservatiNegati($user);

            // Bulk update or create notification preferences for the user
            $preferences = collect($data['preferences'])
                ->reject(fn ($pref) => in_array($pref['type'], $negati, true))
                ->map(function ($pref) use ($user) {
                    return [
                        'user_id' => $user->id,
                        'type' => $pref['type'],
                        'enabled' => $pref['enabled']
                    ];
                })
                ->values();

            NotificationPreference::upsert(
                $preferences->toArray(),
                ['user_id', 'type'],
                ['enabled']
            );

            return back()->with(
                $this->flashSuccess(__('impostazioni.success_update_notification_preferences'))
            );

        } catch (\Exception $e) {

            // Log any unexpected errors for debugging
            Log::error('Error updating notification preferences for user ' . $user->id . ': ' . $e->getMessage());

            return back()->with(
                $this->flashError(__('impostazioni.error_update_notification_preferences'))
            );

        }
    }
}

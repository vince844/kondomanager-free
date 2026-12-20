<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Segnalazioni;

use App\Events\Segnalazioni\NotifyUserOfApprovedSegnalazione;
use App\Http\Controllers\Controller;
use App\Models\Segnalazione;
use App\Support\PortaleCondomini;
use App\Traits\HandleFlashMessages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class SegnalazioneApprovalController extends Controller
{
    use HandleFlashMessages;

    /**
     * Toggles the approval status of a Segnalazione and notifies the user if approved.
     *
     * Authorizes the current user to approve the Segnalazione, then updates its approval status.
     * If approved, it dispatches a notification to the user. Exceptions during status update
     * or email notification are logged and handled with appropriate flash messages.
     *
     * @param \Illuminate\Http\Request $request
     * @param \App\Models\Segnalazione $segnalazione The segnalazione entity to be approved or unapproved.
     *
     * @return \Illuminate\Http\RedirectResponse Redirect response with a success or error message.
     *
     * @throws \Illuminate\Auth\Access\AuthorizationException If the user is not authorized to approve the segnalazione.
     */
    public function __invoke(Request $request, Segnalazione $segnalazione): RedirectResponse
    {
        Gate::authorize('approve', $segnalazione);

        $validated = $request->validate([
            'is_approved' => ['sometimes', 'boolean'],
        ]);

        if (array_key_exists('is_approved', $validated)) {
            $willBeApproved = (bool) $validated['is_approved'];
            if ((bool) $segnalazione->is_approved === $willBeApproved) {
                return back();
            }
        } else {
            $willBeApproved = ! $segnalazione->is_approved;
        }

        // Decisione 1555 (1), come le comunicazioni e i documenti: con il portale dei condòmini spento l'approvazione vale, ma la
        // segnalazione resta non pubblicata e l'email a chi l'ha scritta non parte. Vale per la card, la scheda e il blocco.
        $portaleSpento = PortaleCondomini::spento();

        try {
            // Update approval and publication state
            $segnalazione->is_approved = $willBeApproved;
            $segnalazione->is_published = $willBeApproved && ! $portaleSpento;
            $segnalazione->save();

            if ($willBeApproved && $portaleSpento) {
                return back()->with($this->flashWarning(PortaleCondomini::SEGNALAZIONE_APPROVATA_NON_PUBBLICATA));
            }

            // Dispatch notification only if approved
            if ($willBeApproved) {

                try {
                    
                    NotifyUserOfApprovedSegnalazione::dispatch($segnalazione, Auth::user());

                } catch (\Exception $emailException) {

                    Log::error('Error sending email for approved ticket ID: ' . $segnalazione->id . ' - ' . $emailException->getMessage());

                    return back()->with(
                        $this->flashWarning(__('segnalazioni.error_notify_approved_ticket'))
                    );

                }
                
            }

            $message = $willBeApproved
                ? $this->flashSuccess(__('segnalazioni.success_approve_ticket'))
                : $this->flashWarning(__('segnalazioni.success_unapprove_ticket'));

            return back()->with($message);

        } catch (\Throwable $e) {

            Log::error('Errore durante l\'aggiornamento dello stato di approvazione della segnalazione ID ' . $segnalazione->id . ': ' . $e->getMessage());

            // Error message based on intended state
            $errorMessage = $willBeApproved
                ? __('segnalazioni.error_approve_ticket')
                : __('segnalazioni.error_unapprove_ticket');

            return back()->with(
                $this->flashError($errorMessage)
            );
            
        }
    }
}

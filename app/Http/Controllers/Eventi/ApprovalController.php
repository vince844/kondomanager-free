<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Eventi;

use App\Enums\EventoTipo;
use App\Http\Controllers\Controller;
use App\Models\Evento;
use App\Traits\HandleFlashMessages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class ApprovalController extends Controller
{
     use HandleFlashMessages;

    /**
     * Handle the incoming request.
     */
    public function __invoke(Evento $evento): RedirectResponse
    {
        Gate::authorize('approve', $evento);

        try {

            // Una rata, un compito o la seduta di un'assemblea la scrive il programma, già approvata: senza approvazione sparirebbe dal portale o
            // dall'Action inbox (Coda 931). Si toglie solo a un evento dell'agenda; rimetterla si può sempre.
            if ($evento->is_approved && ! self::siPuoTogliere($evento)) {
                return back()->with($this->flashWarning(__('eventi.unapprove_event_not_allowed')));
            }

            $evento->is_approved = ! $evento->is_approved;
            $evento->save();

            return back()->with($evento->is_approved
                ? $this->flashSuccess(__('eventi.success_approve_event'))
                : $this->flashWarning(__('eventi.success_unapprove_event')));

        } catch (\Throwable $e) {
        
            Log::error('Errore durante l\'aggiornamento dello stato di approvazione evento ID ' . $evento->id . ': ' . $e->getMessage());

            return back()->with(
                $this->flashError(__('eventi.error_approve_event'))
            );
        }
    }

    /** Un evento scritto in agenda da una persona: senza un tipo nei dati, né un elemento collegato. */
    private static function siPuoTogliere(Evento $evento): bool
    {
        return in_array($evento->tipo, [null, EventoTipo::AGENDA], true)
            && data_get($evento->meta, 'type') === null
            && $evento->eventable_type === null;
    }
}

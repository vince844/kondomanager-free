<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Inviti;

use App\Http\Controllers\Controller;
use App\Models\Invito;
use App\Support\Inviti\RinnovoInvito;
use App\Support\PortaleCondomini;
use App\Traits\HandleFlashMessages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * «Rinnova» nel menu della card di un invito scaduto (decisione 994): allo stesso indirizzo parte un invito nuovo di tre
 * giorni (`RinnovoInvito`). Se l'invito non si rinnova il messaggio dice perché. Con il portale dei condòmini spento non
 * parte, come da «Invita» (`InvitoController::store`).
 */
class RinnovoInvitoController extends Controller
{
    use HandleFlashMessages;

    public function __invoke(Invito $inviti): RedirectResponse
    {
        Gate::authorize('rinnova', $inviti);

        // Portale spento (decisione 1108 (2)): come `InvitoController::store`, dopo il permesso.
        if (PortaleCondomini::spento()) {
            return back()->with($this->flashWarning(PortaleCondomini::INVITI_SPENTI));
        }

        $motivo = RinnovoInvito::perche($inviti);
        if ($motivo !== null) {
            // Per chi ha già un account le frasi sono quelle dell'invio (Coda 945): dicono di collegarlo dalla sua scheda.
            $chiave = in_array($motivo, ['account', 'account_senza_dati'], true) ? "users.esito_invio.{$motivo}" : "users.rinnovo.{$motivo}";

            return back()->with($this->flashWarning(__($chiave, ['email' => $inviti->email])));
        }

        try {
            $nuovo = RinnovoInvito::rinnova($inviti);
        } catch (Throwable $e) {
            Log::error('Error renewing invite: ' . $e->getMessage());

            return back()->with($this->flashError(__('users.rinnovo.errore')));
        }

        return back()->with($this->flashSuccess(__('users.rinnovo.fatto', [
            'email' => $nuovo->email,
            'data'  => $nuovo->expires_at->format('d/m/Y'),
        ])));
    }
}

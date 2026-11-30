<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Documenti;

use App\Http\Controllers\Controller;
use App\Models\Documento;
use App\Traits\HandleFlashMessages;
use App\Traits\ScaricaEApprovaDocumento;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class DocumentoApprovalController extends Controller
{
    use HandleFlashMessages, ScaricaEApprovaDocumento;

    /**
     * Handle the incoming request.
     *
     * L'interruttore dell'archivio: lavora sui documenti dell'archivio, quelli senza un proprietario. Un documento di una
     * persona, di un fornitore, di un'unità o di una fattura per questa rotta non c'è (404): si approva dalla pagina del
     * proprietario, con il suo permesso.
     */
    public function __invoke(Documento $documento): RedirectResponse
    {
        Gate::authorize('approve', $documento);

        abort_unless($documento->documentable_type === null, 404);

        // «Approva» della pagina di modifica (`solo_approva`) approva soltanto: da una pagina rimasta aperta, su un documento che
        // qualcuno ha già approvato, l'interruttore toglierebbe l'approvazione.
        if (request()->boolean('solo_approva') && $documento->is_approved) {
            return back()->with($this->flashSuccess(__('documenti.success_approve_document')));
        }

        return $this->alternaLApprovazione($documento);
    }
}

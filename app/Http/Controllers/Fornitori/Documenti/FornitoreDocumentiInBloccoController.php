<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Fornitori\Documenti;

use App\Http\Controllers\Controller;
use App\Http\Requests\InBloccoRequest;
use App\Models\Documento;
use App\Models\Fornitore;
use App\Services\Documenti\ArchivioDocumenti;
use App\Services\Documenti\VersioniDeiDocumenti;
use App\Support\InBlocco\ApplicaInBlocco;
use App\Traits\DocumentiDelProprietarioInBlocco;
use App\Traits\HandleFlashMessages;
use App\Traits\RispondeInBlocco;
use App\Traits\ZipDeiDocumenti;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Le azioni in blocco della linguetta «Documenti» del fornitore (decisione 1006), sui documenti scelti con la casella:
 * «Scarica ZIP» con la scheda del fornitore (`FornitorePolicy::view`), come scaricarne uno; «Elimina», con le versioni di
 * prima, con «Modifica anagrafiche» (`FornitorePolicy::update`), come il suo «Elimina». Niente «Pubblica»: il fornitore non
 * ha un'area riservata. Valgono solo per i documenti di questo fornitore (`DocumentiDelProprietarioInBlocco`).
 */
class FornitoreDocumentiInBloccoController extends Controller
{
    use DocumentiDelProprietarioInBlocco;
    use HandleFlashMessages;
    use RispondeInBlocco;
    use ZipDeiDocumenti;

    public function zip(InBloccoRequest $request, Fornitore $fornitore, ArchivioDocumenti $archivio): BinaryFileResponse|RedirectResponse
    {
        Gate::authorize('view', $fornitore);

        return $this->zipDeiDocumenti($this->documentiDelProprietario($fornitore, $request->ids())->get(), $archivio);
    }

    public function elimina(InBloccoRequest $request, Fornitore $fornitore, VersioniDeiDocumenti $versioni): RedirectResponse
    {
        Gate::authorize('update', $fornitore);

        $esito = $this->aOgnunoDelProprietario($fornitore, $request->ids(), function (Documento $d) use ($versioni) {
            DB::transaction(fn () => $versioni->elimina($d));

            return ApplicaInBlocco::FATTO;
        });

        return $this->rispostaInBlocco($esito, [trans_choice('documenti.in_blocco.eliminati', $esito['fatti'], ['count' => $esito['fatti']])], 'documenti.in_blocco');
    }
}

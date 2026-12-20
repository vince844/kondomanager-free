<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Anagrafiche\Documenti;

use App\Http\Controllers\Controller;
use App\Http\Requests\InBloccoRequest;
use App\Models\Anagrafica;
use App\Models\Documento;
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
 * Le azioni in blocco della linguetta «Documenti» della persona (decisione 1006), sui documenti scelti con la casella:
 *
 * - «Scarica ZIP» con la scheda della persona («Visualizza anagrafiche», `AnagraficaPolicy::view`), come scaricarne uno;
 * - «Pubblica» e «Nascondi» (la persona lo vede o no nella sua area riservata), ed «Elimina» con le versioni di prima,
 *   con «Modifica anagrafiche» (`AnagraficaPolicy::update`), come il modulo del documento e il suo «Elimina».
 *
 * Valgono solo per i documenti di questa persona (`DocumentiDelProprietarioInBlocco`).
 */
class AnagraficaDocumentiInBloccoController extends Controller
{
    use DocumentiDelProprietarioInBlocco;
    use HandleFlashMessages;
    use RispondeInBlocco;
    use ZipDeiDocumenti;

    public function zip(InBloccoRequest $request, Anagrafica $anagrafica, ArchivioDocumenti $archivio): BinaryFileResponse|RedirectResponse
    {
        Gate::authorize('view', $anagrafica);

        return $this->zipDeiDocumenti($this->documentiDelProprietario($anagrafica, $request->ids())->get(), $archivio);
    }

    public function pubblica(InBloccoRequest $request, Anagrafica $anagrafica): RedirectResponse
    {
        return $this->pubblicazione($request, $anagrafica, true);
    }

    public function nascondi(InBloccoRequest $request, Anagrafica $anagrafica): RedirectResponse
    {
        return $this->pubblicazione($request, $anagrafica, false);
    }

    public function elimina(InBloccoRequest $request, Anagrafica $anagrafica, VersioniDeiDocumenti $versioni): RedirectResponse
    {
        Gate::authorize('update', $anagrafica);

        $esito = $this->aOgnunoDelProprietario($anagrafica, $request->ids(), function (Documento $d) use ($versioni) {
            DB::transaction(fn () => $versioni->elimina($d));

            return ApplicaInBlocco::FATTO;
        });

        return $this->rispostaInBlocco($esito, [trans_choice('documenti.in_blocco.eliminati', $esito['fatti'], ['count' => $esito['fatti']])], 'documenti.in_blocco');
    }

    private function pubblicazione(InBloccoRequest $request, Anagrafica $anagrafica, bool $pubblica): RedirectResponse
    {
        Gate::authorize('update', $anagrafica);

        $esito = $this->aOgnunoDelProprietario($anagrafica, $request->ids(), function (Documento $d) use ($pubblica) {
            if ((bool) $d->is_published === $pubblica) {
                return ApplicaInBlocco::GIA;
            }

            $d->update(['is_published' => $pubblica]);

            return ApplicaInBlocco::FATTO;
        });

        $chiave = $pubblica ? 'pubblicati' : 'nascosti';
        $frasi = [];
        if ($esito['fatti'] > 0) {
            $frasi[] = trans_choice("documenti.in_blocco.{$chiave}", $esito['fatti'], ['count' => $esito['fatti']]);
        }
        if ($esito['gia'] > 0) {
            $frasi[] = trans_choice("documenti.in_blocco.gia_{$chiave}", $esito['gia'], ['count' => $esito['gia']]);
        }

        return $this->rispostaInBlocco($esito, $frasi, 'documenti.in_blocco');
    }
}

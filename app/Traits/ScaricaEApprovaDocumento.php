<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Traits;

use App\Events\Documenti\NotifyUserOfApprovedDocumento;
use App\Models\Documento;
use App\Services\Documenti\ArchivioDocumenti;
use App\Support\PortaleCondomini;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Scaricare un documento e cambiarne l'approvazione: lo stesso lavoro dall'archivio (`Documenti\DocumentoController`,
 * `DocumentoApprovalController`) e dalle pagine dei proprietari, il fornitore e l'unità. Chi usa il trait ha già deciso
 * il permesso e che il documento è della sua pagina.
 *
 * Richiede `HandleFlashMessages` nella classe che lo usa.
 */
trait ScaricaEApprovaDocumento
{
    /**
     * Il file del documento, con il nome di scaricamento di `Documento::nomeDiScaricamento()`.
     *
     * @return \Symfony\Component\HttpFoundation\StreamedResponse|\Symfony\Component\HttpFoundation\BinaryFileResponse|RedirectResponse
     */
    protected function scaricaIlDocumento(Documento $documento)
    {
        try {

            if (! app(ArchivioDocumenti::class)->esiste($documento->path)) {
                return redirect()->back()->with(
                    $this->flashError(__('documenti.file_not_found'))
                );
            }

            return app(ArchivioDocumenti::class)->scarica($documento->path, $documento->nomeDiScaricamento());

        } catch (\Exception $e) {

            Log::error('Error downloading documento archivio', [
                'document_id' => $documento->id,
                'message'     => $e->getMessage(),
            ]);

            return redirect()->back()->with(
                $this->flashError(__('documenti.error_downloading_document'))
            );
        }
    }

    /**
     * Approvato diventa non approvato e viceversa, e chi ha caricato il documento riceve l'avviso dell'approvazione. Nell'archivio
     * la pubblicazione segue l'approvazione; nel documento di un'unità, di una persona o di un fornitore no (Coda 1204).
     *
     * Con il portale dei condòmini spento (decisione 1438, la regola delle comunicazioni dalla 1.12.0-beta.16):
     * l'approvazione vale, ma il documento non si pubblica e non parte nessun avviso; la frase lo dice. Lo stesso in blocco
     * (`DocumentiInBloccoController::approva`). Toglierla lo toglie dal portale come sempre.
     */
    protected function alternaLApprovazione(Documento $documento): RedirectResponse
    {
        try {

            $portaleSpento = PortaleCondomini::spento();

            $documento->is_approved = ! $documento->is_approved;

            // Coda 1204: nell'archivio approvare vuol dire pubblicare. Il documento di un soggetto (un'unità, una persona,
            // un fornitore) tiene invece ciò che lo studio ha scelto caricandolo: rimettere un'approvazione tolta non deve
            // rendere «pubblicato» ciò che era ad uso interno.
            if ($documento->documentable_type === null) {
                $documento->is_published = $documento->is_approved && ! $portaleSpento;
            }

            $documento->save();

            if ($documento->is_approved && $portaleSpento) {
                return back()->with($this->flashWarning(PortaleCondomini::DOCUMENTO_APPROVATO_NON_PUBBLICATO));
            }

            if ($documento->is_approved) {

                try {

                    NotifyUserOfApprovedDocumento::dispatch($documento, Auth::user());

                } catch (\Exception $emailException) {

                    Log::error('Error sending email for approved documento ID: ' . $documento->id . ' - ' . $emailException->getMessage());

                    return back()->with(
                        $this->flashWarning(__('documenti.error_notify_approved_document'))
                    );
                }

            }

            // ⚠️ Togliere l'approvazione passa di qui come darla: fino al 03/12/2026 il messaggio era lo stesso, «approvato
            // con successo», anche per un documento appena tolto dal portale.
            return back()->with(
                $this->flashSuccess(__($documento->is_approved ? 'documenti.success_approve_document' : 'documenti.success_unapprove_document'))
            );

        } catch (\Throwable $e) {

            Log::error('Errore durante l\'aggiornamento dello stato di approvazione del documento ID ' . $documento->id . ': ' . $e->getMessage());

            return back()->with(
                $this->flashError(__('documenti.error_approve_document'))
            );
        }
    }
}

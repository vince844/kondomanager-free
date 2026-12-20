<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Portale;

use App\Enums\Assemblee\StatoDelega;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portale\DelegaDalPortaleRequest;
use App\Models\Assemblee\Assemblea;
use App\Models\Documento;
use App\Services\Assemblee\Sala\DelegaInPdf;
use App\Services\Assemblee\Sala\DelegheDellAssemblea;
use App\Services\Assemblee\Verbale\PdfDellaCopia;
use App\Services\Documenti\ArchivioDocumenti;
use App\Services\PDF\PdfService;
use App\Support\Portale\AssembleeDelPortale;
use App\Traits\HandleFlashMessages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Le assemblee nel portale dei condòmini (1.13.0-beta.5, tappa 15): l'elenco, la pagina di un'assemblea, la ricerca di chi può avere la delega, «Dai la
 * delega» e «Revoca», e i tre file della persona (il suo avviso, la delega firmata a mano, la copia del verbale pubblicata). Le prop e la regola di chi vede
 * che cosa stanno in {@see AssembleeDelPortale}: qui si controlla solo che l'assemblea sia fra quelle che la persona vede, e **tutto ciò che non vede è un
 * 404**, mai un 403.
 */
class AssembleeDelPortaleController extends Controller
{
    use HandleFlashMessages;

    public function index(Request $request): InertiaResponse
    {
        return Inertia::render('portale/assemblee/Elenco', AssembleeDelPortale::elenco($request));
    }

    /** La pagina; con `?delega=1` («Dai la delega» di un'altra pagina) la finestra della delega si apre da sola, se la delega si può dare. */
    public function show(Request $request, Assemblea $assemblea): InertiaResponse
    {
        AssembleeDelPortale::trovaVisibile($request->user(), $assemblea);

        return Inertia::render('portale/assemblee/Assemblea', AssembleeDelPortale::pagina($request, $assemblea, $request->boolean('delega')));
    }

    /**
     * La ricerca della finestra della delega: i convocati che hanno, per ogni parola scritta, una parola del nome che comincia così (almeno tre lettere), al
     * più dieci. Quando la delega non si può più dare la ricerca non c'è: 404, come per un'assemblea che non vede.
     */
    public function delegabili(Request $request, Assemblea $assemblea): JsonResponse
    {
        AssembleeDelPortale::trovaVisibile($request->user(), $assemblea);
        abort_if(DelegheDellAssemblea::chiusaDalPortale($assemblea) !== null, 404);
        $cerca = $request->query('cerca');

        return response()->json(AssembleeDelPortale::delegabili($request->user(), $assemblea, is_string($cerca) ? $cerca : ''));
    }

    public function store(DelegaDalPortaleRequest $request, Assemblea $assemblea): RedirectResponse
    {
        AssembleeDelPortale::trovaVisibile($request->user(), $assemblea);
        $delega = AssembleeDelPortale::dai($request->user(), $assemblea, $request->validated(), $request->file('file'));

        return back()->with($delega->stato === StatoDelega::RIFIUTATA
            ? $this->flashError(__('portale.delega.messaggi.non_accettata'))
            : $this->flashSuccess(__('portale.delega.messaggi.mandata')));
    }

    public function destroy(Request $request, Assemblea $assemblea): RedirectResponse
    {
        AssembleeDelPortale::trovaVisibile($request->user(), $assemblea);
        AssembleeDelPortale::revoca($request->user(), $assemblea);

        return back()->with($this->flashSuccess(__('portale.delega.messaggi.revocata')));
    }

    /** «Scarica il tuo avviso»: il PDF del suo invio, mai il fascicolo con gli indirizzi degli altri; 404 se non c'è. */
    public function avviso(Request $request, Assemblea $assemblea): Response
    {
        AssembleeDelPortale::trovaVisibile($request->user(), $assemblea);

        return $this->scarica(AssembleeDelPortale::avviso($request->user(), $assemblea));
    }

    /**
     * La delega con il suo file: la sua, o con `?delega=` una ricevuta come delegato; di nessun altro. Il file conservato (la foto o il PDF caricato, o il PDF
     * della firma con l'accesso); per una delega con l'accesso nata prima del suo PDF, il PDF fatto adesso.
     */
    public function delegaFile(Request $request, Assemblea $assemblea): Response
    {
        AssembleeDelPortale::trovaVisibile($request->user(), $assemblea);
        $id = $request->query('delega');
        $id = is_string($id) && ctype_digit($id) ? (int) $id : null;
        $documento = AssembleeDelPortale::fileDellaDelega($request->user(), $assemblea, $id);
        if ($documento !== null) {
            return $this->scarica($documento);
        }
        $delega = AssembleeDelPortale::delegaDelFile($request->user(), $assemblea, $id);
        abort_if($delega === null || $delega->documento_id !== null || ! DelegaInPdf::conAccesso($delega), 404);

        return $this->pdf(app(DelegaInPdf::class)->conLAccesso($delega), DelegaInPdf::nomeDelFile($delega));
    }

    /** «Scarica da firmare»: la delega intestata alla persona, da stampare e firmare; 404 quando la delega non si dà più dal portale. */
    public function moduloDellaDelega(Request $request, Assemblea $assemblea): Response
    {
        AssembleeDelPortale::trovaVisibile($request->user(), $assemblea);
        $pdf = AssembleeDelPortale::moduloDaFirmare($request->user(), $assemblea);
        abort_if($pdf === null, 404);

        return $this->pdf($pdf, DelegaInPdf::nomeDaFirmare($assemblea));
    }

    private function pdf(string $contenuto, string $nome): Response
    {
        return response($contenuto, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="' . $nome . '"']);
    }

    /**
     * La copia registrata del verbale, solo se lo studio l'ha pubblicata nel portale: com'è, da scaricare; con `?come=pdf` come PDF da guardare nel browser
     * (dal `.p7m` il PDF dentro la busta, dall'immagine una pagina A4), o 404 se non si apre come PDF. Chi è convocato solo per alcuni punti non ha la copia
     * intera, che parla anche degli altri: 404, e la pagina gli dice di chiederla allo studio.
     */
    public function verbale(Request $request, Assemblea $assemblea): Response
    {
        AssembleeDelPortale::trovaVisibile($request->user(), $assemblea);
        abort_if(AssembleeDelPortale::soloAlcuniPunti($request->user(), $assemblea), 404);
        $verbale = AssembleeDelPortale::verbaleNelPortale($assemblea);
        $documento = $verbale?->documento_id === null ? null : Documento::query()->find($verbale->documento_id);
        abort_if($documento === null || ! app(ArchivioDocumenti::class)->esiste($documento->path), 404);
        if ($request->query('come') === 'pdf') {
            $pdf = app(PdfDellaCopia::class)->daDocumento($documento);
            abort_if($pdf === null, 404);

            return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'
                . PdfService::nomeFile('verbale-' . ($verbale->numero ?? 'copia'), (string) $assemblea->condominio?->nome, null, 'sottoscritto') . '"']);
        }

        return $this->scarica($documento);
    }

    private function scarica(?Documento $documento): Response
    {
        abort_if($documento === null, 404);

        return app(ArchivioDocumenti::class)->scarica($documento->path, $documento->nomeDiScaricamento());
    }
}

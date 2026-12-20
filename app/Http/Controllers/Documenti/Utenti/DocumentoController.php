<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Documenti\Utenti;

use App\Services\RegistroModifiche\RegistroModifiche;
use App\Enums\Permission;
use App\Events\Documenti\NotifyAdminOfCreatedDocumento;
use App\Services\Documenti\ArchivioDocumenti;
use App\Services\Documenti\VersioniDeiDocumenti;
use App\Http\Controllers\Controller;
use App\Http\Requests\Documento\Utenti\CreateDocumentoRequest;
use App\Http\Requests\Documento\Utenti\UpdateDocumentoRequest;
use App\Http\Resources\Portale\CondominioPortaleResource;
use App\Http\Resources\Portale\DocumentoPortaleResource;
use App\Http\Resources\Documenti\Categorie\CategoriaDocumentoResource;
use App\Models\CategoriaDocumento;
use App\Models\Documento;
use App\Services\DocumentoService;
use App\Traits\HandleFlashMessages;
use App\Traits\HasAnagrafica;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Arr;
use App\Support\Portale\DocumentiDelPortale;

class DocumentoController extends Controller
{
    use HandleFlashMessages, HasAnagrafica;

    /**
     * Create a new controller instance.
     *
     * @param  \App\Services\DocumentoService 
     */
    public function __construct(
        private DocumentoService $documentoService,
    ) {}

    /**
     * Show the form for creating a new resource.
     *
     * Dalla cartella si arriva con `?categoria=`, che il modulo sceglie già; dalla pagina dei documenti del portale («Carica documento», tappa 16 della
     * 1.13.0-beta.5) senza, e la cartella si sceglie nel modulo: con la pagina vuota non c'è ancora una cartella da aprire.
     */
    public function create(Request $request): Response
    {
        Gate::authorize('create', Documento::class);

        $validated = $request->validate([
            'categoria' => ['nullable', 'integer', 'exists:categorie_documento,id']
        ]);

        $anagrafica = $this->getUserAnagrafica();
        $condomini = $anagrafica->condomini;

        return Inertia::render('documenti/user/DocumentiNew', [
            // Coda 260: i propri condomìni con id e nome, senza le note dell'amministratore.
            'condomini' => CondominioPortaleResource::collection($condomini),
            'categoria' => isset($validated['categoria']) ? (int) $validated['categoria'] : null,
            // ⚠️ **L'elenco completo, dalla 1.11.0-beta.10.** Prima non serviva: la categoria era
            // una sola e arrivava dall'indirizzo, invisibile. Ora il condòmino può aggiungerne —
            // ed è il senso della beta — quindi il modulo deve poterle mostrare. Senza questa
            // riga il campo ci sarebbe e resterebbe vuoto, che è peggio del campo assente.
            'categories' => CategoriaDocumentoResource::collection(
                CategoriaDocumento::orderBy('name')->get()
            ),
            // Il limite lo decide il server, non noi.
            'limiteFile' => \App\Support\LimiteCaricamento::etichetta(),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(CreateDocumentoRequest $request, Documento $documento): RedirectResponse
    {
        Gate::authorize('create',$documento);

        $validated = $request->validated();

        /** @var \Illuminate\Http\Request $request */
        if (!$request->hasFile('file') || !$request->file('file')->isValid()) {
            return to_route('user.categorie-documenti.index')->with(
                $this->flashError(__('documenti.no_file_uploaded'))
            );
        }

         try {

            DB::beginTransaction();

            /** @var \Illuminate\Http\Request $request */
            $uploadedFile = $request->file('file');

            $path = app(ArchivioDocumenti::class)->salva($uploadedFile);

            $documento = Documento::create([
                'name'         => $validated['name'],
                'description'  => $validated['description'],
                'path'         => $path,
                'mime_type'    => $uploadedFile->getClientMimeType(),
                'file_size'    => $uploadedFile->getSize(),
                'created_by'   => $validated['created_by'],
                'is_published' => $validated['is_published'],
                'is_approved'  => $validated['is_approved'],
            ]);

            RegistroModifiche::legame($documento, 'categorie', 'Categorie', fn () => $documento->categorie()->attach($validated['categorie']), 'name');

            RegistroModifiche::legame($documento, 'condomini', 'Condomini', fn () => $documento->condomini()->attach($validated['condomini_ids']));

            if ($validated['is_private']) {
                
                $anagrafica = $this->getUserAnagrafica();
                RegistroModifiche::legame($documento, 'anagrafiche', 'Destinatari', fn () => $documento->anagrafiche()->attach($anagrafica));
            }

            DB::commit();

            try {

                $validatedForEvent = Arr::except($validated, ['file']);

                NotifyAdminOfCreatedDocumento::dispatch($validatedForEvent, $documento);

            } catch (\Exception $emailException) {

                // If an error occurs during email sending, log it and set a message for the email failure
                Log::error('Error user sending email for documento ID: ' . $documento->id . ' - ' . $emailException->getMessage());

                return to_route('user.categorie-documenti.index')->with(
                    $this->flashWarning(__('documenti.error_notify_new_document'))
                );

            }

        } catch (\Exception $e) {
            
            DB::rollback();
            
            Log::error('Error creating documento archivio: ' . $e->getMessage());
        
            return to_route('user.categorie-documenti.index')->with(
                $this->flashError(__('documenti.error_create_document'))
            );

        }

        // Il documento che aspetta lo studio lo dice (19/12/2026): chi l'ha caricato lo ritrova nei documenti con «Da approvare», come le sue
        // segnalazioni e comunicazioni in attesa (Coda 389), e gli altri non lo vedono finché lo studio non lo approva.
        if (! $validated['is_approved']) {
            return to_route('user.categorie-documenti.index')->with(
                $this->flashInfo(__('documenti.success_create_document_in_moderation'))
            );
        }

        return to_route('user.categorie-documenti.index')->with(
            $this->flashSuccess(__('documenti.success_create_document'))
        );
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Documento $documento): Response
    {
        Gate::authorize('update',$documento);

        $this->soloDellArchivio($documento);

        // Fino alla 1.11.0-beta.39 questa pagina mandava anche 'condomini' (l'elenco intero,
        // Condominio::all()) e 'anagrafiche' (Anagrafica::all(), con codice fiscale, email, PEC e
        // telefono di tutti) — nessuno dei due era nella dichiarazione dei props di
        // DocumentiEdit.vue, e UpdateDocumentoRequest non accetta né condomini_ids né anagrafiche
        // in ingresso: erano dati morti, mandati al browser di ogni condòmino con questo permesso
        // senza che nulla li leggesse (Coda 183).
        $documento->loadMissing('categorie');

        return Inertia::render('documenti/user/DocumentiEdit', [
            'documento'   => new DocumentoPortaleResource($documento),
            'categories'  => CategoriaDocumentoResource::collection(CategoriaDocumento::all()),
            // Il limite lo decide il server, non noi.
            'limiteFile' => \App\Support\LimiteCaricamento::etichetta(),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateDocumentoRequest $request, Documento $documento): RedirectResponse
    {
        Gate::authorize('update',$documento);

        $this->soloDellArchivio($documento);

        $validated = $request->validated();

        /** @var \Illuminate\Http\Request $request */
        $fileNuovo = $request->hasFile('file') && $request->file('file')->isValid();

        // Il file nuovo torna da approvare (scelta del titolare del 19/12/2026): chi cambia il file senza «Pubblica documenti archivio», il
        // permesso che alla creazione decide se il documento nasce pubblicato (`CreateDocumentoRequest::prepareForValidation()`), lo rimanda
        // allo studio come un documento nuovo. Il nome, la descrizione e le cartelle da soli non toccano l'approvazione.
        $tornaDaApprovare = $fileNuovo && ! $request->user()->hasPermissionTo(Permission::PUBLISH_ARCHIVE_DOCUMENTS->value);

        try {

            DB::beginTransaction();

            if ($fileNuovo) {
                // 1.12.0-beta.13 (§9 del registro delle modifiche): come dall'archivio dello studio, il file nuovo si salva prima e il vecchio resta
                // fra le versioni di prima; se la transazione cade, i file tornano com'erano.
                app(VersioniDeiDocumenti::class)->sostituisci($documento, $request->file('file'));
            }

            // Si scrive solo ciò che cambia davvero: le colonne non hanno un cast, e un `false` sopra lo 0 già salvato conterebbe come una modifica
            // (una riga vuota nel registro, un secondo avviso allo studio per un documento già in attesa).
            $statoNuovo = $tornaDaApprovare
                ? array_map(fn () => false, array_filter(['is_published' => (bool) $documento->is_published, 'is_approved' => (bool) $documento->is_approved]))
                : [];

            $documento->update([
                'name'         => $validated['name'] ?? $documento->name,
                'description'  => $validated['description'] ?? $documento->description,
                'path'         => $documento->path,
                'mime_type'    => $documento->mime_type,
                'file_size'    => $documento->file_size,
                // Coda 303, com'è dal 19/12/2026: l'autore non cambia mai in modifica (chi modifica il documento di un altro con un ruolo su
                // misura non ne diventa l'autore), e la modifica non approva mai (decisione 127.2: si approva solo dall'interruttore
                // dell'amministratore). Fino al 19/12/2026 non toglieva nemmeno l'approvazione, e un file sostituito restava pubblicato senza
                // che lo studio lo rivedesse. Da quel giorno un file nuovo cambiato da chi non pubblica da sé riporta il documento non
                // pubblicato e non approvato: lo studio lo ritrova da approvare come uno nuovo (il compito nell'Action inbox, che segue
                // `is_approved` in `ModerazioneNellInbox`; l'evento della creazione qui sotto; il registro delle modifiche, dal tratto del
                // modello). Senza file nuovo, o con il permesso di pubblicare, pubblicazione e approvazione restano come sono.
                'updated_by'   => Auth::id(),
            ] + $statoNuovo);

            // Solo un documento che era approvato e ora non lo è più va annunciato allo studio: uno già in attesa ha già il suo compito e il suo avviso.
            $tornatoDaApprovare = array_key_exists('is_approved', $statoNuovo);

            // ⚠️ **Solo se il modulo le ha mandate, ed è la protezione che conta di più qui.**
            // Il condòmino arriva a questo modulo da **una** categoria, quella che stava sfogliando.
            // Se il modulo ne mandasse una sola, un condòmino che corregge il nome di un documento
            // che sta in tre categorie **ne cancellerebbe due senza saperlo** — nessun errore,
            // nessun messaggio. È la ragione per cui la tendina multipla va anche qui, e non solo
            // nei moduli dell'amministratore.
            if (isset($validated['categorie'])) {
                RegistroModifiche::legame($documento, 'categorie', 'Categorie', fn () => $documento->categorie()->sync($validated['categorie']), 'name');
            }

            DB::commit();

        } catch (\Exception $e) {
            DB::rollback();
            Log::error('Error user updating documento archivio: ' . $e->getMessage());

            return to_route('user.categorie-documenti.index')->with(
                $this->flashError(__('documenti.error_update_document'))
            );
        }

        if ($tornatoDaApprovare) {
            try {
                // Lo stesso evento della creazione (`store()` qui sopra): l'avviso a chi pubblica i documenti, per la stessa strada di un documento nuovo.
                NotifyAdminOfCreatedDocumento::dispatch([
                    'name'         => $documento->name,
                    'description'  => $documento->description,
                    'created_by'   => $documento->created_by,
                    'is_published' => false,
                    'is_approved'  => false,
                ], $documento, fileCambiato: true);
            } catch (\Exception $emailException) {
                Log::error('Error user sending email for updated documento ID: ' . $documento->id . ' - ' . $emailException->getMessage());

                return to_route('user.categorie-documenti.index')->with(
                    $this->flashWarning(__('documenti.error_notify_updated_document'))
                );
            }
        }

        // Il documento che aspetta lo studio lo dice, come alla creazione.
        if (! $documento->is_approved) {
            return to_route('user.categorie-documenti.index')->with(
                $this->flashInfo(__('documenti.success_update_document_in_moderation'))
            );
        }

        return to_route('user.categorie-documenti.index')->with(
            $this->flashSuccess(__('documenti.success_update_document'))
        );
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Documento $documento): RedirectResponse
    {
        Gate::authorize('delete', $documento);

        $this->soloDellArchivio($documento);

        try {
            // Start a transaction in case you need to roll back
            DB::beginTransaction();

            // 1.12.0-beta.13 (§9, P21): il documento se ne va con le sue versioni di prima; i file si cancellano dopo il commit.
            app(VersioniDeiDocumenti::class)->elimina($documento);

            DB::commit();

            return back()->with(
                $this->flashSuccess(__('documenti.success_delete_document'))
            );

        } catch (\Exception $e) {
            
            DB::rollBack();

            Log::error('Error deleting documento archivio', [
                'document_id' => $documento->id,
                'message'     => $e->getMessage(),
                'trace'       => $e->getTraceAsString(),
            ]);

            return back()->with(
                $this->flashError(__('documenti.error_delete_document'))
            ); 
        }   

    }

    /**
     * Download the specified document file.
     *
     * Il nome di scaricamento lo decide `Documento::nomeDiScaricamento()`, non questo metodo: la
     * stessa regola serve anche al controller dell'area amministratore, e quando viveva in due
     * copie è stata corretta in una sola — è da lì che è nata la segnalazione dal forum che
     * questo metodo chiude.
     *
     * Il disco è `local` **esplicito**, come nei `store()` di entrambe le aree: senza, la lettura
     * andrebbe sul disco di default, che oggi coincide per configurazione ma non per garanzia.
     *
     * @param  \App\Models\Documento $documento
     */
    public function download(Documento $documento)
    {
        Gate::authorize('view',$documento);

        $this->soloDellArchivio($documento);

        try {

            if (!app(ArchivioDocumenti::class)->esiste($documento->path)) {
                return redirect()->back()->with(
                    $this->flashError(__('documenti.file_not_found'))
                );
            }

            // Aperto: da qui il documento non è più «nuovo» per chi lo scarica (decisione 1545).
            DocumentiDelPortale::registraApertura($documento, request()->user());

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
     * Le rotte dei documenti del portale lavorano sui documenti dell'archivio, quelli senza un proprietario, come li
     * mostra il suo elenco (`DocumentoService::getUserBaseQuery`), anche per chi ha il pannello: un documento di una
     * persona, di un fornitore, di un'unità o di una fattura per queste rotte non c'è (404). Si apre e si cambia dalla
     * pagina del proprietario, con il suo permesso.
     */
    private function soloDellArchivio(Documento $documento): void
    {
        abort_unless($documento->documentable_type === null, 404);
    }
}

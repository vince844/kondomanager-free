<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Documenti;

use App\Services\RegistroModifiche\RegistroModifiche;
use App\Events\Documenti\NotifyUserOfCreatedDocumento;
use App\Services\Documenti\ArchivioDocumenti;
use App\Services\Documenti\CardElencoDocumenti;
use App\Services\Documenti\VersioniDeiDocumenti;
use App\Events\Notifiche\DestinatariDaAvvisare;
use App\Services\Notifiche\DestinatariNotifica;
use App\Http\Controllers\Controller;
use App\Http\Requests\Documento\CreateDocumentoRequest;
use App\Http\Requests\Documento\DocumentoIndexRequest;
use App\Http\Requests\Documento\UpdateDocumentoRequest;
use App\Http\Resources\Anagrafica\AnagraficaNomeResource;
use App\Http\Resources\Condominio\CondominioOptionsResource;
use App\Http\Resources\Condominio\CondominioResource;
use App\Http\Resources\Documenti\Categorie\CategoriaDocumentoResource;
use App\Http\Resources\Documenti\DocumentoResource;
use App\Models\Anagrafica;
use App\Models\CategoriaDocumento;
use App\Models\Condominio;
use App\Models\Documento;
use App\Services\DocumentoService;
use App\Support\PortaleCondomini;
use App\Traits\HandleFlashMessages;
use App\Traits\PaginaElenco;
use App\Traits\ScaricaEApprovaDocumento;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;

class DocumentoController extends Controller
{
    use HandleFlashMessages, PaginaElenco, ScaricaEApprovaDocumento;

    /**
     * Create a new controller instance.
     *
     * @param \App\Services\DocumentoService $documentoService
     * 
     */
    public function __construct(
        private DocumentoService $documentoService,
        private CardElencoDocumenti $cardElencoDocumenti,
    ) {}
    
    /**
     * Display a paginated listing of documents with stats and active filters.
     *
     * @param  \App\Http\Requests\Documento\DocumentoIndexRequest $request
     * @param  \App\Models\Documento $documento
     * @return \Inertia\Response
     */
    public function index(DocumentoIndexRequest $request, Documento $documento): Response
    {
        Gate::authorize('view', $documento);

        $validated = $request->validated();

        // Le righe per pagina si risolvono qui, prima di passare il tutto alla Service: la
        // scelta esplicita se c'è, altrimenti quella già fatta dall'utente su questo elenco.
        $validated['per_page'] = $this->righePerPagina($request);

        // ⚠️ **`search` diventa `name`, una volta sola.** I collegamenti da fuori (la moderazione nella dashboard,
        // `?search=`) usano l'uno, la casella di ricerca l'altro. Con tutti e due nell'indirizzo, svuotare la casella
        // toglieva `name` e lasciava `search`: l'elenco restava filtrato senza che la casella lo dicesse.
        if (filled($validated['search'] ?? null) && blank($validated['name'] ?? null)) {
            $validated['name'] = $validated['search'];
        }
        unset($validated['search']);

        $documenti = $this->documentoService->getDocumenti(  
            anagrafica: null,
            condominioIds: null,
            validated: $validated
        );

        // «Più recenti prima» è l'ordine di serie della pagina (decisione 933), e si dice alla pagina: il menu
        // dell'ordine mostra quello che il server ha usato davvero. Si scrive dopo la lettura: senza un ordine scelto
        // il servizio va già dalle più recenti, e a parità di secondo dall'ultimo caricato (1.12.0); con il `sort`
        // scritto prima, `ordina()` rimetteva a parità di secondo il primo caricato in cima.
        if (blank($validated['sort'] ?? null)) {
            $validated['sort'] = 'created_at';
            $validated['direction'] = 'desc';
        }

        // Get stats using the same service
        $stats = $this->documentoService->getDocumentiStats();

        return Inertia::render('documenti/DocumentiList', [
            'documenti' => DocumentoResource::collection($documenti)->resolve(),
            'stats' => $stats,
            'meta' => [
                'current_page' => $documenti->currentPage(),
                'last_page'    => $documenti->lastPage(),
                'per_page'     => $documenti->perPage(),
                'total'        => $documenti->total(),
            ],
            /*
             * ⚠️ **Il tipo che torna indietro deve combaciare con quello che l'opzione del filtro
             * contiene — e i due filtri di questa barra non usano lo stesso tipo.**
             *
             * Dalla query string gli identificativi arrivano sempre come stringhe (`['3']`), anche
             * se la regola li valida `integer`: Laravel controlla, non converte. La barra si
             * reidrata confrontando questi valori con le opzioni, e il confronto è un `Set.has()`,
             * che non converte niente.
             *
             * Le due composable che alimentano i due filtri emettono tipi **opposti**:
             * `useCategorieDocumenti` un numero (`categoria.id`), `useCondomini` una stringa
             * (`String(c.id)`). Finché i filtri venivano solo scritti dall'interfaccia la
             * divergenza era invisibile — ogni valore combaciava con sé stesso; si vede solo ora
             * che si reidratano dal server.
             *
             * Un cast unico per tutti gli array accenderebbe una pillola e spegnerebbe l'altra —
             * e sul condominio farebbe di peggio: cliccando la voce nel menu la si
             * **aggiungerebbe** invece di toglierla, lasciando un filtro che dal menu non si può
             * più rimuovere. Trovato dalla revisione avversariale della beta.62.
             *
             * ⛔ **La correzione giusta è togliere la divergenza, e non si fa qui.** `useCondomini`
             * è condivisa con le barre di comunicazioni, segnalazioni e utenti: allinearla ai
             * numeri porta la correzione fuori dal perimetro di questa beta, su tre pagine che le
             * segnalazioni non riguardano. La voce è in `docs/roadmap.md` con la misura; qui si
             * rispetta la convenzione esistente, filtro per filtro.
             */
            'filters' => [
                ...Arr::only($validated, ['name', 'stato', 'card', 'filtri']),
                ...(isset($validated['category_id'])
                    ? ['category_id' => array_map('intval', $validated['category_id'])]
                    : []),
                ...(isset($validated['condominio_id'])
                    ? ['condominio_id' => array_map('strval', $validated['condominio_id'])]
                    : []),
                ...(isset($validated['is_published'])
                    ? ['is_published' => array_map('boolval', $validated['is_published'])]
                    : []),
            ],
            'sort'      => $validated['sort'],
            'direction' => $validated['direction'] ?? 'asc',

            // Le linguette, le card, il menu «Filtri» e i numeri accanto a categorie e condomini (decisioni 927, 933 e 965):
            // il perché di ogni regola è in `CardElencoDocumenti`. Funzioni, così un ricaricamento parziale che non li chiede non li conta.
            'categorie'                => fn () => CategoriaDocumento::query()->orderBy('name')->get(['id', 'name']),
            'conteggi_card'            => fn () => $this->cardElencoDocumenti->conteggi(),
            'conteggi_filtri'          => fn () => $this->cardElencoDocumenti->conteggiFiltri(),
            'documenti_per_condominio' => fn () => $this->cardElencoDocumenti->documentiPerCondominio(),
            'documenti_per_categoria'  => fn () => $this->cardElencoDocumenti->documentiPerCategoria(),
        ]);
    }

    /**
     * Show the form for creating a new document.
     *
     * @param  \App\Models\Documento $documento
     * @return \Inertia\Response
     */
    public function create(Documento $documento): Response
    {
       Gate::authorize('create',$documento);

       return Inertia::render('documenti/DocumentiNew', [
            'categories' => CategoriaDocumentoResource::collection(CategoriaDocumento::all()),
            'condomini'  => CondominioResource::collection(Condominio::all()),
            'anagrafiche' => [],
            // Il limite lo decide il server, non noi: la schermata scriveva un numero fisso
            // (o non ne scriveva nessuno) mentre la regola ne accettava un altro.
            'limiteFile' => \App\Support\LimiteCaricamento::etichetta(),
            // Da «Azioni» della dashboard dello studio (decisione 1469): il condominio scelto in alto, se chi scrive lo vede; altrimenti null.
            'condominio_gia_scelto' => \App\Support\CondominioGiaScelto::dallaRichiesta(request()),
        ]);
    }

    /**
     * Store a newly uploaded document in the database and filesystem.
     *
     * - Validates incoming form data via CreateDocumentoRequest.
     * - Verifies that a file was uploaded and is valid.
     * - Stores the uploaded file in `storage/app/documenti` using a hashed filename.
     * - Creates a new Documento record and attaches related condomini and anagrafiche via pivot tables.
     * - Dispatches a notification event after a successful save.
     * - Wraps persistence in a DB transaction; rolls back on failure.
     *
     * @param  \App\Http\Requests\Documento\CreateDocumentoRequest $request
     * @param  \App\Models\Documento $documento
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(CreateDocumentoRequest $request, Documento $documento): RedirectResponse
    {
        Gate::authorize('create',$documento);

        $validated = $request->validated();

        /** @var \Illuminate\Http\Request $request */
        if (!$request->hasFile('file') || !$request->file('file')->isValid()) {
            return to_route('admin.documenti.index')->with(
                $this->flashError(__('documenti.no_file_uploaded'))
            );
        }

        // Portale spento (decisione 1439, come le comunicazioni): il documento si salva non pubblicato, anche se il modulo lo
        // chiedeva pubblicato, e non parte nessun avviso. Se il modulo lo chiedeva pubblicato, la frase lo dice.
        $portaleSpento = PortaleCondomini::spento();
        $restaNonPubblicato = $portaleSpento && ! empty($validated['is_published']);
        if ($portaleSpento) {
            $validated['is_published'] = false;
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

            // Le categorie sono un legame, non più una colonna: si attaccano dopo la creazione.
            RegistroModifiche::legame($documento, 'categorie', 'Categorie', fn () => $documento->categorie()->attach($validated['categorie']), 'name');

            RegistroModifiche::legame($documento, 'condomini', 'Condomini', fn () => $documento->condomini()->attach($validated['condomini_ids']));

            if (!empty($validated['anagrafiche'])) {
                RegistroModifiche::legame($documento, 'anagrafiche', 'Destinatari', fn () => $documento->anagrafiche()->attach($validated['anagrafiche']));
            }

            DB::commit();

        } catch (\Exception $e) {
            
            DB::rollback();
            
            Log::error('Error creating documento archivio: ' . $e->getMessage());
        
            return to_route('admin.documenti.index')->with(
                $this->flashError(__('documenti.error_create_document'))
            );

        }

        if ($portaleSpento) {
            return to_route('admin.documenti.index')->with($restaNonPubblicato
                ? $this->flashWarning(PortaleCondomini::DOCUMENTO_NON_PUBBLICATO)
                : $this->flashSuccess(__('documenti.success_create_document')));
        }

        try {

            // Exclude 'file' before dispatching event
            $validatedForEvent = Arr::except($validated, ['file']);
            NotifyUserOfCreatedDocumento::dispatch($validatedForEvent, $documento);

        } catch (\Exception $emailException) {

            Log::error('Error sending email for documento ID ' . $documento->id . ': ' . $emailException->getMessage());
        
            return to_route('admin.documenti.index')->with(
                $this->flashWarning(__('documenti.error_notify_new_document'))
            );

        }

        return to_route('admin.documenti.index')->with(
            $this->flashSuccess(__('documenti.success_create_document'))
        );

    }

    /**
     * Show the form for editing the specified document.
     *
     * @param  \App\Models\Documento $documento
     * @return \Inertia\Response
     */
    public function edit(Documento $documento): Response
    {
        Gate::authorize('update',$documento);

        $this->soloDellArchivio($documento);

        // Delle persone la pagina legge soltanto id e nome, nell'elenco e nei destinatari già scelti (Coda 408): il resto
        // resta nella scheda della persona.
        $documento->loadMissing(['categorie', 'condomini', 'anagrafiche:id,nome']);

        return Inertia::render('documenti/DocumentiEdit', [
            'documento'   => new DocumentoResource($documento),
            'categories'  => CategoriaDocumentoResource::collection(CategoriaDocumento::all()),
            'condomini'   => CondominioOptionsResource::collection(Condominio::all()),
            'anagrafiche' => AnagraficaNomeResource::collection(Anagrafica::get(['id', 'nome'])),
            // Il limite lo decide il server, non noi: la schermata scriveva un numero fisso
            // (o non ne scriveva nessuno) mentre la regola ne accettava un altro.
            'limiteFile' => \App\Support\LimiteCaricamento::etichetta(),
            // Le versioni di prima del file (§9 del registro delle modifiche): in sola lettura, senza il percorso.
            'versioni' => VersioniDeiDocumenti::perLaPagina($documento),
        ]); 
    }

    /**
     * Update the specified document in storage.
     *
     * If a new file is uploaded, the old one is kept as a version of before (`VersioniDeiDocumenti::sostituisci()`), not deleted.
     * Pivot relations for condomini and anagrafiche are synced on every update.
     * Wraps all persistence in a DB transaction; rolls back on failure.
     *
     * @param  \App\Http\Requests\Documento\UpdateDocumentoRequest $request
     * @param  \App\Models\Documento $documento
     * @return \Illuminate\Http\RedirectResponse
     */
    public function update(UpdateDocumentoRequest $request, Documento $documento): RedirectResponse
    {
        Gate::authorize('update',$documento);

        $this->soloDellArchivio($documento);

        $validated = $request->validated();

        /*
         * ⚠️ **I destinatari si leggono PRIMA di toccare le pivot** — vedi la nota gemella in
         * `Comunicazioni\ComunicazioneController::update()`, dove sta il perché per esteso.
         */
        $risolutore = app(DestinatariNotifica::class);
        $destinatariPrima = $risolutore->perModello($documento);

        // Portale spento (decisione 1439, come le comunicazioni): un documento non pubblicato non si pubblica, uno già pubblicato
        // resta com'è (si può togliere); nessun avviso parte, né ai destinatari nuovi né a quelli di prima. La frase lo dice.
        $portaleSpento = PortaleCondomini::spento();
        $restaNonPubblicato = $portaleSpento && ! $documento->is_published && ! empty($validated['is_published']);
        if ($portaleSpento && ! $documento->is_published) {
            $validated['is_published'] = false;
        }

        try {

            DB::beginTransaction();

            /** @var \Illuminate\Http\Request $request */
            if ($request->hasFile('file') && $request->file('file')->isValid()) {
                // 1.12.0-beta.13 (§9 del registro delle modifiche): il file nuovo si salva prima, il vecchio si sposta fra le versioni di prima (non si
                // cancella più prima di salvare il nuovo), con la riga «File» del registro; se la transazione cade, i file tornano com'erano.
                app(VersioniDeiDocumenti::class)->sostituisci($documento, $request->file('file'));
            }

            $documento->update([
                'name'         => $validated['name'] ?? $documento->name,
                'description'  => $validated['description'] ?? $documento->description,
                'path'         => $documento->path,
                'mime_type'    => $documento->mime_type,
                'file_size'    => $documento->file_size,
                // Coda 303: né l'autore né l'approvazione cambiano in modifica. L'autore resta chi
                // ha caricato il documento; l'approvazione cambia solo dall'interruttore, che avvisa
                // il creatore (decisione 127.2).
                // ⚠️ Lo mette il server, non il modulo: vedi la nota gemella negli altri due.
                'updated_by'   => Auth::id(),
                'is_published' => $validated['is_published'] ?? $documento->is_published,
            ]);

            // ⚠️ `sync` **solo se il modulo le ha mandate**: un `sync([])` su una richiesta che non
            // le porta cancellerebbe tutte le categorie del documento senza che nessuno l'abbia
            // chiesto. La regola di validazione è `sometimes`, quindi l'assenza è legittima.
            if (isset($validated['categorie'])) {
                RegistroModifiche::legame($documento, 'categorie', 'Categorie', fn () => $documento->categorie()->sync($validated['categorie']), 'name');
            }

            if (isset($validated['condomini_ids'])) {
                RegistroModifiche::legame($documento, 'condomini', 'Condomini', fn () => $documento->condomini()->sync($validated['condomini_ids']));
            }

            // Coda 307: come le categorie qui sopra, i destinatari si toccano solo se il modulo li
            // manda. Una richiesta senza il campo lascia il documento indirizzato a chi lo era, con
            // gli stessi destinatari di prima del salvataggio. La chiave presente e vuota vuol dire
            // «nessuno».
            //
            // ⚠️ Con un file nuovo il modulo parte come FormData, e lì un elenco vuoto non si scrive
            // affatto: quando la richiesta porta il segno della pagina (`anagrafiche_nel_modulo`),
            // `UpdateDocumentoRequest::prepareForValidation()` rimette vuoti i tre elenchi assenti,
            // quindi qui la chiave c'è e vale «nessuno», come l'elenco vuoto in JSON. Senza il segno
            // (una richiesta che non viene dalla pagina) resta «non toccare».
            if (array_key_exists('anagrafiche', $validated)) {
                RegistroModifiche::legame($documento, 'anagrafiche', 'Destinatari', fn () => $documento->anagrafiche()->sync($validated['anagrafiche'] ?? []));
            }

            DB::commit();

        } catch (\Exception $e) {
            DB::rollback();
            Log::error('Error updating documento archivio: ' . $e->getMessage());

            return to_route('admin.documenti.index')->with(
                $this->flashError(__('documenti.error_update_document'))
            );
        }

        try {

            $daAvvisare = $this->avvisaDopoLaModifica($documento, $destinatariPrima, $validated, $portaleSpento);

        } catch (\Exception $emailException) {

            Log::error('Error notifying update for documento ID ' . $documento->id . ': ' . $emailException->getMessage());

            return to_route('admin.documenti.index')->with(
                $this->flashWarning(__('documenti.error_notify_updated_document'))
            );

        }

        if ($restaNonPubblicato) {
            return to_route('admin.documenti.index')->with($this->flashWarning(PortaleCondomini::DOCUMENTO_NON_PUBBLICATO));
        }
        if ($portaleSpento && ($daAvvisare['nuovo'] !== [] || $daAvvisare['aggiornato'] !== [])) {
            return to_route('admin.documenti.index')->with($this->flashWarning(PortaleCondomini::DOCUMENTO_MODIFICATO_SENZA_EMAIL));
        }

        return to_route('admin.documenti.index')->with(
            $this->flashSuccess(__('documenti.success_update_document'))
        );
    }

    /**
     * Chi va avvisato dopo una modifica, e con quale dei due avvisi.
     *
     * Gemella di `Comunicazioni\ComunicazioneController::avvisaDopoLaModifica()`, dove sta la
     * spiegazione per esteso: i nuovi arrivati ricevono l'avviso di *creazione* sempre, chi c'era
     * già riceve quello di *modifica* solo se l'amministratore spunta la casella, e l'autore non è
     * mai un nuovo arrivato del proprio documento (come all'approvazione,
     * `SendApprovedDocumentoNotificationToUser`).
     *
     * Con il portale spento (decisione 1439) non manda niente: dice soltanto chi avrebbe avvisato, e `update` lo scrive nella frase.
     *
     * @param  \Illuminate\Support\Collection<int, int>  $destinatariPrima
     * @param  array<string, mixed>  $validated
     * @return array{nuovo: list<int>, aggiornato: list<int>}
     */
    private function avvisaDopoLaModifica(Documento $documento, $destinatariPrima, array $validated, bool $portaleSpento): array
    {
        $destinatariDopo = app(DestinatariNotifica::class)->perModello($documento->fresh());

        $dellAutore = $documento->created_by === null
            ? collect()
            : Anagrafica::where('user_id', $documento->created_by)->pluck('id');

        $nuovi = $destinatariDopo->diff($destinatariPrima)->diff($dellAutore)->values()->all();

        $giaDestinatari = ($validated['avvisa_destinatari'] ?? false)
            ? $destinatariDopo->intersect($destinatariPrima)->values()->all()
            : [];

        if (! $portaleSpento) {
            if ($nuovi !== []) {
                DestinatariDaAvvisare::dispatch($documento, $nuovi, 'nuovo');
            }

            if ($giaDestinatari !== []) {
                DestinatariDaAvvisare::dispatch($documento, $giaDestinatari, 'aggiornato');
            }
        }

        return ['nuovo' => $nuovi, 'aggiornato' => $giaDestinatari];
    }

    /**
     * Delete a document record and its associated file from storage.
     *
     * - Deletes the Documento record with its versions (`VersioniDeiDocumenti::elimina()`); pivot relations are cleaned up via ON DELETE CASCADE.
     * - The files (its own and the versions') are deleted after the commit.
     * - Wraps all operations in a DB transaction; rolls back on failure.
     *
     * @param  \App\Models\Documento $documento
     * @return \Illuminate\Http\RedirectResponse
     */
    public function destroy(Documento $documento): RedirectResponse
    {
        Gate::authorize('delete',$documento);

        $this->soloDellArchivio($documento);

        try {
            // Start a transaction in case you need to roll back
            DB::beginTransaction();

            // 1.12.0-beta.13 (§9, P21): il documento se ne va con le sue versioni di prima, in una riga del registro con nome, grandezza e impronta di
            // ogni file; i file si cancellano dopo il commit (prima si cancellavano qui, e una transazione caduta li perdeva).
            app(VersioniDeiDocumenti::class)->elimina($documento);

            DB::commit();

            return redirect()->back()->with(
                $this->flashSuccess(__('documenti.success_delete_document'))
            );

        } catch (\Exception $e) {
            
            DB::rollBack();

            Log::error('Error deleting documento archivio', [
                'document_id' => $documento->id,
                'message'     => $e->getMessage(),
                'trace'       => $e->getTraceAsString(),
            ]);

            return redirect()->back()->with(
                $this->flashError(__('documenti.error_delete_document'))
            );
        }   
    }

    /**
     * Stream the specified document as a file download.
     *
     * Il nome di scaricamento lo decide `Documento::nomeDiScaricamento()`, che porta con sé la
     * spiegazione del perché serve. Fino alla beta.62 la regola era scritta qui dentro, e il
     * gemello dell'area utente era rimasto senza: la seconda segnalazione dal forum è arrivata
     * da lì. Una regola in un posto solo non si può correggere a metà.
     *
     * @param  \App\Models\Documento $documento
     * @return \Symfony\Component\HttpFoundation\BinaryFileResponse|\Illuminate\Http\RedirectResponse
     */
    public function download(Documento $documento)
    {
        Gate::authorize('view', $documento);

        $this->soloDellArchivio($documento);

        return $this->scaricaIlDocumento($documento);
    }

    /**
     * Le rotte dell'archivio lavorano sui documenti dell'archivio: quelli senza un proprietario, come li mostrano
     * l'elenco (`DocumentoService::getAdminBaseQuery`) e la dashboard. Un documento di una persona, di un fornitore, di
     * un'unità o di una fattura per queste rotte non c'è (404): si apre e si cambia dalla pagina del proprietario, con il
     * suo permesso.
     */
    private function soloDellArchivio(Documento $documento): void
    {
        abort_unless($documento->documentable_type === null, 404);
    }

}

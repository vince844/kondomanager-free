<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Documenti;

use App\Traits\OrdinaElenco;

use App\Http\Controllers\Controller;
use App\Http\Requests\Documento\Categoria\CategoriaDocumentoIndexRequest;
use App\Http\Requests\Documento\Categoria\CreateCategoriaRequest;
use App\Http\Requests\Documento\Categoria\UpdateCategoriaRequest;
use App\Http\Resources\Documenti\Categorie\CategoriaDocumentoResource;
use App\Models\CategoriaDocumento;
use App\Models\Documento;
use App\Services\RegistroModifiche\RegistroModifiche;
use App\Support\InBlocco\ApplicaInBlocco;
use App\Traits\RispondeInBlocco;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Traits\HandleFlashMessages;
use App\Traits\PaginaElenco;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class CategoriaDocumentoController extends Controller
{
    use OrdinaElenco;
    use HandleFlashMessages;
    use PaginaElenco;
    use RispondeInBlocco;

    /**
     * Display a listing of the categoria documenti.
     *
     * Applies optional filters (e.g., by name), paginates the results, 
     * and returns the data to an Inertia view along with meta information and active filters.
     *
     * @param  \App\Http\Requests\Documento\Categoria\CategoriaDocumentoIndexRequest  $request
     * @return \Inertia\Response
     */
    public function index(CategoriaDocumentoIndexRequest $request): Response
    {
        // L'elenco delle categorie dei documenti si apre con «Visualizza documenti archivio», come l'archivio.
        Gate::allowIf((bool) request()->user()?->hasPermissionTo(\App\Enums\Permission::VIEW_ARCHIVE_DOCUMENTS->value), __('policies.view_archive_documents'));


        $validated = $request->validated();

        // Le righe per pagina si risolvono qui, una volta: la scelta esplicita se c'è, altrimenti
        // quella che l'utente aveva già fatto su questo elenco, altrimenti le impostazioni generali.
        $validated['per_page'] = $this->righePerPagina($request);

        // ⚠️ **Il conteggio e le righe arrivano con l'elenco**, come nelle categorie di
        // fornitore: servono a dire «questa non si può eliminare» **prima** che l'utente ci provi,
        // e a dirgli **quali** documenti lo impediscono invece di lasciarlo a cercarli.
        //
        // ⚠️ **Si contano solo i documenti dell'archivio** (decisione 933), quelli che il nome della categoria apre con
        // l'elenco filtrato: gli allegati delle fatture, delle persone e dei fornitori stanno nelle loro schede, e un
        // «12 documenti» che poi apre un elenco vuoto non si capisce. Gli altri si contano a parte (`allegati_count`):
        // anche loro impediscono l'eliminazione, e la finestra lo dice.
        $query = CategoriaDocumento::query()
            ->withCount([
                'documenti as documenti_count' => fn ($q) => $q->whereNull('documenti.documentable_type'),
                'documenti as allegati_count' => fn ($q) => $q->whereNotNull('documenti.documentable_type'),
            ])
            ->with(['documenti' => fn ($q) => $q->whereNull('documenti.documentable_type')
                ->select('documenti.id', 'documenti.name')->orderBy('documenti.name')]);

        // Apply filters if present
        if (!empty($validated['name'])) {
            $query->where('name', 'like', '%' . $validated['name'] . '%');
        }

        // Paginate the result
        $categorie = $query->tap(fn ($q) => $this->ordina($q, $validated, CategoriaDocumentoIndexRequest::colonneOrdinabili(), predefinita: 'name', versoPredefinito: 'asc'))
            ->paginate($validated['per_page'])->withQueryString();

        return Inertia::render('documenti/categories/CategorieList', [
            'categorie' => $categorie->map(fn (CategoriaDocumento $c) => [
                'id'              => $c->id,
                'name'            => $c->name,
                'description'     => $c->description,
                'documenti_count' => $c->documenti_count,
                'allegati_count'  => $c->allegati_count,
                // «Fatture» la usa il programma per gli allegati delle fatture (`CategoriaDocumento::perFatture`): si può
                // rinominare, non eliminare.
                'del_programma'   => $c->getAttribute('slug') === CategoriaDocumento::SLUG_FATTURE,

                // La forma è quella che serve alla finestra «non si può eliminare»: nome e
                // collegamento all'archivio filtrato su quel documento.
                'documenti' => $c->documenti->map(fn ($d) => [
                    'id'   => $d->id,
                    'name' => $d->name,
                ])->values(),
            ])->values(),
            'meta' => [
                'current_page' => $categorie->currentPage(),
                'last_page'    => $categorie->lastPage(),
                'per_page'     => $categorie->perPage(),
                'total'        => $categorie->total(),
            ],
            // Tutte, non solo la pagina: i menu «Sposta in» della finestra che non lascia eliminare (decisione 1356).
            'tutte_le_categorie' => CategoriaDocumento::query()->orderBy('name')->get(['id', 'name'])
                ->map(fn (CategoriaDocumento $c) => ['id' => $c->id, 'name' => $c->name])->values(),
            'filters' => Arr::only($validated, ['name']),
            'sort'      => $validated['sort'] ?? null,
            'direction' => $validated['direction'] ?? null,
        ]);
    }

    /**
     * Store a newly created categoria.
     *
     * @param  \App\Http\Requests\Documento\Categoria\CreateCategoriaRequest $request
     * @return \Illuminate\Http\RedirectResponse|\Illuminate\Http\JsonResponse
     */
    public function store(CreateCategoriaRequest $request)
    {
        // Anche dal «+» della finestra di caricamento: «Crea documenti archivio» (CategoriaDocumentoPolicy).
        Gate::authorize('create', CategoriaDocumento::class);

        try {

            $validated = $request->validated();

            $categoria = CategoriaDocumento::create($validated);

            // For form submission via Axios
            if ($request->wantsJson()) {
                return response()->json($categoria);
            }

            // For regular form submission via Inertia
            return redirect()->back()->with(
                $this->flashSuccess(__('documenti.success_create_category'))
            );

        } catch (\Exception $e) {

            // Log error or customize response
            Log::error('Category creation failed: ' . $e->getMessage());

            if ($request->wantsJson()) {
                return response()->json(['error' => __('documenti.error_create_category')], 500);
            }

            return redirect()->back()->with(
                $this->flashError(__('documenti.error_create_category'))
            );

        }
       
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateCategoriaRequest $request, CategoriaDocumento $categoria): RedirectResponse
    {
        Gate::authorize('update', $categoria);

        $validated = $request->validated(); 

        try {

            $categoria->update($validated);

            return redirect()->back()->with(
                $this->flashSuccess(__('documenti.success_update_category'))
            );


        } catch (\Exception $e) {

            Log::error('Errore durante l\'aggiornamento della categoria: ' . $e->getMessage());

            return redirect()->back()->with(
                $this->flashError(__('documenti.error_update_category'))
            );
        }
   
    }

    /**
     * Remove the specified categoria.
     *
     * @param  \App\Models\Documento\CategoriaDocumento $categoria
     * @return \Illuminate\Http\RedirectResponse
     */
    /**
     * Sposta in un'altra categoria i documenti che usano questa (decisione 1356): dalla finestra che non la lascia eliminare,
     * tutti insieme o uno per volta, ognuno dove serve.
     *
     * - **I documenti dell'archivio** scelti (`ids`): perdono questa categoria e prendono l'altra; le altre loro restano. Chi
     *   ha già l'altra perde solo questa.
     * - **Gli allegati** delle schede (fatture, persone, fornitori), con `allegati`: tutti quelli che la usano, insieme.
     *   La finestra non li elenca, come prima: li conta.
     * - A ognuno il permesso di modificarlo (`DocumentoPolicy::update`), e la «Storia» come nel modulo.
     */
    public function sposta(Request $request, CategoriaDocumento $categoria): RedirectResponse
    {
        Gate::authorize('update', $categoria);

        $validated = $request->validate([
            'a'        => ['required', 'integer', Rule::exists('categorie_documento', 'id'), Rule::notIn([$categoria->id])],
            'ids'      => ['present', 'array', 'max:1000'],
            'ids.*'    => ['integer', 'min:1'],
            'allegati' => ['sometimes', 'boolean'],
        ], [
            'a.not_in' => __('documenti.in_blocco.stessa_categoria'),
        ]);

        $verso = CategoriaDocumento::query()->findOrFail((int) $validated['a']);
        $sposta = function (Documento $d) use ($categoria, $verso) {
            if (! $d->categorie()->whereKey($categoria->id)->exists()) {
                return ApplicaInBlocco::GIA;
            }

            RegistroModifiche::legame($d, 'categorie', 'Categorie', fn () => DB::transaction(function () use ($d, $categoria, $verso) {
                $d->categorie()->detach($categoria->id);
                $d->categorie()->syncWithoutDetaching([$verso->id]);
            }), 'name');

            return ApplicaInBlocco::FATTO;
        };

        $user = $request->user();
        $documenti = ApplicaInBlocco::aOgnuno($user, Documento::class, (array) $validated['ids'], 'update', $sposta,
            fn ($q) => $q->whereNull('documentable_type'));

        $allegati = ['fatti' => 0, 'gia' => 0, 'esclusi' => 0, 'rifiutati' => 0];
        if ($request->boolean('allegati')) {
            $ids = $categoria->documenti()->whereNotNull('documenti.documentable_type')->pluck('documenti.id')->all();
            $allegati = ApplicaInBlocco::aOgnuno($user, Documento::class, $ids, 'update', $sposta,
                fn ($q) => $q->whereNotNull('documentable_type'));
        }

        $frasi = [];
        if ($documenti['fatti'] > 0) {
            $frasi[] = trans_choice('documenti.in_blocco.spostati', $documenti['fatti'], ['count' => $documenti['fatti'], 'nome' => $verso->name]);
        }
        if ($allegati['fatti'] > 0) {
            $frasi[] = trans_choice('documenti.in_blocco.allegati_spostati', $allegati['fatti'], ['count' => $allegati['fatti'], 'nome' => $verso->name]);
        }
        $gia = $documenti['gia'] + $allegati['gia'];
        if ($gia > 0) {
            $frasi[] = trans_choice('documenti.in_blocco.non_la_usava', $gia, ['count' => $gia]);
        }

        $esito = [];
        foreach (array_keys($documenti) as $chiave) {
            $esito[$chiave] = $documenti[$chiave] + $allegati[$chiave];
        }

        return $this->rispostaInBlocco($esito, $frasi, 'documenti.in_blocco');
    }

    public function destroy(CategoriaDocumento $categoria)
    {
        Gate::authorize('delete', $categoria);

        try {

            // «Fatture» non si elimina mai, anche vuota: senza, gli allegati delle fatture che si registrano dopo
            // finirebbero in archivio senza categoria (`CategoriaDocumento::perFatture`, Coda 106).
            if ($categoria->getAttribute('slug') === CategoriaDocumento::SLUG_FATTURE) {
                return redirect()->back()->with(
                    $this->flashInfo(__('documenti.category_of_the_program'))
                );
            }

            // Check if category has document and avoid delete
            if ($categoria->documenti()->exists()) {
                return redirect()->back()->with(
                    $this->flashInfo(__('documenti.category_has_documents'))
                );
            }

            $categoria->delete();

            return redirect()->back()->with(
                $this->flashSuccess(__('documenti.success_delete_category'))
            );

        } catch (\Exception $e) {

            Log::error('Errore durante l\'eliminazione della categoria: ' . $e->getMessage());

            return redirect()->back()->with(
                $this->flashError(__('documenti.error_delete_category'))
            );
        }
    }
}

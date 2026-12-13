<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\Tabelle;

use App\Http\Controllers\Controller;
use App\Http\Requests\Gestionale\Tabella\CreateTabellaRequest;
use App\Http\Requests\Gestionale\Tabella\TabellaIndexRequest;
use App\Http\Requests\Gestionale\Tabella\UpdateTabellaRequest;
use App\Http\Resources\Gestionale\Tabelle\TabellaResource;
use App\Models\Condominio;
use App\Models\Tabella;
use App\Traits\HandleFlashMessages;
use App\Traits\OrdinaElenco;
use App\Traits\PaginaElenco;
use App\Traits\HasCondomini;
use App\Traits\HasEsercizio;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class TabellaController extends Controller
{
    use HandleFlashMessages, HasCondomini, HasEsercizio, OrdinaElenco, PaginaElenco;

    /**
     * Display a listing of the resource.
     */
    public function index(TabellaIndexRequest $request, Condominio $condominio): Response
    {
        /** @var \Illuminate\Http\Request $request */
        $validated = $request->validated();

        // Le righe per pagina si risolvono qui, una volta: la scelta esplicita se c'è, altrimenti
        // quella che l'utente aveva già fatto su questo elenco, altrimenti le impostazioni generali.
        //
        // ⚠️ **Qui `per_page` era validato e poi buttato via.** La richiesta lo accettava, il
        // controller paginava con il valore di configurazione: chi sceglieva 40 righe vedeva il
        // selettore cambiare e l'elenco restare a dieci. È la stessa famiglia dei difetti segnalati
        // sul forum, nella variante più muta — il valore non si perdeva per strada, non veniva
        // proprio letto.
        $validated['per_page'] = $this->righePerPagina($request);

        $tabelle = $condominio
            ->tabelle()
            ->with(['palazzina', 'scala'])
            ->withCount(['quote', 'conti'])
            ->when($validated['nome'] ?? false, function ($query, $name) {
                $query->where('nome', 'like', "%{$name}%");
            })
            ->tap(fn ($q) => $this->ordina($q, $validated, TabellaIndexRequest::colonneOrdinabili(), predefinita: 'nome'))
            ->paginate($validated['per_page']);

        // Le tabelle segnate «di un gruppo» (Coda 734), per il badge «Di un gruppo» accanto al nome. Si leggono **prima** delle risorse:
        // `TabellaResource::collection()` sostituisce le righe della pagina con le risorse, e dopo il filtro riceveva una risorsa (l'elenco rispondeva
        // 500 su ogni condominio con una tabella; trovato nella prova a video della Fase 1-bis della 1.12.0-beta.14).
        $righeDellaPagina = $tabelle->getCollection()->all(); // una copia dell'elenco, prima che le risorse prendano il posto delle righe
        $gruppi = $tabelle->getCollection()->filter(fn (Tabella $t) => (bool) $t->di_un_gruppo)->map(fn (Tabella $t) => (int) $t->id)->values()->all();

        // Get a list of all the registered condomini this is important to populate dropdown condomini in the dropdown breadcummb
        $condomini = $this->getCondomini();

        // Get the current active and open esercizio this is important to navigate gestioni menu
        $esercizio = $this->getEsercizioCorrente($condominio);

        return Inertia::render('gestionale/tabelle/TabelleList', [
            'condominio' => $condominio,
            'esercizio'  => $esercizio,
            'condomini'  => $condomini,
            // Il nome che la finestra «Duplica» propone per ogni riga (Coda 1015): «… (copia)», o «(copia 2)» se c'è già.
            'tabelle'    => $this->conNomeDellaCopia($condominio, $righeDellaPagina, TabellaResource::collection($tabelle)->resolve()),
            'gruppi'     => $gruppi,
            'sort'       => $validated['sort'] ?? null,
            'direction'  => $validated['direction'] ?? null,
            'meta'       => [
                'current_page' => $tabelle->currentPage(),
                'last_page'    => $tabelle->lastPage(),
                'per_page'     => $tabelle->perPage(),
                'total'        => $tabelle->total(),
            ],
            'filters' => $request->only(['nome']), 
        ]);
    }

    /** @param list<Tabella> $righe @param array<int, array<string, mixed>> $risorse */
    private function conNomeDellaCopia(Condominio $condominio, array $righe, array $risorse): array
    {
        $nomi = \App\Services\Gestionale\Tabelle\DuplicaTabella::nomiProposti($condominio, $righe);

        return array_map(fn (array $r) => $r + ['nome_copia' => $nomi[(int) $r['id']] ?? null], $risorse);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Condominio $condominio): Response
    {
        // Creare, modificare ed eliminare la tabella millesimale chiede «Modifica condomini», come l'unità e le impostazioni del condominio.
        Gate::authorize('update', $condominio);

        // ⚠️ **`palazzine` e `scale` non si caricano più, dalla beta.63.** Servivano alla scheda
        // «Assegnazione strutturale», che prometteva di delimitare la tabella a una scala o a una
        // palazzina — e nessun filtro leggeva quei due campi. Tolta la scheda, restavano due
        // interrogazioni a ogni caricamento della pagina per riempire due elenchi che nessuno
        // guardava. Le **colonne** a database restano: il filtro vero è previsto in Iniziativa A
        // (v1.11), e allora torneranno anche queste due righe.

        // Get a list of all the registered condomini this is important to populate dropdown condomini in the dropdown breadcummb
        $condomini = $this->getCondomini();

        // Get the current active and open esercizio this is important to navigate gestioni menu
        $esercizio = $this->getEsercizioCorrente($condominio);

        return Inertia::render('gestionale/tabelle/TabelleNew', [
            'condominio' => $condominio,
            'esercizio'  => $esercizio,
            'condomini'  => $condomini,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(CreateTabellaRequest $request, Condominio $condominio): RedirectResponse
    {
        // Creare, modificare ed eliminare la tabella millesimale chiede «Modifica condomini», come l'unità e le impostazioni del condominio.
        Gate::authorize('update', $condominio);

        try {

            $data = $request->validated();

            DB::beginTransaction();

            // Creazione della tabella
            $tabella = $condominio->tabelle()->create([
                'nome'            => $data['nome'],
                'tipo'            => $data['tipologia'],
                'quota'           => $data['quota'],
                'numero_decimali' => $data['numero_decimali'] ?? 2,
                'palazzina_id'    => $data['palazzina_id'] ?? null,
                'scala_id'        => $data['scala_id'] ?? null,
                'descrizione'     => $data['descrizione'] ?? null,
                'note'            => $data['note'] ?? null,
                'attiva'          => true,
                'data_inizio'     => now(),
                'created_by'      => $data['created_by'],
            ]);

            // Se l’opzione "associa tutti" è selezionata
            if (!empty($data['all_flats'])) {

                $immobili = $condominio->immobili()->get(['id']);

                foreach ($immobili as $immobile) {
                    $tabella->quote()->create([
                        'immobile_id'  => $immobile->id,
                        // `valore` nullo significa **«da compilare»**, e dalla beta.61 è uno stato
                        // dichiarato invece che una scappatoia: la pagina delle quote lo sa dire, e
                        // la generazione del piano rate si ferma a chiederlo. Prima di allora
                        // questa riga produceva una tabella **non più salvabile** finché ogni
                        // casella non era piena.
                        'valore'       => null,
                        'coefficienti' => null,
                        // ⚠️ Era `null`, con l'autore disponibile due righe sopra in
                        // `$data['created_by']`: le quote create qui non avevano firma, e
                        // risultavano di nessuno.
                        'created_by'   => $data['created_by'],
                    ]);
                }
            }

            DB::commit();

            return to_route('admin.gestionale.tabelle.quote.index', [
                'condominio' => $condominio->id,
                'tabella'    => $tabella->id,
            ])->with(
                $this->flashSuccess(__('gestionale.success_create_tabella'))
            );

        } catch (\Exception $e) {
                
            DB::rollBack();

            Log::error('Error creating tabella: ' . $e->getMessage(), [
                'condominio_id' => $condominio->id,
                'data' => $data,
                'exception' => $e
            ]);

            return back()->with(
                $this->flashError(__('gestionale.error_create_tabella'))
            );
        }

    }


    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Condominio $condominio, Tabella $tabella): Response
    {
        // Creare, modificare ed eliminare la tabella millesimale chiede «Modifica condomini», come l'unità e le impostazioni del condominio.
        Gate::authorize('update', $condominio);

        $tabella->loadMissing(['palazzina', 'scala']);

        // Get the current active and open esercizio this is important to navigate gestioni menu
        $esercizio = $this->getEsercizioCorrente($condominio);

        // La tabella di proprietà generale del condominio (1.12.0-beta.13, R14): l'interruttore della pagina, per chi gestisce le assemblee.
        $diProprieta = \App\Services\Assemblee\TabellaDiProprieta::di($condominio);

        return Inertia::render('gestionale/tabelle/TabelleEdit', [
            'condominio' => $condominio,
            'esercizio'  => $esercizio,
            'tabella'    => new TabellaResource($tabella),
            'proprieta'  => [
                'questa' => $diProprieta !== null && (int) $diProprieta->id === (int) $tabella->id,
                'attuale' => $diProprieta?->nome,
                'si_sceglie' => \App\Services\Assemblee\AccessoAlleAssemblee::gestisce(request()->user()),
            ],
            // La tabella di un gruppo (Coda 734): il segno, le unità con la quota e quelle del condominio, per la riga «Adesso: «Box» ha 8 unità su 26…».
            'gruppo'     => [
                'questa' => (bool) $tabella->di_un_gruppo,
                'unita' => count(\App\Services\Assemblee\UnitaDelPunto::quoteMaggioriDiZero([(int) $tabella->id])[(int) $tabella->id] ?? []),
                'del_condominio' => $condominio->immobili()->count(),
            ],
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateTabellaRequest $request, Condominio $condominio, Tabella $tabella): RedirectResponse
    {
        // Creare, modificare ed eliminare la tabella millesimale chiede «Modifica condomini», come l'unità e le impostazioni del condominio.
        Gate::authorize('update', $condominio);

        try {

            $data = $request->validated();
           
            $tabella->update($data);

            return to_route('admin.gestionale.tabelle.index', $condominio)->with(
                $this->flashSuccess(__('gestionale.success_update_tabella'))
            );

        } catch (\Throwable $e) {

            Log::error('Error updating tabella', [
                'tabella_id'    => $tabella->id,
                'condominio_id' => $condominio->id,
                'message'       => $e->getMessage(),
                'trace'         => $e->getTraceAsString(),
            ]);

            return to_route('admin.gestionale.tabelle.index', $condominio)->with(
                $this->flashError(__('gestionale.error_update_tabella'))
            );
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Condominio $condominio, Tabella $tabella): RedirectResponse
    {
        // Creare, modificare ed eliminare la tabella millesimale chiede «Modifica condomini», come l'unità e le impostazioni del condominio.
        Gate::authorize('update', $condominio);

        // ⚠️ La tabella dell'indirizzo deve essere di **questo** condominio: il binding implicito
        // risolve i due modelli per id, ciascuno per conto suo. Senza questa riga, cancellare la
        // tabella di un altro condominio riusciva — e portava via in cascata tutte le sue quote
        // (`ON DELETE CASCADE` su `quote_tabella.tabella_id`) — chiudendo con un **messaggio verde
        // di successo** sulla schermata del condominio sbagliato. Vedi la coda ㊷ in
        // `docs/roadmap.md` e la guardia gemella in `TabellaQuotaController`.
        abort_unless($tabella->condominio_id === $condominio->id, 404);

         try {

            if ($tabella->conti()->exists()) {
                return back()->with(
                    $this->flashError("Impossibile eliminare: la tabella è associata ad una o più voci di spesa.")
                );
            }

            // R15 del progetto della tappa 2: la tabella del valore di un'assemblea o di un punto non si elimina.
            $usata = \App\Services\Assemblee\GuardieDiCancellazione::perLaTabella($tabella);
            if ($usata !== null) {
                return back()->with($this->flashError($usata));
            }

            // Coda 956: la tabella che una voce ha ancora nella fotografia di un esercizio non in corso non si elimina.
            $fotografata = \App\Services\Gestionale\MillesimiDellEsercizio::rifiutoDellEliminazioneDellaTabella($tabella);
            if ($fotografata !== null) {
                return back()->with($this->flashError($fotografata));
            }

            \Illuminate\Support\Facades\DB::transaction(function () use ($tabella) {
                \App\Services\Gestionale\MillesimiDellEsercizio::togli(\App\Services\Gestionale\MillesimiDellEsercizio::TABELLA, (int) $tabella->id);
                $tabella->delete();
            });

            return to_route('admin.gestionale.tabelle.index', $condominio)->with(
                    $this->flashSuccess(__('gestionale.success_delete_tabella'))
                );
                
        } catch (\Throwable $e) {

            Log::error('Error deleting tabella', [
                'tabella_id'    => $tabella->id,
                'condominio_id' => $condominio->id,
                'message'       => $e->getMessage(),
                'trace'         => $e->getTraceAsString(),
            ]);

            return to_route('admin.gestionale.tabelle.index', $condominio)->with(
                    $this->flashError(__('gestionale.error_delete_tabella'))
                );
                
        }
    }
}

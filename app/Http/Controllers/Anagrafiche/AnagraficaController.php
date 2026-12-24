<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Anagrafiche;

use App\Services\Anagrafiche\AnagraficheInBlocco;
use App\Services\Anagrafiche\CardElencoAnagrafiche;
use App\Services\Anagrafiche\DatiDellaPersonaNeiCondomini;
use App\Services\Anagrafiche\UnitaDellePersone;
use App\Services\RegistroModifiche\RegistroModifiche;
use App\Traits\OrdinaElenco;

use App\Http\Controllers\Controller;
use App\Http\Requests\Anagrafica\AnagraficaIndexRequest;
use App\Http\Requests\Anagrafica\CreateAnagraficaRequest;
use App\Http\Requests\Anagrafica\EsportaAnagraficheRequest;
use App\Http\Requests\Anagrafica\UpdateAnagraficaRequest;
use App\Http\Resources\Anagrafica\AnagraficaResource;
use App\Http\Resources\Anagrafica\EditAnagraficaResource;
use App\Http\Resources\Condominio\CondominioResource;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Traits\HandleFlashMessages;
use App\Traits\PaginaElenco;
use App\Support\Elenchi\ColonneAnagrafiche;
use App\Support\Elenchi\EsportaElenco;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Inertia\Response;

/**
 * Le anagrafiche del pannello. Ogni azione chiede la sua abilità ad `AnagraficaPolicy` (decisione 137): il gruppo delle
 * rotte chiede solo di entrare nel pannello, e queste pagine mostrano codici fiscali, telefoni e indirizzi email.
 */
class AnagraficaController extends Controller
{
    use OrdinaElenco;
    use HandleFlashMessages;
    use PaginaElenco;

    public function __construct(
        private CardElencoAnagrafiche $cardElencoAnagrafiche,
    ) {}

    /**
     * Il rifiuto della cancellazione di chi ha un accordo di rientro: che cosa la tiene, e che cosa resta da fare. La scansione si nomina solo se è
     * stata caricata: il programma non sa altrimenti se l'accordo è firmato.
     */
    public const CON_UN_ACCORDO = 'Questa anagrafica compare in un accordo di rientro: non si può eliminare, perché l\'accordo la nomina. Un accordo si chiude, '
        . 'non si cancella: la persona resta fra le anagrafiche, anche quando non è più in nessun condominio.';
    public const CON_UN_ACCORDO_CON_LA_SCANSIONE = 'Questa anagrafica compare in un accordo di rientro: non si può eliminare, perché l\'accordo la nomina e ne è '
        . 'stata caricata la scansione. Un accordo si chiude, non si cancella: la persona resta fra le anagrafiche, anche quando non è più in nessun condominio.';

    /**
     * Display a paginated list of anagrafiche with optional filtering.
     *
     * This method validates query parameters for pagination and filtering.
     * It retrieves a list of `Anagrafica` records with their associated `condomini`,
     * applies optional filtering by `nome`, and paginates the results.
     * The results are then passed to the Inertia.js frontend.
     *
     * Query Parameters:
     * - page (integer, optional): The page number for pagination.
     * - per_page (integer, optional): The number of results per page; normalized by PaginaElenco
     *   against config('pagination.consentite'), never rejected.
     * - nome (string, optional): Filter anagrafiche by their nome (name).
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\Response
     */
    public function index(AnagraficaIndexRequest $request): Response
    {
        Gate::authorize('viewAny', Anagrafica::class);

        $validated = $request->validated();

        // Le righe per pagina si risolvono qui, una volta: la scelta esplicita se c'è, altrimenti
        // quella che l'utente aveva già fatto su questo elenco, altrimenti le impostazioni generali.
        $validated['per_page'] = $this->righePerPagina($request);

        // La ricerca, i condomìni, la card e l'ordine sono nel servizio: l'esportazione dell'elenco (decisione 1466) prende la stessa query.
        $condominiIds = CardElencoAnagrafiche::condominiDelFiltro(request('condominio_id', []));
        ['elenco' => $elenco, 'base' => $base, 'senza_unita' => $senzaUnita] = $this->cardElencoAnagrafiche->elenco($request->user(), $validated, $condominiIds);

        $anagrafiche = $elenco
            ->with(['condomini:id,nome,indirizzo'])
            ->paginate($validated['per_page'])
            ->withQueryString();

        return Inertia::render('anagrafiche/AnagraficheList', [
            'anagrafiche' => AnagraficaResource::collection($anagrafiche)->resolve(),
            'meta' => [
                'current_page' => $anagrafiche->currentPage(),
                'last_page'    => $anagrafiche->lastPage(),
                'per_page'     => $anagrafiche->perPage(),
                'total'        => $anagrafiche->total(),
            ],
            'filters' => request()->only(['nome', 'condominio_id', 'senza_unita', 'filtro']),
            'senza_unita' => $this->cardElencoAnagrafiche->payloadSenzaUnita($senzaUnita),
            'conteggi_card' => fn () => $this->cardElencoAnagrafiche->conteggi($base, $senzaUnita),
            'sort'      => $validated['sort'] ?? null,
            'direction' => $validated['direction'] ?? null,
            // Le azioni in blocco (decisione 943): la finestra del condominio le chiede quando si apre, non arrivano con la pagina.
            'condomini_blocco' => Inertia::optional(fn () => app(AnagraficheInBlocco::class)->condominiPerIlBlocco($request->user())),
            'unita_in_corso'   => Inertia::optional(fn () => app(AnagraficheInBlocco::class)->unitaInCorso($anagrafiche->getCollection()->pluck('id')->map(fn ($id) => (int) $id)->all())),
            // Chi ha ancora quote o saldi in un condominio: la finestra lo mette fra chi resta, come farà il server (Coda 1125).
            'quote_o_saldi'    => Inertia::optional(fn () => app(AnagraficheInBlocco::class)->conDatiNeiCondomini($anagrafiche->getCollection()->pluck('id')->map(fn ($id) => (int) $id)->all())),
            // Le unità di ogni persona della pagina, per «N unità» nel piede della card e il cassetto che si apre lì (decisione 1544).
            'unita_delle_persone' => fn () => UnitaDellePersone::perLElenco($anagrafiche->getCollection()->pluck('id')->map(fn ($id) => (int) $id)->all()),
        ]);
    }

    /**
     * Tutto l'elenco in Excel, in CSV o in stampa (decisione 1466): la stessa query della pagina, con i filtri, la ricerca, i condomìni scelti e
     * l'ordine, su tutte le pagine. Il perimetro e il permesso sono quelli della pagina.
     */
    public function esporta(EsportaAnagraficheRequest $request, EsportaElenco $esporta): \Symfony\Component\HttpFoundation\Response
    {
        Gate::authorize('viewAny', Anagrafica::class);

        $validated = $request->validated();
        $condominiIds = CardElencoAnagrafiche::condominiDelFiltro($request->input('condominio_id', []));
        $elenco = $this->cardElencoAnagrafiche->elenco($request->user(), $validated, $condominiIds)['elenco'];
        $colonne = new ColonneAnagrafiche();

        return $esporta->risposta($colonne, $elenco->with('condomini:id,nome')->get(), $validated, scelte: false,
            filtri: $colonne->filtri(['condominio_id' => $condominiIds] + $validated));
    }

    /**
     * Le coppie persona–condominio di chi non ha più un'unità nel suo condominio: è fra le persone del condominio, ha avuto almeno una riga di
     * titolarità su un'unità di quel condominio, e oggi non ne ha nessuna in corso lì (attiva, senza fine o con la fine da oggi in poi: anche una
     * che comincia dopo conta come in corso). Chi non ha mai avuto un'unità lì (il figlio che paga per la madre) non c'è: è stato messo apposta.
     * Con il filtro «Condominio», solo quei condomìni. Si legge e basta: chi esce lo toglie l'amministratore dalla scheda.
     *
     * @param list<int> $condominiIds
     * @return \Illuminate\Support\Collection<int, object{anagrafica_id: int, condominio_id: int}>
     */
    private function senzaUnita(array $condominiIds): \Illuminate\Support\Collection
    {
        $oggi = now()->toDateString();
        $righe = fn ($q) => $q->selectRaw('1')->from('anagrafica_immobile')->join('immobili', 'immobili.id', '=', 'anagrafica_immobile.immobile_id')
            ->whereColumn('anagrafica_immobile.anagrafica_id', 'anagrafica_condominio.anagrafica_id')
            ->whereColumn('immobili.condominio_id', 'anagrafica_condominio.condominio_id');

        return DB::table('anagrafica_condominio')
            ->when($condominiIds !== [], fn ($q) => $q->whereIn('anagrafica_condominio.condominio_id', $condominiIds))
            ->whereExists(fn ($q) => $righe($q))
            ->whereNotExists(fn ($q) => $righe($q)->where('anagrafica_immobile.attivo', true)
                ->where(fn ($w) => $w->whereNull('anagrafica_immobile.data_fine')->orWhere('anagrafica_immobile.data_fine', '>=', $oggi)))
            ->distinct()
            ->get(['anagrafica_condominio.anagrafica_id', 'anagrafica_condominio.condominio_id'])
            ->map(fn ($r) => (object) ['anagrafica_id' => (int) $r->anagrafica_id, 'condominio_id' => (int) $r->condominio_id]);
    }

    /**
     * Show the form for creating a new anagrafica.
     *
     * This method:
     * - Retrieves all buildings (condomini) from the database.
     * - Returns an Inertia view (`anagrafiche/AnagraficheNew`) with the building data.
     *
     * @return \Inertia\Response The rendered view with required data for the creation form.
     */
    public function create(): Response
    {
        Gate::authorize('create', Anagrafica::class);

        return Inertia::render('anagrafiche/AnagraficheNew', [
            'condomini' => CondominioResource::collection(Condominio::all())
        ]);
    }

    /**
     * Store a newly created anagrafica in storage.
     *
     * This method:
     * - Validates the request using `CreateAnagraficaRequest`.
     * - Creates a new `Anagrafica` record and attaches related condomini (buildings).
     * - Wraps the operation in a database transaction to ensure atomicity.
     * - Logs errors and rolls back in case of failure.
     * - Torna, con il messaggio, dove dice `dopoIlSalvataggio()`: l'elenco a chi lo consulta, se no un modulo.
     *
     * @param  \App\Http\Requests\Anagrafica\CreateAnagraficaRequest  $request
     * @return \Illuminate\Http\RedirectResponse
     *
     * @throws \Throwable
     */
    public function store(CreateAnagraficaRequest $request): RedirectResponse
    {
        Gate::authorize('create', Anagrafica::class);

        $validated = $request->validated(); 

        try {

            DB::beginTransaction();

            $anagrafica = Anagrafica::create($validated);
            RegistroModifiche::legame($anagrafica, 'condomini', 'Condomini', fn () => $anagrafica->condomini()->attach($validated['condomini']));

            DB::commit();

            return $this->dopoIlSalvataggio($anagrafica)->with(
                $this->flashSuccess(__('anagrafiche.success_create_anagrafica'))
            );

        } catch (\Exception $e) {

            DB::rollback();

            Log::error('Error creating anagrafica: ' . $e->getMessage());

            return $this->dopoIlSalvataggio(null)->with(
                $this->flashError(__('anagrafiche.error_create_anagrafica'))
            );

        }

    }

    /**
     * Dove torna chi ha salvato: una pagina che può aprire, perché un salvataggio riuscito non finisca in un rifiuto.
     *
     * L'elenco chiede «Visualizza anagrafiche», i moduli «Crea» o «Modifica anagrafiche» (`AnagraficaPolicy`): un ruolo
     * su misura può salvare senza consultare l'elenco. A chi lo consulta si torna all'elenco, come prima; agli altri il
     * modulo della persona salvata, quello di modifica se la può modificare, se no un modulo nuovo (chi arriva qui ha
     * appena creato o modificato, quindi uno dei due gli si apre). Il messaggio, di riuscita o d'errore, va con lui.
     */
    private function dopoIlSalvataggio(?Anagrafica $anagrafica): \Illuminate\Http\RedirectResponse
    {
        $utente = request()->user();

        if ($utente->can('viewAny', Anagrafica::class)) {
            return to_route('admin.anagrafiche.index');
        }

        if ($anagrafica !== null && $utente->can('update', $anagrafica)) {
            return to_route('admin.anagrafiche.edit', $anagrafica);
        }

        return to_route('admin.anagrafiche.create');
    }

    /**
     * Display the specified resource.
     */
    /**
     * La scheda dell'anagrafica.
     *
     * ## ⚠️ Questo metodo aveva il corpo vuoto, e la pagina era bianca
     *
     * Fino alla 1.11.0-beta.9 qui c'era `//`. `Route::resource` registra comunque la rotta, quindi
     * `admin/anagrafiche/{id}` rispondeva **200 con niente dentro**: pagina bianca, nessun errore,
     * nessuna riga di log. E non era una rotta che nessuno raggiungeva —
     * `resources/js/components/anagrafiche/columns.ts` ci punta col **nome della persona**
     * nell'elenco della rubrica: bastava cliccare un nome.
     *
     * È la stessa famiglia del difetto arrivato dal forum nella beta.62 — `categorie.show`
     * registrata verso un metodo inesistente, che rispondeva 500 — con una differenza che la rende
     * peggiore: **un 500 lo si segnala, una pagina bianca fa pensare che sia colpa della propria
     * connessione.** Trovato il 31/08/2026 seguendo un collegamento nuovo verso una destinazione
     * vecchia, che è il momento in cui i difetti dormienti si svegliano.
     *
     * ## Cosa mostra
     *
     * Le stesse quattro famiglie di dati della scheda del fornitore, che è il modello dichiarato:
     * recapiti, documento d'identità, i condomìni in cui la persona compare e le unità che occupa.
     * I documenti stanno nella scheda accanto (`AnagraficaDocumentoController`), perché sono un
     * elenco paginato e non un riquadro.
     */
    public function show(Anagrafica $anagrafica): Response
    {
        Gate::authorize('view', $anagrafica);

        $anagrafica->loadMissing([
            'condomini',
            'user',
            // Le unità con il **ruolo** e la **quota**, che stanno sulla pivot: senza, la scheda
            // direbbe «occupa tre unità» senza dire a che titolo, che è l'unica cosa che conta.
            'immobili' => fn ($q) => $q->with('condominio:id,nome'),
        ]);

        return Inertia::render('anagrafiche/AnagraficheView', [
            // L'accesso e il documento d'identità li aggiunge la scheda: `AnagraficaResource` serve anche elenchi e finestre, che non devono riceverli.
            'anagrafica' => [
                ...(new AnagraficaResource($anagrafica))->resolve(),
                'user' => $anagrafica->user === null ? null : [
                    'id'      => $anagrafica->user->id,
                    'email'   => $anagrafica->user->email,
                    'sospeso' => $anagrafica->user->suspended(),
                ],
                'tipologia_documento' => $anagrafica->tipologia_documento,
                'numero_documento'    => $anagrafica->numero_documento,
                'scadenza_documento'  => $anagrafica->scadenza_documento,
            ],

            // «Le sue assemblee» sono nella linguetta «Assemblee» (decisione 651); qui una riga e il numero della linguetta. Null senza «Vede le assemblee».
            'assemblee_riepilogo' => \App\Services\Assemblee\AssembleeDellaPersona::riepilogo($anagrafica, request()->user()),

            // ⚠️ Le unità non passano da `AnagraficaResource`: quella è condivisa da mezzo
            // programma e non carica la pivot. Si adattano qui, dove si sa cosa serve a questa
            // schermata, invece di allargare una risorsa che altri usano per altro.
            'immobili' => $anagrafica->immobili->map(fn ($immobile) => [
                'id'          => $immobile->id,
                // `etichettaEstesa` e non `etichetta`: qui lo spazio c'è, e «Int. 3 (Attico)»
                // dice più di «Attico». La regola è scritta sul modello.
                'etichetta'   => $immobile->etichetta_estesa,
                'condominio'  => $immobile->condominio?->nome,
                'tipologia'   => $immobile->pivot->tipologia,
                'quota'       => $immobile->pivot->quota,
                'attivo'      => (bool) $immobile->pivot->attivo,
                // Carbon dalla beta.31 (cast di `TitolaritaImmobile`): il JSON resta `Y-m-d`.
                'data_inizio' => $immobile->pivot->data_inizio?->toDateString(),
                'data_fine'   => $immobile->pivot->data_fine?->toDateString(),
            ])->values(),

            // Il conteggio dei documenti serve alla scheda accanto: senza, la linguetta
            // «Documenti» non sa dire se c'è qualcosa dentro prima che uno ci entri.
            'documenti_count' => $anagrafica->documenti()->count(),
        ]);
    }

    /**
     * Show the form for editing the specified anagrafica.
     *
     * This method:
     * - Loads missing relationships (specifically 'condomini') for the given Anagrafica instance.
     * - Returns an Inertia response rendering the edit form with:
     *   - The current anagrafica data wrapped in `EditAnagraficaResource`.
     *   - A collection of all available condomini (buildings), transformed with `CondominioResource`.
     *
     * @param  \App\Models\Anagrafica  $anagrafiche
     * @return \Inertia\Response
     */
    public function edit(Anagrafica $anagrafica): Response
    {
       Gate::authorize('update', $anagrafica);

       $anagrafica->loadMissing(['condomini']);

       return Inertia::render('anagrafiche/AnagraficheEdit', [
            'anagrafica'  => new EditAnagraficaResource($anagrafica),
            'condomini'   => CondominioResource::collection(Condominio::all())
       ]);
       
    }

    /**
     * Update the specified anagrafica in storage.
     *
     * This method:
     * - Validates the incoming request using `UpdateAnagraficaRequest`.
     * - Begins a database transaction to ensure atomicity.
     * - Updates the `Anagrafica` model with validated data.
     * - Syncs the associated `condomini` (buildings).
     * - Commits the transaction on success and returns a redirect with a success message.
     * - Rolls back and logs the error on failure, then redirects with an error message.
     *
     * @param  \App\Http\Requests\UpdateAnagraficaRequest  $request
     * @param  \App\Models\Anagrafica  $anagrafiche
     * @return \Illuminate\Http\RedirectResponse
     */
    /** La PEC cambiata nella scheda: il giorno in cui la persona aveva comunicato quella di prima non vale per la nuova. */
    public const PEC_CAMBIATA = 'La PEC è cambiata: il giorno «PEC comunicata dalla persona il» era della PEC di prima, ed è stato tolto. Se la persona ti ha '
        . 'comunicato questa, scrivi il giorno.';

    /**
     * La PEC cambia e il giorno mandato è quello di prima: il giorno va tolto. Un giorno nuovo scritto insieme alla PEC nuova resta.
     *
     * @param array<string, mixed> $validated
     */
    private static function giornoDellaPecDiPrima(Anagrafica $anagrafica, array $validated): bool
    {
        $prima = $anagrafica->pec_comunicata_il === null ? null : substr((string) $anagrafica->pec_comunicata_il, 0, 10);
        if ($prima === null || ! filled($anagrafica->pec) || ! array_key_exists('pec', $validated)) {
            return false;
        }
        $cambiata = mb_strtolower(trim((string) $validated['pec'])) !== mb_strtolower(trim((string) $anagrafica->pec));
        $giorno = $validated['pec_comunicata_il'] ?? null;

        return $cambiata && filled($giorno) && substr((string) $giorno, 0, 10) === $prima;
    }

    /**
     * I condomini che il salvataggio toglie dalla scheda: quelli di adesso che nel campo mandato non ci sono più. Il campo vuoto (o mancante) li toglie tutti.
     *
     * @param  mixed  $mandati  il campo «Condomini» come l'ha validato la richiesta
     * @return list<int>
     */
    private static function condominiTolti(Anagrafica $anagrafica, mixed $mandati): array
    {
        $restano = array_map('intval', \Illuminate\Support\Arr::wrap($mandati));

        return $anagrafica->condomini()->pluck('condomini.id')->map(fn ($id) => (int) $id)->reject(fn (int $id) => in_array($id, $restano, true))->values()->all();
    }

    public function update(UpdateAnagraficaRequest $request, Anagrafica $anagrafica): RedirectResponse
    {
        Gate::authorize('update', $anagrafica);

        $validated = $request->validated(); 
        // La PEC cambiata con il giorno di prima: quel giorno era della PEC di prima (la persona non ha comunicato questa), e si toglie. Il messaggio lo dice.
        $giornoTolto = self::giornoDellaPecDiPrima($anagrafica, $validated);
        if ($giornoTolto) {
            $validated['pec_comunicata_il'] = null;
        }

        // Un condominio che si toglie dalla scheda non porta via niente di una persona che lì ha ancora qualcosa da fare: lo dice la frase, e non si salva nulla.
        $frase = DatiDellaPersonaNeiCondomini::fraseDelCondominioConDati($anagrafica, self::condominiTolti($anagrafica, $validated['condomini'] ?? null));
        if ($frase !== null) {
            return back()->with($this->flashError($frase));
        }

        try {

            DB::beginTransaction();

            $anagrafica->update($validated);
            RegistroModifiche::legame($anagrafica, 'condomini', 'Condomini', fn () => $anagrafica->condomini()->sync($validated['condomini']));

            DB::commit();

            return $this->dopoIlSalvataggio($anagrafica)->with(
                $this->flashSuccess(__('anagrafiche.success_update_anagrafica') . ($giornoTolto ? ' ' . self::PEC_CAMBIATA : ''))
            );

        } catch (\Exception $e) {

            DB::rollback();

            Log::error('Error updating anagrafica: ' . $e->getMessage());

            return $this->dopoIlSalvataggio($anagrafica)->with(
                $this->flashError(__('anagrafiche.error_update_anagrafica'))
            );
        }

    }

    /**
     * Remove the specified anagrafica from storage.
     *
     * This method:
     * - Checks if the specified `anagrafica` has any associated condomini.
     * - If associated condomini exist, redirects back with an error message.
     * - If no associated condomini are found, attempts to delete the `anagrafica`.
     * - On success, redirects back with a success message.
     * - On failure, logs the error and redirects with an error message.
     *
     * @param  \App\Models\Anagrafica  $anagrafiche
     * @return \Illuminate\Http\RedirectResponse
     */
    public function destroy(Anagrafica $anagrafica): RedirectResponse
    {
        Gate::authorize('delete', $anagrafica);

        // Check if the anagrafica has any condomini associated with it
        if ($anagrafica->condomini()->exists()) {
            return back()->with(
                $this->flashError(__('anagrafiche.anagrafica_has_building'))
            );
        }

        // 1.13.0-beta.3: chi ha una riga del riporto di una chiusura non si cancella: la cascata la toglierebbe in silenzio, e le rate del nuovo
        // esercizio perderebbero il conguaglio. La riga si toglie con «Annulla l'approvazione» o «Rifai le scelte».
        $delRiporto = \App\Models\Saldo::where('anagrafica_id', $anagrafica->id)->whereNotNull('chiusura_id')->orderBy('id')->first();
        if ($delRiporto !== null) {
            return back()->with($this->flashError($anagrafica->nome . ' non si può eliminare, perché ha una riga del riporto. ' . $delRiporto->fraseDelRiporto()));
        }

        // B2 (S5, inv. 19): chi compare in un passaggio di titolarità registrato non si cancella. La FK di
        // `saldi.anagrafica_id` è in cascata: sparirebbe una sola gamba della coppia di conguaglio, e lo
        // storico dell'unità perderebbe il nome (verifica S5, R3).
        // 1.11.0-beta.44: la successione e l'accrescimento nominano come chi entra una persona sola; le altre stanno nel registro. Rilievo
        // L17 della Fase 1-bis: prima di tutto le righe in saldi di un passaggio (la cascata ne toglierebbe una gamba), che coprono anche i
        // nudi tornati pieni oltre il primo; il registro solo sulle unità dove la persona ha avuto una riga, non su tutti i condomìni.
        // Rilievo GA6 del giro: anche una riga che un passaggio ha scritto (il nudo tornato pieno oltre il primo, senza righe in saldi): la
        // cascata la toglierebbe, e il registro del passaggio non saprebbe più disfarla.
        $righeDellaPersona = \Illuminate\Support\Facades\DB::table('anagrafica_immobile')->where('anagrafica_id', $anagrafica->id)->get(['id', 'immobile_id']);
        $unitaDellaPersona = $righeDellaPersona->pluck('immobile_id')->unique()->all();
        $idRighe = $righeDellaPersona->pluck('id')->map(fn ($id) => (int) $id)->all();
        $parteDiUnPassaggio = \App\Models\Gestionale\Subentro::where('anagrafica_uscente_id', $anagrafica->id)->orWhere('anagrafica_entrante_id', $anagrafica->id)->exists()
            || \App\Models\Saldo::where('anagrafica_id', $anagrafica->id)->whereNotNull('subentro_id')->exists()
            || ($unitaDellaPersona !== [] && \App\Models\Gestionale\Subentro::whereIn('immobile_id', $unitaDellaPersona)->get()
                ->contains(fn ($s) => in_array((int) $anagrafica->id, $s->entranti(), true) || array_intersect($s->righeDelRegistro(), $idRighe) !== []));
        // 1.11.0-beta.53 (Coda 244): anche un saldo del Wallet legato a un passaggio. La cascata lo toglierebbe in silenzio, e
        // l'annullamento del passaggio non lo troverebbe più per toglierlo o nominarlo.
        $legate = \App\Models\Saldo::where('anagrafica_id', $anagrafica->id)->whereNotNull('passaggio_id')->get(['id', 'condominio_id', 'esercizio_id', 'passaggio_id']);
        if ($parteDiUnPassaggio || $legate->isNotEmpty()) {
            // Chi ha solo saldi legati non compare in un passaggio: sono i saldi che la nominano, e la frase dice i loro fatti. Chi è parte di un
            // passaggio resta anche senza.
            return back()->with(
                $this->flashError($parteDiUnPassaggio
                    ? 'Questa anagrafica compare in un passaggio di titolarità registrato (vendita, locazione, usufrutto o successione): non si può eliminare, perché lo storico delle unità, il conguaglio in saldi e i saldi legati a un passaggio la nominano.'
                    : 'Questa anagrafica non si può eliminare, perché i saldi legati a un passaggio di titolarità (vendita, locazione, usufrutto o successione) la nominano. '
                        . \App\Services\Subentro\FermataDopoScrivi::fattiDeiLegati($legate, null, 'la parte', togli: true))
            );
        }

        // 1.12.0-beta.4: chi ha un accordo di rientro non si cancella. L'accordo è un atto firmato con la persona, con la sua scansione: la
        // cascata lo toglierebbe con le rate coperte, e la scansione resterebbe fra i documenti senza un proprietario.
        $accordi = \App\Models\Gestionale\AccordoRientro::where('anagrafica_id', $anagrafica->id)->pluck('id');
        if ($accordi->isNotEmpty()) {
            $conLaScansione = \App\Models\Documento::where('documentable_type', \App\Models\Gestionale\AccordoRientro::class)->whereIn('documentable_id', $accordi)->exists();

            return back()->with($this->flashError($conLaScansione ? self::CON_UN_ACCORDO_CON_LA_SCANSIONE : self::CON_UN_ACCORDO));
        }

        // Coda 167 (1.11.0-beta.40, reperto R15 della Fase 1-bis): chi ha versato per il debito di un altro è legato
        // agli incassi dal campo `riferimento` delle righe, che non ha chiave esterna. Cancellandolo, il riquadro
        // «Versamenti per conto di altri», l'elenco degli incassi e il registro perderebbero il suo nome in silenzio.
        if (\App\Models\Gestionale\RigaScrittura::where('riferimento_type', Anagrafica::class)->where('riferimento_id', $anagrafica->id)->exists()) {
            return back()->with(
                $this->flashError('Questa anagrafica compare come «Versato da» in un incasso: non si può eliminare, perché l\'incasso e il registro la nominano.')
            );
        }

        // Chi ha versato un incasso da terzi (l'affitto dell'antenna, gli interessi) è scritto sulle righe dell'incasso e del suo storno, da cui il
        // registro di contabilità legge la controparte; di solito non è del condominio, e la guardia qui sopra non lo ferma. La chiave esterna è
        // `nullOnDelete`: cancellandolo, il registro perderebbe il suo nome in silenzio.
        if (\App\Models\Gestionale\RigaScrittura::where('anagrafica_id', $anagrafica->id)
            ->whereHas('scrittura', fn ($q) => $q->whereIn('tipo_movimento', [
                \App\Enums\TipoMovimentoContabile::INCASSO_DIVERSO->value,
                \App\Enums\TipoMovimentoContabile::STORNO_INCASSO_DIVERSO->value,
            ]))
            ->exists()) {
            return back()->with(
                $this->flashError('Questa anagrafica compare come «chi ha versato» in un incasso da terzi: non si può eliminare, perché il registro di contabilità la nomina.')
            );
        }

        // Le chiavi esterne di quote, titolarità, saldi, crediti e righe di riparto sono in cascata: chi ha righe in una di quelle tabelle, in qualunque
        // condominio, anche staccata a mano da tutti, non si elimina. Ultima guardia: le frasi di sopra dicono motivi più precisi.
        $frase = DatiDellaPersonaNeiCondomini::fraseDellEliminazioneConDati($anagrafica);
        if ($frase !== null) {
            return back()->with($this->flashError($frase));
        }

        try {

            $anagrafica->delete();

            return back()->with(
                $this->flashSuccess(__('anagrafiche.success_delete_anagrafica'))
            );

        } catch (\Exception $e) {

            Log::error('Error deleting anagrafica: ' . $e->getMessage());

            return back()->with(
                $this->flashError(__('anagrafiche.error_delete_anagrafica'))
            );

        }

    }
}

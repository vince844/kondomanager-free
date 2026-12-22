<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\Gestioni;

use App\Services\RegistroModifiche\Gesto;
use App\Services\RegistroModifiche\RegistroModifiche;
use App\Http\Controllers\Controller;
use App\Http\Requests\Gestionale\Gestione\CreateGestioneRequest;
use App\Http\Requests\Gestionale\Gestione\GestioneIndexRequest;
use App\Http\Requests\Gestionale\Gestione\UpdateGestioneRequest;
use App\Http\Resources\Condominio\CondominioResource;
use App\Http\Resources\Gestionale\Gestioni\GestioneResource;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\ScritturaContabile;
use App\Models\Gestione;
use App\Models\Saldo;
use App\Services\Gestionale\Esercizi\AggancioDellaGestione;
use App\Services\Gestionale\Esercizi\FotografiaDellAggancio;
use App\Traits\HandleFlashMessages;
use App\Traits\OrdinaElenco;
use App\Traits\PaginaElenco;
use App\Traits\HasCondomini;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class GestioneController extends Controller
{
     use HandleFlashMessages, HasCondomini, OrdinaElenco, PaginaElenco;

    /**
     * Display a listing of the management entities for a specific condominium and fiscal year.
     *
     * This method handles the main index page for management entities, providing filtered
     * and paginated results based on the request parameters. It supports search by name
     * and integrates with Inertia.js for Vue.js frontend rendering.
     *
     * @param \App\Http\Requests\GestioneIndexRequest $request The validated request containing filters and pagination parameters
     * @param \App\Models\Condominio $condominio The condominium entity from route binding
     * @param \App\Models\Esercizio $esercizio The fiscal year entity from route binding
     * 
     * @return \Inertia\Response Inertia.js response with all data needed for the frontend
     * 
     * @throws \Illuminate\Auth\Access\AuthorizationException If user is not authorized
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException If models not found
     * 
     * @uses \App\Http\Requests\GestioneIndexRequest For request validation
     * @uses \App\Http\Resources\CondominioResource For condominium data transformation
     * @uses \App\Http\Resources\GestioneResource For management entities data transformation
     * 
     * @action GET /condominio/{condominio}/esercizio/{esercizio}/gestioni
     * @name gestioni.index
     */
    public function index(GestioneIndexRequest $request, Condominio $condominio, Esercizio $esercizio): Response
    {
        /** @var \Illuminate\Http\Request $request */
        $validated = $request->validated();

        // Le righe per pagina si risolvono qui, una volta: la scelta esplicita se c'è, altrimenti
        // quella che l'utente aveva già fatto su questo elenco, altrimenti le impostazioni generali.
        $validated['per_page'] = $this->righePerPagina($request);

        $esercizi = $condominio->esercizi()
            ->orderBy('data_inizio', 'desc')
            ->get(['id', 'nome', 'stato']);

        $gestioni = $esercizio->gestioni()
            ->when($validated['nome'] ?? false, function ($query, $name) {
                $query->where('nome', 'like', "%{$name}%");
            })
            ->with(['esercizi' => function ($query) use ($esercizio) {
                $query->where('esercizio_id', $esercizio->id);
            }])
            ->tap(fn ($q) => $this->ordina($q, $validated, GestioneIndexRequest::colonneOrdinabili(), predefinita: 'nome'))
            ->paginate($validated['per_page']);

        return Inertia::render('gestionale/gestioni/GestioniList', [
            'condominio' => $condominio,
            'condomini'  => CondominioResource::collection($this->getCondomini()),
            'esercizio'  => $esercizio,
            'esercizi'   => $esercizi,
            'gestioni'   => GestioneResource::collection($gestioni)->resolve(),
            'meta' => [
                'current_page' => $gestioni->currentPage(),
                'last_page'    => $gestioni->lastPage(),
                'per_page'     => $gestioni->perPage(),
                'total'        => $gestioni->total(),
            ],
            'filters' => $request->only(['nome']),
            // «Aggancia al 2027» (decisione 1161), o null dalla pagina dell'esercizio in corso.
            'aggancio' => $this->aggancioDallaPagina($condominio, $esercizio),
            'sort'      => $validated['sort'] ?? null,
            'direction' => $validated['direction'] ?? null,
        ]);
    }

    /**
     * Show the form for creating a new management entity for a specific condominium and fiscal year.
     *
     * This method displays the creation form for a new management entity within the context
     * of a specific condominium and fiscal year. It prepares all necessary data for the
     * frontend form and handles the condominium selection for navigation purposes.
     *
     * @param \App\Models\Condominio $condominio The condominium entity from route binding
     * @param \App\Models\Esercizio $esercizio The fiscal year entity from route binding
     * 
     * @return \Inertia\Response Inertia.js response with data for the creation form
     * 
     * @throws \Illuminate\Auth\Access\AuthorizationException If user is not authorized to create management entities
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException If condominium or fiscal year not found
     * 
     * @uses \App\Models\Condominio For condominium data
     * @uses \App\Models\Esercizio For fiscal year data
     * 
     * @action GET /condominio/{condominio}/esercizio/{esercizio}/gestioni/create
     * @name gestioni.create
     * 
     * @middleware auth Required for accessing the creation form
     * @middleware can:create,App\Models\Gestione Authorization check for creation permission
     */
    public function create(Condominio $condominio, Esercizio $esercizio): Response|RedirectResponse
    {
        if ($rifiuto = self::esercizioFermo($esercizio)) {
            return back()->with($this->flashError($rifiuto));
        }
        $condomini = $this->getCondomini();

        return Inertia::render('gestionale/gestioni/GestioniNew', [
            'condominio' => $condominio,
            'condomini'  => $condomini,
            'esercizio'  => $esercizio
        ]);
    }

    /**
     * Store a newly created management entity in storage.
     *
     * This method handles the creation of a new management entity (Gestione) within the context
     * of a specific condominium and fiscal year. It performs the creation within a database
     * transaction to ensure data consistency and automatically calculates the validity period
     * based on the intersection between the management dates and fiscal year dates.
     *
     * @param \App\Http\Requests\CreateGestioneRequest $request The validated request containing management data
     * @param \App\Models\Condominio $condominio The condominium entity from route binding
     * @param \App\Models\Esercizio $esercizio The fiscal year entity from route binding
     * 
     * @return \Illuminate\Http\RedirectResponse Redirects to the management index with flash message
     * 
     * @throws \Throwable On any error during the creation process, triggers transaction rollback
     * 
     * @uses \App\Models\Gestione For creating the management entity
     * @uses \App\Http\Requests\CreateGestioneRequest For request validation and data sanitization
     * @uses \Illuminate\Support\Facades\DB For database transaction management
     * @uses \Illuminate\Support\Facades\Log For error logging
     * 
     * @action POST /condominio/{condominio}/esercizio/{esercizio}/gestioni
     * @name gestioni.store
     * 
     * @transaction Ensures atomic creation of management entity and its association
     * @validation Uses CreateGestioneRequest for data validation
     * @logging Logs detailed error information on failure
     */
    public function store(CreateGestioneRequest $request, Condominio $condominio, Esercizio $esercizio): RedirectResponse
    {
        if ($rifiuto = self::esercizioFermo($esercizio)) {
            return back()->with($this->flashError($rifiuto));
        }
        try {
            DB::beginTransaction();
            
            $data = $request->validated();

            // Crea la gestione e la lega all'esercizio selezionato (non per forza aperto), con il periodo della gestione dentro l'esercizio: la stessa strada
            // di «Crea il piano straordinario» del seguito delle delibere.
            \App\Services\Gestionale\CreazioneDellaGestione::crea($condominio, $esercizio, $data);

            DB::commit();

        } catch (\Throwable $e) {

            DB::rollBack();

            Log::error('Error creating gestione', [
                'condominio_id' => $condominio->id,
                'esercizio_id'  => $esercizio->id,
                'exception'     => $e,
            ]);

            return to_route('admin.gestionale.esercizi.gestioni.index', [
                'condominio' => $condominio->id,
                'esercizio'  => $esercizio->id,
            ])->with($this->flashError(__('gestionale.error_create_gestione')));
        }

        return to_route('admin.gestionale.esercizi.gestioni.index', [
            'condominio' => $condominio->id,
            'esercizio'  => $esercizio->id,
        ])->with($this->flashSuccess(__('gestionale.success_create_gestione')));
    }
    


    /**
     * Show the form for editing an existing management entity.
     *
     * This method displays the edit form for an existing management entity (Gestione)
     * within the context of a specific condominium and fiscal year. It prepares the
     * management entity data for the frontend form using a resource for proper data
     * transformation and serialization.
     *
     * @param \App\Models\Condominio $condominio The condominium entity from route binding
     * @param \App\Models\Esercizio $esercizio The fiscal year entity from route binding
     * @param \App\Models\Gestione $gestione The management entity to edit from route binding
     * 
     * @return \Inertia\Response Inertia.js response with data for the edit form
     * 
     * @throws \Illuminate\Auth\Access\AuthorizationException If user is not authorized to edit management entities
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException If condominium, fiscal year, or management entity not found
     * 
     * @uses \App\Http\Resources\GestioneResource For transforming management entity data for frontend
     * @uses \Inertia\Inertia For rendering the Vue.js component
     * 
     * @action GET /condominio/{condominio}/esercizio/{esercizio}/gestioni/{gestione}/edit
     * @name gestioni.edit
     * 
     * @middleware auth Required for accessing the edit form
     * @middleware can:update,gestione Authorization check for update permission on the management entity
     */
    public function edit(Condominio $condominio, Esercizio $esercizio, Gestione $gestione): Response|RedirectResponse
    {
        if ($rifiuto = self::esercizioFermo($esercizio)) {
            return back()->with($this->flashError($rifiuto));
        }
        return Inertia::render('gestionale/gestioni/GestioniEdit', [
            'condominio' => $condominio,
            'esercizio'  => $esercizio,
            'gestione'   => new GestioneResource($gestione),
            // Coda 1038: la fine di un'opera che un rendiconto approvato ha già conguagliato, o detto in corso.
            'fine_dell_opera' => \App\Services\Riparto\DateDellOpera::perLaPagina($gestione),
            // Coda 1037 (decisione 1348 (2)): la fine di una straordinaria non è un campo, ma lo stato dei lavori con «Chiudi i lavori» o «Riapri i lavori».
            'lavori' => \App\Services\Riparto\LavoriDellOpera::stato($gestione),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateGestioneRequest $request, Condominio $condominio, Esercizio $esercizio, Gestione $gestione): RedirectResponse
    {
        if ($rifiuto = self::esercizioFermo($esercizio)) {
            return back()->with($this->flashError($rifiuto));
        }
        try {

            DB::beginTransaction();
            
            $data = $request->validated();
            // Coda 1037: la fine di una straordinaria che resta tale non arriva dal modulo (`UpdateGestioneRequest`): vale quella che c'è.
            $fine = array_key_exists('data_fine', $data) ? $data['data_fine'] : $gestione->data_fine?->toDateString();

            // Coda 984 (A7): le date di una stagione con spese o rate emesse non si spostano lasciandole fuori; si crea la gestione della nuova stagione.
            // Coda 1038: la fine di un'opera non cambia ciò che un rendiconto approvato ne ha detto, e il tipo della gestione nemmeno.
            if ($rifiuto = \App\Services\Riparto\DateDellOpera::rifiuto($gestione, $fine, $data['tipo'] ?? null)
                ?? \App\Services\Riparto\DateDellaStagione::rifiuto($gestione, $data['data_inizio'] ?? null, $fine)) {
                DB::rollBack();

                return back()->with($this->flashError($rifiuto));
            }

            // ⚠️ **L'esercizio è quello della pagina** (1.12.0-beta.14). Qui si cercava «l'esercizio aperto» per conto proprio, il primo che il
            // database restituisce: con due esercizi aperti (decisione 707 (4)) la gestione modificata dalla pagina del 2026 finiva legata anche
            // al 2025, e con la regola del più recente quella del 2025 anche al 2026. E03 e gruppo D (1.13.0-beta.2): dalla pagina del terminato
            // la gestione si aggancia al terminato. Da un anno approvato o bloccato la modifica si ferma in testa (1240), e per portare la
            // gestione nell'in corso c'è «Aggancia al …»: prima la portava qui, la strada delle Code 438 e 439, e qui le voci tecniche di
            // un'ordinaria ripartivano da zero (1148 con la 1161). Le rotte cercano la gestione dentro l'esercizio della pagina, quindi qui
            // un aggancio nuovo non arriva più: lo fa `aggancio()`.

            // Una gestione che diventa una stagione quando il suo primo anno è già approvato resta conguagliata anno per anno: quell'anno il conguaglio l'ha fatto.
            $restaPerAnno = \App\Services\Riparto\DateDellaStagione::restaPerAnno($gestione, $data['data_inizio'] ?? null, $fine);
            $millesimiPrima = \App\Services\Gestionale\DeliberaDellOpera::millesimi($gestione);
            $gestione->update($data);
            if ($restaPerAnno) {
                $gestione->forceFill(['stagione_per_anno' => true])->save();
            }

            // Associa/aggiorna la gestione all’esercizio, con il periodo della gestione dentro l'esercizio
            RegistroModifiche::legame($gestione, 'esercizi', 'Esercizi', fn () => $esercizio->gestioni()->syncWithoutDetaching([
                $gestione->id => ['attiva' => true] + $this->periodoNellEsercizio($gestione, $esercizio),
            ]));

            // 1.13.0-beta.2 (decisione 1161): la gestione agganciata all'in corso dopo il clic dell'apertura ferma le sue voci nella fotografia
            // dell'anno prima, adesso, prima che un importo dell'in corso possa cambiare; dentro la stessa transazione dell'aggancio.
            FotografiaDellAggancio::dopoLAggancio($gestione);
            // Coda 1039: la fine decide anche l'anno dei millesimi di un'opera ratificata dopo, e chi sposta la data lo deve sapere.
            $millesimiCambiati = \App\Services\Gestionale\DeliberaDellOpera::fraseDelCambio($gestione->fresh(), $millesimiPrima);

            DB::commit();

        } catch (\Throwable $e) {

            DB::rollBack();

            Log::error('Error updating gestione', [
                'condominio_id' => $condominio->id,
                'gestione_id'   => $gestione->id,
                'exception'     => $e,
            ]);

            return to_route('admin.gestionale.esercizi.gestioni.index', [
                'condominio'  => $condominio->id,
                'esercizio'   => $esercizio->id,
            ])->with($this->flashError(__('gestionale.error_update_gestione')));

        }

        return to_route('admin.gestionale.esercizi.gestioni.index', [
            'condominio'  => $condominio->id,
            'esercizio'   => $esercizio->id,
        ])->with($this->flashSuccess(__('gestionale.success_update_gestione') . ($restaPerAnno
            ? ' Il primo anno è già approvato con il suo conguaglio: questa gestione resta conguagliata anno per anno.' : '')
            . ($millesimiCambiati === null ? '' : ' ' . $millesimiCambiati)));

    }

    /**
     * Remove the specified management entity from storage.
     *
     * This method handles the soft deletion (or permanent deletion if configured)
     * of a management entity (Gestione) within the context of a specific condominium
     * and fiscal year. It provides appropriate feedback to the user through flash messages
     * and logs any errors that occur during the deletion process.
     *
     * @param \App\Models\Condominio $condominio The condominium entity from route binding
     * @param \App\Models\Esercizio $esercizio The fiscal year entity from route binding
     * @param \App\Models\Gestione $gestione The management entity to delete from route binding
     * 
     * @return \Illuminate\Http\RedirectResponse Redirects to the management index with flash message
     * 
     * @throws \Throwable On any error during the deletion process
     * @throws \Illuminate\Auth\Access\AuthorizationException If user is not authorized to delete management entities
     * 
     * @uses \App\Models\Gestione::delete() For soft deletion of the management entity
     * @uses \Illuminate\Support\Facades\Log For error logging
     * 
     * @action DELETE /condominio/{condominio}/esercizio/{esercizio}/gestioni/{gestione}
     * @name gestioni.destroy
     * 
     * @middleware auth Required for deletion
     * @middleware can:delete,gestione Authorization check for delete permission on the management entity
     * 
     * @warning This operation may be irreversible if soft deletes are not implemented
     * @note The relationship with the fiscal year is typically handled via cascade deletion or manual cleanup
     */
    public function destroy(Condominio $condominio, Esercizio $esercizio, Gestione $gestione): RedirectResponse
    {
        if ($rifiuto = self::esercizioFermo($esercizio)) {
            return back()->with($this->flashError($rifiuto));
        }
        try {
            // Livello 1: Verifica Piani Rate e Rate Emesse
            $haRateGenerate = $gestione->pianiRate()->whereHas('rate')->exists();
            if ($haRateGenerate) {
                return back()->with($this->flashError(
                    'Non si elimina: ci sono rate emesse in questa gestione. Per eliminarla, togli prima le rate dal piano rate.'
                ));
            }

            // --- NUOVO CONTROLLO: Livello 1.5: Verifica Saldi (Versione 1.9) ---
            //
            // Il conteggio comprende due famiglie che si cancellano da due posti diversi, e
            // fino alla beta.43 il messaggio ne nominava uno solo. I saldi verso fornitori
            // hanno `immobile_id` a NULL, mentre la pagina Saldi carica i pregressi passando
            // **dagli immobili** (`SaldoInizialeController::index`): un debito fornitore lì non
            // compare, e l'amministratore leggeva un'istruzione che non poteva eseguire.
            // Si gestiscono dalla situazione debitoria del fornitore, che ha la sua rotta di
            // eliminazione. Il divieto resta: a cambiare è che ora dice dove andare.
            //
            // Coda 464: la sezione «Saldi Iniziali» mostra i saldi dell'esercizio aperto e, a scelta, di un terminato (Coda 1097), mentre qui si
            // contano quelli di ogni esercizio: la frase dice quanti sono e che cosa la sezione mostra, e non manda a eliminare da lì saldi
            // che lì possono non comparire (come il rifiuto dell'eliminazione di un esercizio, `EsercizioController::datiCheTrattengonoLEsercizio`).
            $saldiCondomini = Saldo::where('gestione_id', $gestione->id)->whereNull('fornitore_id')->count();
            $saldiFornitori = Saldo::where('gestione_id', $gestione->id)->whereNotNull('fornitore_id')->count();

            if ($saldiCondomini + $saldiFornitori > 0) {
                $dove = [];
                if ($saldiCondomini > 0) {
                    $dove[] = ($saldiCondomini === 1 ? '1 saldo di un condòmino' : "{$saldiCondomini} saldi dei condòmini")
                        . ' (la sezione «Saldi iniziali» mostra quelli dell\'esercizio in corso e, a scelta, di un terminato)';
                }
                if ($saldiFornitori > 0) {
                    $dove[] = ($saldiFornitori === 1 ? '1 debito verso un fornitore' : "{$saldiFornitori} debiti verso fornitori")
                        . ' (nella situazione debitoria del fornitore, non nella sezione «Saldi iniziali»)';
                }

                return back()->with($this->flashError(
                    'Impossibile eliminare: la gestione contiene saldi iniziali pregressi: '
                    . implode(' e ', $dove) . '.'
                ));
            }
            // -------------------------------------------------------------------

            // Livello 2: Verifica Scritture Contabili (Movimenti in Partita Doppia)
            $totaleScritture = ScritturaContabile::where('gestione_id', $gestione->id)->count();
            
            if ($totaleScritture > 0) {
                return back()->with($this->flashError(
                    'Non si elimina: la gestione ha ' . ($totaleScritture === 1 ? '1 scrittura contabile' : "{$totaleScritture} scritture contabili") . '. Elimina prima i movimenti.'
                ));
            }

            // Livello 3: Eliminazione sicura in Cascata
            DB::beginTransaction();
            
            // Il registro delle modifiche: l'eliminazione della gestione è un gesto solo, con i piani che spariscono contati prima.
            $pianiDellaGestione = $gestione->pianiRate()->count();
            RegistroModifiche::durante(Gesto::sulModello($gestione)->azione('eliminata')->riepilogo('Gestione «' . $gestione->nome . '» eliminata'
                . ($pianiDellaGestione > 0 ? ', con ' . $pianiDellaGestione . ($pianiDellaGestione === 1 ? ' piano rate' : ' piani rate') : '')), function () use ($gestione) {
                if ($gestione->pianoConto) {
                    $gestione->pianoConto->delete();
                }

                $gestione->pianiRate()->delete();
                $gestione->delete();
            });

            DB::commit();

            return to_route('admin.gestionale.esercizi.gestioni.index', [
                'condominio'  => $condominio->id,
                'esercizio'   => $esercizio->id,
            ])->with($this->flashSuccess('Gestione eliminata con successo.'));

        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error deleting gestione', [
                'gestione_id'    => $gestione->id,
                'condominio_id'  => $condominio->id,
                'exception'      => $e,
            ]);

            return back()->with($this->flashError(__('gestionale.error_delete_gestione')));
        }
    }

    /**
     * «Aggancia al 2027» (1.13.0-beta.2; decisione 1161). La straordinaria non spuntata al clic dell'apertura resta nel 2026; per farne il piano
     * rate del 2027 deve stare anche nel 2027, e la scheda salvata dalla pagina del terminato la lascia nel terminato (E03 e gruppo D). Qui, dall'elenco
     * delle gestioni di un esercizio che non è in corso, la gestione entra anche nell'esercizio in corso che viene dopo: con il suo periodo dentro
     * l'esercizio (la regola del clic, Coda 978) e con la fotografia delle sue voci negli anni che ce l'hanno, prima che un importo
     * del 2027 possa cambiare (B5, `FotografiaDellAggancio`). Un'ordinaria porta poi le sue voci tecniche a € 0,00 nel 2027, come al clic (1148), se ogni
     * suo anno non in corso ha la fotografia. Nient'altro della gestione cambia: nome, date, la sua riga nel 2026.
     */
    public function aggancio(Condominio $condominio, Esercizio $esercizio, Gestione $gestione): RedirectResponse
    {
        // Le rotte annidate cercano già il figlio dentro il padre; la guardia nel controller resta, come chiede `RotteAnnidateSenzaGuardiaTest`.
        abort_unless((int) $esercizio->condominio_id === (int) $condominio->id && (int) $gestione->condominio_id === (int) $condominio->id, 404);

        $qui = to_route('admin.gestionale.esercizi.gestioni.index', ['condominio' => $condominio->id, 'esercizio' => $esercizio->id]);
        $inCorso = $this->inCorsoDopo($condominio, $esercizio);
        if ($inCorso === null) {
            return $qui->with($this->flashError('Non c\'è un esercizio in corso dopo il ' . self::anni($esercizio) . ' a cui agganciare la gestione.'));
        }
        if ($inCorso->gestioni()->whereKey($gestione->id)->exists()) {
            return $qui->with($this->flashError('«' . $gestione->nome . '» è già nel ' . self::anni($inCorso) . '.'));
        }

        // L'aggancio sta in `AggancioDellaGestione`, lo stesso che fa lo storno di una fattura di un anno bloccato (Coda 981).
        try {
            ['periodo' => $periodo, 'fermate' => $fermate, 'tecniche' => $tecniche] = AggancioDellaGestione::aggancia($gestione, $inCorso);
        } catch (\Throwable $e) {
            Log::error('Error attaching gestione to the current esercizio', ['condominio_id' => $condominio->id, 'gestione_id' => $gestione->id, 'exception' => $e]);

            return $qui->with($this->flashError(__('gestionale.error_update_gestione')));
        }

        // Il periodo vuoto (Coda 968): nessuna data si inventa, come al clic e nell'importatore; il messaggio dice perché la gestione non ne ha uno. Per
        // un'ordinaria vuol dire tutto l'anno (1174), e il messaggio dice le date dell'esercizio.
        $senzaPeriodo = $gestione->tipo !== 'ordinaria' && ($periodo['data_inizio'] === null || $periodo['data_fine'] === null);
        $quando = AggancioDellaGestione::quando($gestione, $inCorso, $periodo);

        return to_route('admin.gestionale.esercizi.gestioni.index', ['condominio' => $condominio->id, 'esercizio' => $inCorso->id])
            ->with($this->flashSuccess('«' . $gestione->nome . '» è anche nel ' . self::anni($inCorso) . $quando
                . ($senzaPeriodo ? '. Il' : ': il') . ' suo piano rate del ' . self::anni($inCorso) . ' si crea da «Piani rate».'
                . ($fermate > 0 ? ' Nel ' . self::anni($esercizio) . ' le sue voci restano con gli importi di oggi.' : '')
                . AggancioDellaGestione::fraseDelleTecniche($tecniche, $inCorso)));
    }

    /**
     * Le finestre «Chiudi i lavori» e «Riapri i lavori» (Coda 1037, decisioni 1298 e 1348): che cosa dicono prima del clic. Per chiudere, con il giorno
     * scritto (`?giorno=aaaa-mm-gg`): il rifiuto, o il rendiconto in cui va il conguaglio, le sue cifre e gli avvisi che non fermano. Per riaprire
     * (`?riapri=1`): il rifiuto, o il conguaglio che non si propone più.
     */
    public function lavori(\Illuminate\Http\Request $request, Condominio $condominio, Esercizio $esercizio, Gestione $gestione): \Illuminate\Http\JsonResponse
    {
        abort_unless((int) $esercizio->condominio_id === (int) $condominio->id && (int) $gestione->condominio_id === (int) $condominio->id, 404);
        if ($rifiuto = self::esercizioFermo($esercizio)) {
            return response()->json(['rifiuto' => $rifiuto . '.']);
        }

        return response()->json($request->boolean('riapri') ? \App\Services\Riparto\LavoriDellOpera::anteprimaDellaRiapertura($gestione)
            : \App\Services\Riparto\LavoriDellOpera::anteprimaDellaChiusura($gestione, $request->string('giorno')->toString() ?: null));
    }

    /** «Chiudi i lavori»: il giorno in cui sono finiti diventa la fine della gestione, e il conguaglio si propone nel rendiconto dell'anno che lo contiene. */
    public function chiudiILavori(\Illuminate\Http\Request $request, Condominio $condominio, Esercizio $esercizio, Gestione $gestione): RedirectResponse
    {
        abort_unless((int) $esercizio->condominio_id === (int) $condominio->id && (int) $gestione->condominio_id === (int) $condominio->id, 404);
        $giorno = (string) $request->validate(['data_fine' => ['required', 'date_format:Y-m-d']], ['data_fine.required' => 'Scrivi il giorno in cui sono finiti i lavori.'])['data_fine'];
        if ($rifiuto = self::esercizioFermo($esercizio)) {
            return back()->with($this->flashError($rifiuto . '.'));
        }
        if ($rifiuto = \App\Services\Riparto\LavoriDellOpera::rifiutoDellaChiusura($gestione, $giorno)) {
            return back()->with($this->flashError($rifiuto));
        }
        $rendiconto = \App\Services\Riparto\LavoriDellOpera::anteprimaDellaChiusura($gestione, $giorno)['rendiconto'] ?? null;
        // Coda 1039: la fine decide anche l'anno dei millesimi di un'opera ratificata dopo, e chi la scrive lo deve sapere.
        $millesimiPrima = \App\Services\Gestionale\DeliberaDellOpera::millesimi($gestione);
        try {
            RegistroModifiche::durante(Gesto::sulModello($gestione)->azione('modificata')->riepilogo('Lavori di «' . $gestione->nome . '» chiusi, finiti il '
                . implode('/', array_reverse(explode('-', $giorno)))), fn () => \App\Services\Riparto\LavoriDellOpera::chiudi($gestione, $giorno));
        } catch (\Throwable $e) {
            Log::error('Error closing the works of a gestione', ['condominio_id' => $condominio->id, 'gestione_id' => $gestione->id, 'exception' => $e]);

            return back()->with($this->flashError(__('gestionale.error_update_gestione')));
        }

        $cambio = \App\Services\Gestionale\DeliberaDellOpera::fraseDelCambio($gestione->fresh(), $millesimiPrima);

        return back()->with($this->flashSuccess('I lavori di «' . $gestione->nome . '» sono chiusi, finiti il ' . $gestione->fresh()->data_fine->format('d/m/Y')
            . ($rendiconto === null ? '.' : ': il conguaglio si propone nel rendiconto ' . $rendiconto . '.') . ($cambio === null ? '' : ' ' . $cambio)));
    }

    /** «Riapri i lavori»: la fine si toglie, e il conguaglio non si propone più finché non si chiudono di nuovo. */
    public function riapriILavori(Condominio $condominio, Esercizio $esercizio, Gestione $gestione): RedirectResponse
    {
        abort_unless((int) $esercizio->condominio_id === (int) $condominio->id && (int) $gestione->condominio_id === (int) $condominio->id, 404);
        if ($rifiuto = self::esercizioFermo($esercizio)) {
            return back()->with($this->flashError($rifiuto . '.'));
        }
        if ($rifiuto = \App\Services\Riparto\LavoriDellOpera::rifiutoDellaRiapertura($gestione)) {
            return back()->with($this->flashError($rifiuto));
        }
        $millesimiPrima = \App\Services\Gestionale\DeliberaDellOpera::millesimi($gestione);
        try {
            RegistroModifiche::durante(Gesto::sulModello($gestione)->azione('modificata')->riepilogo('Lavori di «' . $gestione->nome . '» riaperti'),
                fn () => \App\Services\Riparto\LavoriDellOpera::riapri($gestione));
        } catch (\Throwable $e) {
            Log::error('Error reopening the works of a gestione', ['condominio_id' => $condominio->id, 'gestione_id' => $gestione->id, 'exception' => $e]);

            return back()->with($this->flashError(__('gestionale.error_update_gestione')));
        }

        $cambio = \App\Services\Gestionale\DeliberaDellOpera::fraseDelCambio($gestione->fresh(), $millesimiPrima);

        return back()->with($this->flashSuccess('I lavori di «' . $gestione->nome . '» sono di nuovo in corso: il conguaglio si propone quando li chiudi.'
            . ($cambio === null ? '' : ' ' . $cambio)));
    }

    /**
     * Che cosa sa l'elenco delle gestioni per «Aggancia al 2027»: l'esercizio in corso dopo quello della pagina, come le frasi lo dicono, e le gestioni
     * della pagina che ci sono già; null se la pagina è dell'esercizio in corso, o se dopo non ce n'è uno.
     *
     * @return array{esercizio_id: int, nome: string, al: string, nel: string, inizio: string, fine: string, gia: list<int>}|null
     */
    private function aggancioDallaPagina(Condominio $condominio, Esercizio $esercizio): ?array
    {
        $inCorso = $this->inCorsoDopo($condominio, $esercizio);
        if ($inCorso === null) {
            return null;
        }
        $gia = DB::table('esercizio_gestione as qui')->join('esercizio_gestione as la', 'la.gestione_id', '=', 'qui.gestione_id')
            ->where('qui.esercizio_id', $esercizio->id)->where('la.esercizio_id', $inCorso->id)
            ->distinct()->orderBy('qui.gestione_id')->pluck('qui.gestione_id')->map(fn ($id) => (int) $id)->values()->all();

        return ['esercizio_id' => (int) $inCorso->id, 'nome' => (string) $inCorso->nome, 'al' => 'al ' . self::anni($inCorso),
            'nel' => 'nel ' . self::anni($inCorso), 'inizio' => $inCorso->data_inizio->toDateString(), 'fine' => $inCorso->data_fine->toDateString(), 'gia' => $gia];
    }

    /** «2027», o «2026/2027» per un esercizio a cavallo: come la frase del passo «Le gestioni» del wizard, che dice dove si aggancia. */
    private static function anni(Esercizio $esercizio): string
    {
        return AggancioDellaGestione::anni($esercizio);
    }

    /** L'esercizio in corso che comincia dopo quello della pagina; null se la pagina è dell'in corso o se non ce n'è uno dopo. */
    private function inCorsoDopo(Condominio $condominio, Esercizio $esercizio): ?Esercizio
    {
        if ($esercizio->stato === Esercizio::IN_CORSO) {
            return null;
        }
        $inCorso = Esercizio::apertoPiuRecente($condominio->id);

        return $inCorso !== null && $inCorso->data_inizio->gt($esercizio->data_inizio) ? $inCorso : null;
    }

    /**
     * Coda 439 (decisione 183.4): il periodo della gestione dentro l'esercizio, per la riga di `esercizio_gestione`: l'intersezione fra le date della
     * gestione e quelle dell'esercizio, il più tardo degli inizi e il più presto delle fini. Se non hanno un giorno in comune (la gestione del 2026
     * agganciata al 2027 da «Modifica gestione», un cantiere del 2028 creato dal 2027) il periodo è vuoto, le due date nulle come le lascia
     * l'importatore: prima usciva rovesciato, «dal 01/01/2027 al 31/12/2026».
     *
     * @return array{data_inizio: ?\Carbon\Carbon, data_fine: ?\Carbon\Carbon}
     */
    private function periodoNellEsercizio(Gestione $gestione, Esercizio $esercizio): array
    {
        return \App\Services\Gestionale\CreazioneDellaGestione::periodoNellEsercizio($gestione, $esercizio);
    }

    /**
     * Le gestioni di un esercizio approvato o bloccato non cambiano (1.13.0-beta.2, decisioni 1235 (1) e 1240: né «Nuova gestione», né «Modifica»,
     * né «Elimina»): «Il 2025 è bloccato: le sue gestioni non cambiano». «Aggancia al 2026» resta: porta la gestione nell'in corso senza toccare l'esercizio fermo. `null` se l'esercizio è scrivibile.
     */
    private static function esercizioFermo(Esercizio $esercizio): ?string
    {
        if (! Esercizio::statoChiusoAllaScrittura($esercizio->stato)) {
            return null;
        }

        return ucfirst(\App\Services\Gestionale\Esercizi\AperturaDellEsercizio::detto($esercizio, 'il')) . ' è ' . Esercizio::statoInParole($esercizio->stato)
            . ': le sue gestioni non cambiano';
    }
}

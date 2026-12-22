<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\Esercizi;

use App\Http\Controllers\Controller;
use App\Http\Requests\Gestionale\Esercizio\EsercizioIndexRequest;
use App\Http\Requests\Gestionale\Esercizio\UpdateEsercizioRequest;
use App\Http\Resources\Condominio\CondominioResource;
use App\Http\Resources\Gestionale\Esercizi\EsercizioResource;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\ScritturaContabile;
use App\Services\Documenti\ArchivioDocumenti;
use App\Services\Gestionale\Esercizi\DateDellaPrimaOrdinaria;
use App\Services\Gestionale\Esercizi\RiepilogoDellApertura;
use App\Services\Gestionale\Esercizi\StampeDellaChiusura;
use App\Traits\HandleFlashMessages;
use App\Traits\OrdinaElenco;
use App\Traits\PaginaElenco;
use App\Traits\HasCondomini;
use App\Traits\HasEsercizio;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class EsercizioController extends Controller
{
    use HandleFlashMessages, HasCondomini, HasEsercizio, OrdinaElenco, PaginaElenco;

    /**
     * Display a paginated list of exercises for a specific condominium.
     * 
     * This method retrieves and filters exercises based on the request parameters,
     * and returns the data needed to render the exercises list view. It also provides
     * additional context for navigation and breadcrumb components.
     *
     * @param EsercizioIndexRequest $request The validated request containing filters and pagination parameters
     * @param Condominio $condominio The condominium for which to retrieve exercises
     * 
     * @return Response Inertia response rendering the exercises list view with paginated data
     * 
     * @uses Condominio::esercizi() Eloquent relationship to access condominium's exercises
     * @uses EsercizioResource::collection() Transforms exercise data for the frontend
     * 
     * @requestParameters
     * - nome (optional): Filter exercises by name (partial match)
     * - per_page (optional): Number of items per page (default from config)
     * 
     * @responseIncludes
     * - condominio: Current condominium data
     * - esercizio: Currently active/open exercise for navigation
     * - condomini: List of all condominiums for breadcrumb dropdown
     * - esercizi: Paginated list of exercises with metadata
     * - filters: Current filter values for UI state persistence
     */
    public function index(EsercizioIndexRequest $request, Condominio $condominio): Response
    {
        /** @var \Illuminate\Http\Request $request */
        $validated = $request->validated();

        // Le righe per pagina si risolvono qui, una volta: la scelta esplicita se c'è, altrimenti
        // quella che l'utente aveva già fatto su questo elenco, altrimenti le impostazioni generali.
        $validated['per_page'] = $this->righePerPagina($request);

        // Get a list of all the esercizi create to show in the datatable
        $esercizi = $condominio->esercizi()
            ->when($validated['nome'] ?? false, function ($query, $name) {
                $query->where('nome', 'like', "%{$name}%");
            })
            // Coda 988 (decisione 1193): si parte dal più nuovo, l'esercizio in corso sopra. La freccia non si accende per l'ordine di partenza, come negli
            // altri elenchi che partono decrescenti (`sort` resta null): accesa, il terzo clic sull'intestazione non la toglierebbe più.
            ->tap(fn ($q) => $this->ordina($q, $validated, EsercizioIndexRequest::colonneOrdinabili(), predefinita: 'data_inizio', versoPredefinito: 'desc'))
            ->paginate($validated['per_page']);

        // Get the current active and open esercizio this is important to navigate gestioni menu
        $esercizio = $this->getEsercizioCorrente($condominio);
            
        return Inertia::render('gestionale/esercizi/EserciziList', [
            'condominio' => $condominio,
            'esercizio'  => $esercizio,
            'condomini'  => CondominioResource::collection($this->getCondomini()),
            'esercizi'   => EsercizioResource::collection($esercizi)->resolve(),
            // Lo stato del rendiconto di ogni esercizio della pagina: in bozza, fermato per l'assemblea, approvato.
            'stati_rendiconto' => \App\Services\Gestionale\VersioniDelRendiconto::statiInTesta(collect($esercizi->items())->pluck('id')->map(fn ($id) => (int) $id)->all()),
            // Coda 525: gli esercizi con le date sovrapposte (da versioni di prima, o dall'importazione): la riga lo dice, e si correggono le date.
            'sovrapposizioni' => (object) \App\Support\EserciziSovrapposti::delCondominio((int) $condominio->id),
            // «Apri il 2027» (1.13.0-beta.2, tappa 3): l'etichetta, il giorno da cui si apre, se oggi si apre e la pagina; null senza un esercizio in corso.
            'apertura' => \App\Services\Gestionale\Esercizi\AperturaDellEsercizio::pulsante($condominio),
            // La strada della chiusura (1.13.0-beta.3, tappa 5): dove è arrivato l'esercizio da chiudere; null se non ce n'è uno. La riga verde dopo «Approva il 2026».
            'strada_chiusura' => \App\Services\Gestionale\Esercizi\StradaDellaChiusura::per($condominio),
            'esercizio_approvato' => session('esercizio_approvato'),
            // Lo storico della 1309: sotto il nome dell'esercizio, quando e in quale anno il suo conguaglio è stato riportato.
            'conguagli_portati' => (object) \App\Services\Gestionale\Esercizi\ConguaglioPortatoNelNuovo::per($condominio, collect($esercizi->items())->pluck('id')->map(fn ($id) => (int) $id)->all()),
            // Il riepilogo dell'apertura (1154): gli esercizi della pagina che lo hanno, con l'indirizzo per scaricarlo.
            'riepiloghi' => (object) RiepilogoDellApertura::indirizzi($condominio,
                collect($esercizi->items())->pluck('id')->map(fn ($id) => (int) $id)->all()),
            // Le stampe della chiusura: per esercizio della pagina, un gruppo per chiusura che ne ha, la più recente prima.
            'stampe_chiusura' => (object) StampeDellaChiusura::perLaPagina($condominio, collect($esercizi->items())->pluck('id')->map(fn ($id) => (int) $id)->all()),
            'meta'       => [
                'current_page' => $esercizi->currentPage(),
                'last_page'    => $esercizi->lastPage(),
                'per_page'     => $esercizi->perPage(),
                'total'        => $esercizi->total(),
            ],
            'filters' => $request->only(['nome']), 
            'sort'      => $validated['sort'] ?? null,
            'direction' => $validated['direction'] ?? null,
        ]);
    }

    /**
     * «Nuovo esercizio» non c'è più (decisione 1216): il suo indirizzo porta al wizard «Apri il …» di questo condominio, non ad «Apri gli esercizi» di
     * tutti. Il primo esercizio nasce con il condominio (`CondominioService::createEsercizioForCondominio`), l'anno dopo quello in corso si apre dal wizard,
     * un anno passato lo crea solo l'importazione (decisione 1177). Con un esercizio in corso la pagina non creava mai niente. Senza un esercizio in corso
     * il wizard torna all'elenco degli esercizi con la sua frase (`AperturaRifiutataException::senzaInCorso`).
     */
    public function create(Condominio $condominio): RedirectResponse
    {
        return to_route('admin.gestionale.esercizi.apertura', $condominio);
    }

    /**
     * Display the form for editing an existing exercise.
     * 
     * This method retrieves the specified exercise and prepares the data needed
     * to render the exercise editing form. The exercise data is transformed
     * using EsercizioResource for consistent API response formatting.
     *
     * @param Condominio $condominio The condominium to which the exercise belongs
     * @param Esercizio $esercizio The exercise instance to be edited
     * 
     * @return Response Inertia response rendering the exercise edit form with exercise data
     * 
     * @uses EsercizioResource Transforms exercise data for frontend consumption
     * 
     * @responseIncludes
     * - condominio: Current condominium context
     * - esercizio: Exercise data formatted via EsercizioResource for editing
     */
    public function edit(Condominio $condominio, Esercizio $esercizio): Response
    {
        return Inertia::render('gestionale/esercizi/EserciziEdit', [
            'condominio' => $condominio,
            'condomini'  => CondominioResource::collection($this->getCondomini()),
            'esercizio'  => new EsercizioResource($esercizio),
            'stato_rendiconto' => \App\Services\Gestionale\VersioniDelRendiconto::statoInTesta($esercizio),
        ]);
    }

    /**
     * Update the specified exercise in storage.
     * 
     * This method handles updating an existing exercise with validated request data.
     * It processes the update operation and provides appropriate feedback to the user.
     * Any exceptions during the update process are logged with detailed context for debugging.
     *
     * @param UpdateEsercizioRequest $request The validated request containing updated exercise data
     * @param Condominio $condominio The condominium to which the exercise belongs
     * @param Esercizio $esercizio The exercise instance to be updated
     * 
     * @return RedirectResponse Redirects to the exercises index page with flash message
     * 
     * @throws \Throwable Logs any exceptions that occur during the update process
     * 
     * @uses UpdateEsercizioRequest::validated() Gets validated update data
     * @uses Esercizio::update() Persists the changes to the exercise record
     * 
     * @flashMessages
     * - Success: 'gestionale.success_update_esercizio'
     * - Error: 'gestionale.error_update_esercizio'
     * 
     * @logContext
     * - esercizio_id: ID of the exercise being updated
     * - condominio_id: ID of the related condominium
     * - message: Exception message
     * - trace: Full exception stack trace
     */
    public function update(UpdateEsercizioRequest $request, Condominio $condominio, Esercizio $esercizio): RedirectResponse
    {
        try {

            // Lo stato non cambia dalla modifica (Coda 295, decisione 1082): lo cambiano l'apertura e, nella beta.3, approvazione, chiusura e blocco.
            $data = \Illuminate\Support\Arr::except($request->validated(), ['stato']);
            // Coda 986 (decisione 1206): la prima ordinaria che aveva le date dell'esercizio le segue, e il messaggio lo dice.
            $segue = DateDellaPrimaOrdinaria::aggiorna($esercizio, $data);

            return to_route('admin.gestionale.esercizi.index', $condominio)
                ->with($this->flashSuccess(__('gestionale.success_update_esercizio') . ($segue === null ? '' : ' ' . $segue)));

        } catch (\Throwable $e) {

            Log::error('Error updating esercizio', [
                'esercizio_id'  => $esercizio->id,
                'condominio_id' => $condominio->id,
                'message'       => $e->getMessage(),
                'trace'         => $e->getTraceAsString(),
            ]);

            return to_route('admin.gestionale.esercizi.index', $condominio)
                ->with($this->flashError(__('gestionale.error_update_esercizio')));
            
        }
    }

    /**
     * Delete a specific exercise for a condominium.
     * 
     * This method handles the safe deletion of an exercise by enforcing business rules:
     * - Prevents deletion if it's the last exercise for the condominium
     * - Prevents deletion if the exercise is currently in 'open' state
     * - Only allows deletion of closed exercises when multiple exercises exist
     * - Prevents deletion if the exercise holds scritture contabili (also those deleted with the old
     *   soft-delete method) or other rows the database would delete or detach with it: saldi, crediti
     *   residui, piani rate, gestioni attached only to this exercise, già versato, fatture passive,
     *   deleghe F24
     * 
     * @param Condominio $condominio The condominium to which the exercise belongs
     * @param Esercizio $esercizio The exercise to be deleted
     * 
     * @return RedirectResponse Redirects back to the exercises index page with flash message
     * 
     * @throws \Throwable Logs any exceptions that occur during the deletion process
     * 
     * @uses Condominio::esercizi() Relationship to count total exercises
     * @uses Esercizio::delete() To permanently remove the exercise
     * 
     * @flashMessages
     * - Success: 'gestionale.success_delete_esercizio'
     * - Error: 'gestionale.error_delete_last_esercizio' (if last exercise)
     * - Error: 'gestionale.error_delete_opened_esercizio' (if exercise is open)
     * - Error: 'gestionale.error_delete_esercizio' (for general errors)
     */
    public function destroy(Condominio $condominio, Esercizio $esercizio): RedirectResponse
    {
        try {

            // Le rotte annidate non usano scopeBindings: senza questa verifica le
            // guardie sotto valuterebbero condizioni miste — "è l'ultimo esercizio"
            // contato sul condominio di rotta, stato e scritture letti su un esercizio
            // che può appartenere a un altro condominio.
            if ($esercizio->condominio_id !== $condominio->id) {
                abort(403, 'L\'esercizio non appartiene a questo condominio.');
            }

            $numeroEsercizi = $condominio->esercizi()->count();

            // Impedisci sempre eliminazione se:
            // 1. È l'ultimo esercizio
            // 2. È l'esercizio aperto
            if ($numeroEsercizi <= 1) {
                return to_route('admin.gestionale.esercizi.index', $condominio)
                    ->with($this->flashError(__('gestionale.error_delete_last_esercizio')));
            }

            if ($esercizio->stato === 'aperto') {
                return to_route('admin.gestionale.esercizi.index', $condominio)
                    ->with($this->flashError(__('gestionale.error_delete_opened_esercizio')));
            }

            // MURO CONTABILE: scritture_contabili.esercizio_id è cascadeOnDelete
            // (migration 2025_12_17_212946:18). Senza questa guardia, eliminare un
            // esercizio chiuso distrugge in cascata l'intero libro giornale — righe,
            // pivot quota_scrittura e fattura_scrittura — e azzera in silenzio
            // rate_quote.scrittura_contabile_id (nullOnDelete), lasciando quote con
            // importo_pagato materializzato e nessun movimento a giustificarlo.
            // Un esercizio chiuso che contiene scritture è il dato più sigillato che
            // esista: non si cancella, si conserva.
            //
            // `ScritturaContabile` usa SoftDeletes: la query di un modello non vede le righe con
            // `deleted_at` (eliminate con il metodo di prima della 1.9.1), ma la cascata del vincolo le
            // porta via lo stesso. Si contano tutte, e il messaggio lo dice.
            $numeroScritture = ScritturaContabile::withTrashed()->where('esercizio_id', $esercizio->id)->count();

            if ($numeroScritture > 0) {
                $haEliminate = ScritturaContabile::onlyTrashed()->where('esercizio_id', $esercizio->id)->exists();
                $quante = $numeroScritture === 1 ? '1 scrittura contabile' : "{$numeroScritture} scritture contabili";
                $comprese = match (true) {
                    ! $haEliminate => '',
                    $numeroScritture === 1 => ' (compresa quella eliminata in passato, che l\'elenco non mostra più ma il database conserva)',
                    default => ' (comprese quelle eliminate in passato, che l\'elenco non mostra più ma il database conserva)',
                };

                return to_route('admin.gestionale.esercizi.index', $condominio)
                    ->with($this->flashError(
                        "Operazione negata: l'esercizio contiene {$quante}{$comprese}. "
                        .'Eliminarlo distruggerebbe il libro giornale di quel periodo, che va conservato.'
                    ));
            }

            // Coda 275: il vincolo del database porta via in cascata i saldi, i crediti residui e i legami
            // con le gestioni dell'esercizio, e azzera l'esercizio dei piani rate. Un solo rifiuto, che
            // dice quanti sono e dove si vedono.
            $datiCheTrattengono = $this->datiCheTrattengonoLEsercizio($esercizio);

            if ($datiCheTrattengono !== []) {
                return to_route('admin.gestionale.esercizi.index', $condominio)
                    ->with($this->flashError(
                        "Impossibile eliminare l'esercizio «{$esercizio->nome}»: l'eliminazione cancellerebbe dati che non sono "
                        ."scritture contabili, li staccherebbe dall'esercizio o il database la rifiuterebbe. "
                        .'Contiene: '.implode('; ', $datiCheTrattengono).'. '
                        ."L'esercizio si elimina solo quando questi dati non ci sono più; finché ci sono, si conserva."
                    ));
            }

            // Elimina solo esercizi chiusi, non ultimi e senza alcun movimento contabile.
            // Il riepilogo dell'apertura (decisione 1154) è un documento legato all'esercizio senza chiave: se ne va con lui, la riga nella stessa
            // transazione e il file dopo, quando l'eliminazione è sicura (un file tolto non torna indietro con la transazione).
            // Con le stampe della chiusura, conservate con l'esercizio approvato.
            $riepiloghi = RiepilogoDellApertura::tuttiDellEsercizio($condominio, $esercizio)->merge(StampeDellaChiusura::tuttiDellEsercizio($condominio, $esercizio));
            DB::transaction(function () use ($esercizio, $riepiloghi) {
                foreach ($riepiloghi as $riepilogo) {
                    $riepilogo->delete();
                }
                $esercizio->delete();
            });
            foreach ($riepiloghi as $riepilogo) {
                app(ArchivioDocumenti::class)->elimina($riepilogo->path);
            }

            return to_route('admin.gestionale.esercizi.index', $condominio)
                ->with($this->flashSuccess(__('gestionale.success_delete_esercizio')));

        } catch (\Throwable $e) {

            Log::error('Error deleting esercizio', [
                'esercizio_id'   => $esercizio->id,
                'condominio_id'  => $condominio->id,
                'message'        => $e->getMessage(),
            ]);

            return to_route('admin.gestionale.esercizi.index', $condominio)
                ->with($this->flashError(__('gestionale.error_delete_esercizio')));
        }
    }

    /**
     * Che cosa, dentro l'esercizio, l'eliminazione cancellerebbe, staccherebbe dall'esercizio o il database
     * rifiuterebbe (Coda 275), una frase per ogni genere di dato che c'è; vuoto se non c'è niente.
     *
     * Si conta con le tabelle e non con i modelli: interessa ciò che il vincolo del database vede, non
     * ciò che un modello mostra. Le righe del solo legame `esercizio_gestione` non trattengono (un
     * esercizio importato ha sempre la gestione agganciata a ogni esercizio); trattiene la gestione che
     * resterebbe senza nessun esercizio, perché le sue pagine si aprono dall'esercizio.
     *
     * @return list<string>
     */
    private function datiCheTrattengonoLEsercizio(Esercizio $esercizio): array
    {
        $frasi = [];
        $nomi = fn (iterable $elenco): string => collect($elenco)->map(fn ($nome) => "«{$nome}»")->implode(', ');

        $saldiCondomini = DB::table('saldi')->where('esercizio_id', $esercizio->id)->whereNull('fornitore_id')->count();
        if ($saldiCondomini > 0) {
            $frasi[] = ($saldiCondomini === 1 ? '1 saldo iniziale di un condòmino' : "{$saldiCondomini} saldi iniziali dei condòmini")
                // La sezione «Saldi Iniziali» mostra i saldi dell'esercizio aperto e, scelto con il suo pulsante, di un terminato (`SaldoInizialeController::index`,
                // decisione 1105): la frase dice dove si vedono, e non manda a cercare i saldi di un esercizio che lì non compare (Coda 1097).
                // Senza un esercizio aperto la sezione non si apre (`SaldoInizialeController::index`), e la frase lo dice.
                .match (true) {
                    self::esercizioApertoPiuRecente((int) $esercizio->condominio_id) === null => ' (la sezione «Saldi iniziali» si apre quando c\'è un esercizio aperto)',
                    $esercizio->terminato() => ' (nella sezione «Saldi iniziali» ' . ($saldiCondomini === 1 ? 'si vede' : 'si vedono') . ' scegliendo «' . $esercizio->nome . ', terminato»)',
                    default => ' (la sezione «Saldi iniziali» mostra quelli dell\'esercizio in corso e, a scelta, di un terminato)',
                };
        }

        $debitiFornitori = DB::table('saldi')->where('esercizio_id', $esercizio->id)->whereNotNull('fornitore_id')->count();
        if ($debitiFornitori > 0) {
            $frasi[] = ($debitiFornitori === 1 ? '1 debito iniziale verso un fornitore' : "{$debitiFornitori} debiti iniziali verso fornitori")
                .' (nella situazione debitoria del fornitore, non nella sezione «Saldi iniziali»)';
        }

        // Decisione 1139: l'origine dichiarata dei saldi di un altro esercizio (`saldi.esercizio_origine_id`). La chiave la metterebbe a null, e il saldo
        // non direbbe più da quale esercizio viene: un saldo dell'anno chiuso che cambia senza passare dalla guardia.
        $origine = DB::table('saldi')->join('esercizi as altro', 'altro.id', '=', 'saldi.esercizio_id')
            ->where('saldi.esercizio_origine_id', $esercizio->id)->where('saldi.esercizio_id', '!=', $esercizio->id)
            ->get(['altro.nome', 'altro.data_inizio']);
        if ($origine->isNotEmpty()) {
            $altri = $origine->sortBy('data_inizio')->pluck('nome')->unique()->values();
            $frasi[] = ($origine->count() === 1 ? '1 saldo' : "{$origine->count()} saldi")
                .($altri->count() === 1 ? ' di un altro esercizio' : ' di altri esercizi').' ('.$nomi($altri).') che '
                .($origine->count() === 1 ? 'viene' : 'vengono').' da questo esercizio';
        }

        $creditiResidui = DB::table('crediti_residui')->where('esercizio_id', $esercizio->id)->count();
        if ($creditiResidui > 0) {
            $frasi[] = $creditiResidui === 1 ? '1 credito residuo' : "{$creditiResidui} crediti residui";
        }

        $piani = DB::table('piani_rate')->where('esercizio_id', $esercizio->id)->orderBy('nome')->pluck('nome');
        if ($piani->isNotEmpty()) {
            $frasi[] = ($piani->count() === 1 ? '1 piano rate' : "{$piani->count()} piani rate").' ('.$nomi($piani).')';
        }

        $gestioniSoloSue = DB::table('esercizio_gestione as questo')
            ->join('gestioni', 'gestioni.id', '=', 'questo.gestione_id')
            ->where('questo.esercizio_id', $esercizio->id)
            ->whereNotExists(fn ($altro) => $altro->select(DB::raw(1))
                ->from('esercizio_gestione as altro')
                ->whereColumn('altro.gestione_id', 'questo.gestione_id')
                ->where('altro.esercizio_id', '!=', $esercizio->id))
            ->orderBy('gestioni.nome')
            ->pluck('gestioni.nome');
        if ($gestioniSoloSue->isNotEmpty()) {
            $frasi[] = ($gestioniSoloSue->count() === 1 ? '1 gestione che resterebbe senza esercizio' : "{$gestioniSoloSue->count()} gestioni che resterebbero senza esercizio")
                .' ('.$nomi($gestioniSoloSue).')';
        }

        // Il già versato con un esercizio suo: la chiave azzera l'esercizio (`nullOnDelete`) e la riga passerebbe a valere in tutti
        // i piani della voce, cioè la cifra che i piani degli altri esercizi tolgono cambierebbe senza che nessuno l'abbia deciso.
        $giaVersato = DB::table('contributi_versati')->where('esercizio_id', $esercizio->id)->count();
        if ($giaVersato > 0) {
            $frasi[] = ($giaVersato === 1 ? '1 importo già versato per questo esercizio' : "{$giaVersato} importi già versati per questo esercizio")
                .' (pagina «Già versato»)';
        }

        // La fotografia del preventivo (decisione 1122): con l'esercizio se ne andrebbe il suo preventivo, e le sue pagine leggerebbero quello di dopo.
        // Un anno nato con la copia del preventivo (importazione; «Nuovo esercizio» fino alla decisione 1216) non è trattenuto dalla sua fotografia: sono importi che il programma già
        // leggeva, e se l'anno ha registrazioni lo tengono quelle. Conta la fotografia del clic dell'apertura.
        $fotografate = \App\Services\Gestionale\ImportoDellaVoce::eUnaCopiaDellaNascita($esercizio) ? 0
            : DB::table(\App\Services\Gestionale\ImportoDellaVoce::TABELLA)->where('esercizio_id', $esercizio->id)->where('importo', '!=', 0)->count();
        if ($fotografate > 0) {
            $frasi[] = 'il preventivo fermato all\'apertura dell\'esercizio successivo (' . ($fotografate === 1 ? '1 voce' : "{$fotografate} voci") . ')';
        }

        $fatture = DB::table('fatture_passive')->where('esercizio_id', $esercizio->id)->count();
        if ($fatture > 0) {
            $frasi[] = $fatture === 1 ? '1 fattura passiva' : "{$fatture} fatture passive";
        }

        $deleghe = DB::table('deleghe_f24')->where('esercizio_id', $esercizio->id)->count();
        if ($deleghe > 0) {
            $frasi[] = $deleghe === 1 ? '1 delega F24' : "{$deleghe} deleghe F24";
        }

        // Il rendiconto conservato per l'assemblea: la chiave non cancella in cascata, e il PDF che i condòmini hanno ricevuto non si butta via con
        // l'esercizio. La frase dice ogni versione: una fermata e mai approvata si elimina dalla Sintesi, un'approvata resta.
        $frasi = [...$frasi, ...\App\Services\Gestionale\VersioniDelRendiconto::perIlRifiuto(
            \App\Models\Gestionale\RendicontoVersione::where('esercizio_id', $esercizio->id), false)];
        // Il punto del rendiconto o del preventivo di un'assemblea e il preventivo fermato (R15 del progetto della tappa 2).
        $frasi = [...$frasi, ...\App\Services\Assemblee\GuardieDiCancellazione::perLEsercizio((int) $esercizio->id)];
        // La nota sintetica scritta se ne andrebbe con l'esercizio; una bozza salvata senza niente dentro no.
        $nota = \App\Models\Gestionale\NotaSintetica::where('esercizio_id', $esercizio->id)->first();
        if ($nota !== null && ! \App\Services\Gestionale\NotaSinteticaDelRendiconto::bozzaVuota(\App\Services\Gestionale\NotaSinteticaDelRendiconto::normalizza((array) $nota->contenuto))) {
            $frasi[] = 'la nota sintetica del rendiconto, scritta';
        }

        return $frasi;
    }
}

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\Immobili\Anagrafiche;

use App\Services\RegistroModifiche\RegistroModifiche;
use App\Helpers\DateHelper;
use App\Models\Gestionale\Subentro;
use App\Helpers\MoneyHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Gestionale\Immobile\Anagrafica\CreateImmobileAnagraficaRequest;
use App\Http\Requests\Gestionale\Immobile\Anagrafica\UpdateImmobileAnagraficaRequest;
use App\Http\Resources\Anagrafica\AnagraficaConIndirizzoResource;
use App\Http\Resources\Anagrafica\AnagraficaNomeResource;
use App\Http\Resources\Gestionale\Immobili\ImmobileResource;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Immobile;
use App\Models\Saldo;
use App\Models\TitolaritaImmobile;
use App\Services\Gestionale\PianiCheCambiano;
use App\Services\Riparto\RisolutoreTitolari;
use App\Services\Subentro\GuardieTitolarita;
use App\Services\Subentro\StoricoTitolarita;
use App\Services\Subentro\TitolaritaNellAnnoChiuso;
use App\Traits\HandleFlashMessages;
use App\Traits\HasEsercizio;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Controller for managing the association of "Anagrafica" records
 * with an "Immobile" in the Gestionale module.
 *
 * Responsibilities:
 * - List all anagrafiche linked to an immobile
 * - Create new associations
 * - Update pivot data (tipologia, quota, dates, note)
 * - Prevent duplicates
 * - Enforce business rules (e.g., quotas per tipologia)
 * - Remove associations
 *
 * @package App\Http\Controllers\Gestionale\Immobili\Anagrafiche
 */
class ImmobileAnagraficaController extends Controller
{
    use HandleFlashMessages, HasEsercizio;
    
    /**
     * Display a listing of the resource.
     *
     * @param Condominio $condominio
     * @param Immobile $immobile
     * @return Response
     */
    public function index(Condominio $condominio, Immobile $immobile): Response
    {
        // Get the current active and open esercizio this is important to navigate gestioni menu
        $esercizio = $this->getEsercizioCorrente($condominio);
    
        // Senza un esercizio aperto (tutti chiusi) nessun saldo: la pagina si apre lo stesso.
        $immobile->loadMissing(['anagrafiche.saldi' => function($query) use ($immobile, $esercizio) {
            $query->where('immobile_id', $immobile->id)
                ->where('esercizio_id', $esercizio?->id)
                ->with('esercizio');
        }]);

        // ⚠️ **Chi ha già quote emesse su questa unità.**
        //
        // «Dissocia» faceva un `detach()` dietro una conferma generica — «questa azione non è
        // reversibile» — che non diceva la cosa che conta: se quel soggetto ha già rate emesse,
        // le sue quote restano in `rate_quote` mentre lui sparisce dalla pivot, e i documenti
        // cominciano a raccontare due storie diverse.
        //
        // Non è un caso di laboratorio: **è il rimedio che gli amministratori usano oggi per il
        // subentro**, perché il motore non legge le date di competenza. Genero le rate, stacco il
        // vecchio proprietario, ristampo. È lo stesso scenario che ha prodotto il difetto A6
        // chiuso in questa beta, e finché il subentro vero non esiste (blocco B2, 1.11) la strada
        // resta praticata: tanto vale dire all'amministratore cosa comporta, invece di lasciarlo
        // scoprire dal riparto.
        //
        // Si guarda `rate_quote` e non i saldi: è lì che vive la quota emessa, ed è la tabella
        // che il documento di riparto legge.
        $anagraficheConQuoteEmesse = DB::table('rate_quote')
            ->where('immobile_id', $immobile->id)
            ->whereNotNull('anagrafica_id')
            ->distinct()
            ->pluck('anagrafica_id')
            ->all();

        // **La tabella mostra solo i titolari attuali** (§6.5 di `pertinenze_vendita_locazione.md`,
        // livello 1): un periodo chiuso nella stessa tabella degli attivi, con un suffisso «(ex)», è
        // il modo più veloce per intestare una rata a chi ha venduto. Lo storico — tutte le righe,
        // come frasi — va nel pannello «Chi ha avuto questa unità» (`StoricoTitolarita`).
        $oggi = DateHelper::oggiUtenteImmutable();
        $storico = app(StoricoTitolarita::class)->perImmobile($immobile);
        // Ordine fisso (§6.6): prima chi risponde verso il condominio — proprietario, nudo proprietario,
        // usufruttuario — poi gli occupanti; a parità, per nome.
        $ordine = ['proprietario' => 0, 'nuda_proprietario' => 1, 'usufruttuario' => 2, 'inquilino' => 3];
        $immobile->setRelation('anagrafiche', $immobile->anagrafiche
            ->filter(fn ($a) => $a->pivot->inCorsoIl($oggi))
            ->sortBy([
                fn ($a, $b) => ($ordine[$a->pivot->tipologia] ?? 9) <=> ($ordine[$b->pivot->tipologia] ?? 9),
                fn ($a, $b) => strcmp((string) $a->nome, (string) $b->nome),
            ])
            ->values());
        // Decisione 24: quali righe fanno parte di un passaggio registrato (il ruolo non si cambia) — una query. Con le
        // righe del registro, come `faParteDiUnPassaggio()` (rilievo B7 della beta.38).
        $passaggi = Subentro::where('immobile_id', $immobile->id)->get(['riga_uscente_id', 'riga_entrante_id', 'tipologia', 'decorrenza', 'tipo_passaggio', 'registro']);
        $agganciate = $passaggi->flatMap(fn ($s) => [$s->riga_uscente_id, $s->riga_entrante_id, ...$s->righeDelRegistro()])->filter()->map(fn ($id) => (int) $id)->flip()->all();
        $triple = $passaggi->where('tipo_passaggio', 'usufrutto')->map(fn ($s) => $s->tipologia . '|' . $s->decorrenza->toDateString())->flip()->all();
        $immobile->anagrafiche->each(fn ($a) => $a->pivot->setAttribute('agganciata_a_passaggio',
            isset($agganciate[(int) $a->pivot->id]) || ($a->pivot->data_inizio !== null && isset($triple[$a->pivot->tipologia . '|' . $a->pivot->data_inizio->toDateString()]))));

        // Chi conta dalla sua data al posto di chi è uscito senza un passaggio, quando le righe entrate dopo valgono più della sua quota: forse è un
        // comproprietario da prima con la data sbagliata (`RisolutoreTitolari::entratiAlPostoDiChiEUscito`).
        $righeUnita = DB::table('anagrafica_immobile')->where('immobile_id', $immobile->id)->get();
        $nomi = Anagrafica::whereIn('id', $righeUnita->pluck('anagrafica_id'))->pluck('nome', 'id');
        $avvisiBuco = collect(app(RisolutoreTitolari::class)->entratiAlPostoDiChiEUscito($righeUnita))
            ->map(fn ($a) => ['nome' => (string) ($nomi[$a['riga']->anagrafica_id] ?? ''), 'dal' => substr((string) $a['riga']->data_inizio, 0, 10),
                'al_posto_di' => (string) ($nomi[$a['uscita']->anagrafica_id] ?? '')])
            ->values()->all();

        return Inertia::render('gestionale/immobili/anagrafiche/AnagraficheList', [
            'condominio' => $condominio,
            'avvisi_buco' => $avvisiBuco,
            'esercizio'  => $esercizio,
            'immobile'   => new ImmobileResource($immobile),
            'anagraficheConQuoteEmesse' => $anagraficheConQuoteEmesse,
            'storico' => $storico,
            'oggi' => $oggi->toDateString(),
            // Dopo un salvataggio sulla titolarità: i piani che chiederebbero cifre diverse, con la strada di ognuno (`PianiCheCambiano`). Una volta sola.
            'piani_che_cambiano' => session('piani_che_cambiano'),
            // B3a: il prospetto degli oneri accessori si offre solo se l'unità ha o ha avuto un inquilino, con la scelta
            // dell'esercizio (la pagina conosce solo quello corrente).
            'prospettoOneri' => DB::table('anagrafica_immobile')->where('immobile_id', $immobile->id)->where('tipologia', 'inquilino')->exists()
                ? [
                    'url' => route('admin.gestionale.immobili.prospetto-oneri', [$condominio, $immobile]),
                    // `con_spesa`: senza spese registrate il menu mette per primo il preventivo.
                    'esercizi' => $condominio->esercizi()->orderByDesc('data_inizio')->get()
                        ->map(fn ($e) => ['id' => (int) $e->id, 'nome' => $e->nome, 'con_spesa' => app(\App\Services\Gestionale\SpesaPerVoceService::class)->perEsercizio($e) !== []])->values(),
                    'corrente' => $esercizio?->id,
                ]
                : null,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @param Condominio $condominio
     * @param Immobile $immobile
     * @return Response
     */
    public function create(Condominio $condominio, Immobile $immobile): Response
    {
        $esercizio = $this->getEsercizioCorrente($condominio);

        // Le anagrafiche con una titolarità **in corso oggi** su questo immobile: sono già qui, e si escludono
        // dalla lista. Chi ha solo periodi chiusi torna selezionabile (S8-bis, L3-2): la stessa persona può avere
        // due periodi sulla stessa unità (inv. 12) — chi vende e ricompra, chi vende la nuda proprietà e resta
        // usufruttuario — e senza questo la strada «chiudi e riapri con un altro ruolo» non si poteva percorrere.
        $oggi = DateHelper::oggiUtenteImmutable();
        $idsGiaAssociati = $immobile->anagrafiche()->get()->filter(fn ($a) => $a->pivot->inCorsoIl($oggi))->pluck('id')->unique()->values();

        // Filtra le anagrafiche:
        // 1. Devono appartenere al Condominio (contesto)
        // 2. NON devono essere già nell'Immobile (evita doppi inserimenti)
        $anagraficheDisponibili = $condominio->anagrafiche()
            ->whereNotIn('anagrafiche.id', $idsGiaAssociati)
            ->orderBy('nome') // Opzionale: per averle in ordine alfabetico
            ->get(['anagrafiche.id', 'anagrafiche.nome', 'anagrafiche.indirizzo']);

        return Inertia::render('gestionale/immobili/anagrafiche/AnagraficheNew', [
            'condominio'  => $condominio,
            'esercizio'   => $esercizio,
            'immobile'    => $immobile,
            // Passiamo solo quelle filtrate, con il nome e l'indirizzo che la tendina mostra (Coda 408).
            'anagrafiche' => AnagraficaConIndirizzoResource::collection($anagraficheDisponibili)
        ]);
    }

    /**
     * Store a newly created association in storage.
     *
     * @param CreateImmobileAnagraficaRequest $request
     * @param Condominio $condominio
     * @param Immobile $immobile
     * @return RedirectResponse
     */
    public function store(CreateImmobileAnagraficaRequest $request, Condominio $condominio, Immobile $immobile): RedirectResponse
    {
        $data = $request->validated();
        $nextRoute = Arr::pull($data, 'next_route');

        // «Nuovo immobile» chiede «Modifica condomini» (`ImmobileController::create`), l'associazione no: chi non ce l'ha
        // torna all'elenco, come con il pulsante principale, invece di finire in un 403 dopo il salvataggio.
        if ($nextRoute === 'nuovo_immobile' && ! Gate::allows('update', $condominio)) {
            $nextRoute = null;
        }

        // Decisione 1113 (2): in un esercizio approvato o bloccato la titolarità non cambia: una riga nuova con giorni lì si rifiuta, con la strada.
        TitolaritaNellAnnoChiuso::controlla((int) $condominio->id, 'data_inizio', $data['data_inizio'] ?? DateHelper::oggiUtente(), $data['data_fine'] ?? null);

        try {
            DB::beginTransaction();
            $this->ripassaLeGuardie($immobile, $data, null);

            // Assegnare un'unità a una persona la rende **condòmina di questo stabile**, e il
            // pivot `anagrafica_condominio` è dove quel fatto vive: lo leggono le altre parti
            // del gestionale per sapere chi appartiene al condominio.
            //
            // Fino alla beta.48 questa riga non c'era, e `anagrafica_id` è validato **senza**
            // filtro sul condominio (`CreateImmobileAnagraficaRequest:38`): si poteva quindi
            // assegnare un'unità a chiunque, ottenendo un proprietario che il gestionale non
            // considerava del condominio. Sull'incasso questo si traduceva in un pagante
            // rifiutato — vedi la coda ⑫ in roadmap, e `PaganteDelCondominioTest`.
            //
            // `syncWithoutDetaching`: chi possiede unità in più stabili non deve perderli, e
            // un secondo collegamento non deve produrre una riga doppia.
            $persona = Anagrafica::find($data['anagrafica_id']);
            if ($persona !== null) {
                RegistroModifiche::legame($persona, 'condomini', 'Condomini', fn () => $persona->condomini()->syncWithoutDetaching([$condominio->id]));
            }

            // ⚠️ `tipologie_spese` non viene più scritta (beta.50). Era presa da `validated()`
            // ma **nessuna FormRequest la valida**, quindi arrivava sempre `null`: verificato,
            // 0 righe valorizzate su 60. Nessun calcolo la legge. La colonna resta finché non
            // cade con le altre migrazioni della 1.11; la `Resource` continua a esporla — oggi
            // restituisce `null` come sempre, e toglierla cambierebbe ciò che il frontend riceve.
            $immobile->anagrafiche()->attach($data['anagrafica_id'], [
                'tipologia'       => $data['tipologia'],
                'quota'           => $data['quota'],
                'data_inizio'     => $data['data_inizio'],
                'data_fine'       => $data['data_fine'] ?? null,
                'attivo'          => true,
                'note'            => $data['note'] ?? null,
            ]);

            DB::commit();

            $risposta = (match ($nextRoute) {
                'associa_anagrafica' => to_route('admin.gestionale.immobili.anagrafiche.create', ['condominio' => $condominio->id, 'immobile' => $immobile->id]),
                'nuovo_immobile'     => to_route('admin.gestionale.immobili.create', ['condominio' => $condominio->id]),
                default              => to_route('admin.gestionale.immobili.anagrafiche.index', ['condominio' => $condominio->id, 'immobile' => $immobile->id]),
            })->with($this->flashSuccess(__('gestionale.success_attach_anagrafica')));

            // L'elenco dei piani che cambiano si mostra nella pagina delle anagrafiche dell'unità: solo se si torna lì.
            return in_array($nextRoute, ['associa_anagrafica', 'nuovo_immobile'], true)
                ? $risposta
                : $this->conIPianiCheCambiano($risposta, $immobile, (int) $data['anagrafica_id'], (string) $data['tipologia'], $data['data_inizio'] ?? null, $data['data_fine'] ?? null, null, (float) $data['quota']);

        } catch (ValidationException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Throwable $e) {
            DB::rollBack();

            Log::error('Error attaching anagrafica to immobile', [
                'immobile_id'   => $immobile->id,
                'anagrafica_id' => $data['anagrafica_id'],
                'message'       => $e->getMessage(),
                'trace'         => $e->getTraceAsString(),
            ]);

            return to_route('admin.gestionale.immobili.anagrafiche.index', [
                'condominio' => $condominio->id,
                'immobile'   => $immobile->id,
            ])->with($this->flashError(__('gestionale.error_attach_anagrafica')));
        }
    }

    /**
     * Show the form for editing the specified association.
     *
     * @param Condominio $condominio
     * @param Immobile $immobile
     * @param Anagrafica $anagrafica
     * @return Response
     */
    public function edit(Condominio $condominio, Immobile $immobile, TitolaritaImmobile $titolarita): Response
    {
        // Lavora **per periodo** dalla 1.11.0-beta.31: la rotta riceve l'`id` della riga (`{titolarita}`),
        // e la stessa persona con due periodi sulla stessa unità apre quello indicato, non il primo che
        // la query restituisce. Fino alla beta.30 riceveva la persona e faceva `where('anagrafica_id')`.
        $this->appartieneAllUnita($titolarita, $immobile);
        $anagraficaPivot = $immobile->anagrafiche()->wherePivot('id', $titolarita->id)->first();
        $esercizio = $this->getEsercizioCorrente($condominio);

        return Inertia::render('gestionale/immobili/anagrafiche/AnagraficheEdit', [
            'condominio'    => $condominio,
            'esercizio'     => $esercizio,
            'immobile'      => new ImmobileResource($immobile),
            // La tendina (bloccata: la persona non si cambia da qui) mostra il nome, e il modulo legge della riga l'id della
            // persona e il legame con l'unità (Coda 408): il resto della persona sta nella sua scheda.
            'anagrafiche'   => AnagraficaNomeResource::collection(Anagrafica::get(['id', 'nome'])),
            'anagrafica'    => [
                'id'    => $anagraficaPivot->id,
                'nome'  => $anagraficaPivot->nome,
                'pivot' => $anagraficaPivot->pivot->toArray(),
            ],
            // Decisione 24: la riga fa parte di un passaggio registrato → il ruolo non si cambia da qui.
            'agganciata_a_passaggio' => $titolarita->faParteDiUnPassaggio(),
        ]);
    }

    /**
     * Update the specified association in storage.
     *
     * @param UpdateImmobileAnagraficaRequest $request
     * @param Condominio $condominio
     * @param Immobile $immobile
     * @param Anagrafica $anagrafica (L'anagrafica attualmente associata prima della modifica)
     * @return RedirectResponse
     */
    public function update(UpdateImmobileAnagraficaRequest $request, Condominio $condominio, Immobile $immobile, TitolaritaImmobile $titolarita): RedirectResponse
    {
        $this->appartieneAllUnita($titolarita, $immobile);
        $data = $request->validated();

        $nuovoAnagraficaId = (int) $data['anagrafica_id'];
        $vecchioAnagraficaId = (int) $titolarita->anagrafica_id;
        $anagraficaCambiata = $nuovoAnagraficaId !== $vecchioAnagraficaId;
        $quotaPrima = $titolarita->quota;

        // Decisione 13: cambiare la persona su una riga con storia è un passaggio travestito da
        // correzione, e il vecchio `detach()` + `attach()` cancellava il periodo. Correggere quota,
        // date o note sulla **stessa** persona resta «Modifica associazione»: passa.
        if ($anagraficaCambiata && $titolarita->haStoria()) {
            throw ValidationException::withMessages([
                'anagrafica_id' => 'Questa riga ha una storia — un periodo chiuso o un passaggio registrato — e la persona non si sostituisce: se il titolare è cambiato, usa «Registra passaggio». Qui puoi correggere ruolo, quota, date e note.',
            ]);
        }

        // Decisione 24 (S8-11): il ruolo di una riga agganciata a un passaggio registrato (`subentri`, come uscente o
        // entrante, o nel suo registro: rilievo B7 della beta.38) è la chiave con cui il motore ritrova chi c'era
        // prima (D7: il predecessore è sulla stessa tipologia) e con cui il passaggio dice cosa è passato: cambiarlo
        // scollegherebbe il passaggio in silenzio.
        $ruoloCambiato = (string) $data['tipologia'] !== (string) $titolarita->tipologia;
        if ($ruoloCambiato && $titolarita->faParteDiUnPassaggio()) {
            throw ValidationException::withMessages([
                'tipologia' => 'Questa riga fa parte di un passaggio registrato e il suo ruolo non si cambia da qui: è la chiave con cui il programma lega il passaggio a chi c\'era prima e dopo. Se il passaggio è sbagliato, annullalo dallo storico dell\'unità («Chi ha avuto questa unità» → «Annulla il passaggio…»): si può se è l\'ultimo e le sue rate sono intatte, e rimette come prima anche le rate passate a chi era entrato e il conguaglio. Un passaggio registrato da una versione più vecchia non si annulla: chiudi questa riga con una data di fine e registra da «Associa soggetto» la titolarità giusta.',
            ]);
        }

        // Decisione 1113 (2): la correzione non cambia chi era titolare in un esercizio approvato o bloccato. Con la persona cambiata (una riga senza
        // storia) cambiano tutti i giorni della riga, prima e dopo; con le date, solo quelli fra la data di prima e la nuova.
        if ($anagraficaCambiata) {
            TitolaritaNellAnnoChiuso::controlla((int) $condominio->id, 'anagrafica_id', $titolarita->data_inizio?->toDateString() ?? DateHelper::oggiUtente(), $titolarita->data_fine?->toDateString());
            TitolaritaNellAnnoChiuso::controlla((int) $condominio->id, 'anagrafica_id', $data['data_inizio'] ?? DateHelper::oggiUtente(), $data['data_fine'] ?? null);
        } else {
            TitolaritaNellAnnoChiuso::controllaLaCorrezione((int) $condominio->id, $titolarita->data_inizio?->toDateString(), $titolarita->data_fine?->toDateString(),
                $data['data_inizio'] ?? null, $data['data_fine'] ?? null);
            // Decisione 1137: la quota e la tipologia cambiano i conti quanto le date (Rossi dal 100 % al 50 % cambia il consuntivo per persona del 2026).
            // Cambiano tutti i giorni della riga, prima e dopo la correzione: se uno sta in un esercizio approvato o bloccato, si rifiuta sotto il campo.
            $quotaCambiata = round((float) $data['quota'], 4) !== round((float) $titolarita->quota, 4);
            if ($quotaCambiata || $ruoloCambiato) {
                $campo = $quotaCambiata ? 'quota' : 'tipologia';
                TitolaritaNellAnnoChiuso::controlla((int) $condominio->id, $campo, $titolarita->data_inizio?->toDateString() ?? DateHelper::oggiUtente(), $titolarita->data_fine?->toDateString());
                TitolaritaNellAnnoChiuso::controlla((int) $condominio->id, $campo, $data['data_inizio'] ?? DateHelper::oggiUtente(), $data['data_fine'] ?? null);
            }
        }

        try {
            DB::beginTransaction();
            $this->ripassaLeGuardie($immobile, $data, (int) $titolarita->id);

            // Per **riga** (`wherePivot('id')`), non per persona: con due periodi della stessa persona
            // sulla stessa unità si tocca solo quello aperto dall'interfaccia (decisione 13).
            if ($anagraficaCambiata) {
                // Persona diversa su una riga **senza** storia: la riga era un errore di battitura, e si
                // riscrive. Non è un subentro — quello passa da «Registra passaggio» e conserva il periodo.
                $immobile->anagrafiche()->wherePivot('id', $titolarita->id)->detach($vecchioAnagraficaId);

                $immobile->anagrafiche()->attach($nuovoAnagraficaId, [
                    'tipologia'       => $data['tipologia'],
                    'quota'           => $data['quota'],
                    'data_inizio'     => $data['data_inizio'],
                    'data_fine'       => $data['data_fine'] ?? null,
                    'note'            => $data['note'] ?? null,
                    'attivo'          => true,
                ]);
            } else {
                $immobile->anagrafiche()->wherePivot('id', $titolarita->id)->updateExistingPivot($vecchioAnagraficaId, [
                    'tipologia'       => $data['tipologia'],
                    'quota'           => $data['quota'],
                    'data_inizio'     => $data['data_inizio'],
                    'data_fine'       => $data['data_fine'] ?? null,
                    'note'            => $data['note'] ?? null,
                ]);
            }

            DB::commit();

            return $this->conIPianiCheCambiano(to_route('admin.gestionale.immobili.anagrafiche.index', [
                'condominio' => $condominio->id,
                'immobile'   => $immobile->id,
            ])->with($this->flashSuccess(__('gestionale.success_update_anagrafica'))), $immobile, $nuovoAnagraficaId, (string) $data['tipologia'], $data['data_inizio'] ?? null,
                $data['data_fine'] ?? null, $anagraficaCambiata ? null : (float) $quotaPrima, (float) $data['quota']);

        } catch (ValidationException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Throwable $e) {
            DB::rollBack();

            Log::error('Error updating anagrafica for immobile', [
                'immobile_id'       => $immobile->id,
                'titolarita_id'     => $titolarita->id,
                'old_anagrafica_id' => $titolarita->anagrafica_id,
                'new_anagrafica_id' => $data['anagrafica_id'] ?? null,
                'message'           => $e->getMessage(),
                'trace'             => $e->getTraceAsString(),
            ]);

            return to_route('admin.gestionale.immobili.anagrafiche.index', [
                'condominio' => $condominio->id,
                'immobile'   => $immobile->id,
            ])->with($this->flashError(__('gestionale.error_update_anagrafica')));
        }
    }

    /**
     * Remove the specified association from storage.
     *
     * @param Condominio $condominio
     * @param Immobile $immobile
     * @param Anagrafica $anagrafica
     * @return RedirectResponse
     */
    public function destroy(Condominio $condominio, Immobile $immobile, TitolaritaImmobile $titolarita): RedirectResponse
    {
        $this->appartieneAllUnita($titolarita, $immobile);

        // Decisione 13: una riga con storia si chiude, non si cancella. `ValidationException` e non
        // `abort(422)`: dal browser Inertia la porta nel dialogo come errore di campo, dai test JSON
        // è un 422 con il messaggio.
        if ($titolarita->haStoria()) {
            throw ValidationException::withMessages([
                'titolarita' => 'Questa riga ha una storia — un periodo chiuso o un passaggio registrato — e non si cancella: il riparto e l\'estratto conto l\'hanno già raccontata. Per un cambio di titolare usa «Registra passaggio»; «Dissocia» resta per le associazioni scritte per sbaglio.',
            ]);
        }

        // Decisione 1113 (2): togliere la riga toglie il titolare dai suoi giorni; se uno sta in un esercizio approvato o bloccato, no.
        TitolaritaNellAnnoChiuso::controlla((int) $condominio->id, 'titolarita', $titolarita->data_inizio?->toDateString() ?? DateHelper::oggiUtente(), $titolarita->data_fine?->toDateString());

        try {
            // Per riga, non per persona: `detach($anagraficaId)` da solo cancellerebbe tutti i periodi
            // di questa persona sull'unità.
            $immobile->anagrafiche()->wherePivot('id', $titolarita->id)->detach($titolarita->anagrafica_id);

            return $this->conIPianiCheCambiano(to_route('admin.gestionale.immobili.anagrafiche.index', [
                'condominio' => $condominio->id,
                'immobile'   => $immobile->id,
            ])->with($this->flashSuccess(__('gestionale.success_detach_anagrafica'))), $immobile, (int) $titolarita->anagrafica_id, (string) $titolarita->tipologia,
                $titolarita->data_inizio?->toDateString(), $titolarita->data_fine?->toDateString(), (float) $titolarita->quota, null);

        } catch (\Throwable $e) {

            Log::error('Error detaching anagrafica from immobile', [
                'immobile_id'   => $immobile->id,
                'titolarita_id' => $titolarita->id,
                'anagrafica_id' => $titolarita->anagrafica_id,
                'message'       => $e->getMessage(),
                'trace'         => $e->getTraceAsString(),
            ]);

            return to_route('admin.gestionale.immobili.anagrafiche.index', [
                'condominio' => $condominio->id,
                'immobile'   => $immobile->id,
            ])->with($this->flashError(__('gestionale.error_detach_anagrafica')));
        }
    }

    /**
     * Dopo un salvataggio sulla titolarità dell'unità, l'elenco dei piani che chiederebbero cifre diverse con la titolarità di oggi ({@see PianiCheCambiano}),
     * per la pagina delle anagrafiche dell'unità. Sola lettura, dopo il commit: se la lettura non riesce il salvataggio resta, e l'elenco non c'è.
     */
    private function conIPianiCheCambiano(RedirectResponse $risposta, Immobile $immobile, int $anagraficaId, string $tipologia, mixed $dal, mixed $al, ?float $quotaPrima, ?float $quotaDopo): RedirectResponse
    {
        try {
            $piani = app(PianiCheCambiano::class)->perUnita($immobile->fresh());
        } catch (\Throwable $e) {
            Log::warning('Piani che cambiano non letti', ['immobile_id' => $immobile->id, 'message' => $e->getMessage()]);

            return $risposta;
        }
        if ($piani === []) {
            return $risposta;
        }
        $giorno = fn (mixed $d) => $d === null ? null : \Illuminate\Support\Carbon::parse($d)->toDateString();

        return $risposta->with('piani_che_cambiano', [
            'riga' => [
                'unita' => (string) $immobile->etichetta,
                'persona' => (string) Anagrafica::whereKey($anagraficaId)->value('nome'),
                'tipologia' => $tipologia,
                'dal' => $giorno($dal),
                'al' => $giorno($al),
                'quota_prima' => $quotaPrima,
                'quota_dopo' => $quotaDopo,
            ],
            'piani' => $piani,
        ]);
    }

    /**
     * L'`id` della riga arriva dall'indirizzo, e l'indirizzo dice anche di quale unità si parla: se non
     * combaciano è un 404, non un aggiornamento su un'unità che non è quella a schermo. Lo fa già il
     * binding annidato del gruppo (`scopeBindings()` + `Immobile::relazioniDeiFigliNelleRotte()`); qui
     * si ripete perché un controller non deve fidarsi di come è montato.
     */
    private function appartieneAllUnita(TitolaritaImmobile $titolarita, Immobile $immobile): void
    {
        abort_unless((int) $titolarita->immobile_id === (int) $immobile->id, 404);
    }

    /**
     * Le guardie della FormRequest, ripassate dentro la transazione che scrive la riga, sulle righe rilette dopo aver
     * bloccato l'unità (giro di verifica della 1.11.0-beta.37, C-R4). La FormRequest legge senza lock: un passaggio, o il
     * suo annullamento che riapre la riga di chi era uscito, può committare fra la validazione e la scrittura, e la riga
     * nuova passerebbe su uno stato che nessuno ha controllato (la stessa persona due volte, o le quote oltre 100). La
     * riga di `immobili` è il punto in cui si mettono in fila `RegistraSubentroAction` e `AnnullaPassaggioAction`.
     *
     * @param array<string, mixed> $data
     */
    private function ripassaLeGuardie(Immobile $immobile, array $data, ?int $rigaInModifica): void
    {
        Immobile::bloccaPerScrivere([$immobile->id]);

        $nuova = [
            'anagrafica_id' => (int) $data['anagrafica_id'],
            'tipologia'     => (string) $data['tipologia'],
            'quota'         => (float) $data['quota'],
            'data_inizio'   => $data['data_inizio'] ?? DateHelper::oggiUtente(),
            'data_fine'     => $data['data_fine'] ?? null,
        ];
        // Come la FormRequest: in modifica la correzione non deve peggiorare la somma, anche se la lascia sopra 100 (Coda 599).
        $errori = GuardieTitolarita::errori($immobile->titolarita()->get(), $nuova, $rigaInModifica, nonPeggiorare: $rigaInModifica !== null);
        if ($errori !== []) {
            throw ValidationException::withMessages($errori);
        }
    }
}

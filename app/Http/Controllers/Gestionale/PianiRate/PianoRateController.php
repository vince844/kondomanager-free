<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\PianiRate;

use App\Services\RegistroModifiche\GestiDelRegistro;
use App\Services\RegistroModifiche\RegistroModifiche;
use Illuminate\Validation\Rule;
use App\Enums\NaturaGestione;
use App\Actions\PianoRate\GeneratePianoRateAction;
use App\Actions\PianoRate\RipartizionePregresso;
use App\Exceptions\Gestionale\DestinatariCambiatiException;
use App\Exceptions\Gestionale\ScopertiNonAccettatiException;
use App\Exceptions\Gestionale\SpesaNegativaNelPianoException;
use App\Enums\StatoPianoRate;
use App\Enums\VisibilityStatus;
use App\Events\Gestionale\PianoRateStatusUpdated;
use App\Helpers\MoneyHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Gestionale\PianoRate\CreatePianoRateRequest;
use App\Http\Requests\Gestionale\PianoRate\PianoRateIndexRequest;
use App\Http\Resources\Condominio\CondominioResource;
use App\Http\Resources\Gestionale\PianiRate\PianoRateResource;
use App\Models\Condominio;
use App\Models\Immobile;
use App\Models\Esercizio;
use App\Models\Evento;
use App\Models\Gestionale\BudgetMovement;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestione;
use App\Models\Saldo;
use App\Services\Gestionale\BudgetCoverageService;
use App\Services\Gestionale\BudgetMovementService;
use App\Services\Gestionale\SaldoEsercizioService;
use App\Services\PianoRateCreatorService;
use App\Services\PianoRateQuoteService;
use App\Traits\HandleFlashMessages;
use App\Traits\OrdinaElenco;
use App\Traits\PaginaElenco;
use App\Traits\HasCondomini;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use App\Services\Riparto\AvvisoSpeseNegative;
use App\Services\Riparto\RisolutoreTitolari;
use App\Services\Riparto\SpeseNegativeNelPiano;

class PianoRateController extends Controller
{
    use HandleFlashMessages, HasCondomini, OrdinaElenco, PaginaElenco;

    /** Il rifiuto di tornare in bozza con delle rate a giornale: lo stesso motivo dell'interruttore della pagina, con la strada. */
    public const RIFIUTO_BOZZA_CON_EMISSIONI = 'Il piano resta approvato: ci sono rate già emesse in contabilità. Annulla prima le emissioni, con la freccia circolare '
        . 'sull\'intestazione di ogni rata emessa, poi riportalo in bozza.';

    /**
     * Costruttore del controller.
     * Inietta i servizi necessari per l'estrazione delle quote, la creazione dei piani e la verifica dei saldi pregressi.
     *
     * @param PianoRateQuoteService $pianoRateQuoteService
     * @param PianoRateCreatorService $pianoRateCreatorService
     * @param SaldoEsercizioService $saldoService
     */
    public function __construct(
        private readonly PianoRateQuoteService $pianoRateQuoteService,
        private readonly PianoRateCreatorService $pianoRateCreatorService,
        private readonly SaldoEsercizioService $saldoService,
    ) {}

    /**
     * Mostra l'elenco dei Piani Rate associati a un condominio e a uno specifico esercizio.
     * Supporta la paginazione e la ricerca per nome del piano rate.
     *
     * @param PianoRateIndexRequest $request Dati della richiesta validati (es. filtri, per_page)
     * @param Condominio $condominio Il condominio corrente
     * @param Esercizio $esercizio L'esercizio contabile corrente
     * @return Response Renderizzazione del componente Vue per la lista
     */
    public function index(PianoRateIndexRequest $request, Condominio $condominio, Esercizio $esercizio): Response
    {
        $validated = $request->validated();

        // Le righe per pagina si risolvono qui, una volta: la scelta esplicita se c'è, altrimenti
        // quella che l'utente aveva già fatto su questo elenco, altrimenti le impostazioni generali.
        $validated['per_page'] = $this->righePerPagina($request);

        // I piani degli addebiti a singole persone stanno a parte, sotto l'elenco: non hanno capitoli, delibera né allineamento.
        $pianiRate = PianoRate::with(['gestione'])
            ->where('condominio_id', $condominio->id)
            ->delRiparto()
            // I piani di questo esercizio. La gestione ordinaria si aggancia a ogni esercizio: filtrare per la gestione portava qui i piani degli altri
            // anni. Un piano senza l'esercizio salvato sta nell'esercizio della sua competenza, e solo lì.
            ->where(fn ($q) => $q->where('esercizio_id', $esercizio->id)->orWhereIn('id', $this->pianiSenzaEsercizioIn($condominio, $esercizio)))
            ->when($validated['nome'] ?? false, fn ($q, $nome) => $q->where('nome', 'like', "%{$nome}%"))
            ->tap(fn ($q) => $this->ordina($q, $validated, PianoRateIndexRequest::colonneOrdinabili(), predefinita: 'nome'))
            ->paginate($validated['per_page']);
        // I piani, letti prima che `PianoRateResource::collection()` li sostituisca nel paginatore con le loro risorse.
        $righeDelPaginatore = $pianiRate->getCollection();
        $pianiAddebiti = PianoRate::with('gestione:id,nome')->withCount('rate')->withSum('rate', 'importo_totale')
            ->where('condominio_id', $condominio->id)->degliAddebiti()->where('esercizio_id', $esercizio->id)
            ->orderBy('gestione_id')->get()
            ->map(fn (PianoRate $p) => ['id' => (int) $p->id, 'nome' => (string) $p->nome, 'gestione' => (string) ($p->gestione?->nome ?? ''),
                'addebiti' => (int) $p->rate_count, 'totale' => (int) ($p->rate_sum_importo_totale ?? 0)])
            ->values()->all();

        $esercizi = $condominio->esercizi()
            ->orderBy('data_inizio', 'desc')
            ->get(['id', 'nome', 'stato']);

        return Inertia::render('gestionale/pianiRate/PianiRateList', [
            'condominio' => $condominio,
            'esercizio' => $esercizio,
            'esercizi' => $esercizi,
            'condomini' => CondominioResource::collection($this->getCondomini()),
            // R1 (scena 3 della bozza di «Scegli la delibera»): nella riga di un piano legato a una delibera di un altro giorno, la differenza.
            'pianiRate' => $this->conLaDifferenzaDellaDelibera(PianoRateResource::collection($pianiRate)->resolve(), $righeDelPaginatore),
            'pianiAddebiti' => $pianiAddebiti,
            'meta' => [
                'current_page' => $pianiRate->currentPage(),
                'last_page' => $pianiRate->lastPage(),
                'per_page' => $pianiRate->perPage(),
                'total' => $pianiRate->total()
            ],
            'filters' => $request->only(['nome']),
            'sort'      => $validated['sort'] ?? null,
            'direction' => $validated['direction'] ?? null,
        ]);
    }

    /**
     * I piani del condominio senza l'esercizio salvato la cui competenza è l'esercizio dato (`CompetenzaDelPiano::esercizioDelPiano`).
     *
     * @return list<int>
     */
    private function pianiSenzaEsercizioIn(Condominio $condominio, Esercizio $esercizio): array
    {
        $competenza = app(\App\Services\Riparto\CompetenzaDelPiano::class);

        return PianoRate::query()->with('gestione')->where('condominio_id', $condominio->id)->whereNull('esercizio_id')
            ->whereHas('gestione.esercizi', fn ($q) => $q->where('esercizio_id', $esercizio->id))->get()
            ->filter(fn (PianoRate $p) => $competenza->esercizioDelPiano($p)?->id === $esercizio->id)
            ->map(fn (PianoRate $p) => (int) $p->id)->values()->all();
    }

    public function anteprimaScadenze(Request $request, Condominio $condominio, Esercizio $esercizio): \Illuminate\Http\JsonResponse
    {
        abort_unless((int) $esercizio->condominio_id === (int) $condominio->id, 404);

        $dati = $request->validate([
            'gestione_id' => ['required', 'integer'],
            'numero_rate' => ['required', 'integer', 'min:1', 'max:366'],
            'giorno_scadenza' => ['nullable', 'integer', 'between:1,31'],
            'data_prima_scadenza' => ['nullable', 'date_format:Y-m-d'],
            'recurrence_enabled' => ['sometimes', 'boolean'],
            'recurrence_frequency' => ['required_if:recurrence_enabled,1', 'in:WEEKLY,MONTHLY,YEARLY'],
            'recurrence_interval' => ['nullable', 'integer', 'between:1,366'],
            'recurrence_by_day' => ['nullable', 'array', 'max:7'],
            'recurrence_by_day.*' => ['in:MO,TU,WE,TH,FR,SA,SU'],
            'recurrence_until' => ['nullable', 'date'],
            'tipo' => ['sometimes', 'in:ordinario,straordinario'],
            'capitoli_ids' => ['sometimes', 'array'],
            'capitoli_ids.*' => ['integer'],
            'capitoli_config' => ['sometimes', 'array'],
            'capitoli_config.*.id' => ['required', 'integer'],
            'capitoli_config.*.importo' => ['nullable', 'string'],
            'capitoli_config.*.note' => ['nullable', 'string'],
            'fatture_config' => ['sometimes', 'array'],
            'fatture_config.*.id' => ['required', 'integer', \Illuminate\Validation\Rule::exists('fatture_passive', 'id')->where('condominio_id', $condominio->id)],
            'fatture_config.*.importo' => ['required', 'string'],
            'ripianamento' => ['nullable', 'array'],
            'ripianamento.importo' => ['required_with:ripianamento', 'string'],
        ]);

        $gestione = Gestione::where('condominio_id', $condominio->id)
            ->whereHas('esercizi', fn ($query) => $query->whereKey($esercizio->id))
            ->findOrFail($dati['gestione_id']);
        $piano = new PianoRate([
            'gestione_id' => $gestione->id,
            'condominio_id' => $condominio->id,
            'tipo' => $dati['tipo'] ?? 'ordinario',
            'numero_rate' => $dati['numero_rate'],
            'giorno_scadenza' => $dati['giorno_scadenza'] ?? PianoRateCreatorService::GIORNO_SCADENZA_PREDEFINITO,
            'data_prima_scadenza' => $dati['data_prima_scadenza'] ?? null,
        ]);
        $piano->esercizio_id = $esercizio->id;
        $piano->created_at = now();
        $piano->setRelation('gestione', $gestione);
        $avanzata = $request->boolean('recurrence_enabled', isset($dati['recurrence_frequency']));
        $piano->setRelation('ricorrenza', $avanzata
            ? $this->pianoRateCreatorService->preparaRicorrenza($piano, $dati)
            : null);

        $date = app(\App\Actions\PianoRate\GenerateDateRateAction::class)->execute($piano, $gestione);

        return response()->json([
            'date' => array_map(fn ($data) => $data->toDateString(), $date),
            'preventivo_cents' => $this->preventivoInAnteprima($piano, $gestione, $esercizio, $dati),
        ]);
    }

    private function preventivoInAnteprima(PianoRate $piano, Gestione $gestione, Esercizio $esercizio, array $dati): int
    {
        if ($piano->tipo === 'straordinario') {
            $fatture = collect($this->fattureDaCollegare($dati))
                ->map(fn (array $pivot) => (object) ['pivot' => (object) $pivot]);
            $piano->setRelation('fattureStraordinarie', $fatture);

            return $this->preventivoDaDistribuire($piano) + MoneyHelper::toCents($dati['ripianamento']['importo'] ?? null);
        }

        if ($gestione->pianoConto === null) {
            return 0;
        }
        $ids = array_merge($dati['capitoli_ids'] ?? [], array_column($dati['capitoli_config'] ?? [], 'id'));
        if ($ids !== [] && $gestione->pianoConto->conti()->whereKey($ids)->count() !== count(array_unique($ids))) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'capitoli_config' => 'Scegli le voci del piano dei conti di questa gestione.',
            ]);
        }
        $voci = $this->vociDaCollegare($piano, $gestione, $esercizio, $dati);
        $capitoli = Conto::query()->whereKey(array_keys($voci))->get();
        foreach ($capitoli as $capitolo) {
            $capitolo->setRelation('pivot', $piano->capitoli()->newPivot($voci[$capitolo->id]));
        }
        $piano->setRelation('capitoli', $capitoli);

        return $this->preventivoDaDistribuire($piano);
    }

    /**
     * Mostra la pagina di creazione per un nuovo Piano Rate.
     * Recupera e prepara tutte le dipendenze necessarie (gestioni attive, saldi pregressi vuoti e anagrafiche) per alimentare il form frontend.
     *
     * @param Condominio $condominio Il condominio corrente
     * @param Esercizio $esercizio L'esercizio contabile corrente
     * @return Response Renderizzazione del componente Vue per il form di creazione
     */
    public function create(Request $request, Condominio $condominio, Esercizio $esercizio): Response
    {
        $condomini = $this->getCondomini();
        
        $esercizi = $condominio->esercizi()
            ->orderBy('data_inizio', 'desc')
            ->get(['id', 'nome', 'stato']);

        $gestioni = Gestione::whereHas('esercizi', fn($q) => $q->where('esercizio_id', $esercizio->id))
            ->with(['esercizi' => fn($q) => $q->where('esercizio_id', $esercizio->id)])
            ->get();

        // --- FIX CHIRURGICO: Ascoltiamo la richiesta di Inertia (Reload) ---
        if ($request->has('gestione_id') && $request->gestione_id != '') {

            // Se Inertia sta chiedendo i dati di una gestione specifica, la cerchiamo
            $gestioneSelezionata = Gestione::where('condominio_id', $condominio->id)->findOrFail($request->gestione_id);

            // E usiamo il service per farci dire se è bloccata o meno
            $saldoInfo = $this->saldoService->calcolaSaldoApplicabile($gestioneSelezionata);
            // Decisione 1106: i saldi liberi di altri esercizi, a parte, per la riga «includili» (spuntata) della creazione.
            $saldoInfo['altri_esercizi'] = \App\Services\Gestionale\SaldiDelPiano::liberiDiAltriEsercizi((int) $gestioneSelezionata->id, (int) $esercizio->id);

            // Segnala al frontend se per questa gestione esiste già un piano rate
            // "madre" (preventivo iniziale, non un'integrazione né uno
            // straordinario): usato per rietichettare "Piano rate ordinario"
            // come "Piano Rata Integrativa" quando non è la prima emissione
            // dell'anno. Scoping su tipo+contesto_creazione (non un ->exists()
            // generico) per non confondere un piano straordinario/integrativo
            // preesistente con un vero preventivo iniziale già emesso.
            //
            // Dalla 1.11.0-beta.31 `piani_rate.esercizio_id` esiste (migrazione 9) e la generazione lo
            // scrive: il preventivo iniziale si cerca nell'esercizio di questa pagina, così un piano
            // dell'anno prima sulla stessa gestione (riusata su più esercizi) non fa più scattare
            // l'etichetta «Integrativa». I piani vecchi senza colonna (nulla) contano ancora: meglio
            // un'etichetta prudente di un preventivo che si crede primo.
            // Il piano degli addebiti a singole persone non è il preventivo: un addebito di gennaio non fa «Integrativa» il primo piano dell'anno.
            $hasPianoEsistente = PianoRate::where('gestione_id', $gestioneSelezionata->id)
                ->delRiparto()
                ->where('tipo', 'ordinario')
                ->where('contesto_creazione', 'preventivo_iniziale')
                ->where(fn ($q) => $q->where('esercizio_id', $esercizio->id)->orWhereNull('esercizio_id'))
                ->exists();

        } else {
            // Comportamento di default (al primo caricamento della pagina)
            $saldoInfo = [
                'saldo' => 0,
                'has_movimenti' => false,
                'applicabile' => false,
                'motivo' => 'Seleziona una gestione per verificare i saldi.',
                'is_primo_anno' => false
            ];
            $hasPianoEsistente = false;
        }
        // -------------------------------------------------------------------

        return Inertia::render('gestionale/pianiRate/PianiRateNew', [
            'condominio' => $condominio,
            'esercizio' => $esercizio,
            'esercizi' => $esercizi,
            'condomini' => $condomini,
            'gestioni' => $gestioni,
            'saldoInfo' => $saldoInfo,
            'hasPianoEsistente' => $hasPianoEsistente,
            'anagraficheDisponibili' => $condominio->anagrafiche()->orderBy('nome')->get(['anagrafiche.id', 'nome']),
            // «Crea il piano straordinario» e il piano di ripianamento dal seguito delle delibere (decisione 622 (1)): il nuovo piano si apre con la delibera
            // già scelta. Solo una delibera del condominio, e solo per chi gestisce le assemblee; niente si collega finché il piano non si salva.
            'deliberaProposta' => $this->deliberaProposta($request, $condominio),
            // «Metti a rate questa spesa» dalla fattura (`da_fattura`): «Torna alla fattura» invece di «Torna all'elenco». Solo una fattura del condominio:
            // nessun indirizzo libero preso dalla richiesta.
            'ritorno' => $this->ritornoAllaFattura($request, $condominio),
            // Coda 743 (decisione 655): «Prepara il piano di ripianamento» (il compito «Deficit da recuperare», dall'Action inbox e dal seguito della delibera)
            // apre lo straordinario con il debito ereditato da mettere a rate: la cifra proposta, il massimo, la gestione e le tabelle. Niente si scrive qui.
            // In un esercizio che non è quello della pregressa `altrove` dice dove si prepara, e la pagina si ferma lì.
            'ripianamento' => ctype_digit((string) $request->query('ripianamento', ''))
                ? \App\Services\Gestionale\RipianamentoDelDeficit::proposta((int) $condominio->id, (int) $request->query('ripianamento'), (int) $esercizio->id) : null,
            // «Rendi incassabili questi saldi» dalla pagina dei saldi: il piano di soli saldi già compilato. Niente si scrive qui.
            'precompilato' => $this->pianoDeiSaldi($request, $condominio, $esercizio),
        ]);
    }

    /**
     * Il piano dei soli saldi iniziali di una gestione che li ha liberi (non a zero e in nessun piano), come la creazione lo propone: una rata, i saldi sommati
     * alla prima rata ordinaria, nessuna voce. Null senza `origine=saldi`, per una gestione di un altro condominio o senza saldi liberi.
     *
     * @return ?array{origine: string, gestione_id: int, nome: string, numero_rate: int, metodo_distribuzione: string, totale: int}
     */
    private function pianoDeiSaldi(Request $request, Condominio $condominio, Esercizio $esercizio): ?array
    {
        $id = (string) $request->query('gestione_id', '');
        if ($request->query('origine') !== 'saldi' || ! ctype_digit($id)) {
            return null;
        }
        $gestione = Gestione::query()->where('condominio_id', $condominio->id)->find((int) $id);
        $libero = $gestione === null ? null : \App\Http\Controllers\Gestionale\Saldi\SaldoInizialeController::saldiIncassabili($condominio, $esercizio, (int) $gestione->id)[0] ?? null;
        if ($libero === null) {
            return null;
        }

        return ['origine' => 'saldi', 'gestione_id' => (int) $gestione->id, 'nome' => 'Saldi iniziali ' . $gestione->nome, 'numero_rate' => 1,
            'metodo_distribuzione' => 'prima_rata', 'totale' => (int) $libero['totale']];
    }

    /** @return ?array{url: string, testo: string} */
    private function ritornoAllaFattura(Request $request, Condominio $condominio): ?array
    {
        $id = (int) $request->query('da_fattura', 0);
        if ($id <= 0 || ! \App\Models\Gestionale\FatturaPassiva::query()->where('condominio_id', $condominio->id)->whereKey($id)->exists()) {
            return null;
        }

        return ['url' => route('admin.gestionale.fatture.show', ['condominio' => $condominio->id, 'fattura' => $id], false), 'testo' => 'Torna alla fattura'];
    }

    /**
     * La delibera chiesta dall'indirizzo (`delibera_id`), nella forma del menu di «Scegli la delibera»; null senza, per chi non gestisce le assemblee, o per una
     * delibera di un altro condominio o che non si sceglie.
     *
     * @return ?array<string, mixed>
     */
    private function deliberaProposta(Request $request, Condominio $condominio): ?array
    {
        $id = $request->query('delibera_id');
        if (! is_string($id) || ! ctype_digit($id) || ! \App\Services\Assemblee\AccessoAlleAssemblee::gestisce($request->user())) {
            return null;
        }
        $delibera = \App\Models\Assemblee\Delibera::query()->where('condominio_id', $condominio->id)->with(['assemblea', 'punto'])->find((int) $id);
        if ($delibera === null) {
            return null;
        }
        [$si, $perche] = \App\Services\Assemblee\DelibereDelCondominio::siSceglie($delibera, \App\Enums\Assemblee\RuoloCollegamento::DELIBERA->value);

        return $si ? \App\Services\Assemblee\DelibereDelCondominio::riga($delibera, $si, $perche) : null;
    }

    /**
     * Salva nel database un nuovo Piano Rate.
     * Questo metodo esegue operazioni complesse all'interno di una transazione:
     * 1. Creazione del record principale.
     * 2. Associazione dei conti/sottoconti (Emissione Globale vs Parziale).
     * 3. Configurazione della ricorrenza delle rate.
     * 4. Applicazione e blocco ("lucchetto") dei saldi pregressi della gestione.
     * 5. (Opzionale) Generazione immediata delle rate (Action).
     *
     * @param CreatePianoRateRequest $request La richiesta validata dal form
     * @param Condominio $condominio Il condominio corrente
     * @param Esercizio $esercizio L'esercizio contabile corrente
     * @return RedirectResponse Reindirizzamento al dettaglio del piano rate generato
     */
    /** Decisione 1081, riga P01: la frase del piano nuovo fuori dall'esercizio in corso. */
    public static function fraseDelPianoNuovo(Esercizio $esercizio): string
    {
        return 'I piani rate si creano nell\'anno in corso: l\'esercizio ' . $esercizio->nomeEStato() . ', non ne riceve di nuovi.';
    }

    public function store(CreatePianoRateRequest $request, Condominio $condominio, Esercizio $esercizio)
    {
        // Decisione 1081, riga P01: i piani rate nascono solo nell'esercizio in corso (rate ed emissioni stanno lì).
        if (! $esercizio->inCorso()) {
            return back()->withInput()->with($this->flashError(self::fraseDelPianoNuovo($esercizio)));
        }
        $request->validate([
            // `required_if_accepted` e non `required_if:…,true`: con «1» o «on» la regola di prima non chiedeva la nota, mentre
            // `boolean()` qui sotto la presa d'atto la accettava lo stesso (R10 della Fase 1-bis, 1.11.0-beta.35). E la regola
            // `boolean` sui due flag: `boolean()` legge anche «TRUE» e «On», che `accepted` non riconosce.
            'accetta_scoperti' => 'nullable|boolean',
            'accetta_destinatari' => 'nullable|boolean',
            'nota_scoperti' => 'required_if_accepted:accetta_scoperti|nullable|string|min:10',
            // B2, cancello (2) della decisione 14.
            'nota_destinatari' => 'required_if_accepted:accetta_destinatari|nullable|string|min:10',
        ], \App\Http\Requests\Gestionale\PianoRate\ParoleDelPiano::messaggi(), \App\Http\Requests\Gestionale\PianoRate\ParoleDelPiano::ATTRIBUTI);
        $validated = $request->validated();
        // «Scegli la delibera» nello Scudo legale (§1.4 del progetto delle assemblee): collegare una delibera è di chi gestisce le assemblee.
        $delibera = $request->delibera();
        if ($delibera !== null) {
            \Illuminate\Support\Facades\Gate::allowIf(\App\Services\Assemblee\AccessoAlleAssemblee::gestisce($request->user()), __('errors.403_message'));
        }
        $accettaScoperti = (bool) $request->boolean('accetta_scoperti', false);
        $accettaDestinatari = (bool) $request->boolean('accetta_destinatari', false);
        $notaDestinatari    = $request->string('nota_destinatari')->trim()->value() ?: null;
        $notaScoperti    = $request->string('nota_scoperti')->trim()->value();

        // «Rendi incassabili questi saldi» (`origine=saldi`): il piano di soli saldi non prende nessuna voce, anche su una gestione che ne ha di libere.
        // L'origine dal browser vale solo se la gestione ha davvero dei saldi fuori da un piano (`SaldoInizialeController::saldiIncassabili`); le voci
        // mandate insieme non si leggono, e il piano si genera subito: senza le quote dei saldi il ricalcolo non lo riconoscerebbe (`PianoRate::eDiSoliSaldi`).
        $deiSaldi = ($validated['tipo'] ?? 'ordinario') !== 'straordinario' && $request->input('origine') === 'saldi';
        if ($deiSaldi) {
            if (\App\Http\Controllers\Gestionale\Saldi\SaldoInizialeController::saldiIncassabili($condominio, $esercizio, (int) ($validated['gestione_id'] ?? 0)) === []) {
                return back()->withInput()->with($this->flashError('Impossibile creare il piano dei saldi: la gestione non ha saldi iniziali fuori da un piano rate. '
                    . 'Per le voci del preventivo crea il piano dalla scheda «Dalle voci del preventivo».'));
            }
            $validated['capitoli_ids'] = [];
            $validated['capitoli_config'] = [];
            $validated['competenze_capitoli'] = [];
            $validated['genera_subito'] = true;
            unset($validated['pregresso']);
        }

        // Coda 489 (decisione 685 (3)): nessun piano nuovo finché un piano senza voci della gestione si ricalcola ancora, e il piano senza voci scelte non
        // nasce con la riga delle voci vuota; prima di ogni scrittura.
        if (($rifiuto = $this->rifiutoPerIPianiSenzaVoci($validated, $esercizio, $deiSaldi)) !== null) {
            return back()->withInput()->with($this->flashError($rifiuto));
        }

        try {
            DB::beginTransaction();
            // Le unità del condominio, bloccate come PRIMA istruzione: la generazione legge titolari e saldi senza lock, e un
            // passaggio o il suo annullamento che committasse nel frattempo lascerebbe quote calcolate su righe e saldi che
            // non esistono più (giro di verifica della 1.11.0-beta.37, C-R3; `Immobile::bloccaPerScrivere`).
            Immobile::bloccaDelCondominio((int) $condominio->id);

            // 1. Validazione Gestione
            $gestione = Gestione::findOrFail($validated['gestione_id']);
            $this->pianoRateCreatorService->verificaGestione($validated['gestione_id']);

            // 2. Analisi Saldi (Invariato)
            $saldoInfo = $this->saldoService->calcolaSaldoApplicabile($gestione);
            $haMovimenti = $saldoInfo['has_movimenti'] ?? false;
            
            if (!$haMovimenti && $saldoInfo['saldo'] == 0) {
                $esisteManuale = DB::table('saldi')->where('gestione_id', $gestione->id)->where('saldo_iniziale', '!=', 0)->exists();
                if ($esisteManuale) $haMovimenti = true;
            }
            $applicareSaldi = ($saldoInfo['applicabile'] && $haMovimenti);

            // 3. Creazione Core del Piano
            if (isset($validated['pregresso'])) {
                // Il campo storico continua a descrivere il debito per i lettori dei piani precedenti.
                $modoDebito = $validated['pregresso']['debiti']['modo'];
                $validated['metodo_distribuzione'] = $modoDebito === 'rata' ? 'prima_rata' : $modoDebito;
            }
            $pianoRate = $this->pianoRateCreatorService->creaPianoRate($validated, $condominio);

            // --- [CORREZIONE CHIRURGICA: MAPPIAMO SULLE COLONNE REALI] ---
            $tipoPiano = $validated['tipo'] ?? 'ordinario';
            $pianoRate->tipo = $tipoPiano;

            // La scelta sui saldi va persistita, non dedotta dal lucchetto: un
            // piano creato senza "genera subito" deve poter ritrovare la stessa
            // intenzione quando le rate verranno generate più tardi.
            // (Non è una spunta dell'amministratore: è lo stato del wallet al
            // momento della creazione, congelato per le generazioni successive.)
            $pianoRate->applica_saldi = $applicareSaldi;

            // Coda 75: il piano ricorda l'esercizio della pagina da cui nasce già alla creazione, non solo alla generazione. «Sposta spesa» (la sua rotta
            // non ha l'esercizio) e le altre letture di `CompetenzaDelPiano::esercizioDelPiano` valgono anche per un piano creato senza «genera subito»:
            // senza la colonna la deduzione dalla data di creazione dà l'anno dopo al piano dell'anno prima creato nell'anno dopo. La generazione la
            // riscrive con l'esercizio da cui si genera.
            $pianoRate->esercizio_id = $esercizio->id;

            // 1. Determiniamo la Genesi del Piano (Il Contesto)
            $pianoRate->contesto_creazione = match(true) {
                $request->input('origine') === 'dashboard' => 'integrazione_dashboard',
                // Il piano dei saldi non è il preventivo dell'anno: il primo piano con le voci resta «ordinario», non «integrativo».
                $deiSaldi => 'libero_manuale',
                !empty($validated['fatture_config']) => 'integrazione_dashboard', // Se ha fatture è sicuramente un'integrazione
                !empty($validated['capitoli_ids']) => 'libero_manuale', // Se l'utente ha cliccato check specifici
                default => 'preventivo_iniziale', // Il piano madre di inizio anno
            };

            // B2 (decisione 12): la data della delibera nasce con il piano, quando c'è. Su una gestione
            // straordinaria la Request la pretende (salvo urgenza); altrove è un dato in più che non guida nulla.
            // Con «Urgenza» la delibera non esiste per costruzione: una data battuta prima di scegliere l'urgenza
            // (il campo sparisce dallo schermo, il valore resterebbe nel form) non si scrive, altrimenti il motore
            // la userebbe come gradino senza che nessuno la veda più (verifica S6, R2).
            if (! empty($validated['data_delibera_assemblea']) && ($validated['tipo_autorizzazione'] ?? null) !== 'urgenza') {
                $pianoRate->data_delibera_assemblea = $validated['data_delibera_assemblea'];
            }
            // Con la delibera scelta il giorno è quello della riunione (lo ha già messo la richiesta) e il numero del verbale è quello del suo giorno.
            if ($delibera !== null) {
                $pianoRate->numero_verbale = \App\Services\Assemblee\DeliberaInParole::numeroDelVerbale($delibera);
            }

            if ($tipoPiano === 'straordinario') {
                // Usiamo le colonne dedicate presenti nella tabella piani_rate
                $pianoRate->tipo_autorizzazione = $validated['tipo_autorizzazione'] ?? null;
                $pianoRate->motivazione_autorizzazione = $validated['motivazione_autorizzazione'] ?? null;
                
                // Tracciamo l'audit usando i campi che hai già nel DB
                $pianoRate->approvato_da_user_id = Auth::id();
                $pianoRate->approvato_il = now();
                $pianoRate->stato = StatoPianoRate::APPROVATO;
            } elseif (($validated['tipo_autorizzazione'] ?? null) === 'urgenza'
                && NaturaGestione::daStringa($gestione->tipo) === NaturaGestione::Straordinaria) {
                // Coda 688: «Urgenza» dalla scheda «Dalle voci del preventivo» di una gestione straordinaria. La scelta e il motivo si scrivono, come sulla
                // scheda delle fatture, e **il piano nasce approvato**: l'autorizzazione è l'urgenza (art. 1135 c. 2 c.c.), non c'è un'assemblea da aspettare.
                // Il giorno dei lavori si scrive con le voci, più sotto.
                $pianoRate->tipo_autorizzazione = 'urgenza';
                $pianoRate->motivazione_autorizzazione = $validated['motivazione_autorizzazione'] ?? null;
                $pianoRate->approvato_da_user_id = Auth::id();
                $pianoRate->approvato_il = now();
                $pianoRate->stato = StatoPianoRate::APPROVATO;
            }
            // Coda 688: il giorno dei lavori urgenti nella colonna del piano, sulle due schede di una gestione straordinaria. È il giorno che il motore legge
            // (`GiornoDellUrgenza`, da `CompetenzaDelPiano`): sulle fatture la fattura senza periodo lo prende, sulle voci vale come quello scritto su ogni voce.
            if ($pianoRate->tipo_autorizzazione === 'urgenza' && ! empty($validated['giorno_dei_lavori'])
                && NaturaGestione::daStringa($gestione->tipo) === NaturaGestione::Straordinaria) {
                $pianoRate->giorno_dei_lavori = $validated['giorno_dei_lavori'];
            }

            $pianoRate->save();
            // La provenienza (R1): il piano è legato alla delibera scelta, nella stessa transazione; le colonne di oggi restano la verità del motore.
            if ($delibera !== null) {
                \App\Services\Assemblee\CollegamentiDelleDelibere::collega($pianoRate, \App\Enums\Assemblee\RuoloCollegamento::DELIBERA->value, $delibera, null,
                    $request->user());
            }
            // -------------------------------------------------------------

            // 4. Gestione Capitoli o Fatture
            if ($tipoPiano === 'straordinario') {
                // SCENARIO 2/3: Sincronizzazione Fatture Straordinarie
                $syncFatture = $this->fattureDaCollegare($validated);
                $fattureIds = array_keys($syncFatture);
                // Coda 743 (decisione 655): il ripianamento del debito ereditato nasce con il piano, nella sua transazione (la voce, le coperture, la
                // rettifica a giornale): niente copertura senza piano. La pregressa entra con la parte che il piano mette a rate.
                if (($ripianamento = $request->ripianamento()) !== null) {
                    foreach (\App\Services\Gestionale\RipianamentoDelDeficit::scrivi($pianoRate, $ripianamento['proposta'], $ripianamento['importo'],
                        $ripianamento['tabella_id'], $delibera, $request->user()) as $fatturaId => $cents) {
                        $syncFatture[$fatturaId] = ['importo_collegato' => $cents];
                    }
                }
                
                RegistroModifiche::legame($pianoRate, 'fattureStraordinarie', 'Fatture', fn () => $pianoRate->fattureStraordinarie()->sync($syncFatture), 'numero_documento');
                // «A chi va» la spesa di un'unità con la data fuori dal periodo del piano: la scelta del carrello, o quella già proposta, prima della generazione.
                app(\App\Services\Gestionale\AChiVaLaSpesaVecchia::class)->salva($pianoRate, $esercizio, (array) $request->input('scelte_spese', []), Auth::id());

                // --- MAGIA DASHBOARD: Spegniamo il semaforo sulle righe di queste fatture ---
                if (!empty($fattureIds)) {
                    // Spegniamo solo le righe che legittimavano lo sforo o l'ad personam (dalla Coda 742 anche quelle su una voce a € 0). Prima si leggono,
                    // poi si scrivono per id: la regola delle voci a € 0 legge le altre righe della stessa fattura, e MySQL non aggiorna una tabella che la
                    // stessa istruzione legge in una sottoquery.
                    $daSpegnere = DB::table('righe_fattura')
                        ->whereIn('fattura_passiva_id', $fattureIds)
                        ->where(function ($query) {
                            $query->where('is_sopravvenienza', true)
                                  ->orWhereNotNull('immobile_id')
                                  ->orWhere(fn ($z) => \App\Services\Gestionale\VoceFuoriDalPreventivo::righe($z));
                        })
                        ->pluck('id')->all();
                    if ($daSpegnere !== []) {
                        DB::table('righe_fattura')->whereIn('id', $daSpegnere)->update(['is_rateizzata' => true]);
                    }
                }
                // ----------------------------------------------------------------------------

            } else {
                $syncData = $deiSaldi ? [] : $this->vociDaCollegare($pianoRate, $gestione, $esercizio, $validated);
                RegistroModifiche::legame($pianoRate, 'capitoli', 'Capitoli', fn () => $pianoRate->capitoli()->sync($syncData));
                if (! $deiSaldi) {
                    $this->conIlTettoSulleVoci($pianoRate, $esercizio);
                }

                // B2, S6 (decisione 20): i tratti di competenza per voce, sulla pivot appena nata.
                $competenzeNonApplicate = $this->scriviCompetenzeCapitoli($pianoRate, $validated['competenze_capitoli'] ?? []);
                // Coda 688: il giorno dei lavori urgenti su ogni voce del piano, dall'inizio alla fine (`GiornoDellUrgenza`): un giorno solo, non un periodo.
                if ($pianoRate->tipo_autorizzazione === 'urgenza' && ! empty($validated['giorno_dei_lavori'])) {
                    $this->scriviCompetenzeCapitoli($pianoRate, \App\Services\Riparto\GiornoDellUrgenza::competenzeDelGiorno($pianoRate, $validated['giorno_dei_lavori']));
                }
            }
            // --- [FINE MODIFICA CHIRURGICA] ---

            $pianoRate->load('capitoli');

            // Anche senza generare: un piano nato con la copia di una voce di spesa negativa chiederebbe poi di togliere la voce e riaggiungerla.
            // Con la generazione lo controlla l'Action.
            if (empty($validated['genera_subito'])) {
                $speseNegative = app(SpeseNegativeNelPiano::class)->trova($pianoRate);
                if ($speseNegative !== []) {
                    throw new SpesaNegativaNelPianoException($pianoRate, $speseNegative, allaCreazione: true);
                }
            }

            // 5. Ricorrenza
            if (!empty($validated['recurrence_enabled'])) {
                $this->pianoRateCreatorService->creaRicorrenza($pianoRate, $validated);
            }

            $regoleRate = [];
            if (isset($validated['pregresso']) || isset($validated['distribuzione_rate'])) {
                $date = app(\App\Actions\PianoRate\GenerateDateRateAction::class)->execute($pianoRate, $gestione);
            }
            if (isset($validated['pregresso'])) {
                $pregresso = $validated['pregresso'];
                foreach ($pregresso as &$regola) {
                    if ($regola['modo'] === 'rata') {
                        $regola['rata'] = (int) $regola['rata'];
                    }
                }
                unset($regola);
                RipartizionePregresso::convalida($pregresso, count($date));
                $regoleRate = ['v' => 1, 'pregresso' => $pregresso];
            }
            if (isset($validated['distribuzione_rate'])) {
                $modo = $validated['distribuzione_rate'];
                $pesi = array_map('intval', $validated['pesi_rate']);
                $obiettivo = $modo === 'percentuali' ? 10000 : $this->preventivoDaDistribuire($pianoRate);
                if (count($date) !== (int) $pianoRate->numero_rate || count($pesi) !== count($date)) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'pesi_rate' => 'Inserisci un valore per ogni scadenza del piano.',
                    ]);
                }
                if (array_sum($pesi) !== $obiettivo) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'pesi_rate' => $modo === 'percentuali'
                            ? 'Il totale delle percentuali deve essere 100,00 %.'
                            : 'La somma degli importi deve coincidere con il preventivo da distribuire.',
                    ]);
                }

                $regoleRate = [
                    'v' => 1,
                    'modalita' => $modo,
                    'rate' => array_map(fn (int $peso) => ['peso' => $peso], $pesi),
                ] + $regoleRate;
            }
            if ($regoleRate !== []) {
                $pianoRate->regole_rate = $regoleRate;
                $pianoRate->save();
            }

            // Conversioni saldi in centesimi (Invariato)
            $saldiConfigCents = $validated['saldi_config'] ?? [];
            foreach ($saldiConfigCents as &$configSaldo) {
                if (isset($configSaldo['ripartizioni']) && is_array($configSaldo['ripartizioni'])) {
                    foreach ($configSaldo['ripartizioni'] as &$rip) {
                        if (isset($rip['importo']) && $rip['importo'] !== '') {
                            $rip['importo'] = MoneyHelper::toCents($rip['importo']);
                        }
                    }
                }
            }
            unset($configSaldo, $rip);
            // Decisione 1106: la scelta dei saldi di altri esercizi resta nel piano, per la generazione di adesso e per quelle dopo (`SaldiDelPiano`).
            if (is_array($validated['esercizi_dei_saldi'] ?? null)) {
                $saldiConfigCents[] = \App\Services\Gestionale\SaldiDelPiano::voce($validated['esercizi_dei_saldi'], (int) $esercizio->id);
            }

            // Il riparto manuale di un saldo solidale (Art. 63) è una decisione
            // dell'amministratore, non un dato ricalcolabile: va persistita, o
            // il primo ricalcolo la sostituisce col pro-quota automatico senza
            // dirlo. Arriva dal form solo qui, alla creazione.
            if (!empty($saldiConfigCents)) {
                $pianoRate->saldi_config = $saldiConfigCents;
                $pianoRate->save();
            }

            // 6. Generazione Rate fisiche (IMPORTANTE: L'Action ora troverà il tipo corretto)
            $statistiche = [];
            if (!empty($validated['genera_subito'])) {
                $statistiche = app(GeneratePianoRateAction::class)->execute(
                    pianoRate: $pianoRate, 
                    forzaApplicazioneSaldi: $applicareSaldi, 
                    saldiConfig: $saldiConfigCents,
                    accettaScoperti: $accettaScoperti,
                    accettaDestinatari: $accettaDestinatari,
                    notaDestinatari: $notaDestinatari,
                    esercizio: $esercizio,
                    notaScoperti: $notaScoperti,
                    allaCreazione: true,
                    diSoliSaldi: $deiSaldi,
                );
            }

            // 7. Applicazione Saldi
            // Il lucchetto lo chiude GeneratePianoRateAction, intestandolo al
            // piano e solo sui saldi finiti davvero nelle quote. Bloccarlo qui
            // significava bloccarlo anche quando le rate non venivano generate:
            // saldi congelati da un piano che non li conteneva, e nessun modo
            // di riaprirli dalla UI.
            if ($applicareSaldi) {
                $gestione->refresh();
                $pianoRate->setRelation('gestione', $gestione);
            }

            // --- BUG FIX SCADENZIARIO ---
            // I piani straordinari nascono già in stato APPROVATO, bypassando updateStato().
            // Dobbiamo dispatchare l'evento manualmente affinché vengano creati gli avvisi
            // per amministratore e condòmini (controllo incassi, solleciti, ecc).
            if ($tipoPiano === 'straordinario' && !empty($validated['genera_subito'])) {
                PianoRateStatusUpdated::dispatch(
                    $condominio,
                    $esercizio,
                    $pianoRate,
                    Auth::user(),
                    StatoPianoRate::BOZZA,
                    StatoPianoRate::APPROVATO
                );
            }
            // ----------------------------

            // Coda 743: salvato il piano del ripianamento, lo scoperto del compito del deficit scende; il compito si chiude se non resta niente da ripianare, e
            // resta aperto con il resto (anche se il seguito della delibera, collegata sopra, lo aveva chiuso).
            if (($ripianamento = $request->ripianamento()) !== null) {
                \App\Services\Gestionale\RipianamentoDelDeficit::allineaIlCompito((int) $condominio->id, (int) $ripianamento['proposta']['compito_id'], $pianoRate);
            }

            DB::commit();
            return $this->redirectSuccess($condominio, $esercizio, $pianoRate, $validated, $statistiche, $competenzeNonApplicate ?? []);

        } catch (ScopertiNonAccettatiException $e) {
            DB::rollBack();
            return back()->withInput()->with('scoperti_warning', $e->getScoperti());
        } catch (DestinatariCambiatiException $e) {
            DB::rollBack();
            return back()->withInput()->with('destinatari_warning', $e->getCambiamenti());
        } catch (SpesaNegativaNelPianoException $e) {
            DB::rollBack();
            return back()->withInput()->with($this->flashError($e->getMessage()));
        } catch (\Illuminate\Validation\ValidationException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            // «A chi va»: la scelta che non vale torna al campo; la riga di un altro condominio è un 404.
            DB::rollBack();
            throw $e;
        } catch (\Throwable $e) {
            DB::rollBack();
            // Il rifiuto di una regola (il tetto sulle voci) arriva alla pagina con la sua frase, senza una riga nel registro degli errori.
            if (! ($e instanceof \DomainException && \App\Support\Errori\MessaggioPerLaPagina::eUnaRegola($e))) {
                Log::error("Errore store piano rate", ['msg' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            }
            return back()->withInput()->with($this->flashError(\App\Support\Errori\MessaggioPerLaPagina::di($e, 'PianoRateController@store')));
        }
    }
    
    private function fattureDaCollegare(array $dati): array
    {
        $fatture = [];
        foreach ($dati['fatture_config'] ?? [] as $fattura) {
            $fatture[$fattura['id']] = ['importo_collegato' => MoneyHelper::toCents($fattura['importo'] ?? null)];
        }

        return $fatture;
    }

    private function preventivoDaDistribuire(PianoRate $piano): int
    {
        $totali = $this->pianoRateQuoteService->totaliPerSegnoCents($piano);

        return $totali['spese'] - $totali['entrate'];
    }

    /** Le stesse voci e gli stessi residui per anteprima e salvataggio. */
    private function vociDaCollegare(PianoRate $pianoRate, Gestione $gestione, Esercizio $esercizio, array $validated): array
    {
        $calcolaVeroTotale = function ($conto) use (&$calcolaVeroTotale) {
            if ($conto->relationLoaded('sottoconti') && $conto->sottoconti->isNotEmpty()) {
                return $conto->sottoconti->sum(fn($sub) => $calcolaVeroTotale($sub));
            }
            return $conto->importo ?? 0;
        };

        $capitoliConfig = $validated['capitoli_config'] ?? [];
        $syncData = [];

        if (!empty($capitoliConfig)) {
            foreach ($capitoliConfig as $conf) {
                $importoCents = (isset($conf['importo']) && $conf['importo'] !== '') ? MoneyHelper::toCents($conf['importo']) : null;
                $syncData[$conf['id']] = ['importo' => $importoCents, 'note' => $conf['note'] ?? null];
            }
        } else {
            // Logica intelligenza sui deficit (preservata)
            // Speso reale dal libro giornale: include regolazioni immediate
            // e fatture pregresse, e scarta da sé le spese ad personam.
            $fatturatoMap = \App\Services\Gestionale\Esercizi\CoperturaPerEsercizio::speso($gestione, $esercizio);

            $fattureSforo = DB::table('righe_fattura')
                ->join('fatture_passive', 'righe_fattura.fattura_passiva_id', '=', 'fatture_passive.id')
                ->whereIn('fatture_passive.esercizio_id', array_column(\App\Services\Gestionale\Esercizi\CoperturaPerEsercizio::eserciziDelloSpeso($gestione, $esercizio), 'id'))
                ->where(\App\Models\Gestionale\FatturaPassiva::condizioneSforoPerLaCopertura()) // Coda 1014: anche lo sforo ordinario
                ->whereNull('righe_fattura.immobile_id')
                ->select('righe_fattura.conto_id', 'righe_fattura.is_sopravvenienza', 'fatture_passive.dati_extra', 'righe_fattura.importo_imponibile', 'righe_fattura.importo_iva')->get();

            $coperturaVirtualeMap = [];
            foreach ($fattureSforo as $row) {
                $datiE = is_string($row->dati_extra) ? json_decode($row->dati_extra, true) : (array) $row->dati_extra;
                $strat = \App\Models\Gestionale\FatturaPassiva::strategiaDellaRigaInSforo($datiE, (bool) $row->is_sopravvenienza);
                if (in_array($strat, ['conguaglio_fine_anno', 'fondo_riserva'])) {
                    $coperturaVirtualeMap[(int)$row->conto_id] = ($coperturaVirtualeMap[(int)$row->conto_id] ?? 0) + abs((int)$row->importo_imponibile + (int)$row->importo_iva);
                }
            }

            // Coda 438: il pianificato dei soli piani di questo esercizio, come lo speso: sulla gestione usata in più esercizi l'importo da
            // finanziare di una voce non scala quello che ne chiede il piano di un altro anno. Per la stagione a cavallo e per la straordinaria sì (Coda 1366).
            $coverageService = app(BudgetCoverageService::class);
            $analisiBilancio = $coverageService->analyze($gestione, $fatturatoMap, $coperturaVirtualeMap,
                \App\Services\Gestionale\Esercizi\CoperturaPerEsercizio::eserciziDeiPiani($gestione, $esercizio), (int) $esercizio->id);
            $capitoliFinanziabili = collect($coverageService->getCapitoliFinanziabili($analisiBilancio))->keyBy('id');

            if (!empty($validated['capitoli_ids'])) {
                $conti = Conto::with(['sottoconti' => fn($q) => $q->visibili()])->findMany($validated['capitoli_ids']);
                foreach ($conti as $c) {
                    if ($c->sottoconti->isNotEmpty()) {
                        // SNAPSHOT: salviamo le foglie esistenti ORA, non il padre
                        foreach ($c->sottoconti as $sub) {
                            $importoSub = $capitoliFinanziabili->has($sub->id)
                                ? $capitoliFinanziabili->get($sub->id)['importo_suggerito']
                                : ($sub->importo ?? 0);
                            $syncData[$sub->id] = ['importo' => $importoSub, 'note' => 'Selezione rapida (Smart Budget)'];
                        }
                    } else {
                        // Padre senza figli: è già una foglia, comportamento invariato
                        $importoDaFinanziare = $capitoliFinanziabili->has($c->id)
                            ? $capitoliFinanziabili->get($c->id)['importo_suggerito']
                            : $calcolaVeroTotale($c);
                        $syncData[$c->id] = ['importo' => $importoDaFinanziare, 'note' => 'Selezione rapida (Smart Budget)'];
                    }
                }
            } else {
                // Coda 438, decisione 183.2: il piano creato senza scegliere le voci prende tutte le voci che non sono già in un piano dello
                // stesso esercizio. Sulla gestione usata in più esercizi le voci del piano dell'anno prima entrano nel piano dell'anno dopo; quelle della
                // stagione a cavallo e della straordinaria che continua no: il preventivo è uno solo (Coda 1366).
                // Coda 489: senza voci libere, o con un piano della gestione con la riga vuota, la creazione si è già rifiutata
                // (`rifiutoPerIPianiSenzaVoci`).
                $pianiDelloStessoEsercizio = $this->pianiDelloStessoEsercizio($gestione, $esercizio, (int) $pianoRate->id)->pluck('id')->all();

                $capitoliOrfani = $this->capitoliOrfani($gestione, $pianiDelloStessoEsercizio);

                foreach ($capitoliOrfani as $c) {
                    if ($c->sottoconti->isNotEmpty()) {
                        // SNAPSHOT: salviamo le foglie esistenti ORA, non il padre
                        foreach ($c->sottoconti as $sub) {
                            $importoSub = $capitoliFinanziabili->has($sub->id)
                                ? $capitoliFinanziabili->get($sub->id)['importo_suggerito']
                                : ($sub->importo ?? 0);
                            $syncData[$sub->id] = ['importo' => $importoSub, 'note' => 'Inclusione automatica orfani'];
                        }
                    } else {
                        // Padre senza figli: è già una foglia, comportamento invariato
                        $importoDaFinanziare = $capitoliFinanziabili->has($c->id)
                            ? $capitoliFinanziabili->get($c->id)['importo_suggerito']
                            : $calcolaVeroTotale($c);
                        $syncData[$c->id] = ['importo' => $importoDaFinanziare, 'note' => 'Inclusione automatica orfani'];
                    }
                }

                // Le sottovoci libere sotto un capitolo che un altro piano chiede in parte, con la discesa del motore
                // (`CalcoloQuoteService::vociDellaRigaVuota`): il capitolo non resta fuori intero. La voce che un altro piano chiede solo in
                // parte resta fuori, com'era: la pagina del piano la mostra fra le voci scoperte.
                foreach ($this->sottovociLibere($pianoRate, $gestione, $capitoliOrfani) as $sub) {
                    $syncData[$sub->id] = ['importo' => $capitoliFinanziabili->has($sub->id)
                        ? $capitoliFinanziabili->get($sub->id)['importo_suggerito'] : ($sub->importo ?? 0), 'note' => 'Inclusione automatica orfani'];
                }
            }
        }
        return $this->conIlResiduoSulleVoci($pianoRate, $esercizio, $syncData);
    }

    /**
     * Prima di scrivere le righe del piano nuovo: l'importo vuoto, la selezione rapida e l'inclusione automatica prendono, per una voce di spesa che gli
     * altri piani attivi dello stesso esercizio chiedono già (`TettoSulleVoci::chiestoDagliAltri`), quello che resta del suo tetto invece della voce intera.
     * Una cifra scritta a mano resta com'è, e una voce senza residuo pure: dopo la scrittura le guarda `conIlTettoSulleVoci`.
     *
     * @param  array<int, array{importo: ?int, note: ?string}>  $syncData
     * @return array<int, array{importo: ?int, note: ?string}>
     */
    private function conIlResiduoSulleVoci(PianoRate $piano, Esercizio $esercizio, array $syncData): array
    {
        if ($syncData === []) {
            return $syncData;
        }
        $conti = Conto::query()->whereIn('id', array_keys($syncData))->withCount('sottoconti')->get()->keyBy('id');
        // Una voce con un già versato ha la sua guardia, che divide il già versato fra i piani e lo dice con le sue parole
        // (`CalcoloQuoteService::rifiutoDelGiaVersato`): qui non si guarda.
        $conGiaVersato = \App\Models\Gestionale\ContributoVersato::query()->where('target_type', Conto::class)->whereIn('target_id', $conti->keys()->all())
            ->distinct()->pluck('target_id')->map(fn ($id) => (int) $id)->all();
        $foglie = $conti->filter(fn (Conto $c) => $c->sottoconti_count === 0 && in_array($c->tipo, Conto::TIPI_DI_SPESA, true)
            && ! in_array((int) $c->id, $conGiaVersato, true));
        if ($foglie->isEmpty()) {
            return $syncData;
        }
        $altri = app(\App\Services\Gestionale\TettoSulleVoci::class)->chiestoDagliAltri($piano);
        if ($altri === []) {
            return $syncData;
        }
        $speso = \App\Services\Gestionale\Esercizi\CoperturaPerEsercizio::spesoDelTetto($piano->gestione, $esercizio, $foglie->keys()->map(fn ($id) => (int) $id)->all());
        foreach ($foglie as $id => $conto) {
            $giaChiesto = (int) ($altri[(int) $id]['chiesto'] ?? 0);
            $scritto = $syncData[$id]['importo'];
            $aMano = $scritto !== null && ! in_array($syncData[$id]['note'] ?? null, \App\Services\Gestionale\TettoSulleVoci::NOTE_DEL_PROGRAMMA, true);
            if ($giaChiesto === 0 || $aMano) {
                continue;
            }
            $residuo = max(0, max(abs((int) $conto->importo), (int) ($speso[(int) $id] ?? 0)) - $giaChiesto);
            $chiede = $scritto === null ? abs((int) $conto->importo) : (int) $scritto;
            if ($chiede > $residuo && $residuo > 0) {
                $syncData[$id]['importo'] = $residuo;
            }
        }

        return $syncData;
    }

    /**
     * Il tetto sulle voci del piano nuovo, dopo la scrittura delle righe e nella transazione della creazione (`TettoSulleVoci::primoSforo`): una voce, o
     * una sottovoce che il piano chiede con la riga di un capitolo, oltre quello che resta ferma la creazione con il residuo e i piani che la chiedono già.
     *
     * @throws \DomainException con la frase per la pagina
     */
    private function conIlTettoSulleVoci(PianoRate $piano, Esercizio $esercizio): void
    {
        $sforo = app(\App\Services\Gestionale\TettoSulleVoci::class)->primoSforo($piano, $esercizio);
        if ($sforo === null) {
            return;
        }
        $euro = fn (int $c) => \App\Services\Gestionale\TettoSulleVoci::euro($c);
        // Il capitolo chiesto da solo con una cifra più alta di quanto vale: nessun altro piano, la frase dice il valore e la cifra.
        if (($sforo['intero'] ?? false) && $sforo['piani'] === []) {
            throw new \DomainException(\App\Services\Gestionale\TettoSulleVoci::giaChiesta($sforo) . ', e questo piano ne chiede ' . $euro($sforo['chiede'])
                . ' fra il capitolo e le sue sottovoci. Chiedine al massimo ' . $euro($sforo['tetto']) . ', o togli il capitolo da questo piano.');
        }
        $inizio = \App\Services\Gestionale\TettoSulleVoci::giaChiesta($sforo) . ': restano ' . $euro($sforo['residuo']) . ' da chiedere';
        // Il capitolo intero: la sua parte e le sue sottovoci, chieste con la cifra del capitolo o una per una.
        if ($sforo['intero'] ?? false) {
            throw new \DomainException($inizio . ($sforo['residuo'] > 0
                ? ', e questo piano ne chiede ' . $euro($sforo['chiede']) . ' fra il capitolo e le sue sottovoci. Chiedine al massimo ' . $euro($sforo['residuo'])
                    . ', o togli il capitolo da questo piano.'
                : '. Togli il capitolo e le sue sottovoci da questo piano: chiesti di nuovo, i condòmini li pagherebbero due volte. Se la spesa è più alta del preventivo, registra prima la fattura: lo speso alza il tetto.'));
        }
        if ($sforo['capitolo'] !== null) {
            throw new \DomainException($inizio . ', e il capitolo «' . $sforo['capitolo'] . '» di questo piano gliene passa ' . $euro($sforo['chiede'])
                . '. Scegli le sottovoci del capitolo una per una, ognuna con al massimo quello che resta, o scrivi per il capitolo una cifra più bassa.');
        }
        throw new \DomainException($inizio . ($sforo['aMano'] && $sforo['residuo'] > 0
            ? ', e questo piano ne chiede ' . $euro($sforo['chiede']) . '. Chiedila con al massimo ' . $euro($sforo['residuo']) . ', o toglila da questo piano.'
            : '. Toglila da questo piano: chiesta di nuovo, i condòmini la pagherebbero due volte. Se la spesa è più alta del preventivo, registra prima la fattura: lo speso alza il tetto.'));
    }

    /**
     * Coda 489 (decisione 685 (3)): i piani della gestione con la riga delle voci vuota (le versioni di prima) fermano la creazione di un piano nuovo,
     * prima di ogni scrittura, con o senza «genera subito». Un piano così prende a ogni ricalcolo le voci libere del suo esercizio senza impegnarle; il suo
     * ricalcolo gli scrive le voci che chiede, con gli stessi importi (`GeneratePianoRateAction`), e da lì le impegna.
     * - **Qualsiasi piano nuovo, anche con le voci scelte** (decisione 685 (3): «Sì, qualsiasi piano nuovo»), si ferma finché la gestione ha un piano
     *   senza voci che **si può ancora ricalcolare**: non fermo (`PianoRate::eImmutabile`), non rifiutato da `PianoRate::fraseDaRifare`, e con delle voci
     *   che il ricalcolo gli scrive (`CalcoloQuoteService::vociDellaRigaVuota`; senza, resta senza voci: le ha già tutte un altro piano del suo esercizio,
     *   e il ricalcolo dice la frase di AD3, o la riga non si scrive uguale). Nel suo esercizio il piano nuovo gli toglierebbe le voci che sceglie, e il
     *   ricalcolo dopo cambierebbe le sue cifre; in un altro esercizio ne farebbe un piano che non si ricalcola più (decisione 192.1). La frase dice di
     *   ricalcolarlo prima (`fraseRicalcolaliPrima`).
     * - **Il piano nuovo senza voci scelte** si ferma anche per i piani senza voci che si possono solo eliminare e rifare (192.1), in qualunque esercizio, e,
     *   nel suo esercizio, per quelli fermi, perché prenderebbe le stesse voci. Un piano fermo di un altro esercizio non lo ferma: non si ricalcola né si
     *   elimina, e il piano nuovo non prende le sue voci (183.2). La frase dà a ognuno la sua strada (`fraseDeiPianiSenzaVoci`; rilievi 1 e 10 dello
     *   scettico della tappa 1).
     * - **Il piano nuovo senza voci scelte, senza voci libere** nel suo esercizio: nascerebbe con la riga vuota, e al primo ricalcolo dopo una voce nuova la
     *   prenderebbe senza impegnarla. La frase è quella di AD3 (`CalcoloQuoteService::fraseVociGiaNeiPiani`), la stessa che il motore dice generando.
     * Una gestione senza voci non si rifiuta: il piano non ha niente da prendere, come prima. Lo straordinario (anche «Spese fuori preventivo» sulla
     * gestione ordinaria) non si ferma: prende le fatture, non le voci, e non fa di un piano senza voci di un altro esercizio un piano da rifare, perché
     * `PianoRate::fraseDaRifare` conta solo i piani che prendono voci; lo stesso per il piano degli addebiti, che nasce al primo addebito senza passare di
     * qui (rilievo 1 del secondo scettico della tappa 1).
     *
     * @param  array<string, mixed>  $validated
     */
    private function rifiutoPerIPianiSenzaVoci(array $validated, Esercizio $esercizio, bool $deiSaldi = false): ?string
    {
        if (($validated['tipo'] ?? 'ordinario') === 'straordinario') {
            return null;
        }
        $gestione = Gestione::find($validated['gestione_id'] ?? null);
        $pianoConto = $gestione?->pianoConto;
        if ($pianoConto === null) {
            return null;
        }

        $senzaVoci = PianoRate::where('gestione_id', $gestione->id)->whereIn('stato', ['bozza', 'approvato'])->orderBy('id')->get()
            ->filter(fn (PianoRate $p) => $p->tipo !== 'straordinario' && ! $p->eDegliAddebiti()
                && ! DB::table('piano_rate_capitoli')->where('piano_rate_id', $p->id)->exists() && ! $p->eDiSoliSaldi())->values();
        $fermi = $senzaVoci->mapWithKeys(fn (PianoRate $p) => [$p->id => $p->eImmutabile()]);
        $perche = $senzaVoci->mapWithKeys(fn (PianoRate $p) => [$p->id => $p->fraseDaRifare('Il piano «' . $p->nome . '» non si può ricalcolare')]);
        // Si ricalcola ancora, e il ricalcolo gli scrive la riga: altrimenti resterebbe senza voci, e fermerebbe ogni piano nuovo senza una strada.
        $motore = app(\App\Services\CalcoloQuoteService::class);
        $ricalcolabili = $senzaVoci->filter(fn (PianoRate $p) => ! $fermi[$p->id] && $perche[$p->id] === null
            && ($motore->vociDellaRigaVuota($p, $gestione) ?? []) !== [])->values();

        if (! empty($validated['capitoli_config']) || ! empty($validated['capitoli_ids'])) {
            return $ricalcolabili->isEmpty() ? null : $this->fraseRicalcolaliPrima($ricalcolabili);
        }

        $competenzaDelPiano = app(\App\Services\Riparto\CompetenzaDelPiano::class);
        $fermano = $senzaVoci->filter(fn (PianoRate $p) => ! $fermi[$p->id] || $competenzaDelPiano->esercizioDelPiano($p)?->id === (int) $esercizio->id)->values();
        if ($fermano->isNotEmpty()) {
            // I ricalcolabili sono fra quelli che fermano: se sono tutti, la frase è quella del piano con le voci scelte.
            return $fermano->count() === $ricalcolabili->count()
                ? $this->fraseRicalcolaliPrima($ricalcolabili)
                : $this->fraseDeiPianiSenzaVoci($fermano, $perche->all(), $ricalcolabili->isEmpty());
        }

        // Il piano dei saldi non chiede voci: che siano tutte in un altro piano non lo ferma.
        if ($deiSaldi) {
            return null;
        }
        $piani = $this->pianiDelloStessoEsercizio($gestione, $esercizio);
        if (! $pianoConto->conti()->visibili()->whereNull('parent_id')->exists()
            || $this->capitoliOrfani($gestione, $piani->pluck('id')->all())->isNotEmpty()) {
            return null;
        }
        // Una sottovoce libera sotto un capitolo che un altro piano chiede in parte: il piano la prende, e non si rifiuta.
        $inProva = new PianoRate(['gestione_id' => $gestione->id, 'condominio_id' => $gestione->condominio_id, 'esercizio_id' => $esercizio->id, 'tipo' => 'ordinario']);
        $inProva->id = 0;
        if ($this->sottovociLibere($inProva, $gestione, new \Illuminate\Database\Eloquent\Collection())->isNotEmpty()) {
            return null;
        }
        $conLeVoci = DB::table('piano_rate_capitoli')->whereIn('piano_rate_id', $piani->pluck('id')->all())
            ->whereIn('conto_id', $pianoConto->conti()->pluck('id')->all())->distinct()->pluck('piano_rate_id')->map(fn ($id) => (int) $id)->all();

        return \App\Services\CalcoloQuoteService::fraseVociGiaNeiPiani(
            $piani->filter(fn (PianoRate $p) => in_array((int) $p->id, $conLeVoci, true))->values(),
            empty($validated['genera_subito']) ? 'Impossibile creare il piano rate' : 'Impossibile generare il piano rate', $esercizio
        );
    }

    /**
     * Decisione 685 (3): il rifiuto di un piano nuovo, con o senza voci scelte, finché dei piani senza voci della gestione si possono ancora ricalcolare
     * (`rifiutoPerIPianiSenzaVoci`): ricalcolarli prima, poi creare questo.
     *
     * @param  \Illuminate\Support\Collection<int, PianoRate>  $piani
     */
    private function fraseRicalcolaliPrima(\Illuminate\Support\Collection $piani): string
    {
        $uno = $piani->count() === 1;

        // «Con gli stessi importi», non «con le stesse cifre» (rilievo 4 del secondo scettico della tappa 1): la riga scritta chiede le stesse voci con gli
        // stessi importi (`CalcoloQuoteService::vociDellaRigaVuota`), ma il ricalcolo applica le regole di oggi, anche a chi va il pregresso dell'unità
        // (la issue 58), e l'esito lo dice (`GenerateSaldiAction::fraseDelPregressoCambiato`).
        return sprintf('Impossibile creare un piano nuovo finché %s %s non %s voci associate: %s prima (il ricalcolo %s le voci che chiede, con gli stessi importi; '
            . 'se il pregresso di un\'unità va a un\'altra persona, l\'esito del ricalcolo lo dice), poi crea questo piano.',
            $uno ? 'il piano' : 'i piani', SpeseNegativeNelPiano::elenco($piani->map(fn (PianoRate $p) => '«' . $p->nome . '»')->values()->all()),
            $uno ? 'ha' : 'hanno', $uno ? 'ricalcolalo' : 'ricalcolali', $uno ? 'gli scrive' : 'scrive a ognuno');
    }

    /**
     * Il rifiuto della creazione senza voci scelte quando fra i piani senza voci che la fermano ce n'è almeno uno che non si ricalcola
     * (`rifiutoPerIPianiSenzaVoci`), con la strada per ognuno: ricalcolarlo (il ricalcolo gli scrive le voci che chiede), o, se il suo ricalcolo si rifiuta
     * (`PianoRate::fraseDaRifare`: la gestione è usata in più esercizi), eliminarlo e crearlo di nuovo, e dopo la prima frase il perché e la strada
     * precisa, come li dice «Ricalcola» (decisione 192.1). «Oppure scegli le voci di questo piano» solo se nessun piano senza voci si ricalcola ancora:
     * altrimenti anche il piano con le voci scelte si ferma (decisione 685 (3)).
     *
     * @param  \Illuminate\Support\Collection<int, PianoRate>  $senzaVoci
     * @param  array<int, string|null>  $perche  `fraseDaRifare` di ogni piano, per id
     */
    private function fraseDeiPianiSenzaVoci(\Illuminate\Support\Collection $senzaVoci, array $perche, bool $conLeVociScelte): string
    {
        $nomi = fn (\Illuminate\Support\Collection $piani) => ($piani->count() > 1 ? 'i piani ' : 'il piano ')
            . SpeseNegativeNelPiano::elenco($piani->map(fn (PianoRate $p) => '«' . $p->nome . '»')->values()->all());
        $daRicalcolare = $senzaVoci->filter(fn (PianoRate $p) => $perche[$p->id] === null)->values();
        $daRifare = $senzaVoci->filter(fn (PianoRate $p) => $perche[$p->id] !== null)->values();

        $ricalcola = fn (bool $soli) => ($soli ? ($daRicalcolare->count() > 1 ? 'ricalcolali' : 'ricalcolalo') : 'ricalcola ' . $nomi($daRicalcolare))
            . ' (il ricalcolo ' . ($daRicalcolare->count() > 1 ? 'scrive a ognuno' : 'gli scrive') . ' le voci che chiede)';
        $rifai = fn (bool $soli) => ($soli ? ($daRifare->count() > 1 ? 'eliminali e creali' : 'eliminalo e crealo') : 'elimina ' . $nomi($daRifare)
            . ($daRifare->count() > 1 ? ' e creali' : ' e crealo')) . ' di nuovo scegliendo le voci';
        $strada = match (true) {
            $daRifare->isEmpty() => $ricalcola(true),
            $daRicalcolare->isEmpty() => $rifai(true),
            default => $ricalcola(false) . ' ed ' . $rifai(false),
        };

        return sprintf('Impossibile creare un piano senza scegliere le voci finché %s non %s voci associate: %s%s.',
            $nomi($senzaVoci), $senzaVoci->count() > 1 ? 'hanno' : 'ha', $strada, $conLeVociScelte ? ', oppure scegli le voci di questo piano' : '')
            . $daRifare->map(fn (PianoRate $p) => ' ' . $perche[$p->id])->implode('');
    }

    /**
     * Coda 438, decisione 183.2: i piani della gestione che chiedono le voci (`PianoRate::chiedeLeVoci`), in bozza o approvati, dello stesso esercizio della
     * pagina (`CompetenzaDelPiano::esercizioDelPiano`), in ordine di creazione; senza il piano `$tranne`, quello appena creato. Per la stagione a cavallo e per
     * la straordinaria anche quelli degli altri loro esercizi (`CoperturaPerEsercizio::eserciziDeiPiani`, Coda 1366).
     *
     * @return \Illuminate\Support\Collection<int, PianoRate>
     */
    private function pianiDelloStessoEsercizio(Gestione $gestione, Esercizio $esercizio, ?int $tranne = null): \Illuminate\Support\Collection
    {
        $esercizi = \App\Services\Gestionale\Esercizi\CoperturaPerEsercizio::eserciziDeiPiani($gestione, $esercizio);

        return PianoRate::where('gestione_id', $gestione->id)->whereIn('stato', ['bozza', 'approvato'])
            ->when($tranne !== null, fn ($q) => $q->where('id', '!=', $tranne))->orderBy('id')->get()
            ->filter(fn (PianoRate $p) => $p->chiedeLeVoci() && \App\Services\Gestionale\Esercizi\CoperturaPerEsercizio::conta($p, $esercizi))
            ->values();
    }

    /**
     * Le sottovoci libere che il piano creato senza voci prende sotto un capitolo che un altro piano dell'esercizio chiede in parte: le voci che il motore
     * prende senza righe (`CalcoloQuoteService::vociDellaRigaVuota`), senza le radici libere per intero (`capitoliOrfani`, che la creazione scrive già)
     * e le loro sottovoci. Vuota se la riga non si può scrivere uguale (un capitolo con un importo suo e una sottovoce presa): allora resta fuori, com'era.
     *
     * @param  \Illuminate\Database\Eloquent\Collection<int, \App\Models\Gestionale\Conto>  $orfani
     * @return \Illuminate\Support\Collection<int, \App\Models\Gestionale\Conto>
     */
    private function sottovociLibere(PianoRate $pianoRate, Gestione $gestione, \Illuminate\Database\Eloquent\Collection $orfani): \Illuminate\Support\Collection
    {
        $ids = app(\App\Services\CalcoloQuoteService::class)->vociDellaRigaVuota($pianoRate, $gestione) ?? [];
        $giaScritte = $orfani->flatMap(fn ($c) => [(int) $c->id, ...$c->sottoconti->pluck('id')->map(fn ($id) => (int) $id)->all()])->all();
        $restano = array_values(array_diff(array_map('intval', $ids), $giaScritte));

        return $restano === [] ? collect() : \App\Models\Gestionale\Conto::whereIn('id', $restano)->whereNotNull('parent_id')->orderBy('id')->get();
    }

    /**
     * Coda 438, decisione 183.2: le voci radice visibili della gestione che nessun piano dato ha nella sua riga, né loro né le loro sottovoci, con le
     * sottovoci visibili caricate: le voci che un piano creato senza sceglierle prende.
     *
     * @param  list<int>  $piani
     */
    private function capitoliOrfani(Gestione $gestione, array $piani): \Illuminate\Database\Eloquent\Collection
    {
        return $gestione->pianoConto->conti()
            ->visibili()
            ->whereNull('parent_id')
            ->where(function ($q) use ($piani) {
                // Il padre stesso non deve essere in un piano attivo dell'esercizio (caso padre=foglia)
                $q->whereDoesntHave('pianiRate', fn($q2) => $q2->whereIn('piani_rate.id', $piani))
                // E nessuno dei suoi sottoconti deve essere in un piano attivo dell'esercizio (caso snapshot)
                ->whereDoesntHave('sottoconti', fn($sub) =>
                    $sub->whereHas('pianiRate', fn($q2) => $q2->whereIn('piani_rate.id', $piani))
                );
            })
            ->with(['sottoconti' => fn($q) => $q->visibili()])
            ->get();
    }

    /**
     * Mostra i dettagli di un singolo Piano Rate.
     * Carica tutte le relazioni necessarie (rate, quote, anagrafiche, immobili) e calcola
     * la copertura del budget (capitoli orfani) e la disponibilità per lo "sposta spesa".
     *
     * @param Condominio $condominio Il condominio corrente
     * @param Esercizio $esercizio L'esercizio contabile corrente
     * @param PianoRate $pianoRate L'entità del piano rate da visualizzare
     * @return Response Renderizzazione del componente Vue di dettaglio
     */
    public function show(Condominio $condominio, Esercizio $esercizio, PianoRate $pianoRate): Response|RedirectResponse
    {
        // Il binding risolve il piano per id, senza guardare il condominio dell'indirizzo.
        abort_unless((int) $pianoRate->condominio_id === (int) $condominio->id, 404);
        // Il piano si legge nel suo esercizio: lo speso, il già versato e i collegamenti della pagina sono di quell'anno.
        $delPiano = app(\App\Services\Riparto\CompetenzaDelPiano::class)->esercizioDelPiano($pianoRate);
        if ($delPiano !== null && $delPiano->id !== $esercizio->id && (int) $delPiano->condominio_id === (int) $condominio->id) {
            return redirect()->route('admin.gestionale.esercizi.piani-rate.show', [$condominio, $delPiano, $pianoRate]);
        }

        // --- [MODIFICA 1: Aggiunto fattureStraordinarie.fornitore al load] ---
        $pianoRate->load([
            'rate.rateQuote.anagrafica', 
            'rate.rateQuote.immobile', 
            'gestione.pianoConto', 
            'capitoli.sottoconti',
            'fattureStraordinarie.fornitore', 
            'budgetMovements.sourceConto',
            'budgetMovements.destinationConto',
            // Lo storico mostra solo il nome di chi ha spostato la spesa: l'utente intero porterebbe al browser anche i campi della verifica in due passaggi.
            'budgetMovements.user:id,name'
        ]);
        // Il piano di un esercizio fotografato mostra il preventivo di quell'esercizio (decisione 1122).
        \App\Services\Gestionale\ImportoDellaVoce::sulPiano($pianoRate);

        // Calcolo voci di bilancio non coperte da questo (o altri) piani rate attivi. Il piano straordinario chiede le fatture collegate e non le voci:
        // lì «Sincronizza» non ne può aggiungere, e la pagina offre solo «Ricalcola».
        $orfani = [];
        if ($pianoRate->gestione && $pianoRate->tipo !== 'straordinario') {
            $coverageService = app(BudgetCoverageService::class);
            
            // 1. Recupero Veloce Fatturato e Virtuale
            // Speso reale dal libro giornale: include regolazioni immediate e
            // fatture pregresse, e scarta da sé le spese ad personam.
            $fatturatoMap = \App\Services\Gestionale\Esercizi\CoperturaPerEsercizio::speso($pianoRate->gestione, $esercizio);

            $fattureSforo = DB::table('righe_fattura')
                ->join('fatture_passive', 'righe_fattura.fattura_passiva_id', '=', 'fatture_passive.id')
                ->whereIn('fatture_passive.esercizio_id', array_column(\App\Services\Gestionale\Esercizi\CoperturaPerEsercizio::eserciziDelloSpeso($pianoRate->gestione, $esercizio), 'id'))
                ->where(\App\Models\Gestionale\FatturaPassiva::condizioneSforoPerLaCopertura()) // Coda 1014: anche lo sforo ordinario
                ->whereNull('righe_fattura.immobile_id')
                ->select('righe_fattura.conto_id', 'righe_fattura.is_sopravvenienza', 'fatture_passive.dati_extra', 'righe_fattura.importo_imponibile', 'righe_fattura.importo_iva')->get();

            $coperturaVirtualeMap = [];
            foreach ($fattureSforo as $row) {
                $datiExtra = is_string($row->dati_extra) ? json_decode($row->dati_extra, true) : (array) $row->dati_extra;
                $strat = \App\Models\Gestionale\FatturaPassiva::strategiaDellaRigaInSforo($datiExtra, (bool) $row->is_sopravvenienza);
                if (in_array($strat, ['conguaglio_fine_anno', 'fondo_riserva'])) {
                    $coperturaVirtualeMap[(int)$row->conto_id] = ($coperturaVirtualeMap[(int)$row->conto_id] ?? 0) + abs((int)$row->importo_imponibile + (int)$row->importo_iva);
                }
            }

            // 2. Usiamo la nuova intelligenza!
            // Il pianificato come nel selettore (`FetchCapitoliPerGestioneController`, Coda 438): l'ordinaria conta i piani del suo esercizio, così
            // nel piano del nuovo una voce non risulta coperta dal piano dell'anno prima; la straordinaria che continua tiene i piani degli anni prima,
            // perché il suo preventivo è quello dei lavori, che attraversa gli anni (decisione 1147; 1.13.0-beta.2). Così la stagione a cavallo (Coda 1366).
            $report = $coverageService->analyze($pianoRate->gestione, $fatturatoMap, $coperturaVirtualeMap,
                \App\Services\Gestionale\Esercizi\CoperturaPerEsercizio::eserciziDeiPiani($pianoRate->gestione, $esercizio), (int) $esercizio->id);

            // ⚠️ Beta.73: quali voci hanno ancora un residuo aperto da "Sposta spesa", in
            // qualunque piano rate di QUESTA gestione e di QUESTO esercizio — non solo questo piano.
            // Saldo netto, non semplice presenza: una voce stornata per intero non deve portare
            // l'etichetta, o direbbe che Sposta Spesa l'ha lasciata scoperta quando non è più vero
            // (trovato in Fase 1-bis, verificando che lo storno chiudesse davvero il cerchio).
            // Per esercizio (1159, con la competenza del piano come la Coda 438): la gestione ordinaria
            // che continua nel nuovo esercizio ha anche il piano dell'anno prima, e uno spostamento
            // fatto lì non lascia scoperta la voce nel piano del nuovo.
            $competenza = app(\App\Services\Riparto\CompetenzaDelPiano::class);
            $pianiRateIds = $pianoRate->gestione->pianiRate()->get()
                ->filter(fn ($piano) => (int) ($competenza->esercizioDelPiano($piano)?->id ?? 0) === (int) $esercizio->id)->pluck('id');
            $ceduto = BudgetMovement::whereIn('piano_rate_id', $pianiRateIds)
                ->selectRaw('source_conto_id, SUM(amount) as tot')
                ->groupBy('source_conto_id')
                ->pluck('tot', 'source_conto_id');
            $ricevuto = BudgetMovement::whereIn('piano_rate_id', $pianiRateIds)
                ->selectRaw('destination_conto_id, SUM(amount) as tot')
                ->groupBy('destination_conto_id')
                ->pluck('tot', 'destination_conto_id');
            $vociDaSpostaSpesa = [];
            foreach ($ceduto as $contoId => $totCeduto) {
                if (((int) $totCeduto - (int) ($ricevuto[$contoId] ?? 0)) > 0) {
                    $vociDaSpostaSpesa[(int) $contoId] = true;
                }
            }

            // 3. Estraiamo solo quelli che hanno davvero bisogno di soldi
            $orfani = collect($coverageService->getCapitoliFinanziabili($report, $vociDaSpostaSpesa))
                ->map(fn($item) => [
                    'id'               => $item['id'],
                    'nome'             => $item['padre'] ? "— " . $item['nome'] : $item['nome'],
                    'importo'          => $item['importo_suggerito'],
                    'da_sposta_spesa'  => $item['da_sposta_spesa'], 
                ])->values()->toArray();
        }
        
        $coperturaData = [
            'scoperto_count' => count($orfani), 
            'orfani' => $orfani
        ];

        // 1. Troviamo gli ID delle rate di questo piano che sono state emesse ma "nascoste"
        $rateNascosteIds = Evento::where('meta->type', 'scadenza_rata_condomino')
            ->where('meta->context->piano_rate_id', $pianoRate->id)
            ->where('visibility', VisibilityStatus::HIDDEN->value)
            ->get()
            ->pluck('meta.context.rata_id')
            ->map(fn($id) => (int) $id)
            ->unique()
            ->toArray();

        // 2. Estrazione delle sole scadenze (Rate pure) per la timeline
        $ratePure = $pianoRate->rate()
            ->orderBy('numero_rata')
            ->get()
            ->map(function ($rata) use ($rateNascosteIds) {
                $isEmessa = $rata->rateQuote()->whereNotNull('scrittura_contabile_id')->exists();
                $isPublished = $isEmessa ? !in_array($rata->id, $rateNascosteIds) : false;

                return [
                    'id' => $rata->id, 
                    'numero_rata' => $rata->numero_rata, 
                    'is_emessa' => $isEmessa, 
                    'is_published' => $isPublished, 
                    'totale_rata' => MoneyHelper::fromCents($rata->importo_totale)
                ];
            });

        // Nel piano straordinario le voci del piano sono le fatture: «Sposta spesa» lavora sulle righe di `piano_rate_capitoli`, che lì non ci sono, e non si
        // offre (il server lo rifiuta: `BudgetMovementController::store`). Nell'ordinario il tipo è quello del segno con cui il motore distribuisce la voce:
        // il modale offre come destinazione solo le voci dello stesso tipo, e un capitolo con spese ed entrate insieme non si sposta. Una voce che l'avviso
        // della spesa negativa nomina, e il capitolo che la ripartisce, non si offrono: il server le rifiuta come sorgente.
        $straordinario = $pianoRate->tipo === 'straordinario';
        $sources = $straordinario ? [] : app(BudgetMovementService::class)->sorgentiPerLaPagina($pianoRate);

        $destinations = [];
        $avvisoRigheSovrapposte = null;
        $pianoContoId = $pianoRate->gestione->pianoConto?->id;

        if ($pianoContoId) {
            $destinations = $straordinario ? [] : app(BudgetMovementService::class)->destinazioniPerLaPagina($pianoRate, $pianoContoId);
            $avvisoRigheSovrapposte = app(BudgetMovementService::class)->avvisoRigheSovrapposte($pianoRate, $pianoContoId);
        } else {
            Log::warning("Sposta Spesa: Nessun Piano Conto trovato per la gestione {$pianoRate->gestione_id}");
        }

        $atteso = $this->pianoRateQuoteService->totaleAttesoCents($pianoRate);
        $generato = $this->pianoRateQuoteService->totalePuroGeneratoCents($pianoRate);
        $allineamento = [
            'stato'                   => $this->pianoRateQuoteService->statoAllineamento($pianoRate),
            'atteso_cents'            => $atteso,
            'generato_cents'          => $generato,
            'scarto_cents'            => $atteso - $generato,
            'scarto_registrato_cents' => $this->pianoRateQuoteService->scartoRegistratoCents($pianoRate),
        ];

        return Inertia::render('gestionale/pianiRate/PianiRateShow', [
            'condominio' => $condominio,
            'esercizio' => $esercizio, 
            'pianoRate' => (new PianoRateResource($pianoRate))->conQuoteNonAssegnate(),
            'ratePure' => $ratePure, 
            'quotePerAnagrafica' => $this->pianoRateQuoteService->quotePerAnagrafica($pianoRate),
            'quotePerImmobile' => $this->pianoRateQuoteService->quotePerImmobile($pianoRate),
            // Il verdetto sull'allineamento arriva dal server, calcolato dallo **stesso** metodo
            // che usa il cruscotto: fino all'11/08/2026 le due schermate se lo calcolavano da
            // sole, con metodi e tolleranze diverse, e potevano contraddirsi.
            'disallineato' => $allineamento['stato'] === PianoRateQuoteService::DISALLINEATO,
            // Coda 414: lo stato a tre valori (allineato, quota aperta, disallineato) con le cifre che lo spiegano, in centesimi. Lo scarto
            // registrato è null se il piano non ha quote non assegnate registrate, o se le voci registrate non lo spiegano.
            'allineamento' => $allineamento,
            // Verifica a video della .42 (punto 8): il pulsante del ricalcolo dice la ragione vera per cui il piano è fermo, con il
            // rimedio — anche il conguaglio di un passaggio, che il calcolo della pagina (incassi, emissioni) non vede. Le ragioni, i
            // passaggi del conguaglio (sotto l'ultima ragione) e i rimedi uno per voce: l'avviso li mette in elenco, perché in una
            // frase sola erano un blocco.
            'fermo_del_piano' => $pianoRate->fermoPerLaPagina(),
            // Il piano di un anno che non è in corso (decisione 1117), con la frase del rifiuto: la pagina non suggerisce «Ricalcola», l'approvazione né
            // l'eliminazione, che il server rifiuta (la (l), (m) e (n) della prova insieme della 1.13.0-beta.2). Null nell'anno in corso.
            'piano_dell_anno_fermo' => $pianoRate->fraseDellEsercizio(),
            // Una voce di spesa con l'importo negativo il motore la addebita in positivo: l'avviso c'è in ogni stato del piano, anche quando le vie
            // per correggerlo rifiutano già (rate emesse, incassi, un passaggio che l'ha conguagliato). Non è una ragione del fermo: non spegne niente.
            'avviso_spesa_negativa' => app(AvvisoSpeseNegative::class)->perLaPagina($pianoRate),
            // Un capitolo che ha la sua riga insieme a quelle dei suoi sottoconti: il motore le salta, e il piano chiede più di quanto ripartisce. Dice come uscirne.
            'avviso_righe_sovrapposte' => $avvisoRigheSovrapposte,
            // Il già versato di una voce tolto da più piani più di una volta (piani generati prima che il motore togliesse solo quello che resta): chi ha la
            // parte che nessun piano chiede, e i piani con quanto ne hanno tolto e quanto ne toglierebbe questo piano ricalcolato. «Ricalcola» solo in bozza.
            'gia_versato_tolto_piu_volte' => ($voci = \App\Services\Riparto\QuotaDellaChiamata::toltoPiuVolte($pianoRate)) === [] ? null : [
                'voci' => $voci,
                'stato' => \App\Services\Gestionale\PianiCheCambiano::statoDi($pianoRate),
            ],
            // Un capitolo che i piani attivi dell'esercizio, questo compreso, chiedono più di quanto vale (la sua parte e le sue sottovoci): i piani creati
            // prima che il tetto guardasse il capitolo intero. In sola lettura: il programma non cambia niente.
            'capitoli_oltre_il_valore' => app(\App\Services\Gestionale\TettoSulleVoci::class)->capitoliOltreIlValore($pianoRate, $delPiano ?? $esercizio) ?: null,
            // Il piano deve seguire un passaggio di proprietà registrato o annullato dopo il suo calcolo: la frase che lo dice prima di un movimento, e le
            // unità, per lo storico.
            'passaggio_da_seguire' => $this->passaggioDaSeguire($pianoRate),
            'needsMigration' => false, 
            'copertura' => $coperturaData,
            'sources' => $sources,
            'destinations' => $destinations,
            // Da quale menu di «Sposta spesa» il server ha tolto delle voci di spesa scritte con il meno: il modale lo dice solo lì.
            'spese_negative_fuori_dai_menu' => app(BudgetMovementService::class)->speseNegativeFuoriDaiMenu($pianoRate, $pianoContoId),
            'has_unpublished_rates' => Evento::where('meta->type', 'scadenza_rata_condomino')
                ->where('meta->context->piano_rate_id', $pianoRate->id)
                ->where('meta->is_emitted', true)        
                ->where('meta->is_published', false)     
                ->exists(),
            // Il piano degli addebiti a singole persone: la pagina non offre le azioni del riparto (generare, ricalcolare, approvare, emettere).
            'degli_addebiti' => $pianoRate->eDegliAddebiti() ? ['frase' => $pianoRate->rifiutoDegliAddebiti()] : null,
            // La delibera del piano (§1.4 del progetto delle assemblee, R1): quella collegata, la differenza fra la sua data e quella del piano emesso, e
            // per il piano d'urgenza il riferimento all'assemblea.
            'delibera_del_piano' => $this->deliberaDelPiano($pianoRate),
            // Il fondo speciale dei lavori (decisione 622 (2)): quanto chiedono i piani della delibera contro i lavori deliberati, con le parole della legge;
            // non blocca, e sparisce quando i piani arrivano ai lavori. Con «Vede le assemblee».
            'fondo_speciale' => \App\Services\Assemblee\Seguito\FondoSpecialeDelPiano::perLaPagina($pianoRate, request()->user()),
            // Coda 688: il piano d'urgenza lo ricorda in testa, con il giorno dei lavori, il motivo e la prima assemblea.
            'urgenza_del_piano' => \App\Services\Riparto\GiornoDellUrgenza::perLaPagina($pianoRate, request()->user()),
            'usufrutti_con_l_ordinaria_al_nudo' => app(\App\Services\Subentro\UsufruttiConLOrdinariaAlNudo::class)->perLaPagina($pianoRate),
            // La riga «Esercizio: 2026 · Cambia»: gli esercizi aperti della gestione del piano, o la frase che dice perché non si cambia.
            'cambio_esercizio' => $this->cambioDellEsercizio($pianoRate),
            // Coda 1009: il piano rimasto nell'anno vecchio che con il preventivo del nuovo si dividerebbe in altro modo (null se non c'è niente da proporre).
            'ridivisione' => app(\App\Services\Gestionale\RidivisioneDelPiano::class)->lettura($pianoRate),
            // Le quote non assegnate che si possono addebitare a una persona (quelle di un'unità), con quanto è già addebitato e quanto resta.
            'addebiti_delle_quote' => $pianoRate->eDegliAddebiti() ? [] : array_map(fn (array $v) => [
                'chiave' => (string) ($v['chiave'] ?? ''), 'immobile_id' => $v['immobile_id'] ?? null, 'immobile_nome' => $v['immobile_nome'] ?? null,
                'conto_nome' => $v['conto_nome'] ?? null, 'addebitabile' => (bool) $v['addebitabile'], 'addebitato_cents' => (int) $v['addebitato_cents'],
                'resta_cents' => (int) $v['resta_cents'],
            ], app(\App\Services\Gestionale\Addebiti\AddebitiIndividuali::class)->quoteDaAddebitare($pianoRate)),
        ]);
    }

    /**
     * Il riquadro in testa alla pagina del piano che deve seguire un passaggio di proprietà (registrato, o annullato, dopo il calcolo delle sue quote):
     * la frase che i rifiuti dell'incasso e del rimborso già dicono (`PianoRate::fraseRicalcolaPrima`), e le unità dei passaggi, per aprirne lo storico.
     * Null se il piano non ne ha da seguire (o ha rate emesse: lì la strada è un'altra).
     *
     * @return array{frase: string, unita: list<array{id: int, nome: string}>}|null
     */
    private function passaggioDaSeguire(PianoRate $pianoRate): ?array
    {
        if ($pianoRate->eDegliAddebiti()) {
            return null;
        }
        $frase = $pianoRate->fraseRicalcolaPrima(['un movimento', 'il movimento']);
        if ($frase === null) {
            return null;
        }
        $unita = collect($pianoRate->passaggiDaSeguire())->map(fn ($p) => $p->immobile)->filter()->unique('id')
            ->map(fn ($i) => ['id' => (int) $i->id, 'nome' => (string) ($i->nome ?? '')])->values()->all();

        return ['frase' => $frase, 'unita' => $unita];
    }

    /**
     * Le righe dell'elenco con `differenza_delibera` («La delibera è del 22/10/2026, il piano dice 20/10/2026») per i piani legati a una delibera di un altro
     * giorno: una lettura sola dei collegamenti della pagina. Senza «Vede le assemblee» la riga resta com'è.
     *
     * @param array<int, array<string, mixed>> $righe
     * @param \Illuminate\Support\Collection<int, PianoRate> $piani i piani del paginatore, letti prima che la risorsa ne prenda il posto
     * @return array<int, array<string, mixed>>
     */
    private function conLaDifferenzaDellaDelibera(array $righe, \Illuminate\Support\Collection $piani): array
    {
        if (! \App\Services\Assemblee\AccessoAlleAssemblee::vede(request()->user()) || $piani->isEmpty()) {
            return $righe;
        }
        $giorni = DB::table('delibere_collegamenti')->join('delibere', 'delibere.id', '=', 'delibere_collegamenti.delibera_id')
            ->where('delibere_collegamenti.oggetto_tipo', 'piano_rate')->where('delibere_collegamenti.ruolo', \App\Enums\Assemblee\RuoloCollegamento::DELIBERA->value)
            ->whereIn('delibere_collegamenti.oggetto_id', $piani->pluck('id'))->pluck('delibere.deliberata_il', 'delibere_collegamenti.oggetto_id');
        $perId = $piani->keyBy(fn (PianoRate $p) => (int) $p->id);

        return array_map(function (array $riga) use ($giorni, $perId) {
            $piano = $perId[$riga['id'] ?? 0] ?? null;
            $delibera = $giorni[$riga['id'] ?? 0] ?? null;
            $nelPiano = $piano?->data_delibera_assemblea?->toDateString();
            $giorno = $delibera === null ? null : \Carbon\CarbonImmutable::parse((string) $delibera)->toDateString();
            $riga['differenza_delibera'] = $giorno !== null && $nelPiano !== null && $giorno !== $nelPiano
                ? 'La delibera è del ' . \Carbon\CarbonImmutable::parse($giorno)->format('d/m/Y') . ', il piano dice ' . \Carbon\CarbonImmutable::parse($nelPiano)->format('d/m/Y')
                : null;

            return $riga;
        }, $righe);
    }

    /**
     * La delibera del piano per la pagina (R1, scena 3 della bozza di «Scegli la delibera»): la delibera collegata nella forma del menu, la frase della
     * differenza quando il piano dice un'altra data («La delibera è del 22/10/2026, il piano dice 20/10/2026»), la nota del collegamento, se il piano è
     * emesso; per il piano d'urgenza il riferimento all'assemblea (ruolo `riferimento`). Senza «Vede le assemblee» la pagina riceve solo le date scritte.
     *
     * @return array<string, mixed>
     */
    private function deliberaDelPiano(PianoRate $pianoRate): array
    {
        $utente = request()->user();
        $vede = \App\Services\Assemblee\AccessoAlleAssemblee::vede($utente);
        $riga = function (string $ruolo) use ($pianoRate): ?array {
            $d = \App\Services\Assemblee\CollegamentiDelleDelibere::delibera($pianoRate, $ruolo);
            if ($d === null) {
                return null;
            }
            [$si, $perche] = \App\Services\Assemblee\DelibereDelCondominio::siSceglie($d, $ruolo);
            $nota = DB::table('delibere_collegamenti')->where('oggetto_tipo', 'piano_rate')->where('oggetto_id', $pianoRate->id)->where('ruolo', $ruolo)->value('nota');

            return \App\Services\Assemblee\DelibereDelCondominio::riga($d, $si, $perche) + ['nota' => $nota];
        };
        $delibera = $vede ? $riga(\App\Enums\Assemblee\RuoloCollegamento::DELIBERA->value) : null;
        $nelPiano = $pianoRate->data_delibera_assemblea?->toDateString();
        $differenza = $delibera !== null && $nelPiano !== null && $delibera['deliberata_il'] !== null && $delibera['deliberata_il'] !== $nelPiano
            ? 'La delibera è del ' . \Carbon\CarbonImmutable::parse($delibera['deliberata_il'])->format('d/m/Y') . ', il piano dice '
                . \Carbon\CarbonImmutable::parse($nelPiano)->format('d/m/Y')
            : null;

        return [
            'vede' => $vede,
            'gestisce' => \App\Services\Assemblee\AccessoAlleAssemblee::gestisce($utente),
            'emesso' => $pianoRate->eImmutabile(),
            'delibera' => $delibera,
            'differenza' => $differenza,
            'riferimento' => $vede && $pianoRate->tipo_autorizzazione === 'urgenza' ? $riga(\App\Enums\Assemblee\RuoloCollegamento::RIFERIMENTO->value) : null,
        ];
    }

    /**
     * Aggiorna lo stato di approvazione del Piano Rate.
     * Cambiare lo stato dispatcha l'evento 'PianoRateStatusUpdated', che viene 
     * intercettato dai Listener per aggiungere (se approvato) o rimuovere (se in bozza) gli eventi nello scadenziario generale.
     *
     * @param Request $request Richiesta contenente il booleano 'approvato'
     * @param Condominio $condominio Il condominio corrente
     * @param Esercizio $esercizio L'esercizio contabile corrente
     * @param PianoRate $pianoRate Il piano rate da aggiornare
     * @return RedirectResponse Risposta con messaggio flash di successo
     */
    /**
     * Aggiorna lo stato di approvazione del Piano Rate e salva i dati della delibera.
     * Cambiare lo stato dispatcha l'evento 'PianoRateStatusUpdated', che viene 
     * intercettato dai Listener per aggiungere o rimuovere gli eventi nello scadenziario.
     *
     * @param Request $request
     * @param Condominio $condominio
     * @param Esercizio $esercizio
     * @param PianoRate $pianoRate
     * @return RedirectResponse
     */
    /**
     * Cambia l'esercizio di un piano nato nell'esercizio sbagliato («Esercizio: 2026 · Cambia» nella pagina del piano). Solo per un piano senza rate emesse,
     * senza incassi e senza il conguaglio di un passaggio, che non è il piano degli addebiti, fra gli esercizi aperti della sua gestione: un piano emesso
     * sposterebbe il già versato e il giornale, e si rifà. Le rate già generate non cambiano da sole: la frase dice di ricalcolarlo, e il ricalcolo toglie
     * il già versato dell'esercizio nuovo.
     */
    public function updateEsercizio(Request $request, Condominio $condominio, Esercizio $esercizio, PianoRate $pianoRate): RedirectResponse
    {
        // Il binding risolve il piano per id, senza guardare il condominio dell'indirizzo.
        abort_unless((int) $pianoRate->condominio_id === (int) $condominio->id, 404);
        $cambio = $this->cambioDellEsercizio($pianoRate);
        if ($cambio['fermo'] !== null) {
            return back()->with($this->flashError($cambio['fermo']));
        }
        $verso = Esercizio::query()->where('condominio_id', $condominio->id)->find((int) $request->input('esercizio_id'));
        if ($verso !== null && ! $verso->inCorso() && (int) $verso->id !== (int) ($cambio['attuale']['id'] ?? 0)) {
            // Sotto il campo, come l'esercizio che non è fra le scelte: la frase dice perché.
            throw \Illuminate\Validation\ValidationException::withMessages(['esercizio_id' => 'Il piano non si sposta nell\'esercizio ' . $verso->nomeEStato() . ': i piani stanno nell\'anno in corso.']);
        }
        $request->validate(['esercizio_id' => ['required', 'integer', Rule::in(array_column($cambio['scelte'], 'id'))]],
            ['esercizio_id.required' => 'Scegli l\'esercizio del piano.', 'esercizio_id.in' => 'Scegli un esercizio aperto della gestione del piano, diverso da quello di oggi.']);
        $nuovo = Esercizio::findOrFail((int) $request->input('esercizio_id'));
        $prima = (string) ($cambio['attuale']['nome'] ?? '');
        $esercizioDiPrima = isset($cambio['attuale']['id']) ? Esercizio::find($cambio['attuale']['id']) : null;
        $partenzaDiPrima = $pianoRate->dataPartenzaCalendario()?->toDateString();

        $gesto = \App\Services\RegistroModifiche\Gesto::sulModello($pianoRate)
            ->riepilogo('Piano rate «' . $pianoRate->nome . '» spostato dall\'esercizio «' . $prima . '» all\'esercizio «' . $nuovo->nome . '»');
        // Il tetto sulle voci nell'esercizio di arrivo, dopo lo spostamento e nella sua transazione: se un'altra voce lo sfora, niente resta scritto.
        try {
            DB::transaction(function () use ($gesto, $pianoRate, $nuovo, $esercizioDiPrima) {
                RegistroModifiche::durante($gesto, function () use ($pianoRate, $nuovo) {
                    $pianoRate->esercizio_id = $nuovo->id;
                    $pianoRate->save();
                });
                if (($perche = $this->sforoNellEsercizio($pianoRate, $nuovo, $esercizioDiPrima, $solo)) !== null) {
                    throw new \DomainException('Il piano «' . $pianoRate->nome . '» non passa all\'esercizio «' . $nuovo->nome . '»: ' . $perche
                        . ($solo ? ' Lascialo nel suo esercizio: lì la spesa registrata copre quello che chiede.'
                            : ' Lascialo nel suo esercizio, o togli la voce da uno dei due piani prima di spostarlo.'));
                }
            });
        } catch (\DomainException $e) {
            $pianoRate->refresh();

            return back()->with($this->flashError($e->getMessage()));
        }

        $conRate = $pianoRate->rate()->exists();
        // Senza una «Prima scadenza» scelta il calendario segue anche l'esercizio (Coda 1235): «Ricalcola» dà altre date, e la frase lo dice.
        $partenza = $pianoRate->dataPartenzaCalendario();
        $cambiaPartenza = $partenza !== null && $partenza->toDateString() !== $partenzaDiPrima;

        return redirect()->route('admin.gestionale.esercizi.piani-rate.show', [$condominio, $nuovo, $pianoRate])->with($this->flashSuccess(
            'Il piano «' . $pianoRate->nome . '» ora è dell\'esercizio «' . $nuovo->nome . '».'
            . ($conRate ? ' Le rate sono state calcolate con l\'esercizio di prima: ricalcola il piano, così toglie il già versato di questo esercizio'
                . ($cambiaPartenza ? ' e le scadenze ripartono dal ' . $partenza->format('d/m/Y') . '.'
                    : '. Le scadenze delle rate restano quelle del piano: se servono altre date, rifallo.') : '')));
    }

    /**
     * Perché il piano, nell'esercizio dato, chiederebbe una voce oltre il suo tetto (`TettoSulleVoci::primoSforo`), o null: «la voce «Spese generali» vale
     * € 1.200,00 ed è già chiesta dal piano «Preventivo 2027» (€ 1.200,00), restano € 0,00 da chiedere e questo piano ne chiede € 1.200,00.». Lo legge lo
     * spostamento, dopo aver scritto l'esercizio, e il menu di «Cambia» per ogni esercizio, con il piano in quell'esercizio senza scriverlo. `$prima` è
     * l'esercizio da cui il piano viene; `$solo` dice se a fermarlo è il capitolo che chiede da solo oltre il suo valore («il capitolo «Manutenzione» vale
     * € 1.300,00 e questo piano ne chiede € 5.000,00.»), che nel suo esercizio la spesa registrata copriva.
     */
    private function sforoNellEsercizio(PianoRate $pianoRate, Esercizio $esercizio, ?Esercizio $prima = null, ?bool &$solo = null): ?string
    {
        $solo = false;
        $sforo = app(\App\Services\Gestionale\TettoSulleVoci::class)->primoSforo($pianoRate, $esercizio, null, $prima);
        if ($sforo === null) {
            return null;
        }
        if (($sforo['intero'] ?? false) && $sforo['piani'] === []) {
            $solo = true;

            return \App\Services\Gestionale\TettoSulleVoci::giaChiesta($sforo, false) . ' e questo piano ne chiede ' . \App\Services\Gestionale\TettoSulleVoci::euro($sforo['chiede']) . '.';
        }

        return \App\Services\Gestionale\TettoSulleVoci::giaChiesta($sforo, false) . ', restano ' . \App\Services\Gestionale\TettoSulleVoci::euro($sforo['residuo'])
            . ' da chiedere e questo piano ne chiede ' . \App\Services\Gestionale\TettoSulleVoci::euro($sforo['chiede'])
            . ($sforo['capitolo'] !== null ? ' con il capitolo «' . $sforo['capitolo'] . '»' : '') . '.';
    }

    /**
     * La riga dell'esercizio nella pagina del piano: l'esercizio di oggi, gli esercizi aperti della gestione fra cui spostarlo e, se non si sposta, il perché
     * (`fermo`, con la strada). Senza altri esercizi aperti nella gestione le scelte sono vuote e la pagina non offre «Cambia».
     *
     * @return array{attuale: ?array{id: int, nome: string}, scelte: list<array{id: int, nome: string}>, fermo: ?string}
     */
    private function cambioDellEsercizio(PianoRate $pianoRate): array
    {
        $attuale = app(\App\Services\Riparto\CompetenzaDelPiano::class)->esercizioDelPiano($pianoRate);
        $fermo = match (true) {
            $pianoRate->eDegliAddebiti() => 'Il piano degli addebiti resta nel suo esercizio: ogni addebito è di quell\'anno.',
            Esercizio::statoChiusoAllaScrittura($attuale?->stato) => 'L\'esercizio «' . $attuale->nome . '» è chiuso: il piano resta lì.',
            $pianoRate->rate()->whereHas('rateQuote', fn ($q) => $q->whereNotNull('scrittura_contabile_id'))->exists(),
            $pianoRate->haIncassiRegistrati(),
            $pianoRate->fraseConguagliato('Cambiarne l\'esercizio', 'ricalcola il piano') !== null
                // Un piano di un anno terminato non si elimina (1117): la strada del rifacimento non c'è, il piano resta nel suo anno.
                => $attuale?->terminato() === true
                    ? 'Il piano ha rate emesse, incassi o il conguaglio di un passaggio, e il suo esercizio ' . $attuale->nomeEStato() . ', non lo lascia eliminare: '
                        . 'resta lì, si incassa e si emette, ma non si cambia.'
                    : 'Il piano ha rate emesse, incassi o il conguaglio di un passaggio: non cambia esercizio, si rifà. Annulla prima gli incassi e le emissioni, '
                        . 'poi eliminalo e crealo di nuovo dalla pagina dell\'esercizio giusto.',
            default => $pianoRate->fraseDelConguaglioPortato(),
        };
        $scelte = $pianoRate->gestione === null ? collect() : $pianoRate->gestione->esercizi()->where('esercizi.condominio_id', $pianoRate->condominio_id)
            // Riga P04 (decisione 1117): il piano si sposta solo verso l'esercizio in corso; dal terminato all'in corso sì, verso il terminato no.
            ->where('esercizi.stato', Esercizio::IN_CORSO)->when($attuale !== null, fn ($q) => $q->where('esercizi.id', '!=', $attuale->id))
            ->orderBy('esercizi.data_inizio')->get(['esercizi.id', 'esercizi.nome', 'esercizi.data_inizio', 'esercizi.data_fine', 'esercizi.stato']);

        // Per ogni esercizio, se il piano lì chiederebbe una voce oltre il tetto, il perché (`perche`): il menu lo dice e non lo fa scegliere. Il piano si
        // guarda in quell'esercizio senza scriverlo, su una copia in memoria.
        $perche = function (Esercizio $e) use ($pianoRate, $fermo, $attuale): ?string {
            if ($fermo !== null) {
                return null;
            }
            $la = clone $pianoRate;
            $la->esercizio_id = $e->id;

            return $this->sforoNellEsercizio($la, $e, $attuale);
        };

        return [
            'attuale' => $attuale === null ? null : ['id' => (int) $attuale->id, 'nome' => (string) $attuale->nome],
            'scelte' => $scelte->map(fn ($e) => ['id' => (int) $e->id, 'nome' => (string) $e->nome, 'perche' => $perche($e)])->values()->all(),
            'fermo' => $fermo,
        ];
    }

    public function updateStato(Request $request, Condominio $condominio, Esercizio $esercizio, PianoRate $pianoRate)
    {
        // Il piano degli addebiti nasce approvato senza una delibera, e resta così: una bozza toglierebbe gli addebiti dallo scadenziario.
        if (($rifiuto = $pianoRate->rifiutoDegliAddebiti()) !== null) {
            return back()->with($this->flashError($rifiuto));
        }
        // Decisione 1117: lo stato del piano di un anno terminato, approvato o bloccato non cambia.
        if (($rifiuto = $pianoRate->fraseDellEsercizio()) !== null) {
            return back()->with($this->flashError($rifiuto));
        }

        // La guardia dell'interruttore della pagina, qui: le rate emesse sono chieste ai condòmini, e il piano non torna in bozza con loro a giornale.
        if ($request->has('approvato') && ! $request->boolean('approvato') && $pianoRate->stato === StatoPianoRate::APPROVATO && $pianoRate->haRateEmesse()) {
            return back()->with($this->flashError(self::RIFIUTO_BOZZA_CON_EMISSIONI));
        }

        // Con «Urgenza» (art. 1135 co. 2 c.c.) non c'è una delibera da registrare: la data non si chiede e, se
        // arriva, non si scrive — stessa guardia di `store()` (decisione 12, verifica S6 R2, S8-32). La
        // competenza dello straordinario d'urgenza si dichiara sulle fatture del piano.
        $urgenza = $pianoRate->tipo_autorizzazione === 'urgenza';
        // «Scegli la delibera» al posto del numero del verbale (R1 del progetto delle assemblee): la delibera è del condominio dell'indirizzo (R18), e
        // collegarla è di chi gestisce le assemblee. Con la delibera, «Deliberata il» e il numero del verbale vengono dalla riunione. Con «Urgenza» non si
        // legge: il piano d'urgenza si riferisce all'assemblea con la sua rotta.
        $request->validate(['delibera_id' => 'nullable|integer'], \App\Http\Requests\Gestionale\PianoRate\ParoleDelPiano::messaggi(),
            \App\Http\Requests\Gestionale\PianoRate\ParoleDelPiano::ATTRIBUTI);
        $delibera = null;
        if ($request->filled('delibera_id') && $request->boolean('approvato') && ! $urgenza) {
            \Illuminate\Support\Facades\Gate::allowIf(\App\Services\Assemblee\AccessoAlleAssemblee::gestisce($request->user()), __('errors.403_message'));
            /** @var \App\Models\Assemblee\Delibera $delibera */
            $delibera = \App\Services\Assemblee\SchedaDelCondominio::risolvi($condominio, 'delibera', (int) $request->input('delibera_id'));
            // Il numero del verbale della riunione di quel giorno, quando ne ha uno; senza, resta quello che il piano ha già (scritto a mano prima).
            $request->merge(['data_delibera_assemblea' => $delibera->deliberata_il?->format('Y-m-d'),
                'numero_verbale' => \App\Services\Assemblee\DeliberaInParole::numeroDelVerbale($delibera) ?? $pianoRate->numero_verbale]);
        }
        $validated = $request->validate([
            'approvato'               => 'required|boolean',
            'data_delibera_assemblea' => ['nullable', 'date', Rule::requiredIf(fn () => $request->boolean('approvato') && ! $urgenza)],
            'numero_verbale'          => 'nullable|string|max:50',
            'nota_approvazione'       => 'nullable|string|max:500',
        ], array_merge(\App\Http\Requests\Gestionale\PianoRate\ParoleDelPiano::messaggi(), [
            // Coda 686 (b): la frase dell'approvazione, che non è quella della creazione.
            'data_delibera_assemblea.required' => 'Indica la data della delibera dell\'assemblea che approva il piano.',
        ]), \App\Http\Requests\Gestionale\PianoRate\ParoleDelPiano::ATTRIBUTI);

        // Lo stato, l'audit e il collegamento della delibera: il servizio che chiama anche il seguito delle delibere (le regole sono le stesse).
        $esito = \App\Services\Gestionale\ApprovazioneDelPiano::cambiaStato($pianoRate, (bool) $validated['approvato'],
            $validated['data_delibera_assemblea'] ?? null, $validated['numero_verbale'] ?? null, $validated['nota_approvazione'] ?? null, $delibera,
            $request->user(), $esercizio);
        $differenza = $esito['differenza'];
        $dataCambiata = $esito['data_cambiata'];
        $dataPrecedente = $esito['data_precedente'];
        $validated['data_delibera_assemblea'] = $esito['data'];

        // S8-22: su uno straordinario con quote già generate, cambiare la data della delibera sposta il gradino
        // della competenza (decisione 12) ma le quote restano quelle calcolate con la data di prima. Si accetta
        // la correzione e si dice di ricalcolare; l'emissione lo pretende (EmissioneRateController::store).
        if ($dataCambiata && NaturaGestione::daStringa($pianoRate->gestione?->tipo) === NaturaGestione::Straordinaria && $pianoRate->rate()->exists()) {
            $formato = fn (string $d) => \Carbon\CarbonImmutable::parse($d)->locale('it')->translatedFormat('j F Y');

            return back()->with($this->flashWarning(sprintf(
                'Data della delibera aggiornata dal %s al %s. Le quote già generate sono state calcolate con la data precedente: ricalcola il piano prima di emettere le rate.',
                $formato($dataPrecedente), $formato($validated['data_delibera_assemblea'])
            )));
        }

        if ($differenza !== null) {
            return back()->with($this->flashWarning('Piano approvato e legato alla delibera. ' . $differenza . ': il piano è emesso e la data non cambia da sola.'));
        }

        $messaggio = $validated['approvato']
            ? ($urgenza ? 'Piano approvato. Intervento d\'urgenza: nessuna delibera da registrare, la competenza è quella dichiarata sulle fatture.' : 'Piano approvato e delibera registrata con successo.')
            : 'Piano riportato in bozza. La data della delibera resta registrata; verbale e note dell\'approvazione sono stati azzerati.';

        return back()->with($this->flashSuccess($messaggio));
    }

    /**
     * Endpoint API per il Frontend.
     * Recupera i dettagli analitici dei saldi per una specifica gestione, non ancora bloccati.
     * Identifica il ruolo dell'anagrafica sull'immobile (es. proprietario) per supportare
     * la logica di ripartizione avanzata (Subentri Art. 63) all'interno del form di creazione.
     *
     * @param Condominio $condominio Il condominio corrente
     * @param Esercizio $esercizio L'esercizio contabile
     * @param Gestione $gestione La gestione selezionata nel frontend
     * @return \Illuminate\Http\JsonResponse Un array JSON di Saldi pronti per la modale Vue
     */
    public function fetchSaldiAnalitici(
        Condominio $condominio,
        Esercizio $esercizio,
        Gestione $gestione,
        \App\Actions\PianoRate\GenerateSaldiAction $anteprima
    ) {
        $saldi = Saldo::where('gestione_id', $gestione->id)
            ->where('is_applicato', false)
            // Terzo posto in cui `saldi` veniva letta senza separare le due famiglie che ci
            // convivono (beta.43). Un debito verso fornitore non ha anagrafica né immobile,
            // quindi compariva qui come saldo «solidale» intestato a «Unità Sconosciuta» — e
            // l'amministratore poteva configurargli un riparto manuale che `GenerateSaldiAction`
            // non avrebbe mai applicato, visto che di là il filtro `whereNull('fornitore_id')`
            // c'è da sempre. Stesso filtro, così le due estremità del flusso guardano la stessa
            // lista.
            ->whereNull('fornitore_id')
            // Le righe a zero non entrano mai nella generazione: mostrarle qui
            // farebbe configurare una ripartizione che non verrà mai applicata.
            ->where('saldo_iniziale', '!=', 0)
            ->with(['anagrafica', 'immobile'])
            ->get()
            ->map(function($s) use ($condominio, $gestione, $anteprima) {
                $ruolo = null;
                if ($s->anagrafica_id && $s->immobile_id) {
                    // Nessun filtro su `attivo`, come prima (il saldo può essere di un titolare
                    // cessato); B1 aggiunge solo l'ordine deterministico per quando B2 ammetterà
                    // due periodi della stessa persona sulla stessa unità.
                    $ruolo = app(RisolutoreTitolari::class)->ordinePreferenza(
                        DB::table('anagrafica_immobile')
                            ->where('anagrafica_id', $s->anagrafica_id)
                            ->where('immobile_id', $s->immobile_id)
                    )->value('tipologia');
                }

                return [
                    'id' => $s->id,
                    'anagrafica_id' => $s->anagrafica_id,
                    'tipo' => $s->anagrafica_id ? 'nominale' : 'solidale',
                    'soggetto_nome' => $s->anagrafica_id ? $s->anagrafica->nome : "Unità " . ($s->immobile->nome ?? 'Sconosciuta'),
                    // `etichettaEstesa`: senza interno restava «Posto auto 3 (Int. )», con la parentesi vuota.
                    'immobile_nome' => $s->immobile ? $s->immobile->etichettaEstesa : 'N/D',
                    'ruolo' => $ruolo ?? ($s->anagrafica_id ? 'Anagrafica' : 'Condominio'),
                    'importo' => $s->saldo_iniziale,
                    'is_debito' => $s->saldo_iniziale > 0,
                    'immobile_id' => $s->immobile_id,
                    'esercizio_id' => $s->esercizio_id === null ? null : (int) $s->esercizio_id, // 1106: la card toglie i saldi degli esercizi senza spunta.
                    // L'anteprima del riparto automatico: chi pagherebbe cosa se il piano
                    // venisse generato adesso. Solo per i solidali — un saldo nominale ha già
                    // il suo destinatario e non c'è niente da risolvere. La calcola il server
                    // con le stesse funzioni del generatore, non il frontend: un'anteprima che
                    // ricalcola a modo suo diverge al primo cambio (beta.35).
                    'riparto_previsto' => $s->anagrafica_id
                        ? null
                        : $anteprima->anteprimaSolidale($s, $gestione),
                ];
            });

        return response()->json($saldi);
    }

    /**
     * Elimina un Piano Rate dal sistema.
     * Applica controlli rigidi (Il Muro Contabile):
     * 1. Blocca se ci sono pagamenti registrati.
     * 2. Blocca se ci sono emissioni in partita doppia (Libro Giornale).
     * 3. Blocca se il piano è Approvato (forzando il ripristino in Bozza per eliminare gli eventi dello scadenziario).
     * Se i controlli passano, elimina il piano e riapre il lucchetto sui saldi intestati
     * a questo piano (saldi.piano_rate_id), lasciando intatti quelli di altri piani e i
     * debiti verso fornitori.
     *
     * @param Condominio $condominio Il condominio corrente
     * @param Esercizio $esercizio L'esercizio contabile corrente
     * @param PianoRate $pianoRate Il piano rate da distruggere
     * @return RedirectResponse Redirect alla lista dei piani rate con messaggio di successo o errore
     */
    public function destroy(Condominio $condominio, Esercizio $esercizio, PianoRate $pianoRate): RedirectResponse
    {
        if (($rifiuto = $pianoRate->rifiutoDegliAddebiti()) !== null) {
            return back()->with($this->flashError($rifiuto));
        }
        // Decisione 1117: il piano di un anno terminato, approvato o bloccato non si elimina (anche in bozza, 1124); né quello che il conguaglio di un'opera già
        // portato nel nuovo esercizio ha contato (Coda 1038).
        if (($rifiuto = $pianoRate->fraseDelleQuoteFerme()) !== null) {
            return back()->with($this->flashError($rifiuto));
        }

        // 1. IL MURO CONTABILE: Controlli prima di permettere l'eliminazione
        
        // A. Controllo Incassi (Pagamenti registrati)
        // `importo_pagato ≠ 0`: un credito compensato o rimborsato è un movimento come un incasso (B2, S6).
        $hasPagamenti = $pianoRate->haIncassiRegistrati();

        // 1.13.0-beta.3: il blocco è lo stesso, ma una quota portata nel nuovo esercizio dalla chiusura non è un incasso: la frase lo dice.
        if ($hasPagamenti && in_array('riporto', $pianoRate->ragioniDelFermo(), true)) {
            return back()->with($this->flashError(
                'Impossibile eliminare il piano rate: ' . $pianoRate->fraseDelRiporto() . '. Annulla prima l\'approvazione dell\'esercizio.'
            ));
        }

        if ($hasPagamenti) {
            return back()->with($this->flashError(
                'Impossibile eliminare il piano rate: ci sono incassi registrati, o crediti già usati in compensazione o rimborsati. ' .
                'Annulla prima quei movimenti.'
            ));
        }

        // B. Controllo Emissioni (Scritture sul Libro Giornale)
        $hasEmissioni = $pianoRate->rate()->whereHas('rateQuote', function ($q) {
            $q->whereNotNull('scrittura_contabile_id');
        })->exists();

        if ($hasEmissioni) {
            return back()->with($this->flashError(
                'Impossibile eliminare il piano rate: le rate risultano già emesse in contabilità. ' .
                'Annulla prima le emissioni dalla pagina del piano («Annulla emissione», l\'icona sull\'intestazione di ogni rata emessa), se non hanno incassi.'
            ));
        }

        // C. Decisione 38 (1.11.0-beta.42): un piano conguagliato da un passaggio non si elimina per crearlo di nuovo. Il piano
        // nuovo darebbe a chi è entrato i suoi giorni, e la coppia resterebbe in saldi.
        if (($fraseConguagliato = $pianoRate->fraseConguagliato('Eliminarlo e crearlo di nuovo', 'elimina il piano')) !== null) {
            return back()->with($this->flashError($fraseConguagliato));
        }

        // C. Controllo Approvazione (Ping-Pong Scadenziario)
        if ($pianoRate->stato === StatoPianoRate::APPROVATO) {
            return back()->with($this->flashError(
                'Impossibile eliminare un piano rate approvato. ' .
                'Devi prima togliere l\'approvazione (riportandolo in Bozza) affinché il sistema elimini automaticamente in modo pulito gli eventi dallo scadenziario.'
            ));
        }

        // 2. ELIMINAZIONE E SBLOCCO SALDI
        try {
            DB::beginTransaction();

            // Il registro delle modifiche: l'eliminazione è un gesto solo, con le rate e le quote lette prima.
            RegistroModifiche::durante(GestiDelRegistro::pianoEliminato($pianoRate), function () use ($pianoRate) {
            // 1.13.0-beta.3: i conguagli di un esercizio chiuso passati a una sua rata rimasta in bozza tornano alla chiusura.
            \App\Services\Gestionale\Esercizi\ScrittureDiChiusura::togliDalPiano($pianoRate);
            $gestione = $pianoRate->gestione;

            if ($gestione) {
                // Lo sblocco segue l'intestazione (saldi.piano_rate_id): si
                // riaprono i saldi che QUESTO piano teneva chiusi, non tutti
                // quelli della gestione — i debiti verso fornitori vivono nella
                // stessa tabella con is_applicato=true e non vanno toccati.
                $rilasciati = $this->saldoService->rilasciaLucchetti($pianoRate, $gestione);

                // Rete di sicurezza per i piani antecedenti alla beta.32 che la
                // migrazione di riparazione non è riuscita a intestare: si torna
                // al vecchio criterio, dedotto dal contenuto delle quote.
                if ($rilasciati === 0 && $gestione->saldo_applicato && $this->pianoContieneSaldi($pianoRate)) {
                    Saldo::where('gestione_id', $gestione->id)
                        ->where('is_applicato', true)
                        ->whereNull('fornitore_id')
                        // Mai toccare un lucchetto che ha già un titolare: quello
                        // appartiene a un altro piano, che continua ad addebitarlo.
                        ->whereNull('piano_rate_id')
                        // 1.13.0-beta.3: la riga del riporto di una chiusura non si libera da qui, e non nasce con il lucchetto senza un piano.
                        ->whereNull('chiusura_id')
                        ->update(['is_applicato' => false, 'piano_rate_id' => null]);

                    $this->saldoService->allineaFlagGestione($gestione);
                }
            }

           // 1. RIACCENSIONE SEMAFORO DASHBOARD (Per Piani Straordinari)
            if ($pianoRate->tipo === 'straordinario') {
                $fattureIds = $pianoRate->fattureStraordinarie()->pluck('fatture_passive.id')->toArray();
                
                if (!empty($fattureIds)) {
                    // Coda 742: la riga su una voce a € 0 presa da questo piano si riconosce dal suo segno, non dalla regola (che dopo una cifra data alla
                    // voce in un altro piano non la trova più); il segno si spegne solo se la fattura non è in un altro piano straordinario.
                    $inUnAltroPiano = DB::table('piano_rate_fatture')->join('piani_rate', 'piani_rate.id', '=', 'piano_rate_fatture.piano_rate_id')
                        ->whereIn('piano_rate_fatture.fattura_passiva_id', $fattureIds)->where('piano_rate_fatture.piano_rate_id', '!=', $pianoRate->id)
                        ->where('piani_rate.tipo', 'straordinario')->pluck('piano_rate_fatture.fattura_passiva_id')->map(fn ($id) => (int) $id)->all();
                    $soloDiQuesto = array_values(array_diff(array_map('intval', $fattureIds), $inUnAltroPiano));
                    if ($soloDiQuesto !== []) {
                        DB::table('righe_fattura')->whereIn('fattura_passiva_id', $soloDiQuesto)
                            ->where(fn ($z) => \App\Services\Gestionale\VoceFuoriDalPreventivo::prese($z, 'righe_fattura', (int) $pianoRate->id))
                            ->update(['is_rateizzata' => false]);
                    }
                    DB::table('righe_fattura')
                        ->whereIn('fattura_passiva_id', $fattureIds)
                        ->where(function ($query) {
                            $query->where('is_sopravvenienza', true)
                                  ->orWhereNotNull('immobile_id');
                        })
                        ->update(['is_rateizzata' => false]); // Riaccende l'allarme
                }
            }

            // Coda 743: il ripianamento del debito ereditato che il piano aveva scritto si toglie con lui (niente copertura senza piano), e con la delibera
            // la cosa «Prepara il piano di ripianamento» torna da fare.
            if (\App\Services\Gestionale\RipianamentoDelDeficit::togli($pianoRate, request()->user()) > 0 && request()->user() !== null
                && \App\Services\Assemblee\CollegamentiDelleDelibere::delibera($pianoRate, \App\Enums\Assemblee\RuoloCollegamento::DELIBERA->value) !== null) {
                \App\Services\Assemblee\CollegamentiDelleDelibere::scollega($pianoRate, \App\Enums\Assemblee\RuoloCollegamento::DELIBERA->value, request()->user());
            }

            // 2. Sganciamo le relazioni (Sia per Ordinario che Straordinario)
            $pianoRate->capitoli()->detach();
            $pianoRate->fattureStraordinarie()->detach();

            // 3. Elimina fisicamente il piano rate
            $pianoRate->delete();
            });
            
            DB::commit();

            return to_route('admin.gestionale.esercizi.piani-rate.index', [
                'condominio' => $condominio->id, 
                'esercizio' => $esercizio->id
            ])->with($this->flashSuccess(__('gestionale.success_delete_piano_rate')));

        } catch (\Throwable $e) {

            DB::rollBack();

            Log::error("Errore cancellazione piano rate", ['msg' => $e->getMessage()]);
            
            return to_route('admin.gestionale.esercizi.piani-rate.index', [
                'condominio' => $condominio->id, 
                'esercizio' => $esercizio->id
            ])->with($this->flashError(__('gestionale.error_delete_piano_rate')));
        }
    }

    /**
     * Vecchio criterio (pre beta.32): il piano contiene tracce di saldo pregresso
     * nelle quote generate? Usato solo come rete di sicurezza per dati storici —
     * è fragile per costruzione, perché un ricalcolo cancella proprio quelle quote.
     */
    private function pianoContieneSaldi(PianoRate $pianoRate): bool
    {
        foreach ($pianoRate->rate()->with('rateQuote')->get() as $rata) {
            foreach ($rata->rateQuote as $quota) {
                // Retrocompatibilità V1.8
                if ($quota->tipo === 'saldo_iniziale') {
                    return true;
                }

                // regole_calcolo è già un array grazie al cast nel modello
                $regole = $quota->regole_calcolo;

                if (is_array($regole) && !empty($regole['importi']['saldo_usato'])) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Rimuove uno specifico capitolo di spesa da un Piano Rate esistente.
     * Elimina e ricalcola le rate basandosi sui capitoli rimanenti, verificando
     * che il capitolo da eliminare non sia vincolato da incassi, emissioni o spostamenti manuali di budget (BudgetMovement).
     *
     * @param Condominio $condominio Il condominio corrente
     * @param Esercizio $esercizio L'esercizio contabile corrente
     * @param PianoRate $pianoRate Il piano rate target
     * @param int $capitoloId L'ID del conto/capitolo da sganciare
     * @return RedirectResponse Redirect alla vista di dettaglio con esito operazione
     */
    public function detachCapitolo(Request $request, Condominio $condominio, Esercizio $esercizio, PianoRate $pianoRate, $capitoloId)
    {
        if (($rifiuto = $pianoRate->rifiutoDegliAddebiti()) !== null) {
            return back()->with($this->flashError($rifiuto));
        }
        // Decisione 1117: i capitoli del piano di un anno terminato, approvato o bloccato non cambiano.
        if (($rifiuto = $pianoRate->fraseDelleQuoteFerme()) !== null) {
            return back()->with($this->flashError($rifiuto));
        }
        // Nel piano straordinario le voci sono le fatture: l'id che arriva è quello di una fattura, non di un conto del piano.
        if ($pianoRate->tipo === 'straordinario') {
            return back()->with($this->flashError('Nei piani straordinari una fattura non si toglie da qui: elimina il piano e ricrealo con le fatture giuste.'));
        }

        // B2, cancello (2): il ricalcolo dopo la rimozione può cambiare i destinatari rispetto al piano
        // com'era (un titolare chiuso nel frattempo dall'elenco titolari). La presa d'atto è
        // dell'amministratore, non del programma: stessa forma di `PianoRateGenerationController`.
        $request->validate([
            'accetta_destinatari' => 'nullable|boolean',
            'nota_destinatari' => 'required_if_accepted:accetta_destinatari|nullable|string|min:10',
        ], \App\Http\Requests\Gestionale\PianoRate\ParoleDelPiano::messaggi(), \App\Http\Requests\Gestionale\PianoRate\ParoleDelPiano::ATTRIBUTI);
        $accettaDestinatari = (bool) $request->boolean('accetta_destinatari', false);
        $notaDestinatari    = $request->string('nota_destinatari')->trim()->value() ?: null;

        if ($pianoRate->haIncassiRegistrati()) {
            return back()->with($this->flashError("Impossibile modificare: ci sono incassi registrati, o crediti già usati o rimborsati."));
        }
        
        if ($pianoRate->rate()->whereHas('rateQuote', fn($q) => $q->whereNotNull('scrittura_contabile_id'))->exists()) {
            return back()->with($this->flashError("Annulla le emissioni prima di modificare le voci."));
        }

        // Decisione 38 (1.11.0-beta.42): togliere una voce rigenera il piano, e un piano conguagliato da un passaggio non si riscrive.
        if (($fraseConguagliato = $pianoRate->fraseConguagliato('Togliere una voce e ricalcolarlo', 'togli la voce')) !== null) {
            return back()->with($this->flashError($fraseConguagliato));
        }

        // Coda 438, decisione 192.1: togliere una voce ricalcola il piano, e il piano senza l'esercizio salvato, o con la riga delle voci vuota mentre la
        // gestione ha un piano in un altro esercizio, non si ricalcola: si elimina e si crea di nuovo. Prima di «Sposta spesa», che riguarda la voce.
        if (($daRifare = $pianoRate->fraseDaRifare('Impossibile togliere la voce')) !== null) {
            return back()->with($this->flashError($daRifare));
        }

        // Coda 438 (decisione 183.2): un piano senza voci, al ricalcolo, prende tutte le voci che nessun piano del suo esercizio ha già, compresa quella
        // appena tolta, e sulla gestione usata in più esercizi anche quelle del piano dell'altro esercizio, senza impegnarle: l'ultima voce non si toglie.
        $vociDelPiano = DB::table('piano_rate_capitoli')->where('piano_rate_id', $pianoRate->id);
        if ($pianoRate->tipo !== 'straordinario' && (clone $vociDelPiano)->exists() && ! (clone $vociDelPiano)->where('conto_id', '!=', $capitoloId)->exists()) {
            return back()->with($this->flashError(\App\Services\Gestionale\BloccoDellaVoce::ultimaVoceDelPiano(
                Conto::find($capitoloId)?->nome ?? 'la voce', $pianoRate->nome, $pianoRate->stato === \App\Enums\StatoPianoRate::APPROVATO
            )));
        }

        // ⚠️ Il saldo NETTO, non la semplice esistenza di righe storiche — beta.73.
        //
        // Fino a questa beta il controllo guardava se la voce era MAI comparsa in un movimento,
        // in QUALUNQUE piano rate: un blocco permanente, perché nessuno storno esisteva per
        // farlo tornare a zero (il messaggio diceva «restituisci i fondi», ma non c'era nessuna
        // rotta per farlo davvero). E lo scope era comunque sbagliato: un movimento scritto su
        // un ALTRO piano rate non lascia nessuna traccia nel pivot DI QUESTO piano — bloccare la
        // rimozione qui per una storia che appartiene a un piano diverso non protegge niente.
        //
        // Ora il controllo è scoped a questo piano soltanto, e guarda il saldo netto: se la voce
        // ha ricevuto e restituito lo stesso importo (uno storno completo), è di nuovo rimovibile.
        $nettoRicevuto = (int) BudgetMovement::where('piano_rate_id', $pianoRate->id)
            ->where('destination_conto_id', $capitoloId)
            ->sum('amount');
        $nettoCeduto = (int) BudgetMovement::where('piano_rate_id', $pianoRate->id)
            ->where('source_conto_id', $capitoloId)
            ->sum('amount');
        $saldoNetto = $nettoRicevuto - $nettoCeduto;

        if ($saldoNetto !== 0) {
            $importo = number_format(abs($saldoNetto) / 100, 2, ',', '.');
            $messaggio = $saldoNetto > 0
                ? "Questa voce ha ricevuto € {$importo} netti da altre voci con Sposta Spesa, in questo piano rate. "
                : "Questa voce ha ceduto € {$importo} netti ad altre voci con Sposta Spesa, in questo piano rate. ";

            return back()->with($this->flashError(
                $messaggio . "Storna i movimenti dallo storico (icona dell'orologio) prima di rimuoverla."
            ));
        }

        try {
            DB::beginTransaction();
            // Le unità del condominio, bloccate come PRIMA istruzione: la generazione legge titolari e saldi senza lock, e un
            // passaggio o il suo annullamento che committasse nel frattempo lascerebbe quote calcolate su righe e saldi che
            // non esistono più (giro di verifica della 1.11.0-beta.37, C-R3; `Immobile::bloccaPerScrivere`).
            Immobile::bloccaDelCondominio((int) $condominio->id);
            // Un'emissione arrivata dopo i controlli qui sopra si vede adesso, con le quote bloccate (Coda 1228).
            \App\Actions\PianoRate\RigeneraRateTenendoILegami::fermaSeIntantoSonoCambiate($pianoRate);
            // Togliere una voce rigenera il piano come «Ricalcola»: l'esito dice anche qui se il pregresso dell'unità va ad altre persone (rilievo 2 del
            // secondo scettico della tappa 1 della 1.12.0-beta.14, `GenerateSaldiAction::fraseDelPregressoCambiato`).
            $saldiAction = app(\App\Actions\PianoRate\GenerateSaldiAction::class);
            $pregressoDiPrima = $saldiAction->pregressoDelleUnita($pianoRate);

            // Sgancia il capitolo, elimina le rate attuali e le ricalcola
            RegistroModifiche::legame($pianoRate, 'capitoli', 'Capitoli', fn () => $pianoRate->capitoli()->detach($capitoloId));
            
            $vecchioStato = $pianoRate->stato;
            
            if ($vecchioStato === \App\Enums\StatoPianoRate::APPROVATO) {
                PianoRateStatusUpdated::dispatch(
                    $condominio, $esercizio, $pianoRate, Auth::user(), 
                    $vecchioStato, \App\Enums\StatoPianoRate::BOZZA
                );
            }

            // Gli scoperti erano già stati accettati alla generazione: la rimozione di una voce non li
            // riapre. Il cancello (2) invece sì, se scatta: la generazione precedente può non averlo mai
            // attraversato (verifica indipendente S4, 19/09). Le rate si rigenerano tenendo i legami degli
            // incassi stornati con le quote, come nel ricalcolo (DC4, 1.11.0-beta.49).
            app(\App\Actions\PianoRate\RigeneraRateTenendoILegami::class)->esegui($pianoRate, fn () => app(GeneratePianoRateAction::class)->execute(
                pianoRate: $pianoRate,
                accettaScoperti: true,
                accettaDestinatari: $accettaDestinatari,
                notaDestinatari: $notaDestinatari,
                esercizio: $esercizio,
            ));
            
            if ($vecchioStato === \App\Enums\StatoPianoRate::APPROVATO) {
                PianoRateStatusUpdated::dispatch(
                    $condominio, $esercizio, $pianoRate, Auth::user(), 
                    \App\Enums\StatoPianoRate::BOZZA, $vecchioStato
                );
            }
            
            DB::commit();
            $frase = $saldiAction->fraseDelPregressoCambiato($pianoRate, $pregressoDiPrima);

            return back()->with($this->flashSuccess('Voce rimossa e ricalcolata.' . ($frase !== null ? ' ' . $frase : '')));
            
        } catch (DestinatariCambiatiException $e) {
            // Il rollback annulla anche il detach: la voce è ancora nel piano finché non c'è la presa d'atto.
            DB::rollBack();
            return back()
                ->with('destinatari_warning', $e->getCambiamenti())
                ->with('destinatari_warning_detach', (int) $capitoloId);
        } catch (SpesaNegativaNelPianoException $e) {
            // Il rollback annulla anche il detach: la voce resta nel piano.
            DB::rollBack();
            return back()->with($this->flashError($e->getMessage()));
        } catch (\Throwable $e) {
            DB::rollBack();
            // La regola che dice già la strada arriva con la sua frase sola, come in «Ricalcola».
            if ($e instanceof \DomainException && \App\Support\Errori\MessaggioPerLaPagina::eUnaRegola($e)) {
                return back()->with($this->flashError(\App\Support\Errori\MessaggioPerLaPagina::di($e, 'PianoRateController@detachCapitolo')));
            }
            if (($incrocio = \App\Actions\PianoRate\RigeneraRateTenendoILegami::fraseDellIncrocio($e)) !== null) {
                return back()->with($this->flashError($incrocio));
            }
            return back()->with($this->flashError("Errore durante la rimozione: " . \App\Support\Errori\MessaggioPerLaPagina::di($e, 'PianoRateController@detachCapitolo')));
        }
    }

    /**
     * Helper di redirezione centralizzato.
     * Restituisce un feedback all'utente a seconda che il piano rate sia stato solo creato in bozza o anche popolato fisicamente di rate.
     *
     * @param Condominio $condominio
     * @param Esercizio $esercizio
     * @param PianoRate $pianoRate
     * @param array $validated L'array dei campi validati
     * @param array $statistiche Statistiche generate dalla action (non usate al momento)
     * @return RedirectResponse
     */
    /**
     * Scrive in `competenze_capitolo` i tratti dichiarati per voce (B2, S6, decisione 20), **dopo** il
     * `sync` della pivot, e torna i nomi delle voci a cui non è stato possibile applicarli.
     *
     * La regola segue il motore (`CalcoloQuoteService::impostaCompetenzaPerConto`): per un conto cerca la
     * pivot del conto stesso, poi quella della radice. Quindi un tratto dichiarato su un conto che ha la
     * sua pivot va lì; dichiarato su un padre la cui pivot è nata sulle foglie (selezione rapida, orfani) va
     * su **ogni foglia** presente; dichiarato su una voce che nel piano non c'è — un capitolo già in un altro
     * piano attivo, per esempio — non ha dove stare, e lo si dice invece di tacerlo.
     *
     * @return list<string> nomi delle voci non applicate
     */
    private function scriviCompetenzeCapitoli(PianoRate $pianoRate, array $competenze): array
    {
        if ($competenze === []) {
            return [];
        }

        $pivotPerConto = DB::table('piano_rate_capitoli')->where('piano_rate_id', $pianoRate->id)->pluck('id', 'conto_id');
        $nonApplicate = [];

        foreach ($competenze as $voce) {
            $contoId = (int) $voce['conto_id'];
            $tratti = collect($voce['tratti'])->map(fn ($t) => ['dal' => substr((string) $t['dal'], 0, 10), 'al' => substr((string) $t['al'], 0, 10)])->sortBy('dal')->values();

            $pivotIds = [];
            if ($pivotPerConto->has($contoId)) {
                $pivotIds = [(int) $pivotPerConto[$contoId]];
            } else {
                $conto = Conto::with('sottoconti')->find($contoId);
                foreach ($conto?->sottoconti ?? [] as $foglia) {
                    if ($pivotPerConto->has($foglia->id)) {
                        $pivotIds[] = (int) $pivotPerConto[$foglia->id];
                    }
                }
            }

            if ($pivotIds === []) {
                $nonApplicate[] = Conto::whereKey($contoId)->value('nome') ?? "conto #{$contoId}";
                continue;
            }

            foreach ($pivotIds as $pivotId) {
                \App\Models\Gestionale\CompetenzaCapitolo::where('piano_rate_capitolo_id', $pivotId)->delete();
                foreach ($tratti as $ordine => $t) {
                    \App\Models\Gestionale\CompetenzaCapitolo::create([
                        'piano_rate_capitolo_id' => $pivotId,
                        'dal' => $t['dal'],
                        'al' => $t['al'],
                        'ordine' => $ordine,
                    ]);
                }
            }
        }

        return $nonApplicate;
    }

    protected function redirectSuccess(Condominio $condominio, Esercizio $esercizio, PianoRate $pianoRate, array $validated, array $statistiche = [], array $competenzeNonApplicate = []) 
    {
        $message = !empty($validated['genera_subito']) 
            ? "Piano rate creato e generato con successo!" 
            : "Piano rate creato con successo!";

        // B2, S6: una competenza dichiarata su una voce che nel piano non c'è non si perde in silenzio.
        if ($competenzeNonApplicate !== []) {
            $message .= sprintf(' La competenza dichiarata su «%s» non è stata applicata: %s nel piano (già in un altro piano attivo, o senza budget).',
                implode('», «', $competenzeNonApplicate), count($competenzeNonApplicate) === 1 ? 'la voce non è' : 'le voci non sono');
        }
            
        return redirect()->route('admin.gestionale.esercizi.piani-rate.show', [
            'condominio' => $condominio->id, 
            'esercizio' => $esercizio->id, 
            'pianoRate' => $pianoRate->id
        ])->with($competenzeNonApplicate === [] ? $this->flashSuccess($message) : $this->flashWarning($message));
    }
}
<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\Movimenti;

use App\Helpers\DateHelper;
use App\Traits\OrdinaElenco;

use App\Exceptions\Gestionale\IncassoNonRegistrabileException;
use App\Actions\Gestionale\Movimenti\StoreIncassoRateAction;
use App\Enums\TipoMovimentoContabile;
use App\Http\Controllers\Controller;
use App\Http\Requests\Gestionale\Movimenti\StoreIncassoRateRequest;
use App\Http\Resources\Condominio\CondominioResource;
use App\Models\Condominio;
use App\Models\Anagrafica;
use App\Models\Evento;
use App\Models\Immobile;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\Rata;
use App\Models\Gestionale\RataQuote;
use App\Models\Gestionale\ScritturaContabile;
use App\Models\RiquadroChiuso;
use App\Services\Gestionale\InboxService;
use App\Services\Gestionale\IncassoRateService;
use App\Traits\HandleFlashMessages;
use App\Traits\HasCondomini;
use App\Traits\HasEsercizio;
use App\Traits\PaginaElenco;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class IncassoRateController extends Controller
{
    use OrdinaElenco;

    /**
     * Le colonne ordinabili dell'elenco incassi, che poggia su `scritture_contabili`.
     *
     * ⚠️ Fuori «Soggetto» e «Importo»: il primo è una relazione risolta a video riga per riga,
     * il secondo è un totale ricomposto dalle righe della scrittura. Entrambi richiedono una
     * decisione sulla chiave, non un default.
     */
    public static function colonneOrdinabili(): array
    {
        return [
            'causale' => 'causale',
            'stato'   => 'stato',
        ];
    }

    use HandleFlashMessages, HasEsercizio, HasCondomini, PaginaElenco;

    /** Valori ammessi per il filtro stato — colonna DB enum, nessun PHP enum dietro. */
    /** Le scelte del filtro dello stato; l'ultima guarda l'imputazione: «fuori ordine, non dichiarata» (1.12.0-beta.3). */
    private const STATI = ['bozza', 'registrata', 'riconciliata', 'annullata', \App\Services\Gestionale\Incassi\OrdineImputazione::FUORI_ORDINE];

    /**
     * Inizializza il controller iniettando il servizio per la gestione incassi.
     *
     * @param IncassoRateService $incassoService Servizio contenente le logiche di query e formattazione dei movimenti.
     */
    public function __construct(private IncassoRateService $incassoService) {}

    /**
     * Mostra la lista paginata degli incassi registrati per il condominio selezionato.
     * Fornisce al frontend i dati necessari per popolare la vista, inclusi i filtri di ricerca,
     * la lista dei condòmini e gli esercizi contabili disponibili.
     *
     * @param Request $request L'istanza della richiesta HTTP corrente contenente gli eventuali parametri di ricerca (es. ?search=...).
     * @param Condominio $condominio L'istanza del condominio in cui si sta operando.
     * @return \Inertia\Response Ritorna il componente Vue della lista incassi con le relative properties.
     */
    public function index(Request $request, Condominio $condominio)
    {
        // I due parametri dell'ordinamento si validano qui: questo elenco non ha una
        // FormRequest, e il nome della colonna finisce dentro `orderBy()`.
        $ordinamento = $request->validate(self::regoleOrdinamento(array_keys(self::colonneOrdinabili())) + [
            'per_page' => ['sometimes', 'integer'],
        ]);

        // Le righe per pagina si risolvono qui, una volta: la scelta esplicita se c'è, altrimenti
        // quella che l'utente aveva già fatto su questo elenco, altrimenti le impostazioni generali.
        $ordinamento['per_page'] = $this->righePerPagina($request);

        $query = $this->incassoService->getIncassiQuery(
            $condominio,
            $request->input('search'),
            $request->input('stato'),
            $request->input('data_da'),
            $request->input('data_a')
        );

        $pagina = $query
            ->tap(fn ($q) => $this->ordina($q, $ordinamento, self::colonneOrdinabili(), predefinita: 'data_competenza', versoPredefinito: 'desc'))
            ->paginate($ordinamento['per_page'])
            ->withQueryString();
        // Decisione 539 (5): chi ha pagato davvero, con le stesse regole del dettaglio (538), letto in blocco per la pagina. Solo per i versamenti che hanno
        // scritto le coppie degli eredi (`ha_pagato`, con la persona per il collegamento all'estratto conto); gli altri come sempre (null).
        $letture = app(\App\Services\Gestionale\Accessori\VersamentoDegliEredi::class)->deiVersamenti($pagina->getCollection()->pluck('id')->all());
        // 1.13.0-beta.2: stornato con il predicato dello storno, anche quando l'originale resta «registrata» in un anno approvato o bloccato
        // (decisione 1081). La riga lo dice e non offre «Storna».
        $stornati = \App\Actions\Gestionale\Movimenti\StornoIncassoRateAction::stornateFra($pagina->getCollection()->pluck('id')->all());
        // Coda 1078: il saldo dell'acconto ancora in piedi e «senza quote», letti una volta per pagina.
        $accontiDellaPagina = $this->incassoService->accontiDellaPagina((int) $condominio->id, $pagina->getCollection());
        $movimenti = $pagina->through(function ($mov) use ($letture, $stornati, $accontiDellaPagina) {
            $formattato = $this->incassoService->formatMovimentoForFrontend($mov, $accontiDellaPagina);
            $lettura = $letture[(int) $mov->id] ?? null;

            return $formattato + ['stornato' => isset($stornati[(int) $mov->id]), 'ha_pagato' => $lettura === null ? null : IncassoRateService::haPagato($mov, $formattato, $lettura)
                + ['anagrafica_id' => $lettura['erede'] ?? $formattato['anagrafica_id_principale']]];
        });

        $listaPalazzi = CondominioResource::collection($this->getCondomini())->resolve();
        $riallineamento = $this->riallineamentoCrediti($condominio);
        // Coda 1092 (decisione 1377 (2)): le persone con versamenti fuori dall'ordine delle date, e se chi guarda ha chiuso il riquadro con questi casi.
        $fuoriOrdine = app(\App\Services\Gestionale\Incassi\OrdineDelleDate::class)->daControllare((int) $condominio->id);

        // Nessuna persona della rubrica: la pagina dell'elenco non ne legge (Coda 408).
        $esercizio = $this->getEsercizioCorrente($condominio);

        $esercizi = $condominio->esercizi()
            ->orderBy('data_inizio', 'desc')
            ->get(['id', 'nome', 'stato']);

        $stats = [
            'totale_incassi' => ScritturaContabile::where('condominio_id', $condominio->id)
                ->where('tipo_movimento', 'incasso_rata')
                ->count(),
            // Per data del versamento, come l'elenco e i suoi filtri.
            'incassi_mese' => ScritturaContabile::where('condominio_id', $condominio->id)
                ->where('tipo_movimento', 'incasso_rata')
                ->whereMonth('data_competenza', DateHelper::adessoUtente()->month)
                ->whereYear('data_competenza', DateHelper::adessoUtente()->year)
                ->count(),
            // StornoIncassoRateAction sigilla la scrittura originale con stato='annullata'
            // (giornale append-only: la scrittura resta, viene solo marcata). 'stornato'
            // non è un valore ammesso dalla colonna: il confronto non ha mai trovato nulla.
            // Dalla 1.13.0-beta.2 (decisione 1081) in un anno approvato o bloccato l'originale resta «registrata»: si conta con il predicato dello storno.
            'stornati' => ScritturaContabile::where('condominio_id', $condominio->id)
                ->where('tipo_movimento', 'incasso_rata')
                ->whereRaw(\App\Actions\Gestionale\Movimenti\StornoIncassoRateAction::stornataSql('scritture_contabili.id', 'scritture_contabili.stato'))
                ->count(),
        ];

        return Inertia::render('gestionale/movimenti/incassi/IncassoRateList', [
            'sort'      => $ordinamento['sort'] ?? null,
            'direction' => $ordinamento['direction'] ?? null,
            'condominio' => $condominio,
            'movimenti'  => $movimenti,
            'condomini'  => $listaPalazzi, 
            'esercizio'  => $esercizio,
            'esercizi'   => $esercizi,
            'stats'      => $stats,
            'stati'      => self::STATI,
            'filters'    => $request->all(['search', 'stato', 'data_da', 'data_a']),
            // La card «Crediti da riallineare» (decisioni 75.1 e 76.1, 1.11.0-beta.49): compare solo se il rilevamento trova
            // qualcosa da scrivere, una rata da emettere o una voce che resta com'è (questa in sola lettura: rilievo LDA-8 della
            // Fase 1-bis). Fatte le rettifiche ed emesse le rate, sparisce da sola; le voci che restano come sono la tengono accesa.
            'riallineamento_crediti' => $riallineamento,
            // Se il riquadro si può chiudere e se chi guarda l'ha chiuso (Coda 285).
            'riquadro_crediti' => $riallineamento === null ? null : $this->chiusuraDelRiquadro($request, $condominio, $riallineamento),
            // Il riquadro «Versamenti fuori dall'ordine delle date»: legge e non scrive; si rimette in ordine una persona alla volta, con la finestra.
            'fuori_ordine' => $fuoriOrdine === [] ? null : [
                'casi' => $fuoriOrdine,
                'impronta' => $improntaOrdine = hash('sha256', implode("\n", array_map(fn (array $p) => $p['persona']['id'] . ':' . $p['impronta'], $fuoriOrdine))),
                'chiuso' => RiquadroChiuso::query()->where('user_id', $request->user()->id)->where('condominio_id', $condominio->id)
                    ->where('riquadro', RiquadroChiuso::VERSAMENTI_FUORI_ORDINE)->value('impronta') === $improntaOrdine,
            ],
            // Accanto al pulsante «Ricevute»: quante ricevute mancano, contate come la pagina che si apre (i versamenti dal primo del mese
            // scorso), con il giorno da cui conta (decisione 201).
            'ricevute_mancanti' => app(\App\Services\Gestionale\Ricevute\ElencoRicevute::class)->senzaRicevuta($condominio),
        ]);
    }

    /**
     * Che cosa la card «Crediti da riallineare» mostra: il rilevamento di `RiallineaCreditiService`, in sola lettura, o null se non
     * c'è niente da fare né da dire.
     */
    private function riallineamentoCrediti(Condominio $condominio): ?array
    {
        $servizio = app(\App\Services\Gestionale\RiallineaCreditiService::class);
        $rilevato = $servizio->rileva($condominio);

        return $servizio->vuoto($rilevato) ? null : $rilevato;
    }

    /**
     * Si chiude solo il riquadro in sola lettura: niente da scrivere e niente da emettere. L'impronta fotografa le voci che restano come sono; la
     * chiusura vale finché quella dell'utente combacia con quella di oggi.
     *
     * @param array<string, mixed> $rilevato {@see \App\Services\Gestionale\RiallineaCreditiService::rileva()}
     * @return array{impronta: ?string, chiuso: bool}
     */
    private function chiusuraDelRiquadro(Request $request, Condominio $condominio, array $rilevato): array
    {
        $servizio = app(\App\Services\Gestionale\RiallineaCreditiService::class);
        if ($servizio->daScrivere($rilevato) > 0 || $rilevato['da_emettere'] !== []) {
            return ['impronta' => null, 'chiuso' => false];
        }

        $voci = [
            ...array_map(fn (array $v) => ['x', $v['rata_id'] ?? null, $v['scrittura_id'] ?? null, $v['motivo']], $rilevato['restano']),
            ...array_map(fn (array $v) => ['p', $v['rata_id'], $v['immobile_id'], $v['importo'], $v['motivo']], $rilevato['ad_personam'] ?? []),
            ...array_map(fn (array $v) => ['n', $v['piano_id'], $v['motivo']], $rilevato['ad_personam_non_calcolabili'] ?? []),
        ];
        $righe = array_map(fn (array $v) => json_encode($v, JSON_THROW_ON_ERROR), $voci);
        sort($righe);
        $impronta = hash('sha256', implode("\n", $righe));

        $chiusa = RiquadroChiuso::query()
            ->where('user_id', $request->user()->id)
            ->where('condominio_id', $condominio->id)
            ->where('riquadro', RiquadroChiuso::CREDITI_DA_RIALLINEARE)
            ->value('impronta');

        return ['impronta' => $impronta, 'chiuso' => $chiusa === $impronta];
    }

    /**
     * «Chiudi» sul riquadro «Crediti da riallineare»: per questo utente e questo condominio, con l'impronta delle voci che aveva davanti. Se nel
     * frattempo le voci sono cambiate, l'impronta non combacia e il riquadro resta aperto. Due invii uguali scrivono una riga sola.
     */
    public function chiudiRiquadroCrediti(Request $request, Condominio $condominio): \Illuminate\Http\RedirectResponse
    {
        $impronta = $request->validate(
            ['impronta' => ['required', 'string', 'regex:/^[0-9a-f]{64}$/']],
            ['impronta.*' => 'Non riesco a chiudere il riquadro: ricarica la pagina e riprova.'],
        )['impronta'];

        RiquadroChiuso::query()->updateOrCreate(
            ['user_id' => $request->user()->id, 'condominio_id' => $condominio->id, 'riquadro' => RiquadroChiuso::CREDITI_DA_RIALLINEARE],
            ['impronta' => $impronta, 'chiuso_il' => now()],
        );

        return back();
    }

    /**
     * Genera la schermata e prepara i dati per il form di registrazione di un nuovo incasso.
     * Recupera le entità relazionali attive (casse, anagrafiche, immobili, gestioni dell'esercizio corrente)
     * necessarie per compilare correttamente la Partita Doppia.
     *
     * @param Condominio $condominio L'istanza del condominio in cui si sta operando.
     * @return \Inertia\Response Ritorna il componente Vue per la creazione dell'incasso.
     */
    public function create(Condominio $condominio)
    {
        $risorse = Cassa::where('condominio_id', $condominio->id)
            ->whereIn('tipo', ['banca', 'contanti'])
            ->where('attiva', true)
            ->with('contoCorrente')
            ->get();

        // Chi si sceglie come pagante: la regola del server (`StoreIncassoRateRequest::personaDelCondominio`), una sola fonte con l'estratto conto
        // (`Anagrafica::delCondominio`). Anche chi è stato tolto dal condominio o dissociato dall'unità con rate ancora sue.
        $condomini = Anagrafica::delCondominio((int) $condominio->id)
            ->orderBy('nome')->get(['id', 'nome', 'indirizzo', 'codice_fiscale']);

        $immobili = Immobile::where('condominio_id', $condominio->id)
            ->orderBy('interno')->get(['id', 'interno', 'descrizione', 'nome']);

        // Coda 167, beta.40: chi può essere «Versato da» — le persone del condominio, con la stessa regola del pagante
        // (`Anagrafica::delCondominio`: associati al condominio, titolari di un'unità, chi ha quote nelle sue rate): il figlio che
        // paga per la madre è associato senza unità. `ha_rate` serve al modulo per avvisare prima del rifiuto, quando la parte in
        // più non avrebbe dove stare (decisione 30.3).
        $conRate = RataQuote::whereHas('rata.pianoRate', fn ($p) => $p->where('condominio_id', $condominio->id))
            ->whereHas('rata', fn ($r) => $r->where('stato', 'emessa'))
            ->where('importo', '>', 0)
            ->distinct()
            ->pluck('anagrafica_id')
            ->flip();

        $persone = Anagrafica::delCondominio((int) $condominio->id)
            ->orderBy('nome')
            ->get(['id', 'nome', 'indirizzo', 'codice_fiscale'])
            ->map(fn (Anagrafica $a) => [
                'id'             => $a->id,
                'nome'           => $a->nome,
                'indirizzo'      => $a->indirizzo,
                'codice_fiscale' => $a->codice_fiscale,
                'ha_rate'        => isset($conRate[$a->id]),
            ])->values();

        $esercizio = $this->getEsercizioCorrente($condominio);
        
        $gestioni = $esercizio 
            ? $esercizio->gestioni()->select('gestioni.id', 'gestioni.nome', 'gestioni.tipo')->orderBy('gestioni.tipo')->get() 
            : [];

        return Inertia::render('gestionale/movimenti/incassi/IncassoRateNew', [
            'condominio' => $condominio,
            'esercizio'  => $esercizio,
            'risorse'    => $risorse,
            'condomini'  => $condomini,
            'persone'    => $persone,
            'immobili'   => $immobili,
            'gestioni'   => $gestioni,
            // Decisione 1311: dove la persona ha già rate (l'acconto nasce solo senza) e il debito dei saldi che nessun piano chiede ancora.
            'per_acconto' => [
                'gestioni_con_rate' => (object) app(\App\Services\Gestionale\AccontiDellePersone::class)->gestioniConRate((int) $condominio->id),
                // Coda 1078: dove la persona ha quote (persona → gestioni), per la frase «non ha quote nella gestione …» e il titolo del riquadro dell'acconto.
                'gestioni_con_quote' => (object) app(\App\Services\Gestionale\AccontiDellePersone::class)->gestioniConQuote((int) $condominio->id),
                'debiti_nei_saldi'  => (object) app(\App\Services\Gestionale\AccontiDellePersone::class)->debitiNeiSaldi((int) $condominio->id),
            ],
            // Tappa 7, decisione 1352 (2): l'interruttore «In anticipo, per le rate dell'anno dopo» e le rate dell'esercizio in corso ancora da pagare.
            'anticipo' => (function () use ($condominio, $esercizio) {
                $l = app(\App\Services\Gestionale\Incassi\AccontoPerLAnnoDopo::class)->perLaPagina($condominio, $esercizio);
                $l['rate_da_pagare'] = (object) $l['rate_da_pagare'];
                $l['per_esercizio'] = array_map(fn (array $e) => ['rate_da_pagare' => (object) $e['rate_da_pagare']] + $e, $l['per_esercizio']);

                return $l;
            })(),
            // Coda 1244 (decisione 1719): i bonifici segnalati dal portale e non ancora registrati, per persona, per «è questo?».
            'bonifici_segnalati' => (object) app(\App\Services\Gestionale\Incassi\BonificiSegnalati::class)->perLaPagina($condominio),
            'gestioni_a_parte' => array_keys(\App\Support\Portale\PosizioneDelPortale::gestioniAParte((int) $condominio->id)),
        ] + $this->debitoEreditato($condominio));
    }

    /**
     * Decisione 529: per la pagina dell'incasso, il debito ereditato di ogni erede non ancora in un piano (la riga «Debito ereditato da Ettore Fabbri …» che
     * l'erede pagante può coprire, anche senza altre rate), e le successioni con l'arretrato agli eredi, per l'avviso sulla rata del defunto. Una lettura
     * del debito ereditato per la pagina.
     *
     * @return array{debiti_ereditati: array<int, list<array<string, mixed>>>, successioni_dei_defunti: array<int, list<array<string, mixed>>>}
     */
    private function debitoEreditato(Condominio $condominio): array
    {
        $versamento = app(\App\Services\Gestionale\Accessori\VersamentoDegliEredi::class);
        $de = new \App\Services\Gestionale\Accessori\DebitoEreditato();
        $lettura = $de->perLaLettura((int) $condominio->id, \App\Helpers\DateHelper::oggiUtente());
        $eredi = array_keys($lettura['eredi']);
        $nomiGestioni = \App\Models\Gestione::where('condominio_id', $condominio->id)->pluck('nome', 'id');
        $debiti = [];
        foreach ($eredi as $erede) {
            foreach ($versamento->apertiDi((int) $condominio->id, (int) $erede, null, $lettura) as $a) {
                $debiti[(int) $erede][] = [
                    'subentro_id' => $a['subentro_id'], 'gestione_id' => $a['gestione_id'], 'gestione' => (string) ($nomiGestioni[$a['gestione_id']] ?? ''),
                    'da' => $a['da'], 'successione_del' => \Carbon\CarbonImmutable::parse($a['successione_del'])->format('d/m/Y'), 'aperto' => $a['aperto'],
                    'aperto_formattato' => \App\Helpers\MoneyHelper::format($a['aperto']),
                    // Decisione 539: per «Intestatario della ricevuta», il defunto senza la catena, e se c'è la catena (allora la ricevuta va all'erede).
                    'defunto' => $a['defunto'], 'catena' => $a['catena'],
                ];
            }
        }
        $successioni = [];
        foreach ($de->successioni((int) $condominio->id) as $s) {
            // Dopo che un piano ha preso le righe dell'arretrato degli eredi il debito è nella loro rata nuova: la pagina lo dice (`nel_piano`), e la scelta è
            // solo se registrare comunque il versamento al defunto.
            $nelPiano = $versamento->doveNelPiano($s);
            // Q5 della quarta prova (decisione 530): gli eredi di oggi, senza chi è morto a sua volta; «Versato da» uno dei suoi eredi si registra dalla sua
            // riga, e la domanda non lo conta fra quelli di cui copre la parte.
            $oggi = $versamento->erediDiOggi($de, $s);
            $successioni[(int) $s->anagrafica_uscente_id][] = [
                'subentro_id' => (int) $s->id, 'decesso' => $s->dataDellAtto()?->format('d/m/Y'),
                'nel_piano' => $nelPiano['dove'] ?? null, 'emessa' => (bool) ($nelPiano['emessa'] ?? false),
                'eredi' => $oggi['nomi'],
                'eredi_ids' => array_values(array_map('intval', array_keys(array_diff_key($oggi['pesi'], $oggi['catena'])))),
            ];
        }

        return ['debiti_ereditati' => $debiti, 'successioni_dei_defunti' => $successioni];
    }

    /**
     * Elabora, salva e contabilizza la registrazione di un incasso.
     * * Oltre ad affidare la creazione delle righe contabili alla StoreIncassoRateAction, 
     * questo metodo esegue operazioni di sincronizzazione dell'ecosistema:
     * 1. Ricalcola in tempo reale gli importi residui delle rate nello scadenziario dell'utente
     * (aggiornando lo stato in 'paid', 'partial' o 'pending').
     * 2. Intercetta e chiude automaticamente i "Task" di verifica incasso nella Inbox dell'amministratore 
     * se l'incasso è derivato da una segnalazione del condòmino.
     *
     * @param StoreIncassoRateRequest $request Request validata con payload rigoroso per l'operazione contabile.
     * @param Condominio $condominio L'istanza del condominio in cui si sta operando.
     * @param StoreIncassoRateAction $action L'Azione dedicata al salvataggio in Partita Doppia (Cassa vs Crediti).
     * @return \Illuminate\Http\RedirectResponse Reindirizzamento alla lista degli incassi con messaggio flash di successo.
     */
    public function store(StoreIncassoRateRequest $request, Condominio $condominio, StoreIncassoRateAction $action) 
    {
        // L'esercizio lo dice la data del versamento, dentro l'azione (1.13.0-beta.2). Senza un esercizio in corso, o con la data oltre la sua fine, il
        // rifiuto del servizio torna al modulo compilato con la frase e il suo codice (1125), non una pagina 500.
        // Decisione 1311: il versamento di chi non ha nessuna rata nella gestione è un acconto, e non passa dalle quote.
        if ($request->boolean('acconto')) {
            return $this->registraUnAcconto($request, $condominio);
        }

        // Coda 1092 (decisione 1377): il versamento con una data prima di versamenti già registrati. Con «Rimetti in ordine» si registra lui e quelli dopo
        // che cambiano rata si annullano e si registrano di nuovo, tutto insieme e solo se la proposta è quella che la finestra ha mostrato. Senza, se la
        // sua distribuzione mette su una quota più di quanto oggi resta (pagherebbe una rata che oggi risulta pagata da uno dopo), il modulo chiede la scelta;
        // sulle rate di oggi si registra come sempre, anche se la persona ha altri versamenti fuori dall'ordine delle date.
        $validated = $request->validated();
        $ordineDate = app(\App\Services\Gestionale\Incassi\OrdineDelleDate::class);
        $rimesso = null;
        try {
            if ($request->boolean('rimetti_in_ordine')) {
                $rimesso = $ordineDate->esegui($condominio, (int) $validated['pagante_id'], $validated, null, $validated['impronta_ordine'] ?? null);
                $scrittura = $rimesso['incasso'];
            } else {
                if (($proposta = $ordineDate->propostaDelModulo((int) $condominio->id, $validated)) !== null) {
                    return back()->withInput()->withErrors(['rimetti_in_ordine' => \App\Services\Gestionale\Incassi\OrdineDelleDate::fraseDellaScelta($proposta)]);
                }
                try {
                    $scrittura = $action->execute($validated, $condominio);
                } catch (\App\Exceptions\Gestionale\IncassoOltreLaQuotaException $e) {
                    // Coda 1120: qui il modulo non ha proposto «Rimetti in ordine» (la regola qui sopra), e la frase del rifiuto può dirlo.
                    throw $e->eIlModuloNonLoPropone();
                }
            }
        } catch (\DomainException $e) {
            // La proposta è cambiata fra la finestra e il clic (un altro incasso della persona nel frattempo): niente è scritto.
            return back()->withInput()->withErrors(['rimetti_in_ordine' => $e->getMessage()]);
        } catch (IncassoNonRegistrabileException $e) {
            // Conflitto di dominio, non guasto: l'incasso **non si poteva registrare**, e niente è
            // stato scritto. Si torna al modulo compilato con il motivo, invece della pagina 500
            // che l'amministratore si prendeva — perdendo la distribuzione appena fatta a mano.
            //
            // ⚠️ Si cattura **la famiglia, non il caso**. Questo `catch` era per tipo, e ogni
            // guardia nuova che sollevava un tipo non elencato tornava a produrre la 500: è
            // successo nella beta.43, di nuovo nella beta.48, e le tre guardie sulle
            // compensazioni a credito ci sono rimaste dentro fino alla beta.49. Con la base
            // comune una guardia nuova è coperta senza toccare questo file — ed è l'eccezione
            // stessa a dire, con `campo()`, su quale casella mostrare il messaggio.
            return back()->withInput()->withErrors([$e->campo() => $e->getMessage()]);
        }

        // --- AGGIORNAMENTO EVENTI SCADENZIARIO ---
        // Le coppie (rata, persona) che l'incasso ha davvero toccato, anche quella di chi ha versato per un altro e riceve
        // la parte in più (Coda 167): vedi `EventiRataCondomino::coppieToccate()`.
        $eventiRata = app(\App\Services\Gestionale\EventiRataCondomino::class);
        $coppie = $eventiRata->coppieToccate($scrittura);
        $rataIdsReali = $coppie->pluck(0)->unique()->values()->all();
        $eventiRata->allineaPagato($coppie);

        $restaAperta = $this->rispondeAllaSegnalazione($request, $condominio, $scrittura);

        // -------------------------------------------------------------
        // 2. SMART TASK KILLER: Uccisione Globale (Verifica incassi rata)
        // -------------------------------------------------------------
        if (!empty($rataIdsReali)) {
            // Si chiude la «verifica incassi» globale di una rata solo quando ogni sua quota è pagata: con la somma, lo
            // strapagamento di uno (la parte in più di chi ha versato per un altro, un anticipo) nascondeva il debito di
            // un altro (reperto S7 della Fase 1-bis della 1.11.0-beta.40).
            foreach (Rata::whereIn('id', $rataIdsReali)->get() as $rataPadre) {
                if ($eventiRata->rataSaldata($rataPadre)) {
                    $rataPadreId = (int) $rataPadre->id;

                    Evento::where('meta->type', 'controllo_incassi')
                        ->where(function($q) use ($rataPadreId) {
                            $q->where('meta->context->rata_id', $rataPadreId)
                              ->orWhere('meta->context->rata_id', (string) $rataPadreId);
                        })
                        ->where('is_completed', false)
                        ->update([
                            'is_completed' => true,
                            'completed_at' => now(),
                        ]);
                }
            }
        }

        // Svuotiamo la cache della inbox dell'admin una sola volta alla fine
        InboxService::clearAdminCache();

        // La (dd) della prova insieme: un versamento datato in un anno bloccato o approvato va nell'in corso al suo primo giorno (1096), e la pagina lo dice.
        $spostamento = \App\Services\Gestionale\Esercizi\EsercizioDellaData::per((int) $condominio->id, (string) $request->validated()['data_pagamento'])
            ->fraseDelloSpostamento('l\'incasso è andato');

        $rimessi = $rimesso === null ? null : \App\Services\Gestionale\Incassi\OrdineDelleDate::fraseDelRimesso($rimesso);
        $frasi = array_filter([$spostamento, $rimessi, $restaAperta]);

        return to_route('admin.gestionale.movimenti-rate.index', $condominio)
            ->with($this->flashSuccess($frasi !== [] ? 'Incasso registrato. ' . implode(' ', $frasi) : 'Incasso registrato con successo.'));
    }

    /**
     * La segnalazione del bonifico dal portale: l'incasso (o l'acconto) chiude il suo compito, o lo studio ha detto che è un altro versamento.
     *
     * @return string|null la frase per lo studio quando il compito da cui è partito resta aperto, perché l'incasso è di un'altra persona
     */
    private function rispondeAllaSegnalazione(StoreIncassoRateRequest $request, Condominio $condominio, \App\Models\Gestionale\ScritturaContabile $scrittura): ?string
    {
        $restaAperta = null;
        // Chiusura del Task Admin: il compito a cui il versamento risponde.
        $task = $this->compitoDelBonifico($condominio, $request->validated('related_task_id'));
        // La pagina aperta da un compito, con la persona cambiata: può riguardarlo lo stesso. Il caso: Sarti segnala la rata 1 e muore, e dal suo compito lo
        // studio registra a Dolci il debito ereditato. Se la risposta è già per un altro bonifico («Sì, è questo»), il compito di partenza resta aperto.
        $diPartenza = $this->compitoDelBonifico($condominio, $request->validated('dal_compito_id'));
        if ($task !== null && $diPartenza !== null && ! $diPartenza->is($task)) {
            $restaAperta = self::restaInDaFare($diPartenza);
        }
        $task ??= $diPartenza;

        if ($task !== null && ! \App\Services\Gestionale\SegnalazioneDelBonifico::laRiguarda($task, $scrittura, (int) $request->validated('pagante_id'),
            $request->validated('versato_da_id') === null ? null : (int) $request->validated('versato_da_id'))) {
            $restaAperta = self::restaInDaFare($task);
        } elseif ($task !== null) {
            $eraAperto = ! $task->is_completed;
            if ($eraAperto) {
                $task->update([
                    'is_completed' => true,
                    'completed_at' => now(),
                ]);
            }
            // La segnalazione del bonifico non resta «in verifica»: la rata segnalata si riallinea alle quote (pagata, in parte, o di nuovo da versare
            // se l'incasso è andato su altre rate), e il portale dice dove è andato il versamento. «Bonifico rivisto» parte solo se il compito si
            // chiude adesso: un secondo incasso dallo stesso collegamento non lo rimanda.
            app(\App\Services\Gestionale\SegnalazioneDelBonifico::class)->chiusa($task, $scrittura, avvisa: $eraAperto);
        }

        // Coda 1244 (decisione 1719): «No, è un altro versamento» sui bonifici segnalati dalla persona. I loro compiti restano aperti.
        app(\App\Services\Gestionale\Incassi\BonificiSegnalati::class)->eUnAltroVersamento($condominio, (int) $request->validated('pagante_id'),
            array_map('intval', $request->validated('altro_versamento_di') ?? []), $scrittura);

        return $restaAperta;
    }

    /**
     * Il compito di un bonifico segnalato di **questo** condominio: l'id arriva dal browser, e con `Evento::find()` si chiudeva un'attività di qualunque
     * palazzo. E solo quello di un bonifico, che è quello che porta qui con «Registra l'incasso»: un incasso non chiude una segnalazione di guasto o un'altra
     * scadenza dell'agenda. Se non c'è — cancellato nel frattempo, di un altro condominio o di un altro tipo — l'incasso resta registrato e non si chiude niente.
     */
    private function compitoDelBonifico(Condominio $condominio, int|string|null $id): ?Evento
    {
        $compito = $id === null ? null : Evento::whereHas('condomini', fn ($q) => $q->where('condomini.id', $condominio->id))->find((int) $id);

        return $compito !== null && \App\Services\Gestionale\RispostePromemoria::eUnBonificoSegnalato($compito) ? $compito : null;
    }

    /** La frase per lo studio quando il compito da cui è partito l'incasso resta aperto. */
    private static function restaInDaFare(Evento $compito): ?string
    {
        return $compito->is_completed ? null : 'Il bonifico segnalato da ' . $compito->anagrafiche()->pluck('nome')->implode(', ')
            . ' resta in «Da fare»: questo versamento è di un\'altra persona.';
    }

    /**
     * Il versamento di chi non ha ancora una rata nella gestione, registrato come acconto della persona (decisione 1311, Coda 1042). Il rifiuto dell'azione
     * (la persona ha una rata) torna al modulo con la sua frase, come ogni guardia dell'incasso.
     */
    private function registraUnAcconto(StoreIncassoRateRequest $request, Condominio $condominio): \Illuminate\Http\RedirectResponse
    {
        try {
            $scrittura = app(\App\Actions\Gestionale\Movimenti\RegistraAccontoAction::class)->execute($request->validated(), $condominio);
        } catch (IncassoNonRegistrabileException $e) {
            return back()->withInput()->withErrors([$e->campo() => $e->getMessage()]);
        }
        $restaAperta = $this->rispondeAllaSegnalazione($request, $condominio, $scrittura);
        InboxService::clearAdminCache();

        $nome = (string) Anagrafica::whereKey((int) $request->validated('pagante_id'))->value('nome');
        $versatoDa = (int) $request->validated('versato_da_id');
        if ($versatoDa !== 0 && $versatoDa !== (int) $request->validated('pagante_id')) {
            $nome .= ', versato da ' . Anagrafica::whereKey($versatoDa)->value('nome') . ',';
        }
        $spostamento = \App\Services\Gestionale\Esercizi\EsercizioDellaData::per((int) $condominio->id, (string) $request->validated('data_pagamento'))
            ->fraseDelloSpostamento('l\'acconto è andato');
        $importo = \App\Helpers\MoneyHelper::format((int) $scrittura->righe()->where('tipo_riga', 'dare')->sum('importo'));
        // «In anticipo» (1352 (2)): sta da parte per le rate dell'esercizio dopo, e lo scalo lo propone da lì.
        $seguito = $scrittura->acconto_anno_dopo
            ? "Acconto di {$importo} di {$nome} registrato per le rate dell'esercizio dopo. Lo scali dalla prima rata di quell'esercizio, quando la emetti."
            : "Acconto di {$importo} di {$nome} registrato. Lo scali dalla prima rata, quando la emetti.";

        return to_route('admin.gestionale.movimenti-rate.index', $condominio)->with($this->flashSuccess(implode(' ', array_filter([$seguito, $spostamento, $restaAperta]))));
    }

    /**
     * Mostra il dettaglio di un singolo incasso.
     * Recupera le informazioni estese della scrittura contabile, il pagante,
     * il conto di accredito e la scomposizione delle rate pagate con questo versamento.
     *
     * @param Condominio $condominio Il condominio di appartenenza.
     * @param string|int $scrittura L'ID della scrittura contabile (l'incasso) da visualizzare.
     * @return \Inertia\Response
     */
    public function show(Condominio $condominio, string|int $scrittura)
    {
        $scrittura = \App\Models\Gestionale\ScritturaContabile::findOrFail($scrittura);

        \Illuminate\Support\Facades\Log::info("IncassoRateController@show reached", [
            'condominio_id' => $condominio->id,
            'scrittura_id' => $scrittura->id,
            'tipo_movimento' => is_object($scrittura->tipo_movimento) ? $scrittura->tipo_movimento->value : $scrittura->tipo_movimento,
        ]);

        // Verifica di sicurezza base
        if ((int) $scrittura->condominio_id !== (int) $condominio->id || $scrittura->tipo_movimento !== \App\Enums\TipoMovimentoContabile::INCASSO_RATA) {
            \Illuminate\Support\Facades\Log::error("IncassoRateController@show ABORT 404", [
                'condominio_id_match' => (int) $scrittura->condominio_id === (int) $condominio->id,
                'tipo_match' => $scrittura->tipo_movimento === \App\Enums\TipoMovimentoContabile::INCASSO_RATA,
            ]);
            abort(404);
        }

        // Eager loading per tutte le informazioni di dettaglio
        $scrittura->load([
            'righe.anagrafica',
            'righe.cassa',
            'righe.riferimento',
            'quotePagate.rata.pianoRate.gestione',
            ...\App\Services\Gestionale\GestioniDellaScrittura::RELAZIONI,
            'quotePagate.immobile',
            'figlie.quotePagate.rata.pianoRate.gestione',
            'figlie.quotePagate.immobile',
            'figlie.righe.anagrafica',
        ]);

        // Chi l'ha registrato (1.12.0-beta.3: il salvataggio scrive `created_by`; gli incassi di prima non l'hanno).
        $utenteCreatore = $scrittura->created_by ? DB::table('users')->where('id', $scrittura->created_by)->value('name') : null;

        // Lo storno: chi l'ha fatto e quando, dalla rettifica; perché, dall'incasso (la natura, decisione 217). Il ramo di prima leggeva
        // `stato === 'stornato'`, un valore che la colonna non ammette (lo storno scrive «annullata»): non trovava mai niente.
        // Con l'incasso in un esercizio approvato o bloccato l'incasso resta «registrata» e la natura sta sulla rettifica (decisione 1081, tabella stato ×
        // azione riga X07): lo storno si riconosce dalla rettifica.
        $stornato = \App\Actions\Gestionale\Movimenti\StornoIncassoRateAction::giaStornata((int) $scrittura->id);
        $rettifica = $stornato
            ? ScritturaContabile::where('scrittura_padre_id', $scrittura->id)->where('tipo_movimento', TipoMovimentoContabile::RETTIFICA->value)->orderBy('id')->first()
            : null;
        $utenteStornatore = $rettifica?->created_by ? DB::table('users')->where('id', $rettifica->created_by)->value('name') : null;
        $natura = \App\Enums\NaturaStorno::tryFrom((string) ($scrittura->natura_storno ?? $rettifica?->natura_storno));

        // Recuperiamo anche i formati frontend se vogliamo riciclare le stesse strutture logiche
        $formattato = clone $scrittura;
        $formattato = $this->incassoService->formatMovimentoForFrontend($formattato);

        $listaPalazzi = CondominioResource::collection($this->getCondomini())->resolve();
        $esercizio = $this->getEsercizioCorrente($condominio);
        $lettura = app(\App\Services\Gestionale\Accessori\VersamentoDegliEredi::class)->nelDettaglio($scrittura);
        [$haPagato, $spaccato] = $this->chiHaPagato($scrittura, $formattato, $lettura);

        return Inertia::render('gestionale/movimenti/incassi/IncassoRateShow', [
            'condominio'       => new CondominioResource($condominio),
            'esercizio'        => $esercizio,
            'condomini'        => $listaPalazzi,
            // Solo i campi che la pagina legge (S12 del rigiro della Fase 1-bis): con le relazioni caricate partivano
            // anche le anagrafiche intere delle righe — codice fiscale, email, telefono — che la pagina non mostra.
            // Il resto lo legge da `incassoFormatted`.
            'incasso'          => $scrittura->only(['id', 'numero_protocollo', 'stato', 'causale', 'data_competenza', 'updated_at']),
            // A5 (1.13.0-beta.2, K85): stornato anche quando l'originale resta «registrata» in un anno approvato o bloccato (decisione 1081).
            'stornato'         => $stornato,
            'incassoFormatted' => $formattato,
            // Quanto del versamento va a ogni gestione, quando non è tutto dell'intestazione (`GestioniDellaScrittura`); altrimenti null, e vale il nome.
            'gestioni'         => \App\Services\Gestionale\GestioniDellaScrittura::di($scrittura),
            // Decisione 538: «Ha pagato» è chi ha pagato davvero, e il totale si divide fra il debito ereditato e le sue rate quando c'è una parte ereditata.
            'ha_pagato'        => $haPagato,
            'spaccato'         => $spaccato,
            // Decisione 539 (4): a chi è intestata la ricevuta del versamento di un erede, se non è lui (la scelta di serie); null altrimenti.
            'ricevuta_intestata_a' => IncassoRateService::ricevutaIntestataA($lettura),
            'utenteCreatore'   => $utenteCreatore,
            'utenteStornatore' => $utenteStornatore,
            // A che cosa va il versamento e chi l'ha dichiarato (decisioni 217 e 218). Si corregge stornando e registrando di nuovo.
            'imputazione'      => [
                'codice' => $scrittura->imputazione,
                'testo'  => \App\Services\Gestionale\Incassi\OrdineImputazione::etichetta($scrittura->imputazione),
                'nota'   => $scrittura->imputazione_nota,
            ],
            // Le date come `Y-m-d`: il giorno in cui si è stornato (nel calendario dell'amministratore) e quello da cui lo storno vale.
            'storno'           => $rettifica ? [
                'stornato_il'  => $rettifica->created_at?->copy()->setTimezone(config('app.user_timezone', 'Europe/Rome'))->format('Y-m-d'),
                'vale_dal'     => $rettifica->data_competenza?->format('Y-m-d'),
                'protocollo'   => $rettifica->numero_protocollo,
                'natura'       => $natura?->value,
                'natura_testo' => $natura?->etichetta(($formattato['importo_totale_cents'] ?? 0) === 0) ?? 'Natura non dichiarata: stornato prima che il programma la chiedesse',
            ] : null,
            // Le emissioni della sua ricevuta, dalla più recente: stampata, inviata a chi, in coda, non partita (decisione 201).
            'emissioni'        => RicevuteIncassiController::emissioniDi($scrittura),
            // Gli invii della ricevuta che «Riprova» può ancora rimandare: senza, il pulsante non c'è.
            'da_riprovare'     => app(\App\Services\Gestionale\Ricevute\EmissioneRicevute::class)->daRiprovare($condominio, [(int) $scrittura->id])->count(),
            // Con la coda `sync` le email partono dentro la richiesta: l'avviso di un invio rimasto in coda lo dice.
            'email_subito'     => \App\Services\Gestionale\Ricevute\EmissioneRicevute::tettoMessaggi() !== null,
        ]);
    }

    /**
     * Decisione 538: chi ha pagato davvero, per «Ha pagato» del dettaglio, e lo spaccato del totale. La regola di «Ha pagato» è una sola, qui e nell'elenco
     * degli incassi ({@see IncassoRateService::haPagato()}); lo spaccato «Sul debito ereditato» / «Sulle sue rate» solo per il versamento di un erede.
     *
     * @param array<string, mixed> $formattato {@see IncassoRateService::formatMovimentoForFrontend()}
     * @param array<string, mixed>|null $lettura {@see \App\Services\Gestionale\Accessori\VersamentoDegliEredi::nelDettaglio()}
     * @return array{0: array{nome: string, sotto: ?string, versato_da: ?string}, 1: array{sul_debito_ereditato: int, sulle_sue_rate: int}|null}
     */
    private function chiHaPagato(ScritturaContabile $scrittura, array $formattato, ?array $lettura): array
    {
        $haPagato = IncassoRateService::haPagato($scrittura, $formattato, $lettura);
        if ($lettura === null || $lettura['erede'] === null) {
            return [$haPagato, null];
        }
        $ereditato = $lettura['sul_debito_ereditato'];

        return [$haPagato, ['sul_debito_ereditato' => $ereditato, 'sulle_sue_rate' => max(0, (int) ($formattato['importo_totale_cents'] ?? 0) - $ereditato)]];
    }
}
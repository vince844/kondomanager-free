<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\Movimenti;

use App\Services\Gestionale\Inbox\CompitoPagareDellaFattura;
use App\Services\RegistroModifiche\GestiDelRegistro;
use App\Services\RegistroModifiche\RegistroModifiche;
use App\Traits\OrdinaElenco;
use App\Services\Documenti\ArchivioDocumenti;

use App\Enums\StatoPagamentoFattura;
use App\Enums\TipoMovimentoContabile;
use App\Exceptions\Pagamenti\FatturaModificaVietataException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Gestionale\Movimenti\StoreFatturaDocumentoRequest;
use App\Http\Requests\Gestionale\Movimenti\StoreFatturaRequest;
use App\Http\Requests\Gestionale\Movimenti\UpdateFatturaRequest;
use App\Http\Resources\Condominio\CondominioResource;
use App\Models\Condominio;
use App\Models\Documento;
use App\Models\Esercizio;
use App\Models\Fornitore;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\ContributoVersato;
use App\Models\Gestionale\FatturaCopertura;
use App\Models\Gestionale\FatturaPassiva;
use App\Models\Gestionale\ScritturaContabile;
use App\Models\Immobile;
use App\Models\Saldo;
use App\Services\Gestionale\Duplicati\CollisioneUnicaFattura;
use App\Services\Gestionale\FatturaPassivaService;
use App\Services\Gestionale\PagamentoFornitoreService;
use App\Services\Gestionale\RegolazioniSuVoceDiEntrata;
use App\Services\Gestionale\SpesaPerVoceService;
use App\Traits\HandleFlashMessages;
use App\Traits\HasCondomini;
use App\Traits\HasEsercizio;
use App\Traits\PaginaElenco;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Controller per la gestione delle Fatture Passive (Ciclo Passivo).
 * * Gestisce la visualizzazione, la creazione, l'eliminazione sicura e il download
 * dei documenti fiscali passivi (fatture fornitori e note di credito) per un condominio.
 */
class FatturaPassivaController extends Controller
{
    use OrdinaElenco;

    /**
     * Le colonne ordinabili dell'elenco fatture passive.
     *
     * ⚠️ **«Fornitore & Documento» non c'è**, perché a video quella intestazione è dichiarata
     * `enableSorting: false` da prima di questa beta. Ammetterla qui sarebbe configurazione
     * morta: il server accetterebbe una chiave che nessuno può chiedere.
     */
    public static function colonneOrdinabili(): array
    {
        return [
            'data_documento'     => 'data_documento',
            'stato_approvazione' => 'stato_approvazione',
            'stato_pagamento'    => 'stato_pagamento',
            'totale_documento'   => 'totale_documento',
        ];
    }

    use HandleFlashMessages, HasCondomini, HasEsercizio, PaginaElenco;

    /**
     * Inizializza il controller iniettando il service per le fatture passive.
     *
     * @param  FatturaPassivaService  $service  Il servizio che contiene la logica di business e la partita doppia.
     */
    public function __construct(
        private FatturaPassivaService $service,
        private SpesaPerVoceService $spesaPerVoce,
    ) {}

    /**
     * Mostra l'elenco delle fatture passive del condominio selezionato.
     *
     * Permette di filtrare i documenti per stato di pagamento, stato di approvazione, testo libero
     * (numero documento o ragione sociale del fornitore) e intervallo di data documento.
     *
     * @param  Request  $request  La richiesta HTTP contenente i filtri (search, stato_pagamento, data_da, data_a, ecc).
     * @param  Condominio  $condominio  Il condominio di cui si stanno visualizzando le fatture.
     * @return Response Vista Inertia con i dati paginati e le statistiche sommarie.
     */
    public function index(Request $request, Condominio $condominio): Response
    {
        // I due parametri dell'ordinamento si validano qui: questo elenco non ha una
        // FormRequest, e il nome della colonna finisce dentro `orderBy()`.
        $ordinamento = $request->validate(self::regoleOrdinamento(array_keys(self::colonneOrdinabili())) + [
            'per_page' => ['sometimes', 'integer'],
        ]);

        // Le righe per pagina si risolvono qui, una volta: la scelta esplicita se c'è, altrimenti
        // quella che l'utente aveva già fatto su questo elenco, altrimenti le impostazioni generali.
        $ordinamento['per_page'] = $this->righePerPagina($request);

        // Le note nate da uno storno: le riconosce il legame sulla fattura stornata (`stornata_da_id`), che hanno anche le note più vecchie senza
        // `dati_extra.nota_storno`. Una query per tutto l'elenco: serve al filtro delle aperte, alle due cifre in testa e al menu di ogni riga.
        $idNoteDaStorno = PagamentoFornitoreService::idNoteNateDaStorno($condominio->id);

        // La card «Da ratificare» e il suo filtro seguono la regola del badge (Coda 1061): anche la fattura sbloccata con «Paga per l'urgenza» aspetta la
        // ratifica, e il solo stato `sforo_motivato` la lasciava fuori. Una stornata non aspetta niente.
        $daRatificare = \App\Services\Assemblee\RatificaDelloSforo::daRatificare($condominio)->modelKeys();

        $fatture = FatturaPassiva::where('condominio_id', $condominio->id)
            // `coperture`, `pianiRate`, `scritture` ed `esercizio` servono a
            // motivoBloccoEliminazione(): caricate qui una volta, invece di
            // sette query per riga moltiplicate per le venti righe di pagina.
            // `noteCollegate` e `fatturaRettificata` (Coda 165, 1.11.0-beta.36): le guardie di storno ed eliminazione
            // guardano le note collegate, e il menu della nota dice quale fattura rettifica.
            ->with(['fornitore', 'righe', 'documenti', 'coperture', 'pianiRate', 'scritture', 'esercizio',
                'noteCollegate', 'fatturaRettificata:id,numero_documento,data_documento'])
            ->when($request->stato_pagamento, fn ($q, $v) => $q->where('stato_pagamento', $v))
            // La nota dello storno nasce «aperta» (lo stato serve all'eliminazione, che riporta in vita la fattura), ma non ha niente da pagare: fuori
            // dalle aperte.
            ->when($request->stato_pagamento === StatoPagamentoFattura::APERTA->value && $idNoteDaStorno !== [], fn ($q) => $q->whereNotIn('id', $idNoteDaStorno))
            ->when($request->stato_approvazione === 'sforo_motivato', fn ($q) => $q->whereIn('id', $daRatificare),
                fn ($q) => $q->when($request->stato_approvazione, fn ($w, $v) => $w->where('stato_approvazione', $v)))
            // Fra parentesi (Code 190 e 595): senza, l'«oppure» del fornitore usciva dal condominio e dai filtri di stato.
            ->when($request->search, fn ($q, $v) => $q->where(fn ($w) => $w->where('numero_documento', 'like', "%{$v}%")
                ->orWhereHas('fornitore', fn ($qf) => $qf->where('ragione_sociale', 'like', "%{$v}%"))))
            ->when($request->data_da, fn ($q, $v) => $q->whereDate('data_documento', '>=', $v))
            ->when($request->data_a, fn ($q, $v) => $q->whereDate('data_documento', '<=', $v))
            // Le fatture con una riga su un'unità: le spese personali (la riga «Spese personali chieste con le rate» del riepilogo porta qui).
            ->when($request->boolean('con_unita'), fn ($q) => $q->whereExists(fn ($r) => $r->select(\Illuminate\Support\Facades\DB::raw(1))->from('righe_fattura')
                ->whereColumn('righe_fattura.fattura_passiva_id', 'fatture_passive.id')->whereNotNull('righe_fattura.immobile_id')))
            ->tap(fn ($q) => $this->ordina($q, $ordinamento, self::colonneOrdinabili(), predefinita: 'data_documento', versoPredefinito: 'desc'))
            // ⚠️ **`per_page` era cablato a 20**: il selettore delle righe cambiava e l'elenco
            // restava fermo. È la variante più muta dei difetti segnalati sul forum — il
            // valore non si perde per strada, non viene proprio letto.
            ->paginate($ordinamento['per_page'])
            ->withQueryString();

        // Il motivo del divieto viaggia col dato, non ricostruito dal frontend:
        // `null` significa eliminabile. Finché il menu deduceva da sé chi fosse
        // eliminabile, guardava due condizioni su sette e sbagliava in entrambi
        // i versi — nascondeva la voce senza spiegare, o la mostrava e poi il
        // server la rifiutava.
        // ⚠️ **Il frontend non può calcolare da sé se una nota è nata da uno storno.** Le note
        // generate prima della Coda 124 non hanno `dati_extra.nota_storno`, e il legame che le
        // identifica sta sull'ALTRO documento (`stornata_da_id` sulla fattura originale): un menù
        // che guarda solo la chiave le offre ancora «Registra pagamento», e il form si apre senza
        // trovarle nelle pendenze — il vicolo cieco muto che la Coda 124 dichiarava chiuso.
        // L'insieme si raccoglie in **una** query per tutto l'elenco, non una per fattura (`$idNoteDaStorno`, in testa).
        // Trovato dalla Fase 1-bis della beta.20, Coda 133.
        // 1.12.0-beta.13 (R12, decisione 561): le fatture con la delibera della ratifica, lette una volta per tutto l'elenco.
        $ratificate = \App\Http\Controllers\Assemblee\RatificaPerLePagine::ratificate((int) $condominio->id);
        // I rendiconti approvati degli esercizi della pagina, con una lettura sola: dopo «Approva il …» la spesa oltre il preventivo è approvata con il rendiconto.
        $rendicontiApprovati = \App\Http\Controllers\Assemblee\RatificaPerLePagine::rendicontiApprovati($fatture->getCollection()->pluck('esercizio_id')->all());

        // Coda 981: lo storno aggancia solo quando la nota va dall'anno chiuso nell'in corso; senza un anno approvato o bloccato la frase non si cerca.
        $anniChiusi = Esercizio::query()->where('condominio_id', $condominio->id)->whereIn('stato', Esercizio::CHIUSI_ALLA_SCRITTURA)->exists();

        $fatture->through(function (FatturaPassiva $fattura) use ($idNoteDaStorno, $ratificate, $anniChiusi, $rendicontiApprovati) {
            // Lo storno ha la sua guardia sul model come l'eliminazione, e l'avviso per il piano che ha già incassato
            // (1.11.0-beta.35, R1 della Fase 1-bis): il menu mostra lo stesso motivo che applicherebbe il server.
            $fattura->append(['motivo_blocco_eliminazione', 'motivo_blocco_storno', 'avviso_storno']);
            $eNataDaStorno = ! empty($fattura->dati_extra['nota_storno'] ?? null) || in_array($fattura->id, $idNoteDaStorno, true);
            $fattura->setAttribute('e_nata_da_storno', $eNataDaStorno);
            // Coda 981 (decisione 1190): la conferma dello storno dice prima se la nota aggancia la gestione all'in corso. Solo dove lo storno si offre.
            $fattura->setAttribute('aggancio_storno', $anniChiusi && ! $eNataDaStorno && $fattura->stato_pagamento !== StatoPagamentoFattura::STORNATA
                && $fattura->motivo_blocco_storno === null ? \App\Services\Gestionale\Esercizi\AggancioDelloStorno::frase($fattura) : null);
            // Coda 165: perché questa nota non si collega a una fattura — `null` se si può. Sulle fatture non serve.
            $fattura->setAttribute('motivo_blocco_collegamento', $fattura->tipo_documento === 'nota_credito'
                ? $fattura->motivoBloccoCollegamento($eNataDaStorno)
                : null);
            // La ratifica (R12): aspetta la delibera (in sforo, o sbloccata per l'urgenza con il motivo), lo stato in parole, di quanto supera il preventivo.
            foreach (\App\Http\Controllers\Assemblee\RatificaPerLePagine::perLaRiga($fattura, $ratificate, $rendicontiApprovati) as $chiave => $valore) {
                $fattura->setAttribute($chiave, $valore);
            }

            return $fattura;
        });

        $listaCondomini = CondominioResource::collection($this->getCondomini())->resolve();
        $esercizio = $this->getEsercizioCorrente($condominio);

        // beta.30 — ponte verso il Libro Giornale. Una Regolazione Immediata non crea
        // mai una riga in `fatture_passive`, quindi in questa pagina non comparirà mai:
        // è corretto, ma il pulsante per crearle sta proprio in questa toolbar, e chi
        // le registra da qui poi non le ritrova da qui («ho fatto 2 registrazioni ma non
        // si trovano da nessuna parte» — segnalazione di un amministratore in beta.29).
        // Stesse condizioni della query del Libro Giornale, così il numero mostrato
        // coincide con quello che si trova cliccando.
        $regolazioniImmediate = $esercizio
            ? ScritturaContabile::where('condominio_id', $condominio->id)
                ->where('esercizio_id', $esercizio->id)
                ->where('tipo_movimento', TipoMovimentoContabile::REGOLAZIONE_IMMEDIATA)
                ->count()
            : 0;

        $daPagare = $this->importoDaPagare((int) $condominio->id, $idNoteDaStorno);

        $stats = [
            // Il clic sulla cifra filtra le aperte: conta le stesse, senza le note dello storno.
            'totale_aperte' => FatturaPassiva::where('condominio_id', $condominio->id)->where('stato_pagamento', StatoPagamentoFattura::APERTA)
                ->when($idNoteDaStorno !== [], fn ($q) => $q->whereNotIn('id', $idNoteDaStorno))->count(),
            'totale_sfori' => count($daRatificare),
            'importo_da_pagare' => $daPagare['totale'],
            // Quanta parte di quella cifra resta su fatture pagate in parte: «Fatture aperte» accanto non le conta, e la card lo dice.
            'importo_parziali' => $daPagare['parziali'],
            'numero_parziali' => $daPagare['quante_parziali'],
        ];

        return Inertia::render('gestionale/movimenti/fatture/FatturaRegisterList', [
            'sort'      => $ordinamento['sort'] ?? null,
            'direction' => $ordinamento['direction'] ?? null,
            'condominio' => $condominio,
            'fatture' => $fatture,
            'stats' => $stats,
            'regolazioniImmediate' => $regolazioniImmediate,
            // Coda 287: le regolazioni immediate non stornate scritte su una voce che oggi non è di spesa, di tutto il condominio della rotta
            // (anche degli esercizi chiusi: lo storno passa e si registra nell'esercizio aperto). La pagina le mostra in un blocco a sé finché ce n'è una.
            'regolazioniSuVoceDiEntrata' => app(RegolazioniSuVoceDiEntrata::class)->delCondominio($condominio->id),
            // Coda 687 (decisione 507): le fatture che una modifica ha già spostato su un'altra gestione o spogliato di «Fuori preventivo», in sola lettura,
            // con la correzione proposta; la fa l'amministratore, fattura per fattura (`riportaComeEra`).
            'fattureToccateDallaModifica' => app(\App\Services\Gestionale\FattureToccateDallaModifica::class)->perCondominio((int) $condominio->id),
            'esercizio' => $esercizio,
            'condomini' => $listaCondomini,
            'statiPagamento' => collect(StatoPagamentoFattura::cases())->map(fn ($c) => [
                'value' => $c->value,
                'label' => $c->label(),
            ])->values(),
            'filters' => $request->only(['stato_pagamento', 'stato_approvazione', 'search', 'data_da', 'data_a', 'con_unita']),
        ]);
    }

    /**
     * «Importo da pagare» in testa all'elenco, in centesimi: il resto di ogni documento aperto o pagato in parte (il netto meno ciò che pagamenti e
     * compensazioni hanno già chiuso, come `PagamentoFornitoreService::ricalcolaStatoFattura`). Le note di credito vere del fornitore tolgono il loro
     * resto; le note dello storno no: non hanno niente da pagare, e la fattura che annullano è già fuori perché «stornata».
     *
     * @param  list<int>  $idNoteDaStorno
     * @return array{totale:int, parziali:int, quante_parziali:int}
     */
    private function importoDaPagare(int $condominioId, array $idNoteDaStorno): array
    {
        $documenti = FatturaPassiva::where('condominio_id', $condominioId)
            ->whereIn('stato_pagamento', [StatoPagamentoFattura::APERTA, StatoPagamentoFattura::PARZIALE])
            ->when($idNoteDaStorno !== [], fn ($q) => $q->whereNotIn('id', $idNoteDaStorno))
            ->get(['id', 'netto_a_pagare', 'dati_extra', 'stato_pagamento'])
            ->reject(fn (FatturaPassiva $f) => ! empty($f->dati_extra['nota_storno'] ?? null));
        if ($documenti->isEmpty()) {
            return ['totale' => 0, 'parziali' => 0, 'quante_parziali' => 0];
        }

        $chiuso = DB::table('fattura_scrittura')->whereIn('fattura_passiva_id', $documenti->pluck('id')->all())
            ->whereIn('tipo', [\App\Enums\TipoAllocazioneFattura::PAGAMENTO->value, \App\Enums\TipoAllocazioneFattura::COMPENSAZIONE->value])
            ->groupBy('fattura_passiva_id')->selectRaw('fattura_passiva_id, SUM(importo_allocato) as chiuso')->pluck('chiuso', 'fattura_passiva_id');

        $resto = function (FatturaPassiva $f) use ($chiuso): int {
            $netto = (int) $f->netto_a_pagare;
            $resto = max(0, abs($netto) - abs((int) ($chiuso[$f->id] ?? 0)));

            return $netto < 0 ? -$resto : $resto;
        };
        // Le fatture (non le note) pagate in parte, per la riga sotto la cifra.
        $parziali = $documenti->filter(fn (FatturaPassiva $f) => $f->stato_pagamento === StatoPagamentoFattura::PARZIALE && (int) $f->netto_a_pagare > 0);

        return ['totale' => (int) $documenti->sum($resto), 'parziali' => (int) $parziali->sum($resto), 'quante_parziali' => $parziali->count()];
    }

    /**
     * Mostra il form per la registrazione di una nuova fattura passiva.
     *
     * Prepara e calcola dinamicamente:
     * - I saldi residui reali per il controllo sfori (Budget Cap).
     * - I fondi di riserva e le capienze per le fatture pregresse (Rata 0).
     * - Lo storico recente per la prevenzione dei duplicati.
     *
     * @param  Condominio  $condominio  Il condominio in cui si sta registrando la fattura.
     * @return Response Vista Inertia contenente il "Matrix Workspace" e tutte le dipendenze calcolate.
     */
    public function create(Condominio $condominio, Request $request): Response
    {
        $listaCondomini = CondominioResource::collection($this->getCondomini())->resolve();
        $esercizio = $this->getEsercizioCorrente($condominio);

        $contestoBudget = $this->prepareContestoBudget($condominio, $esercizio);

        return Inertia::render('gestionale/movimenti/fatture/FatturaRegisterNew', [
            'condominio' => $condominio,
            'esercizio' => $esercizio,
            'condomini' => $listaCondomini,
            // ⚠️ Deciso il 02/09/2026, aprendo la riprogettazione della UI: due pulsanti
            // della stessa toolbar (`DataTableToolbar.vue`) puntano alla stessa rotta —
            // «due porte, una stanza», la decisione di apertura della beta.14 — ma devono
            // aprire porte VISIVAMENTE diverse: «Importa XML» mostra subito la dropzone,
            // «Nuova fattura» il form vuoto. `?modo=xml` è la sola differenza fra le due
            // `Link`; qualunque altro valore (o l'assenza del parametro) resta manuale.
            'modalita_ingresso' => $request->query('modo') === 'xml' ? 'xml' : 'manuale',
            /*
             * ⚠️ **Senza codice fiscale il controllo «questa fattura è di questo
             * palazzo?» non può girare, e prima taceva.** Leggendo un XML si confronta
             * il `CessionarioCommittente` del file col codice fiscale del condominio
             * (ImportaFatturaXmlController): se il condominio non ce l'ha, la guardia si
             * salta — giustamente, non c'è niente da confrontare — ma l'amministratore
             * non lo sapeva, e si ritrovava senza rete credendo di averla.
             *
             * Il caso non è teorico: la creazione a mano pretende il campo
             * (CreateCondominioRequest: `required`), ma **l'importatore Danea può creare
             * un condominio senza** — tanto che ha già un controllo post-import apposta
             * (`Controlli\Verificatori\CodiceFiscaleDelCondominio`). Cioè capita
             * proprio a chi sta caricando lo storico, che è anche chi più probabilmente
             * importerà XML subito dopo. Misurato il 03/09/2026: 4 condomìni su 8 nel
             * database di sviluppo hanno `codice_fiscale` a null.
             */
            'condominio_senza_codice_fiscale' => trim((string) $condominio->codice_fiscale) === '',
            ...$contestoBudget,
            'gestioni' => $condominio->gestioni()
                ->where('gestioni.attiva', true)
                ->with('esercizi:id')
                ->get()
                ->map(function ($gestione) {
                    return [
                        'id' => $gestione->id,
                        'nome' => $gestione->nome,
                        'tipo' => $gestione->tipo,
                        'esercizio_ids' => $gestione->esercizi->pluck('id')->toArray(),
                        'data_inizio' => $gestione->data_inizio?->toDateString(),
                        'data_fine' => $gestione->data_fine?->toDateString(),
                    ];
                }),

            'banche' => Cassa::where('condominio_id', $condominio->id)
                ->where('attiva', true)
                ->where('tipo', '!=', 'fondo')
                ->withSum(['movimenti as totale_entrate' => function ($q) {
                    $q->where('tipo_riga', 'dare');
                }], 'importo')
                ->withSum(['movimenti as totale_uscite' => function ($q) {
                    $q->where('tipo_riga', 'avere');
                }], 'importo')
                ->get()
                ->map(function ($cassa) {
                    $entrate = $cassa->totale_entrate ?? 0;
                    $uscite = $cassa->totale_uscite ?? 0;
                    // beta.25: saldo da SaldoCassaService (unica fonte), non ricalcolato qui.
                    $saldoAttuale = (int) $cassa->saldo_reale;

                    return [
                        'id' => $cassa->conto_contabile_id,
                        'cassa_id' => $cassa->id,
                        'nome' => $cassa->nome,
                        'saldo_attuale' => $saldoAttuale,
                    ];
                }),

            'immobili' => Immobile::where('condominio_id', $condominio->id)
                ->where('attivo', true)
                ->select('id', 'interno', 'nome')
                ->orderBy('interno')
                ->get()
                ->map(function ($imm) {
                    return [
                        'id' => $imm->id,
                        // `etichetta`: senza interno restava «Int.  — Nome», col trattino orfano (beta.58).
                        'label' => $imm->etichetta.($imm->nome && $imm->interno ? ' — '.$imm->nome : ''),
                    ];
                }),
        ]);
    }

    /**
     * Salva una nuova fattura passiva nel database.
     *
     * Invia i dati validati al service che si occupa di generare la Partita Doppia
     * e gestire logiche complesse (es. ritenute d'acconto, coperture e "Scudo Legale").
     * In caso di eccezioni del Service, blocca l'operazione restituendo un errore visibile all'utente.
     *
     * @param  StoreFatturaRequest  $request  Request validata in ingresso.
     * @param  Condominio  $condominio  Il condominio interessato.
     * @return RedirectResponse Reindirizza alla pagina precedente (back) per permettere inserimenti multipli.
     */
    /**
     * Scrive sull'anagrafica del fornitore la risposta data al volo durante la registrazione.
     *
     * ⚠️ **È una scrittura su un'altra entità, ed è voluta.** Registrare una fattura di norma
     * non tocca il fornitore; qui sì, perché la domanda «è soggetto a ritenuta?» riguarda il
     * fornitore e non il documento, e chiederla a ogni fattura invece che una volta sola
     * produrrebbe un avviso che in una settimana nessuno legge più.
     *
     * `ritenuta_decisa_il` si scrive **sempre**, anche quando la risposta è «no»: è quel «no»
     * che senza la data resterebbe indistinguibile da un silenzio, e farebbe tornare la
     * domanda alla fattura successiva.
     */
    private function applicaPosizioneRitenuta(StoreFatturaRequest $request): void
    {
        if (! $request->has('posizione_ritenuta.soggetto')) {
            return;
        }

        $fornitore = Fornitore::find($request->input('fornitore_id'));

        if (! $fornitore || ! $fornitore->posizioneRitenutaMaiDecisa()) {
            return;
        }

        $soggetto = $request->boolean('posizione_ritenuta.soggetto');

        $fornitore->update([
            'soggetto_ritenuta' => $soggetto,
            'tipo_ritenuta' => $soggetto ? $request->input('posizione_ritenuta.tipo') : null,
            'ritenuta_decisa_il' => now(),
        ]);
    }

    public function store(StoreFatturaRequest $request, Condominio $condominio): RedirectResponse
    {
        // 1.12.0-beta.13 (§1.4): la delibera della competenza o della spesa imprevista la collega chi gestisce le assemblee.
        $this->puoCollegareLeDelibere($request, null);
        // Registrare la fattura resta di chi entra nel pannello; il file allegato nel modulo chiede anche «Crea documenti archivio», come «Allega».
        if ($request->hasFile('file')) {
            Gate::authorize('create', Documento::class);
        }

        try {
            // ⚠️ **Prima di registrare, non dopo.** La risposta sulla posizione fiscale del
            // fornitore cambia se e quanto si trattiene: applicarla dopo significherebbe
            // registrare la fattura con la posizione vecchia e correggere l'anagrafica per la
            // prossima volta — cioè perdere esattamente il documento per cui la domanda è
            // stata fatta (Coda 116).
            $this->applicaPosizioneRitenuta($request);

            // La fattura e i collegamenti alle delibere scelte nel modulo, in una transazione (decisione 554).
            DB::transaction(function () use ($request, $condominio) {
                $fattura = $this->service->registraFattura(
                    $request->validated(),
                    $condominio->id,
                    $request->file('file')
                );
                $this->collegaLeDelibere($request, $fattura);
            });

            $coperture = collect($request->input('coperture', []));
            $sopravvenienze = $coperture->where('tipo_copertura', 'sopravvenienza');

            if ($sopravvenienze->isNotEmpty()) {
                return back()->with($this->flashSuccess('Fattura e Scudo Legale registrati con successo!'));
            }

            // Beta.19: la copertura dal fondo nasce pianificata — il fondo non è
            // ancora stato toccato. Il flash indica subito il passo successivo.
            // Coda 693 (b): anche il fondo scelto nella finestra «Fuori preventivo», con la delibera come con l'urgenza.
            $strategiaFondo = data_get($request->input('dati_extra'), 'override_budget.strategia_rientro') === 'fondo_riserva'
                || data_get($request->input('dati_extra'), 'log_legale_sopravvenienza.strategia_rientro') === 'fondo_riserva';
            if ($strategiaFondo) {
                return back()->with($this->flashSuccess(
                    'Fattura registrata. La copertura dal fondo è pianificata: '
                    .'confermala con il giroconto proposto sulla fattura, il fondo si decurta solo allora.'
                ));
            }

            return back()->with($this->flashSuccess('Fattura registrata con successo.'));

        } catch (ModelNotFoundException $e) {
            Log::error('ERRORE 404: '.$e->getMessage());

            return back()->withErrors(['error' => 'Risorsa non trovata. Verifica fornitore, conto e gestione.']);

        } catch (UniqueConstraintViolationException $e) {
            // ⚠️ **Decisione D2, 1.11.0-beta.13.** Prima di questa guardia, una collisione
            // contro l'indice unico finiva nel `catch (\Exception)` generico qui sotto: la
            // sessione riceveva l'errore sotto la chiave `error`, ma né `FatturaRegisterNew.vue`
            // né `FatturaRegisterEdit.vue` renderizzano quella chiave da nessuna parte — un
            // salvataggio bloccato non mostrava niente, il pulsante tornava semplicemente
            // cliccabile. Il riconoscimento è in `CollisioneUnicaFattura`, testabile senza
            // database reale (vedi il docblock lì).
            if (! CollisioneUnicaFattura::rilevata($e)) {
                throw $e;
            }

            Log::error("Fattura duplicata bloccata dall'indice unico: ".$e->getMessage());

            return back()->withErrors([
                'numero_documento' => 'Esiste già una fattura di questo fornitore con lo stesso numero documento e la stessa data. Verifica il numero prima di salvare di nuovo.',
            ]);

        } catch (\App\Exceptions\Gestionale\NotaCreditoCollegamentoVietatoException $e) {
            // Coda 165: il motivo, con la via, accanto al campo — non nella chiave generica, dove non si vede.
            return back()->withErrors(['fattura_rettificata_id' => $e->getMessage()]);

        } catch (\App\Exceptions\Gestionale\NotaCreditoAvvisoDaConfermareException $e) {
            // Coda 165: il piano ha incassato — la nota si registra, dopo la spunta sotto il campo (R3, R7 della Fase 1-bis).
            return back()->withErrors(['avviso_nota' => $e->getMessage()]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            // La delibera scelta non si sceglie per quel ruolo (R7): la frase torna accanto al campo.
            throw $e;
        } catch (\App\Exceptions\Gestionale\RifiutoDellEsercizioDellaData $e) {
            // Il rifiuto della data (1095, 1121 (e)) torna al modulo sotto il suo codice (1125), non come errore del servizio.
            throw $e->perLaPagina();
        } catch (\Exception $e) {
            Log::error('FATAL ERROR NEL SERVICE: '.$e->getMessage());
            Log::error('Traccia: '.$e->getTraceAsString());

            return back()->withErrors(['error' => \App\Support\Errori\MessaggioPerLaPagina::di($e, 'FatturaPassivaController@store')]);
        }
    }

    /**
     * Elimina fisicamente una fattura ("Muro Contabile").
     *
     * L'operazione è permessa ESCLUSIVAMENTE se la fattura si trova nello stato "aperta" e
     * l'esercizio contabile è ancora aperto. Una volta eliminata, vengono distrutti a cascata
     * i record collegati (Partita Doppia, coperture, file PDF dal disco locale).
     * Se la fattura cancellata è una Nota di Credito creata da uno storno, il sistema applica
     * la "Resurrezione", sbloccando e riportando ad "aperta" la fattura originale.
     *
     * @param  Condominio  $condominio  Il condominio di appartenenza.
     * @param  FatturaPassiva  $fattura  La fattura da eliminare.
     */
    public function destroy(Condominio $condominio, FatturaPassiva $fattura): RedirectResponse
    {
        // I sette motivi di rifiuto vivevano qui, srotolati, e il menu della riga
        // ne conosceva due. Ora stanno tutti in `motivoBloccoEliminazione()`, che
        // è anche ciò che la lista mostra all'utente: una guardia sola, quindi
        // impossibile che il menu prometta un'operazione che il server nega.
        // Le vie d'uscita (storna il giroconto, riporta il piano in bozza,
        // storna il pagamento…) sono dentro i messaggi, dove servono.
        if ($motivo = $fattura->motivoBloccoEliminazione()) {
            return back()->with($this->flashError('Operazione negata: '.$motivo));
        }

        // --- RICERCA DELLA FATTURA ORIGINALE ---
        $fatturaOriginale = FatturaPassiva::where('condominio_id', $condominio->id)
            ->where('dati_extra->stornata_da_id', $fattura->id)
            ->first();

        // --- FIX: RACCOLTA CONTI IMPREVISTI DA ELIMINARE ---
        $contiImprevistiIds = collect();

        // 1. Conti nati da righe correnti (Sopravvenienze)
        foreach ($fattura->righe as $riga) {
            if ($riga->is_sopravvenienza && $riga->conto_id) {
                $contiImprevistiIds->push($riga->conto_id);
            }
        }

        // 2. Conti nati da debiti pregressi frazionati. Coda 754 (4), 1.12.0-beta.14: anche la voce della pregressa coperta dal fondo, che la copertura
        // `fondo_riserva` porta al posto della «sopravvenienza» (`FatturaPassivaService::registraFattura`): senza, eliminando la fattura restava a € 0,00.
        foreach ($fattura->coperture as $copertura) {
            $voceDellaPregressa = $copertura->tipo_copertura === 'sopravvenienza'
                || ($fattura->is_pregresso && $copertura->tipo_copertura === 'fondo_riserva');
            if ($voceDellaPregressa && $copertura->conto_id) {
                $contiImprevistiIds->push($copertura->conto_id);
            }
        }

        $contiImprevistiIds = $contiImprevistiIds->filter()->unique();
        // ---------------------------------------------------

        // 2. ELIMINAZIONE FISICA E PULIZIA
        try {
            // Il registro delle modifiche: l'eliminazione è un gesto solo; le scritture tolte per sempre sono nel lotto.
            RegistroModifiche::durante(GestiDelRegistro::fatturaEliminata($fattura), function () use ($fattura, $fatturaOriginale, $contiImprevistiIds) {

                // Coda 165 (1.11.0-beta.36): la guardia qui sopra legge senza lucchetto. Una nota del fornitore collegata
                // nello stesso istante da un'altra scheda restava scollegata in silenzio (la chiave esterna mette null):
                // si rilegge la fattura bloccata e si riguarda, come nello storno (verifica delle correzioni).
                $bloccata = FatturaPassiva::lockForUpdate()->find($fattura->id);
                if ($bloccata !== null && ($motivo = $bloccata->motivoBloccoEliminazione())) {
                    throw new \App\Exceptions\Gestionale\NotaCreditoCollegamentoVietatoException($motivo);
                }

                // --- LA RESURREZIONE ---
                // Sciogliere il congelamento non basta: lo stato di pagamento va
                // RICALCOLATO dai pivot, non forzato ad APERTA. Forzarlo produceva
                // fatture "aperte" con pagamenti ancora vivi — uno stato che nessuna
                // guardia sa più trattare, perché il muro contabile di destroy() legge
                // proprio stato_pagamento per decidere.
                if ($fatturaOriginale) {
                    $datiExtraOriginali = $fatturaOriginale->dati_extra ?? [];
                    unset($datiExtraOriginali['is_stornata']);
                    unset($datiExtraOriginali['stornata_da_id']);

                    // Il congelamento va sciolto su ENTRAMBE le fonti di verità prima
                    // del ricalcolo: la guardia in ricalcolaStatoFattura è in OR
                    // (stato_pagamento === STORNATA || dati_extra.is_stornata), quindi
                    // ripulire solo dati_extra la lascerebbe scattare lo stesso e la
                    // fattura resterebbe congelata per sempre. APERTA è solo un valore
                    // di transito: il valore vero lo deriva subito dopo dai pivot.
                    // Tornata viva, la fattura occupa di nuovo il suo numero nell'indice unico (`chiave_storno` a 0). Se intanto lo stesso documento
                    // è stato registrato di nuovo, `motivoBloccoRitornoInVita` ha già fermato l'eliminazione qui sopra.
                    $fatturaOriginale->update([
                        'dati_extra' => $datiExtraOriginali,
                        'stato_pagamento' => StatoPagamentoFattura::APERTA,
                        'chiave_storno' => 0,
                    ]);
                    $fatturaOriginale->refresh();

                    app(PagamentoFornitoreService::class)->ricalcolaStatoFattura($fatturaOriginale);
                    // Lo storno annullato: il «Pagare» che il programma aveva chiuso torna aperto, o rinasce se la pulizia l'ha tolto (Coda 947, decisioni
                    // 1032 e 1047). Un «Fatto» dell'amministratore resta suo.
                    app(CompitoPagareDellaFattura::class)->segui($fatturaOriginale);
                    // Anche i compiti dello sforo che lo storno aveva chiuso («Convocare Assemblea», «Ratifica Assemblea») si riaprono, se la fattura aspetta
                    // ancora la ratifica; quelli chiusi da una persona restano suoi (correzione M4 della tappa 2b).
                    if (\App\Services\Assemblee\RatificaDelloSforo::aspettaLaRatifica($fatturaOriginale)) {
                        \App\Services\Assemblee\ChiusuraDeiCompiti::riapriDelloSforo($fatturaOriginale, \App\Services\Assemblee\ChiusuraDeiCompiti::FRASE_STORNATA,
                            'Riaperto: lo storno è stato annullato il ' . \App\Helpers\DateHelper::adessoComeSiLegge()->format('d/m/Y') . ', la fattura aspetta ancora la ratifica.');
                    }
                }

                $fattura->coperture()->delete();
                $fattura->righe()->delete();

                $scritture = $fattura->scritture;

                $fattura->scritture()->detach();

                // Le righe si cancellano in blocco, senza gli eventi: la guardia si chiede qui, prima (1.13.0-beta.2, A4).
                \App\Services\Gestionale\Esercizi\GuardiaDegliEsercizi::controllaLeScritture($scritture->pluck('id'), 'le scritture della fattura eliminata');
                foreach ($scritture as $scrittura) {
                    $scrittura->righe()->delete();
                    $scrittura->forceDelete();
                }

                // --- FIX: ELIMINAZIONE CONTI FANTASMA ---
                $contiDaEliminare = Conto::whereIn('id', $contiImprevistiIds)
                    ->where('is_tecnico', true) // solo conti generati on-the-fly
                    ->whereNotIn('id', function ($q) {
                        $q->select('conto_id')->from('righe_fattura')->whereNotNull('conto_id');
                    })
                    ->whereNotIn('id', function ($q) {
                        $q->select('conto_id')->from('fattura_coperture')->whereNotNull('conto_id');
                    })
                    ->pluck('id');

                if ($contiDaEliminare->isNotEmpty()) {
                    Conto::whereIn('id', $contiDaEliminare)->delete();
                }
                // ----------------------------------------

                foreach ($fattura->documenti as $documento) {
                    app(ArchivioDocumenti::class)->elimina($documento->path);
                    $documento->delete();
                }

                // Il «Pagare» della fattura eliminata si chiude con la frase, non si cancella (Coda 947, decisione 1032).
                app(CompitoPagareDellaFattura::class)->eliminata($fattura);
                $fattura->delete();
            });

            $msg = $fatturaOriginale
                ? 'Nota di credito eliminata. La fattura originale è stata ripristinata e risulta di nuovo aperta.'
                : 'Fattura eliminata fisicamente dal sistema.';

            return back()->with($this->flashSuccess($msg));

        } catch (\App\Exceptions\Gestionale\NotaCreditoCollegamentoVietatoException $e) {
            return back()->with($this->flashError('Operazione negata: '.$e->getMessage()));

        } catch (\Exception $e) {
            Log::error("Errore durante l'eliminazione fisica della fattura ID {$fattura->id}: ".$e->getMessage());

            return back()->with($this->flashError('Errore di sistema durante l\'eliminazione.'));
        }
    }

    /**
     * Mostra il form per la modifica di una fattura passiva aperta.
     *
     * Prepara gli stessi dati di create() ma pre-popolati con la fattura esistente.
     * Il service espone la stessa guard usata da aggiornaFattura() tramite
     * motivoBloccoModifica(): se la fattura non è modificabile (stornata, esercizio
     * chiuso, pregressa, ecc.) reindirizziamo con un messaggio chiaro invece di
     * mostrare un form che fallirebbe silenziosamente al salvataggio.
     */
    public function edit(Condominio $condominio, FatturaPassiva $fattura): Response|RedirectResponse
    {
        abort_if($fattura->condominio_id !== $condominio->id, 403, 'Accesso non autorizzato.');

        if ($motivo = $this->service->motivoBloccoModifica($fattura)) {
            return redirect()
                ->route('admin.gestionale.fatture.show', ['condominio' => $condominio->id, 'fattura' => $fattura->id])
                ->with($this->flashError($motivo));
        }

        // `fatturaRettificata` (Coda 165): la modifica di una nota collegata dice quale fattura rettifica.
        $fattura->load(['fornitore', 'righe.conto.parent', 'documenti', 'coperture', 'fatturaRettificata:id,numero_documento,data_documento']);
        // Coda 687 (decisione 507): la pagina parte dalla gestione della fattura. Dove la colonna è vuota (una fattura che la migrazione non ha potuto
        // riempire) la si legge dalla scrittura o dalle voci, solo per la pagina: niente si scrive aprendo il modulo.
        if ($fattura->gestione_id === null) {
            $fattura->setAttribute('gestione_id', $fattura->gestioneDellaFattura());
        }

        $listaCondomini = CondominioResource::collection($this->getCondomini())->resolve();
        $esercizio = $this->getEsercizioCorrente($condominio);

        // In modifica il residuo va calcolato AL NETTO della fattura stessa: il frontend
        // (budgetImpacts) risomma l'intero importo digitato, quindi lasciarla dentro
        // la conterebbe due volte e farebbe scattare un falso "sforamento budget".
        $contestoBudget = $this->prepareContestoBudget($condominio, $esercizio, $fattura);

        // ⚠️ **Coda 123, 05/09/2026 — trovato verificando a video la correzione stessa.**
        // L'anteprima di una NC da storno deve mostrare la ritenuta CONGELATA (stesso
        // fix di FatturaPassivaService::aggiornaFattura(), che legge la fattura ORIGINALE
        // e non la NC): senza questa prop, il frontend non ha modo di sapere quale fosse
        // l'imponibile e la ritenuta dell'originale, e confrontava la NC con sé stessa. Va
        // bene finché nessuno tocca mai l'imponibile della NC — ma se un salvataggio con
        // l'imponibile sbagliato lo altera (il "caso anomalo" che il congelamento non copre),
        // il termine di paragone del frontend si guasta insieme alla NC, e l'anteprima
        // continuerebbe a mostrare zero anche dopo che l'amministratore rimette l'importo
        // giusto — mentre il backend, che legge l'originale immutabile, salverebbe già
        // correttamente. Stesso pattern di lettura di `aggiornaFattura()`.
        $notaStornoOriginale = null;
        if ($fattura->eNataDaStorno()) {   // Coda 133: anche le note storiche, senza migrazione
            $originale = FatturaPassiva::where('condominio_id', $condominio->id)
                ->where('dati_extra->stornata_da_id', $fattura->id)
                ->first();

            if ($originale) {
                $notaStornoOriginale = [
                    'importo_imponibile' => $originale->importo_imponibile,
                    'importo_ritenuta' => $originale->importo_ritenuta,
                    'ritenuta_details' => $originale->dati_extra['fiscal']['ritenuta_details'] ?? null,
                ];
            }
        }

        // 1.12.0-beta.13 (§1.4): la delibera della competenza, se la fattura ne ha una, nella forma di «Scegli la delibera».
        $deliberaCompetenza = \App\Services\Assemblee\CollegamentiDelleDelibere::delibera($fattura, \App\Enums\Assemblee\RuoloCollegamento::COMPETENZA->value);

        return Inertia::render('gestionale/movimenti/fatture/FatturaRegisterEdit', [
            'condominio' => $condominio,
            'fattura' => $fattura,
            'delibera_competenza' => $deliberaCompetenza === null ? null
                : \App\Services\Assemblee\DelibereDelCondominio::riga($deliberaCompetenza, ...\App\Services\Assemblee\DelibereDelCondominio::siSceglie($deliberaCompetenza, 'competenza')),
            'nota_storno_originale' => $notaStornoOriginale,
            // Se la modifica può cambiare l'esercizio della fattura e, se no, perché (decisione 1097): la riga vicino alla data lo dice.
            'spostamento' => (function () use ($fattura) {
                $motivo = FatturaPassivaService::motivoBloccoSpostamento($fattura);

                return ['possibile' => $motivo === null, 'motivo' => $motivo];
            })(),
            'esercizio' => $esercizio,
            'condomini' => $listaCondomini,
            ...$contestoBudget,
            'gestioni' => $condominio->gestioni()
                ->where('gestioni.attiva', true)
                ->with('esercizi:id')
                ->get()
                ->map(function ($gestione) {
                    return [
                        'id' => $gestione->id,
                        'nome' => $gestione->nome,
                        'tipo' => $gestione->tipo,
                        'esercizio_ids' => $gestione->esercizi->pluck('id')->toArray(),
                        'data_inizio' => $gestione->data_inizio?->toDateString(),
                        'data_fine' => $gestione->data_fine?->toDateString(),
                    ];
                }),
            'banche' => Cassa::where('condominio_id', $condominio->id)
                ->where('attiva', true)
                ->where('tipo', '!=', 'fondo')
                ->withSum(['movimenti as totale_entrate' => function ($q) {
                    $q->where('tipo_riga', 'dare');
                }], 'importo')
                ->withSum(['movimenti as totale_uscite' => function ($q) {
                    $q->where('tipo_riga', 'avere');
                }], 'importo')
                ->get()
                ->map(function ($cassa) {
                    $entrate = $cassa->totale_entrate ?? 0;
                    $uscite = $cassa->totale_uscite ?? 0;
                    // beta.25: saldo da SaldoCassaService (unica fonte), non ricalcolato qui.
                    $saldoAttuale = (int) $cassa->saldo_reale;

                    return [
                        'id' => $cassa->conto_contabile_id,
                        'cassa_id' => $cassa->id,
                        'nome' => $cassa->nome,
                        'saldo_attuale' => $saldoAttuale,
                    ];
                }),
            'immobili' => Immobile::where('condominio_id', $condominio->id)
                ->where('attivo', true)
                ->select('id', 'interno', 'nome')
                ->orderBy('interno')
                ->get()
                ->map(fn ($i) => [
                    'id' => $i->id,
                    'label' => $i->etichetta.($i->nome && $i->interno ? ' — '.$i->nome : ''),
                ]),
        ]);
    }

    /**
     * Calcola il contesto di budget/capienza condiviso tra create() ed edit().
     *
     * Centralizza fornitori, esercizi aperti, conti con residuo budget/storico movimenti,
     * debiti patrimoniali pregressi, fondi di riserva e capienza Rata 0 — tutti dati che
     * il "Matrix Workspace" Vue richiede come prop obbligatorie sia in creazione sia in modifica.
     *
     * @param  Esercizio|null  $esercizio  Esercizio corrente del condominio (null se nessuno aperto).
     * @param  FatturaPassiva|null  $escludiFattura  Fattura in corso di modifica: le sue righe vanno
     *                                               escluse dallo speso, altrimenti in edit la fattura
     *                                               conta sé stessa e il frontend — che somma di nuovo
     *                                               l'importo digitato — segnala un falso sforamento.
     * @return array<string, mixed>
     */
    private function prepareContestoBudget(Condominio $condominio, ?Esercizio $esercizio, ?FatturaPassiva $escludiFattura = null): array
    {
        // --- ESTRAZIONE ULTIME SPESE E CALCOLO REALE BUDGET ---
        $ultimeSpese = collect();
        $spesePerConto = collect();

        if ($esercizio) {
            $ultimeSpese = DB::table('righe_fattura')
                ->join('fatture_passive', 'righe_fattura.fattura_passiva_id', '=', 'fatture_passive.id')
                ->join('fornitori', 'fatture_passive.fornitore_id', '=', 'fornitori.id')
                ->where('fatture_passive.condominio_id', $condominio->id)
                ->where('fatture_passive.esercizio_id', $esercizio->id)
                ->select(
                    'righe_fattura.conto_id',
                    'fatture_passive.data_documento',
                    'fatture_passive.numero_documento',
                    'fatture_passive.is_pregresso',
                    'fornitori.ragione_sociale',
                    'righe_fattura.importo_imponibile',
                    'righe_fattura.importo_iva'
                )
                ->when($escludiFattura, fn ($q) => $q->where('righe_fattura.fattura_passiva_id', '!=', $escludiFattura->id))
                ->orderByDesc('fatture_passive.data_documento')
                ->get()
                ->groupBy('conto_id');

            // beta.30: lo speso che alimenta `residuo_budget` e l'avviso di sforo arriva
            // ora dal libro giornale, non da `righe_fattura`. Motivo: una REGOLAZIONE
            // IMMEDIATA non crea righe fattura, quindi il residuo risultava più capiente
            // del reale e l'avviso non scattava — mentre la Dashboard, che legge dalla
            // stessa fonte nuova, lo segnalava. Due schermate dello stesso flusso che si
            // contraddicevano.
            //
            // Il filtro `is_pregresso = false` non serve più: una fattura pregressa non
            // scrive mai su un capitolo di budget (la parte coperta va su passate_gestioni
            // senza voce_spesa_id, l'eccedenza sulla voce sopravvenienza designata).
            $spesePerConto = collect(
                $this->spesaPerVoce->perEsercizio($esercizio, null, $escludiFattura?->id)
            );
        }

        // --- DATI PER IL WIDGET DOUBLE LOCK ---

        // 1. Calcoliamo la Rata 0 Globale (Crediti vs Condòmini) GIA' EROSA e INCASSATA
        $totaleRataZeroInizialeCents = 0;
        $totaleRataZeroIncassataCents = 0;
        $totalePregressoGiaUsatoCents = 0;
        $capienzaRataZeroResidua = 0;

        if ($esercizio) {
            // La provvista della Rata Zero è tutto ciò che i CONDÒMINI devono, nominale o
            // solidale che sia. Il filtro era `whereNotNull('anagrafica_id')` e faceva
            // sparire i pregressi intestati all'unità (art. 63), che hanno `anagrafica_id`
            // a NULL: la copertura risultava più bassa del vero, e il semaforo poteva dire
            // «manca provvista» a un amministratore che ce l'aveva.
            //
            // Il campo che separa davvero le due famiglie di questa tabella è `fornitore_id`,
            // ed è quello che il resto del codice usa già — `GenerateSaldiAction:28` e
            // `SaldoEsercizioService`. Qui e nella query gemella dei debiti fornitori era
            // l'unico posto rimasto a orientarsi su `anagrafica_id`.
            // B2 (S5): la coppia di conguaglio di un passaggio somma zero — il debito di chi entra
            // qui gonfierebbe la provvista senza che esista denaro nuovo. Fuori. Dalla 1.11.0-beta.53
            // fuori anche le righe legate a un passaggio: la parte di una fermata passata a mano, che sposta
            // denaro fra due persone e non ne porta di nuovo.
            $totaleRataZeroInizialeCents = Saldo::where('condominio_id', $condominio->id)
                ->where('esercizio_id', $esercizio->id)
                ->whereNull('fornitore_id')
                ->whereNull('subentro_id')
                ->whereNull('passaggio_id')
                ->where('saldo_iniziale', '>', 0)
                ->sum('saldo_iniziale');

            $incassiCorrenti = ScritturaContabile::where('condominio_id', $condominio->id)
                ->where('esercizio_id', $esercizio->id)
                ->where('tipo_movimento', 'incasso_rata')
                ->with('quotePagate.rata')
                ->get();

            $totaleRataZeroIncassataCents = $incassiCorrenti->sum(function ($movimento) {
                return $movimento->quotePagate
                    ->filter(function ($quota) {
                        return $quota->rata && (
                            $quota->rata->numero_rata === 0 ||
                            $quota->rata->numero_rata === '0'
                        );
                    })
                    ->sum(function ($quota) {
                        return $quota->pivot->importo_pagato ?? 0;
                    });
            });

            $totalePregressoGiaUsatoCents = DB::table('fatture_passive')
                ->where('condominio_id', $condominio->id)
                ->where('esercizio_id', $esercizio->id)
                ->where('is_pregresso', true)
                ->sum(DB::raw('importo_imponibile + importo_iva'));

            $capienzaRataZeroResidua = max(0, $totaleRataZeroInizialeCents - $totalePregressoGiaUsatoCents);
        }

        // 2. Estraiamo i Debiti verso Fornitori e calcoliamo il loro residuo individuale
        $debitiPatrimoniali = collect();
        if ($esercizio) {
            // L'errore speculare del precedente, e il più visibile dei due: `anagrafica_id`
            // nullo con importo negativo pescava anche i **crediti solidali**, cioè soldi che
            // il condominio deve a un condòmino, elencandoli fra i debiti verso le imprese —
            // con tanto di riga selezionabile per coprirci sopra una fattura. Un debito verso
            // fornitore si riconosce dal `fornitore_id`, non dall'assenza di un'anagrafica.
            $debitiPatrimoniali = Saldo::where('condominio_id', $condominio->id)
                ->where('esercizio_id', $esercizio->id)
                ->whereNotNull('fornitore_id')
                ->where('saldo_iniziale', '<', 0)
                ->get()
                ->map(function ($saldo) {
                    $importoInizialeCents = abs($saldo->saldo_iniziale);

                    $fattureCollegate = FatturaPassiva::where('saldo_patrimoniale_id', $saldo->id)
                        ->where('is_pregresso', true)
                        ->get()
                        ->map(function ($f) {
                            $lordoEuro = ($f->importo_imponibile + $f->importo_iva) / 100;

                            return [
                                'id' => $f->id,
                                'numero_documento' => $f->numero_documento ?? 'S/N',
                                'data_documento' => $f->data_documento ? Carbon::parse($f->data_documento)->format('d/m/Y') : '',
                                'importo_usato' => round($lordoEuro, 2),
                            ];
                        });

                    $importoUsatoCents = $fattureCollegate->sum(fn ($f) => $f['importo_usato'] * 100);
                    $importoDisponibileCents = max(0, $importoInizialeCents - $importoUsatoCents);

                    return [
                        'id' => $saldo->id,
                        'fornitore_id' => $saldo->fornitore_id,
                        'descrizione' => $saldo->descrizione ?? 'Debito pregresso senza descrizione',
                        'importo_iniziale' => $importoInizialeCents,
                        'importo_disponibile' => (int) $importoDisponibileCents,
                        'fatture_collegate' => $fattureCollegate->toArray(),
                    ];
                })->values();
        }

        // 3. I Fondi di Riserva disponibili (Presi dalla tabella CASSE)
        // Beta.19: il saldo esposto è al netto delle coperture PIANIFICATE già
        // promesse su quel fondo (fatture non stornate in attesa di giroconto):
        // senza questa sottrazione, due sfori consecutivi potevano pianificare
        // oltre la capienza — la conferma sarebbe poi fallita, ma l'amministratore
        // avrebbe promesso una copertura impossibile senza saperlo.
        $impegnatoPerFondo = FatturaCopertura::where('tipo_copertura', 'fondo_riserva')
            ->where('stato', 'pianificata')
            ->where('importo', '>', 0)
            ->whereHas('fattura', fn ($q) => $q->where('condominio_id', $condominio->id)
                ->where('stato_pagamento', '!=', 'stornata'))
            ->selectRaw('fondo_id, SUM(importo) as impegnato')
            ->groupBy('fondo_id')
            ->pluck('impegnato', 'fondo_id');

        $fondiRiserva = Cassa::where('condominio_id', $condominio->id)
            ->where('tipo', 'fondo')
            ->where('attiva', true)
            ->get()
            ->map(function ($cassa) use ($impegnatoPerFondo) {
                // Convenzione unica (attivo, beta.19): DARE aumenta, AVERE diminuisce.
                // beta.25: saldo da SaldoCassaService (unica fonte, esclude le scritture
                // annullate — cosa che questa query locale non faceva). Resta qui solo la
                // detrazione dell'impegnato, che è specifica di questa vista.
                $saldoAttuale = (int) $cassa->saldo_reale
                    - ($impegnatoPerFondo->get($cassa->conto_contabile_id) ?? 0);

                return [
                    'id' => $cassa->conto_contabile_id,
                    'nome' => $cassa->nome,
                    'saldo_attuale' => (int) max(0, $saldoAttuale),
                    'sottotipo_fondo' => $cassa->sottotipo_fondo,
                    'is_override_assemblea' => (bool) $cassa->is_override_assemblea,
                    'is_utilizzabile_per_imprevisti' => (bool) $cassa->is_utilizzabile_per_imprevisti,
                ];
            });

        // 4. Fatture pregresse registrate (Radar Anti-Duplicati)
        $fatturePregresseRegistrate = collect();
        if ($esercizio) {
            $fatturePregresseRegistrate = FatturaPassiva::where('condominio_id', $condominio->id)
                ->where('esercizio_id', $esercizio->id)
                ->where('is_pregresso', true)
                ->get()
                ->map(function ($f) {
                    $lordoEuro = ($f->importo_imponibile + $f->importo_iva) / 100;

                    return [
                        'id' => $f->id,
                        'fornitore_id' => $f->fornitore_id,
                        'numero_documento' => $f->numero_documento ?? 'S/N',
                        'data_documento' => $f->data_documento ? Carbon::parse($f->data_documento)->format('d/m/Y') : '',
                        'importo_usato' => round($lordoEuro, 2),
                    ];
                });
        }

        // Già-versato per voce (beta.27): quanto i condòmini hanno già contribuito
        // per ciascuna voce, indipendentemente da quanto risulta fatturato finora.
        // Serve al frontend per avvisare, quando c'è uno sforo su una voce con
        // già-versato attivo, che la rata integrativa chiederà solo il residuo
        // netto — non l'intero sforo lordo (vedi CalcoloQuoteService::
        // guardiaSovraFinanziamentoGiaVersato per la ragione tecnica).
        $giaVersatoPerConto = ContributoVersato::where('target_type', Conto::class)
            ->groupBy('target_id')
            ->selectRaw('target_id, SUM(importo_cents) as totale')
            ->pluck('totale', 'target_id');
        // Coda 438 (decisione 183.1): lo stesso per esercizio, `tutti` per le righe senza esercizio. La pagina toglie quello che vale nell'esercizio
        // scelto sul modulo: il già versato di un altro esercizio la rata integrativa di questo non lo toglie.
        $giaVersatoPerEsercizio = ContributoVersato::where('target_type', Conto::class)
            ->groupBy('target_id', 'esercizio_id')
            ->selectRaw('target_id, esercizio_id, SUM(importo_cents) as totale')
            ->get()
            ->groupBy('target_id')
            ->map(fn ($righe) => $righe->mapWithKeys(fn ($r) => [$r->esercizio_id === null ? 'tutti' : (string) $r->esercizio_id => (int) $r->totale])->all());

        // 5. Conti con residuo budget e storico movimenti recenti
        // Il capitolo di una fattura è una voce di spesa: le entrate non si offrono. In modifica restano le voci che le righe hanno già, anche
        // di entrata (dato delle versioni precedenti): il menu le mostra spente e la riga si porta su una voce di spesa. L'`or` sta dentro il
        // gruppo, e il perimetro del condominio fuori: una voce di un altro condominio non rientra da lì.
        $vociDelleRighe = $escludiFattura?->righe()->whereNotNull('conto_id')->pluck('conto_id')->all() ?? [];
        $conti = Conto::whereIn('piano_conto_id', $condominio->pianiDeiConti()->pluck('id'))
            ->where(fn ($q) => $q->whereIn('tipo', Conto::TIPI_DI_SPESA)->orWhereIn('id', $vociDelleRighe))
            ->with(['parent', 'pianoConto:id,gestione_id'])
            ->whereDoesntHave('sottoconti')
            ->get();
        // La competenza che la voce ha già in un piano rate (decisione 20): sull'ordinario il riparto segue quella,
        // non la competenza dichiarata sulla fattura (decisione 19), e la riga lo dice dove si sceglie la voce. Con il giorno
        // dei piani d'urgenza fatti dalle fatture, che la fattura registrata dopo sulla stessa voce propone.
        $competenzePiano = app(\App\Services\Riparto\CompetenzaDichiarataPerVoce::class)->perContiConLeFatture(
            $conti->pluck('id')->map(fn ($id) => (int) $id)->all(),
            $conti->mapWithKeys(fn ($c) => [(int) $c->id => $c->parent_id !== null ? (int) $c->parent_id : null])->all(),
        );
        $giaVersatoDeiPiani = $this->giaVersatoDeiPiani($conti->pluck('id')->filter(fn ($id) => $giaVersatoPerEsercizio->has($id))->all());
        // Le voci divise fra più ruoli: sotto la riga di una sola unità la pagina dice che dopo un passaggio chi paga lo decide il passaggio.
        $divise = \App\Services\Riparto\RuoloDellaVoce::divise($conti->pluck('id')->map(fn ($id) => (int) $id)->all());
        // Decisione 1122: il residuo della voce in ogni esercizio in cui la fattura si scrive (l'in corso e il terminato), con l'importo della voce in
        // quell'esercizio (la fotografia se c'è) meno lo speso di quell'esercizio. La pagina legge quello dell'esercizio della fattura: una fattura
        // tardiva del 2026 misura lo sforo sul preventivo del 2026, non su quello del 2027.
        $residuiPerEsercizio = [];
        foreach ($condominio->esercizi()->whereIn('stato', Esercizio::SCRIVIBILI)->get() as $scrivibile) {
            $spesoNellEsercizio = $esercizio !== null && (int) $scrivibile->id === (int) $esercizio->id
                ? $spesePerConto->all()
                : $this->spesaPerVoce->perEsercizio($scrivibile, null, $escludiFattura?->id);
            $importi = \App\Services\Gestionale\ImportoDellaVoce::delleVoci($conti, $scrivibile);
            foreach ($conti as $voce) {
                $residuiPerEsercizio[(int) $voce->id][(string) $scrivibile->id] = $importi[(int) $voce->id] - (int) ($spesoNellEsercizio[$voce->id] ?? 0);
            }
        }
        $conti = $conti
            ->map(function ($conto) use ($ultimeSpese, $spesePerConto, $giaVersatoPerConto, $giaVersatoPerEsercizio, $competenzePiano, $giaVersatoDeiPiani, $divise, $residuiPerEsercizio) {
                $budgetApprovato = $conto->importo ?? 0;
                $spesaAttuale = $spesePerConto->get($conto->id, 0);
                $residuo = $budgetApprovato - $spesaAttuale;

                $storicoRecente = [];
                if ($ultimeSpese->has($conto->id)) {
                    $storicoRecente = $ultimeSpese->get($conto->id)->take(3)->map(function ($spesa) {
                        return [
                            'data' => Carbon::parse($spesa->data_documento)->format('d/m/Y'),
                            'fornitore' => $spesa->ragione_sociale,
                            'documento' => $spesa->numero_documento,
                            'is_pregresso' => (bool) $spesa->is_pregresso,
                            'importo' => $spesa->importo_imponibile + $spesa->importo_iva,
                        ];
                    })->values()->toArray();
                }

                return [
                    'id' => $conto->id,
                    'nome' => $conto->nome,
                    'tipo' => $conto->tipo,
                    // Coda 687 (decisione 507): le voci offerte nelle righe sono della gestione scelta; la pagina le filtra con questa.
                    'gestione_id' => $conto->pianoConto?->gestione_id !== null ? (int) $conto->pianoConto->gestione_id : null,
                    'parent_nome' => $conto->parent ? $conto->parent->nome : null,
                    '_sort_key' => $conto->parent ? $conto->parent->nome.' '.$conto->nome : $conto->nome,
                    'codice' => null,
                    'residuo_budget' => $residuo,
                    'is_capiente' => $residuo >= 0,
                    'residuo_per_esercizio' => (object) ($residuiPerEsercizio[(int) $conto->id] ?? []),
                    'ultimi_movimenti' => $storicoRecente,
                    'gia_versato_cents' => (int) ($giaVersatoPerConto->get($conto->id) ?? 0),
                    'gia_versato_per_esercizio' => (object) ($giaVersatoPerEsercizio->get($conto->id) ?? []),
                    // Quello che i piani attivi della voce hanno già fatto, per esercizio del piano: il già versato tolto e il lordo chiesto. La stima del
                    // modale dello sforo toglie solo il già versato che resta, sulla parte della voce che resta da chiedere (come il motore).
                    'piani_per_esercizio' => (object) ($giaVersatoDeiPiani[(int) $conto->id] ?? []),
                    'competenza_piano' => $competenzePiano[(int) $conto->id] ?? null,
                    'divisa_fra_ruoli' => isset($divise[(int) $conto->id]),
                ];
            })
            ->sortBy('_sort_key')
            ->values();

        // Ultima aliquota IVA usata per fornitore: prefill intelligente delle nuove
        // righe (invece del 22% fisso, spesso sbagliato in ambito condominiale —
        // manodopera edile 10%, bancarie/assicurazioni 0%, professionisti 22%).
        $ultimeAliquoteIva = DB::table('righe_fattura')
            ->join('fatture_passive', 'righe_fattura.fattura_passiva_id', '=', 'fatture_passive.id')
            ->where('fatture_passive.condominio_id', $condominio->id)
            ->select('fatture_passive.fornitore_id', 'righe_fattura.aliquota_iva')
            ->orderByDesc('fatture_passive.data_documento')
            ->orderByDesc('righe_fattura.id')
            ->get()
            ->groupBy('fornitore_id')
            ->map(fn ($righe) => (float) $righe->first()->aliquota_iva);

        // ⚠️ **Stessa forma di lavoro di $ultimeAliquoteIva qui sopra, non un meccanismo
        // nuovo.** Deciso con Vincenzo il 02/09/2026, aprendo la riprogettazione della UI
        // di importazione XML: il capitolo che pesa di più sul tempo dell'amministratore
        // (28 righe da assegnare su 11 fatture vere, nel collaudo di
        // docs/lettura_xml_fatture_passive.md) diventa una proposta invece di una scelta
        // da zero. `whereNotNull('conto_id')` esclude le righe sopravvenienza e quelle
        // legate a un immobile, che il servizio registra apposta senza capitolo
        // (FatturaPassivaService::registraFattura(), «SMISTAMENTO INTELLIGENTE
        // IMPREVISTI»): proporle come capitolo sarebbe proporre un buco.
        // Solo le voci di spesa del condominio: la proposta deve stare fra quelle che il menu offre.
        $ultimiConti = DB::table('righe_fattura')
            ->join('fatture_passive', 'righe_fattura.fattura_passiva_id', '=', 'fatture_passive.id')
            ->join('conti', 'conti.id', '=', 'righe_fattura.conto_id')
            ->join('piani_conti', 'piani_conti.id', '=', 'conti.piano_conto_id')
            ->where('fatture_passive.condominio_id', $condominio->id)
            ->where('piani_conti.condominio_id', $condominio->id)
            ->whereIn('conti.tipo', Conto::TIPI_DI_SPESA)
            ->whereNotNull('righe_fattura.conto_id')
            ->select('fatture_passive.fornitore_id', 'righe_fattura.conto_id')
            ->orderByDesc('fatture_passive.data_documento')
            ->orderByDesc('righe_fattura.id')
            ->get()
            ->groupBy('fornitore_id')
            ->map(fn ($righe) => (int) $righe->first()->conto_id);

        return [
            'fornitori' => Fornitore::all()->map(function (Fornitore $f) use ($ultimeAliquoteIva, $ultimiConti) {
                $data = $f->toArray();
                $data['ultima_aliquota_iva'] = $ultimeAliquoteIva->get($f->id);
                $data['ultimo_conto_id'] = $ultimiConti->get($f->id);
                // ⚠️ **Calcolato qui e non a schermo, di proposito** (Coda 116). La regola —
                // «nessuno si è mai pronunciato» non è «non è soggetto a ritenuta» — vive in
                // `Fornitore::posizioneRitenutaMaiDecisa()`, e riscriverla in TypeScript
                // creerebbe la condizione perché un giorno il modulo non chieda ciò che il
                // server poi pretende, o viceversa.
                $data['posizione_ritenuta_mai_decisa'] = $f->posizioneRitenutaMaiDecisa();

                return $data;
            }),
            'esercizi' => $condominio->esercizi()->whereIn('stato', Esercizio::SCRIVIBILI)->get(),
            'debiti_patrimoniali' => $debitiPatrimoniali,
            'fatture_pregresse_registrate' => $fatturePregresseRegistrate,
            'fondi_riserva' => $fondiRiserva,
            'capienza_rata_zero' => (int) $capienzaRataZeroResidua,
            'incassato_rata_zero' => (int) $totaleRataZeroIncassataCents,
            'conti' => $conti,
        ];
    }

    /**
     * Coda 687 (decisione 507): la correzione proposta per una fattura che una modifica ha toccato, su comando dell'amministratore. Solo la fattura
     * dell'indirizzo, e solo se il controllo la elenca e la dice correggibile: altrimenti il messaggio dice il perché, e niente cambia.
     */
    public function riportaComeEra(Condominio $condominio, FatturaPassiva $fattura): RedirectResponse
    {
        abort_if($fattura->condominio_id !== $condominio->id, 403, 'Accesso non autorizzato.');

        $controllo = app(\App\Services\Gestionale\FattureToccateDallaModifica::class);
        // D4: anche una nota di credito spostata da sola si riporta da qui, e il messaggio la chiama col suo nome.
        $documento = $fattura->tipo_documento === 'nota_credito' ? 'La nota di credito' : 'La fattura';
        $elenco = $controllo->perCondominio((int) $condominio->id, [(int) $fattura->id]);
        $voci = array_merge($elenco['spostate'], $elenco['spogliate']);
        if ($voci === []) {
            return back()->with($this->flashInfo("{$documento} n. {$fattura->numero_documento} non ha niente da correggere."));
        }
        // Una nota che si corregge con la sua fattura (una richiesta fatta a mano: la pagina manda la fattura): il messaggio parla della fattura.
        $numero = $fattura->numero_documento;
        if (($elenco['spostate'][0]['id'] ?? (int) $fattura->id) !== (int) $fattura->id) {
            [$documento, $numero] = ['La fattura', $elenco['spostate'][0]['numero_documento']];
        }
        $aMano = array_values(array_filter($voci, fn ($v) => ! $v['correggibile']));
        if (count($aMano) === count($voci)) {
            return back()->with($this->flashError("{$documento} n. {$numero} non si corregge da qui. {$aMano[0]['motivo']}"));
        }

        $fatto = $controllo->correggi((int) $condominio->id, [(int) $fattura->id]);
        // D4 (Fase 1-bis della beta.12): la fattura si riporta con le sue note di credito, e il messaggio le nomina.
        $note = array_column($elenco['spostate'][0]['note'] ?? [], 'numero_documento');
        $conLeNote = match (count($note)) {
            0 => '',
            1 => ", insieme alla nota di credito n. {$note[0]}",
            default => ', insieme alle note di credito n. ' . implode(', ', array_slice($note, 0, -1)) . ' e ' . end($note),
        };
        $frasi = array_filter([
            $fatto['spostate'] > 0 ? "riportata sulla gestione «{$elenco['spostate'][0]['gestione_delle_voci']}»{$conLeNote}" : null,
            $fatto['spogliate'] > 0 ? 'con il segno «Fuori preventivo» rimesso' : null,
        ]);
        $resta = $aMano !== [] ? " Resta da correggere a mano: {$aMano[0]['motivo']}" : '';

        return back()->with($this->flashSuccess("{$documento} n. {$numero} è " . implode(' e ', $frasi) . '.' . $resta));
    }

    /**
     * Aggiorna una fattura passiva aperta, ricreando le scritture contabili.
     *
     * Delega tutta la logica a FatturaPassivaService::aggiornaFattura().
     * Le guard di modificabilità sono nel service.
     */
    public function update(UpdateFatturaRequest $request, Condominio $condominio, FatturaPassiva $fattura): RedirectResponse
    {
        abort_if($fattura->condominio_id !== $condominio->id, 403, 'Accesso non autorizzato.');
        $this->puoCollegareLeDelibere($request, $fattura);

        try {
            DB::transaction(function () use ($request, $fattura) {
                $aggiornata = $this->service->aggiornaFattura(
                    $fattura,
                    $request->validated(),
                );
                $this->collegaLeDelibere($request, $aggiornata);
            });

            // La modifica ha tolto una scelta fatta in un passaggio, già nella coppia: la coppia resta nei saldi, e la pagina lo dice.
            $tolte = $this->service->scelteDelPassaggioTolte();

            return redirect()
                ->route('admin.gestionale.fatture.index', ['condominio' => $condominio->id])
                ->with($tolte === [] ? $this->flashSuccess('Fattura aggiornata con successo.') : $this->flashWarning('Fattura aggiornata. ' . implode(' ', $tolte)));

        } catch (FatturaModificaVietataException $e) {
            return back()->withErrors(['modifica_vietata' => $e->getMessage()]);

        } catch (\App\Exceptions\Gestionale\NotaCreditoCollegamentoVietatoException $e) {
            // Coda 165: la nota collegata, modificata, ridurrebbe una fattura che un piano chiede ancora per intero.
            return back()->withErrors(['fattura_rettificata_id' => $e->getMessage()]);

        } catch (\App\Exceptions\Gestionale\NotaCreditoAvvisoDaConfermareException $e) {
            // Coda 165: il piano ha incassato — la modifica si salva dopo la conferma, con un secondo invio (R5).
            return back()->withErrors(['avviso_nota' => $e->getMessage()]);

        } catch (UniqueConstraintViolationException $e) {
            if (! CollisioneUnicaFattura::rilevata($e)) {
                throw $e;
            }

            // ⚠️ Può capitare anche qui nonostante `guardiaNumeroDocumentoCollidente()`: quella
            // guardia guarda solo dentro lo stesso esercizio (D4-forte), l'indice
            // `unique_ft_condominio` no — è scoped al condominio. Due fatture con lo stesso
            // fornitore, numero e data ma in esercizi diversi passano la guardia e arrivano qui.
            Log::error("Fattura duplicata bloccata dall'indice unico in modifica, ID {$fattura->id}: ".$e->getMessage());

            return back()->withErrors([
                'numero_documento' => 'Esiste già una fattura di questo fornitore con lo stesso numero documento e la stessa data.',
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            // La delibera scelta non si sceglie per quel ruolo (R7): la frase torna accanto al campo.
            throw $e;
        } catch (\App\Exceptions\Gestionale\RifiutoDellEsercizioDellaData $e) {
            // Il rifiuto della data (1095, 1121 (e)) torna alla pagina sotto il suo codice (1125), prima del catch generico che lo farebbe una frase
            // sotto «error» senza il codice (scettico della tappa 2, M2).
            throw $e->perLaPagina();

        } catch (\Exception $e) {
            Log::error("Errore modifica fattura ID {$fattura->id}: ".$e->getMessage());

            return back()->withErrors(['error' => \App\Support\Errori\MessaggioPerLaPagina::di($e, 'FatturaPassivaController@update')]);
        }
    }

    /**
     * 1.12.0-beta.13 (§1.4 del progetto della tappa 2): chi sceglie, cambia o toglie la delibera della competenza o della spesa imprevista deve gestire le assemblee
     * (`AccessoAlleAssemblee`). Una modifica che lascia la delibera com'era non lo chiede: la fattura si cambia come prima. Prima del salvataggio, così un
     * rifiuto non lascia niente a metà.
     */
    private function puoCollegareLeDelibere(StoreFatturaRequest|UpdateFatturaRequest $request, ?FatturaPassiva $fattura): void
    {
        $delibere = $request->delibereDellaFattura();
        $cambia = false;
        $ruoli = ['competenza' => [\App\Enums\Assemblee\RuoloCollegamento::COMPETENZA, 'delibera_competenza_id'],
            'spesa' => [\App\Enums\Assemblee\RuoloCollegamento::ORIGINE_DELLA_SPESA, 'delibera_spesa_id']];
        foreach ($ruoli as $chiave => [$ruolo, $campo]) {
            $prima = $fattura === null ? null : \App\Services\Assemblee\CollegamentiDelleDelibere::delibera($fattura, $ruolo->value)?->id;
            $dopo = $delibere[$chiave]?->id;
            $togliere = $dopo === null && $prima !== null && $request->has($campo) && $request->input($campo) === null;
            if (($dopo !== null && (int) $dopo !== (int) $prima) || $togliere) {
                $cambia = true;
            }
        }
        if ($cambia) {
            Gate::allowIf(\App\Services\Assemblee\AccessoAlleAssemblee::gestisce($request->user()), __('errors.403_message'));
        }
    }

    /**
     * I collegamenti della fattura alle delibere scelte nel modulo, dopo il salvataggio e nella stessa transazione: la competenza (ruolo `competenza`) e la
     * spesa imprevista con l'origine «delibera assembleare» (ruolo `origine_della_spesa`). Le colonne di oggi le ha già scritte la richiesta dalla delibera.
     * In modifica, la competenza mandata vuota (un periodo, o nessuna) toglie il collegamento di prima.
     */
    private function collegaLeDelibere(StoreFatturaRequest|UpdateFatturaRequest $request, FatturaPassiva $fattura): void
    {
        $delibere = $request->delibereDellaFattura();
        $utente = $request->user();
        $ruoli = ['competenza' => [\App\Enums\Assemblee\RuoloCollegamento::COMPETENZA, 'delibera_competenza_id'],
            'spesa' => [\App\Enums\Assemblee\RuoloCollegamento::ORIGINE_DELLA_SPESA, 'delibera_spesa_id']];
        foreach ($ruoli as $chiave => [$ruolo, $campo]) {
            $delibera = $delibere[$chiave];
            $prima = \App\Services\Assemblee\CollegamentiDelleDelibere::delibera($fattura, $ruolo->value);
            if ($delibera !== null && (int) $prima?->id !== (int) $delibera->id) {
                \App\Services\Assemblee\CollegamentiDelleDelibere::collega($fattura, $ruolo->value, $delibera, null, $utente);
            } elseif ($delibera !== null) {
                // La stessa delibera di prima: niente cambia, e una revoca venuta dopo non ferma la modifica della fattura (R4).
                continue;
            } elseif ($request->has($campo) && $request->input($campo) === null && $prima !== null) {
                \App\Services\Assemblee\CollegamentiDelleDelibere::scollega($fattura, $ruolo->value, $utente);
            }
        }
    }

    /**
     * Approva una fattura in stato "da_approvare" (flusso interno).
     *
     * Transizione: da_approvare → approvata.
     * Differisce dalla ratifica sforo perché non richiede motivazioni legali.
     */
    public function approva(Condominio $condominio, FatturaPassiva $fattura): RedirectResponse
    {
        if ($fattura->stato_approvazione !== 'da_approvare') {
            return back()->with($this->flashError(
                'Operazione non valida: questa fattura non è in stato "da approvare".'
            ));
        }

        $fattura->update(['stato_approvazione' => 'approvata']);

        Log::info("Fattura ID {$fattura->id} approvata (da_approvare → approvata) da utente ID ".Auth::id());

        return back()->with($this->flashSuccess('Fattura approvata con successo.'));
    }

    /**
     * Registra la ratifica assembleare di una fattura in sforo motivato (Art. 1135 c.c.).
     *
     * Transizione: sforo_motivato → approvata.
     * La fattura diventa selezionabile per il pagamento in PagamentoNew.
     * I dati dell'approvazione (note, timestamp, utente) vengono salvati in dati_extra
     * per garantire l'audit trail della delibera assembleare.
     */
    public function approvaSforo(Request $request, Condominio $condominio, FatturaPassiva $fattura): RedirectResponse
    {
        // Guard: solo fatture in sforo_motivato possono essere ratificate
        if ($fattura->stato_approvazione !== 'sforo_motivato') {
            return back()->with($this->flashError(
                'Operazione non valida: questa fattura non è in stato "sforo motivato".'
            ));
        }

        $request->validate([
            'note' => 'nullable|string|max:1000',
        ]);

        $datiExtra = $fattura->dati_extra ?? [];
        // 1.12.0-beta.13 (decisione 561): da qui lo sblocco è per l'urgenza, e la ratifica arriva con la delibera dell'assemblea. La chiave `urgenza` lo
        // distingue da una ratifica fatta prima della 1.12 con la stessa nota, che resta ratificata.
        $datiExtra['ratifica_assembleare'] = [
            'note' => $request->input('note'),
            'approvato_il' => now()->toIso8601String(),
            'approvato_da' => Auth::id(),
            'urgenza' => true,
        ];

        $fattura->update([
            'stato_approvazione' => 'approvata',
            'dati_extra' => $datiExtra,
        ]);

        Log::info("Fattura ID {$fattura->id} ratificata (sforo_motivato → approvata) da utente ID ".Auth::id());

        // La fattura non è ratificata: il pagamento è sbloccato, e la ratifica arriva con la delibera della prima assemblea.
        return back()->with($this->flashSuccess(
            'Pagamento sbloccato per l\'urgenza: la paghi adesso. La ratifica arriva con la delibera della prima assemblea di '.$condominio->nome.'.'
        ));
    }

    /**
     * Mostra il dettaglio della singola fattura passiva.
     *
     * Include le righe di dettaglio, i documenti allegati e le informazioni
     * sull'eventuale ratifica dello sforo motivato.
     */
    public function show(Condominio $condominio, FatturaPassiva $fattura): Response
    {
        $fattura->load([
            'fornitore',
            'righe.conto.parent',
            // La voce della riga di un'unità, che la scheda mostra al posto della voce comune (vuota su quella riga).
            'righe.contoAddebito.parent',
            // L'unità della riga addebitata a una sola unità, che la scheda scrive accanto alla voce con il nome di ogni altra pagina («Int. 3»).
            'righe.immobile:id,interno,nome,codice_immobile',
            'documenti',
            // Beta.19: le coperture fondo alimentano il banner "conferma con
            // giroconto" (pianificata) / "coperta da GIR-…" (confermata).
            'coperture.scritturaGiroconto:id,numero_protocollo',
            // Coda 165 (1.11.0-beta.36): la fattura che la nota rettifica, e le note collegate alla fattura.
            'fatturaRettificata:id,numero_documento,data_documento',
            'noteCollegate:id,numero_documento,data_documento,totale_documento,tipo_documento,fattura_rettificata_id,stato_approvazione',
        ]);

        $fattura->righe->each(fn ($riga) => $riga->immobile?->append('etichetta'));

        // Caricamento del nome utente che ha ratificato se presente
        $utenteRatifica = null;
        if (! empty($fattura->dati_extra['ratifica_assembleare']['approvato_da'])) {
            $utenteRatifica = DB::table('users')
                ->where('id', $fattura->dati_extra['ratifica_assembleare']['approvato_da'])
                ->value('name');
        }

        $listaCondomini = CondominioResource::collection($this->getCondomini())->resolve();
        $esercizio = $this->getEsercizioCorrente($condominio);

        return Inertia::render('gestionale/movimenti/fatture/FatturaShow', [
            'condominio' => new CondominioResource($condominio),
            // Coda 133: anche `FatturaShow` offre «Registra pagamento», e deve sapere se la
            // nota è nata da uno storno — chiave o legame inverso. Qui il documento è uno solo.
            'fattura' => $fattura->setAttribute('e_nata_da_storno', $fattura->eNataDaStorno()),
            'utenteRatifica' => $utenteRatifica,
            // 1.12.0-beta.13 (R12, decisione 561): la ratifica dell'assemblea come la legge la pagina (scene 1b e 1d), `null` se non è mai servita.
            'ratifica' => \App\Http\Controllers\Assemblee\RatificaPerLePagine::perLaPagina($fattura),
            // Il rendiconto dell'esercizio della fattura è approvato: la parte con il rendiconto «è approvata» e non «si approva». `null` se no.
            'approvazione_del_rendiconto' => \App\Http\Controllers\Assemblee\RatificaPerLePagine::approvazioneDelRendiconto($fattura),
            'esercizio' => $esercizio,
            'condomini' => $listaCondomini,
            // Il motivo autoritativo — sono quattro condizioni diverse (pagata, stornata,
            // pregressa, sforo da ratificare) e il frontend ne teneva solo
            // un'approssimazione booleana per abilitare/disabilitare i controlli. Un
            // amministratore con lo sforo da ratificare vedeva lo stesso identico
            // messaggio generico di uno con la fattura già pagata — segnalato da
            // Vincenzo il 03/09/2026 («non mi spiego perché, la fattura non è ancora
            // stata pagata»): il motivo vero c'era già lato server, mancava solo di
            // arrivare qui.
            'motivoBloccoModifica' => $this->service->motivoBloccoModifica($fattura),
            // Coda 689: il riquadro «Le rate», con «Metti a rate questa spesa» solo se resta qualcosa da mettere a rate; altrimenti «Apri il piano».
            'mettere_a_rate' => \App\Services\Gestionale\SpesaDaMettereARate::perLaFattura($fattura, request()->user()),
            // I dati già scritti da strade che ora si chiudono: una riga per ciò che non va, con che cosa fare. Niente si corregge da solo.
            'avvisiSulDato' => $this->avvisiSulDato($fattura),
        ]);
    }

    /**
     * Le righe sulla scheda per i dati già scritti che le regole di oggi non lascerebbero scrivere, ognuna con la via d'uscita:
     *
     * - la pregressa con la data dentro la sua gestione (la pagina la spuntava da sola guardando l'inizio dell'esercizio): storno e registrazione nuova;
     * - la fattura su una gestione che non è del suo esercizio (il server la accettava): Modifica.
     *
     * La fattura stornata e la nota di credito no: non c'è niente da fare su di loro.
     *
     * @return list<string>
     */
    private function avvisiSulDato(FatturaPassiva $fattura): array
    {
        if ($fattura->tipo_documento !== 'fattura' || $fattura->stato_pagamento === StatoPagamentoFattura::STORNATA || ($fattura->dati_extra['is_stornata'] ?? false)) {
            return [];
        }
        $gestione = $fattura->gestione_id ? \App\Models\Gestione::query()->find($fattura->gestione_id) : null;
        if ($gestione === null) {
            return [];
        }

        $avvisi = [];
        $data = $fattura->data_documento;
        if ($fattura->is_pregresso && $data !== null && $gestione->data_inizio !== null
            && $data->gte($gestione->data_inizio) && ($gestione->data_fine === null || $data->lte($gestione->data_fine))
            // Coperta per intero dai saldi iniziali è il debito d'apertura (il condominio preso a metà anno): stornarla conterebbe il costo due volte.
            && FatturaPassiva::coperteDaiSaldiIniziali([(int) $fattura->id]) === []) {
            $periodo = $gestione->data_inizio->format('d/m/Y') . ($gestione->data_fine !== null ? ' – ' . $gestione->data_fine->format('d/m/Y') : '');
            $avvisi[] = "Segnata come pregressa, ma la data è dentro la gestione «{$gestione->nome}» ({$periodo}): se è una spesa di questa gestione, "
                . 'stornala e registrala di nuovo.';
        }

        $dellEsercizio = DB::table('esercizio_gestione')->where('esercizio_id', $fattura->esercizio_id)->where('gestione_id', $gestione->id)->exists();
        if (! $dellEsercizio) {
            $esercizio = $fattura->esercizio()->value('nome');
            $avvisi[] = "La gestione «{$gestione->nome}» non è dell'esercizio «{$esercizio}»: la spesa non entra nei conti di questo esercizio. "
                . 'Correggi la gestione da Modifica.';
        }

        return $avvisi;
    }

    /**
     * Esegue il download sicuro (protetto) del file PDF allegato alla fattura.
     *
     * Applica un controllo autorizzativo tramite Policy e un controllo anti-IDOR polimorfico
     * per garantire che il documento richiesto appartenga effettivamente alla fattura in oggetto.
     * I file sono protetti nel disco privato (local) del server.
     *
     * @param  Condominio  $condominio  Il condominio della fattura.
     * @param  FatturaPassiva  $fattura  La fattura passiva "contenitore".
     * @param  Documento  $documento  Il documento polimorfico associato.
     * @return BinaryFileResponse|RedirectResponse Il file binario da scaricare, o un redirect in caso di errore/divieto.
     */
    public function download(Condominio $condominio, FatturaPassiva $fattura, Documento $documento)
    {
        // 1. AUTORIZZAZIONE
        Gate::authorize('view', $documento);

        // 2. CONTROLLO ANTI-IDOR
        if ($documento->documentable_id !== $fattura->id || $documento->documentable_type !== FatturaPassiva::class) {
            abort(403, 'Azione non autorizzata. Il documento non appartiene a questa fattura.');
        }

        try {
            // 3. VERIFICA ESISTENZA
            if (! app(ArchivioDocumenti::class)->esiste($documento->path)) {
                return redirect()->back()->with(
                    $this->flashError(__('documenti.file_not_found') ?? 'File della fattura non trovato sul server.')
                );
            }

            // In streaming, non da un percorso assoluto: sul disco S3 un percorso non esiste.
            // `nomeDiScaricamento()` e non `$documento->name`: qui il nome nasce da
            // `getClientOriginalName()`, quindi **di norma** l'estensione ce l'ha già e il metodo
            // non tocca niente. Ma «di norma» non è «sempre» — un nome di file senza estensione
            // arriva da qualunque sistema che lo generi — e soprattutto la regola del nome di
            // scaricamento dev'essere **una sola** in tutto il progetto: è averla avuta in due
            // copie che ha prodotto la segnalazione dal forum sui documenti d'archivio.
            return app(ArchivioDocumenti::class)->scarica($documento->path, $documento->nomeDiScaricamento());

        } catch (\Exception $e) {
            Log::error("Errore download fattura ID {$fattura->id}: ".$e->getMessage());

            return redirect()->back()->with(
                $this->flashError(__('documenti.error_downloading_document') ?? 'Errore durante il download del documento.')
            );
        }
    }

    /**
     * Allega un documento a una fattura già registrata (Coda 102, 1.11.0-beta.12).
     *
     * Non passa da aggiornaFattura(): niente scritture da ricreare, niente allegati
     * esistenti da cancellare. Consentito anche a esercizio chiuso e su una fattura
     * stornata — un documento è una prova, non un fatto contabile.
     *
     * ⚠️ **Il `Gate` c'è**, a differenza di una prima stesura che l'aveva tolto
     * motivando l'assenza con «nessun'altra azione di questo controller passa dalla
     * policy dei documenti» — falso: `download()` (sotto) ci passa già, sullo stesso
     * modello. La revisione avversariale della beta.12 l'ha preso: senza il Gate un
     * utente col solo permesso di pannello poteva allegare un file che poi
     * `download()` gli avrebbe negato di riaprire.
     */
    public function storeDocumento(StoreFatturaDocumentoRequest $request, Condominio $condominio, FatturaPassiva $fattura): RedirectResponse
    {
        abort_if($fattura->condominio_id !== $condominio->id, 403, 'Accesso non autorizzato.');

        Gate::authorize('create', Documento::class);

        try {
            $this->service->aggiungiDocumento($fattura, $request->file('file'));

            return back()->with($this->flashSuccess('Documento allegato con successo.'));

        } catch (\Exception $e) {
            Log::error("Errore allegando documento alla fattura ID {$fattura->id}: ".$e->getMessage());

            return back()->with($this->flashError('Errore durante il caricamento del documento: '.\App\Support\Errori\MessaggioPerLaPagina::di($e, 'FatturaPassivaController@storeDocumento')));
        }
    }

    /**
     * Rimuove un documento allegato a una fattura (Coda 102, 1.11.0-beta.12).
     *
     * Stesso controllo anti-IDOR di download(): un documento allegabile da qui deve
     * appartenere davvero a questa fattura, non essere un id indovinato.
     *
     * ⚠️ **Guardia sullo stato, aggiunta dopo la revisione avversariale della
     * beta.12 — asimmetrica rispetto a storeDocumento() di proposito.** Allegare è
     * consentito anche a esercizio chiuso (un documento è una prova, non riscrive un
     * bilancio — decisione di Vincenzo, 01/09/2026). *Eliminare* no: `Documento` non
     * usa SoftDeletes, quindi la cancellazione è definitiva e senza traccia, e prima
     * di questa beta un allegato non era mai cancellabile da nessuna schermata su una
     * fattura in uno di questi stati. La stessa ragione che giustifica di aggiungere
     * una prova vieta di distruggerla: si riusa `motivoBloccoModifica()`, lo stesso
     * elenco di stati che già blocca la Modifica.
     */
    public function destroyDocumento(Condominio $condominio, FatturaPassiva $fattura, Documento $documento): RedirectResponse
    {
        abort_if($fattura->condominio_id !== $condominio->id, 403, 'Accesso non autorizzato.');

        if ($documento->documentable_id !== $fattura->id || $documento->documentable_type !== FatturaPassiva::class) {
            abort(403, 'Azione non autorizzata. Il documento non appartiene a questa fattura.');
        }

        Gate::authorize('delete', $documento);

        if ($motivo = $this->service->motivoBloccoModifica($fattura)) {
            return back()->with($this->flashError(
                "Non è possibile eliminare l'allegato: {$motivo} (la cancellazione di un documento non ha uno storno: è definitiva)."
            ));
        }

        try {
            app(ArchivioDocumenti::class)->elimina($documento->path);

            $documento->delete();

            return back()->with($this->flashSuccess('Documento eliminato con successo.'));

        } catch (\Exception $e) {
            Log::error("Errore eliminando documento dalla fattura ID {$fattura->id}: ".$e->getMessage());

            return back()->with($this->flashError('Errore durante l\'eliminazione del documento.'));
        }
    }

    /**
     * Per ogni voce con un già versato, quello che i piani attivi del riparto (non straordinari) ne hanno già fatto, per esercizio del piano, dalle
     * righe del riparto che hanno scritto: `conto_id => [esercizio_id => ['tolto' => già versato tolto, 'lordo' => lordo chiesto]]`, in centesimi. Il
     * motore toglie a un piano nuovo solo il già versato che resta, sulla parte della voce che resta da chiedere (`QuotaDellaChiamata::dagliAltriPiani`):
     * la stima dell'integrativo nel modale dello sforo fa lo stesso conto.
     *
     * @param  list<int>  $contiIds
     * @return array<int, array<string, array{tolto: int, lordo: int}>>
     */
    private function giaVersatoDeiPiani(array $contiIds): array
    {
        if ($contiIds === []) {
            return [];
        }
        $righe = DB::table('righe_riparto')
            ->join('piani_rate', 'piani_rate.id', '=', 'righe_riparto.piano_rate_id')
            ->whereIn('righe_riparto.conto_id', $contiIds)
            ->whereIn('righe_riparto.tipo', [\App\Models\Gestionale\RigaRiparto::TIPO_RIPARTO, \App\Models\Gestionale\RigaRiparto::TIPO_NETTING])
            ->where('piani_rate.attivo', true)
            ->where(fn ($q) => $q->whereNull('piani_rate.tipo')->orWhere('piani_rate.tipo', '!=', 'straordinario'))
            ->where(fn ($q) => $q->whereNull('piani_rate.natura')->orWhere('piani_rate.natura', '!=', \App\Models\Gestionale\PianoRate::NATURA_ADDEBITI))
            ->groupBy('righe_riparto.conto_id', 'righe_riparto.piano_rate_id', 'righe_riparto.tipo')
            ->selectRaw('righe_riparto.conto_id as conto_id, righe_riparto.piano_rate_id as piano_rate_id, righe_riparto.tipo as tipo, SUM(righe_riparto.importo) as totale')
            ->get();
        if ($righe->isEmpty()) {
            return [];
        }
        $competenza = app(\App\Services\Riparto\CompetenzaDelPiano::class);
        $esercizi = \App\Models\Gestionale\PianoRate::whereIn('id', $righe->pluck('piano_rate_id')->unique()->all())->get()
            ->mapWithKeys(fn ($p) => [(int) $p->id => (string) ($competenza->esercizioDelPiano($p)?->id ?? '')]);
        $esito = [];
        foreach ($righe as $riga) {
            $esercizio = $esercizi[(int) $riga->piano_rate_id] ?? '';
            $voce = &$esito[(int) $riga->conto_id][$esercizio];
            $voce ??= ['tolto' => 0, 'lordo' => 0];
            if ($riga->tipo === \App\Models\Gestionale\RigaRiparto::TIPO_NETTING) {
                $voce['tolto'] += abs((int) $riga->totale);
            } else {
                $voce['lordo'] += max(0, (int) $riga->totale);
            }
            unset($voce);
        }

        return $esito;
    }
}

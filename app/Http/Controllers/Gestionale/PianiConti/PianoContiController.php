<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\PianiConti;

use App\Enums\StatoPianoRate;
use App\Http\Controllers\Controller;
use App\Http\Requests\Gestionale\PianoConto\CreatePianoContoRequest;
use App\Http\Requests\Gestionale\PianoConto\PianoContoIndexRequest;
use App\Http\Requests\Gestionale\PianoConto\UpdatePianoContoRequest;
use App\Http\Resources\Condominio\CondominioResource;
use App\Http\Resources\Gestionale\PianiDeiConti\Conti\ContoResource;
use App\Http\Resources\Gestionale\PianiDeiConti\PianoDeiContiResource;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Fornitore;
use App\Models\Tabella;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\PianoConto;
use App\Models\Gestione;
use App\Services\Gestionale\BloccoDellaVoce;
use App\Services\Gestionale\BudgetCoverageService;
use App\Services\Gestionale\ImportoDellaVoce;
use App\Services\Gestionale\Esercizi\RiprendiDalleSpese;
use App\Services\Gestionale\PianoDellaDifferenza;
use App\Services\Gestionale\CodiceDellaVoce;
use App\Services\Gestionale\SpesaPerVoceService;
use App\Traits\HandleFlashMessages;
use App\Traits\OrdinaElenco;
use App\Traits\PaginaElenco;
use App\Traits\HasCondomini;
use App\Traits\HasEsercizio;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB; 
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Support\Facades\Log;

class PianoContiController extends Controller
{
    use HandleFlashMessages, HasCondomini, HasEsercizio, OrdinaElenco, PaginaElenco;

    public function index(PianoContoIndexRequest $request, Condominio $condominio, Esercizio $esercizio): Response
    {
        $validated = $request->validated();

        // Le righe per pagina si risolvono qui, una volta: la scelta esplicita se c'è, altrimenti
        // quella che l'utente aveva già fatto su questo elenco, altrimenti le impostazioni generali.
        $validated['per_page'] = $this->righePerPagina($request);

        $pianiDeiConti = $condominio->pianiDeiConti()
            ->whereHas('gestione.esercizi', function ($q) use ($esercizio) {
                $q->where('esercizio_id', $esercizio->id);
            })
            ->with(['gestione.esercizi' => function ($q) use ($esercizio) {
                $q->where('esercizio_id', $esercizio->id);
            }])
            ->when($validated['nome'] ?? false, function ($query, $nome) {
                $query->where('nome', 'like', "%{$nome}%");
            })
            ->tap(fn ($q) => $this->ordina($q, $validated, PianoContoIndexRequest::colonneOrdinabili(), predefinita: 'nome'))
            ->paginate($validated['per_page']);

        $esercizi = $condominio->esercizi()
            ->orderBy('data_inizio', 'desc')
            ->get(['id', 'nome', 'stato']);

        return Inertia::render('gestionale/pianiDeiConti/PianiDeiContiList', [
            'condominio'    => $condominio,
            'esercizio'     => $esercizio,
            'esercizi'      => $esercizi,
            'condomini'     => CondominioResource::collection($this->getCondomini()),
            'pianiDeiConti' => PianoDeiContiResource::collection($pianiDeiConti)->resolve(),
            'meta' => [
                'current_page' => $pianiDeiConti->currentPage(),
                'last_page'    => $pianiDeiConti->lastPage(),
                'per_page'     => $pianiDeiConti->perPage(),
                'total'        => $pianiDeiConti->total(),
            ],
            'filters' => $request->only(['nome']),
            'sort'      => $validated['sort'] ?? null,
            'direction' => $validated['direction'] ?? null,
        ]);
    }

    public function create(Condominio $condominio, Esercizio $esercizio)
    {
        $condomini = $this->getCondomini();

        $esercizi = $condominio->esercizi()
            ->orderBy('data_inizio', 'desc')
            ->get(['id', 'nome', 'stato']);

        $gestioni = Gestione::whereHas('esercizi', function ($query) use ($esercizio) {
                $query->where('esercizio_id', $esercizio->id);
            })
            ->whereDoesntHave('pianoConto')
            ->with(['esercizi' => function ($query) use ($esercizio) {
                $query->where('esercizio_id', $esercizio->id);
            }])
            ->get();

        if ($gestioni->isEmpty()) {
            return to_route('admin.gestionale.esercizi.piani-conti.index', [
                'condominio' => $condominio->id,
                'esercizio'  => $esercizio->id,
            ])->with($this->flashWarning(__('gestionale.warning_all_gestioni_have_piano_conti')));
        }

        return Inertia::render('gestionale/pianiDeiConti/PianiDeiContiNew', [
            'condominio' => $condominio,
            'esercizio'  => $esercizio,
            'esercizi'   => $esercizi,
            'condomini'  => $condomini,
            'gestioni'   => $gestioni,
        ]);
    }

    public function store(CreatePianoContoRequest $request, Condominio $condominio, Esercizio $esercizio): RedirectResponse
    {
        try {
            $data       = $request->validated();
            $pianoConto = PianoConto::create($data);

            return to_route('admin.gestionale.esercizi.piani-conti.show', [
                'condominio' => $condominio->id,
                'esercizio'  => $esercizio->id,
                'pianoConto' => $pianoConto->id,
            ])->with($this->flashSuccess(__('gestionale.success_create_piano_conto')));

        } catch (\Throwable $e) {
            Log::error('Error creating piano conti', [
                'condominio_id' => $condominio->id,
                'message'       => $e->getMessage(),
                'trace'         => $e->getTraceAsString(),
            ]);

            return to_route('admin.gestionale.esercizi.piani-conti.index', [
                'condominio' => $condominio->id,
                'esercizio'  => $esercizio->id,
            ])->with($this->flashError(__('gestionale.error_create_piano_conto')));
        }
    }

    /**
     * Concatenazione di gruppo portabile fra MySQL e SQLite.
     *
     * MySQL vuole `GROUP_CONCAT(col SEPARATOR ', ')`, SQLite `group_concat(col, ', ')`:
     * la forma MySQL fa fallire la query su SQLite con «near "SEPARATOR": syntax error».
     * Finché era hardcodata, l'intera pagina Piano dei Conti era impossibile da testare
     * (ogni richiesta HTTP restituiva 500 nella suite, che gira su SQLite).
     */
    private function groupConcat(string $colonna, string $separatore): string
    {
        $sep = "'".str_replace("'", "''", $separatore)."'";

        return DB::connection()->getDriverName() === 'sqlite'
            ? "group_concat({$colonna}, {$sep})"
            : "GROUP_CONCAT({$colonna} SEPARATOR {$sep})";
    }

    public function show(Condominio $condominio, Esercizio $esercizio, PianoConto $pianoConto, SpesaPerVoceService $spesaPerVoce): Response
    {
        // Serve alla scorciatoia "crea piano rate" sulla card sforo: senza la relazione
        // caricata, PianoDeiContiResource la omette (whenLoaded) e il link non si forma.
        $pianoConto->loadMissing(['gestione']);

        // Il caricamento scende di DUE livelli di discendenza, non di uno. Il piano dei conti
        // ne prevede due in tutto — capitolo e sottoconto — ma fino alla 1.9.1 il menu del
        // capitolo padre lasciava creare un terzo livello, e quei dati arrivano intatti qui.
        // Con un livello solo `ContoResource` ometteva la chiave `sottoconti` del nipote
        // (whenLoaded), quindi la voce esisteva nel database, bloccava la cancellazione del
        // padre e non compariva da nessuna parte: invisibile e non eliminabile.
        // Caricarla è ciò che dà all'amministratore la via d'uscita.
        $conti = Conto::with([
            'sottoconti' => function ($query) {
                $query->with([
                    'tabelleMillesimali.tabella',
                    'tabelleMillesimali.ripartizioni' => fn($q) => $q->orderBy('soggetto'),
                    'pianiRate',
                    'sottoconti' => fn($q) => $q->with([
                        'tabelleMillesimali.tabella',
                        'tabelleMillesimali.ripartizioni' => fn($q2) => $q2->orderBy('soggetto'),
                        'pianiRate',
                    ]),
                ]);
            },
            'tabelleMillesimali.tabella',
            'tabelleMillesimali.ripartizioni' => fn($q) => $q->orderBy('soggetto'),
            'pianiRate', 
        ])->where('piano_conto_id', $pianoConto->id)
        ->whereNull('parent_id')
        ->orderBy('nome')
        ->get();
        // Decisione 1122: il piano dei conti visto da un esercizio fotografato mostra il suo preventivo, non quello dell'esercizio dopo.
        ImportoDellaVoce::sovrapponi($conti, $esercizio);

        // Mappa dei Budget Originali (PRIMA della sovrascrittura)
        $budgetOriginaliMap = [];
        foreach ($conti as $c) {
            $budgetOriginaliMap[$c->id] = $c->importo;
            foreach ($c->sottoconti as $s) {
                $budgetOriginaliMap[$s->id] = $s->importo;
            }
        }

        // Speso reale letto dal libro giornale: include regolazioni immediate e
        // fatture pregresse, invisibili alla vecchia query su righe_fattura.
        // Le spese ad personam restano fuori (nascono con voce_spesa_id = null):
        // qui la vecchia query era anche l'unica delle quattro copie a NON
        // escluderle, quindi questa pagina le sommava allo speso comune.
        $fatturatoMap = $spesaPerVoce->perEsercizio($esercizio);

        // 4. Addebiti Personali (Widget Audit) - FIX Comproprietà
        // Leggiamo la riga fattura, raggruppando i nomi dei proprietari con GROUP_CONCAT
        $addebitiRaw = DB::table('righe_fattura')
            ->join('fatture_passive', 'righe_fattura.fattura_passiva_id', '=', 'fatture_passive.id')
            ->leftJoin('immobili', 'righe_fattura.immobile_id', '=', 'immobili.id')
            // ⚠️ Senza filtro su `attivo` e senza `RisolutoreTitolari`, com'era: è un'etichetta
            // (i nomi accanto alla riga di fattura, concatenati per riga: con due proprietari escono
            // due nomi, non due righe), non un addebito. Senza filtro su `attivo` un proprietario
            // cessato compare accanto a quello attuale: censito nell'inventario B1 (§4.3), da chiudere
            // con B2 quando il risolutore avrà i periodi — cambierebbe ciò che la pagina mostra.
            ->leftJoin('anagrafica_immobile', fn($j) => $j->on('immobili.id', '=', 'anagrafica_immobile.immobile_id')->where('anagrafica_immobile.tipologia', 'proprietario'))
            ->leftJoin('anagrafiche', 'anagrafica_immobile.anagrafica_id', '=', 'anagrafiche.id')
            ->where('fatture_passive.esercizio_id', $esercizio->id)
            ->where('fatture_passive.stato_approvazione', '!=', 'contestata')
            ->select(
                'righe_fattura.id as riga_id', // Group By sulla riga
                'righe_fattura.conto_id', 
                'righe_fattura.immobile_id', 
                'immobili.nome as imm_nome', 
                'immobili.interno as imm_int', 
                DB::raw($this->groupConcat('anagrafiche.nome', ', ').' as ana_nome'), // Unisce Cecilia e Marta
                DB::raw('(righe_fattura.importo_imponibile + righe_fattura.importo_iva) as riga_tot')
            )
            ->groupBy(
                'righe_fattura.id',
                'righe_fattura.conto_id', 
                'righe_fattura.immobile_id', 
                'immobili.nome', 
                'immobili.interno', 
                'riga_tot'
            )
            ->get();

        $addebitiMap = [];
        // Raccogliamo le spese per CONTO. Attenzione: più righe condominiali nello stesso conto vanno sommate!
        foreach ($addebitiRaw as $riga) {
            $contoId = (int)$riga->conto_id;
            
            if ($riga->immobile_id) {
                // È uno spesa privata
                $addebitiMap[$contoId][] = [
                    'tipo' => 'privato',
                    // L'interno è facoltativo dalla beta.58: senza guardia questa riga scriveva
                    // «Posto auto 3 (Int. )», parentesi vuota compresa.
                    'immobile' => trim((string) $riga->imm_int) !== ''
                        ? $riga->imm_nome.' (Int. '.$riga->imm_int.')'
                        : $riga->imm_nome,
                    'proprietario' => $riga->ana_nome ?? 'N/D',
                    'importo' => (int) $riga->riga_tot
                ];
            } else {
                // È una spesa condominiale. La accumuliamo se esiste già per questo conto.
                $found = false;
                if (isset($addebitiMap[$contoId])) {
                    foreach ($addebitiMap[$contoId] as &$add) {
                        if ($add['tipo'] === 'condominiale') {
                            $add['importo'] += (int) $riga->riga_tot;
                            $found = true;
                            break;
                        }
                    }
                }
                
                if (!$found) {
                    $addebitiMap[$contoId][] = [
                        'tipo' => 'condominiale',
                        'immobile' => 'Intero Condominio',
                        'proprietario' => 'Ripartizione Millesimale',
                        'importo' => (int) $riga->riga_tot
                    ];
                }
            }
        }

        $fattureSforo = DB::table('righe_fattura')
            ->join('fatture_passive', 'righe_fattura.fattura_passiva_id', '=', 'fatture_passive.id')
            ->where('fatture_passive.esercizio_id', $esercizio->id)
            ->where(\App\Models\Gestionale\FatturaPassiva::condizioneSforoPerLaCopertura()) // Coda 1014: anche lo sforo ordinario
            ->select('righe_fattura.conto_id', 'righe_fattura.is_sopravvenienza', 'fatture_passive.id as fattura_id', 'fatture_passive.numero_documento',
                'fatture_passive.data_documento', 'fatture_passive.dati_extra', 'righe_fattura.importo_imponibile', 'righe_fattura.importo_iva')
            ->orderBy('fatture_passive.id')->orderBy('righe_fattura.id')
            ->get();

        $coperturaVirtualeMap = [];
        $strategieSforoMap = [];
        // Rilievo M4 dello scettico della tappa 2: lo sforo è della voce, non della riga. Prima ogni riga di ogni fattura aggiungeva una scheda con il delta
        // intero della voce (due fatture oltre il preventivo, € 420,00 di sforo: due schede da € 420,00, cioè € 840,00 a colpo d'occhio). Adesso una scheda
        // per voce, con il delta una volta e l'elenco delle fatture che lo hanno portato.
        $schedeDellaVoce = [];

        foreach ($fattureSforo as $row) {
            $datiExtra = is_string($row->dati_extra) ? json_decode($row->dati_extra, true) : (array) $row->dati_extra;
            // Decisione 1274 (1): la parte con il rendiconto della fattura mista è l'attesa del conguaglio; la riga della spesa urgente ha la sua strategia.
            $strat = \App\Models\Gestionale\FatturaPassiva::strategiaDellaRigaInSforo($datiExtra, (bool) $row->is_sopravvenienza);
            $importoRiga = abs((int) $row->importo_imponibile + (int) $row->importo_iva);
            $contoDellaRiga = (int) $row->conto_id;

            // Logica intatta per il service
            if (in_array($strat, ['conguaglio_fine_anno', 'fondo_riserva'])) {
                $coperturaVirtualeMap[$contoDellaRiga] = ($coperturaVirtualeMap[$contoDellaRiga] ?? 0) + $importoRiga;
            }

            // Calcolo DELTA per il widget (es. 1952 - 1545 = 407€)
            $spesoTotale = $fatturatoMap[$row->conto_id] ?? 0;
            $budgetIniziale = $budgetOriginaliMap[$row->conto_id] ?? 0;
            $delta = max(0, $spesoTotale - $budgetIniziale);

            if ($delta > 0) {
                $override = (array) ($datiExtra['override_budget'] ?? []);
                // La strada della riga: la parte con il rendiconto (la spesa ordinaria, o la parte della fattura mista) o i lavori urgenti.
                $conIlRendiconto = ($override['strada'] ?? null) === \App\Models\Gestionale\FatturaPassiva::STRADA_RENDICONTO
                    || (! $row->is_sopravvenienza && is_array($override['parte_con_il_rendiconto'] ?? null));
                $nota = trim((string) (($override['strada'] ?? null) === \App\Models\Gestionale\FatturaPassiva::STRADA_RENDICONTO || ! $conIlRendiconto
                    ? ($override['motivazione'] ?? '')
                    : ($override['parte_con_il_rendiconto']['nota'] ?? '')));

                $scheda = &$schedeDellaVoce[$contoDellaRiga];
                $scheda['importo'] = $delta;
                $scheda['strategie'][$strat] = true;
                $fatturaId = (int) $row->fattura_id;
                if (! isset($scheda['fatture'][$fatturaId])) {
                    $scheda['fatture'][$fatturaId] = [
                        'numero' => $row->numero_documento,
                        'data' => $row->data_documento ? \Illuminate\Support\Carbon::parse($row->data_documento)->format('d/m/Y') : null,
                        'importo' => 0,
                        'strada' => $conIlRendiconto ? \App\Models\Gestionale\FatturaPassiva::STRADA_RENDICONTO : 'urgente',
                        'strategia' => $strat,
                        'nota' => $nota !== '' ? $nota : null,
                    ];
                }
                $scheda['fatture'][$fatturaId]['importo'] += $importoRiga;
                unset($scheda);
            }
        }

        foreach ($schedeDellaVoce as $contoDellaScheda => $scheda) {
            // Una strategia sola per la voce: la rata integrativa è ciò che resta da fare, poi l'attesa del conguaglio, poi il fondo (già coperto). Ogni
            // fattura dice la sua strategia nell'elenco.
            $strategie = array_keys($scheda['strategie']);
            $strat = in_array('rata_integrativa', $strategie, true) ? 'rata_integrativa'
                : (in_array('conguaglio_fine_anno', $strategie, true) ? 'conguaglio_fine_anno' : ($strategie[0] ?? 'conguaglio_fine_anno'));
            $fatture = array_values($scheda['fatture']);
            // La nota della scheda: quella dell'unica fattura, o la prima scritta; B4 dello scettico: `?:`, perché la nota vuota della strada ordinaria
            // è `''` e `??` non scattava, lasciando un paragrafo vuoto.
            $nota = collect($fatture)->pluck('nota')->filter()->first();
            $strategieSforoMap[$contoDellaScheda][] = [
                'strategia' => $strat,
                'importo' => $scheda['importo'],
                'motivazione' => $nota ?: 'Nessuna nota',
                'fatture' => $fatture,
            ];
        }

        // TUA LOGICA ORIGINALE INTATTA PER L'ALBERO VERDE
        foreach ($conti as $conto) {
            $speso = $fatturatoMap[$conto->id] ?? 0;
            if ($speso > $conto->importo) {
                $conto->importo = $speso;
            }
            foreach ($conto->sottoconti as $sottoconto) {
                $spesoSotto = $fatturatoMap[$sottoconto->id] ?? 0;
                if ($spesoSotto > $sottoconto->importo) {
                    $sottoconto->importo = $spesoSotto;
                }
            }
        }

        $coverageMap = [];
        $extraPianiNames = [];
        $gestione = $pianoConto->gestione;

        if ($gestione) {
            $service = new BudgetCoverageService();
            // Coda 962 (decisione 1352): l'ordinaria si riaggancia al nuovo esercizio (1.13.0-beta.2), quindi i piani di tutti gli esercizi sommati
            // facevano «€ 2.460,00 su € 1.230,00» (Pulizie del piano 2025 più quello del 2026): qui contano i soli piani dell'esercizio guardato.
            // Restano su tutta la gestione la straordinaria, che dura più esercizi (i lavori del 2025 finanziano ancora il 2026: il suo piano è
            // dell'esercizio in cui è nato), e la stagione di un'ordinaria a cavallo, il cui piano è dell'esercizio in cui comincia (Coda 987).
            $soloQuestoEsercizio = $gestione->tipo === 'ordinaria'
                && \App\Services\Riparto\StagioneDelPiano::dellaGestione($gestione, $esercizio) === null;
            $report  = $service->analyze($gestione, $fatturatoMap, $coperturaVirtualeMap, $soloQuestoEsercizio ? (int) $esercizio->id : null, (int) $esercizio->id);

            foreach ($report['items'] ?? [] as $item) {
                $coverageMap[(int) $item['id']] = (int) ($item['pianificato'] ?? 0);
            }

            $extraPianiNames = \App\Models\Gestionale\PianoRate::where('gestione_id', $gestione->id)
                ->where('tipo', 'straordinario')
                ->pluck('nome')
                ->toArray();
        }

        // Inizio fix piani straordinari
        $pianiStraordinariMap = [];
 
        if ($gestione) {
            // Riusiamo i piani già caricati dal service (già in memoria)
            $gestione->loadMissing(['pianiRate.fattureStraordinarie']);
        
            $straordinari = $gestione->pianiRate->filter(
                fn($p) => $p->tipo === 'straordinario'
            );
        
            if ($straordinari->isNotEmpty()) {
                $fattureIds = $straordinari
                    ->flatMap->fattureStraordinarie
                    ->pluck('id')
                    ->unique()
                    ->toArray();
        
                if (!empty($fattureIds)) {
                    // Righe comuni (con conto_id) — per la distribuzione
                    $righePerFattura = DB::table('righe_fattura')
                        ->whereIn('fattura_passiva_id', $fattureIds)
                        ->whereNotNull('conto_id')
                        ->get()
                        ->groupBy('fattura_passiva_id');

                    // Totale lordo per fattura (incluse righe private) — per scalare importo_collegato
                    $totaleLordoPerFattura = DB::table('righe_fattura')
                        ->whereIn('fattura_passiva_id', $fattureIds)
                        ->selectRaw('fattura_passiva_id, SUM(importo_imponibile + importo_iva) as totale')
                        ->groupBy('fattura_passiva_id')
                        ->pluck('totale', 'fattura_passiva_id');

                    foreach ($straordinari as $piano) {
                        $statoPiano = $piano->stato instanceof \App\Enums\StatoPianoRate
                            ? $piano->stato->value
                            : $piano->stato;

                        // Coda 165: il piano con una fattura rettificata da note collegate e con le quote generate si legge da ciò
                        // che ha registrato, tutto, come nella copertura del cruscotto (W1 del terzo giro, X2 del quarto).
                        $conNote = \App\Services\Gestionale\NettoNoteCollegate::perFatture($piano->fattureStraordinarie->pluck('id')->all()) !== [];
                        $registrato = $conNote
                            ? \App\Services\Gestionale\NettoNoteCollegate::ripartoRegistratoPerConto((int) $piano->id)
                            : null;
                        // Quote senza righe (piano di prima della beta.29): senza note, come la stampa ricostruita (X1).
                        if ($conNote && $registrato === null && $piano->rate()->whereHas('rateQuote')->exists()) {
                            $conNote = false;
                        }
                        if ($registrato !== null) {
                            foreach ($registrato as $contoId => $quota) {
                                if ($quota <= 0) continue;
                                $pianiStraordinariMap[$contoId][] = ['id' => $piano->id, 'nome' => $piano->nome, 'stato' => $statoPiano, 'importo' => $quota];
                            }
                            continue;
                        }

                        foreach ($piano->fattureStraordinarie as $fattura) {
                            $importoFinanziato = (int) ($fattura->pivot->importo_collegato ?? 0);
                            if ($importoFinanziato <= 0) continue;

                            // Coda 165 (1.11.0-beta.36): con note di credito collegate, la parte per voce la dà la regola del
                            // motore (`NettoNoteCollegate::ripartoPerConto`), come nella copertura del cruscotto (V6).
                            $riparto = $conNote ? \App\Services\Gestionale\NettoNoteCollegate::ripartoPerConto((int) $fattura->id, $importoFinanziato) : null;
                            $quotePerConto = [];
                            if ($riparto !== null) {
                                $quotePerConto = $riparto;
                            } else {
                                $righeFattura = $righePerFattura->get($fattura->id, collect());
                                if ($righeFattura->isEmpty()) continue;

                                $totaleComune = $righeFattura->sum(
                                    fn($r) => $r->importo_imponibile + $r->importo_iva
                                );
                                if ($totaleComune <= 0) continue;

                                // Scala importo_collegato alla sola quota comune
                                $totaleLordo = (int) ($totaleLordoPerFattura[$fattura->id] ?? $totaleComune);
                                $importoFinanziatoScalato = $totaleLordo > 0
                                    ? (int) round(($totaleComune / $totaleLordo) * $importoFinanziato)
                                    : $importoFinanziato;

                                // Come prima della beta: riga per riga, e una quota non positiva non si somma.
                                foreach ($righeFattura as $riga) {
                                    $importoRiga = $riga->importo_imponibile + $riga->importo_iva;
                                    $quotaRiga = (int) round(($importoRiga / $totaleComune) * $importoFinanziatoScalato);
                                    if ($quotaRiga <= 0) continue;
                                    $contoRiga = (int) $riga->conto_id;
                                    $quotePerConto[$contoRiga] = ($quotePerConto[$contoRiga] ?? 0) + $quotaRiga;
                                }
                            }

                            foreach ($quotePerConto as $contoId => $quota) {
                                if ($quota <= 0) continue;

                                $trovato = false;
                                foreach ($pianiStraordinariMap[$contoId] ?? [] as &$entry) {
                                    if ($entry['id'] === $piano->id) {
                                        $entry['importo'] += $quota;
                                        $trovato = true;
                                        break;
                                    }
                                }
                                unset($entry);

                                if (!$trovato) {
                                    $pianiStraordinariMap[$contoId][] = [
                                        'id'      => $piano->id,
                                        'nome'    => $piano->nome,
                                        'stato'   => $statoPiano,
                                        'importo' => $quota,
                                    ];
                                }
                            }
                        }
                    }
                }
            }
        }
        // Fine fix piani straordinari

        ContoResource::$coverageMap = $coverageMap;
        ContoResource::$extraPianiNames = $extraPianiNames;
        ContoResource::$addebitiMap = $addebitiMap; // Passata
        ContoResource::$strategieSforoMap = $strategieSforoMap; // Passata
        ContoResource::$budgetOriginaliMap = $budgetOriginaliMap; // Passata
        // L'incassato degli incassi da terzi si dice come tale, mai come uno speso negativo; il resto della voce resta speso, come prima.
        $perTipo = $spesaPerVoce->perTipo($fatturatoMap, $esercizio);
        ContoResource::$spesoMap = $perTipo['spese'];
        ContoResource::$incassatoMap = $perTipo['incassato'];
        ContoResource::$pianiStraordinariMap = $pianiStraordinariMap;
        // Il blocco dei piani approvati per ogni voce dell'albero, a ogni livello, letto una volta.
        $idDellAlbero = [];
        $raccogli = function ($voci) use (&$raccogli, &$idDellAlbero) {
            foreach ($voci as $voce) {
                $idDellAlbero[] = (int) $voce->id;
                if ($voce->relationLoaded('sottoconti')) {
                    $raccogli($voce->sottoconti);
                }
            }
        };
        $raccogli($conti);
        ContoResource::$bloccoMap = Conto::pianiCheBloccanoLaVoce($idDellAlbero);

        // --- FIX v1.9.23: TOTALI SEPARATI (Preventivo vs Sopravvenienze) ---
        // beta.30: i totali usano il budget ORIGINALE, non `$conto->importo` — che poco
        // sopra viene gonfiato allo speso in caso di sforo. Sommando quello, il badge
        // "Preventivo" includeva già gli sfori e non era più un preventivo: accanto al
        // nuovo totale Consuntivo l'incoerenza sarebbe stata evidente (due numeri che
        // convergono man mano che si sfora, invece di divergere).
        // «Preventivo» è la somma delle sole voci di spesa; le voci di entrata hanno il loro totale e il netto da ripartire è la
        // differenza. Ogni voce conta come la conta il calcolo delle quote, per il valore assoluto dal lato del suo tipo
        // (`Conto::partiDelTipo`): una spesa scritta con il meno da una versione vecchia si addebita in positivo, e la pagina la
        // nomina (`speseNegative`). Il padre-mastro ha importo zero: i sottoconti si contano uno per uno, ciascuno col suo tipo.
        $totalePreventivo = 0;
        $totaleEntrate = 0;
        $totaleSopravvenienze = 0;
        $totaleConsuntivo = 0;
        // L'incassato delle voci di entrata ha il suo totale: il consuntivo è la somma delle sole voci di spesa.
        $totaleIncassato = (int) array_sum($perTipo['incassato']);
        $speseNegative = [];

        // Il budget originale vale per il PREVENTIVO. Non per le sopravvenienze: quelle
        // nascono fuori preventivo, il loro budget originale è zero per definizione, e
        // sommarlo darebbe un badge sempre a € 0,00 — inutile. Lì il numero che informa
        // resta l'importo corrente, come prima di questa modifica.
        $preventivoDi = fn ($c) => (int) ($budgetOriginaliMap[$c->id] ?? $c->importo);
        $spesoDi = fn ($c) => (int) ($perTipo['spese'][$c->id] ?? 0);

        // I cicli scendono a QUALSIASI profondità, non a due livelli.
        //
        // Finché il terzo livello era invisibile, escluderlo dai totali era un difetto che non
        // si vedeva: la riga non c'era e il badge sembrava coerente con l'elenco. Da questa beta
        // la riga c'è, e un preventivo di € 2.400,00 a video accanto a un badge che non lo
        // comprende è una contraddizione sulla stessa schermata — nata qui, quindi da chiudere qui.
        $sommaRamo = function ($conto, bool $dentroTecnico) use (&$sommaRamo, &$totalePreventivo, &$totaleEntrate, &$totaleSopravvenienze, &$totaleConsuntivo, &$speseNegative, $preventivoDi, $spesoDi) {
            $totaleConsuntivo += $spesoDi($conto);

            // Il flag `is_tecnico` si eredita lungo il ramo: un figlio di una sopravvenienza è
            // una sopravvenienza, che lo dichiari o no.
            $tecnico = $dentroTecnico || $conto->is_tecnico;

            if ($tecnico) {
                $totaleSopravvenienze += (int) $conto->importo;
            } else {
                $parti = Conto::partiDelTipo((string) $conto->tipo, $preventivoDi($conto));
                $totalePreventivo += $parti['spese'];
                $totaleEntrate += $parti['entrate'];
                if (Conto::eSpesaNegativa((string) $conto->tipo, $preventivoDi($conto))) {
                    $speseNegative[] = ['id' => (int) $conto->id, 'nome' => (string) $conto->nome, 'importo' => $preventivoDi($conto)];
                }
            }

            foreach ($conto->sottoconti as $sottoconto) {
                $sommaRamo($sottoconto, $tecnico);
            }
        };

        foreach ($conti as $conto) {
            $sommaRamo($conto, false);
        }

        // Le voci di spesa scritte con il meno, con i piani della gestione che le addebitano (anche dalla riga di un capitolo sopra di loro): la
        // pagina le nomina sotto i totali, e per una voce in un piano non propone una correzione che lì verrebbe rifiutata, ma rimanda alle pagine
        // dei piani il cui avviso la nomina (`avviso`). `bloccano` sono i piani che ne bloccano l'importo senza addebitarla (un piano approvato che
        // tiene la voce o il suo capitolo): lì la pagina non propone di correggere l'importo, ma nomina il piano. `terzo_livello` dice una voce al terzo
        // livello, che si salva solo con un capitolo padre di primo livello: la pagina lo dice prima della correzione.
        $pianiDelleNegative = $gestione
            ? \App\Services\Riparto\VoceDiSpesaNegativa::pianiPerVoce(array_column($speseNegative, 'id'), (int) $gestione->id)
            : [];
        $bloccoDelleNegative = Conto::pianiCheBloccanoLaVoce(array_column($speseNegative, 'id'));
        $negativeAlTerzoLivello = \App\Services\Riparto\VoceDiSpesaNegativa::alTerzoLivello(array_column($speseNegative, 'id'));
        $speseNegative = array_map(fn ($v) => $v + ['piani' => $pianiDelleNegative[$v['id']] ?? [], 'bloccano' => $bloccoDelleNegative[$v['id']] ?? [],
            'terzo_livello' => in_array($v['id'], $negativeAlTerzoLivello, true)], $speseNegative);
        // -----------------------------------------------------------------

        $fornitori = Fornitore::attivi()->orderBy('ragione_sociale')->get(['id', 'ragione_sociale']);

        return Inertia::render('gestionale/pianiDeiConti/conti/ContiNew', [
            'condominio'            => ['id' => $condominio->id, 'nome' => $condominio->nome],
            'esercizio'             => ['id' => $esercizio->id, 'nome' => $esercizio->nome, 'stato' => $esercizio->stato],
            'pianoConti'            => new PianoDeiContiResource($pianoConto),
            'conti'                 => ContoResource::collection($conti),
            'fornitori'             => $fornitori,
            'tabelle'               => Tabella::query()->where('condominio_id', $condominio->id)->orderBy('nome')->get(['id', 'nome']),
            'totalePreventivo'      => $totalePreventivo,
            'totaleEntrate'         => $totaleEntrate,
            'totaleDaRipartire'     => $totalePreventivo - $totaleEntrate,
            'totaleSopravvenienze'  => $totaleSopravvenienze,
            'totaleConsuntivo'      => $totaleConsuntivo,
            'totaleIncassato'       => $totaleIncassato,
            'speseNegative'         => $speseNegative,
            // Coda 680 (decisione 493 (15)): le voci di entrata di questo piano con un mastro di costo, con le scritture che le hanno usate.
            'vociDiEntrataNeiCosti' => app(\App\Services\Gestionale\VociDiEntrataNelMastro::class)->perCondominio((int) $condominio->id, (int) $pianoConto->id),
            // I codici che nel piano stanno su più voci, scritti prima che il codice fosse unico: la pagina li nomina e apre la voce da cambiare.
            'codiciRipetuti'        => CodiceDellaVoce::ripetuti((int) $pianoConto->id),
            // Decisioni 1138 e 1140 (1.13.0-beta.2), Coda 964 (1.13.0-beta.3): dalla pagina del terminato, dell'approvato e del bloccato l'importo
            // delle voci è fermo; i modali spengono il campo con questa frase, la stessa del rifiuto al salvataggio. Null nell'in corso.
            'importoFermo'          => ImportoDellaVoce::fraseDelFermo($esercizio),
            // Coda 962 (decisione 1352 (1)): «Riprendi dalle spese del 2025» (il pulsante dice l'anno; la finestra con le cifre per voce si legge quando si apre),
            // e il riquadro «Il preventivo è salito su N voci con le rate già emesse» con la finestra del piano della differenza (anche questa all'apertura:
            // le cifre per persona le dà il motore).
            'riprendi'              => ($annoPrima = RiprendiDalleSpese::anno($esercizio, $pianoConto)) === null ? null : ['anno_prima' => $annoPrima],
            'riprendiFinestra'      => Inertia::optional(fn () => RiprendiDalleSpese::pagina($condominio, $esercizio, $pianoConto)),
            'differenza'            => PianoDellaDifferenza::riquadro($esercizio, $pianoConto),
            'differenzaFinestra'    => Inertia::optional(fn () => PianoDellaDifferenza::anteprima($condominio, $esercizio, $pianoConto)),
        ]);
    }

    /**
     * Coda 680 (decisione 493 (15)): su comando dell'amministratore, le voci di entrata di questo piano con un mastro di costo passano al mastro delle entrate,
     * per le scritture che verranno; le righe già scritte restano dove sono, e il messaggio lo dice.
     */
    public function correggiVociDiEntrata(\Illuminate\Http\Request $request, Condominio $condominio, Esercizio $esercizio, PianoConto $pianoConto): RedirectResponse
    {
        abort_unless((int) $pianoConto->condominio_id === (int) $condominio->id, 404);
        $voci = array_values(array_filter(array_map('intval', (array) $request->input('voci', [])))) ?: null;
        $spostate = app(\App\Services\Gestionale\VociDiEntrataNelMastro::class)->correggi((int) $condominio->id, $voci, (int) $pianoConto->id);

        return back()->with($this->flashSuccess($spostate === 0 ? 'Nessuna voce da spostare.'
            : ($spostate === 1 ? 'Una voce di entrata è passata' : $spostate . ' voci di entrata sono passate') . ' al mastro «'
                . \App\Services\Gestionale\VociDiEntrataNelMastro::NOME . '», per le scritture che verranno. Le scritture già fatte restano sul mastro di prima.'));
    }

    public function edit(Condominio $condominio, Esercizio $esercizio, PianoConto $pianoConto): Response
    {
        $pianoConto->loadMissing(['gestione']);
        // La sua gestione e quelle senza un piano dei conti, come in «Nuovo piano dei conti»: su una già occupata il salvataggio è rifiutato.
        $gestioni = Gestione::whereHas('esercizi', function ($query) use ($esercizio) {
                $query->where('esercizio_id', $esercizio->id);
            })->where(fn ($query) => $query->whereDoesntHave('pianoConto')->orWhere('id', $pianoConto->gestione_id))->with(['esercizi' => function ($query) use ($esercizio) {
                $query->where('esercizio_id', $esercizio->id);
            }])->get();

        return Inertia::render('gestionale/pianiDeiConti/PianiDeiContiEdit', [
            'condominio'  => $condominio,
            'esercizio'   => $esercizio,
            'gestioni'    => $gestioni,
            'pianoConti'  => new PianoDeiContiResource($pianoConto),
        ]);
    }

    public function update(UpdatePianoContoRequest $request, Condominio $condominio, Esercizio $esercizio, PianoConto $pianoConto): RedirectResponse
    {
        try {

            $data = $request->validated();
            $pianoConto->update($data);
            return to_route('admin.gestionale.esercizi.piani-conti.index', [
                'condominio' => $condominio->id, 'esercizio'  => $esercizio->id, 'pianoConto' => $pianoConto->id,
            ])->with($this->flashSuccess(__('gestionale.success_update_piano_conto')));

        } catch (\Throwable $e) {

            Log::error('Error updating piano conti', ['condominio_id' => $condominio->id, 'piano_conto_id' => $pianoConto->id, 'message' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            return to_route('admin.gestionale.esercizi.piani-conti.index', [
                'condominio' => $condominio->id, 'esercizio'  => $esercizio->id, 'pianoConto' => $pianoConto->id,
            ])->with($this->flashError(__('gestionale.error_update_piano_conto')));
            
        }
    }

    public function destroy(Condominio $condominio, Esercizio $esercizio, PianoConto $pianoConto): RedirectResponse
    {
        $vociIds = Conto::where('piano_conto_id', $pianoConto->id)->pluck('id')->all();

        // Una voce con delle righe di fattura non si elimina, e riportare un piano in bozza non le toglie: la frase dice le righe, prima di quella dei
        // piani, che proporrebbe una bozza dopo la quale il piano dei conti resterebbe lì.
        $vociConRighe = DB::table('righe_fattura')->whereIn('conto_id', $vociIds)->distinct()->count('conto_id');
        if ($vociConRighe > 0) {
            return to_route('admin.gestionale.esercizi.piani-conti.index', [
                'condominio' => $condominio->id, 'esercizio'  => $esercizio->id,
            ])->with($this->flashError(BloccoDellaVoce::rifiutoDelPianoDeiContiPerLeRighe($vociConRighe)));
        }

        // Le voci con dei movimenti a giornale: con il piano dei conti se ne andrebbero le voci, e le righe del giornale resterebbero senza voce.
        $movimenti = BloccoDellaVoce::movimentiAGiornale(array_map('intval', $vociIds));
        if ($movimenti['movimenti'] > 0) {
            return to_route('admin.gestionale.esercizi.piani-conti.index', [
                'condominio' => $condominio->id, 'esercizio'  => $esercizio->id,
            ])->with($this->flashError(BloccoDellaVoce::rifiutoDelPianoDeiContiPerIMovimenti($movimenti['voci'], $movimenti['movimenti'])));
        }

        // Le voci se ne vanno con il piano dei conti, e con loro le righe dei piani rate che le tengono: un piano approvato, emesso o chiuso che ne
        // tiene una lo impedisce, con la regola delle voci (`Conto::pianiCheBloccanoLaVoce`). Un piano in bozza non blocca.
        $tengono = array_merge([], ...array_values(Conto::pianiCheBloccanoLaVoce($vociIds)));
        if ($tengono !== []) {
            return to_route('admin.gestionale.esercizi.piani-conti.index', [
                'condominio' => $condominio->id, 'esercizio'  => $esercizio->id,
            ])->with($this->flashError(BloccoDellaVoce::frase(
                'Eliminazione inibita: il piano dei conti non si elimina finché delle sue voci sono ' . BloccoDellaVoce::nelPiano($tengono),
                $tengono,
                'elimina il piano dei conti',
                'il piano dei conti resta',
            )));
        }

        try {
            $pianoConto->delete();
            return to_route('admin.gestionale.esercizi.piani-conti.index', [
                'condominio' => $condominio->id, 'esercizio'  => $esercizio->id, 'pianoConto' => $pianoConto->id,
            ])->with($this->flashSuccess(__('gestionale.success_delete_piano_conto')));
        } catch (\Throwable $e) {
            Log::error('Error deleting piano conto', ['condominio_id' => $condominio->id, 'esercizio_id' => $esercizio->id, 'piano_conto_id' => $pianoConto->id, 'message' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            return to_route('admin.gestionale.esercizi.piani-conti.index', [
                'condominio' => $condominio->id, 'esercizio'  => $esercizio->id, 'pianoConto' => $pianoConto->id,
            ])->with($this->flashError(__('gestionale.error_delete_piano_conto')));
        }
    }
}
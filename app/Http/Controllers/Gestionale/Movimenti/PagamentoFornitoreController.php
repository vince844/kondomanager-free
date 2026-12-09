<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\Movimenti;

use App\Models\Esercizio;
use App\Helpers\DateHelper;
use App\Helpers\MoneyHelper;
use App\Services\Gestionale\F24\RitenuteGiaVersateDelleFatture;
use Carbon\Carbon;
use App\Traits\OrdinaElenco;

use App\Enums\StatoPagamentoFattura;
use App\Enums\StatoPagamentoFornitore;
use App\Exceptions\Pagamenti\AllocazioniInconsistentiException;
use App\Exceptions\Pagamenti\BonificoParlanteConRitenutaException;
use App\Exceptions\Pagamenti\FatturaNonApprovataException;
use App\Exceptions\Pagamenti\FiscalYearClosedException;
use App\Exceptions\Pagamenti\IbanDiscrepanzaException;
use App\Exceptions\Pagamenti\IdempotencyKeyConflittoException;
use App\Exceptions\Pagamenti\NotaSenzaRitenutaCompensataException;
use App\Exceptions\Pagamenti\NotaStornoNonCompensabileException;
use App\Exceptions\Pagamenti\PagamentoInContantiSenzaMotivoException;
use App\Exceptions\Pagamenti\RitenutaIncoerenteException;
use App\Exceptions\Pagamenti\IllegalCashAmountException;
use App\Exceptions\Pagamenti\InsufficientFundsException;
use App\Exceptions\Pagamenti\OverpaymentException;
use App\Exceptions\Pagamenti\PagamentoModificaVietataException;
use App\Exceptions\Pagamenti\PossibilePagamentoDuplicatoException;
use App\Exceptions\Pagamenti\VoceCommissioneNonAmmessaException;
use App\Http\Controllers\Controller;
use App\Services\Gestionale\VoceDellaCommissione;
use App\Http\Requests\Gestionale\Movimenti\StorePagamentoFornitoreRequest;
use App\Http\Requests\Gestionale\Movimenti\UpdatePagamentoFornitoreRequest;
use App\Http\Resources\Condominio\CondominioResource;
use App\Http\Resources\Gestionale\Movimenti\PagamentoFornitoreResource;
use App\Models\Condominio;
use App\Models\Fornitore;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\FatturaPassiva;
use App\Models\Gestionale\PagamentoFornitore;
use App\Services\Gestionale\PagamentoFornitoreService;
use App\Services\PDF\PdfService;
use App\Traits\HandleFlashMessages;
use App\Traits\HasCondomini;
use App\Traits\HasEsercizio;
use App\Traits\PaginaElenco;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use App\Services\PDF\GruppoCarta;

/**
 * Controller per la registrazione dei pagamenti ai fornitori.
 *
 * Responsabilità:
 *  - Preparare i dati per il form Vue (create)
 *  - Validare e delegare al PagamentoFornitoreService (store)
 *  - Fornire endpoint API per pendenze fornitore e treasury forecast
 *
 * Tutta la logica contabile (partita doppia, netting, storno) vive nel service.
 */
class PagamentoFornitoreController extends Controller
{
    use OrdinaElenco;

    /**
     * Le colonne ordinabili dell'elenco pagamenti a fornitore.
     *
     * ⚠️ Fuori «Importi», che monta lordo, ritenuta e netto in una cella, e fuori «Fornitore»,
     * che a video non è cliccabile: ammetterla sarebbe configurazione morta.
     */
    public static function colonneOrdinabili(): array
    {
        return [
            'data_pagamento' => 'data_pagamento',
            'stato'          => 'stato',
        ];
    }

    use HandleFlashMessages, HasCondomini, HasEsercizio, PaginaElenco;

    public function __construct(private PagamentoFornitoreService $service) {}

    /**
     * Mostra l'elenco dei pagamenti registrati per il condominio selezionato.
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

        $pagamenti = PagamentoFornitore::where('condominio_id', $condominio->id)
            ->with(['fornitore', 'contoCorrente', 'scrittura'])
            ->when($request->search, function ($q, $v) {
                $q->where(function ($sub) use ($v) {
                    $sub->whereHas('fornitore', fn ($qf) => $qf->where('ragione_sociale', 'like', "%{$v}%"))
                        ->orWhereHas('scrittura', fn ($qs) => $qs->where('descrizione', 'like', "%{$v}%"));
                });
            })
            ->when($request->metodo_pagamento, fn ($q, $v) => $q->where('metodo_pagamento', $v))
            ->when($request->has('has_ritenuta'), fn ($q) => $q->where('importo_ritenuta', '>', 0))
            ->when($request->stato, fn ($q, $v) => $q->where('stato', $v))
            ->when($request->data_da, fn ($q, $v) => $q->whereDate('data_pagamento', '>=', $v))
            ->when($request->data_a, fn ($q, $v) => $q->whereDate('data_pagamento', '<=', $v))
            ->orderByDesc('data_pagamento')
            ->orderByDesc('id')
            ->tap(fn ($q) => $this->ordina($q, $ordinamento, self::colonneOrdinabili(), predefinita: 'data_pagamento', versoPredefinito: 'desc'))
            // ⚠️ **`per_page` era cablato a 20**: il selettore delle righe cambiava e l'elenco
            // restava fermo. È la variante più muta dei difetti segnalati sul forum — il
            // valore non si perde per strada, non viene proprio letto.
            ->paginate($ordinamento['per_page'])
            ->withQueryString();

        $listaCondomini = CondominioResource::collection($this->getCondomini())->resolve();
        $esercizio = $this->getEsercizioCorrente($condominio);

        $stats = [
            'totale_pagato_mese' => PagamentoFornitore::where('condominio_id', $condominio->id)
                ->where('stato', 'confermato')
                ->whereNull('pagamento_padre_id')
                ->whereMonth('data_pagamento', DateHelper::adessoUtente()->month)
                ->whereYear('data_pagamento', DateHelper::adessoUtente()->year)
                ->sum('importo_lordo'),
            'totale_stornati' => PagamentoFornitore::where('condominio_id', $condominio->id)
                ->where('stato', 'stornato')
                ->count(),
            'totale_ritenute' => PagamentoFornitore::where('condominio_id', $condominio->id)
                ->where('stato', 'confermato')
                ->whereNull('pagamento_padre_id')
                ->where('importo_ritenuta', '>', 0)
                ->count(),
        ];

        return Inertia::render('gestionale/movimenti/pagamenti/PagamentiList', [
            'sort'      => $ordinamento['sort'] ?? null,
            'direction' => $ordinamento['direction'] ?? null,
            'condominio' => $condominio,
            'condomini' => $listaCondomini,
            'esercizio' => $esercizio,
            'pagamenti' => PagamentoFornitoreResource::collection($pagamenti),
            'stats' => $stats,
            'stati' => collect(StatoPagamentoFornitore::cases())->map(fn ($c) => [
                'value' => $c->value,
                'label' => $c->label(),
            ])->values(),
            'filters' => $request->only(['search', 'metodo_pagamento', 'has_ritenuta', 'stato', 'data_da', 'data_a']),
            // Le commissioni dell'esercizio aperto scritte prima senza voce, a cui la voce si può dare: un collegamento all'elenco dove assegnarla.
            // Le altre (uno storno di un anno chiuso, una commissione stornata nello stesso anno che insieme fa zero) non accendono il riquadro.
            'commissioni_senza_voce' => $this->commissioniDaAssegnare($condominio, $esercizio),
        ]);
    }

    /** Le commissioni senza voce dell'esercizio aperto a cui la voce si può dare, o nulla se non ce ne sono. */
    private function commissioniDaAssegnare(Condominio $condominio, $esercizio): ?array
    {
        if (! $esercizio) {
            return null;
        }
        $assegnabili = app(\App\Services\Gestionale\CommissioniSenzaVoce::class)->perEsercizio($condominio, $esercizio)['assegnabili'];

        return $assegnabili['numero'] > 0 ? ['esercizio_id' => $esercizio->id] + $assegnabili : null;
    }

    /**
     * Mostra il form per la registrazione di un nuovo pagamento fornitore.
     *
     * Prepara: fornitori, banche con saldo, esercizio, gestioni.
     * Layout: 2 colonne (Panel + Ledger) stile FatturaRegisterNew.
     */
    public function create(Condominio $condominio): Response
    {
        $listaCondomini = CondominioResource::collection($this->getCondomini())->resolve();
        $esercizio = $this->getEsercizioCorrente($condominio);

        // Banche e casse con saldo calcolato dal giornale
        $banche = Cassa::where('condominio_id', $condominio->id)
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
                    'tipo' => $cassa->tipo,
                    'iban' => $cassa->contoCorrente?->iban ?? null,
                    'saldo_attuale' => $saldoAttuale,
                ];
            });

        // Gestioni attive dell'esercizio corrente
        $gestioni = $esercizio
            ? $condominio->gestioni()
                ->where('gestioni.attiva', true)
                ->with('esercizi:id')
                ->get()
                ->map(fn ($g) => [
                    'id' => $g->id,
                    'nome' => $g->nome,
                    'tipo' => $g->tipo,
                    'esercizio_ids' => $g->esercizi->pluck('id')->toArray(),
                ])
            : collect();

        $preselectedFatturaId = request('fattura_id') ? (int) request('fattura_id') : null;
        $preselectedFornitoreId = request('fornitore_id') ? (int) request('fornitore_id') : null;

        // La fattura si legge nel condominio della pagina: con il numero di una fattura di un altro condominio la pagina non sceglie niente.
        if ($preselectedFatturaId) {
            $fattura = FatturaPassiva::where('condominio_id', $condominio->id)->find($preselectedFatturaId);
            if (! $fattura) {
                $preselectedFatturaId = null;
            } elseif (! $preselectedFornitoreId) {
                $preselectedFornitoreId = $fattura->fornitore_id;
            }
        }

        return Inertia::render('gestionale/movimenti/pagamenti/PagamentoNew', [
            'condominio' => $condominio,
            'condomini' => $listaCondomini,
            'esercizio' => $esercizio,
            'esercizi' => $condominio->esercizi()->whereIn('stato', Esercizio::SCRIVIBILI)->get(),
            'fornitori' => Fornitore::all(),
            'banche' => $banche,
            'gestioni' => $gestioni,
            'preselected_fornitore_id' => $preselectedFornitoreId,
            'preselected_fattura_id' => $preselectedFatturaId,
            // La voce della commissione: le voci di spesa con la loro gestione, e per ogni gestione quella dell'ultima commissione.
            'voci_commissione' => app(VoceDellaCommissione::class)->elenco($condominio->id),
            'voce_commissione_proposta' => app(VoceDellaCommissione::class)->proposte($condominio->id),
        ]);
    }

    /**
     * Registra un pagamento fornitore.
     *
     * Delega interamente al PagamentoFornitoreService.
     * Gestisce le eccezioni speciali (IBAN, duplicati) con codici flash
     * che il frontend intercetta per mostrare modali di conferma.
     */
    public function store(StorePagamentoFornitoreRequest $request, Condominio $condominio): RedirectResponse
    {
        try {
            $data = $request->validated();
            $data['condominio_id'] = $condominio->id;

            $pagamento = $this->service->registraPagamento($data);

            return back()->with($this->flashSuccess(trim('Pagamento registrato con successo. '.self::fraseRitenutaGiaVersata($condominio, $pagamento))));

            // ── BLOCCHI BYPASSABILI CON CONFERMA ESPLICITA (modali con override) ──────────

        } catch (IbanDiscrepanzaException $e) {
            // Sentinella Anti-Frode: IBAN differisce dall'anagrafica.
            // Bypassabile con iban_confermato_manualmente=true dopo conferma esplicita.
            return back()->withErrors([
                'iban_discrepanza' => $e->getMessage(),
            ]);

        } catch (PossibilePagamentoDuplicatoException $e) {
            // Warning duplicato: stesso importo+fattura nelle ultime 24h.
            // Bypassabile con conferma_duplicato_verificato=true.
            return back()->withErrors([
                'possibile_duplicato' => $e->getMessage(),
            ]);

        } catch (InsufficientFundsException $e) {
            // Saldo conto insufficiente. Bypassabile con allow_overdraft=true
            // + nota_override obbligatoria (art. 1129 c.c. — responsabilità admin).
            // I dati strutturati viaggiano come JSON nella stessa chiave errors
            // perché Inertia garantisce errors al frontend; ->with() va in sessione
            // e il middleware condivide solo 'flash.message', non chiavi custom.
            return back()->withErrors([
                'insufficient_funds' => $e->getMessage(),
                'insufficient_funds_data' => json_encode([
                    'saldo_cents' => $e->saldoCents,
                    'necessario_cents' => $e->necessarioCents,
                    'scopertura_cents' => $e->scoperturaCents,
                ]),
            ]);

        } catch (OverpaymentException $e) {
            // Importo allocato supera il residuo fattura.
            // Bypassabile con allow_overpayment=true + nota_override obbligatoria.
            // Stessa strategia: dati strutturati come JSON in errors.
            return back()->withErrors([
                'overpayment' => $e->getMessage(),
                'overpayment_data' => json_encode([
                    'allocato_cents' => $e->allocatoCents,
                    'residuo_cents' => $e->residuoCents,
                    'num_fattura' => $e->numFattura,
                ]),
            ]);

        } catch (PagamentoInContantiSenzaMotivoException $e) {
            // Il pagamento di una fattura in contanti, sotto il limite: la pagina apre la finestra del motivo con le cifre che il server manda.
            return back()->withErrors([
                'contanti_motivo' => $e->getMessage(),
                'contanti_motivo_data' => json_encode($e->dati()),
            ]);

        } catch (NotaSenzaRitenutaCompensataException $e) {
            // La nota senza la ritenuta compensata con una fattura con la ritenuta: la finestra mostra le cifre così com'è e con la nota corretta.
            return back()->withErrors([
                'nota_senza_ritenuta' => $e->getMessage(),
                'nota_senza_ritenuta_data' => json_encode($e->dati),
            ]);

            // ── BLOCCHI NON BYPASSABILI (modali informative, no override) ─────────────

        } catch (FiscalYearClosedException $e) {
            // Esercizio chiuso: nessuna scrittura possibile.
            // Non bypassabile — l'admin deve selezionare un esercizio aperto.
            return back()->withErrors(['fiscal_year_closed' => $e->getMessage()]);

        } catch (IllegalCashAmountException $e) {
            // Pagamento contanti ≥ 5.000€ — violazione D.Lgs. 231/2007 antiriciclaggio.
            // Non bypassabile per proteggere l'admin da sanzioni penali/amministrative.
            return back()->withErrors(['illegal_cash' => $e->getMessage()]);

        } catch (FatturaNonApprovataException $e) {
            // Fattura non approvata: art. 1135 c.c. richiede delibera assembleare.
            // Non bypassabile — l'admin deve prima ottenere l'approvazione.
            return back()->withErrors(['fattura_non_approvata' => $e->getMessage()]);

        } catch (AllocazioniInconsistentiException $e) {
            // Errore dati: fatture di fornitori/condomini diversi nello stesso pagamento.
            // Non bypassabile — errore operativo da correggere.
            return back()->withErrors(['allocazioni_inconsistenti' => $e->getMessage()]);

        } catch (RitenutaIncoerenteException $e) {
            // L'importo della ritenuta non corrisponde alle fatture allocate. Non è
            // bypassabile: la ritenuta discende dalle fatture pagate, e il valore giusto
            // il servizio lo conosce già.
            return back()->withErrors(['ritenuta_incoerente' => $e->getMessage()]);

        } catch (BonificoParlanteConRitenutaException $e) {
            // Coda 754 (2): il bonifico parlante di una fattura con la ritenuta. Non è bypassabile: la ritenuta si toglie prima dalla
            // fattura, e la frase dice come. Sul campo della spunta, e nella finestra dei rifiuti della pagina.
            return back()->withErrors(['bonifico_parlante' => $e->getMessage()]);

        } catch (IdempotencyKeyConflittoException $e) {
            // La chiave di idempotenza è già in uso, ma non da un replay di questo
            // pagamento: nessuna scrittura è avvenuta e si risolve rigenerandola.
            // Ha un catch suo perché è un conflitto di dominio, non un guasto: nel
            // catch generico finirebbe a Log::error con lo stack trace, cioè come
            // rumore in mezzo agli errori veri.
            return back()->withErrors(['idempotency_key_conflitto' => $e->getMessage()]);

        } catch (VoceCommissioneNonAmmessaException $e) {
            // La voce della commissione manca o non è della gestione del pagamento: il rifiuto sta sul campo della voce.
            return back()->withErrors(['voce_commissione_id' => $e->getMessage()]);

        } catch (NotaStornoNonCompensabileException $e) {
            // Coda 124: un'allocazione punta a una nota nata da uno storno. Non dovrebbe
            // arrivare qui — la schermata non le offre più — ma se ci arriva è una regola di
            // dominio rispettata, non un guasto. Stesso motivo del catch sopra: nel catch
            // generico finirebbe a Log::error con lo stack trace, come rumore fra gli errori
            // veri. Trovato dalla revisione avversariale del 05/09/2026.
            return back()->withErrors(['nota_storno_non_compensabile' => $e->getMessage()]);

        } catch (\App\Exceptions\Gestionale\RifiutoDellEsercizioDellaData $e) {
            // Il rifiuto della data (1095, 1121 (e)) torna alla pagina sotto il suo codice (1125), prima del catch generico che lo farebbe una frase
            // sotto «error» senza il codice (scettico della tappa 2, M2).
            throw $e->perLaPagina();

        } catch (\Exception $e) {
            // Errore tecnico non previsto. La transazione atomica garantisce
            // che nessun dato parziale sia stato scritto nel DB.
            Log::error('Errore registrazione pagamento fornitore: '.$e->getMessage());
            Log::error('Traccia: '.$e->getTraceAsString());

            return back()->withErrors(['error' => \App\Support\Errori\MessaggioPerLaPagina::di($e, 'PagamentoFornitoreController@store')]);
        }
    }

    /**
     * La frase del pagamento rifatto di una fattura la cui ritenuta è già stata versata con un pagamento poi stornato, o una stringa vuota: la
     * ritenuta di una fattura si versa una volta, e quella parte non entra in una delega nuova ({@see RitenuteGiaVersateDelleFatture}).
     */
    private static function fraseRitenutaGiaVersata(Condominio $condominio, PagamentoFornitore $pagamento): string
    {
        $dettaglio = app(RitenuteGiaVersateDelleFatture::class)->leggi((int) $condominio->id)['dettaglio'][$pagamento->id] ?? [];

        return implode(' ', array_map(fn (array $d) => sprintf(
            'La ritenuta di %s %s è già stata versata con la delega del %s: non entra in una delega nuova.',
            MoneyHelper::format((int) $d['importo']),
            count($dettaglio) === 1 ? 'di questa fattura' : 'della fattura n. '.($d['numero'] ?? '—'),
            $d['data_versamento'] === null ? '—' : Carbon::parse($d['data_versamento'])->format('d/m/Y'),
        ), $dettaglio));
    }

    /**
     * API: Restituisce le fatture pendenti di un fornitore.
     *
     * Filtra per: fornitore_id, stato_pagamento IN [aperta, parziale], approvata.
     * Include note di credito aperte per il pannello auto-netting.
     * Calcola il residuo per ogni fattura (via accessor).
     */
    public function pendenze(Request $request, Condominio $condominio): JsonResponse
    {
        $request->validate([
            'fornitore_id' => 'required|integer|exists:fornitori,id',
        ]);

        $fornitoreId = (int) $request->input('fornitore_id');

        // ⚠️ **Coda 133 — le note da storno GIÀ a database.** La correzione della Coda 124 marca le
        // note nuove con `dati_extra.nota_storno`; quelle generate prima non ce l'hanno e restavano
        // selezionabili, quindi compensabili con un documento che il fornitore non ha mai emesso.
        // Il legame per riconoscerle esiste da sempre e sta sull'ALTRO documento: la fattura
        // stornata porta `dati_extra.stornata_da_id` con l'id della nota. Si raccolgono in un colpo
        // solo — una query, non una per nota — e si escludono per id. Nessuna migrazione.
        $idNoteDaStorno = PagamentoFornitoreService::idNoteNateDaStorno($condominio->id);
        $nomeFornitore = Fornitore::find($fornitoreId)?->ragione_sociale ?? 'questo fornitore';

        // Fatture aperte/parziali del fornitore
        // Fatture aperte/parziali del fornitore (incluse non approvate per mostrarle disabilitate)
        $pendenze = FatturaPassiva::where('condominio_id', $condominio->id)
            ->where('fornitore_id', $fornitoreId)
            ->whereIn('stato_pagamento', [
                StatoPagamentoFattura::APERTA->value,
                StatoPagamentoFattura::PARZIALE->value,
            ])
            // ⚠️ **Coda 124.** Non basta escludere la nota da storno da $noteCredito qui sotto:
            // questa query pesca comunque TUTTI i documenti aperti del fornitore, nota da storno
            // compresa, e il merge più in basso rigetta solo le note che sono ANCHE in
            // $noteCredito — chiudere una porta senza chiudere questa lascerebbe la nota
            // ugualmente selezionabile, solo passando per l'altra lista. La nota generata da uno
            // storno non è un documento che il fornitore conosca: non ha senso pagarla né
            // compensarla, va tolta da qui.
            ->whereNull('dati_extra->nota_storno')
            ->whereNotIn('id', $idNoteDaStorno)   // Coda 133: anche le storiche, vedi sopra
            ->with('righe')
            ->orderBy('data_scadenza')
            ->get()
            ->map(function (FatturaPassiva $f) use ($nomeFornitore) {
                $lordo = $f->importo_imponibile + $f->importo_iva;
                $residuoCents = $f->residuo;

                // Gestione derivata dalla prima scrittura di competenza
                $gestioneId = $f->scritture()->first()?->gestione_id;

                return [
                    'id' => $f->id,
                    'tipo_documento' => $f->tipo_documento,
                    'numero_documento' => $f->numero_documento ?? "FT#{$f->id}",
                    'data_documento' => $f->data_documento?->format('d/m/Y'),
                    'data_scadenza' => $f->data_scadenza?->format('Y-m-d'),
                    'data_scadenza_fmt' => $f->data_scadenza?->format('d/m/Y'),
                    'importo_lordo' => $lordo,
                    'netto_a_pagare' => $f->netto_a_pagare,
                    'residuo' => $residuoCents,
                    'stato_pagamento' => $f->stato_pagamento->value,
                    'stato_approvazione' => $f->stato_approvazione,
                    'is_scaduta' => $f->data_scadenza && $f->data_scadenza->isPast(),
                    'is_nota_credito' => $f->tipo_documento === 'nota_credito',
                    'gestione_id' => $gestioneId,
                    'descrizione_righe' => $f->righe->pluck('descrizione')->filter()->implode(', '),
                    // 1.12.0-beta.13 (R12, decisione 561): per la riga in sforo, «Paga per l'urgenza» e «Ratifica» dicono di quanto supera il preventivo.
                    'totale_documento' => (int) $f->totale_documento,
                    'data_documento_iso' => $f->data_documento?->format('Y-m-d'),
                    // Coda 754 (2): la ritenuta della fattura, per l'avviso del bonifico parlante (la fattura con la ritenuta non si paga con
                    // il bonifico parlante: la ritenuta si toglie prima dalla fattura, o dalla pregressa con lo storno).
                    'importo_ritenuta' => (int) $f->importo_ritenuta,
                    'is_pregresso' => (bool) $f->is_pregresso,
                    'bonifico_parlante_frase' => self::fraseDelBonificoParlante($f, $nomeFornitore),
                    ...($f->stato_approvazione === 'sforo_motivato' ? \App\Http\Controllers\Assemblee\RatificaPerLePagine::perLaRiga($f, []) : []),
                ];
            });

        // Note di credito compensabili (per Smart Router netting)
        $noteCredito = $this->service->trovaNoteCreditoCompensabili($fornitoreId, $condominio->id)
            ->map(function (FatturaPassiva $nc) {
                return [
                    'id' => $nc->id,
                    'tipo_documento' => 'nota_credito',
                    'numero_documento' => $nc->numero_documento ?? "NC#{$nc->id}",
                    'data_documento' => $nc->data_documento?->format('d/m/Y'),
                    'netto_a_pagare' => abs($nc->netto_a_pagare),
                    // ⚠️ `max(0, …)` e non `abs(…)`, dalla beta.67. Il residuo di una nota ora dice
                    // **quanto credito resta**, e un valore negativo significa una cosa sola: ne è
                    // stato consumato più del dovuto. Con `abs()` quell'anomalia tornava a video
                    // come credito disponibile — cioè il difetto si ripresentava proprio nel punto
                    // in cui l'amministratore lo avrebbe visto e speso.
                    'residuo' => max(0, $nc->residuo),
                    'is_nota_credito' => true,
                    'gestione_id' => $nc->scritture()->first()?->gestione_id,
                    // Necessario per il controllo di selezione nel frontend:
                    // togglePendenza() controlla p.stato_approvazione === 'approvata'
                    // Se mancante (undefined) il click viene sempre bloccato.
                    'stato_approvazione' => $nc->stato_approvazione,
                    'is_scaduta' => false, // Le NC non hanno scadenza di pagamento
                    'stato_pagamento' => $nc->stato_pagamento->value,
                ];
            });

        // Merge: le NC aperte possono essere già incluse nelle pendenze
        $ncIds = $noteCredito->pluck('id');
        $risultato = $pendenze->reject(fn ($p) => $p['is_nota_credito'] && $ncIds->contains($p['id']))
            ->merge($noteCredito)
            ->values();

        return response()->json([
            'pendenze' => $risultato,
            'has_netting' => $noteCredito->isNotEmpty() && $pendenze->where('is_nota_credito', false)->isNotEmpty(),
            'totale_nc' => $noteCredito->sum('residuo'),
            'totale_ft' => $pendenze->where('is_nota_credito', false)->sum('residuo'),
        ]);
    }

    /**
     * Mostra il dettaglio di un singolo pagamento fornitore.
     *
     * Carica il pagamento con tutte le relazioni (scrittura, fatture allocate,
     * fornitore, conto) e lo passa alla pagina Inertia.
     *
     * Guard: il pagamento deve appartenere al condominio della route.
     */
    public function show(Condominio $condominio, PagamentoFornitore $pagamento): Response
    {
        abort_if($pagamento->condominio_id !== $condominio->id, 403, 'Il pagamento non appartiene a questo condominio.');

        $pagamento->load([
            'fornitore',
            'contoCorrente',
            'scrittura.righe.contoContabile',
            'scrittura.fatture',
        ]);

        $listaCondomini = CondominioResource::collection($this->getCondomini())->resolve();
        $esercizio = $this->getEsercizioCorrente($condominio);

        $scritturaFatture = $pagamento->scrittura?->fatture?->map(fn ($f) => [
            'id' => $f->id,
            'numero_documento' => $f->numero_documento,
            'data_documento' => $f->data_documento?->format('d/m/Y'),
            'tipo_documento' => $f->tipo_documento,
            'importo_allocato' => $f->pivot->importo_allocato,
            'tipo_allocazione' => $f->pivot->tipo?->value ?? $f->pivot->tipo,
        ]) ?? collect();

        return Inertia::render('gestionale/movimenti/pagamenti/PagamentoShow', [
            'condominio' => $condominio,
            'condomini' => $listaCondomini,
            'esercizio' => $esercizio,
            'pagamento' => (new PagamentoFornitoreResource($pagamento))->resolve(),
            'scrittura' => $pagamento->scrittura ? [
                'id' => $pagamento->scrittura->id,
                'numero_protocollo' => $pagamento->scrittura->numero_protocollo,
                'causale' => $pagamento->scrittura->causale,
                'tipo_movimento' => $pagamento->scrittura->tipo_movimento?->value,
                'data_registrazione' => $pagamento->scrittura->data_registrazione?->format('d/m/Y'),
                'righe' => $pagamento->scrittura->righe->map(fn ($r) => [
                    'id' => $r->id,
                    'tipo_riga' => $r->tipo_riga,
                    'importo' => $r->importo,
                    'note' => $r->note,
                    'conto' => $r->contoContabile ? [
                        'id' => $r->contoContabile->id,
                        'codice' => $r->contoContabile->codice,
                        'nome' => $r->contoContabile->nome,
                    ] : null,
                ]),
                'fatture' => $scritturaFatture,
            ] : null,
        ]);
    }

    /**
     * Mostra il form per la modifica di un pagamento fornitore confermato.
     *
     * Prepara i dati necessari per il form semplificato (banche e gestione).
     * Le guardie di modificabilità (esercizio chiuso, ecc.) restano demandate
     * al service e vengono intercettate in update(); lo storno viene invece
     * bloccato già qui, perché altrimenti l'utente atterrerebbe su un form
     * apparentemente funzionante il cui salvataggio fallisce sempre in silenzio.
     */
    public function edit(Condominio $condominio, PagamentoFornitore $pagamento): Response|RedirectResponse
    {
        abort_if($pagamento->condominio_id !== $condominio->id, 403, 'Accesso non autorizzato.');

        if ($pagamento->pagamento_padre_id !== null || $pagamento->stato === StatoPagamentoFornitore::STORNATO) {
            return redirect()
                ->route('admin.gestionale.pagamenti-fornitori.show', ['condominio' => $condominio->id, 'pagamento' => $pagamento->id])
                ->with($this->flashError('Questo pagamento è stato stornato: non è modificabile.'));
        }

        $pagamento->load(['fornitore', 'contoCorrente', 'scrittura.fatture']);

        $listaCondomini = CondominioResource::collection($this->getCondomini())->resolve();
        $esercizio = $this->getEsercizioCorrente($condominio);

        // Banche e casse con saldo calcolato dal giornale
        $banche = Cassa::where('condominio_id', $condominio->id)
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
                    'tipo' => $cassa->tipo,
                    'iban' => $cassa->contoCorrente?->iban ?? null,
                    'saldo_attuale' => $saldoAttuale,
                ];
            });

        // La voce della commissione di questo pagamento: nulla per uno scritto prima senza voce, che la modifica chiede (e lo dice) se la commissione cambia.
        $voceCommissione = $pagamento->scrittura ? app(VoceDellaCommissione::class)->voceDellaScrittura((int) $pagamento->scrittura->id) : null;

        return Inertia::render('gestionale/movimenti/pagamenti/PagamentoEdit', [
            'condominio' => $condominio,
            'condomini' => $listaCondomini,
            'esercizio' => $esercizio,
            'pagamento' => new PagamentoFornitoreResource($pagamento),
            // Coda 754 (2): le fatture di questo pagamento registrate con la ritenuta. Con una di loro la spunta del bonifico parlante si
            // ferma: la pagina lo dice prima dell'invio, con il collegamento alla modifica della fattura.
            'fatture_con_ritenuta' => $this->fattureConRitenuta($pagamento),
            'banche' => $banche,
            'fornitori' => Fornitore::all(),
            'voci_commissione' => app(VoceDellaCommissione::class)->elenco($condominio->id),
            // L'esercizio della scrittura del pagamento: la pagina avvisa mentre si scrive se la data nuova ne esce, che il salvataggio rifiuta (1114;
            // la (f) della prova insieme della 1.13.0-beta.2).
            'esercizio_del_pagamento' => ($e = $pagamento->scrittura?->esercizio) === null ? null : [
                'nome' => $e->nome,
                'data_inizio' => $e->data_inizio?->toDateString(),
                'data_fine' => $e->data_fine?->toDateString(),
            ],
            'commissione' => [
                'voce_id' => $voceCommissione,
                'gestione_id' => $pagamento->scrittura?->gestione_id === null ? null : (int) $pagamento->scrittura->gestione_id,
                // L'esercizio del pagamento: la pagina offre anche le voci delle gestioni ordinarie di quell'esercizio (Coda 553).
                'esercizio_id' => $pagamento->scrittura?->esercizio_id === null ? null : (int) $pagamento->scrittura->esercizio_id,
                'senza_voce' => (int) $pagamento->importo_commissione > 0 && $voceCommissione === null,
                // Scritto prima senza voce, sulle «Spese bancarie» di sistema: la modifica lo può lasciare così finché la commissione non cambia.
                'puo_restare_senza_voce' => app(VoceDellaCommissione::class)->puoRestareSenzaVoce($pagamento, (int) $pagamento->importo_commissione),
                // Un pagamento di un esercizio chiuso non si modifica (si storna): la pagina non chiede la voce e non lo dice.
                'esercizio_chiuso' => $pagamento->scrittura?->esercizio?->chiusoAllaScrittura() === true,
            ],
        ]);
    }

    /**
     * Aggiorna un pagamento fornitore confermato.
     *
     * Delega l'aggiornamento e la validazione di integrità (overpayment) al PagamentoFornitoreService.
     */
    public function update(UpdatePagamentoFornitoreRequest $request, Condominio $condominio, PagamentoFornitore $pagamento): RedirectResponse
    {
        abort_if($pagamento->condominio_id !== $condominio->id, 403, 'Accesso non autorizzato.');

        try {
            $this->service->aggiornaPagamento(
                $pagamento,
                $request->validated()
            );

            return redirect()
                ->route('admin.gestionale.pagamenti-fornitori.index', ['condominio' => $condominio->id])
                ->with($this->flashSuccess('Pagamento aggiornato con successo.'));

        } catch (PagamentoModificaVietataException $e) {
            // withErrors (non flash): un redirect "back" senza errors è trattato da Inertia
            // come successo a tutti gli effetti, mostrando la modale di conferma anche se
            // il salvataggio è stato bloccato. Vedi errors.modifica_vietata nel frontend.
            return back()->withErrors(['modifica_vietata' => $e->getMessage()]);

        } catch (IbanDiscrepanzaException $e) {
            return back()->withErrors(['iban_discrepanza' => $e->getMessage()]);

        } catch (PossibilePagamentoDuplicatoException $e) {
            return back()->withErrors(['possibile_duplicato' => $e->getMessage()]);

        } catch (InsufficientFundsException $e) {
            return back()->withErrors([
                'insufficient_funds' => $e->getMessage(),
                'insufficient_funds_data' => json_encode([
                    'saldo_cents' => $e->saldoCents,
                    'necessario_cents' => $e->necessarioCents,
                    'scopertura_cents' => $e->scoperturaCents,
                ]),
            ]);

        } catch (OverpaymentException $e) {
            return back()->withErrors([
                'overpayment' => $e->getMessage(),
                'overpayment_data' => json_encode([
                    'allocato_cents' => $e->allocatoCents,
                    'residuo_cents' => $e->residuoCents,
                    'num_fattura' => $e->numFattura,
                ]),
            ]);

        } catch (PagamentoInContantiSenzaMotivoException $e) {
            return back()->withErrors([
                'contanti_motivo' => $e->getMessage(),
                'contanti_motivo_data' => json_encode($e->dati()),
            ]);

        } catch (FiscalYearClosedException $e) {
            return back()->withErrors(['fiscal_year_closed' => $e->getMessage()]);

        } catch (IllegalCashAmountException $e) {
            return back()->withErrors(['illegal_cash' => $e->getMessage()]);

        } catch (FatturaNonApprovataException $e) {
            return back()->withErrors(['fattura_non_approvata' => $e->getMessage()]);

        } catch (AllocazioniInconsistentiException $e) {
            return back()->withErrors(['allocazioni_inconsistenti' => $e->getMessage()]);

        } catch (RitenutaIncoerenteException $e) {
            // In modifica le allocazioni sono immutabili, quindi la ritenuta non può
            // cambiare: un valore diverso da quello registrato è sempre un errore.
            return back()->withErrors(['ritenuta_incoerente' => $e->getMessage()]);

        } catch (BonificoParlanteConRitenutaException $e) {
            // Coda 754 (2): la spunta del bonifico parlante messa sul pagamento di una fattura con la ritenuta, come in registrazione.
            return back()->withErrors(['bonifico_parlante' => $e->getMessage()]);

        } catch (VoceCommissioneNonAmmessaException $e) {
            return back()->withErrors(['voce_commissione_id' => $e->getMessage()]);

        } catch (\App\Exceptions\Gestionale\RifiutoDellEsercizioDellaData $e) {
            // Il rifiuto della data (1095, 1121 (e)) torna alla pagina sotto il suo codice (1125), prima del catch generico che lo farebbe una frase
            // sotto «error» senza il codice (scettico della tappa 2, M2).
            throw $e->perLaPagina();

        } catch (\Exception $e) {
            Log::error("Errore modifica pagamento ID {$pagamento->id}: ".$e->getMessage());
            Log::error('Traccia: '.$e->getTraceAsString());

            return back()->withErrors(['error' => \App\Support\Errori\MessaggioPerLaPagina::di($e, 'PagamentoFornitoreController@update')]);
        }
    }

    /**
     * Le fatture di un pagamento pagate dal conto e registrate con la ritenuta (Coda 754 (2)): il numero, la ritenuta, se è pregressa.
     *
     * @return list<array{id: int, numero_documento: string, importo_ritenuta: int, importo_pieno: int, is_pregresso: bool, frase: string}>
     */
    private function fattureConRitenuta(PagamentoFornitore $pagamento): array
    {
        $nomeFornitore = $pagamento->fornitore?->ragione_sociale ?? 'questo fornitore';

        return ($pagamento->scrittura?->fatture ?? collect())
            ->filter(fn (FatturaPassiva $f) => ($f->pivot->tipo instanceof \BackedEnum ? $f->pivot->tipo->value : (string) $f->pivot->tipo) === 'pagamento'
                && (int) $f->importo_ritenuta > 0 && (int) $f->netto_a_pagare > 0)
            ->unique('id')
            ->map(fn (FatturaPassiva $f) => [
                'id' => (int) $f->id,
                'numero_documento' => $f->numero_documento ?: "#{$f->id}",
                'importo_ritenuta' => (int) $f->importo_ritenuta,
                'importo_pieno' => (int) $f->netto_a_pagare + (int) $f->importo_ritenuta,
                'is_pregresso' => (bool) $f->is_pregresso,
                'frase' => (string) self::fraseDelBonificoParlante($f, $nomeFornitore),
            ])
            ->values()
            ->all();
    }

    /**
     * La frase del rifiuto del bonifico parlante per una fattura con la ritenuta, la stessa che il servizio manda all'invio
     * (`BonificoParlanteConRitenutaException::perLeFatture()`): la pagina la dice prima. Nulla per una fattura senza la ritenuta.
     */
    private static function fraseDelBonificoParlante(FatturaPassiva $fattura, string $nomeFornitore): ?string
    {
        if ((int) $fattura->importo_ritenuta <= 0 || (int) $fattura->netto_a_pagare <= 0) {
            return null;
        }

        return BonificoParlanteConRitenutaException::perLeFatture(collect([$fattura]), $nomeFornitore)->getMessage();
    }

    /**
     * Generates and downloads the Supplier Payment Slip in PDF format.
     *
     * @return StreamedResponse
     */
    public function distinta(Condominio $condominio, PagamentoFornitore $pagamento, PdfService $pdfService)
    {
        abort_if($pagamento->condominio_id !== $condominio->id, 403, 'Unauthorized action.');

        $pagamento->load(['fornitore', 'contoCorrente', 'scrittura.fatture']);

        $data = [
            'condominio' => $condominio,
            'pagamento' => $pagamento,
            'fornitore' => $pagamento->fornitore,
            'scrittura' => $pagamento->scrittura,
            'fatture' => $pagamento->scrittura->fatture ?? collect(),
        ];

        $mpdf = $pdfService->generate('pdf.gestionale.distinta', $data + ['gruppo_carta' => GruppoCarta::REGISTRI_E_ELENCHI]);

        // Il protocollo porta già il prefisso («PAG-2026-00001»): il nome usciva «Distinta_PAG-PAG-…».
        // Forma della casa (beta.28): «distinta-pagamento-<protocollo>-<data>.pdf», solo ASCII.
        $filename = PdfService::nomeFile(
            'distinta-pagamento',
            (string) ($pagamento->scrittura->numero_protocollo ?? $pagamento->id),
            $pagamento->data_pagamento?->format('Ymd') ?? date('Ymd')
        );

        return response()->streamDownload(function () use ($mpdf) {
            echo $mpdf->Output('', 'S');
        }, $filename, ['Content-Type' => 'application/pdf']);
    }
}

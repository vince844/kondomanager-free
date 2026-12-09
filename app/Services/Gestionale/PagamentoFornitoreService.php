<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Enums\NaturaStorno;
use App\Services\Gestionale\Esercizi\EsercizioDellaData;
use App\Enums\MetodoPagamento;
use App\Enums\StatoPagamentoFattura;
use App\Enums\StatoPagamentoFornitore;
use App\Enums\TipoAllocazioneFattura;
use App\Enums\TipoDetrazione;
use App\Enums\TipoMovimentoContabile;
use App\Events\Gestionale\PagamentoAggiornato;
use App\Events\Gestionale\PagamentoRegistrato;
use App\Events\Gestionale\PagamentoStornato;
use App\Exceptions\Pagamenti\AllocazioniInconsistentiException;
use App\Exceptions\Pagamenti\BonificoParlanteConRitenutaException;
use App\Exceptions\Pagamenti\FatturaNonApprovataException;
use App\Exceptions\Pagamenti\FiscalYearClosedException;
use App\Exceptions\Pagamenti\IbanDiscrepanzaException;
use App\Exceptions\Pagamenti\IdempotencyKeyConflittoException;
use App\Exceptions\Pagamenti\IllegalCashAmountException;
use App\Exceptions\Pagamenti\InsufficientFundsException;
use App\Exceptions\Pagamenti\NessunEsercizioApertoException;
use App\Exceptions\Pagamenti\NotaSenzaRitenutaCompensataException;
use App\Exceptions\Pagamenti\NotaStornoNonCompensabileException;
use App\Exceptions\Pagamenti\OverpaymentException;
use App\Exceptions\Pagamenti\PagamentoGiaStornatoException;
use App\Exceptions\Pagamenti\PagamentoInContantiSenzaMotivoException;
use App\Exceptions\Pagamenti\PagamentoModificaVietataException;
use App\Exceptions\Pagamenti\PossibilePagamentoDuplicatoException;
use App\Exceptions\Pagamenti\RitenutaIncoerenteException;
use App\Exceptions\Pagamenti\RitenutaInDelegaConfermataException;
use App\Models\Esercizio;
use App\Models\Fornitore;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\DelegaF24;
use App\Models\Gestionale\FatturaPassiva;
use App\Models\Gestionale\FatturaScrittura;
use App\Models\Gestionale\PagamentoFornitore;
use App\Models\Gestionale\ScritturaContabile;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Servizio per la gestione dei pagamenti ai fornitori (v1.9.1).
 *
 * Responsabilità:
 *  - Registrare pagamenti singoli, cumulativi e con netting NC
 *  - Stornare pagamenti (con supporto storno cross-esercizio Variante B1)
 *  - Ricalcolare lo stato_pagamento delle fatture dalla pivot (detection sistemica)
 *  - Generare causali bonifico standard e parlante (detrazioni fiscali)
 *  - Verificare capienza conto e trovare NC compensabili
 *
 * Principi architetturali rispettati:
 *  - Ledger-centric: il giornale è immutabile, storni = scritture inverse
 *  - Lock pessimistico con orderBy('id') per prevenire deadlock
 *  - Idempotency key con wrapper try/catch per race condition production-grade
 *  - BigInteger cents ovunque, nessun float
 *  - cassa_id popolato su tutte le righe di liquidità (coerenza con incassi)
 *  - DoubleEntryValidator::validateOrFail() dopo ogni inserimento righe
 *  - ricalcolaStatoFattura() è detection, non validation: non lancia mai eccezioni
 *
 * Cosa NON fa questo service (rimandato):
 *  - Acconti a fornitori, anticipi dell'amministratore, assegni con doppia data, abbuoni
 *    passivi, RID/SDD → v1.16, insieme alla riconciliazione bancaria che li regge
 *  - Riconciliazione bancaria → v1.16
 *  - Scoring completo duplicati (CRO/TRN + 7gg) → v1.16
 *
 * Cosa questo service FA, e questo blocco ha dichiarato per mesi che non facesse:
 *  - **Netting NC > Fattura, cioè la compensazione pura senza movimento di cassa.** Un pagamento
 *    di sole righe `compensazione` viene accettato, la fattura si chiude a «pagata» con importo
 *    lordo 0 e la scrittura quadra; la riga AVERE della liquidità non viene creata affatto, perché
 *    è dentro `if ($totali['uscitaCassa'] > 0)` — è una conseguenza dell'uscita a zero, non la
 *    ragione per cui i conti tornano.
 *    ⚠️ **Nessun test copre oggi questo caso.** `PagamentoFornitoreControllerTest` ha un test di
 *    netting, ma è quello **misto**: porta un bonifico e una riga di liquidità, quindi non dimostra
 *    la compensazione a zero cassa. La prova è stata fatta a mano con una sonda temporanea in Fase
 *    1-bis (17/08/2026) e non è rimasta: chi tocca quella guardia non ha una rete. Ciò che manca
 *    all'utente è **la schermata** — e va detto con precisione, perché non è che manchi del tutto:
 *    `PagamentoNew.vue` la nota di credito la sa selezionare e ne mostra il totale compensato, ma
 *    emette **una riga per documento**, quindi la coppia FT+NC non si costruisce e il tentativo
 *    muore in un errore di quadratura. All'utente non appare una funzione assente: appare una
 *    funzione che rifiuta.
 *  - ⚠️ Prima di aprirla dall'interfaccia va chiusa la **coda ㉘**: il residuo di una nota di
 *    credito è `netto_a_pagare − totale_allocato`, e su una NC il netto è negativo mentre
 *    l'allocato è positivo, quindi ogni compensazione parziale **gonfia** il credito invece di
 *    consumarlo. **Non è latente sul motore**: misurato in Fase 1-bis, tre richieste separate da
 *    € 1.220,00 contro una NC da € 2.440,00 sono state accettate tutte e tre. È irraggiungibile
 *    dalla schermata, non dalla rotta.
 *
 * *Le due righe corrette il 17/08/2026 (coda ㉝) rimandavano a una **v1.9.2 che non esiste**: quel
 * piano è stato assorbito nella 1.10 e poi disperso. La sorgente di questo elenco è il §14 di
 * `docs/pagamenti_fatture.md`, rettificato lo stesso giorno.*
 */
class PagamentoFornitoreService
{
    /** Antiriciclaggio (D.Lgs. 231/2007): un pagamento in contanti da questo importo in su, € 5.000,00 compresi, è vietato. In centesimi. */
    private const LIMITE_CONTANTI_CENTS = 500000;

    /** Il nome della riga del motivo dei contanti nelle note del pagamento. */
    public const PREFISSO_CONTANTI = 'Pagamento in contanti: ';

    /** Il nome della riga del motivo con cui si paga compensando una nota di credito senza la ritenuta. */
    public const PREFISSO_NOTA_SENZA_RITENUTA = 'Nota di credito senza ritenuta: ';

    // ════════════════════════════════════════════════════════════════════════
    // INTERFACCIA PUBBLICA
    // ════════════════════════════════════════════════════════════════════════

    /**
     * Registra un pagamento fornitore (singolo, cumulativo o con netting NC).
     *
     * Input array — campi attesi:
     *   fornitore_id            int       Fornitore beneficiario
     *   condominio_id           int       Condominio
     *   esercizio_id            int       Esercizio DELLA SCRITTURA (non della fattura)
     *   gestione_id             int|null  Gestione (opzionale: derivata dalla prima fattura)
     *   conto_corrente_id       int       Conto banca/cassa da addebitare
     *   data_pagamento          string    Data disposizione (Y-m-d)
     *   metodo_pagamento        string    Valore MetodoPagamento enum
     *   allocazioni             array     [{fattura_id, tipo, importo_allocato_cents}]
     *   importo_lordo_cents     int       Importo lordo snapshot (default: Σ pagamenti)
     *   importo_ritenuta_cents  int       Ritenuta d'acconto (default: 0)
     *   importo_netto_cents     int       Netto bonificato (default: lordo - ritenuta)
     *   importo_commissioni_cents int     Commissioni bancarie (default: 0)
     *   voce_commissione_id     int|null  La voce di spesa della commissione: obbligatoria se la commissione è più di zero
     *   iban_beneficiario       string|null IBAN destinatario
     *   causale_bonifico        string|null Override causale (null = auto-generata)
     *   riferimento_bancario    string|null CRO/TRN da valorizzare post-conferma banca
     *   bonifico_parlante       bool      Attiva Bonifico Parlante fiscale
     *   tipo_detrazione         string|null Valore TipoDetrazione enum (req. se parlante)
     *   beneficiari_detrazione  array|null CF condòmini beneficiari
     *   idempotency_key         string|null UUID per retry sicuro
     *   allow_overpayment       bool      Override overpayment (default: false)
     *   allow_overdraft         bool      Override capienza conto (default: false)
     *   iban_confermato_manualmente bool  Bypass sentinella IBAN (default: false)
     *   conferma_duplicato_verificato bool Bypass warning duplicato (default: false)
     *
     * @throws FiscalYearClosedException
     * @throws AllocazioniInconsistentiException
     * @throws FatturaNonApprovataException
     * @throws BonificoParlanteConRitenutaException
     * @throws OverpaymentException
     * @throws IllegalCashAmountException
     * @throws InsufficientFundsException
     * @throws IbanDiscrepanzaException
     * @throws PossibilePagamentoDuplicatoException
     */
    public function registraPagamento(array $data): PagamentoFornitore
    {
        try {
            return DB::transaction(function () use ($data) {

                // ── Step 0: Lock pessimistico ────────────────────────────────
                // orderBy('id') CRITICO: ordine deterministico per prevenire deadlock.
                // Due transazioni che acquisiscono lock sulle stesse fatture in ordine
                // inverso causano deadlock MySQL. L'ordinamento garantisce che il lock
                // venga sempre acquisito nello stesso ordine globale.
                // ⚠️ SQLite ignora lockForUpdate() silenziosamente — i test di concorrenza
                // su SQLite in-memory non validano il lock reale.
                $fattureIds = collect($data['allocazioni'])
                    ->pluck('fattura_id')
                    ->unique()
                    ->sort()
                    ->values();

                $fatture = FatturaPassiva::whereIn('id', $fattureIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                if ($fatture->count() !== $fattureIds->count()) {
                    $mancanti = $fattureIds->diff($fatture->keys())->implode(', ');
                    throw new \RuntimeException("Fatture non trovate: [{$mancanti}].");
                }

                // ── Step 1: Idempotency check (early return su replay) ───────
                // SPOSTATO PRIMA DELLA VALIDAZIONE: se è un replay di un pagamento
                // già andato a buon fine, il residuo sarà 0. Se validassimo prima,
                // scatterebbe un falso OverpaymentException.
                if ($key = $data['idempotency_key'] ?? null) {
                    $esistente = ScritturaContabile::where('idempotency_key', $key)->first();
                    if ($esistente) {
                        // La chiave è unica su TUTTE le scritture, non solo su quelle dei
                        // pagamenti: ci scrivono anche i giroconti. Quindi ciò che si trova
                        // non è per forza un replay di questo pagamento, e vanno esclusi
                        // due casi che replay non sono — prima uscivano l'uno con un
                        // TypeError (null da un metodo che promette un PagamentoFornitore)
                        // e l'altro in silenzio, restituendo il documento sbagliato.
                        $pagamentoEsistente = $esistente->pagamentoFornitore;

                        if (! $pagamentoEsistente) {
                            throw new IdempotencyKeyConflittoException(
                                "La chiave di idempotenza «{$key}» è già utilizzata da un altro movimento contabile ".
                                "(scrittura #{$esistente->id}, {$esistente->tipo_movimento->value}). ".
                                'Rigenerare la chiave e riprovare.'
                            );
                        }

                        if ((int) $pagamentoEsistente->condominio_id !== (int) $data['condominio_id']) {
                            throw new IdempotencyKeyConflittoException(
                                "La chiave di idempotenza «{$key}» è già utilizzata da un pagamento di un altro condominio ".
                                "(pagamento #{$pagamentoEsistente->id}). Rigenerare la chiave e riprovare."
                            );
                        }

                        return $pagamentoEsistente;
                    }
                }

                // ── Step 2: Validazioni cross-field sui dati ora blindati ────
                // G21 e PG01 (1.13.0-beta.2, 1097): il pagamento va dove dice la sua data, senza scelta. Il terminato se cade lì, l'in corso al suo
                // primo giorno se cade in un anno approvato o bloccato (1096), il rifiuto oltre la fine dell'in corso (1095). La data del pagamento
                // resta sul pagamento: è il documento.
                $dove = EsercizioDellaData::per((int) $data['condominio_id'], (string) $data['data_pagamento']);
                $data['esercizio_id'] = (int) $dove->esercizio->id;
                $giornoNelGiornale = $dove->dataNelGiornale;

                $this->validaInput($data, $fatture);

                // ── Step 3: Calcolo importi aggregati ────────────────────────
                $commissioni = (int) ($data['importo_commissioni_cents'] ?? 0);
                $totali = $this->calcolaImporti($data['allocazioni'], $fatture, $commissioni);

                // ── Step 4: Risoluzione conti + cassa ────────────────────────
                $condominioId = (int) $data['condominio_id'];
                $contoDebiti = $this->trovaConto($condominioId, 'debiti_fornitori');

                // cassa_id: coerenza con il pattern di tutti gli altri movimenti di cassa
                // (StoreIncassoRateAction, FatturaPassivaService usano sempre cassa_id).
                // Il valore viene derivato dal conto_contabile_id selezionato dall'utente.
                $cassaId = Cassa::where('conto_contabile_id', $data['conto_corrente_id'])
                    ->value('id');

                // ── Step 5: Crea scrittura contabile ─────────────────────────
                $fornitore = Fornitore::with('referenti')->findOrFail($data['fornitore_id']);
                $anagraficaPrincipale = $fornitore->referenti()->first();

                // gestione_id: fatture_passive NON ha gestione_id come colonna.
                // Si deriva dalla scrittura di competenza della fattura (tipo='competenza'),
                // esattamente come fa StornoFatturaController.
                // Tutte le fatture del batch devono avere la stessa gestione —
                // la validaInput() garantisce già coerenza di fornitore/condominio,
                // ma qui aggiungiamo anche la gestione per sicurezza.
                $gestioneId = $data['gestione_id']
                    ?? $this->deriveGestioneId($fatture);

                // La voce della commissione, della gestione del pagamento o di un'altra gestione dello stesso esercizio (`VoceDellaCommissione`): senza, la
                // commissione resterebbe fuori dal consuntivo e dal riparto. Si controlla prima di scrivere, dentro la transazione.
                $voceCommissione = app(VoceDellaCommissione::class)->verifica(
                    $condominioId, (int) $gestioneId, $data['voce_commissione_id'] ?? null, $totali['commissioni'], (int) $data['esercizio_id']
                );

                $idempotencyKey = (string) ($data['idempotency_key'] ?? Str::uuid());

                $scrittura = ScritturaContabile::create([
                    'condominio_id' => $condominioId,
                    'gestione_id' => $gestioneId,
                    'esercizio_id' => $data['esercizio_id'],
                    // Annotato oggi, nel giorno dell'amministratore; la data del pagamento è la data del fatto. Il registro confronta le due (i
                    // trenta giorni dell'art. 1130 n. 7 c.c.), come per le fatture, gli incassi e i giroconti.
                    'data_registrazione' => \App\Helpers\DateHelper::oggiUtente(),
                    'data_competenza' => $giornoNelGiornale,
                    'causale' => $this->generaCausaleScrittura($fornitore, $fatture),
                    'tipo_movimento' => TipoMovimentoContabile::PAGAMENTO_FORNITORE,
                    'stato' => 'registrata',
                    'created_by' => Auth::id(),
                    'idempotency_key' => $idempotencyKey,
                ]);

                // ── Step 6: Righe in partita doppia ──────────────────────────
                //
                // SCHEMA QUADRATURA (anche per netting):
                //
                //   DARE  Debiti v/Fornitori  = totaleSuFatture   ← chiude debito FT
                //   DARE  Spese Bancarie      = commissioni       ← se > 0
                //   AVERE Banca/Cassa         = uscitaCassa       ← cash out effettivo
                //   AVERE Debiti v/Fornitori  = totaleSuNC        ← consuma credito NC
                //
                // Verifica:
                //   DARE  = totaleSuFatture + commissioni
                //   AVERE = uscitaCassa + totaleSuNC
                //         = (totalePagamento + commissioni) + totaleSuNC
                //   Quadra perché totaleSuFatture = totalePagamento + compensazioni_su_FT
                //              e totaleSuNC       = compensazioni_su_NC = compensazioni_su_FT
                //   → DARE − AVERE = 0  ✓
                //
                // Esempio netting FT=1000 + NC=200 → bonifico=800:
                //   DARE  Debiti  1000  (totaleSuFatture: 800 pag + 200 comp)
                //   AVERE Banca    800  (uscitaCassa: solo i pagamento)
                //   AVERE Debiti   200  (totaleSuNC: compensazione NC)

                // DARE: Debiti v/Fornitori (chiusura debito da fatture)
                if ($totali['totaleSuFatture'] > 0) {
                    $scrittura->righe()->create([
                        'conto_contabile_id' => $contoDebiti->id,
                        'tipo_riga' => 'dare',
                        'importo' => $totali['totaleSuFatture'],
                        'anagrafica_id' => $anagraficaPrincipale?->id,
                    ]);
                }

                // DARE: la commissione, sul mastro della sua voce e con la voce, come la regolazione immediata
                // (`RegistraRegolazioneImmediataAction`). Le «Spese bancarie» di sistema restano ai pagamenti scritti prima.
                if ($totali['commissioni'] > 0) {
                    $scrittura->righe()->create([
                        'conto_contabile_id' => $voceCommissione->conto_contabile_id,
                        'voce_spesa_id' => $voceCommissione->id,
                        'tipo_riga' => 'dare',
                        'importo' => $totali['commissioni'],
                    ]);
                }

                // AVERE: Banca / Cassa (uscita cash totale)
                // cassa_id è essenziale per coerenza con StoreIncassoRateAction
                // e per la futura riconciliazione bancaria (v1.16).
                if ($totali['uscitaCassa'] > 0) {
                    $scrittura->righe()->create([
                        'conto_contabile_id' => $data['conto_corrente_id'],
                        'cassa_id' => $cassaId,
                        'tipo_riga' => 'avere',
                        'importo' => $totali['uscitaCassa'],
                    ]);
                }

                // AVERE: Debiti v/Fornitori (consumo credito da note di credito)
                // anagrafica_id: coerenza con FatturaPassivaService che lo passa
                // sulla riga AVERE Debiti per tracciabilità nei report per fornitore.
                if ($totali['totaleSuNC'] > 0) {
                    $scrittura->righe()->create([
                        'conto_contabile_id' => $contoDebiti->id,
                        'tipo_riga' => 'avere',
                        'importo' => $totali['totaleSuNC'],
                        'anagrafica_id' => $anagraficaPrincipale?->id,
                    ]);
                }

                // ── Step 7: Verifica quadratura partita doppia (fail-fast) ───
                // Usa DoubleEntryValidator esistente — stessa logica di FatturaPassivaService.
                DoubleEntryValidator::validateOrFail($scrittura->id);

                // ── Step 8: Record pivot fattura_scrittura ────────────────────
                // Usa attach() per coerenza con FatturaPassivaService (stesso pattern).
                foreach ($data['allocazioni'] as $alloc) {
                    $fatture[(int) $alloc['fattura_id']]->scritture()->attach($scrittura->id, [
                        'tipo' => TipoAllocazioneFattura::from($alloc['tipo'])->value,
                        'importo_allocato' => (int) $alloc['importo_allocato_cents'],
                    ]);
                }

                // Incrementa change counter: token per invalidazione cache/UI.
                // NON è optimistic lock — serve solo per sapere che la fattura è cambiata.
                FatturaPassiva::whereIn('id', $fattureIds)->increment('versione_allocazioni');

                // ── Step 9: Record PagamentoFornitore (1:1 con scrittura) ────
                // Snapshot fornitore: immutabile per audit fiscale storico (CU, 770).
                // Anche se l'anagrafica viene modificata in futuro, questo record
                // conserva i dati al momento del pagamento.

                // La ritenuta NON è un campo libero: discende dalle fatture allocate e dalla
                // quota pagata di ciascuna. Il server la calcola sempre; un valore in
                // ingresso serve solo a essere confrontato. Prima veniva preso così com'era
                // quando diverso da zero, senza alcun controllo (design §8 punto 7):
                // finché era uno snapshot per la certificazione era un fastidio, con il
                // modulo F24 è la cifra che si versa all'Erario.
                $bonificoParlante = (bool) ($data['bonifico_parlante'] ?? false);

                $importoRitenuta = $this->calcolaRitenutaProQuota(
                    $data['allocazioni'],
                    $fatture,
                    $bonificoParlante
                );

                $this->verificaCoerenzaRitenuta(
                    $data['importo_ritenuta_cents'] ?? null,
                    $importoRitenuta,
                    $bonificoParlante
                );

                $importoNetto = (int) ($data['importo_netto_cents'] ?? $totali['totalePagamento']);
                $importoLordo = (int) ($data['importo_lordo_cents'] ?? ($importoNetto + $importoRitenuta));

                $causaleBonifico = $data['causale_bonifico'] ?? $this->generaCausaleBonifico(
                    $fatture->first(),
                    (bool) ($data['bonifico_parlante'] ?? false),
                    isset($data['tipo_detrazione'])
                        ? TipoDetrazione::from($data['tipo_detrazione'])
                        : null,
                    $data['beneficiari_detrazione'] ?? []
                );

                $pagamento = PagamentoFornitore::create([
                    'uuid' => (string) Str::uuid(),
                    'scrittura_contabile_id' => $scrittura->id,
                    'condominio_id' => $condominioId,
                    'fornitore_id' => (int) $data['fornitore_id'],
                    'conto_corrente_id' => (int) $data['conto_corrente_id'],
                    'importo_lordo' => $importoLordo,
                    'importo_ritenuta' => $importoRitenuta,
                    'importo_netto' => $importoNetto,
                    'importo_commissione' => $totali['commissioni'],
                    'metodo_pagamento' => MetodoPagamento::from($data['metodo_pagamento']),
                    'data_pagamento' => $data['data_pagamento'],
                    'data_valuta' => $data['data_valuta'] ?? null,
                    'iban_beneficiario' => self::normalizzaIban($data['iban_beneficiario'] ?? null) ?: null,
                    'causale_bonifico' => $causaleBonifico,
                    'riferimento_bancario' => $data['riferimento_bancario'] ?? null,
                    'bonifico_parlante' => (bool) ($data['bonifico_parlante'] ?? false),
                    'tipo_detrazione' => isset($data['tipo_detrazione'])
                        ? TipoDetrazione::from($data['tipo_detrazione'])
                        : null,
                    'beneficiari_detrazione' => $data['beneficiari_detrazione'] ?? null,
                    'stato' => StatoPagamentoFornitore::CONFERMATO,
                    'fornitore_snapshot' => $this->costruisciSnapshot($fornitore),
                    'user_id' => Auth::id(),
                    'idempotency_key' => $idempotencyKey,
                    // Il motivo dello scoperto o dell'eccedenza, quello dei contanti e quello della nota senza ritenuta, ognuno sulla sua riga: nessuno
                    // copre l'altro. Il motivo dei contanti e quello della nota si scrivono solo se il pagamento li chiedeva.
                    'note_override' => self::noteDelPagamento(
                        $data['nota_override'] ?? null,
                        self::eInContanti($data['metodo_pagamento'], (int) $data['conto_corrente_id']) ? ($data['motivo_contanti'] ?? null) : null,
                        $this->cifreDellaNotaSenzaRitenuta($data['allocazioni'], $fatture) !== null ? ($data['motivo_nota_senza_ritenuta'] ?? null) : null,
                    ),
                ]);

                // ── Audit trail override ─────────────────────────────────────
                // Se l'admin ha proceduto bypassando un blocco (saldo insufficiente,
                // overpayment, contanti, nota senza ritenuta), la motivazione viene loggata strutturata per garantire
                // tracciabilità anche dopo mesi dall'operazione.
                if (! empty($pagamento->note_override)) {
                    Log::info('Override pagamento fornitore con nota audit.', [
                        'pagamento_id' => $pagamento->id,
                        'condominio_id' => $condominioId,
                        'fornitore_id' => (int) $data['fornitore_id'],
                        'user_id' => Auth::id(),
                        'allow_overdraft' => (bool) ($data['allow_overdraft'] ?? false),
                        'allow_overpayment' => (bool) ($data['allow_overpayment'] ?? false),
                        'nota_override' => $pagamento->note_override,
                        'importo_cents' => $totali['uscitaCassa'],
                    ]);
                }

                // ── Step 10: Ricalcola stato pagamento su tutte le fatture ───
                foreach ($fatture as $fattura) {
                    $this->ricalcolaStatoFattura($fattura);
                }

                // ── Step 11: Dispatch evento (after commit) ──────────────────
                // I listener usano public bool $afterCommit = true per non tenere
                // il lock pessimistico attivo durante elaborazioni pesanti.
                event(new PagamentoRegistrato($pagamento));

                return $pagamento;
            });

        } catch (QueryException $e) {
            // Race condition su idempotency_key: due request simultanee con stessa key.
            // Il SELECT al step 2 non basta — due goroutine possono passare entrambe
            // prima che una inserisca. La UNIQUE violation è il vero guard finale.
            // Non è un errore: è un replay sicuro — restituiamo il pagamento già creato.
            if ($this->isIdempotencyKeyViolation($e, $data['idempotency_key'] ?? null)) {
                $esistente = ScritturaContabile::where(
                    'idempotency_key',
                    $data['idempotency_key']
                )->firstOrFail();

                return $esistente->pagamentoFornitore;
            }

            throw $e;
        }
    }

    /**
     * L'IBAN per il confronto: senza spazi (anche quello che non si spezza, che arriva copiando da un PDF o da una pagina web) e senza i due caratteri
     * invisibili che una copia porta e `\s` non toglie (lo spazio di larghezza zero e il segno di inizio testo), in maiuscolo. Le pagine del pagamento
     * tolgono gli stessi caratteri, così la pagina e il server dicono «uguale» e «diverso» insieme. È anche la forma in cui l'IBAN si valida e si
     * scrive (Coda 626): le due richieste lo normalizzano prima di controllare i 34 caratteri della colonna.
     */
    public static function normalizzaIban(?string $iban): string
    {
        return strtoupper((string) preg_replace('/[\s\x{200B}\x{FEFF}]+/u', '', (string) $iban));
    }

    /**
     * La sentinella dell'IBAN: l'IBAN del pagamento deve essere quello in anagrafica del fornitore, o l'amministratore deve averlo confermato.
     * Il confronto ignora spazi e maiuscole da tutte e due le parti. Un fornitore senza IBAN in anagrafica non ha niente da confrontare.
     *
     * @throws IbanDiscrepanzaException
     */
    private function controllaIbanDelFornitore(?string $ibanInput, int $fornitoreId, bool $confermato): void
    {
        if ($confermato || ! $ibanInput) {
            return;
        }
        $ibanAnagrafica = Fornitore::find($fornitoreId)?->iban_principale;

        if ($ibanAnagrafica && self::normalizzaIban($ibanInput) !== self::normalizzaIban($ibanAnagrafica)) {
            throw new IbanDiscrepanzaException(
                "L'IBAN del pagamento ({$ibanInput}) è diverso da quello scritto nell'anagrafica del fornitore ".
                "({$ibanAnagrafica}). Controlla che sia quello giusto prima di procedere."
            );
        }
    }

    /**
     * Aggiorna un pagamento fornitore confermato, ricreando le righe della scrittura contabile.
     *
     * Permesso solo su pagamenti originali (pagamento_padre_id IS NULL) non stornati,
     * il cui esercizio di scrittura è ancora aperto.
     * Per tutti gli altri casi usare stornaPagamento().
     *
     * Campi modificabili: importo_lordo/ritenuta/netto, importo_commissioni_cents,
     * data_pagamento, metodo_pagamento, conto_corrente_id, causale_bonifico,
     * riferimento_bancario, note_override, bonifico_parlante, tipo_detrazione.
     * Campi immutabili: fornitore_id, allocazioni fatture, uuid, idempotency_key,
     * numero_protocollo scrittura.
     *
     * Nota commissioni: la riga della commissione viene ricreata da zero ad ogni modifica (come le altre righe), quindi rispecchia sempre
     * l'ultimo valore di importo_commissioni_cents — non è un delta rispetto al valore precedente. Si riscrive sul mastro della voce scelta,
     * con la voce (`voce_commissione_id`, obbligatoria se la commissione è più di zero). Solo un pagamento scritto prima senza voce, con la
     * commissione com'era (stessa cifra) e nessuna voce scelta, si riscrive come prima: sulle «Spese bancarie» di sistema, senza voce.
     *
     * Effetti collaterali:
     *  - Dispatch PagamentoAggiornato → SyncF24WithPagamento::handleAggiornato()
     *    aggiorna/crea/chiude il task F24 Inbox se importo_ritenuta o data_pagamento cambia.
     *  - ricalcolaStatoFattura() su tutte le fatture collegate.
     *
     * @param  PagamentoFornitore  $pagamento  Pagamento da modificare.
     * @param  array  $data  Dati validati da UpdatePagamentoFornitoreRequest.
     *
     * @throws PagamentoModificaVietataException
     * @throws BonificoParlanteConRitenutaException
     * @throws OverpaymentException
     */
    public function aggiornaPagamento(PagamentoFornitore $pagamento, array $data): PagamentoFornitore
    {
        // ── Guard composita ─────────────────────────────────────────────────
        if ($pagamento->pagamento_padre_id !== null) {
            throw new PagamentoModificaVietataException(
                'I record di storno non sono modificabili direttamente.'
            );
        }

        if ($pagamento->stato === StatoPagamentoFornitore::STORNATO) {
            throw new PagamentoModificaVietataException(
                'Il pagamento è stato stornato: non modificabile.'
            );
        }

        $scrittura = $pagamento->scrittura;
        if (! $scrittura) {
            throw new PagamentoModificaVietataException(
                'Scrittura contabile mancante: impossibile procedere.'
            );
        }

        $statoEsercizio = DB::table('esercizi')
            ->where('id', $scrittura->esercizio_id)
            ->value('stato');

        if (Esercizio::statoChiusoAllaScrittura($statoEsercizio)) {
            // PG03: in un anno approvato o bloccato il pagamento non si modifica (1096, 1114).
            $nomeEsercizio = DB::table('esercizi')->where('id', $scrittura->esercizio_id)->value('nome');
            throw new PagamentoModificaVietataException(
                "Il pagamento appartiene all'esercizio «{$nomeEsercizio}», {$statoEsercizio}: usa lo storno."
            );
        }

        // PG03 (decisione 1114): la data nuova resta nell'esercizio della scrittura. Spostarla in un altro anno toglierebbe il pagamento dalla
        // situazione del suo anno, che somma per data, e non dal registro, che somma per esercizio: si storna e si registra di nuovo.
        // Solo se la data cambia: un pagamento già scritto nell'in corso al suo primo giorno (1096) si modifica negli altri campi.
        $esitoNuovaData = Carbon::parse($data['data_pagamento'])->toDateString() === $pagamento->data_pagamento?->format('Y-m-d')
            ? null : EsercizioDellaData::per((int) $pagamento->condominio_id, (string) $data['data_pagamento']);
        if ($esitoNuovaData !== null && ((int) $esitoNuovaData->esercizio->id !== (int) $scrittura->esercizio_id || $esitoNuovaData->spostata())) {
            $doveCade = $esitoNuovaData->esercizioDellaData !== null
                ? 'è ' . \App\Services\Gestionale\Esercizi\AperturaDellEsercizio::nominato((string) $esitoNuovaData->esercizioDellaData->nome, 'nel')
                : 'non è in nessun esercizio';
            throw new PagamentoModificaVietataException(
                'Il ' . Carbon::parse($esitoNuovaData->dataDelDocumento)->format('d/m/Y') . " {$doveCade}: storna il pagamento e registralo di nuovo con la data giusta."
            );
        }

        // La sentinella dell'IBAN anche in modifica, ma solo se l'IBAN cambia: un pagamento già confermato con un IBAN diverso dall'anagrafica
        // non lo richiede a ogni modifica di un altro campo.
        $ibanNuovo = $data['iban_beneficiario'] ?? null;
        if ($ibanNuovo && self::normalizzaIban($ibanNuovo) !== self::normalizzaIban($pagamento->iban_beneficiario)) {
            $this->controllaIbanDelFornitore($ibanNuovo, (int) $pagamento->fornitore_id, (bool) ($data['iban_confermato_manualmente'] ?? false));
        }

        // ── Snapshot before (per evento PagamentoAggiornato) ─────────────────
        $dataPagamentoBefore = $pagamento->data_pagamento?->format('Y-m-d');
        $importoRitenutaBefore = $pagamento->importo_ritenuta ?? 0;

        // ── Importi nuovi ────────────────────────────────────────────────────
        $nuovoImportoLordo = (int) $data['importo_lordo_cents'];

        // Le allocazioni alle fatture sono immutabili in modifica — lo dichiara la
        // schermata stessa — quindi la ritenuta non può cambiare. Un campo assente
        // significa «non toccare»: prima diventava 0 e azzerava la ritenuta registrata.
        //
        // C'è però una cosa che in modifica cambia eccome, ed è il **bonifico parlante**.
        // Spuntandolo la ritenuta va a zero (la opera la banca), e dalla Coda 754 (2) solo su
        // fatture senza la ritenuta: su una fattura con la ritenuta la spunta si ferma più
        // sotto e manda a togliere la ritenuta dalla fattura. Togliendolo deve tornare
        // quella che le fatture prevedono, altrimenti resterebbe a zero per sempre e il
        // condominio smetterebbe di trattenere senza che nessuno l'abbia deciso.
        //
        // Si ricalcola **solo quando il flag cambia**: sui pagamenti che non lo toccano il
        // valore salvato resta intatto, e nessun dato storico viene riscritto di sponda.
        $bonificoParlanteBefore = (bool) $pagamento->bonifico_parlante;
        $nuovoBonificoParlanteRitenuta = (bool) ($data['bonifico_parlante'] ?? false);

        $nuovoImportoRitenuta = match (true) {
            $nuovoBonificoParlanteRitenuta === $bonificoParlanteBefore => (int) $importoRitenutaBefore,
            $nuovoBonificoParlanteRitenuta => 0,
            default => $this->ritenutaProQuotaDelPagamento($scrittura),
        };

        $this->verificaCoerenzaRitenuta(
            $data['importo_ritenuta_cents'] ?? null,
            $nuovoImportoRitenuta,
            // Solo se la scelta è CAMBIATA: se il flag resta com'era, il valore salvato e
            // quello dichiarato coincidono e la guardia deve poter fare il suo mestiere.
            $nuovoBonificoParlanteRitenuta !== $bonificoParlanteBefore
        );
        $nuovoImportoNetto = (int) $data['importo_netto_cents'];
        $nuoveCommissioni = (int) ($data['importo_commissioni_cents'] ?? 0);
        $voceScelta = $data['voce_commissione_id'] ?? null;
        // Un pagamento scritto prima senza voce, con la commissione com'era e nessuna voce scelta, resta senza voce: la riga torna dov'era.
        $contoSenzaVoce = in_array($voceScelta, [null, ''], true)
            ? app(VoceDellaCommissione::class)->contoSenzaVoce($pagamento, $nuoveCommissioni)
            : null;
        $voceCommissione = $contoSenzaVoce !== null ? null : app(VoceDellaCommissione::class)->verifica(
            (int) $pagamento->condominio_id, (int) $scrittura->gestione_id, $voceScelta, $nuoveCommissioni, (int) $scrittura->esercizio_id
        );
        $nuovoConto = (int) $data['conto_corrente_id'];
        $nuovaData = $data['data_pagamento'];
        $nuovoMetodo = MetodoPagamento::from($data['metodo_pagamento']);
        $nuovoBonificoParlante = (bool) ($data['bonifico_parlante'] ?? false);
        $nuovoTipoDetrazione = isset($data['tipo_detrazione'])
            ? TipoDetrazione::from($data['tipo_detrazione'])
            : null;

        // ── La ritenuta in una delega F24 confermata (Coda 754 (10)) ─────────
        // La data del pagamento decide il mese della riga della delega e la scadenza, la ritenuta la cifra: cambiarle lascerebbe la
        // delega confermata a dire un'altra cosa, e «Aggiorna scadenze» non la rifà. Si ferma come lo storno. Gli altri campi (il conto,
        // l'importo netto, la commissione, la nota) la delega non li porta, e passano. Una delega versata non ferma (decisione 704).
        $cambiaLaDelega = $nuovoImportoRitenuta !== (int) $importoRitenutaBefore
            || Carbon::parse($nuovaData)->toDateString() !== $dataPagamentoBefore;
        if ($cambiaLaDelega) {
            $bloccoDellaDelega = DelegaF24::motivoBloccoDelPagamento((int) $pagamento->id, 'modifica il pagamento');
            if ($bloccoDellaDelega !== null) {
                throw new RitenutaInDelegaConfermataException($bloccoDellaDelega);
            }
        }

        // ── Validazione residuo post-modifica (overpayment) ──────────────────
        // Recupera le fatture collegate e verifica che il nuovo importo non ecceda
        // il residuo disponibile + quanto già allocato da questo pagamento.
        $scrittura->loadMissing('fatture');
        $fatture = $scrittura->fatture;

        // Guard multi-fattura: il passo 7 qui sotto riassegna l'INTERO importo_netto
        // a ciascuna fattura collegata (nessuna distribuzione proporzionale). Su un
        // pagamento cumulativo questo corromperebbe gli importi allocati, quindi va
        // bloccato esplicitamente invece di confidare solo nel commento in cima al metodo.
        if ($fatture->count() > 1) {
            throw new PagamentoModificaVietataException(
                'Pagamento cumulativo su più fatture: non modificabile con il form rapido. Usa lo storno e registra un nuovo pagamento.'
            );
        }

        // La spunta del bonifico parlante messa in modifica sul pagamento di una fattura con la ritenuta si ferma come in registrazione
        // (Coda 754 (2)). Solo quando la spunta si mette: un pagamento registrato prima con la spunta si corregge negli altri campi senza
        // essere rifiutato (non peggiora), e togliendo la spunta la ritenuta torna quella della fattura.
        if ($nuovoBonificoParlanteRitenuta && ! $bonificoParlanteBefore) {
            $this->rifiutaBonificoParlanteSuFattureConRitenuta($this->allocazioniDelPagamento($scrittura), $fatture->keyBy('id'), true);
        }

        // La spunta che resta, su una fattura con la ritenuta: il pagamento di prima si corregge negli altri campi e può scendere, ma l'importo
        // non si alza (come la regola dei contanti della Coda 466: si corregge, non si peggiora). Alzarlo pagherebbe il fornitore senza la ritenuta,
        // che resterebbe sull'Erario senza F24.
        if ($nuovoBonificoParlanteRitenuta && $bonificoParlanteBefore && $nuovoImportoNetto > (int) $pagamento->importo_netto) {
            $this->rifiutaBonificoParlanteSuFattureConRitenuta($this->allocazioniDelPagamento($scrittura), $fatture->keyBy('id'), true);
        }

        $allowOverpayment = (bool) ($data['allow_overpayment'] ?? false);

        foreach ($fatture as $fattura) {
            // Importo che questo pagamento stava allocando su questa fattura
            $allocatoCorrente = (int) $fattura->pivot->importo_allocato;

            // Residuo attuale escludendo l'allocazione corrente
            $residuoSenzaCorrente = $fattura->residuo + $allocatoCorrente;

            // Il nuovo importo netto totale viene distribuito proporzionalmente
            // (per semplicità: caso singola fattura — multi-fattura non modificabile)
            // ⚠️ Nessun `abs()` sul residuo, dalla beta.67: ora è già una magnitudo per fatture e
            // note, e un negativo significa **allocato più del dovuto**. Prendendone il valore
            // assoluto, una nota consumata oltre il suo valore tornava a offrire credito — che è
            // esattamente il difetto che questa guardia esiste per fermare.
            if (abs($nuovoImportoNetto) > $residuoSenzaCorrente && ! $allowOverpayment) {
                throw new OverpaymentException(
                    sprintf(
                        'Overpayment su fattura %s (id %d): si alloca € %s ma il residuo è € %s.',
                        $fattura->numero_documento ?? "#{$fattura->id}",
                        $fattura->id,
                        number_format($nuovoImportoNetto / 100, 2, ',', '.'),
                        number_format($residuoSenzaCorrente / 100, 2, ',', '.')
                    ),
                    allocatoCents: (int) $nuovoImportoNetto,
                    residuoCents: (int) $residuoSenzaCorrente,
                    numFattura: $fattura->numero_documento ?? "#{$fattura->id}"
                );
            }
        }

        // ── Limite dei contanti (antiriciclaggio) ────────────────────────────
        // Lo stesso controllo e lo stesso messaggio della registrazione, ma solo dove la modifica porta il pagamento in contanti o ne fa crescere
        // l'importo in contanti (Coda 466). Un pagamento già in contanti sopra soglia, salvato dalla modifica prima di questo controllo, si corregge
        // nella nota o nella data senza essere rifiutato; un importo che non cresce non lo peggiora. L'importo in contanti è il netto: quello che la
        // modifica riscrive sull'allocazione alla fattura e sull'uscita di cassa, e quello che la registrazione confronta con la soglia.
        // In contanti è il metodo «Contanti» o la cassa dei contanti, come in registrazione: il limite e il motivo guardano tutti e due. Il motivo si chiede
        // quando la modifica porta il pagamento in contanti; un pagamento già in contanti si corregge senza.
        $nuovoInContanti = self::eInContanti($nuovoMetodo, $nuovoConto);
        $eraInContanti = self::eInContanti($pagamento->metodo_pagamento, (int) $pagamento->conto_corrente_id);
        if ($nuovoInContanti && (! $eraInContanti || $nuovoImportoNetto > (int) $pagamento->importo_netto)) {
            $this->verificaLimiteContanti($nuovoImportoNetto);
        }
        $motivoContanti = null;
        if ($nuovoInContanti && ! $eraInContanti) {
            $this->chiediIlMotivoDeiContanti($data['motivo_contanti'] ?? null, $nuovoImportoNetto, $fatture, (int) $pagamento->fornitore_id, $nuovoMetodo !== MetodoPagamento::CONTANTI);
            $motivoContanti = $data['motivo_contanti'];
        }

        // ── Capienza conto (bloccante senza override esplicito) ──────────────
        // A differenza di registraPagamento, qui il pagamento esiste già: il conto
        // vecchio va "riaccreditato" della vecchia uscita prima di verificare la nuova,
        // altrimenti la propria uscita già registrata verrebbe contata due volte.
        // Si blocca solo se l'edit PEGGIORA l'esposizione (delta > 0): ridurre l'importo,
        // lasciarlo invariato, o modificare solo data/causale non richiede nuova autorizzazione,
        // anche se il conto è già in un overdraft approvato in precedenza.
        $vecchioConto = (int) $pagamento->conto_corrente_id;
        $vecchiaUscita = (int) ($pagamento->importo_netto ?? 0) + (int) ($pagamento->importo_commissione ?? 0);
        $nuovaUscita = $nuovoImportoNetto + $nuoveCommissioni;

        $deltaRichiesto = $nuovoConto === $vecchioConto
            ? $nuovaUscita - $vecchiaUscita
            : $nuovaUscita;

        if (! ($data['allow_overdraft'] ?? false) && $deltaRichiesto > 0) {
            $capienza = $this->verificaCapienza($nuovoConto, $deltaRichiesto);
            if (! $capienza['ok']) {
                throw new InsufficientFundsException(
                    sprintf(
                        'Saldo conto insufficiente: disponibile € %s, necessario € %s (scopertura € %s). '.
                        'Usare allow_overdraft per procedere.',
                        number_format($capienza['saldo_attuale_cents'] / 100, 2, ',', '.'),
                        number_format($deltaRichiesto / 100, 2, ',', '.'),
                        number_format($capienza['scopertura_cents'] / 100, 2, ',', '.')
                    ),
                    saldoCents: (int) $capienza['saldo_attuale_cents'],
                    necessarioCents: (int) $deltaRichiesto,
                    scoperturaCents: (int) $capienza['scopertura_cents'],
                );
            }
        }

        // ── Transazione atomica ──────────────────────────────────────────────
        return DB::transaction(function () use (
            $pagamento, $scrittura, $fatture, $data, $voceCommissione, $contoSenzaVoce,
            $nuovoImportoLordo, $nuovoImportoRitenuta, $nuovoImportoNetto, $nuoveCommissioni,
            $nuovoConto, $nuovaData, $nuovoMetodo, $nuovoBonificoParlante, $nuovoTipoDetrazione,
            $dataPagamentoBefore, $importoRitenutaBefore, $motivoContanti, $eraInContanti, $nuovoInContanti, $esitoNuovaData
        ) {
            $condominioId = $pagamento->condominio_id;

            // Lock pessimistico sulle fatture collegate (stesso pattern di registraPagamento)
            $fattureIds = $fatture->pluck('id')->sort()->values();
            FatturaPassiva::whereIn('id', $fattureIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            // La riga della commissione di prima (in dare, fuori dai debiti verso fornitori): la sua nota (la voce data dalle commissioni senza
            // voce, con chi e quando) segue la riga nuova se la voce non cambia. Con un'altra voce la nota direbbe il falso, e non si ricopia.
            $contoDebitiDiPrima = $this->trovaConto($condominioId, 'debiti_fornitori');
            $commissioneDiPrima = $scrittura->righe()->where('tipo_riga', 'dare')->where('conto_contabile_id', '!=', $contoDebitiDiPrima->id)->orderBy('id')->first();

            // 1. Elimina righe scrittura esistenti. In blocco, senza gli eventi: la guardia si chiede qui (1.13.0-beta.2, A4).
            \App\Services\Gestionale\Esercizi\GuardiaDegliEsercizi::controllaLeScritture([$scrittura->id], 'le righe del pagamento modificato');
            $scrittura->righe()->delete();

            // 2. Elimina pivot fattura_scrittura (eccetto il tipo 'competenza' che non esiste qui)
            FatturaScrittura::where('scrittura_contabile_id', $scrittura->id)
                ->whereIn('tipo', [
                    TipoAllocazioneFattura::PAGAMENTO->value,
                    TipoAllocazioneFattura::COMPENSAZIONE->value,
                ])
                ->delete();

            // 3. Aggiorna testata scrittura: la data del fatto. La data di registrazione resta quella in cui il pagamento è stato annotato.
            // Con la data di prima resta il giorno del giornale di prima: per un pagamento scritto nell'in corso al suo primo giorno (1096) è quello.
            $scrittura->update([
                'data_competenza' => $esitoNuovaData?->dataNelGiornale ?? $scrittura->data_competenza,
            ]);

            // 4. Aggiorna testata PagamentoFornitore
            $pagamento->update([
                'importo_lordo' => $nuovoImportoLordo,
                'importo_ritenuta' => $nuovoImportoRitenuta,
                'importo_netto' => $nuovoImportoNetto,
                'importo_commissione' => $nuoveCommissioni,
                'data_pagamento' => $nuovaData,
                'metodo_pagamento' => $nuovoMetodo,
                'conto_corrente_id' => $nuovoConto,
                'causale_bonifico' => $data['causale_bonifico'] ?? $pagamento->causale_bonifico,
                'riferimento_bancario' => $data['riferimento_bancario'] ?? $pagamento->riferimento_bancario,
                // Le note come la pagina le manda (o quelle di prima), più il motivo dei contanti se la modifica lo chiedeva: nessuno copre l'altro.
                // Le righe dei motivi già scritti restano anche se la casella delle note le perde: quella dei contanti finché il pagamento resta
                // in contanti, quella della nota senza ritenuta sempre (la compensazione non si cambia da qui).
                'note_override' => self::noteDelPagamento(
                    self::conIMotiviGiaScritti($data['note_override'] ?? $pagamento->note_override, $pagamento->note_override, $eraInContanti && $nuovoInContanti),
                    $motivoContanti, null),
                // Il campo inviato e vuoto cancella l'IBAN; il campo assente lascia quello registrato (Coda 626).
                'iban_beneficiario' => array_key_exists('iban_beneficiario', $data) ? (self::normalizzaIban($data['iban_beneficiario']) ?: null) : $pagamento->iban_beneficiario,
                'bonifico_parlante' => $nuovoBonificoParlante,
                'tipo_detrazione' => $nuovoTipoDetrazione,
            ]);

            // 5. Ricrea righe dare/avere (stesso schema di registraPagamento)
            $contoDebiti = $this->trovaConto($condominioId, 'debiti_fornitori');
            $cassaId = Cassa::where('conto_contabile_id', $nuovoConto)->value('id');
            $fornitore = Fornitore::with('referenti')->findOrFail($pagamento->fornitore_id);
            $anagraficaPrincipale = $fornitore->referenti()->first();

            // DARE: chiusura debito fatture
            $scrittura->righe()->create([
                'conto_contabile_id' => $contoDebiti->id,
                'tipo_riga' => 'dare',
                'importo' => $nuovoImportoNetto,
                'anagrafica_id' => $anagraficaPrincipale?->id,
            ]);

            // DARE: la commissione, sul mastro della voce e con la voce (come in registraPagamento); senza voce solo com'era, sulle «Spese bancarie» di sistema
            if ($nuoveCommissioni > 0) {
                $rigaCommissione = $voceCommissione !== null
                    ? ['conto_contabile_id' => $voceCommissione->conto_contabile_id, 'voce_spesa_id' => $voceCommissione->id, 'tipo_riga' => 'dare', 'importo' => $nuoveCommissioni]
                    : ['conto_contabile_id' => $contoSenzaVoce, 'tipo_riga' => 'dare', 'importo' => $nuoveCommissioni];
                $stessaVoce = $commissioneDiPrima !== null
                    && (int) $commissioneDiPrima->conto_contabile_id === (int) $rigaCommissione['conto_contabile_id']
                    && ($commissioneDiPrima->voce_spesa_id === null ? null : (int) $commissioneDiPrima->voce_spesa_id) === ($rigaCommissione['voce_spesa_id'] ?? null);
                if ($stessaVoce) {
                    $rigaCommissione += CommissioniSenzaVoce::tracciaCheResta($commissioneDiPrima);
                }
                $scrittura->righe()->create($rigaCommissione);
            }

            // AVERE: uscita cassa/banca (netto + commissioni)
            $scrittura->righe()->create([
                'conto_contabile_id' => $nuovoConto,
                'cassa_id' => $cassaId,
                'tipo_riga' => 'avere',
                'importo' => $nuovoImportoNetto + $nuoveCommissioni,
            ]);

            // 6. Double-Entry Validator
            DoubleEntryValidator::validateOrFail($scrittura->id);

            // 7. Ricrea pivot fattura_scrittura con nuovo importo
            foreach ($fatture as $fattura) {
                $tipoVecchio = $fattura->pivot->tipo;
                $fattura->scritture()->attach($scrittura->id, [
                    'tipo' => is_object($tipoVecchio) ? $tipoVecchio->value : $tipoVecchio,
                    'importo_allocato' => $nuovoImportoNetto,
                ]);
            }

            // Incrementa change counter
            FatturaPassiva::whereIn('id', $fattureIds)->increment('versione_allocazioni');

            // 8. Ricalcola stato fatture
            $fattureFresche = FatturaPassiva::whereIn('id', $fattureIds)->get();
            foreach ($fattureFresche as $fattura) {
                $this->ricalcolaStatoFattura($fattura);
            }

            // 9. Audit trail
            Log::info("PagamentoFornitore #{$pagamento->id} modificato da utente #".(Auth::id() ?? 0), [
                'importo_ritenuta_before' => $importoRitenutaBefore,
                'importo_ritenuta_after' => $nuovoImportoRitenuta,
                'data_pagamento_before' => $dataPagamentoBefore,
                'data_pagamento_after' => $nuovaData,
            ]);

            // 10. Dispatch evento (after commit — listener $afterCommit = true)
            event(new PagamentoAggiornato($pagamento->fresh(), $dataPagamentoBefore, $importoRitenutaBefore));

            return $pagamento->fresh();
        });
    }

    /**
     * Storna un pagamento confermato.
     *
     * Crea una scrittura contabile inversa + record pivot negativi + record
     * PagamentoFornitore di storno. Il pagamento originale viene marcato 'stornato'.
     * Le fatture toccate tornano al loro stato precedente (ricalcolaStatoFattura).
     *
     * L'esercizio e la data dello storno (decisione 1099; tappa 2, la regola della data per gli storni; scettico della tappa 1, M1): secondo la natura,
     * come lo storno di un incasso, sempre dall'esercizio della data. Con «registrazione sbagliata», o senza natura, alla data del pagamento, nel suo anno
     * se è in corso o terminato; con «versamento tornato» (il denaro è tornato davvero) con la data di oggi, nell'anno di oggi. Se l'anno della data è
     * approvato o bloccato, nell'esercizio in corso al suo primo giorno (decisione 1096), con la provenienza in causale (Variante B1). Il pagamento di
     * € 900,00 del 22/12/2026 messo sulla fattura sbagliata e stornato il 12/01/2027 resta nel 2026 terminato, al 22/12: la banca del 2026 torna quando il
     * pagamento giusto si registra al 22/12.
     *
     * @param  PagamentoFornitore  $pagamento  Pagamento da stornare (stato=confermato)
     * @param  string  $motivo  Motivazione obbligatoria (audit trail)
     * @param  NaturaStorno|null  $natura  Perché si storna: la dice chi storna; senza, è una registrazione sbagliata
     *
     * @throws PagamentoGiaStornatoException
     * @throws \App\Exceptions\Gestionale\RifiutoDellEsercizioDellaData la data non ha un esercizio dove andare (1095), o il condominio non ha l'in corso
     */
    public function stornaPagamento(
        PagamentoFornitore $pagamento,
        string $motivo,
        ?NaturaStorno $natura = null
    ): PagamentoFornitore {
        return DB::transaction(function () use ($pagamento, $motivo, $natura) {

            // ── Step 1: Verifica stato ────────────────────────────────────
            if ($pagamento->stato === StatoPagamentoFornitore::STORNATO) {
                throw new PagamentoGiaStornatoException(
                    "Pagamento #{$pagamento->id} è già stornato."
                );
            }

            // La ritenuta del pagamento in una delega F24 confermata (Coda 754 (10)): la confermata non si rifà, e terrebbe la ritenuta di
            // un pagamento stornato. Si ferma e lo dice; riportarla in bozza lo decide l'amministratore (`DelegaF24::motivoBloccoDelPagamento`).
            // Una delega già versata non ferma lo storno (decisione 704): lo avvisa il messaggio dello storno (`StornoPagamentoController`).
            $bloccoDellaDelega = DelegaF24::motivoBloccoDelPagamento((int) $pagamento->id, 'storna il pagamento');
            if ($bloccoDellaDelega !== null) {
                throw new RitenutaInDelegaConfermataException($bloccoDellaDelega);
            }

            // Carica scrittura originale con le righe per il mirror
            $scritturaOriginale = $pagamento->scrittura()->with('righe')->firstOrFail();
            $esercizioOriginale = $scritturaOriginale->esercizio;

            // ── Step 2: L'esercizio e la data dello storno, dall'esercizio della data (1099) ──
            $dove = EsercizioDellaData::perLoStorno(
                (int) $scritturaOriginale->condominio_id,
                $natura,
                $scritturaOriginale->data_competenza?->format('Y-m-d'),
                \App\Helpers\DateHelper::oggiUtente()
            );
            $esercizioTarget = $dove->esercizio;
            $dataStorno = $dove->dataNelGiornale;
            $crossEsercizio = (int) $esercizioTarget->id !== (int) $scritturaOriginale->esercizio_id;

            // ── Step 3: Causale arricchita per cross-esercizio ────────────
            $causaleStorno = $crossEsercizio
                ? sprintf(
                    "Storno pag. #%d: %s. Originale in esercizio '%s'.",
                    $pagamento->id,
                    $motivo,
                    $esercizioOriginale?->nome ?? '—'
                )
                : sprintf('Storno pag. #%d: %s', $pagamento->id, $motivo);

            // ── Step 4: Crea scrittura inversa ────────────────────────────
            $scritturaStorno = ScritturaContabile::create([
                'condominio_id' => $scritturaOriginale->condominio_id,
                'gestione_id' => $scritturaOriginale->gestione_id,
                'esercizio_id' => $esercizioTarget->id,
                // Il giorno dell'amministratore: alle 00:30 di Roma del 01/01 in UTC è ancora il 31/12, e lo storno cambierebbe l'anno chiuso.
                'data_registrazione' => \App\Helpers\DateHelper::oggiUtente(),
                // La data che dà la natura, attraverso l'esercizio della data (1099).
                'data_competenza' => $dataStorno,
                'causale' => mb_substr($causaleStorno, 0, 255),
                'tipo_movimento' => TipoMovimentoContabile::STORNO_PAGAMENTO_FORNITORE,
                'stato' => 'registrata',
                'scrittura_padre_id' => $scritturaOriginale->id,
                'created_by' => Auth::id(),
                'idempotency_key' => (string) Str::uuid(),
            ]);

            // ── Step 5: Righe inverse (DARE ↔ AVERE) ──────────────────────
            // Ogni riga dell'originale viene rispecchiata con tipo invertito.
            // cassa_id viene propagato per coerenza con la riconciliazione v1.16.
            // Esempio storno pagamento 1.180 + comm. 5:
            //   DARE  Banca      1.185   (era AVERE — rientro cassa)
            //   AVERE Debiti     1.180   (era DARE — riapre il debito)
            //   AVERE Spese Banc.   5   (era DARE — storna il costo commissioni)
            // La voce si ricopia com'era (quella della commissione, o nessuna per un pagamento scritto prima): lo storno non la chiede, e il
            // consuntivo della voce torna com'era, come per lo storno della regolazione immediata.
            // **Lo storno nell'anno dopo** (Variante B1) di una commissione su una voce di una gestione che l'esercizio dello storno non ha (un'ordinaria
            // dell'anno prima: Coda 553, e prima per i pagamenti dell'ordinaria dalla 1.12.0-beta.5): la riga va sulle «Spese bancarie» di sistema, senza
            // voce, con una nota che dice la voce di allora. Stesso importo, stesso lato: la partita doppia non cambia. Con la voce di allora la riga starebbe
            // fuori dal rendiconto e dal riparto dell'esercizio dello storno; senza voce sta nella riga «Commissioni senza voce», e il conto dei costi torna.
            $sistemaBancarie = null;
            foreach ($scritturaOriginale->righe as $riga) {
                $voce = $riga->voce_spesa_id;
                $conto = $riga->conto_contabile_id;
                $nota = null;
                if ($crossEsercizio && $voce !== null) {
                    $voceDiAllora = Conto::with('pianoConto.gestione')->find($voce);
                    $gestioneDiAllora = $voceDiAllora?->pianoConto?->gestione;
                    if ($gestioneDiAllora === null || ! VoceDellaCommissione::legataAllEsercizio((int) $gestioneDiAllora->id, (int) $esercizioTarget->id)) {
                        $sistemaBancarie ??= ContoContabile::where('condominio_id', $scritturaOriginale->condominio_id)->where('ruolo', 'spese_bancarie')->value('id');
                        if ($sistemaBancarie !== null) {
                            $nota = sprintf('Storno della commissione che nell\'esercizio «%s» era sulla voce «%s» della gestione «%s», che l\'esercizio «%s» non ha.',
                                $esercizioOriginale->nome, $voceDiAllora?->nome ?? '—', $gestioneDiAllora?->nome ?? '—', $esercizioTarget->nome);
                            $voce = null;
                            $conto = (int) $sistemaBancarie;
                        }
                    }
                }
                $scritturaStorno->righe()->create([
                    'conto_contabile_id' => $conto,
                    'cassa_id' => $riga->cassa_id,
                    'voce_spesa_id' => $voce,
                    'tipo_riga' => $riga->tipo_riga === 'dare' ? 'avere' : 'dare',
                    'importo' => $riga->importo,
                    'note' => $nota,
                ]);
            }

            // ── Step 6: Verifica quadratura (fail-fast) ───────────────────
            DoubleEntryValidator::validateOrFail($scritturaStorno->id);

            // ── Step 7: Pivot negativi (mirror dell'originale) ────────────
            // Lo storno non cancella i record pivot originali (ledger immutabile).
            // Aggiunge nuovi record con importo_allocato NEGATIVO dello stesso tipo.
            // Effetto netto su ogni fattura: SUM(allocato) torna al valore pre-pagamento.
            //
            // Esempio:
            //   Originale:  +800 tipo=pagamento
            //   Storno:      -800 tipo=pagamento
            //   SUM = 0  → ricalcolaStatoFattura → stato='aperta'
            $pivotOriginali = FatturaScrittura::where(
                'scrittura_contabile_id',
                $scritturaOriginale->id
            )->get();

            $fattureStornateIds = $pivotOriginali->pluck('fattura_passiva_id')->unique();

            foreach ($pivotOriginali as $pivot) {
                FatturaScrittura::create([
                    'fattura_passiva_id' => $pivot->fattura_passiva_id,
                    'scrittura_contabile_id' => $scritturaStorno->id,
                    'tipo' => $pivot->tipo,
                    'importo_allocato' => -$pivot->importo_allocato,  // NEGATIVO
                ]);
            }

            // ── Step 8: Record PagamentoFornitore di storno ────────────────
            // Il record di storno punta al padre (self-ref pagamento_padre_id).
            // Eredita snapshot e importi dal pagamento originale.
            $pagamentoStorno = PagamentoFornitore::create([
                'uuid' => (string) Str::uuid(),
                'scrittura_contabile_id' => $scritturaStorno->id,
                'condominio_id' => $pagamento->condominio_id,
                'fornitore_id' => $pagamento->fornitore_id,
                'conto_corrente_id' => $pagamento->conto_corrente_id,
                'importo_lordo' => $pagamento->importo_lordo,
                'importo_ritenuta' => $pagamento->importo_ritenuta,
                'importo_netto' => $pagamento->importo_netto,
                'importo_commissione' => $pagamento->importo_commissione,
                'metodo_pagamento' => $pagamento->metodo_pagamento,
                'data_pagamento' => $dataStorno,
                'iban_beneficiario' => $pagamento->iban_beneficiario,
                'causale_bonifico' => mb_substr(
                    'Storno: '.($pagamento->causale_bonifico ?? ''),
                    0,
                    1000
                ),
                'stato' => StatoPagamentoFornitore::CONFERMATO,
                'pagamento_padre_id' => $pagamento->id,
                'motivo_storno' => $motivo,
                'storno_cross_esercizio' => $crossEsercizio,
                'esercizio_storno_id' => $crossEsercizio ? $esercizioTarget->id : null,
                'fornitore_snapshot' => $pagamento->fornitore_snapshot,
                'user_id' => Auth::id(),
                'idempotency_key' => (string) Str::uuid(),
            ]);

            // ── Step 9: Marca pagamento originale come stornato ────────────
            $pagamento->update([
                'stato' => StatoPagamentoFornitore::STORNATO,
                'motivo_storno' => $motivo,
            ]);

            // ── Step 10: Incrementa versione + ricalcola stati fatture ─────
            FatturaPassiva::whereIn('id', $fattureStornateIds)->increment('versione_allocazioni');

            FatturaPassiva::whereIn('id', $fattureStornateIds)
                ->get()
                ->each(fn ($f) => $this->ricalcolaStatoFattura($f));

            // ── Step 11: Dispatch evento (after commit) ────────────────────
            event(new PagamentoStornato($pagamento, $motivo, $crossEsercizio));

            return $pagamentoStorno;
        });
    }

    /**
     * Ricalcola e persiste lo stato_pagamento di una fattura dalla pivot.
     *
     * DETECTION SISTEMICA — non validation runtime.
     * Non lancia mai eccezioni (neanche su overpayment): logga critical e marca
     * inconsistenza_pagamento=true per intervento manuale.
     *
     * Chiamato:
     *  - da registraPagamento() e stornaPagamento() dopo ogni modifica pivot
     *  - dal comando Artisan kondomanager:fatture-ricalcola-stati
     *
     * FILTRO CRITICO: include SOLO tipo IN ('pagamento','compensazione').
     * Il tipo 'competenza' è la registrazione iniziale del debito — non chiude il debito.
     */
    public function ricalcolaStatoFattura(FatturaPassiva $fattura): void
    {
        try {
            // STORNATA è uno stato di congelamento, non un saldo: non è derivabile
            // dalla somma dei pivot e non deve essere sovrascritto da questo read model.
            // Senza questa guardia una fattura stornata che riceve un ricalcolo (es. per
            // lo storno di un pagamento residuo) tornava APERTA lasciando però
            // dati_extra.is_stornata a true — le due fonti di verità divergevano e la UI
            // mostrava una fattura riaperta che nessuna guardia lasciava più toccare.
            if ($fattura->stato_pagamento === StatoPagamentoFattura::STORNATA
                || ($fattura->dati_extra['is_stornata'] ?? false)) {
                $fattura->update(['ultimo_ricalcolo_pagamento_at' => now()]);

                return;
            }

            $totale = (int) DB::table('fattura_scrittura')
                ->where('fattura_passiva_id', $fattura->id)
                ->whereIn('tipo', [
                    TipoAllocazioneFattura::PAGAMENTO->value,
                    TipoAllocazioneFattura::COMPENSAZIONE->value,
                ])
                ->sum('importo_allocato');

            $netto = $fattura->netto_a_pagare;
            $inconsistente = false;
            $errore = null;

            // ⚠️ MODIFICA: Usiamo abs() per gestire correttamente le Note di Credito
            $totaleAssoluto = abs($totale);
            $nettoAssoluto = abs($netto);

            if ($totaleAssoluto > $nettoAssoluto) {
                // Overpayment rilevato DOPO la scrittura: dirty data o bug a monte.
                Log::critical("Fattura {$fattura->id}: overpayment rilevato in ricalcolo.", [
                    'fattura_id' => $fattura->id,
                    'totale' => $totale,
                    'netto' => $netto,
                    'delta' => $totaleAssoluto - $nettoAssoluto, // Usa il delta assoluto
                ]);
                $inconsistente = true;
                $errore = "Overpayment: totale_allocato({$totale}) > netto_a_pagare({$netto})";
                // Un pagamento oltre il residuo è un pagamento in più da recuperare, non un anticipo: la fattura è pagata, e la differenza
                // la dice la situazione patrimoniale fra i «pagati in più». Il segno di incoerenza resta per chi lo cerca.
                $stato = StatoPagamentoFattura::PAGATA;
            } else {
                // ⚠️ MODIFICA: Usiamo le variabili assolute per il match
                $stato = match (true) {
                    $totaleAssoluto <= 0 => StatoPagamentoFattura::APERTA,
                    $totaleAssoluto < $nettoAssoluto => StatoPagamentoFattura::PARZIALE,
                    default => StatoPagamentoFattura::PAGATA,
                };
            }

            $fattura->update([
                'stato_pagamento' => $stato,
                'ultimo_ricalcolo_pagamento_at' => now(),
                'inconsistenza_pagamento' => $inconsistente,
                'ultimo_errore_ricalcolo' => $errore,
            ]);

        } catch (\Throwable $e) {
            // Questo non dovrebbe mai accadere — ma se accade, non interrompiamo
            // il reconcile (che potrebbe star girando su centinaia di fatture).
            Log::error('Errore inatteso in ricalcolaStatoFattura.', [
                'fattura_id' => $fattura->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Genera la causale del bonifico.
     * Standard: "Pagamento {numero} del {data}"
     * Parlante (art. 16-bis TUIR): include normativa, CF beneficiari, P.IVA fornitore.
     */
    public function generaCausaleBonifico(
        FatturaPassiva $fattura,
        bool $parlante = false,
        ?TipoDetrazione $tipoDetrazione = null,
        array $beneficiari = []
    ): string {
        $base = sprintf(
            'Pagamento %s del %s',
            $fattura->numero_documento ?? "FT#{$fattura->id}",
            $fattura->data_documento?->format('d/m/Y') ?? now()->format('d/m/Y')
        );

        if (! $parlante || ! $tipoDetrazione) {
            return $base;
        }

        // Bonifico Parlante: causale fiscalmente valida per detrazioni condòmini.
        // La banca trattiene automaticamente 8% A.d.E. (ritenuta diversa dalla ritenuta
        // d'acconto — si applica sull'importo lordo, netto = lordo × 0.92).
        $cfs = collect($beneficiari)->pluck('codice_fiscale')->filter()->implode(', ');
        $piva = $fattura->fornitore?->partita_iva ?? '';
        $normativa = $tipoDetrazione->riferimentoNormativo();

        $causale = sprintf(
            'Bonifico %s - %s - Benef. CF: %s - P.IVA: %s - %s',
            $tipoDetrazione->label(),
            $normativa,
            $cfs,
            $piva,
            $base
        );

        // Le causali bancarie hanno un limite ~140 caratteri.
        // Se supera, tronca e avvisa: l'admin dovrà allegare distinta PDF separata.
        if (mb_strlen($causale) > 140) {
            // La causale porta nomi e codici fiscali: nel registro solo la lunghezza.
            Log::warning("Causale Bonifico Parlante troncata per fattura {$fattura->id}.", [
                'lunghezza_originale' => mb_strlen($causale),
            ]);

            return mb_substr($causale, 0, 137).'...';
        }

        return $causale;
    }

    /**
     * Restituisce le note di credito del fornitore ancora compensabili.
     * Usato dal frontend per il pannello auto-netting (RadarNoteCredito widget).
     */
    public function trovaNoteCreditoCompensabili(int $fornitoreId, int $condominioId): Collection
    {
        return FatturaPassiva::where('fornitore_id', $fornitoreId)
            ->where('condominio_id', $condominioId)
            ->where('tipo_documento', 'nota_credito')
            ->whereIn('stato_pagamento', [
                StatoPagamentoFattura::APERTA->value,
                StatoPagamentoFattura::PARZIALE->value,
            ])
            ->where('stato_approvazione', 'approvata')
            // Le note di credito generate internamente da uno storno NON sono
            // compensabili. Non sono documenti: il fornitore non le ha mai emesse e
            // non sa che esistono. Il loro unico scopo è azzerare la fattura che
            // stornano — consumarne una parte altrove lascerebbe lo storno incompleto
            // e, soprattutto, registrerebbe l'estinzione di un debito verso un
            // fornitore che continua a considerare quella fattura non pagata, senza
            // che un euro sia uscito dalla cassa. Le NC vere del fornitore restano
            // compensabili: qui si esclude solo l'artefatto interno.
            ->whereNull('dati_extra->nota_storno')
            // ⚠️ **Coda 133** — anche le note generate PRIMA della correzione della Coda 124, che
            // la chiave `nota_storno` non ce l'hanno. Si riconoscono da chi le punta: la fattura
            // stornata porta `dati_extra.stornata_da_id`. Una query sola, nessuna migrazione.
            //
            // ⚠️ Questa è la SECONDA delle due liste che `pendenze()` unisce, e correggerne una
            // sola lasciava la nota selezionabile passando per l'altra — è il difetto che il
            // commento della Coda 124 in `PagamentoFornitoreController` aveva già dovuto scrivere
            // una volta, e che è tornato identico qui.
            ->whereNotIn('id', static::idNoteNateDaStorno($condominioId))
            ->orderBy('data_scadenza')
            ->get();
    }

    /**
     * Verifica la capienza del conto prima del pagamento.
     *
     * Check UX (non un constraint hard): il saldo è un aggregato derivato,
     * non un lock di riga. Non usare lockForUpdate() qui — sarebbe over-engineering.
     * La fonte di verità è il giornale (righe_scritture), non una colonna saldo.
     *
     * @return array{ok, saldo_attuale_cents, saldo_dopo_cents, scopertura_cents}
     */
    public function verificaCapienza(int $contoId, int $importoCents): array
    {
        $saldo = $this->saldoCorrente($contoId);
        $dopoPagamento = $saldo - $importoCents;

        return [
            'ok' => $dopoPagamento >= 0,
            'saldo_attuale_cents' => $saldo,
            'saldo_dopo_cents' => $dopoPagamento,
            'scopertura_cents' => $dopoPagamento < 0 ? abs($dopoPagamento) : 0,
        ];
    }

    // ════════════════════════════════════════════════════════════════════════
    // METODI PRIVATI
    // ════════════════════════════════════════════════════════════════════════

    /**
     * Validazioni cross-field eseguite DOPO il lock pessimistico.
     * Tutte le eccezioni di dominio vengono lanciate qui.
     * ricalcolaStatoFattura() non lancia mai — questa è l'unica sede di blocco.
     */
    private function validaInput(array $data, Collection $fatture): void
    {
        // 1. Esercizio SCRITTURA aperto (paradigma ledger-centric).
        //    NON controllare l'esercizio della fattura: una fattura di competenza 2025
        //    può essere pagata nel 2026 anche se il 2025 è chiuso.
        $esercizio = Esercizio::findOrFail($data['esercizio_id']);
        if ($this->isEsercizioClosed($esercizio)) {
            throw new FiscalYearClosedException(
                "Impossibile registrare pagamenti nell'esercizio chiuso '{$esercizio->nome}'. ".
                'Selezionare un esercizio aperto.'
            );
        }

        // 2. Coerenza allocazioni: tutti stesso fornitore e condominio
        $fornitoriDistinti = $fatture->pluck('fornitore_id')->unique();
        $condominioDistinti = $fatture->pluck('condominio_id')->unique();

        if ($fornitoriDistinti->count() > 1 || $condominioDistinti->count() > 1) {
            throw new AllocazioniInconsistentiException(
                'Tutte le fatture di un pagamento devono appartenere allo stesso fornitore e condominio.'
            );
        }

        if ((int) $fornitoriDistinti->first() !== (int) $data['fornitore_id']) {
            throw new AllocazioniInconsistentiException(
                'Il fornitore delle fatture selezionate non corrisponde al fornitore del pagamento.'
            );
        }

        // 2-bis. Nessuna nota da storno fra le allocazioni.
        //
        // ⚠️ **Coda 124, seconda linea di difesa.** La schermata non la offre più —
        // `pendenze()` la esclude alla fonte — ma questa validazione gira su
        // QUALUNQUE richiesta arrivi a `registraPagamento()`, costruita a mano o no.
        // Se domani un altro elenco dimenticasse il filtro, il denaro si ferma qui e
        // non a database.
        // ⚠️ **Coda 133**: `eNataDaStorno()` riconosce anche le note generate PRIMA della
        // correzione della Coda 124, che la chiave `nota_storno` non ce l'hanno — dal legame
        // `stornata_da_id` che la fattura originale porta da sempre. Nessuna migrazione.
        $noteStorno = $fatture->filter(fn (FatturaPassiva $f) => $f->eNataDaStorno());
        if ($noteStorno->isNotEmpty()) {
            throw new NotaStornoNonCompensabileException(
                'Le seguenti note di credito sono state generate da uno storno e non sono compensabili: '.
                $noteStorno->pluck('numero_documento')->implode(', ')
            );
        }

        // 3. Tutte le fatture devono essere approvate
        $nonApprovate = $fatture->where('stato_approvazione', '!=', 'approvata');
        if ($nonApprovate->isNotEmpty()) {
            throw new FatturaNonApprovataException(
                'Le seguenti fatture non sono ancora approvate: '.
                $nonApprovate->pluck('numero_documento')->implode(', ')
            );
        }

        // 3-bis. Il bonifico parlante di una fattura con la ritenuta si ferma (Coda 754 (2), decisione 696): prima del controllo
        //        dell'eccedenza, perché l'importo pieno che l'amministratore crede di pagare supera il netto della fattura, e il rifiuto
        //        dell'eccedenza direbbe un'altra cosa.
        $this->rifiutaBonificoParlanteSuFattureConRitenuta($data['allocazioni'], $fatture, (bool) ($data['bonifico_parlante'] ?? false));

        // 4. Overpayment check per ogni fattura coinvolta
        $allowOverpayment = (bool) ($data['allow_overpayment'] ?? false);

        foreach ($fatture as $fattura) {
            $allocatoProposto = collect($data['allocazioni'])
                ->where('fattura_id', $fattura->id)
                ->sum('importo_allocato_cents');

            $residuo = $fattura->residuo;

            // ⚠️ **Qui c'era `abs($residuo)`, ed era la seconda metà del difetto della coda ㉘.**
            // Era stato aggiunto per le note di credito, il cui residuo risultava negativo: ma il
            // negativo non era la loro condizione normale, era il segno di un accessor che
            // sottraeva l'allocato da un netto negativo. Il valore assoluto nascondeva il difetto e
            // insieme **lo faceva passare**: una nota da € 2.440,00 già compensata per la metà
            // dichiarava € 3.660,00 di credito, e questa riga li lasciava consumare.
            //
            // Dalla beta.67 il residuo è già una magnitudo per tutti e due i tipi di documento, e
            // un negativo significa allocato più del dovuto — quindi va confrontato com'è.
            if (abs($allocatoProposto) > $residuo && ! $allowOverpayment) {
                throw new OverpaymentException(
                    sprintf(
                        'Overpayment su fattura %s (id %d): si alloca € %s ma il residuo è € %s.',
                        $fattura->numero_documento ?? "#{$fattura->id}",
                        $fattura->id,
                        number_format($allocatoProposto / 100, 2, ',', '.'),
                        number_format($residuo / 100, 2, ',', '.')
                    ),
                    allocatoCents: (int) $allocatoProposto,
                    residuoCents: (int) $residuo,
                    numFattura: $fattura->numero_documento ?? "#{$fattura->id}",
                );
            }
        }

        // 4-bis. Una nota senza la ritenuta compensata con una fattura con la ritenuta dello stesso fornitore: il pagamento si ferma con le cifre,
        //        finché l'amministratore non scrive perché la paga così («Paga comunque»).
        if (! self::motivoScritto($data['motivo_nota_senza_ritenuta'] ?? null)) {
            $cifre = $this->cifreDellaNotaSenzaRitenuta($data['allocazioni'], $fatture);
            if ($cifre !== null) {
                throw new NotaSenzaRitenutaCompensataException(sprintf(
                    'La nota di credito %s non ha la ritenuta e la stai compensando con una fattura che ce l\'ha: il fornitore riceverebbe € %s in meno.',
                    implode(', ', array_column($cifre['note'], 'numero')),
                    number_format($cifre['in_meno_cents'] / 100, 2, ',', '.')
                ), $cifre);
            }
        }

        // 5. Antiriciclaggio (D.Lgs. 231/2007): contanti ≥ 5.000€ vietati. In contanti è il metodo «Contanti» o la cassa dei contanti: con «Bonifico»
        //    dalla cassa dei contanti il denaro esce lo stesso in contanti. Sotto il limite il pagamento di una fattura in contanti chiede il motivo.
        if (self::eInContanti($data['metodo_pagamento'], (int) $data['conto_corrente_id'])) {
            $totalePagamentoCash = collect($data['allocazioni'])
                ->where('tipo', TipoAllocazioneFattura::PAGAMENTO->value)
                ->sum('importo_allocato_cents');

            $this->verificaLimiteContanti((int) $totalePagamentoCash);
            $this->chiediIlMotivoDeiContanti(
                $data['motivo_contanti'] ?? null,
                (int) $totalePagamentoCash,
                $fatture->filter(fn (FatturaPassiva $f) => collect($data['allocazioni'])
                    ->where('tipo', TipoAllocazioneFattura::PAGAMENTO->value)->pluck('fattura_id')->map(fn ($id) => (int) $id)->contains((int) $f->id)),
                (int) $data['fornitore_id'],
                $data['metodo_pagamento'] !== MetodoPagamento::CONTANTI->value,
            );
        }

        // 6. Capienza conto (bloccante senza override esplicito)
        if (! ($data['allow_overdraft'] ?? false)) {
            $totaleCassa = collect($data['allocazioni'])
                ->where('tipo', TipoAllocazioneFattura::PAGAMENTO->value)
                ->sum('importo_allocato_cents') + (int) ($data['importo_commissioni_cents'] ?? 0);

            $capienza = $this->verificaCapienza((int) $data['conto_corrente_id'], $totaleCassa);
            if (! $capienza['ok']) {
                throw new InsufficientFundsException(
                    sprintf(
                        'Saldo conto insufficiente: disponibile € %s, necessario € %s (scopertura € %s). '.
                        'Usare allow_overdraft per procedere.',
                        number_format($capienza['saldo_attuale_cents'] / 100, 2, ',', '.'),
                        number_format($totaleCassa / 100, 2, ',', '.'),
                        number_format($capienza['scopertura_cents'] / 100, 2, ',', '.')
                    ),
                    saldoCents: (int) $capienza['saldo_attuale_cents'],
                    necessarioCents: (int) $totaleCassa,
                    scoperturaCents: (int) $capienza['scopertura_cents'],
                );
            }
        }

        // 7. Sentinella Anti-Frode IBAN
        //    Confronta l'IBAN inserito con quello in anagrafica fornitore.
        //    Se differiscono, richiede conferma esplicita prima di procedere.
        $this->controllaIbanDelFornitore($data['iban_beneficiario'] ?? null, (int) $data['fornitore_id'], (bool) ($data['iban_confermato_manualmente'] ?? false));

        // 8. Duplicate detection MVP (warning, non blocco hard)
        //    Regola v1.9.1: stessa fattura + stesso importo + stesso tipo + entro 24h.
        //    Score completo (CRO/TRN, 7gg, IBAN+importo) rimandato a v1.16 Treasury.
        if (! ($data['conferma_duplicato_verificato'] ?? false)) {
            $this->rilevaDuplicato($data);
        }
    }

    /**
     * Antiriciclaggio (D.Lgs. 231/2007): un pagamento in contanti da € 5.000,00 compresi in su è vietato. Un solo controllo e un solo messaggio per la
     * registrazione (`validaInput`) e per la modifica (`aggiornaPagamento`).
     *
     * @param  int  $importoCents  L'importo pagato in contanti, in centesimi.
     *
     * @throws IllegalCashAmountException
     */
    private function verificaLimiteContanti(int $importoCents): void
    {
        if ($importoCents >= self::LIMITE_CONTANTI_CENTS) {
            throw new IllegalCashAmountException(
                sprintf(
                    'Pagamento in contanti di € %s non consentito: è pari o superiore al limite di € 5.000,00 '.
                    '(D.Lgs. 231/2007 antiriciclaggio).',
                    number_format($importoCents / 100, 2, ',', '.')
                )
            );
        }
    }

    /**
     * Il pagamento è in contanti se il metodo è «Contanti» o se esce dalla cassa dei contanti: con «Bonifico» o «Assegno» dalla cassa dei contanti il
     * denaro esce lo stesso in contanti. Il limite e il motivo guardano tutti e due.
     */
    public static function eInContanti(string|MetodoPagamento $metodo, int $contoId): bool
    {
        $metodo = $metodo instanceof MetodoPagamento ? $metodo->value : $metodo;
        if ($metodo === MetodoPagamento::CONTANTI->value) {
            return true;
        }

        return Cassa::where('conto_contabile_id', $contoId)->value('tipo') === 'contanti';
    }

    /** Un motivo vale se, tolti gli spazi, ha almeno tre caratteri: il campo della finestra lo chiede così. */
    private static function motivoScritto(?string $motivo): bool
    {
        return mb_strlen(trim((string) $motivo)) >= 3;
    }

    /**
     * Le note del pagamento: il motivo dello scoperto o dell'eccedenza com'è, poi quello dei contanti e quello della nota senza ritenuta, ognuno sulla
     * sua riga e con il suo nome. Nessuno copre l'altro; senza nessuno, niente.
     */
    public static function noteDelPagamento(?string $altre, ?string $contanti, ?string $notaSenzaRitenuta): ?string
    {
        $righe = array_values(array_filter([
            trim((string) $altre),
            self::motivoScritto($contanti) ? self::PREFISSO_CONTANTI.trim((string) $contanti) : '',
            self::motivoScritto($notaSenzaRitenuta) ? self::PREFISSO_NOTA_SENZA_RITENUTA.trim((string) $notaSenzaRitenuta) : '',
        ], fn (string $r) => $r !== ''));

        return $righe === [] ? null : implode("\n", $righe);
    }

    /**
     * Le note della modifica con le righe dei motivi che le note di prima avevano e quelle nuove non hanno più: la riga dei contanti se il pagamento
     * resta in contanti, la riga della nota senza ritenuta sempre. Chi svuota o riscrive la casella delle note non toglie il motivo.
     */
    private static function conIMotiviGiaScritti(?string $nuove, ?string $prima, bool $restaInContanti): ?string
    {
        $righe = preg_split('/\R/u', trim((string) $nuove)) ?: [];
        $presenti = array_map('trim', $righe);
        foreach (preg_split('/\R/u', (string) $prima) ?: [] as $riga) {
            $riga = trim($riga);
            $tiene = ($restaInContanti && str_starts_with($riga, self::PREFISSO_CONTANTI)) || str_starts_with($riga, self::PREFISSO_NOTA_SENZA_RITENUTA);
            if ($tiene && ! in_array($riga, $presenti, true)) {
                $righe[] = $riga;
                $presenti[] = $riga;
            }
        }
        $testo = trim(implode("\n", array_filter($righe, fn ($r) => trim($r) !== '')));

        return $testo === '' ? null : $testo;
    }

    /**
     * Sotto il limite, il pagamento di una fattura in contanti chiede il motivo scritto: senza, si ferma con le cifre della finestra.
     *
     * @param  Collection<int, FatturaPassiva>  $fatturePagate  le fatture pagate dal conto (le righe «pagamento»)
     *
     * @throws PagamentoInContantiSenzaMotivoException
     */
    private function chiediIlMotivoDeiContanti(?string $motivo, int $importoCents, Collection $fatturePagate, int $fornitoreId, bool $dallaCassa): void
    {
        if (self::motivoScritto($motivo)) {
            return;
        }

        $documenti = $fatturePagate->sortBy('id')->values()
            ->map(fn (FatturaPassiva $f) => 'n. '.($f->numero_documento ?? '#'.$f->id).($f->data_documento ? ' del '.$f->data_documento->format('d/m/Y') : ''))
            ->all();
        $frase = ($fatturePagate->count() === 1 ? 'fattura ' : 'fatture ').implode(', ', $documenti);

        throw new PagamentoInContantiSenzaMotivoException(
            sprintf('Pagamento in contanti di € %s: scrivi il motivo per cui non paghi dal conto del condominio.', number_format($importoCents / 100, 2, ',', '.')),
            importoCents: $importoCents,
            fornitore: (string) (Fornitore::find($fornitoreId)?->ragione_sociale ?? ''),
            documenti: $frase,
            dallaCassa: $dallaCassa,
        );
    }

    /**
     * Le cifre di una nota di credito senza la ritenuta compensata con una fattura con la ritenuta dello stesso fornitore, così com'è e con la nota con
     * la sua ritenuta; `null` se il pagamento non ne compensa nessuna.
     *
     * Il pagamento trattiene la ritenuta solo sulla quota che esce dal conto (`ritenutaDellaQuota`): la parte della fattura coperta da una nota senza
     * ritenuta lascia la sua ritenuta sui debiti verso l'Erario, e il fornitore riceve meno. La ritenuta che la nota avrebbe è quella della fattura
     * sull'imponibile della nota (la stessa aliquota e la stessa base); la nota usata in parte porta la sua parte. Con la nota corretta il credito vale
     * meno di quella ritenuta: il bonifico cresce di tanto, e la ritenuta del pagamento con lui. Ciò che resta sull'Erario si legge come la situazione
     * patrimoniale legge le compensazioni già fatte: la ritenuta della fattura meno quella della quota che non è coperta dalla nota.
     *
     * @param  array  $allocazioni  [{fattura_id, tipo, importo_allocato_cents}]
     * @param  Collection<int, FatturaPassiva>  $fatture  indicizzata per id
     */
    public function cifreDellaNotaSenzaRitenuta(array $allocazioni, Collection $fatture): ?array
    {
        $allocato = fn (int $id, string $tipo) => (int) collect($allocazioni)
            ->filter(fn ($a) => (int) $a['fattura_id'] === $id && ($a['tipo'] ?? null) === $tipo)->sum('importo_allocato_cents');
        $compensazione = TipoAllocazioneFattura::COMPENSAZIONE->value;

        $fattureConRitenuta = $fatture->filter(fn (FatturaPassiva $f) => $f->tipo_documento !== 'nota_credito'
            && (int) $f->importo_ritenuta > 0 && (int) $f->netto_a_pagare > 0 && $allocato((int) $f->id, $compensazione) > 0)->sortBy('id')->values();
        $noteSenza = $fatture->filter(fn (FatturaPassiva $f) => $f->tipo_documento === 'nota_credito'
            && (int) $f->importo_ritenuta === 0 && $allocato((int) $f->id, $compensazione) > 0)->sortBy('id')->values();
        if ($fattureConRitenuta->isEmpty() || $noteSenza->isEmpty()) {
            return null;
        }

        // La parte delle fatture con la ritenuta coperta dalle note senza: al più quanto quelle note danno.
        $suFatture = $fattureConRitenuta->mapWithKeys(fn (FatturaPassiva $f) => [(int) $f->id => $allocato((int) $f->id, $compensazione)])->all();
        $dalleNote = (int) $noteSenza->sum(fn (FatturaPassiva $n) => $allocato((int) $n->id, $compensazione));
        $coperto = min((int) array_sum($suFatture), $dalleNote);

        // La ritenuta che le note avrebbero, per la parte usata qui, con l'aliquota e la base delle fatture.
        $ritenutaFatture = (int) $fattureConRitenuta->sum('importo_ritenuta');
        $imponibileFatture = (int) $fattureConRitenuta->sum(fn (FatturaPassiva $f) => abs((int) $f->importo_imponibile));
        $ritenutaNote = 0;
        foreach ($noteSenza as $n) {
            $intera = $imponibileFatture > 0 ? (int) round(abs((int) $n->importo_imponibile) * $ritenutaFatture / $imponibileFatture) : 0;
            $totale = abs((int) $n->totale_documento);
            $ritenutaNote += $totale > 0 ? (int) round($intera * min($allocato((int) $n->id, $compensazione) / $totale, 1)) : 0;
        }
        $inMeno = $dalleNote > 0 ? (int) round($ritenutaNote * $coperto / $dalleNote) : 0;

        // Per fattura: la parte coperta dalle note senza ritenuta, e di quanto cresce il bonifico con la nota corretta (in proporzione, il resto all'ultima).
        $quote = [];
        $restoCoperto = $coperto;
        $restoInMeno = $inMeno;
        $totaleSuFatture = max(1, (int) array_sum($suFatture));
        foreach ($fattureConRitenuta as $i => $f) {
            $ultima = $i === $fattureConRitenuta->count() - 1;
            $c = $ultima ? $restoCoperto : (int) round($coperto * $suFatture[(int) $f->id] / $totaleSuFatture);
            $d = $ultima ? $restoInMeno : (int) round($inMeno * $suFatture[(int) $f->id] / $totaleSuFatture);
            $restoCoperto -= $c;
            $restoInMeno -= $d;
            $quote[(int) $f->id] = ['coperto' => $c, 'in_meno' => $d];
        }

        $corrette = collect($allocazioni)->map(function ($a) use ($quote, $compensazione) {
            $id = (int) $a['fattura_id'];
            if (isset($quote[$id]) && ($a['tipo'] ?? null) === $compensazione) {
                $a['importo_allocato_cents'] = (int) $a['importo_allocato_cents'] - $quote[$id]['in_meno'];
            }

            return $a;
        })->all();
        foreach ($quote as $id => $q) {
            $corrette[] = ['fattura_id' => $id, 'tipo' => TipoAllocazioneFattura::PAGAMENTO->value, 'importo_allocato_cents' => $q['in_meno']];
        }

        $erario = 0;
        $erarioCorretto = 0;
        foreach ($fattureConRitenuta as $f) {
            $r = (int) $f->importo_ritenuta;
            $netto = (int) $f->netto_a_pagare;
            $q = $quote[(int) $f->id];
            $erario += $r - self::ritenutaDellaQuota($r, $netto, max(0, $netto - $q['coperto']));
            $erarioCorretto += $r - self::ritenutaDellaQuota($r, $netto, max(0, $netto - ($q['coperto'] - $q['in_meno'])));
        }
        $erarioCorretto = max(0, $erarioCorretto - $inMeno);

        $bonifico = (int) collect($allocazioni)->where('tipo', TipoAllocazioneFattura::PAGAMENTO->value)->sum('importo_allocato_cents');
        $servizioFatture = app(FatturaPassivaService::class);

        return [
            'fornitore' => (string) (Fornitore::find($fattureConRitenuta->first()->fornitore_id)?->ragione_sociale ?? ''),
            'fatture' => $fattureConRitenuta->map(fn (FatturaPassiva $f) => [
                'numero' => (string) ($f->numero_documento ?? '#'.$f->id), 'totale_cents' => abs((int) $f->totale_documento), 'ritenuta_cents' => (int) $f->importo_ritenuta,
            ])->all(),
            'note' => $noteSenza->map(function (FatturaPassiva $n) use ($servizioFatture) {
                $blocco = $servizioFatture->motivoBloccoModifica($n);

                return ['id' => (int) $n->id, 'numero' => (string) ($n->numero_documento ?? '#'.$n->id), 'totale_cents' => abs((int) $n->totale_documento),
                    'modificabile' => $blocco === null, 'motivo_blocco' => $blocco];
            })->all(),
            'bonifico_cents' => $bonifico,
            'bonifico_corretto_cents' => $bonifico + $inMeno,
            'ritenuta_cents' => $this->calcolaRitenutaProQuota($allocazioni, $fatture),
            'ritenuta_corretta_cents' => $this->calcolaRitenutaProQuota($corrette, $fatture),
            'erario_cents' => $erario,
            'erario_corretto_cents' => $erarioCorretto,
            'in_meno_cents' => $inMeno,
        ];
    }

    /**
     * Calcola i totali aggregati necessari per costruire la partita doppia.
     *
     * Classificazione per tipo_documento della fattura puntata:
     *   - 'fattura'       → va in totaleSuFatture (debito da chiudere)
     *   - 'nota_credito'  → va in totaleSuNC (credito da consumare)
     *
     * @return array{totalePagamento, totaleSuFatture, totaleSuNC, uscitaCassa, commissioni}
     */
    private function calcolaImporti(array $allocazioni, Collection $fatture, int $commissioni): array
    {
        $totalePagamento = 0;
        $totaleSuFatture = 0;
        $totaleSuNC = 0;

        foreach ($allocazioni as $alloc) {
            $fattura = $fatture[(int) $alloc['fattura_id']];
            $importo = (int) $alloc['importo_allocato_cents'];

            if ($alloc['tipo'] === TipoAllocazioneFattura::PAGAMENTO->value) {
                $totalePagamento += $importo;
            }

            if (($fattura->tipo_documento ?? 'fattura') === 'nota_credito') {
                $totaleSuNC += $importo;
            } else {
                $totaleSuFatture += $importo;
            }
        }

        // uscitaCassa = solo i pagamenti tipo='pagamento' + commissioni.
        // Le compensazioni non escono dalla cassa (si "annullano" tra FT e NC).
        $uscitaCassa = $totalePagamento + $commissioni;

        return compact(
            'totalePagamento',
            'totaleSuFatture',
            'totaleSuNC',
            'uscitaCassa',
            'commissioni'
        );
    }

    /**
     * Rileva possibili pagamenti duplicati (MVP: stessa fattura + stesso importo + 24h).
     * Lancia PossibilePagamentoDuplicatoException che la UI deve presentare come warning
     * con pulsante di conferma (non come errore bloccante definitivo).
     */
    private function rilevaDuplicato(array $data): void
    {
        $cutoff = now()->subHours(24);

        foreach ($data['allocazioni'] as $alloc) {
            // Il pagamento stornato non conta: dopo lo storno lo stesso importo si rifà senza la domanda del duplicato.
            $isDuplicate = FatturaScrittura::where('fattura_passiva_id', (int) $alloc['fattura_id'])
                ->where('importo_allocato', (int) $alloc['importo_allocato_cents'])
                ->where('tipo', $alloc['tipo'])
                ->where('created_at', '>=', $cutoff)
                ->whereNotIn('scrittura_contabile_id', PagamentoFornitore::query()->where('stato', StatoPagamentoFornitore::STORNATO->value)->select('scrittura_contabile_id'))
                ->exists();

            if ($isDuplicate) {
                $numero = FatturaPassiva::whereKey((int) $alloc['fattura_id'])->value('numero_documento') ?? '#'.$alloc['fattura_id'];

                throw new PossibilePagamentoDuplicatoException(sprintf(
                    'Sulla fattura n. %s c\'è già un pagamento di %s registrato nelle ultime 24 ore. Se è un pagamento diverso, conferma.',
                    $numero,
                    \App\Helpers\MoneyHelper::format((int) $alloc['importo_allocato_cents']),
                ));
            }
        }
    }

    /**
     * Deriva il gestione_id dalla scrittura di competenza delle fatture.
     *
     * fatture_passive NON ha gestione_id come colonna. Lo si ricava dalla prima
     * scrittura collegata (tipo='competenza') — pattern identico a StornoFatturaController.
     * Tutte le fatture del batch devono condividere la stessa gestione.
     *
     * @throws AllocazioniInconsistentiException se le fatture appartengono a gestioni diverse
     */
    private function deriveGestioneId(Collection $fatture): int
    {
        $gestioneIds = $fatture->map(function (FatturaPassiva $fattura) {
            return $fattura->scritture()->first()?->gestione_id;
        })->filter()->unique();

        if ($gestioneIds->isEmpty()) {
            throw new AllocazioniInconsistentiException(
                'Impossibile determinare la gestione contabile delle fatture selezionate. '.
                'Verificare che le fatture abbiano scritture di competenza collegate.'
            );
        }

        if ($gestioneIds->count() > 1) {
            throw new AllocazioniInconsistentiException(
                "Le fatture selezionate appartengono a gestioni diverse ({$gestioneIds->implode(', ')}). ".
                'Un pagamento può coprire solo fatture della stessa gestione.'
            );
        }

        return (int) $gestioneIds->first();
    }

    /**
     * Trova un conto di sistema per ruolo nel condominio specificato.
     * Tutti i ruoli necessari sono garantiti da CondominioService::ensureDefaultConti().
     *
     * @throws \RuntimeException se il conto non è trovato (configurazione mancante)
     */
    /**
     * La ritenuta d'acconto che compete a questo pagamento, calcolata dalle fatture allocate.
     *
     * È una funzione pura delle allocazioni: per ogni fattura pagata, la sua ritenuta
     * ridotta in proporzione alla quota di netto che si sta pagando. Le allocazioni di tipo
     * diverso da PAGAMENTO (le note di credito in netting) non generano ritenuta.
     *
     * Il rapporto è calcolato sul `netto_a_pagare` perché è quello l'importo che il
     * pagamento sta consumando: la ritenuta è già stata scomputata da lì.
     *
     * @param  array<int,array<string,mixed>>  $allocazioni
     * @param  \Illuminate\Support\Collection<int,FatturaPassiva>  $fatture  indicizzata per id
     */
    /**
     * La ritenuta pro-quota di un pagamento già registrato, ricostruita dalle sue allocazioni.
     *
     * Serve in **modifica**, e per un caso solo: togliere la spunta al bonifico parlante. Il
     * valore salvato è zero — l'aveva azzerato la spunta — quindi non c'è niente da cui
     * ripartire, e va ricalcolato dalle fatture. Le allocazioni sono immutabili in modifica,
     * perciò il risultato è lo stesso che si sarebbe ottenuto alla registrazione.
     */
    private function ritenutaProQuotaDelPagamento(ScritturaContabile $scrittura): int
    {
        return $this->calcolaRitenutaProQuota($this->allocazioniDelPagamento($scrittura), $scrittura->fatture->keyBy('id'));
    }

    /**
     * Le allocazioni di un pagamento già registrato, nella forma che arriva dalle Request (il tipo come stringa).
     *
     * `FatturaScrittura` casta `tipo` a enum, mentre `calcolaRitenutaProQuota()` riceve dalle Request un array con la stringa. Passare
     * l'enum così com'è farebbe fallire il confronto in silenzio, scartando ogni allocazione e restituendo zero: è lo stesso inciampo
     * enum-contro-stringa già pagato altrove, e qui costerebbe una ritenuta persa.
     *
     * @return list<array{tipo: string, fattura_id: int, importo_allocato_cents: int}>
     */
    private function allocazioniDelPagamento(ScritturaContabile $scrittura): array
    {
        $scrittura->loadMissing('fatture');

        return $scrittura->fatture
            ->map(fn ($f) => [
                'tipo' => $f->pivot->tipo instanceof \BackedEnum
                    ? $f->pivot->tipo->value
                    : (string) $f->pivot->tipo,
                'fattura_id' => (int) $f->id,
                'importo_allocato_cents' => (int) $f->pivot->importo_allocato,
            ])
            ->values()
            ->all();
    }

    private function calcolaRitenutaProQuota(array $allocazioni, $fatture, bool $bonificoParlante = false): int
    {
        // Bonifico parlante: la ritenuta la opera la banca, il condominio non applica la
        // propria. Il controllo sta QUI dentro e non nei chiamanti perché la domanda a cui
        // questo metodo risponde è «quanto trattiene il condominio», e la risposta con il
        // bonifico parlante è zero: lasciarlo fuori significherebbe che ogni nuovo chiamante
        // debba ricordarselo, e il primo che se ne dimentica riapre il doppio prelievo.
        //
        // Zero, però, solo per fatture senza la ritenuta (Coda 754 (2)): una fattura con la ritenuta l'ha già scritta su «Debiti
        // v/Erario» alla registrazione, e un pagamento che la mettesse a zero la lascerebbe lì senza che nessun F24 la versi. Il
        // rifiuto scatta prima, in `validaInput()` e in `aggiornaPagamento()`; qui è la seconda linea, per un chiamante nuovo.
        if ($bonificoParlante) {
            $this->rifiutaBonificoParlanteSuFattureConRitenuta($allocazioni, $fatture, true);

            return 0;
        }

        $totale = 0;

        foreach ($allocazioni as $alloc) {
            if ($alloc['tipo'] !== TipoAllocazioneFattura::PAGAMENTO->value) {
                continue;
            }

            $fattura = $fatture[(int) $alloc['fattura_id']];

            if (($fattura->importo_ritenuta ?? 0) <= 0 || ($fattura->netto_a_pagare ?? 0) <= 0) {
                continue;
            }

            $totale += self::ritenutaDellaQuota((int) $fattura->importo_ritenuta, (int) $fattura->netto_a_pagare, (int) $alloc['importo_allocato_cents']);
        }

        return $totale;
    }

    /**
     * Il bonifico parlante di una fattura registrata con la ritenuta si ferma (Coda 754 (2), decisione 696: «Fermarsi e dirlo»).
     *
     * La ritenuta si decide in un posto solo, la fattura: una fattura con la ritenuta l'ha scritta su «Debiti v/Erario» alla
     * registrazione e chiede al fornitore il netto. Con il bonifico parlante la ritenuta la opera la banca: si toglie prima dalla
     * fattura (Modifica, motivo «Bonifico parlante», o storno e nuova registrazione per una pregressa), poi esce l'importo pieno. Le
     * fatture che contano sono quelle pagate dal conto (righe «pagamento»): sono quelle su cui `calcolaRitenutaProQuota()` trattiene.
     *
     * @param  array  $allocazioni  [{fattura_id, tipo, importo_allocato_cents}]
     * @param  \Illuminate\Support\Collection<int,FatturaPassiva>  $fatture  indicizzata per id
     *
     * @throws BonificoParlanteConRitenutaException
     */
    private function rifiutaBonificoParlanteSuFattureConRitenuta(array $allocazioni, $fatture, bool $bonificoParlante): void
    {
        if (! $bonificoParlante) {
            return;
        }

        $conRitenuta = collect($allocazioni)
            ->filter(fn ($a) => ($a['tipo'] ?? null) === TipoAllocazioneFattura::PAGAMENTO->value)
            ->pluck('fattura_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->map(fn (int $id) => $fatture[$id] ?? null)
            ->filter(fn (?FatturaPassiva $f) => $f !== null && (int) ($f->importo_ritenuta ?? 0) > 0 && (int) ($f->netto_a_pagare ?? 0) > 0)
            ->sortBy('id')
            ->values();

        if ($conRitenuta->isEmpty()) {
            return;
        }

        $fornitore = Fornitore::find($conRitenuta->first()->fornitore_id)?->ragione_sociale ?? 'questo fornitore';

        throw BonificoParlanteConRitenutaException::perLeFatture($conRitenuta, $fornitore);
    }

    /**
     * La parte della ritenuta di una fattura che segue una quota pagata: la ritenuta per la quota pagata sul netto, mai oltre l'intera. La stessa
     * regola per la ritenuta di un pagamento e per la ritenuta versata di una fattura alla data (`PagatoAllaData`).
     */
    public static function ritenutaDellaQuota(int $ritenuta, int $nettoAPagare, int $allocato): int
    {
        if ($ritenuta <= 0 || $nettoAPagare <= 0) {
            return 0;
        }

        return (int) round($ritenuta * min($allocato / $nettoAPagare, 1));
    }

    /**
     * Rifiuta un importo di ritenuta che non coincide con quello dovuto.
     *
     * `null` significa «non dichiarato» ed è legittimo: il chiamante si affida al calcolo.
     * Un valore presente viene confrontato **esattamente**, senza tolleranza: entrambi i
     * numeri sono centesimi interi prodotti dallo stesso arrotondamento, quindi una
     * differenza di un centesimo non è rumore ma un calcolo diverso — cioè esattamente
     * ciò che va intercettato.
     *
     * Un override manuale motivato sarebbe un'altra cosa, e oggi non esiste: sta fra le
     * richieste non pianificate della roadmap.
     */
    private function verificaCoerenzaRitenuta(?int $dichiarato, int $dovuto, bool $ritenutaRideterminata = false): void
    {
        // Quando il server ha ri-determinato la ritenuta, il confronto non si fa — e non è
        // un'indulgenza. Il valore dichiarato arriva da un form compilato **prima** della
        // scelta sul bonifico parlante: la schermata di modifica rimanda la ritenuta già
        // salvata, quindi è per costruzione quella vecchia. Vale in entrambi i versi, ed è
        // la parte che sfugge: spuntando il flag il form dichiara la ritenuta della fattura
        // mentre il dovuto è zero, togliendolo dichiara zero mentre il dovuto è tornato
        // quello della fattura. Senza questa riga la guardia bloccherebbe il salvataggio
        // corretto, e l'amministratore vedrebbe un errore incomprensibile dopo aver toccato
        // una casella.
        //
        // Fuori da questo caso la guardia resta stretta: il valore in ingresso serve solo a
        // essere confrontato, non a fare override.
        if ($ritenutaRideterminata) {
            return;
        }

        if ($dichiarato === null || $dichiarato === $dovuto) {
            return;
        }

        throw new RitenutaIncoerenteException(sprintf(
            'La ritenuta indicata (€ %s) non corrisponde a quella dovuta sulle fatture allocate (€ %s). '.
            'La ritenuta discende dalle fatture pagate e dalla quota pagata di ciascuna: non va inviata a mano.',
            number_format($dichiarato / 100, 2, ',', '.'),
            number_format($dovuto / 100, 2, ',', '.')
        ));
    }

    private function trovaConto(int $condominioId, string $ruolo): ContoContabile
    {
        $conto = ContoContabile::where('condominio_id', $condominioId)
            ->where('ruolo', $ruolo)
            ->where('attivo', true)
            ->whereNull('deleted_at')
            ->first();

        if (! $conto) {
            throw new \RuntimeException(
                "Conto di sistema '{$ruolo}' non trovato per condominio #{$condominioId}. ".
                'Eseguire CondominioService::ensureDefaultConti() per creare i conti mancanti.'
            );
        }

        return $conto;
    }

    /**
     * Calcola il saldo corrente di un conto aggregando le righe del giornale.
     * Per i conti ATTIVO (banca, cassa): saldo = DARE − AVERE.
     * Esclude le scritture soft-deleted (annullate).
     */
    private function saldoCorrente(int $contoId): int
    {
        return app(SaldoCassaService::class)->saldoPerContoContabile($contoId);
    }

    /**
     * Trova l'esercizio corrente aperto per un condominio.
     * Usato per lo storno cross-esercizio (Variante B1).
     */
    private function trovaEsercizioCorrenteAperto(int $condominioId): Esercizio
    {
        $esercizio = Esercizio::where('condominio_id', $condominioId)
            ->whereIn('stato', Esercizio::SCRIVIBILI)
            ->orderBy('data_fine', 'desc')
            ->first();

        if (! $esercizio) {
            throw new NessunEsercizioApertoException(
                "Nessun esercizio aperto trovato per il condominio #{$condominioId}. ".
                'Impossibile registrare lo storno cross-esercizio.'
            );
        }

        return $esercizio;
    }

    /**
     * Determina se un esercizio è chiuso.
     * Implementato come metodo dedicato per facilitare un futuro refactor
     * se `stato` venisse sostituito da un Backed Enum su Esercizio.
     */
    private function isEsercizioClosed(Esercizio $esercizio): bool
    {
        return $esercizio->chiusoAllaScrittura();
    }

    /**
     * Verifica se una QueryException è una violazione UNIQUE su idempotency_key.
     * Necessario per distinguere il race condition idempotency (replay sicuro)
     * da altri errori di integrità DB (da rilanciare).
     */
    private function isIdempotencyKeyViolation(QueryException $e, ?string $key): bool
    {
        if (! $key) {
            return false;
        }

        $msg = $e->getMessage();

        // MySQL: errno 1062 = Duplicate entry for key
        // SQLite: SQLSTATE 23000, messaggio contiene 'UNIQUE constraint failed'
        $isDuplicate = ($e->errorInfo[1] ?? null) === 1062
            || ($e->errorInfo[0] ?? null) === '23000';

        return $isDuplicate && str_contains($msg, 'idempotency_key');
    }

    /**
     * Costruisce lo snapshot immutabile dell'anagrafica fornitore al momento del pagamento.
     * schema_version=1 permette evoluzioni future (v2 in v1.12 con DNA Fiscale completo)
     * senza migrazione distruttiva degli snapshot storici esistenti.
     */
    private function costruisciSnapshot(Fornitore $fornitore): array
    {
        return [
            'schema_version' => 2,
            'snapshot_at' => now()->toIso8601String(),
            'ragione_sociale' => $fornitore->ragione_sociale,
            'partita_iva' => $fornitore->partita_iva,
            'codice_fiscale' => $fornitore->codice_fiscale,
            'iban' => $fornitore->iban_principale,
            'indirizzo' => $fornitore->indirizzo,

            // ── Regime fiscale, dalla versione 2 ──────────────────────────────
            // Serve al modulo F24: l'aliquota e il codice tributo dipendono dal regime
            // del percipiente **al momento del pagamento**, non da come è configurato oggi.
            // Senza questo scatto, correggere l'anagrafica di un fornitore riscriverebbe
            // retroattivamente la classificazione di versamenti già fatti — e un F24 già
            // presentato non si riscrive.
            'tipo_ritenuta' => $fornitore->tipo_ritenuta instanceof \BackedEnum
                ? $fornitore->tipo_ritenuta->value
                : $fornitore->tipo_ritenuta,
            'natura_percipiente' => $fornitore->natura_percipiente instanceof \BackedEnum
                ? $fornitore->natura_percipiente->value
                : $fornitore->natura_percipiente,
            'perc_ritenuta' => $fornitore->perc_ritenuta,
            'soggetto_ritenuta' => (bool) $fornitore->soggetto_ritenuta,
            'regime_forfetario' => (bool) $fornitore->regime_forfetario,
            'residente_fiscale' => (bool) ($fornitore->residente_fiscale ?? true),

            // In v1.12 (DNA Fiscale) lo schema evolverà ancora con:
            // pec, split_payment, reverse_charge, nazione_iso
        ];
    }

    /**
     * Genera la causale per la testata della scrittura contabile.
     * Diversa dalla causale del bonifico (quella va in PagamentoFornitore::causale_bonifico).
     */
    private function generaCausaleScrittura(Fornitore $fornitore, Collection $fatture): string
    {
        $nome = $fornitore->ragione_sociale ?? "Fornitore #{$fornitore->id}";
        $n = $fatture->count();

        if ($n === 1) {
            $fattura = $fatture->first();
            $numero = $fattura->numero_documento ?? "FT#{$fattura->id}";

            return mb_substr("Pag. {$numero} - {$nome}", 0, 255);
        }

        return mb_substr("Pag. cumulativo {$n} fatture - {$nome}", 0, 255);
    }

    /**
     * Gli id delle note di credito **nate da uno storno**, riconosciute dal legame che la fattura
     * originale porta da sempre (`dati_extra.stornata_da_id`).
     *
     * Serve alle due liste che `pendenze()` unisce e alla validazione del pagamento: sta qui, in un
     * posto solo, perché la Coda 124 aveva già pagato una volta il prezzo di chiudere una porta e
     * lasciarne aperta un'altra. Coda 133.
     *
     * @return array<int, int>
     */
    public static function idNoteNateDaStorno(int $condominioId): array
    {
        return FatturaPassiva::where('condominio_id', $condominioId)
            ->whereNotNull('dati_extra')
            ->get(['id', 'dati_extra'])
            ->map(fn (FatturaPassiva $f) => $f->dati_extra['stornata_da_id'] ?? null)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }
}

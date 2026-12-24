<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Services\Gestionale\Esercizi\EsercizioDellaData;
use App\Services\Gestionale\ImportoDellaVoce;
use App\Helpers\DateHelper;
use App\Services\RegistroModifiche\GestiDelRegistro;
use App\Services\RegistroModifiche\RegistroModifiche;
use App\Helpers\MoneyHelper;
use App\Services\Documenti\ArchivioDocumenti;
use App\DataTransferObjects\RitenutaCalcolo;
use App\Enums\ContoContabileCategoria;
use App\Enums\ContoContabileTipo;
use App\Enums\StatoPagamentoFattura;
use App\Events\Gestionale\FatturaRegistrata;
use App\Exceptions\Pagamenti\FatturaModificaVietataException;
use App\Models\CategoriaDocumento;
use App\Models\Documento;
use App\Models\Fornitore;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\ContributoVersato;
use App\Models\Gestionale\FatturaPassiva;
use App\Models\Gestionale\PianoConto;
use App\Models\Gestionale\ScritturaContabile;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class FatturaPassivaService
{
    /**
     * Il giorno della scrittura della fattura (1.13.0-beta.2, G18 e FP01). L'esercizio lo sceglie l'amministratore fra l'in corso e il terminato (1097);
     * la data è quella del documento portata dentro il periodo dell'esercizio scelto:
     * - la data cade nell'esercizio scelto: la data, o il giorno che dice il servizio (`EsercizioDellaData`), cioè il primo giorno dell'in corso se cade
     *   in un anno approvato o bloccato (1096) o prima del primo esercizio, come la pregressa (1111);
     * - la fattura tardiva, con la data dopo la fine dell'esercizio scelto: la fine del «Costo maturato» se cade nel periodo, altrimenti l'ultimo giorno
     *   dell'esercizio (1103);
     * - la data prima dell'inizio dell'esercizio scelto: il suo primo giorno (1096).
     * Il servizio rifiuta la data oltre la fine dell'in corso (1095) e il condominio senza in corso (1121 (e)), prima di ogni scelta.
     */
    public static function giornoNelGiornale(int $condominioId, int $esercizioId, string|\DateTimeInterface $dataDocumento, ?string $competenzaAl): string
    {
        $esito = EsercizioDellaData::per($condominioId, $dataDocumento);
        if ((int) $esito->esercizio->id === $esercizioId) {
            return $esito->dataNelGiornale;
        }

        $scelto = \App\Models\Esercizio::query()->where('condominio_id', $condominioId)->findOrFail($esercizioId);
        $dal = $scelto->data_inizio->toDateString();
        $al = $scelto->data_fine->toDateString();
        $giorno = $esito->dataDelDocumento;
        if ($giorno > $al) {
            $maturato = $competenzaAl !== null ? substr($competenzaAl, 0, 10) : null;

            return $maturato !== null && $maturato >= $dal && $maturato <= $al ? $maturato : $al;
        }

        return max($giorno, $dal);
    }

    public function registraFattura(array $data, int $condominioId, ?UploadedFile $file = null, ?int $stornoDellaFatturaId = null): FatturaPassiva
    {
        // La nota di uno storno che resta nell'esercizio della sua fattura (un anno terminato o in corso) ne è lo specchio: la gestione è quella su cui la
        // fattura è già scritta lì, e la regola non la ferma, anche nei dati di prima dove l'esercizio non ha la gestione.
        if (! self::eLoSpecchioDellaFattura($stornoDellaFatturaId, $data['esercizio_id'] ?? null)) {
            self::rifiutaGestioneFuoriDallEsercizio($data['gestione_id'] ?? null, $data['esercizio_id'] ?? null);
        }

        return DB::transaction(function () use ($data, $condominioId, $file, $stornoDellaFatturaId) {

            $fornitore = Fornitore::with('referenti')->findOrFail($data['fornitore_id']);
            $isNotaCredito = ($data['tipo_documento'] === 'nota_credito');
            $moltiplicatore = $isNotaCredito ? -1 : 1;

            $isPregresso = filter_var($data['is_pregresso'] ?? false, FILTER_VALIDATE_BOOLEAN);

            // L'imposta che il documento dichiara per ogni gruppo IVA, gia ripartita fra le
            // righe che vi appartengono. Vuota quando il documento non dichiara i propri
            // riepiloghi (fattura digitata a mano): allora si calcola come si e sempre fatto.
            $ivaDistribuita = self::distribuisciImpostaDichiarata($data);

            $imponibileTotale = 0;
            $ivaTotale = 0;
            $righeProcessate = [];
            $righeRitenuta = [];

            $dynamicContoComuneId = null;
            $logLegale = $data['dati_extra']['log_legale_sopravvenienza'] ?? null;

            // 1. Calcolo Imponibile e IVA
            if ($isPregresso) {
                $impPregresso = (int) round(($data['imponibile_pregresso'] ?? 0) * 100);
                $aliqPregressa = (float) ($data['aliquota_iva_pregressa'] ?? 22);
                // ⚠️ **Se il documento dichiara la propria imposta, quella vince sull'aliquota.**
                // Il pannello del debito pregresso ha un campo solo, quindi l'importazione gli
                // passa l'aliquota MEDIA del documento, arrotondata a due decimali. Su un
                // documento a piu aliquote quella media non ricostruisce l'imposta vera, ed e
                // una perdita di precisione in piu rispetto al calcolo per riga.
                // ⚠️ **Misurato l'06/09/2026: sugli undici file di collaudo la ricostruzione e
                // esatta in tutti e undici**, quindi questa correzione non cambia nessuno di
                // quei numeri. Ma il caso divergente esiste ed e costruibile -- imponibile
                // 100,05 con imposta 10,00 da un'aliquota media di 10,00 che ricostruisce
                // 10,01, un centesimo inventato su un debito che resta a bilancio. Sei degli
                // undici file passano da questo ramo, quindi la superficie e reale anche se
                // il corpus non la colpisce. `imposta_dichiarata` viaggiava gia nel payload
                // dalla beta.18 e veniva buttata.
                $ivaPregressa = self::ivaPregressaCents($data, $impPregresso);

                $imponibileTotale = $impPregresso;
                $ivaTotale = $ivaPregressa;
            } else {
                foreach ($data['righe'] as $indiceRiga => $rigaInput) {
                    $impRiga = (int) round($rigaInput['importo_imponibile'] * 100);
                    $aliq = (float) $rigaInput['aliquota_iva'];
                    // Se il documento dichiara la propria imposta, quella vince: la somma degli
                    // arrotondamenti di riga non e l'imposta del documento, ed e la differenza
                    // fra 10,05 e 10,06 sulla bolletta del file 06 dei collaudi.
                    // Priorita: (1) l'imposta dichiarata dal documento, distribuita; (2) quella che
                    // il chiamante impone riga per riga -- e lo storno, che deve essere lo specchio
                    // esatto della fattura e non una sua riapprossimazione; (3) il calcolo per riga
                    // di sempre, per la fattura digitata a mano.
                    $ivaRiga = self::ivaDellaRigaCents($ivaDistribuita, $indiceRiga, $rigaInput, $impRiga);
                    $isSopravvenienza = filter_var($rigaInput['is_sopravvenienza'] ?? false, FILTER_VALIDATE_BOOLEAN);

                    $imponibileTotale += $impRiga;
                    $ivaTotale += $ivaRiga;

                    // SMISTAMENTO INTELLIGENTE IMPREVISTI (Millesimale vs Ad Personam)
                    $contoIdRiga = $rigaInput['conto_id'] ?? null;
                    $voceDellAddebito = null;

                    if ($isSopravvenienza) {
                        if (! empty($rigaInput['immobile_id'])) {
                            // SOTTO-CASO: Spesa Privata Imprevista
                            // FIX: NON creiamo nessun Conto nel Piano dei Conti/Preventivo!
                            $contoIdRiga = null;
                        } else {
                            // SOTTO-CASO: Spesa Comune Imprevista
                            // Creiamo il conto dinamico solo per la quota condominiale
                            if (! $dynamicContoComuneId && $logLegale) {
                                $dynamicContoComuneId = $this->creaContoDinamicoSopravvenienza(
                                    $condominioId, $data['gestione_id'], $fornitore->id, $logLegale
                                );
                            }
                            $contoIdRiga = $dynamicContoComuneId;
                        }
                    } else {
                        // Se l'utente seleziona un capitolo (es. Manutenzione Idraulica) MA assegna l'immobile,
                        // forziamo a null per evitare che sporchi il preventivo comune. La voce scelta resta sulla
                        // riga come voce dell'addebito: l'addebito diretto la segue (`RuoloDellaVoce`).
                        if (! empty($rigaInput['immobile_id'])) {
                            $voceDellAddebito = self::voceDellAddebito($contoIdRiga, $condominioId, $data['gestione_id'] ?? null);
                            $contoIdRiga = null;
                        }
                    }

                    $righeProcessate[] = [
                        'descrizione' => $rigaInput['descrizione'],
                        'importo_imponibile' => $impRiga * $moltiplicatore,
                        'aliquota_iva' => $aliq,
                        'importo_iva' => $ivaRiga * $moltiplicatore,
                        'conto_id' => $contoIdRiga, // Null se spesa privata
                        'immobile_id' => $rigaInput['immobile_id'] ?? null,
                        'conto_addebito_id' => $voceDellAddebito,
                        'is_sopravvenienza' => $isSopravvenienza,
                        'concorre_base_ritenuta' => filter_var($rigaInput['concorre_base_ritenuta'] ?? true, FILTER_VALIDATE_BOOLEAN),
                        'natura_riga_ritenuta' => $rigaInput['natura_riga_ritenuta'] ?? null,
                    ];

                    $righeRitenuta[] = [
                        'importo_imponibile' => $impRiga,
                        'concorre_base_ritenuta' => filter_var($rigaInput['concorre_base_ritenuta'] ?? true, FILTER_VALIDATE_BOOLEAN),
                    ];
                }
            }

            // 2. Calcolo Ritenuta
            // Nota di credito: default a NON applicata (il frontend non invia la
            // chiave). Lo storno la propaga esplicitamente dall'originale
            // (StornoFatturaController) — design §8 punti 2 e 3.
            $richiestaApplicazioneRitenuta = $data['applica_ritenuta'] ?? ! $isNotaCredito;

            // FIX (revisione avversariale): lo storno passa 'ritenuta_override'
            // per FISSARE l'importo dell'originale, invece di farlo ricalcolare
            // da RitenutaService sullo stato ATTUALE del fornitore. Se
            // l'anagrafica cambia fra registrazione e storno (es. il fornitore
            // diventa forfetario), ricalcolare produce un importo diverso da
            // quello davvero registrato — riapre esattamente il residuo
            // fantasma su 2201/2202 che il design §8 punto 2 doveva chiudere.
            if (! empty($data['ritenuta_override'])) {
                $override = $data['ritenuta_override'];
                $ritenutaCalcolo = RitenutaCalcolo::override(
                    (int) ($override['importo_cents'] ?? 0),
                    isset($override['aliquota']) ? (float) $override['aliquota'] : null,
                    $override['codice_tributo'] ?? null,
                    isset($override['imponibile_calcolo']) ? (int) $override['imponibile_calcolo'] : null,
                );
            } else {
                $ritenutaCalcolo = app(RitenutaService::class)->calcola(
                    $fornitore,
                    $righeRitenuta,
                    $imponibileTotale,
                    $richiestaApplicazioneRitenuta,
                    Carbon::parse($data['data_documento']),
                );
            }

            $ritenuta = $ritenutaCalcolo->importo;
            $datiRitenuta = $ritenutaCalcolo->toLegacyDatiExtra();

            $totaleDoc = $imponibileTotale + $ivaTotale;

            // Il moltiplicatore resta per la testata della fattura a database
            $netto = ($totaleDoc - $ritenuta) * $moltiplicatore;

            // Coda 754 (5), 1.12.0-beta.14: la giustificazione dello sforo di una pregressa è quella dell'urgenza scelta nella finestra per la sua parte non
            // coperta dai saldi iniziali, e l'importo è quella parte (`eccedenzaPregressaCents`), qualunque cifra mandi la pagina: fino alla tappa 6 la
            // pagina mandava € 0,00 (la parte comune delle righe «Fuori preventivo», che la pregressa non ha) e la fattura restava da ratificare per niente
            // (prova G6). Una pregressa tutta coperta dai saldi iniziali non ha niente da ratificare: la giustificazione rimasta nel modulo non si scrive.
            $overrideBudget = $data['dati_extra']['override_budget'] ?? null;
            if (isset($overrideBudget['importo_sforo'])) {
                $overrideBudget['importo_sforo'] = (int) $overrideBudget['importo_sforo']; // dal modulo arriva come testo
            }
            if ($isPregresso && ! $isNotaCredito && ! empty($overrideBudget)) {
                $eccedenzaDaRatificare = self::eccedenzaPregressaCents($data);
                $overrideBudget = $eccedenzaDaRatificare > 0 ? array_merge($overrideBudget, ['importo_sforo' => $eccedenzaDaRatificare]) : null;
            }

            // La parte comune della spesa urgente fuori preventivo (le righe «Fuori preventivo» senza unità): la cifra che l'assemblea ratifica quando la
            // fattura è mista. L'imprevisto è urgente se la finestra dice «gestione corrente» (art. 1135 c.c.); con la delibera non c'è niente da ratificare.
            $imprevistoUrgenteCents = 0;
            if (! $isPregresso && ! $isNotaCredito && ($logLegale['origine_decisionale'] ?? null) === 'gestione_corrente') {
                foreach ($righeProcessate as $rigaDellImprevisto) {
                    if ($rigaDellImprevisto['is_sopravvenienza'] && empty($rigaDellImprevisto['immobile_id'])) {
                        $imprevistoUrgenteCents += abs((int) $rigaDellImprevisto['importo_imponibile'] + (int) $rigaDellImprevisto['importo_iva']);
                    }
                }
            }

            // Coda 1014 (decisione 1264 (2)): lo sforo di una spesa ordinaria («si approva con il rendiconto») non chiede la ratifica dell'assemblea: la
            // fattura resta `approvata` (si paga come ogni spesa ordinaria), non nascono i compiti della convocazione e della ratifica, la copertura è l'attesa
            // del conguaglio e la motivazione è una nota facoltativa. La Request lo accetta solo su una fattura corrente.
            $sforoOrdinario = ! empty($overrideBudget) && ($overrideBudget['strada'] ?? null) === FatturaPassiva::STRADA_RENDICONTO
                && ! $isPregresso && ! $isNotaCredito;

            // Decisione 1274 (1), rilievi M1 e B5 dello scettico: la fattura mista (la spesa urgente fuori preventivo più una parte oltre il preventivo di
            // una voce ordinaria) la decide l'amministratore nella finestra dello sforo. Il server non si fida della pagina:
            // - «solo rendiconto» (`strada = rendiconto` sull'intero sforo) con un imprevisto urgente nella fattura si RIFIUTA, invece di farlo diventare
            //   urgente: la richiesta costruita a mano non dice quale parte sia urgente, e una motivazione dell'urgenza inventata qui sarebbe una
            //   dichiarazione dell'amministratore che non ha fatto. La forma accettata è quella con la parte a parte;
            // - la parte a parte (`parte_con_il_rendiconto`) vuole l'imprevisto urgente nella fattura: senza, la richiesta si rifiuta.
            $parteConIlRendiconto = $overrideBudget['parte_con_il_rendiconto'] ?? null;
            if ($sforoOrdinario && $imprevistoUrgenteCents > 0) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'dati_extra.override_budget.strada' => 'In questa fattura c\'è una spesa urgente fuori preventivo: la parte oltre il preventivo che si approva con il rendiconto si indica a parte, e la spesa urgente va comunque ratificata.',
                ]);
            }
            if ($parteConIlRendiconto !== null && ($imprevistoUrgenteCents <= 0 || $sforoOrdinario || (int) ($parteConIlRendiconto['importo'] ?? 0) <= 0)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'dati_extra.override_budget.parte_con_il_rendiconto' => 'La parte che si approva con il rendiconto accompagna una spesa urgente fuori preventivo della stessa fattura: qui non c\'è, oppure la cifra è vuota.',
                ]);
            }

            if ($parteConIlRendiconto !== null) {
                // La fattura mista resta `sforo_motivato`: la cifra da ratificare è la sola spesa urgente (`importo_sforo`, che il server riscrive dalle righe,
                // qualunque cifra mandi la pagina), con la sua motivazione e la sua strategia. La parte con il rendiconto ha la sua chiave.
                // Rilievo M1 dello scettico delle correzioni: anche la cifra della parte con il rendiconto la calcola il server, dalle righe. Per ogni voce
                // ordinaria della fattura conta la parte oltre il preventivo dell'esercizio, al massimo le righe della fattura sulla voce: una voce già
                // oltre di € 50,00 per una bolletta di prima porta € 220,00 in questa fattura, non € 270,00. Con zero la richiesta si rifiuta.
                $importoDellaParte = self::parteOltreIlPreventivoDelleVoci($righeProcessate, (int) $data['esercizio_id']);
                if ($importoDellaParte <= 0) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'dati_extra.override_budget.parte_con_il_rendiconto' => 'Nessuna voce del preventivo di questa fattura va oltre il preventivo: non c\'è una parte da approvare con il rendiconto.',
                    ]);
                }
                unset($overrideBudget['strada']);
                // Rilievo M3 dello scettico delle correzioni: strategia, fondo e motivazione sono quelli della finestra «Fuori preventivo» (i dati che il
                // server legge già per la copertura dal fondo), non quelli che manda la pagina nell'override: una richiesta a mano non li porta in due
                // posti diversi.
                if (! empty($logLegale['strategia_rientro'])) {
                    $overrideBudget['strategia_rientro'] = $logLegale['strategia_rientro'];
                    $overrideBudget['fondo_patrimoniale_id'] = $logLegale['strategia_rientro'] === 'fondo_riserva' ? ($logLegale['fondo_patrimoniale_id'] ?? null) : null;
                }
                $motivazioneDellaFinestra = trim((string) ($logLegale['motivazione_sforo'] ?? $logLegale['motivazione_urgenza'] ?? ''));
                if ($motivazioneDellaFinestra !== '') {
                    $overrideBudget['motivazione'] = $motivazioneDellaFinestra;
                }
                $overrideBudget['importo_sforo'] = $imprevistoUrgenteCents;
                $overrideBudget['parte_con_il_rendiconto'] = [
                    'importo' => $importoDellaParte,
                    'nota' => trim((string) ($parteConIlRendiconto['nota'] ?? '')),
                    'budget_residuo_al_momento' => (int) ($parteConIlRendiconto['budget_residuo_al_momento'] ?? -$importoDellaParte),
                ];
            } elseif ($sforoOrdinario) {
                $overrideBudget = array_merge($overrideBudget, [
                    'strada' => FatturaPassiva::STRADA_RENDICONTO,
                    'strategia_rientro' => 'conguaglio_fine_anno',
                    'fondo_patrimoniale_id' => null,
                    'motivazione' => trim((string) ($overrideBudget['motivazione'] ?? '')),
                ]);
            } elseif (! empty($overrideBudget)) {
                // La strada dei lavori urgenti (art. 1135 c.c.) è l'unica che chiede la ratifica; la chiave `strada` non si scrive su una fattura che non
                // è ordinaria.
                unset($overrideBudget['strada']);
            }

            $statoApprovazione = $data['stato_approvazione'] ?? 'approvata';
            if (! empty($overrideBudget) && ! $sforoOrdinario) {
                $statoApprovazione = 'sforo_motivato';
            }

            // Coda 165 (1.11.0-beta.36): la terza porta della scala, dopo la richiesta e il modulo — la attraversano anche i
            // test e le chiamate dirette. Prima della creazione: il netto si legge dal database, e la nota non deve
            // esserci ancora, o conterebbe due volte. Dentro la transazione, con la fattura bloccata.
            if ($isNotaCredito && ! empty($data['fattura_rettificata_id'])) {
                $rettificata = FatturaPassiva::with(['pianiRate', 'noteCollegate', 'righe', 'coperture'])
                    ->lockForUpdate()->find((int) $data['fattura_rettificata_id']);
                if ($rettificata === null || (int) $rettificata->condominio_id !== $condominioId
                    || (int) $rettificata->fornitore_id !== (int) $fornitore->id) {
                    throw new \App\Exceptions\Gestionale\NotaCreditoCollegamentoVietatoException(
                        'La fattura che la nota rettifica dev\'essere una fattura dello stesso fornitore, registrata in questo condominio.'
                    );
                }
                // Le righe vere della nota, per il «di quanto» e per l'avviso: la nota pregressa non ne ha, vale la testata
                // ed è non attribuibile (R1 e R4 della Fase 1-bis).
                $righeNota = $righeProcessate === []
                    ? [['conto_id' => null, 'immobile_id' => null, 'riduzione' => abs((int) $totaleDoc)]]
                    : array_map(fn (array $r) => [
                        'conto_id' => $r['conto_id'] ?? null,
                        'immobile_id' => $r['immobile_id'] ?? null,
                        'riduzione' => -((int) $r['importo_imponibile'] + (int) $r['importo_iva']),
                    ], $righeProcessate);
                // La nota contestata resta fuori da scala e avviso: non conta nel netto (V3 della verifica).
                $contestata = $statoApprovazione === 'contestata';
                if ($motivo = $rettificata->motivoBloccoNotaCollegata(abs((int) $totaleDoc), 'registra la nota', $righeNota, $contestata)) {
                    throw new \App\Exceptions\Gestionale\NotaCreditoCollegamentoVietatoException($motivo);
                }
                // Con un piano che ha incassato la nota si registra, ma dopo una conferma: il modulo la chiede con la spunta,
                // e qui la si pretende — un modulo che sbaglia non passa (R3 e R7 della Fase 1-bis).
                if (! filter_var($data['conferma_avviso_nota'] ?? false, FILTER_VALIDATE_BOOLEAN)
                    && ($avviso = $rettificata->avvisoNotaCollegata($righeNota, $contestata))) {
                    throw new \App\Exceptions\Gestionale\NotaCreditoAvvisoDaConfermareException($avviso);
                }
            }

            // Coda 313 (decisione 160): la nota del fornitore senza la fattura che rettifica, con una riga su un'unità a cui una rata emessa ha
            // chiesto una spesa ad personam. La nota collegata ha la scala qui sopra, e la nota nata da uno storno la guardia dello storno
            // (`$stornoDellaFatturaId`, lo passa `StornoFatturaController`).
            if ($isNotaCredito && empty($data['fattura_rettificata_id']) && $stornoDellaFatturaId === null
                && ($motivo = self::motivoNotaSenzaFatturaSuSpesaChiesta($righeProcessate, $moltiplicatore))) {
                throw new \App\Exceptions\Gestionale\NotaCreditoCollegamentoVietatoException($motivo);
            }

            // 3. Creazione Fattura
            $fattura = FatturaPassiva::create([
                'condominio_id' => $condominioId,
                'fornitore_id' => $fornitore->id,
                'esercizio_id' => $data['esercizio_id'],
                // Coda 687 (decisione 507): la fattura ricorda la sua gestione, la stessa della scrittura che si scrive qui sotto.
                'gestione_id' => $data['gestione_id'] ?? null,
                'conto_corrente_id' => $data['conto_corrente_id'] ?? null,
                'tipo_documento' => $data['tipo_documento'],
                // Coda 165 (1.11.0-beta.36): solo sulla nota. Una chiave che manca da questo elenco si perde in silenzio
                // (vedi il commento su imponibile_pregresso qui sotto): il test la rilegge dal database.
                'fattura_rettificata_id' => $isNotaCredito ? ($data['fattura_rettificata_id'] ?? null) : null,
                'numero_documento' => $data['numero_documento'],
                'data_documento' => $data['data_documento'],
                'data_scadenza' => $data['data_scadenza'],
                // La competenza dichiarata (B2, S6): le due colonne, entrambe o nessuna (la Request lo
                // garantisce). Letta da `CalcoloQuoteService::calcolaDaFattureStraordinarie` nel piano da
                // fatture, qualunque sia la gestione (decisione 26, 1.11.0-beta.35); nel piano da capitoli
                // resta un fatto registrato (decisione 19).
                'competenza_dal' => $data['competenza_dal'] ?? null,
                'competenza_al' => $data['competenza_al'] ?? null,
                'is_pregresso' => $isPregresso,
                'data_competenza_originaria' => $data['data_competenza_originaria'] ?? null,
                'saldo_patrimoniale_id' => $data['saldo_patrimoniale_id'] ?? null,
                // ⚠️ **Qui c'erano `imponibile_pregresso` e `aliquota_iva_pregressa`, e non
                // facevano niente** (Fase 1-bis della beta.18, rilievo 4). Non sono colonne di
                // `fatture_passive` — 29 colonne, nessuna migrazione le crea — e il modello ha
                // `$guarded = ['id']`, quindi Eloquent le scartava in silenzio: l'INSERT non le
                // conteneva, e chi le rileggeva otteneva `null`. Lo storno di una pregressa le
                // leggeva davvero (`StornoFatturaController`), otteneva zero, e generava una
                // nota di credito vuota. Tolte invece di aggiungere due colonne: il dato non si
                // perde, sta già in `importo_imponibile` e `importo_iva`, e lo storno lo legge
                // da lì. Una riga che finge di salvare è peggio di una riga che manca.
                'importo_imponibile' => $imponibileTotale * $moltiplicatore,
                'importo_iva' => $ivaTotale * $moltiplicatore,
                'importo_ritenuta' => $ritenuta * $moltiplicatore,
                'totale_documento' => $totaleDoc * $moltiplicatore,
                'netto_a_pagare' => $netto,
                'stato_pagamento' => StatoPagamentoFattura::APERTA,
                'stato_approvazione' => $statoApprovazione,
                'modalita_pagamento' => $data['modalita_pagamento'],
                'iban_fornitore' => $data['iban_fornitore'] ?? null,
                'dati_extra' => [
                    'fiscal' => array_merge(
                        $data['dati_extra']['fiscal'] ?? [],
                        [
                            'ritenuta_details' => $datiRitenuta,
                            'motivo_esclusione_ritenuta' => $this->motivoEsclusioneRitenuta($ritenutaCalcolo, $data),
                            // L'imposta che il documento dichiara per gruppo, conservata perché
                            // modifica e storno la ritrovino invece di ricalcolarla dalle righe.
                            // Nessuna migrazione: `dati_extra` è una colonna json che esiste già.
                            'riepiloghi_dichiarati' => $data['riepiloghi']
                                ?? $data['dati_extra']['fiscal']['riepiloghi_dichiarati']
                                ?? null,
                            // Stessa ragione, per il ramo del debito pregresso: senza questa la
                            // nota di credito di uno storno ricostruirebbe l'imposta da
                            // un'aliquota media arrotondata invece che dal numero dichiarato.
                            'imposta_pregressa_dichiarata' => $data['imposta_pregressa']
                                ?? $data['dati_extra']['fiscal']['imposta_pregressa_dichiarata']
                                ?? null,
                        ]
                    ),
                    // `competenza` non sta più qui dalla 1.11.0-beta.31: è nelle colonne
                    // `competenza_dal/al` (la migrazione `2026_09_18_200000` ha travasato le vecchie).
                    'override_budget' => $overrideBudget,
                    // Coda 693 (b), decisione 532: i dati della finestra «Fuori preventivo» (l'origine, la strategia, il fondo, il giustificativo dell'urgenza).
                    // Non c'erano: la Dashboard li cercava qui (`DashboardController`) e con la delibera non trovava la strategia scelta (prova E5). Non sulla
                    // pregressa, la cui eccedenza ha la sua copertura (qui sotto): la Dashboard la legge com'era.
                    'log_legale_sopravvenienza' => $isNotaCredito || $isPregresso ? null : ($data['dati_extra']['log_legale_sopravvenienza'] ?? null),
                    // ⚠️ **Coda 124, 04/09/2026.** Questo array sostituisce interamente
                    // `dati_extra`: qualunque chiave che il chiamante avesse messo lì e che non
                    // sia elencata qui viene persa in silenzio. `StornoFatturaController` passa
                    // `nota_storno` per marcare la nota di credito generata dallo storno come
                    // «non è un documento vero, non compensarla» — e quella chiave arrivava fin
                    // qui per essere scartata. `PagamentoFornitoreService::trovaNoteCreditoCompensabili()`
                    // filtra su questa chiave (`whereNull('dati_extra->nota_storno')`), quindi la
                    // guardia era sempre vera: la nota da storno rientrava fra quelle offerte in
                    // compensazione, e una fattura vera poteva risultare pagata senza che un euro
                    // uscisse dalla cassa. Misurato con una sonda end-to-end il 04/09/2026, prima
                    // di questa correzione.
                    'nota_storno' => $data['dati_extra']['nota_storno'] ?? null,
                    // Il registro dello storno (la fattura annullata, chi, quando), che `StornoFatturaController` passa con `nota_storno` e che qui si
                    // perdeva per la stessa ragione. Solo lo storno lo scrive: la richiesta della registrazione scarta le chiavi di `dati_extra` senza
                    // una regola, quindi da una pagina non arriva.
                    ...(! empty($data['dati_extra']['audit_trail']) ? ['audit_trail' => $data['dati_extra']['audit_trail']] : []),
                    // Rilievo 10 dello scettico della tappa 6 della 1.12.0-beta.14: la strategia scelta nella finestra per la parte della pregressa non
                    // coperta dai saldi iniziali. La legge il compito «Emettere rate» (`SyncScadenziarioWithFattura`), che nasce solo con «Rata
                    // integrativa»: con «Attesa conguaglio» la spesa aspetta il rendiconto. Solo sulla pregressa, e solo con la finestra.
                    ...($isPregresso && ! $isNotaCredito && ! empty($logLegale['strategia_rientro'])
                        ? ['strategia_rientro_pregressa' => $logLegale['strategia_rientro']]
                        : []),
                ],
            ]);

            if (! $isPregresso && ! empty($righeProcessate)) {
                $fattura->righe()->createMany($righeProcessate);
            }

            // =====================================================================
            // TRIDENTE: Creazione Copertura se usa Fondo Riserva per sforo
            // NOTA: le coperture sono registri informativi (audit trail).
            // L'effetto contabile reale è esclusivamente nelle righe_scritture.
            // Non esiste doppio movimento: coperture ≠ contabilità.
            //
            // NON C'È UN RAMO per strategia_rientro === 'conguaglio_fine_anno': è il
            // default implicito, non crea nessuna copertura né piano rate qui — lo
            // sforo resta "in attesa", da chiedere alla chiusura esercizio.
            // TODO(chiusura esercizio, non ancora costruita): quando quella
            // funzionalità nascerà, dovrà leggere il già-versato (contributi_versati)
            // esattamente come fa CalcoloQuoteService::guardiaSovraFinanziamentoGiaVersato()
            // per la rata integrativa — altrimenti un conguaglio di fine anno su una
            // voce con già-versato attivo chiederebbe di nuovo l'intero importo lordo,
            // stesso identico bug del "caso del forum" (beta.27), solo spostato a fine
            // esercizio invece che sulla rata integrativa.
            // =====================================================================
            $overrideData = $overrideBudget;

            // Coda 693 (b) e (d), decisione 532: la copertura dal fondo della spesa fuori preventivo nasce dai dati della sua finestra, con la delibera come con
            // l'urgenza, per la parte comune (le righe «Fuori preventivo» senza unità, quelle che vanno sulla voce tecnica creata sopra). È la stessa copertura
            // dello sforo, qui sotto: pianificata, e il fondo si muove solo con il giroconto che la conferma (`RegistraGirocontoAction`: DARE banca, AVERE
            // fondo). Fino alla 1.12.0-beta.11 la copertura nasceva solo dalla giustificazione dello sforo, che con la delibera non c'è (prova E5).
            $parteComuneImprevisto = 0;
            foreach ($righeProcessate as $rigaProcessata) {
                if ($rigaProcessata['is_sopravvenienza'] && empty($rigaProcessata['immobile_id'])) {
                    $parteComuneImprevisto += abs((int) $rigaProcessata['importo_imponibile'] + (int) $rigaProcessata['importo_iva']);
                }
            }
            $strategiaImprevisto = $logLegale['strategia_rientro'] ?? null;
            if (! $isPregresso && ! $isNotaCredito && $strategiaImprevisto === 'fondo_riserva' && ! empty($logLegale['fondo_patrimoniale_id']) && $parteComuneImprevisto > 0) {
                $fattura->coperture()->create([
                    'tipo_copertura' => 'fondo_riserva',
                    'importo' => $parteComuneImprevisto,
                    'stato' => 'pianificata',
                    'fondo_id' => $logLegale['fondo_patrimoniale_id'],
                    'nota_amministratore' => 'Copertura spesa fuori preventivo «'.($logLegale['nome_voce'] ?? '').'»'
                        .(($logLegale['origine_decisionale'] ?? null) === 'gestione_corrente'
                            ? ' (art. 1135 c.c.): '.($logLegale['motivazione_urgenza'] ?? $logLegale['motivazione_sforo'] ?? '')
                            : ' (delibera assembleare'.(! empty($logLegale['data_assemblea']) ? ' del '.Carbon::parse($logLegale['data_assemblea'])->format('d/m/Y') : '').')'),
                ]);
            }
            // Con l'urgenza la giustificazione dello sforo comprende la spesa fuori preventivo (la pagina la compone così, `sforoDellaFattura.ts`): la sua
            // copertura dal fondo è delle sole voci, perché la spesa fuori preventivo ha la sua strategia, qui sopra. Senza la strategia nei dati della
            // finestra (un chiamante di prima) la giustificazione copre tutto, com'era.
            $parteImprevistoNelloSforo = (! $isPregresso && $strategiaImprevisto !== null && ($logLegale['origine_decisionale'] ?? null) === 'gestione_corrente')
                ? $parteComuneImprevisto
                : 0;

            // Coda 754 (5), 1.12.0-beta.14: mai una copertura dal fondo da € 0,00 (lo sforo deve superare la parte dell'imprevisto, che ha la sua copertura;
            // senza imprevisto, superare zero), e mai da qui per una pregressa: la sua copertura dal fondo nasce una volta sola, dai dati della finestra, per
            // la parte non coperta dai saldi iniziali (più sotto). Fino alla tappa 6 l'urgenza con il fondo su una pregressa faceva nascere qui una copertura
            // da € 0,00 (prova G5).
            if ($overrideData && ! $isPregresso && ($overrideData['strategia_rientro'] ?? '') === 'fondo_riserva' && ! empty($overrideData['fondo_patrimoniale_id'])
                && (int) ($overrideData['importo_sforo'] ?? 0) > $parteImprevistoNelloSforo) {
                $importoSforo = (int) ($overrideData['importo_sforo'] ?? 0) - $parteImprevistoNelloSforo;
                $fattura->coperture()->create([
                    'tipo_copertura' => 'fondo_riserva',
                    // FIX: Moltiplicatore per azzerare i report in caso di storno
                    'importo' => $importoSforo * $moltiplicatore,
                    'stato' => 'pianificata',
                    'fondo_id' => $overrideData['fondo_patrimoniale_id'],
                    'nota_amministratore' => 'Copertura sforo budget (Art. 1135 c.c.): '.($overrideData['motivazione'] ?? ''),
                ]);
            } elseif ($overrideData && empty($overrideData['parte_con_il_rendiconto']) && ($overrideData['strategia_rientro'] ?? '') === 'rata_integrativa') {
                // (Con la parte con il rendiconto la strategia dello sforo è quella della spesa urgente, che ha la sua copertura: alzare qui le voci
                // ordinarie con il già versato sarebbe una scelta che l'amministratore non ha fatto, decisione 1274 (1).)
                // Per ogni voce coinvolta in questa fattura (non pregressa) che ha
                // già-versato registrato, portiamo `conto->importo` al costo reale
                // adesso — lo stesso passo che CalcoloQuoteService::
                // guardiaSovraFinanziamentoGiaVersato() richiederebbe comunque
                // prima di poter generare un piano rate su quella voce (beta.27,
                // "il caso del forum"). Farlo qui, atomicamente con la
                // registrazione della fattura, elimina il passo manuale separato:
                // scegliere "rata integrativa" per uno sforo reale implica già che
                // questo sia il vero costo dell'opera. Nessun effetto per le voci
                // senza già-versato: la loro `importo` non viene mai toccata qui,
                // il fabbisogno tollerante di BudgetCoverageService resta invariato.
                $contiCoinvolti = collect($righeProcessate)->pluck('conto_id')->filter()->unique();
                // Ogni bump viene registrato qui con l'importo PRECEDENTE — non
                // per ricalcolarlo, ma per poterlo ripristinare esattamente allo
                // storno (vedi StornoFatturaController "FIX 3"). Ricalcolare a
                // fresco dalle righe_fattura residue allo storno sembrava
                // equivalente ma non lo è: dopo uno storno completo la somma
                // netta tornerebbe a 0, cancellando il budget ORIGINALE
                // deliberato (che può essere più alto del semplice speso reale,
                // es. €5.000 deliberati anche se questa era l'unica fattura).
                // Il rollback esatto evita questo, senza bisogno di "indovinare".
                $bumpRegistrati = [];

                foreach ($contiCoinvolti as $contoId) {
                    // Coda 438: il già versato che vale nei piani dell'esercizio della fattura (decisione 183.1). Se nessuno vale lì, la voce non si
                    // tocca, come per una voce senza già versato: alzarla cambierebbe la quota con cui i piani di un altro esercizio lo tolgono. Se è
                    // tutto di quell'esercizio contano le sole sue fatture; con una riga senza esercizio (tutti i piani della voce) tutte, com'era.
                    $ambito = ContributoVersato::ambitoNellEsercizio((int) $contoId, $fattura->esercizio_id !== null ? (int) $fattura->esercizio_id : null);
                    if ($ambito === null) {
                        continue;
                    }

                    // REVISIONE AVVERSARIALE: senza lockForUpdate() qui, due
                    // fatture registrate quasi in contemporanea sullo stesso
                    // conto (due tab, due admin) leggono entrambe la SOMMA
                    // PRIMA che l'altra transazione committi il proprio insert
                    // (lost update classico) — il conto->importo finale riflette
                    // solo l'ULTIMA scrittura vinta, non la somma reale di
                    // entrambe le fatture. Il resto della codebase blocca questa
                    // stessa classe di problema con lockForUpdate() ovunque tocca
                    // un saldo/budget dentro una transazione (BudgetMovementService,
                    // PagamentoFornitoreService, StoreIncassoRateAction) — qui
                    // replichiamo lo stesso pattern: il lock sulla riga `conti`
                    // serializza le transazioni concorrenti sullo stesso conto,
                    // così la seconda a passare rilegge la SOMMA con già dentro
                    // l'insert della prima (ormai committata).
                    $contoDaAggiornare = Conto::lockForUpdate()->find($contoId);
                    if (! $contoDaAggiornare) {
                        continue;
                    }

                    // Decisione 1122: per una fattura di un esercizio fotografato la rata integrativa alza la fotografia di quell'esercizio, con le sole
                    // sue fatture, e `conti.importo` (il preventivo dell'esercizio dopo) resta com'è. Lo storno la riporta indietro.
                    $fotografia = $fattura->esercizio_id !== null ? ImportoDellaVoce::fotografia((int) $fattura->esercizio_id, [(int) $contoId]) : [];
                    $nellaFotografia = array_key_exists((int) $contoId, $fotografia);
                    $importoPrecedente = $nellaFotografia ? $fotografia[(int) $contoId] : (int) $contoDaAggiornare->importo;

                    $spesoRealeTotale = (int) DB::table('righe_fattura')
                        ->join('fatture_passive', 'righe_fattura.fattura_passiva_id', '=', 'fatture_passive.id')
                        ->where('righe_fattura.conto_id', $contoId)
                        ->where('fatture_passive.is_pregresso', false)
                        ->when($ambito === ContributoVersato::AMBITO_ESERCIZIO || $nellaFotografia, fn ($q) => $q->where('fatture_passive.esercizio_id', $fattura->esercizio_id))
                        ->selectRaw('COALESCE(SUM(righe_fattura.importo_imponibile + righe_fattura.importo_iva), 0) as tot')
                        ->value('tot');

                    if ($spesoRealeTotale > abs($importoPrecedente)) {
                        if ($nellaFotografia) {
                            ImportoDellaVoce::scriviNellaFotografia((int) $fattura->esercizio_id, (int) $contoId, $spesoRealeTotale);
                        } else {
                            $contoDaAggiornare->importo = $spesoRealeTotale;
                            $contoDaAggiornare->save();
                        }
                        $bumpRegistrati[] = [
                            'conto_id' => $contoId,
                            'importo_precedente_cents' => $importoPrecedente,
                        ] + ($nellaFotografia ? ['fotografia_esercizio_id' => (int) $fattura->esercizio_id] : []);
                    }
                }

                if (! empty($bumpRegistrati)) {
                    $datiExtraConBump = $fattura->dati_extra;
                    $datiExtraConBump['rata_integrativa_bump'] = $bumpRegistrati;
                    $fattura->update(['dati_extra' => $datiExtraConBump]);
                }
            }

            // 4. SALVATAGGIO COPERTURE E CALCOLO ECCEDENZA (Pregresso)
            $totaleCopertoPregresso = 0;
            $nuovoContoIdPregresso = null;

            if ($isPregresso && ! empty($data['coperture'])) {
                foreach ($data['coperture'] as $index => &$copertura) {
                    $importoCoperturaCents = (int) round($copertura['importo'] * 100);
                    // L'eccedenza interna si calcola sui valori assoluti
                    $totaleCopertoPregresso += $importoCoperturaCents;

                    // Coda 754 (4), 1.12.0-beta.14: la copertura dal fondo della parte non coperta dai saldi iniziali porta la voce su cui sta il costo
                    // (`conto_id`, più sotto). Lo storno la passa alla sua nota con la voce, e la nota toglie il costo da quella voce (la scrittura, più
                    // sotto); la nota non la ricopia fra le sue coperture, perché la voce prende il posto del fondo in `fonte_id` e il fondo andrebbe perso.
                    if ($isNotaCredito && $copertura['tipo_copertura'] === 'fondo_riserva' && ! empty($copertura['conto_id'])) {
                        continue;
                    }

                    $fattura->coperture()->create([
                        'tipo_copertura' => $copertura['tipo_copertura'],
                        // FIX: Moltiplicatore per i report del DB
                        'importo' => $importoCoperturaCents * $moltiplicatore,
                        'stato' => 'pianificata',
                        // `fonte_id` è `nullable` in StoreFatturaRequest:102 e può davvero
                        // mancare: senza il `??` i rami rata_0 e fondo_riserva emettevano un
                        // «Undefined array key» a ogni pregresso senza fonte esplicita — non
                        // bloccante, ma a schermo dove `display_errors` è acceso. Il ramo
                        // sopravvenienza era già protetto: erano due su tre.
                        'saldo_id' => $copertura['tipo_copertura'] === 'rata_0' ? ($copertura['fonte_id'] ?? null) : null,
                        'conto_id' => $copertura['tipo_copertura'] === 'sopravvenienza' ? ($copertura['fonte_id'] ?? null) : null,
                        'fondo_id' => $copertura['tipo_copertura'] === 'fondo_riserva' ? ($copertura['fonte_id'] ?? null) : null,
                        'nota_amministratore' => $copertura['nota_amministratore'] ?? null,
                    ]);
                }

                // ⚠️ **Il riferimento va sciolto, e non è pedanteria: senza, la fattura non si
                // storna.** `foreach (... as &$copertura)` lascia `$copertura` legato all'ULTIMO
                // elemento dell'array. Il ciclo più sotto (riga ~459) itera lo stesso array **per
                // valore** e riusa lo stesso nome: a ogni giro riscrive quell'ultimo elemento,
                // quindi con **due** coperture l'ultima viene letta come duplicato della penultima.
                //
                // 📏 **Misurato**: una pregressa da € 610,00 parzialmente coperta (rata_0 € 200,00
                // + sopravvenienza € 410,00) veniva percorsa come `rata_0 | rata_0`. Il ramo della
                // sopravvenienza non veniva mai raggiunto e lo storno moriva con «Sbilancio
                // rilevato tra DARE (€ 610,00) e AVERE (€ 400,00)» — cioè 2 × 200. La fattura
                // restava viva e il capitolo inventato continuava a pesare sul rendiconto.
                //
                // ⚠️ **Difetto preesistente, non introdotto dalla beta.22** — quella pregressa non
                // è mai stata stornabile. Ma è ciò che rendeva **irraggiungibile** la correzione
                // della Coda 145 proprio nello scenario che quella coda nomina: importo che supera
                // il debito storico dichiarato, cioè due coperture. Trovato dalla Fase 1-bis della
                // beta.22, da quattro lenti indipendenti.
                unset($copertura);
            }

            // $totaleDoc è già assoluto
            $imponibileFatturaCents = abs($totaleDoc);
            // Sulla pregressa l'eccedenza viene da `eccedenzaPregressaCents()`, lo stesso metodo con cui la richiesta
            // pretende il periodo (decisione 26): un calcolo solo, così la regola non può scattare sulla fattura sbagliata.
            $eccedenzaCents = $isPregresso ? self::eccedenzaPregressaCents($data) : $imponibileFatturaCents - $totaleCopertoPregresso;

            // ⚠️ **Terza porta, e la più importante: è questa che scrive a giornale.** Le due
            // guardie del modulo impediscono di arrivarci, ma questo ramo gira su qualunque
            // richiesta — costruita a mano o da un elenco che domani dimenticasse il filtro — e
            // qui si crea un capitolo di spesa dinamico e una copertura `sopravvenienza` con
            // importo negativo. Su una nota di credito è un costo inventato per registrare un
            // provento. Coda 129.
            if (! $isNotaCredito && $isPregresso && $eccedenzaCents > 0 && $logLegale) {
                // Coda 754 (4), 1.12.0-beta.14 (decisione 696, D2): con «Usa fondo riserva» nella finestra il programma prepara la copertura dal fondo, come
                // per la spesa fuori preventivo dell'anno (Coda 693, decisione 532): pianificata, e il fondo si muove solo con il giroconto che la conferma
                // (`RegistraGirocontoAction`). Fino alla tappa 6 i dati della finestra si buttavano e non nasceva niente (prova G4).
                //
                // Il costo resta sulla voce, nel rendiconto (la scrittura qui sotto non cambia), ma la voce nasce a € 0,00 di preventivo e la copertura
                // «sopravvenienza» non nasce: è lei che porta la pregressa nel carrello di «Spese fuori preventivo», nelle fatture in sospeso della
                // Dashboard e nel promemoria «Emettere rate» (`SyncScadenziarioWithFattura`). Con l'importo della voce la chiedeva anche un piano della
                // gestione senza la riga delle voci (i piani della 1.10, generati o ricalcolati: € 1.610,00 invece di € 1.000,00), fino al rilievo 2 dello
                // scettico della tappa 6 (`CalcoloQuoteService::calcolaPerGestione`); il piano creato dalla rotta le voci tecniche non le prende
                // (`PianoRateController::capitoliOrfani`). Con il fondo sarebbe chiesta due volte: la voce a € 0,00 vale per ogni strada che la chieda con il
                // suo importo. Al posto della «sopravvenienza» la copertura dal fondo, che porta la voce (`conto_id`): lo storno toglie il costo da lì.
                $coperturaDalFondo = ($logLegale['strategia_rientro'] ?? null) === 'fondo_riserva' && ! empty($logLegale['fondo_patrimoniale_id']);

                $nuovoContoIdPregresso = $this->creaContoDinamicoSopravvenienza(
                    $condominioId,
                    $data['gestione_id'],
                    $fornitore->id,
                    $logLegale,
                    $coperturaDalFondo ? 0 : $eccedenzaCents,
                    $fattura->esercizio_id !== null ? (int) $fattura->esercizio_id : null
                );

                if ($coperturaDalFondo) {
                    $fattura->coperture()->create([
                        'tipo_copertura' => 'fondo_riserva',
                        'importo' => $eccedenzaCents,
                        'stato' => 'pianificata',
                        'fondo_id' => $logLegale['fondo_patrimoniale_id'],
                        'conto_id' => $nuovoContoIdPregresso,
                        'nota_amministratore' => self::notaDellaCoperturaPregressa($logLegale),
                    ]);
                } else {
                    $fattura->coperture()->create([
                        'tipo_copertura' => 'sopravvenienza',
                        // FIX: Moltiplicatore per i report del DB
                        'importo' => $eccedenzaCents * $moltiplicatore,
                        'stato' => 'pianificata',
                        'conto_id' => $nuovoContoIdPregresso,
                        'nota_amministratore' => 'Eccedenza fattura pregressa non coperta dai saldi iniziali',
                    ]);
                }
            }

            // 5. Salvataggio File
            if ($file) {
                $this->creaDocumentoFattura($fattura, $file);
            }

            // 6. Contabilità (Partita Doppia)
            $contoDebiti = ContoContabile::where('condominio_id', $condominioId)
                ->where('ruolo', 'debiti_fornitori')
                ->first();

            $contoCreditiCondomini = ContoContabile::where('condominio_id', $condominioId)
                ->where('ruolo', 'crediti_condomini')
                ->first();

            if (! $contoDebiti || ! $contoCreditiCondomini) {
                throw new \Exception("Errore Piano dei Conti: Mancano i Mastri 'debiti_fornitori' o 'crediti_condomini'.");
            }

            $scrittura = ScritturaContabile::create([
                'condominio_id' => $condominioId,
                'esercizio_id' => $data['esercizio_id'],
                'gestione_id' => $data['gestione_id'] ?? null,
                'data_registrazione' => DateHelper::oggiUtente(),
                // La nota dello storno porta il giorno che il suo storno ha già chiesto al servizio (G19).
                'data_competenza' => $data['giorno_nel_giornale']
                    ?? self::giornoNelGiornale($condominioId, (int) $data['esercizio_id'], $fattura->data_documento, $data['competenza_al'] ?? null),
                'numero_protocollo' => $fattura->numero_protocollo,
                'causale' => self::causaleDellaFattura(($isPregresso ? '[PREGRESSO] ' : '')."Ft. {$data['numero_documento']} - ", (string) $fornitore->ragione_sociale),
                'tipo_movimento' => 'fattura_acquisto',
                'stato' => 'registrata',
            ]);

            if ($isPregresso) {
                $contoPassateGestioni = ContoContabile::where('condominio_id', $condominioId)
                    ->where('ruolo', 'passate_gestioni')
                    ->firstOrFail();

                $totaleRata0 = 0;

                if (! empty($data['coperture'])) {
                    foreach ($data['coperture'] as $copertura) {
                        $importoCoperturaCents = (int) round($copertura['importo'] * 100);

                        // Coda 754 (4), 1.12.0-beta.14: la copertura dal fondo che porta la voce (la parte non coperta dai saldi iniziali, coperta dal fondo
                        // scelto nella finestra) ha il costo sulla voce, non su «passate gestioni»: lo storno lo toglie da lì, come la sopravvenienza (Coda 145).
                        $fondoSullaVoce = $copertura['tipo_copertura'] === 'fondo_riserva' && ! empty($copertura['conto_id']);

                        if ($copertura['tipo_copertura'] === 'fondo_riserva' && ! $fondoSullaVoce) {
                            // Beta.19: la riga DARE è strutturale (bilancia l'AVERE
                            // debiti) ma NON tocca più il conto del fondo — andava
                            // sul fondo col segno passivo, in contraddizione col suo
                            // conto attivo. Va su passate_gestioni come le coperture
                            // rata_0: il legame col fondo vive su fattura_coperture
                            // (fondo_id) e diventa reale alla conferma via giroconto.
                            $scrittura->righe()->create([
                                'conto_contabile_id' => $contoPassateGestioni->id,
                                'tipo_riga' => 'dare',
                                'importo' => abs($importoCoperturaCents),
                                'note' => 'Debito pregresso con copertura da fondo (in attesa di giroconto di conferma)',
                            ]);
                        } elseif (($copertura['tipo_copertura'] === 'sopravvenienza' && ! empty($copertura['conto_id'])) || $fondoSullaVoce) {
                            // ⚠️ **Coda 145 — una copertura di sopravvenienza non è una copertura
                            // da rata zero, e finire in `$totaleRata0` le faceva perdere la strada
                            // di casa.** La fattura che l'ha generata ha scritto DARE sul mastro del
                            // capitolo dinamico **con `voce_spesa_id`** (più sotto, ramo
                            // `$eccedenzaCents`): è quell'etichetta che porta il costo dentro
                            // `SpesaPerVoceService`, e da lì al piano dei conti, al dettaglio voce,
                            // al drill-down, al PDF della distinta e al cruscotto — cinque posti,
                            // mappati in `docs/catene_fra_moduli.md` riga 181.
                            //
                            // Sommandola a `$totaleRata0` la contropartita veniva scritta, ma su
                            // `passate_gestioni` e **senza `voce_spesa_id`**: il costo sul capitolo
                            // non si azzerava mai, e `passate_gestioni` riceveva un movimento che
                            // nessuno aveva messo dall'altra parte. Le due scritture quadravano
                            // ciascuna per sé, quindi `DoubleEntryValidator` taceva — la firma
                            // «quadra lo stesso» che la beta.20 ha imparato a riconoscere.
                            //
                            // Adesso la contropartita torna **sullo stesso mastro e con lo stesso
                            // `voce_spesa_id`** dell'originale: `SpesaPerVoceService` legge dal
                            // giornale, quindi il costo si azzera da sé e tutti e cinque i posti a
                            // valle tornano a posto senza che nessuno li tocchi. È anche ciò che il
                            // docblock di quel servizio **afferma già** — «uno storno azzera».
                            $contoSopravvenienza = Conto::find($copertura['conto_id']);

                            if ($contoSopravvenienza && $contoSopravvenienza->conto_contabile_id) {
                                $scrittura->righe()->create([
                                    'conto_contabile_id' => $contoSopravvenienza->conto_contabile_id,
                                    'tipo_riga' => 'dare',
                                    'importo' => abs($importoCoperturaCents),
                                    'voce_spesa_id' => $contoSopravvenienza->id,
                                    'note' => $fondoSullaVoce
                                        ? 'Storno del debito dell\'esercizio precedente coperto dal fondo: annulla il costo sul capitolo generato dalla fattura pregressa'
                                        : 'Storno della sopravvenienza passiva: annulla il costo sul capitolo generato dalla fattura pregressa',
                                ]);
                            } else {
                                // Senza il mastro non si può scrivere la contropartita giusta: si
                                // torna al comportamento vecchio invece di perdere la riga.
                                $totaleRata0 += $importoCoperturaCents;
                            }
                        } else {
                            $totaleRata0 += $importoCoperturaCents;
                        }
                    }

                    if ($totaleRata0 > 0) {
                        $scrittura->righe()->create([
                            'conto_contabile_id' => $contoPassateGestioni->id,
                            'tipo_riga' => 'dare',
                            'importo' => abs($totaleRata0),
                            'note' => 'Chiusura debito patrimoniale pregresso',
                        ]);
                    }
                }

                if ($eccedenzaCents > 0) {
                    if ($nuovoContoIdPregresso) {
                        $contoSopravv = Conto::find($nuovoContoIdPregresso);
                        if ($contoSopravv && $contoSopravv->conto_contabile_id) {
                            $scrittura->righe()->create([
                                'conto_contabile_id' => $contoSopravv->conto_contabile_id,
                                'tipo_riga' => 'dare',
                                'importo' => abs($eccedenzaCents),
                                'voce_spesa_id' => $contoSopravv->id,
                                'note' => 'Sopravvenienza passiva: eccedenza fattura pregressa',
                            ]);
                        }
                    } else {
                        $scrittura->righe()->create([
                            'conto_contabile_id' => $contoPassateGestioni->id,
                            'tipo_riga' => 'dare',
                            'importo' => abs($eccedenzaCents),
                            'note' => 'Caricamento debito pregresso senza copertura esplicita',
                        ]);
                    }
                }
            } else {
                foreach ($righeProcessate as $riga) {
                    // ⚠️ **Si rimoltiplica per `$moltiplicatore`, e non è un refuso.** Le righe
                    // in `$righeProcessate` hanno il segno del DOCUMENTO già applicato (righe
                    // 97 e 99): su una nota di credito una riga digitata positiva è qui
                    // negativa. Ma il verso della nota lo dà già «il filtro invertitore» in
                    // fondo a questo metodo, che gira l'intera scrittura in un colpo solo.
                    // Quello che serve qui è il segno **naturale** della riga — quello che
                    // l'amministratore ha digitato — altrimenti su una NC ogni riga verrebbe
                    // girata due volte. Poiché il moltiplicatore vale ±1, rimoltiplicare lo
                    // annulla ed è esatto al centesimo.
                    $importoSegnatoRiga = ($riga['importo_imponibile'] + $riga['importo_iva']) * $moltiplicatore;
                    $importoLordoRiga = abs($importoSegnatoRiga);

                    // ⚠️ **Una riga da € 0,00 non produce nessuna scrittura, e non è un caso
                    // di confine: gli XML veri ne sono pieni.** Cinque degli undici file di
                    // collaudo portano righe puramente descrittive — numeri di protocollo,
                    // riferimenti tecnici, intestazioni che introducono le voci successive —
                    // con `PrezzoTotale` a 0.00. Sono contenuto del documento e restano in
                    // `righe_fattura`; ma un DARE di € 0,00 non è una scrittura, è rumore, e
                    // senza questa guardia una riga a zero e senza capitolo finiva nel ramo
                    // «Impossibile allocare la riga» qui sotto: 500 con rollback, e l'intera
                    // fattura persa (Fase 1-bis, reperto 3).
                    //
                    // Il confronto è con lo ZERO esatto, non con `<= 0`: una riga
                    // legittimamente **negativa** — il conguaglio sugli oneri di sistema del
                    // file 06 del collaudo — deve continuare a produrre la sua scrittura.
                    if ($importoLordoRiga === 0) {
                        continue;
                    }

                    // ⚠️ **Il segno della riga sceglie il LATO, non si butta via.** Fino alla
                    // beta.17 qui c'era `abs()` e basta, e ogni riga finiva in DARE con il suo
                    // valore assoluto: una riga negativa — lo storno «Oneri di sistema» che
                    // ogni bolletta gas porta dentro una fattura ordinaria — invece di
                    // *ridurre* il DARE lo *aumentava*. L'AVERE, che nasce da `$netto` cioè da
                    // una somma già con segno, restava giusto: da lì lo sbilancio, pari a due
                    // volte la riga negativa, e `DoubleEntryValidator` respingeva l'intera
                    // fattura («Sbilancio rilevato tra DARE e AVERE»). La guardia dello zero
                    // qui sopra dichiarava già legittima la riga negativa; mancava il passo
                    // dopo. In partita doppia l'importo è sempre positivo ed è `tipo_riga` a
                    // portare il verso: una riga negativa è un AVERE **sullo stesso conto**,
                    // che è anche il modo in cui il resto del sistema già la legge
                    // (`SpesaPerVoceService` netta dare − avere per capitolo).
                    $versoRiga = $importoSegnatoRiga < 0 ? 'avere' : 'dare';

                    if (! empty($riga['immobile_id'])) {
                        $scrittura->righe()->create([
                            'conto_contabile_id' => $contoCreditiCondomini->id,
                            'tipo_riga' => $versoRiga,
                            'importo' => $importoLordoRiga,
                            'voce_spesa_id' => null,
                            'immobile_id' => $riga['immobile_id'],
                            'note' => 'Anticipazione spesa ad personam (Art. 63)',
                        ]);
                    } elseif (! empty($riga['conto_id'])) {
                        $mastroDellaVoce = $this->mastroDellaVoce(Conto::find($riga['conto_id']), $condominioId);
                        if ($mastroDellaVoce !== null) {
                            $scrittura->righe()->create([
                                'conto_contabile_id' => $mastroDellaVoce,
                                'tipo_riga' => $versoRiga,
                                'importo' => $importoLordoRiga,
                                'voce_spesa_id' => $riga['conto_id'],
                                'immobile_id' => null,
                            ]);
                        } else {
                            throw new \Exception("Integrità compromessa: Manca l'ancoraggio in Partita Doppia per il capitolo di spesa.");
                        }
                    } else {
                        throw new \Exception('Integrità compromessa: Impossibile allocare la riga (nessun immobile e nessun conto associato).');
                    }
                }
            }

            $anagraficaPrincipale = $fornitore->referenti()->first();

            // ⚠️ **Anche la testata sceglie il lato dal segno, non solo le righe di dettaglio.**
            // Dare il verso calcolato alle righe e lasciarlo fisso qui è mezza correzione, e si
            // rompe sul documento che vale meno di zero: la bolletta in cui il conguaglio a
            // credito supera il consumo del periodo (riga +€ 50,00 e storno −€ 100,00). Lì le
            // righe scrivono DARE 6100 / AVERE 12200, e una testata cablata su «avere»
            // aggiungerebbe altri 6100 dalla parte sbagliata: ricomparirebbe «Sbilancio
            // rilevato», cioè il messaggio che questa beta esiste per far sparire, spostato dal
            // livello della riga a quello del documento (Fase 1-bis, rilievo 3).
            //
            // Il segno da guardare è quello **naturale** — prima del moltiplicatore — per la
            // stessa ragione delle righe: il verso della nota di credito lo dà l'invertitore
            // qui sotto, e leggere `$netto` (già moltiplicato) la farebbe girare due volte.
            $nettoNaturale = $totaleDoc - $ritenuta;

            // Debito verso Fornitore — AVERE su una fattura normale, DARE quando il documento
            // è a credito perché gli storni di riga superano gli addebiti.
            $scrittura->righe()->create([
                'conto_contabile_id' => $contoDebiti->id,
                'tipo_riga' => $nettoNaturale < 0 ? 'dare' : 'avere',
                'importo' => abs($nettoNaturale),
                'anagrafica_id' => $anagraficaPrincipale ? $anagraficaPrincipale->id : null,
            ]);

            // AVERE 2: Debito verso Erario (Ritenute)
            if ($ritenuta > 0) {
                $contoErario = ContoContabile::where('condominio_id', $condominioId)
                    ->where('ruolo', 'debiti_erario_ritenute')
                    ->first();

                if (! $contoErario) {
                    throw new \Exception('Errore Piano dei Conti: Manca il Conto Mastro Ritenute.');
                }

                $scrittura->righe()->create([
                    'conto_contabile_id' => $contoErario->id,
                    'tipo_riga' => 'avere',
                    'importo' => abs($ritenuta),
                    'anagrafica_id' => $anagraficaPrincipale ? $anagraficaPrincipale->id : null,
                    'note' => $ritenutaCalcolo->nota,
                ]);
            }

            // Sforo con strategia fondo riserva — beta.19: NESSUNA riga contabile qui.
            // La coppia DARE fondo / AVERE sopravvenienze che si scriveva in questo
            // punto era una promessa senza conferma: muoveva il fondo alla
            // registrazione della fattura, prima che qualcuno decidesse davvero di
            // usarlo (e col segno passivo, in contraddizione col conto attivo del
            // fondo). Il costo dello sforo resta interamente sul capitolo (righe
            // DARE sopra): il rendiconto dice la verità. Il fondo si muove SOLO
            // quando la copertura 'pianificata' (creata più avanti in questa stessa
            // transazione) viene confermata con un giroconto fondo → banca
            // (RegistraGirocontoAction), che la porta a 'confermata' e la aggancia
            // alla scrittura GIR.

            // =====================================================================
            // IL FILTRO INVERTITORE
            // =====================================================================
            if ($isNotaCredito) {
                DB::table('righe_scritture')
                    ->where('scrittura_id', $scrittura->id)
                    ->update([
                        'tipo_riga' => DB::raw("CASE WHEN tipo_riga = 'dare' THEN 'avere' ELSE 'dare' END"),
                    ]);
            }

            // =====================================================================
            // DOUBLE-ENTRY VALIDATOR (Audit Trail & Rollback)
            // =====================================================================
            DoubleEntryValidator::validateOrFail($scrittura->id);

            $fattura->scritture()->attach($scrittura->id, [
                'importo_allocato' => abs($totaleDoc),
                'tipo' => 'competenza',
            ]);

            event(new FatturaRegistrata($fattura, Auth::id())); // senza una persona, il programma (§7): mai l'utente 1

            return $fattura;
        });
    }

    /**
     * Quanto le righe di una nota tolgono da ogni unità, in centesimi (positivo: la nota riduce l'anticipazione dell'unità). Le righe hanno
     * il segno del documento, come `$righeProcessate` e come le righe salvate: con `$moltiplicatore` −1 la riduzione è il loro opposto.
     *
     * @param  iterable<array<string, mixed>>  $righe
     * @return array<int, int> per unità
     */
    public static function riduzioniPerUnita(iterable $righe, int $moltiplicatore): array
    {
        $perUnita = [];
        foreach ($righe as $riga) {
            if (! empty($riga['immobile_id'])) {
                $perUnita[(int) $riga['immobile_id']] = ($perUnita[(int) $riga['immobile_id']] ?? 0)
                    + ((int) $riga['importo_imponibile'] + (int) $riga['importo_iva']) * $moltiplicatore;
            }
        }

        return $perUnita;
    }

    /**
     * Perché una nota del fornitore **senza la fattura che rettifica** non si registra, o non si modifica (Coda 313, decisione 160) — o
     * null. Una sua riga toglie da un'unità a cui una rata emessa ha chiesto una spesa ad personam (`RataQuote::rateEmesseConAdPersonam`):
     * se la nota rettifica quella spesa, la toglie dall'unità una seconda volta, dopo la chiusura delle emissioni, e l'unità resta a credito
     * senza persona. Il programma non sa quale fattura la nota rettifica, e non la sceglie al posto dell'amministratore: la nota si registra
     * collegata, e la scala della nota collegata dice la strada per quella fattura (`FatturaPassiva::motivoBloccoNotaCollegata`).
     *
     * Con `$prima` (le riduzioni per unità prima della modifica, {@see riduzioniPerUnita()}) si guardano solo le unità che la modifica riduce
     * di più: correggere una data o una descrizione, o ridurre la nota, riscrive la stessa scrittura, o una che toglie meno.
     *
     * @param  list<array<string, mixed>>  $righeProcessate  le righe della nota, con il segno del documento
     * @param  array<int, int>|null  $prima
     */
    public static function motivoNotaSenzaFatturaSuSpesaChiesta(array $righeProcessate, int $moltiplicatore, ?array $prima = null): ?string
    {
        $unita = array_keys(array_filter(self::riduzioniPerUnita($righeProcessate, $moltiplicatore),
            fn (int $n, int $u) => $n > 0 && $n > ($prima[$u] ?? 0), ARRAY_FILTER_USE_BOTH));
        $voci = \App\Models\Gestionale\RataQuote::rateEmesseConAdPersonam($unita);
        if ($voci === []) {
            return null;
        }
        $sue = array_values(array_intersect($unita, array_merge(...array_column($voci, 'unita'))));
        $una = array_sum(array_map(fn (array $v) => count($v['rate']), $voci)) === 1;
        $apre = 'La nota non dice quale fattura rettifica, e su ' . \App\Models\Gestionale\RataQuote::elencoUnita($sue) . ' '
            . \App\Models\Gestionale\RataQuote::fraseRateEmesse($voci) . ' con una spesa ad personam: ';
        $chiesta = ($una ? 'quella rata ha' : 'quelle rate hanno') . ' già chiesto ai condòmini.';
        // Se la nota rettifica una fattura di quei piani, collegata si rifiuta finché il piano non è tolto (`FatturaPassiva::motivoSpesaAdPersonamGiaChiesta`):
        // la strada lo dice subito, non al secondo rifiuto (FS-1 della forma semplice).
        // Un piano che un passaggio di titolarità tiene fermo non si elimina finché il passaggio c'è: i passi sono quelli del pulsante «Ricalcola».
        $piani = \App\Models\Gestionale\PianoRate::whereIn('id', array_column($voci, 'piano_id'))->orderBy('id')->get();
        $sePiano = count($voci) === 1
            ? '; se è una fattura del piano rate «' . $voci[0]['piano'] . '», prima ' . ($piani->first()?->stradaDelPianoConguagliato() ?? ($piani->first()?->haIncassiRegistrati()
                ? 'storna gli incassi registrati sulle sue rate, annulla le emissioni, riporta il piano in bozza ed eliminalo'
                : 'annulla le emissioni, riporta il piano in bozza ed eliminalo')) . '.'
            : '; se è una fattura di uno di quei piani, prima per quel piano storna gli incassi registrati sulle sue rate, se ce ne sono, annulla le '
                . 'emissioni, riportalo in bozza ed eliminalo'
                . (($fermi = \App\Models\Gestionale\PianoRate::fraseDeiPianiConguagliati($piani)) === null ? '' : '; ' . $fermi) . '.';

        return $prima === null
            ? $apre . 'senza la fattura il programma non sa se la nota toglie dall\'unità una spesa che ' . $chiesta
                . ' Scegli la fattura che la nota rettifica («Fattura che la nota rettifica») e registrala collegata a quella fattura' . $sePiano
            : $apre . 'la modifica toglierebbe dall\'unità più di prima, e senza la fattura il programma non sa se toglie una spesa che ' . $chiesta
                . ' Collega prima la nota alla fattura che rettifica («Collega a una fattura»), poi modificala' . $sePiano;
    }

    /**
     * L'eccedenza di una pregressa sulle coperture dichiarate, in centesimi: la parte che diventa una copertura
     * «sopravvenienza» e finisce in un piano (decisione 26, 1.11.0-beta.35). La stessa aritmetica di
     * `registraFattura()`: totale = imponibile + imposta (quella dichiarata vince sull'aliquota), meno le coperture.
     */
    public static function eccedenzaPregressaCents(array $data): int
    {
        $imponibile = (int) round(((float) ($data['imponibile_pregresso'] ?? 0)) * 100);
        $imposta = isset($data['imposta_pregressa'])
            ? (int) round(((float) $data['imposta_pregressa']) * 100)
            : (int) round(($imponibile * (float) ($data['aliquota_iva_pregressa'] ?? 22)) / 100);
        $coperto = 0;
        // La regola della richiesta la chiama anche quando la validazione è già fallita: un `coperture` che non è una
        // lista, o una voce che non è un array, non deve diventare un errore 500 (R8 della Fase 1-bis).
        foreach (is_array($data['coperture'] ?? null) ? $data['coperture'] : [] as $copertura) {
            if (is_array($copertura)) {
                $coperto += (int) round(((float) ($copertura['importo'] ?? 0)) * 100);
            }
        }

        return abs($imponibile + $imposta) - $coperto;
    }

    /**
     * Coda 754 (4), 1.12.0-beta.14: la nota della copertura dal fondo di una pregressa, con le parole della spesa fuori preventivo dell'anno (Coda 693) e
     * la sua origine: «Copertura del debito dell'esercizio precedente «Debito 2025 Idraulica» (delibera del 15/10/2026)», o con l'urgenza «(art. 1135 c.c.):»
     * e il giustificativo. È la sola traccia della scelta fatta nella finestra: i dati della finestra non si salvano sulla pregressa (`registraFattura`).
     */
    public static function notaDellaCoperturaPregressa(array $logLegale): string
    {
        $voce = 'Copertura del debito dell\'esercizio precedente «'.trim((string) ($logLegale['nome_voce'] ?? '')).'»';
        if (($logLegale['origine_decisionale'] ?? null) === 'gestione_corrente') {
            $motivo = trim((string) ($logLegale['motivazione_urgenza'] ?? '')) ?: trim((string) ($logLegale['motivazione_sforo'] ?? ''));

            return $voce.' (art. 1135 c.c.)'.($motivo !== '' ? ': '.$motivo : '');
        }

        return $voce.(! empty($logLegale['data_assemblea'])
            ? ' (delibera del '.Carbon::parse($logLegale['data_assemblea'])->format('d/m/Y').')'
            : ' (delibera assembleare)');
    }

    /**
     * Coda 742 (1.12.0-beta.14): perché la modifica non cambia la composizione di una fattura che sta in un piano delle fatture (in bozza: approvato, la
     * modifica è già ferma, `motivoBloccoModifica`) — o null. Il piano mette a rate la riga su una voce a € 0 solo se la fattura non ha righe di un'unità né
     * «Fuori preventivo» (`VoceFuoriDalPreventivo`), e la sua cifra (`importo_collegato`) non dice quali righe chiede: una riga di un'unità aggiunta farebbe
     * uscire la riga sulla voce dal piano, e il «Ricalcola» darebbe tutta la cifra alla riga dell'unità (€ 1.400,00 del tetto chiesti a un condòmino solo,
     * nella revisione); tolta, la riga sulla voce entrerebbe nel piano. Il programma non sa quali righe il piano chiedeva: si ferma e dice di togliere prima
     * la fattura dal piano. Le altre correzioni (gli importi, le descrizioni, le date) passano come prima.
     *
     * @param  list<array<string, mixed>>  $righeNuove  le righe del modulo
     */
    public static function motivoComposizioneNelPiano(FatturaPassiva $fattura, array $righeNuove): ?string
    {
        $piano = $fattura->pianiRate()->orderBy('piani_rate.id')->first();
        if ($piano === null) {
            return null;
        }
        $righePrima = $fattura->righe()->get(['id', 'conto_id', 'immobile_id', 'is_sopravvenienza']);
        $prese = VoceFuoriDalPreventivo::idDellaFattura((int) $fattura->id);
        $segnatePrima = [];
        foreach ($righePrima as $r) {
            if ($r->is_sopravvenienza) {
                $segnatePrima[self::chiaveRigaFuoriPreventivo($r->conto_id, $r->immobile_id)] = true;
            }
        }
        // Le righe nuove come le scriverà la modifica: il segno «Fuori preventivo» resta solo dove c'era.
        $mistaDopo = false;
        $sulleVociDopo = [];
        foreach ($righeNuove as $r) {
            $immobile = $r['immobile_id'] ?? null;
            $conto = empty($immobile) ? ($r['conto_id'] ?? null) : null;
            if (! empty($immobile) || isset($segnatePrima[self::chiaveRigaFuoriPreventivo($conto, $immobile)])) {
                $mistaDopo = true;
            } elseif (! empty($conto)) {
                $sulleVociDopo[] = (int) $conto;
            }
        }
        // Una voce della riga presa resta «a € 0» per il piano anche se ha preso una cifra in un altro piano: la riga resta presa finché il piano c'è.
        // L'importo delle voci è quello dell'esercizio della fattura, come per le righe già scritte (decisione 1138).
        $vociPrese = $righePrima->whereIn('id', $prese)->pluck('conto_id')->map(fn ($id) => (int) $id)->all();
        $aZeroDopo = $mistaDopo ? [] : array_values(array_unique(array_merge(VoceFuoriDalPreventivo::vociAZero($sulleVociDopo,
            $fattura->esercizio_id === null ? null : (int) $fattura->esercizio_id),
            array_intersect($sulleVociDopo, $vociPrese))));
        if (($prese !== []) === ($aZeroDopo !== [])) {
            return null;
        }
        $nomeDellaVoce = fn (array $ids) => (string) DB::table('conti')->whereIn('id', $ids)->orderBy('nome')->value('nome');
        $dove = "La fattura è nel piano rate «{$piano->nome}»" . ((is_object($piano->stato) ? $piano->stato->value : $piano->stato) === 'bozza' ? ', in bozza' : '');
        $cosa = $prese !== []
            ? ', che ne mette a rate la riga su «' . $nomeDellaVoce($righePrima->whereIn('id', $prese)->pluck('conto_id')->all()) . '», a € 0 nel preventivo: '
                . ($mistaDopo ? 'con una riga di un\'unità o «Fuori preventivo» quella riga uscirebbe dal piano (resterebbe al conguaglio del rendiconto)'
                    : 'con questa modifica nessuna riga resterebbe su una voce a € 0') . ', e il piano dividerebbe la sua cifra su altre righe'
            : ': con questa modifica la sua riga su «' . $nomeDellaVoce($aZeroDopo) . '», a € 0 nel preventivo e oggi al conguaglio del rendiconto, entrerebbe nel '
                . 'piano, e il piano dividerebbe la sua cifra anche su di lei';

        // Con una riga di un'unità o «Fuori preventivo» la riga sulla voce a € 0 non torna nel piano delle fatture (il carrello offre le sole righe che la
        // fattura mista mette a rate): la frase dice dove va, invece di promettere «mettila di nuovo a rate».
        $dopo = $prese !== [] && $mistaDopo
            ? 'poi modifica la fattura. Con la fattura mista la riga su «' . $nomeDellaVoce($righePrima->whereIn('id', $prese)->pluck('conto_id')->all()) . '» non '
                . 'torna nel piano delle fatture (il carrello offre solo le righe dell\'unità o «Fuori preventivo»): resta al conguaglio del rendiconto, o la chiedi '
                . '«Dalle voci» con la voce e la sua cifra'
            : 'poi modifica la fattura e mettila di nuovo a rate';

        return $dove . $cosa . '. Il programma non sa quali righe il piano chiedeva: togli prima la fattura dal piano (in un piano delle fatture una fattura sola '
            . 'non si stacca: elimina il piano dalla sua pagina), ' . $dopo . '; le altre fatture del piano, se ce ne sono, tornano disponibili per un piano nuovo.';
    }

    /**
     * Coda 981 (decisione 1190): la regola «la gestione non è dell'esercizio» sta anche qui, non solo nelle richieste (`PerimetroFattura`). Lo storno, e
     * ogni altra strada che chiama il servizio direttamente, non scrive su una gestione che l'esercizio non ha; una gestione senza esercizi resta ammessa,
     * come nel modulo. La frase è quella delle pagine (`VoceDellaGestione::fraseFuoriDallEsercizio`, Coda 982), sotto `gestione_id`.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    private static function rifiutaGestioneFuoriDallEsercizio(mixed $gestioneId, mixed $esercizioId): void
    {
        $gestione = filter_var($gestioneId, FILTER_VALIDATE_INT);
        $esercizio = filter_var($esercizioId, FILTER_VALIDATE_INT);
        if ($gestione === false || $esercizio === false) {
            return;
        }
        if (($rifiuto = VoceDellaGestione::rifiutoPerLaFattura($gestione, $esercizio)) !== null) {
            throw \Illuminate\Validation\ValidationException::withMessages(['gestione_id' => $rifiuto]);
        }
    }

    /** La nota di uno storno nello stesso esercizio della scrittura della sua fattura (Coda 981). */
    private static function eLoSpecchioDellaFattura(?int $stornoDellaFatturaId, mixed $esercizioId): bool
    {
        $esercizio = filter_var($esercizioId, FILTER_VALIDATE_INT);
        if ($stornoDellaFatturaId === null || $esercizio === false) {
            return false;
        }
        $dellaFattura = DB::table('fattura_scrittura as fs')->join('scritture_contabili as sc', 'sc.id', '=', 'fs.scrittura_contabile_id')
            ->where('fs.fattura_passiva_id', $stornoDellaFatturaId)->where('sc.tipo_movimento', 'fattura_acquisto')->orderBy('sc.id')->value('sc.esercizio_id');

        return $dellaFattura !== null && (int) $dellaFattura === $esercizio;
    }

    /**
     * La voce dell'addebito di una riga assegnata a una sola unità (`righe_fattura.conto_addebito_id`): la voce scelta sulla riga, se è una voce di spesa
     * del piano dei conti di questo condominio e della gestione della fattura (o di un piano senza gestione). Altrimenti nessuna, e l'addebito va come
     * una riga senza voce: decide il passaggio. La Request controlla già il condominio; qui si ricontrolla perché storno e importazione chiamano il
     * servizio senza passare da lei, e la voce viene dal browser.
     */
    private static function voceDellAddebito(mixed $contoId, int $condominioId, mixed $gestioneId): ?int
    {
        $id = filter_var($contoId, FILTER_VALIDATE_INT);
        if ($id === false || $id <= 0) {
            return null;
        }
        $gestione = filter_var($gestioneId, FILTER_VALIDATE_INT);
        $voce = DB::table('conti as c')->join('piani_conti as pc', 'pc.id', '=', 'c.piano_conto_id')
            ->where('c.id', $id)->where('pc.condominio_id', $condominioId)->whereIn('c.tipo', Conto::TIPI_DI_SPESA)
            ->when($gestione !== false, fn ($q) => $q->where(fn ($w) => $w->whereNull('pc.gestione_id')->orWhere('pc.gestione_id', $gestione)))
            ->value('c.id');

        return $voce === null ? null : (int) $voce;
    }

    /**
     * Il periodo di una pregressa si chiude prima dell'esercizio in cui la fattura si registra? (decisione 26). Un
     * confronto solo per la regola della richiesta e per l'avviso del carrello. Le date passano da Carbon: la regola
     * `date` accetta anche formati non ISO («15-06-2026»), e il confronto fra stringhe li sbagliava in tutti e due i
     * versi (R7 della Fase 1-bis). Si confrontano giorni di calendario, non istanti: «2026-01-01T00:00:00+01:00» è il primo
     * giorno dell'esercizio anche se in UTC è ancora il 31/12 (verifica delle correzioni). Una data che non si legge non si
     * giudica: la segnala già la regola `date`.
     */
    /**
     * Coda 687 (decisione 507): come si riconosce una riga «Fuori preventivo» fra prima e dopo una modifica, che cancella e riscrive le righe. La riga comune
     * sta sulla voce tecnica creata alla registrazione (sotto «Integrazioni Straordinarie (Scudo Legale)»), quella di un'unità sull'unità, senza voce.
     */
    public static function chiaveRigaFuoriPreventivo(mixed $contoId, mixed $immobileId): string
    {
        return ! empty($immobileId) ? 'u:' . (int) $immobileId : 'c:' . (int) $contoId;
    }

    public static function periodoChiusoPrimaDellEsercizio(mixed $al, mixed $inizioEsercizio): ?bool
    {
        if (blank($al) || blank($inizioEsercizio) || ! is_string($al) && ! $al instanceof \DateTimeInterface) {
            return null;
        }
        try {
            return \Carbon\Carbon::parse($al)->toDateString() < \Carbon\Carbon::parse($inizioEsercizio)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    public function motivoBloccoModifica(FatturaPassiva $fattura): ?string
    {
        if ($fattura->stato_pagamento === StatoPagamentoFattura::STORNATA || ($fattura->dati_extra['is_stornata'] ?? false)) {
            return 'Fattura già stornata: non modificabile.';
        }

        // Le guardie qui sotto mandano allo storno. Se lo storno oggi è rifiutato — la fattura sta in un piano che non ha
        // incassato, o ha pagamenti (`FatturaPassiva::motivoBloccoStorno()`) — il motivo lo dice, con la via: prima una
        // pregressa in un piano in bozza si sentiva dire «usa lo storno», e lo storno la rifiutava (verifica delle
        // correzioni della Fase 1-bis, 1.11.0-beta.35).
        $viaStorno = fn (string $perche, string $via = 'usa lo storno.') => ($blocco = $fattura->motivoBloccoStorno())
            ? "{$perche}: si corregge con lo storno, che però ora non è possibile. {$blocco}"
            : "{$perche}: {$via}";

        if ($fattura->stato_pagamento !== StatoPagamentoFattura::APERTA) {
            return $viaStorno('La fattura ha già un pagamento registrato');
        }

        $statoEsercizio = DB::table('esercizi')->where('id', $fattura->esercizio_id)->value('stato');
        if (\App\Models\Esercizio::statoChiusoAllaScrittura($statoEsercizio)) {
            // G20, X03: nel terminato si modifica ancora; in un anno approvato o bloccato si storna (tabella stato × azione).
            return $viaStorno("La fattura appartiene a un esercizio {$statoEsercizio}");
        }

        if ($fattura->is_pregresso) {
            return $viaStorno('Le fatture pregresse non sono modificabili direttamente');
        }

        if ($fattura->coperture()->where('tipo_copertura', 'sopravvenienza')->exists()) {
            return $viaStorno('La fattura ha coperture di sopravvenienza');
        }

        // Beta.19: la copertura fondo — pianificata o confermata — fotografa lo sforo
        // al momento della registrazione. aggiornaFattura ricrea le scritture ma non
        // le coperture: una modifica lascerebbe un importo di copertura stantio,
        // confermabile con un giroconto sbagliato.
        if ($fattura->coperture()->where('tipo_copertura', 'fondo_riserva')->exists()) {
            return $viaStorno('La fattura ha una copertura dal fondo di riserva', 'usa lo storno e registrala di nuovo.');
        }

        if ($fattura->stato_approvazione === 'sforo_motivato') {
            return $viaStorno('La fattura ha uno sforo in attesa di ratifica assembleare');
        }

        // Coda 1014: lo sforo ordinario si approva con il rendiconto, ma i suoi importi sono fotografati come quelli dell'urgente: stessa strada.
        if ($fattura->eSforoOrdinario()) {
            return $viaStorno('La fattura è registrata oltre il preventivo, da approvare con il rendiconto', 'usa lo storno e registrala di nuovo.');
        }

        // Le strategie conguaglio/rata integrativa non creano coperture, quindi il
        // controllo sul fondo non le vede: dopo la ratifica (sforo_motivato →
        // approvata) la fattura tornava modificabile, con motivazione e importo
        // dello sforo in dati_extra riferiti a cifre che l'assemblea non ha mai
        // visto. Stessa regola della copertura: la ratifica fotografa la fattura.
        if (! empty($fattura->dati_extra['override_budget'])) {
            return $viaStorno('Lo sforo di questa fattura è stato motivato e ratificato in assemblea', 'usa lo storno e registrala di nuovo.');
        }

        // Controllo piano rate, su OGNI piano che contiene la fattura (Coda 156, 1.11.0-beta.35): una fattura si può
        // dividere fra più piani — il carrello offre il residuo — e la guardia leggeva solo la prima riga della tabella
        // ponte, senza ordine: con la prima parte in un piano in bozza e la seconda in uno approvato la fattura restava
        // modificabile. Conta il piano più avanzato, con la regola unica di modifica, eliminazione e storno
        // (`FatturaPassiva::pianiConGrado()`, R1 della Fase 1-bis): la modifica mandava allo storno anche dove lo storno
        // lascia la fattura nel piano, che continua a chiederla. Fra i gradi del piano, solo quello che ha già incassato
        // manda allo storno (le guardie sopra lo fanno per altre ragioni, con `$viaStorno`).
        if ($voce = $fattura->pianoAlGrado('incassato', 'emesso', 'approvato')) {
            $nome = $voce['piano']->nome;

            return match ($voce['grado']) {
                'incassato' => $fattura->motivoBloccoStorno()
                    ?? "La fattura è nel piano rate «{$nome}», che ha già incassato rate, o crediti già compensati o rimborsati: usa lo storno.",
                'emesso' => "La fattura è nel piano rate «{$nome}», che ha già rate emesse: annulla le emissioni e riportalo in bozza per modificarla.",
                'approvato' => "La fattura è nel piano rate «{$nome}», che è approvato: riportalo in bozza per modificarla.",
            };
        }

        return null;
    }

    /**
     * Perché la fattura non cambia esercizio nella modifica (1.13.0-beta.2, decisione 1097): si sposta solo una fattura
     * senza pagamenti registrati e non messa in un piano rate, nemmeno in bozza. Il pagamento sta nell'esercizio della sua data e il piano nel suo: con la
     * fattura in un altro anno, il pagamento chiuderebbe un debito che quell'anno non ha più, e il piano chiederebbe una spesa di un altro rendiconto. Il
     * pagamento stornato non conta più: dopo lo storno la fattura è di nuovo aperta. Null quando si sposta.
     */
    public static function motivoBloccoSpostamento(FatturaPassiva $fattura): ?string
    {
        $documento = $fattura->tipo_documento === 'nota_credito' ? 'La nota di credito' : 'La fattura';
        if ($fattura->stato_pagamento !== StatoPagamentoFattura::APERTA) {
            return $fattura->tipo_documento === 'nota_credito'
                ? 'La nota di credito è già usata in un pagamento: storna il pagamento, poi spostala.'
                : 'La fattura ha già pagamenti: stornali, poi spostala.';
        }

        $piano = DB::table('piano_rate_fatture')->join('piani_rate', 'piani_rate.id', '=', 'piano_rate_fatture.piano_rate_id')
            ->where('piano_rate_fatture.fattura_passiva_id', $fattura->id)->orderBy('piani_rate.id')->value('piani_rate.nome')
            // La spesa di una riga già chiesta con un addebito o divisa in un piano (`righe_riparto.riga_fattura_id`): anche quella sta nel piano.
            ?? DB::table('righe_riparto')->join('righe_fattura', 'righe_fattura.id', '=', 'righe_riparto.riga_fattura_id')
                ->join('piani_rate', 'piani_rate.id', '=', 'righe_riparto.piano_rate_id')
                ->where('righe_fattura.fattura_passiva_id', $fattura->id)->orderBy('piani_rate.id')->value('piani_rate.nome');
        if ($piano !== null) {
            return "{$documento} è nel piano rate «{$piano}»: toglila dal piano, poi spostala.";
        }

        return null;
    }

    /**
     * Aggiorna una fattura passiva aperta, ricreando le scritture contabili.
     *
     * Permessa solo per fatture ordinarie completamente aperte (nessun pagamento,
     * nessuna sopravvenienza, non pregresse, non in sforo pendente, esercizio aperto):
     * i motivi sono in `motivoBloccoModifica()`. Con la fattura in un piano rate vale la
     * regola unica di `FatturaPassiva::pianiConGrado()` (1.11.0-beta.35): piano approvato o
     * con rate emesse → si riporta in bozza (annullando le emissioni) e si modifica; piano
     * che ha già incassato → storno.
     *
     * Effetti collaterali:
     *  - Il task Inbox `pagamento_fornitore` segue la fattura: giorno, importo e descrizione (Coda 947)
     *  - Il numero_protocollo è immutabile (identificativo contabile)
     *  - Non riemette FatturaRegistrata (evita duplicazione task Inbox)
     *
     * @param  FatturaPassiva  $fattura  La fattura da aggiornare (con relazioni caricate).
     * @param  array  $data  I nuovi dati validati (stessa struttura di registraFattura, senza fornitore_id e tipo_documento).
     *
     * @throws FatturaModificaVietataException Se la fattura non può essere modificata direttamente.
     */
    public function aggiornaFattura(FatturaPassiva $fattura, array $data): FatturaPassiva
    {
        // L'esercizio scelto nella modifica (decisione 1097): l'in corso o il terminato, se la fattura si sposta (`motivoBloccoSpostamento`). Senza la
        // chiave resta il suo. Prima delle altre regole, così la frase dice che cosa fare per spostarla.
        $esercizioScelto = isset($data['esercizio_id']) && $data['esercizio_id'] !== '' ? (int) $data['esercizio_id'] : (int) $fattura->esercizio_id;
        if ($esercizioScelto !== (int) $fattura->esercizio_id) {
            $motivo = self::motivoBloccoSpostamento($fattura)
                ?? (\App\Models\Esercizio::query()->where('condominio_id', $fattura->condominio_id)->whereKey($esercizioScelto)
                    ->whereIn('stato', \App\Models\Esercizio::SCRIVIBILI)->exists()
                    ? null : 'La fattura si sposta solo nell\'esercizio in corso o in quello terminato del condominio.');
            if ($motivo !== null) {
                throw \Illuminate\Validation\ValidationException::withMessages(['esercizio_id' => $motivo]);
            }
        }

        // Coda 981: la gestione del modulo deve essere dell'esercizio scelto, come nella richiesta (`UpdateFatturaRequest`).
        self::rifiutaGestioneFuoriDallEsercizio($data['gestione_id'] ?? null, $esercizioScelto);

        if ($motivo = $this->motivoBloccoModifica($fattura)) {
            throw new FatturaModificaVietataException($motivo);
        }
        if ($motivo = self::motivoComposizioneNelPiano($fattura, (array) ($data['righe'] ?? []))) {
            throw new FatturaModificaVietataException($motivo);
        }

        // ── Snapshot before (per audit trail e aggiornamento Inbox) ─────────
        $dataScadenzaBefore = $fattura->data_scadenza?->format('Y-m-d');
        $importoBefore = $fattura->netto_a_pagare;

        // ── Transazione atomica ──────────────────────────────────────────────
        // «A chi va» la spesa di un'unità fuori dal periodo del piano (`SceltaSpesaSenzaPeriodo`) è legata alla riga, e le righe si riscrivono: la scelta
        // si legge prima e si rimette sulla riga nuova che combacia (unità, voce, importo); quella che non combacia resta tolta, scritta nel registro del
        // piano. Fuori dal gesto della fattura, nella stessa transazione: il campo del piano ha la sua riga, con com'era e com'è.
        $scelteDiPrima = AChiVaLaSpesaVecchia::scelteDellaFattura((int) $fattura->id);

        // Il registro delle modifiche: i dati della fattura nella sua riga, le scritture riscritte in un gesto solo (mai una riga per riga di giornale).
        // Le scelte dei passaggi già in una coppia: se la modifica le toglie, la coppia nei saldi resta, e la pagina lo dice dopo il salvataggio.
        $nelleCoppie = self::scelteNelleCoppie((int) $fattura->id);
        $this->scelteDelPassaggioTolte = [];
        $aggiornata = DB::transaction(fn () => tap(RegistroModifiche::durante(GestiDelRegistro::fatturaModificata($fattura), function () use ($fattura, $data, $dataScadenzaBefore, $importoBefore, $esercizioScelto) {

            // Il netto della fattura che questa nota rettifica, prima della modifica (Coda 165). `false`: non serve.
            // L'importo della nota prima della modifica: il tetto di una nota contestata scatta solo se cresce (W3).
            $importoNotaPrima = abs((int) $fattura->totale_documento);
            $nettoRettificataPrima = ($fattura->tipo_documento === 'nota_credito' && $fattura->fattura_rettificata_id !== null)
                ? NettoNoteCollegate::perFattura((int) $fattura->fattura_rettificata_id)
                : false;

            // 1. Pulizia scritture esistenti (identico a destroy())
            $fattura->load('righe', 'documenti', 'scritture', 'coperture');
            // Coda 313 (decisione 160): quanto la nota toglieva da ogni unità prima della modifica (la guardia della nota senza fattura, sotto).
            $riduzioniPrima = $fattura->tipo_documento === 'nota_credito'
                ? self::riduzioniPerUnita($fattura->righe->map(fn ($r) => $r->only(['immobile_id', 'importo_imponibile', 'importo_iva']))->all(), -1)
                : [];
            // Solo le scritture della fattura (la competenza): quelle di un pagamento stornato restano legate, perché sono del pagamento e del suo storno.
            // Prima si toglievano tutte, e dopo lo storno di un pagamento la modifica cadeva sulla chiave del pagamento («stornali, poi spostala»).
            $scritture = $fattura->scritture->filter(function ($sc) {
                $tipo = $sc->pivot->tipo ?? null;

                return ($tipo instanceof \BackedEnum ? $tipo->value : $tipo) === \App\Enums\TipoAllocazioneFattura::COMPETENZA->value;
            })->unique('id')->values();

            // Coda 687 (decisione 507): la gestione e il segno «Fuori preventivo» si leggono prima di cancellare scritture e righe. Fino alla 1.12.0-beta.11
            // la gestione arrivava solo dal modulo, che partiva dall'ordinaria (prova B4), e il segno si scriveva sempre spento (prova B1): una fattura della
            // straordinaria modificata anche solo nella scadenza finiva sull'ordinaria, e una «Fuori preventivo» non si metteva più a rate.
            $gestionePrima = $fattura->gestioneDellaFattura();
            $segnatePrima = [];
            foreach ($fattura->righe as $rigaPrima) {
                if ($rigaPrima->is_sopravvenienza) {
                    $segnatePrima[self::chiaveRigaFuoriPreventivo($rigaPrima->conto_id, $rigaPrima->immobile_id)] = true;
                }
            }
            // Coda 742: le voci delle righe che un piano delle fatture ha preso. Le righe si riscrivono, e il segno della riga presa si rimette sulle righe
            // nuove delle stesse voci: senza, una modifica che non cambia la composizione faceva uscire la riga dal piano appena la voce aveva una cifra.
            $vociPresePrima = DB::table('righe_fattura')->where('fattura_passiva_id', $fattura->id)
                ->where(fn ($q) => VoceFuoriDalPreventivo::prese($q))->pluck('conto_id')->map(fn ($id) => (int) $id)->unique()->values()->all();

            $fattura->scritture()->detach($scritture->pluck('id')->all());

            // Le righe si cancellano in blocco, senza gli eventi: la guardia si chiede qui, prima (1.13.0-beta.2, A4).
            \App\Services\Gestionale\Esercizi\GuardiaDegliEsercizi::controllaLeScritture($scritture->pluck('id'), 'le scritture della fattura modificata');
            foreach ($scritture as $scrittura) {
                $scrittura->righe()->delete();
                $scrittura->forceDelete();
            }

            // 2. Pulizia righe fattura
            $fattura->righe()->delete();

            // 3. Aggiorna testata fattura (campi modificabili — protocollo e fornitore sono immutabili)
            $fattura->update([
                'numero_documento' => $data['numero_documento'],
                'data_documento' => $data['data_documento'],
                'data_scadenza' => $data['data_scadenza'],
                // La competenza si modifica dall'edit come le altre date (B2, S6): la fattura arriva qui
                // solo se `motivoBloccoModifica` è nullo, cioè fuori da ogni piano approvato.
                'competenza_dal' => $data['competenza_dal'] ?? null,
                'competenza_al' => $data['competenza_al'] ?? null,
                'modalita_pagamento' => $data['modalita_pagamento'],
                'iban_fornitore' => $data['iban_fornitore'] ?? null,
                'conto_corrente_id' => $data['conto_corrente_id'] ?? $fattura->conto_corrente_id,
                // L'esercizio scelto (decisione 1097): le scritture tolte qui sopra si rifanno lì, al giorno di `giornoNelGiornale`.
                'esercizio_id' => $esercizioScelto,
            ]);

            // 4. Ricalcola imponibile, IVA e ritenuta dalle nuove righe
            $fornitore = Fornitore::with('referenti')->findOrFail($fattura->fornitore_id);
            $isNotaCredito = ($fattura->tipo_documento === 'nota_credito');
            $moltiplicatore = $isNotaCredito ? -1 : 1;

            // L'imposta che il documento dichiara per ogni gruppo IVA, gia ripartita fra le
            // righe che vi appartengono. Vuota quando il documento non dichiara i propri
            // riepiloghi (fattura digitata a mano): allora si calcola come si e sempre fatto.
            $ivaDistribuita = self::distribuisciImpostaDichiarata($data, $fattura);

            $imponibileTotale = 0;
            $ivaTotale = 0;
            $righeProcessate = [];
            $righeRitenuta = [];

            foreach ($data['righe'] as $indiceRiga => $rigaInput) {
                $impRiga = (int) round($rigaInput['importo_imponibile'] * 100);
                $aliq = (float) $rigaInput['aliquota_iva'];
                // Se il documento dichiara la propria imposta, quella vince: la somma degli
                // arrotondamenti di riga non e l'imposta del documento, ed e la differenza
                // fra 10,05 e 10,06 sulla bolletta del file 06 dei collaudi.
                // Priorita: (1) l'imposta dichiarata dal documento, distribuita; (2) quella che
                // il chiamante impone riga per riga -- e lo storno, che deve essere lo specchio
                // esatto della fattura e non una sua riapprossimazione; (3) il calcolo per riga
                // di sempre, per la fattura digitata a mano.
                $ivaRiga = $ivaDistribuita[$indiceRiga]
                    ?? (isset($rigaInput['importo_iva_dichiarata'])
                        ? (int) round($rigaInput['importo_iva_dichiarata'] * 100)
                        : (int) round(($impRiga * $aliq) / 100));

                $imponibileTotale += $impRiga;
                $ivaTotale += $ivaRiga;

                $contoIdRiga = $rigaInput['conto_id'] ?? null;
                // La riga di un'unità non sta sulla voce comune; la voce scelta resta come voce dell'addebito, come alla registrazione.
                $voceDellAddebito = null;
                if (! empty($rigaInput['immobile_id'])) {
                    $voceDellAddebito = self::voceDellAddebito($contoIdRiga, (int) $fattura->condominio_id, $data['gestione_id'] ?? $gestionePrima);
                    $contoIdRiga = null;
                }

                // Coda 687 (decisione 507): la riga che era «Fuori preventivo» resta tale, sulla stessa voce tecnica o sulla stessa unità. Una riga nuova
                // non lo diventa da qui: la richiesta lo rifiuta (`UpdateFatturaRequest`), e il segno acceso arriva solo su una riga che lo aveva.
                $chiaveRiga = self::chiaveRigaFuoriPreventivo($contoIdRiga, $rigaInput['immobile_id'] ?? null);
                $restaFuoriPreventivo = isset($segnatePrima[$chiaveRiga]);

                $righeProcessate[] = [
                    'descrizione' => $rigaInput['descrizione'],
                    'importo_imponibile' => $impRiga * $moltiplicatore,
                    'aliquota_iva' => $aliq,
                    'importo_iva' => $ivaRiga * $moltiplicatore,
                    'conto_id' => $contoIdRiga,
                    'immobile_id' => $rigaInput['immobile_id'] ?? null,
                    'conto_addebito_id' => $restaFuoriPreventivo ? null : $voceDellAddebito,
                    'is_sopravvenienza' => $restaFuoriPreventivo,
                    'concorre_base_ritenuta' => filter_var($rigaInput['concorre_base_ritenuta'] ?? true, FILTER_VALIDATE_BOOLEAN),
                    'natura_riga_ritenuta' => $rigaInput['natura_riga_ritenuta'] ?? null,
                ];

                $righeRitenuta[] = [
                    'importo_imponibile' => $impRiga,
                    'concorre_base_ritenuta' => filter_var($rigaInput['concorre_base_ritenuta'] ?? true, FILTER_VALIDATE_BOOLEAN),
                ];
            }

            // Ritenuta — stessa logica di registraFattura(): NC di default esclusa,
            // storno la propaga esplicitamente (design §8 punti 2 e 3).
            $richiestaApplicazioneRitenuta = $data['applica_ritenuta'] ?? ! $isNotaCredito;

            // ⚠️ **Coda 123, 04/09/2026.** Una NC nata da uno storno porta una ritenuta
            // GIÀ CONGELATA sull'importo reale dell'originale (`StornoFatturaController`
            // passa `ritenuta_override` a `registraFattura()`, che la persiste in
            // `dati_extra.fiscal.ritenuta_details` — vedi il commento lì). Ricalcolarla
            // qui con `RitenutaService::calcola()` interroga l'anagrafica **attuale** del
            // fornitore: se cambia fra lo storno e questa modifica (es. diventa
            // forfetario), un salvataggio che tocca solo una descrizione o una data
            // ricalcolerebbe una ritenuta diversa da quella davvero registrata — riaprendo
            // lo stesso residuo fantasma su 2201/2202 che l'override dello storno
            // (design §8 punto 2) doveva chiudere, stavolta dalla porta della modifica
            // invece che da quella dello storno. Il congelamento si applica solo se
            // l'imponibile non è cambiato: una NC da storno non dovrebbe mai vedere le
            // proprie righe alterate in importo (il suo imponibile è per definizione lo
            // specchio dell'originale), ma se succede il ricalcolo dal vivo resta l'unica
            // opzione sensata, perché un importo congelato non avrebbe più relazione con
            // un imponibile diverso da quello per cui era stato calcolato.
            //
            // ⚠️ **La fonte di verità è la fattura ORIGINALE, non la nota stessa** — e non è
            // un dettaglio di stile: è la correzione di un difetto che la prima stesura di
            // questa coda aveva introdotto, trovato dalla revisione avversariale del
            // 05/09/2026 e provato con una sonda. Leggendo i campi della nota si costruiva
            // una tagliola su DUE salvataggi: il primo con l'imponibile alterato passava dal
            // ramo dal vivo e — poiché il passo 5 riscrive `ritenuta_details` e
            // `importo_ritenuta` in ogni caso — cancellava il valore congelato dalla nota;
            // il secondo, tornato all'imponibile giusto, congelava lo ZERO appena scritto,
            // rendendo **permanente** il residuo fantasma sul 2202 che questa coda esiste per
            // impedire. Misurato: ritenuta 0 e € 40,00 di AVERE senza contropartita.
            // L'originale non ha questo problema perché è immodificabile per costruzione —
            // `motivoBloccoModifica()` rifiuta ogni fattura già stornata — quindi il valore
            // congelato resta recuperabile anche dopo un salvataggio uscito dal binario.
            $eNotaDaStorno = ! empty($fattura->dati_extra['nota_storno'] ?? null);

            $originaleStornato = $eNotaDaStorno
                ? FatturaPassiva::where('condominio_id', $fattura->condominio_id)
                    ->where('dati_extra->stornata_da_id', $fattura->id)
                    ->first()
                : null;

            // Il ripiego sulla nota serve alle note nate prima che lo storno scrivesse
            // `stornata_da_id`: peggiore dell'originale, ma meglio del ricalcolo dal vivo,
            // che su un fornitore cambiato azzera la ritenuta in silenzio.
            $fonteCongelamento = $originaleStornato ?? $fattura;

            if ($eNotaDaStorno && ! $originaleStornato) {
                Log::warning('Coda 123: nota da storno senza originale raggiungibile, congelamento letto dai campi della nota', [
                    'fattura_id' => $fattura->id,
                ]);
            }

            $imponibileOriginale = abs((int) $fonteCongelamento->importo_imponibile);

            if ($eNotaDaStorno && $imponibileTotale === $imponibileOriginale) {
                $dettagliCongelati = $fonteCongelamento->dati_extra['fiscal']['ritenuta_details'] ?? [];
                $ritenutaCalcolo = RitenutaCalcolo::override(
                    abs((int) $fonteCongelamento->importo_ritenuta),
                    isset($dettagliCongelati['aliquota']) ? (float) $dettagliCongelati['aliquota'] : null,
                    $dettagliCongelati['codice_tributo'] ?? null,
                    isset($dettagliCongelati['imponibile_calcolo']) ? (int) $dettagliCongelati['imponibile_calcolo'] : null,
                );
            } else {
                if ($eNotaDaStorno) {
                    // Caso anomalo: le righe di una NC da storno sono state alterate in
                    // importo. Non blocchiamo il salvataggio — non è lo scenario che
                    // questa coda chiude — ma il ricalcolo dal vivo che segue non è più
                    // protetto dal congelamento, e vale la pena saperlo se succede.
                    // Non è più una condanna definitiva: rimettendo l'imponibile
                    // dell'originale, il salvataggio successivo ritrova il valore congelato
                    // là dove nessuno può averlo toccato.
                    Log::warning('Coda 123: NC da storno modificata con imponibile diverso dall\'originale, ritenuta ricalcolata dal vivo', [
                        'fattura_id' => $fattura->id,
                        'imponibile_originale' => $imponibileOriginale,
                        'imponibile_nuovo' => $imponibileTotale,
                    ]);
                }

                $ritenutaCalcolo = app(RitenutaService::class)->calcola(
                    $fornitore,
                    $righeRitenuta,
                    $imponibileTotale,
                    $richiestaApplicazioneRitenuta,
                    Carbon::parse($data['data_documento'] ?? $fattura->data_documento),
                );
            }

            $ritenuta = $ritenutaCalcolo->importo;
            $datiRitenuta = $ritenutaCalcolo->toLegacyDatiExtra();

            $totaleDoc = $imponibileTotale + $ivaTotale;
            $netto = ($totaleDoc - $ritenuta) * $moltiplicatore;

            // 5. Aggiorna importi sulla fattura
            $datiExtra = $fattura->dati_extra ?? [];
            // La chiave `competenza` di prima della beta.31 (`{dal:'',al:''}` scritta a vuoto dal form): le
            // colonne sono la sola sede, e una riga che passa dall'edit non se la porta più dietro.
            unset($datiExtra['competenza']);
            $datiExtra['fiscal']['ritenuta_details'] = $datiRitenuta;
            $datiExtra['fiscal']['motivo_esclusione_ritenuta'] = $this->motivoEsclusioneRitenuta($ritenutaCalcolo, $data);
            // La nota del motivo «Altro», come in registrazione (dove `fiscal` si fonde intero): si salva quella mandata finché la ritenuta resta
            // spenta; riaccesa, la nota vecchia non resta su una fattura che la ritenuta ce l'ha.
            $datiExtra['fiscal']['motivo_esclusione_ritenuta_note'] = $ritenutaCalcolo->applicata
                ? null
                : ($data['dati_extra']['fiscal']['motivo_esclusione_ritenuta_note'] ?? null);

            $fattura->update([
                'importo_imponibile' => $imponibileTotale * $moltiplicatore,
                'importo_iva' => $ivaTotale * $moltiplicatore,
                'importo_ritenuta' => $ritenuta * $moltiplicatore,
                'totale_documento' => $totaleDoc * $moltiplicatore,
                'netto_a_pagare' => $netto,
                'dati_extra' => $datiExtra,
            ]);

            // 6. Ricrea righe
            $fattura->righe()->createMany($righeProcessate);
            if ($vociPresePrima !== []) {
                DB::table('righe_fattura')->where('fattura_passiva_id', $fattura->id)->whereIn('conto_id', $vociPresePrima)->whereNull('immobile_id')
                    ->where(fn ($q) => $q->where('is_sopravvenienza', false)->orWhereNull('is_sopravvenienza'))->update(['is_rateizzata' => true]);
            }

            // Coda 165 (1.11.0-beta.36): una nota collegata che, modificata, riduce di più la fattura che rettifica
            // segue la scala della registrazione. Il confronto è fra il netto letto all'inizio della transazione e
            // quello riletto adesso, con le righe nuove: gli stessi numeri che useranno carrello e motore.
            if ($nettoRettificataPrima !== false) {
                $rettificata = FatturaPassiva::with(['pianiRate', 'noteCollegate', 'righe', 'coperture'])
                    ->lockForUpdate()->find($fattura->fattura_rettificata_id);
                $statoNota = is_object($fattura->stato_approvazione) ? $fattura->stato_approvazione->value : $fattura->stato_approvazione;
                $importoContestata = $statoNota === 'contestata' ? abs((int) $fattura->totale_documento) : 0;
                if ($rettificata && ($motivo = $rettificata->motivoBloccoModificaNota($nettoRettificataPrima, 'modifica la nota', $importoContestata, $importoContestata > 0 ? $importoNotaPrima : 0))) {
                    throw new \App\Exceptions\Gestionale\NotaCreditoCollegamentoVietatoException($motivo);
                }
                // Coda 313 (decisione 160): la modifica che toglie di più da un'unità a cui una rata emessa ha chiesto la spesa ad personam
                // della fattura. Le unità che la nota riduce come prima, o meno, non cambiano niente di quello che le rate hanno chiesto.
                $piuDiPrima = array_filter(self::riduzioniPerUnita($righeProcessate, $moltiplicatore),
                    fn (int $n, int $u) => $n > 0 && $n > ($riduzioniPrima[$u] ?? 0), ARRAY_FILTER_USE_BOTH);
                // Limite L4: anche la parte che toglie da un'unità più di quanto la fattura le addebita (`FatturaPassiva::motivoNotaOltreLaFattura`).
                if ($rettificata && $piuDiPrima !== [] && ($motivo = $rettificata->motivoSpesaAdPersonamGiaChiesta('nota', 'modifica la nota', array_keys($piuDiPrima))
                    ?? $rettificata->motivoNotaOltreLaFattura('nota', $piuDiPrima, (int) $fattura->id))) {
                    throw new \App\Exceptions\Gestionale\NotaCreditoCollegamentoVietatoException($motivo);
                }
                // Con un piano che ha incassato: la modifica si salva dopo una conferma, chiesta con un secondo invio —
                // il numero «dopo» esiste solo qui, a righe scritte (R5 della Fase 1-bis).
                if ($rettificata && ! filter_var($data['conferma_avviso_nota'] ?? false, FILTER_VALIDATE_BOOLEAN)
                    && ($avviso = $rettificata->avvisoModificaNota($nettoRettificataPrima))) {
                    throw new \App\Exceptions\Gestionale\NotaCreditoAvvisoDaConfermareException($avviso);
                }
            }

            // Coda 313 (decisione 160): la nota senza fattura che, modificata, toglie di più da un'unità a cui una rata emessa ha chiesto una
            // spesa ad personam. La nota nata da uno storno no: la sua guardia è quella dello storno.
            if ($isNotaCredito && $fattura->fattura_rettificata_id === null && ! $fattura->eNataDaStorno()
                && ($motivo = self::motivoNotaSenzaFatturaSuSpesaChiesta($righeProcessate, $moltiplicatore, $riduzioniPrima))) {
                throw new \App\Exceptions\Gestionale\NotaCreditoCollegamentoVietatoException($motivo);
            }

            // Coda 165: una fattura con note collegate non scende sotto quanto le note già rettificano — la stessa regola
            // del collegamento, «mai oltre il totale» (domanda aperta della Fase 1-bis).
            if ($fattura->tipo_documento === 'fattura') {
                // Un'istanza fresca: importi e righe si leggono come sono adesso, dentro la transazione.
                if ($motivo = FatturaPassiva::with('noteCollegate')->find($fattura->id)?->motivoBloccoModificaFatturaRettificata()) {
                    throw new \App\Exceptions\Gestionale\NotaCreditoCollegamentoVietatoException($motivo);
                }
            }

            // 7. Ricrea scrittura contabile con la stessa logica di registraFattura()
            $contoDebiti = ContoContabile::where('condominio_id', $fattura->condominio_id)
                ->where('ruolo', 'debiti_fornitori')
                ->firstOrFail();

            $contoCreditiCondomini = ContoContabile::where('condominio_id', $fattura->condominio_id)
                ->where('ruolo', 'crediti_condomini')
                ->firstOrFail();

            // Coda 687 (decisione 507): la gestione che il modulo manda (la pagina parte da quella della fattura), o quella della fattura. Il ripiego di prima
            // leggeva le scritture dopo averle staccate, e non trovava niente. La fattura la ricorda, con la scrittura.
            $gestioneId = $data['gestione_id'] ?? $gestionePrima;
            if ((int) $fattura->gestione_id !== (int) $gestioneId) {
                $fattura->update(['gestione_id' => $gestioneId]);
            }

            $scrittura = ScritturaContabile::create([
                'condominio_id' => $fattura->condominio_id,
                'esercizio_id' => $fattura->esercizio_id,
                'gestione_id' => $gestioneId,
                'data_registrazione' => DateHelper::oggiUtente(),
                'data_competenza' => self::giornoNelGiornale((int) $fattura->condominio_id, (int) $fattura->esercizio_id, $fattura->data_documento,
                    $fattura->competenza_al?->toDateString()),
                'numero_protocollo' => $fattura->numero_protocollo, // immutabile
                'causale' => self::causaleDellaFattura("Ft. {$fattura->numero_documento} - ", (string) $fornitore->ragione_sociale, ' [modifica]'),
                'tipo_movimento' => 'fattura_acquisto',
                'stato' => 'registrata',
            ]);

            // Righe DARE
            $anagraficaPrincipale = $fornitore->referenti()->first();

            foreach ($righeProcessate as $riga) {
                // ⚠️ Rimoltiplicazione per `$moltiplicatore` come nella registrazione: qui le
                // righe hanno già il segno del documento, e il verso della nota di credito lo
                // dà l'invertitore in fondo. Serve il segno naturale della riga — vedi il
                // commento esteso in `registraFattura()`.
                $importoSegnatoRiga = ($riga['importo_imponibile'] + $riga['importo_iva']) * $moltiplicatore;
                $importoLordoRiga = abs($importoSegnatoRiga);

                // ⚠️ Stessa guardia della registrazione, e per lo stesso motivo: una riga da
                // € 0,00 — quelle puramente descrittive che gli XML veri portano — non produce
                // nessuna scrittura, e senza questo `continue` finiva nel ramo «impossibile
                // allocare la riga» qui sotto. Qui pesa di più che nella registrazione: una
                // fattura importata con una riga descrittiva sarebbe diventata **non
                // modificabile**, perché ogni tentativo di salvataggio esplodeva (Fase 1-bis,
                // reperto 3, avvertenza del critico avversariale).
                if ($importoLordoRiga === 0) {
                    continue;
                }

                // ⚠️ Stesso verso della registrazione, e per la stessa ragione — vedi il
                // commento lungo in `registraFattura()`. Qui però il difetto mordeva due
                // volte: una fattura con una riga negativa non solo non si registrava, ma
                // nemmeno si **rimodificava**, perché `aggiornaFattura()` ricostruisce la
                // scrittura da zero e ripassava dallo stesso `abs()`.
                $versoRiga = $importoSegnatoRiga < 0 ? 'avere' : 'dare';

                if (! empty($riga['immobile_id'])) {
                    $scrittura->righe()->create([
                        'conto_contabile_id' => $contoCreditiCondomini->id,
                        'tipo_riga' => $versoRiga,
                        'importo' => $importoLordoRiga,
                        'voce_spesa_id' => null,
                        'immobile_id' => $riga['immobile_id'],
                        'note' => 'Anticipazione spesa ad personam (Art. 63)',
                    ]);
                } elseif (! empty($riga['conto_id'])) {
                    $mastroDellaVoce = $this->mastroDellaVoce(Conto::find($riga['conto_id']), (int) $fattura->condominio_id);
                    if ($mastroDellaVoce !== null) {
                        $scrittura->righe()->create([
                            'conto_contabile_id' => $mastroDellaVoce,
                            'tipo_riga' => $versoRiga,
                            'importo' => $importoLordoRiga,
                            'voce_spesa_id' => $riga['conto_id'],
                        ]);
                    } else {
                        throw new \Exception("Integrità compromessa: manca l'ancoraggio in Partita Doppia per il capitolo di spesa.");
                    }
                } else {
                    throw new \Exception('Integrità compromessa: impossibile allocare la riga (nessun immobile e nessun conto associato).');
                }
            }

            // Riga Debito verso Fornitore — stesso verso calcolato della registrazione, e per
            // la stessa ragione: vedi il commento esteso in `registraFattura()`.
            $nettoNaturale = $totaleDoc - $ritenuta;

            $scrittura->righe()->create([
                'conto_contabile_id' => $contoDebiti->id,
                'tipo_riga' => $nettoNaturale < 0 ? 'dare' : 'avere',
                'importo' => abs($nettoNaturale),
                'anagrafica_id' => $anagraficaPrincipale?->id,
            ]);

            // Riga AVERE — Debito verso Erario (se ritenuta)
            if ($ritenuta > 0) {
                $contoErario = ContoContabile::where('condominio_id', $fattura->condominio_id)
                    ->where('ruolo', 'debiti_erario_ritenute')
                    ->firstOrFail();

                $scrittura->righe()->create([
                    'conto_contabile_id' => $contoErario->id,
                    'tipo_riga' => 'avere',
                    'importo' => abs($ritenuta),
                    'anagrafica_id' => $anagraficaPrincipale?->id,
                    'note' => $ritenutaCalcolo->nota,
                ]);
            }

            // Inverti righe se nota di credito
            if ($isNotaCredito) {
                DB::table('righe_scritture')
                    ->where('scrittura_id', $scrittura->id)
                    ->update([
                        'tipo_riga' => DB::raw("CASE WHEN tipo_riga = 'dare' THEN 'avere' ELSE 'dare' END"),
                    ]);
            }

            // 8. Double-Entry Validator
            DoubleEntryValidator::validateOrFail($scrittura->id);

            // 9. Attach pivot competenza
            $fattura->scritture()->attach($scrittura->id, [
                'importo_allocato' => abs($totaleDoc),
                'tipo' => 'competenza',
            ]);

            // 10. Il «Pagare» segue la fattura modificata: giorno, importo e descrizione si riscrivono; portata a zero si chiude, tornata da pagare
            //     riapre quello chiuso dal programma o nasce se manca (Coda 947, decisioni 1032 e 1047).
            //
            // ⚠️ La gestione dell'allegato NON vive più qui (Coda 102, 1.11.0-beta.12):
            // allegare un documento passava da questo metodo, che riscrive tutte le
            // scritture contabili per un file — e il ramo cancellava ogni allegato
            // esistente prima di salvarne uno solo. I due difetti sono la stessa causa:
            // l'allegato era saldato al form contabile. Ora si allega da
            // FatturaPassivaService::aggiungiDocumento(), che non tocca contabilità né
            // allegati preesistenti — vedi FatturaPassivaController::storeDocumento().
            $nuovaScadenza = $fattura->fresh()->data_scadenza;
            app(\App\Services\Gestionale\Inbox\CompitoPagareDellaFattura::class)->segui($fattura);

            // 11. Audit trail
            Log::info("FatturaPassiva #{$fattura->id} modificata da utente #".(Auth::id() ?? 0), [
                'netto_a_pagare_before' => $importoBefore,
                'netto_a_pagare_after' => $fattura->fresh()->netto_a_pagare,
                'data_scadenza_before' => $dataScadenzaBefore,
                'data_scadenza_after' => $nuovaScadenza?->format('Y-m-d'),
            ]);

            return $fattura->fresh();
        }), fn () => AChiVaLaSpesaVecchia::riportaDopoLaModifica((int) $fattura->id, $scelteDiPrima)));
        $this->scelteDelPassaggioTolte = self::tolteDaUnaCoppia((int) $fattura->id, $nelleCoppie);

        return $aggiornata;
    }

    /** @var list<string> le frasi dell'ultima modifica della fattura sulle scelte dei passaggi già in una coppia che non sono tornate sulla riga nuova */
    private array $scelteDelPassaggioTolte = [];

    /**
     * Dopo `aggiornaFattura()`: le scelte fatte in un passaggio su una spesa di questa fattura, con una cifra nella coppia, che la modifica ha tolto (la
     * riga è cambiata: unità, voce o importo; o la fattura ora ha il periodo). La coppia scritta nei saldi resta com'è: la frase lo dice, perché la pagina
     * lo mostri dopo il salvataggio.
     *
     * @return list<string>
     */
    public function scelteDelPassaggioTolte(): array
    {
        return $this->scelteDelPassaggioTolte;
    }

    /**
     * Le scelte dei passaggi con una cifra nella coppia sulle righe della fattura, lette prima della modifica: per ognuna il passaggio e la frase da dire
     * se dopo la modifica non è tornata su una riga nuova.
     *
     * @return list<array{subentro_id: int, frase: string}>
     */
    private static function scelteNelleCoppie(int $fatturaId): array
    {
        return DB::table('scelte_spese_nel_passaggio as s')->join('righe_fattura as rf', 'rf.id', '=', 's.riga_fattura_id')->join('subentri as sub', 'sub.id', '=', 's.subentro_id')
            ->leftJoin('anagrafiche as u', 'u.id', '=', 's.anagrafica_uscente_id')->leftJoin('anagrafiche as e', 'e.id', '=', 's.anagrafica_entrante_id')
            ->where('rf.fattura_passiva_id', $fatturaId)->where('s.importo_nella_coppia', '!=', 0)->orderBy('s.id')
            ->get(['s.subentro_id', 's.importo_nella_coppia', 'rf.descrizione', 'sub.decorrenza', 'u.nome as uscente', 'e.nome as entrante'])
            ->map(fn ($r) => ['subentro_id' => (int) $r->subentro_id, 'frase' => sprintf(
                'Con la modifica la riga %s della fattura è cambiata: la scelta fatta nel passaggio del %s si toglie, e il conguaglio di %s fra %s e %s resta com\'è.',
                filled($r->descrizione) ? '«' . $r->descrizione . '»' : 'dell\'unità', \Carbon\CarbonImmutable::parse(substr((string) $r->decorrenza, 0, 10))->format('d/m/Y'),
                MoneyHelper::format(abs((int) $r->importo_nella_coppia)), $r->uscente ?? '?', $r->entrante ?? '?')])->all();
    }

    /**
     * @param  list<array{subentro_id: int, frase: string}>  $prima  {@see scelteNelleCoppie()}, letto prima della modifica
     * @return list<string>
     */
    private static function tolteDaUnaCoppia(int $fatturaId, array $prima): array
    {
        $righe = DB::table('righe_fattura')->where('fattura_passiva_id', $fatturaId)->pluck('id')->all();

        return array_values(array_map(fn (array $p) => $p['frase'], array_filter($prima, fn (array $p) => ! DB::table('scelte_spese_nel_passaggio')
            ->where('subentro_id', $p['subentro_id'])->whereIn('riga_fattura_id', $righe ?: [0])->exists())));
    }

    /**
     * Il mastro su cui va la riga di una voce: quello della voce, oppure — per una voce di spesa nata senza (le voci importate prima della
     * Coda 113, o per un'altra strada) — quello che le darebbe il salvataggio a mano, scritto sulla voce. È la regola di
     * `CreazioneDellaVoce::contoContabile()`, che dalla 1.12.0-beta.14 crea il mastro che il condominio non ha più (lo cancella
     * l'amministratore, e la migrazione dell'aggiornamento non lo ricrea): prima la fattura si fermava su «Integrità compromessa».
     * Una voce di entrata senza mastro resta `null`, e la fattura si ferma come prima: il suo capitolo è una voce di spesa.
     */
    private function mastroDellaVoce(?Conto $voce, int $condominioId): ?int
    {
        if ($voce === null) {
            return null;
        }

        if ($voce->conto_contabile_id) {
            return (int) $voce->conto_contabile_id;
        }

        if (VociDiEntrataNelMastro::diEntrata((string) $voce->tipo)) {
            return null;
        }

        $mastro = CreazioneDellaVoce::contoContabile($condominioId, (string) ($voce->tipo_spesa ?: 'standard'), (string) $voce->tipo);
        $voce->conto_contabile_id = $mastro;
        $voce->save();

        return $mastro;
    }

    /**
     * Allega un documento a una fattura già registrata (Coda 102, 1.11.0-beta.12).
     *
     * Deliberatamente FUORI dalla transazione contabile: un allegato non è un fatto
     * contabile e non deve costare né una riscrittura delle scritture né passare dalla
     * guardia `motivoBloccoModifica()`. È il motivo per cui questo metodo non chiama
     * `aggiornaFattura()` — chiamarlo per un solo file avrebbe voluto dire tornare
     * esattamente al difetto che risolve.
     *
     * Nessuna guardia sullo stato della fattura, di proposito: un documento è una prova,
     * non riscrive un bilancio. Consentito anche a esercizio chiuso — decisione di
     * Vincenzo, 01/09/2026.
     *
     * Non cancella gli allegati esistenti (a differenza del vecchio ramo in
     * aggiornaFattura()): morphMany regge già più righe, il difetto era solo qui.
     */
    public function aggiungiDocumento(FatturaPassiva $fattura, UploadedFile $file): Documento
    {
        return $this->creaDocumentoFattura($fattura, $file);
    }

    /**
     * Il salvataggio vero e proprio, condiviso fra registraFattura() e
     * aggiungiDocumento(): stesso storage, stessa categoria per chiave stabile
     * (Coda 106), stesso fallback silenzioso se la categoria manca.
     */
    private function creaDocumentoFattura(FatturaPassiva $fattura, UploadedFile $file): Documento
    {
        $path = app(ArchivioDocumenti::class)->salva($file, 'documenti/'.$fattura->condominio_id);

        // ⚠️ **`storeAs()` non solleva se scrive fallisce — restituisce `false`.**
        // Il disco `local` ha `'throw' => false` (config/filesystems.php): un volume
        // pieno o una cartella non scrivibile dopo un redeploy non lanciano
        // un'eccezione, e senza questo controllo `false` finiva a database come
        // `path`, MySQL lo scriveva come stringa "0", e l'amministratore leggeva
        // «Documento allegato con successo» per un file che non esiste da nessuna
        // parte. Trovato dalla revisione avversariale della beta.12, con una sonda
        // che ha riprodotto esattamente questo.
        if ($path === false) {
            throw new \RuntimeException('Impossibile scrivere il file sul disco.');
        }

        try {
            // ⚠️ **Per chiave stabile, non per etichetta.** Cercava `where('name', 'Fatture')`,
            // e bastava che l'amministratore rinominasse la categoria perché ogni allegato di
            // fattura finisse in archivio **senza categoria**, in silenzio (Coda 106).
            // `perFatture()` cerca lo slug e ricade sull'etichetta, quindi trova la categoria
            // in più casi di prima e mai in meno.
            $categoriaFatture = CategoriaDocumento::perFatture();

            $documento = $fattura->documenti()->create([
                'name' => $file->getClientOriginalName(),
                'description' => 'Fattura passiva n. '.$fattura->numero_documento,
                'path' => $path,
                'mime_type' => $file->getMimeType(),
                'file_size' => $file->getSize(),
                'created_by' => Auth::id(),
                'is_published' => false,
                'is_approved' => true,
            ]);

            // ⚠️ **Il legame, non più la colonna** (1.11.0-beta.10). E resta condizionato:
            // se la categoria non c'è l'allegato si salva lo stesso, senza categoria, com'era
            // prima. Toglierlo trasformerebbe una degradazione in un errore in faccia a chi
            // sta allegando un documento.
            if ($categoriaFatture) {
                $documento->categorie()->attach($categoriaFatture->id);
            }
        } catch (\Throwable $e) {
            // ⚠️ **Il file è già sul disco quando questo blocco può fallire.** Senza
            // questo cleanup, un INSERT respinto da MySQL (per esempio un nome file
            // con byte non-UTF-8: errore 1366, trovato dalla revisione avversariale
            // della beta.12) lascia un file orfano che nessuna riga punta più — e
            // ogni tentativo dell'amministratore, dopo l'errore mostrato, ne lascia
            // un altro.
            app(ArchivioDocumenti::class)->elimina($path);

            throw $e;
        }

        return $documento;
    }

    /**
     * Motivo da salvare in dati_extra.fiscal.motivo_esclusione_ritenuta. Il
     * forfetario è un fatto accertato dal servizio (vince sempre); negli
     * altri casi di ritenuta non applicata è quanto l'utente ha dichiarato
     * in fase di registrazione (validato da StoreFatturaRequest/UpdateFatturaRequest).
     */
    private function motivoEsclusioneRitenuta(RitenutaCalcolo $calcolo, array $data): ?string
    {
        if ($calcolo->applicata) {
            return null;
        }

        return $calcolo->motivoEsclusione?->value
            ?? $data['dati_extra']['fiscal']['motivo_esclusione_ritenuta'] ?? null;
    }

    /**
     * Metodo Helper: Crea un Capitolo (Conto) al volo per gestire le Sopravvenienze COMUNI. Pubblico dalla Coda 743: il ripianamento del debito ereditato
     * (`RipianamentoDelDeficit`) crea la sua voce come l'eccedenza di una pregressa.
     *
     * `$esercizioId` è l'esercizio della fattura: se ha la fotografia del preventivo, l'importo va nella fotografia di quell'esercizio e in `conti` (il
     * preventivo dell'esercizio dopo) la voce nasce a € 0,00 (decisioni 1122 (1) e 1138; scettico della tappa 2, B8).
     */
    public function creaContoDinamicoSopravvenienza(int $condominioId, int $gestioneId, int $fornitoreId, array $logLegale, int $importoCent = 0, ?int $esercizioId = null): int
    {
        $nellaFotografia = $esercizioId !== null && $importoCent !== 0 && ImportoDellaVoce::haLaFotografia($esercizioId)
            && DB::table('esercizio_gestione')->where('esercizio_id', $esercizioId)->where('gestione_id', $gestioneId)->exists();

        $pianoConto = PianoConto::where('gestione_id', $gestioneId)->first();
        if (! $pianoConto) {
            throw new \Exception('Nessun Piano dei Conti trovato per la gestione ID: '.$gestioneId);
        }

        $contoContabileSopravvenienza = ContoContabile::firstOrCreate(
            ['condominio_id' => $condominioId, 'ruolo' => 'sopravvenienze_passive'],
            [
                'codice' => 'SOP-'.$condominioId,
                'nome' => 'Sopravvenienze passive',
                'tipo' => ContoContabileTipo::COSTO->value,
                'categoria' => ContoContabileCategoria::COSTI->value,
                'descrizione' => 'Costi imprevisti o relativi a esercizi precedenti.',
                'di_sistema' => true,
                'attivo' => true,
                'livello' => 1,
            ]
        );

        $capitoloPadre = Conto::firstOrCreate(
            [
                'piano_conto_id' => $pianoConto->id,
                'nome' => 'Integrazioni Straordinarie (Scudo Legale)',
                'parent_id' => null,
            ],
            [
                'tipo' => 'spesa',
                'importo' => 0,
                'descrizione' => 'Capitoli generati automaticamente dal sistema.',
                'is_tecnico' => true,
            ]
        );

        $origine = isset($logLegale['origine_decisionale'])
            ? ucfirst(strtolower(str_replace('_', ' ', $logLegale['origine_decisionale'])))
            : 'Gestione corrente';

        $nuovoConto = Conto::create([
            'piano_conto_id' => $pianoConto->id,
            'parent_id' => $capitoloPadre->id,
            'default_fornitore_id' => $fornitoreId,
            'nome' => $logLegale['nome_voce'] ?? 'Spesa Imprevista',
            'tipo' => 'spesa',
            'importo' => $nellaFotografia ? 0 : $importoCent,
            'tipo_ripartizione' => $logLegale['tipo_ripartizione'] ?? 'millesimale',
            'origine_decisionale' => $logLegale['origine_decisionale'] ?? 'gestione_corrente',
            'is_tecnico' => true,
            'note' => implode("\n", array_filter([
                'Origine delibera: '.$origine,
                ! empty($logLegale['motivazione_sforo'])
                    ? 'Motivazione: '.$logLegale['motivazione_sforo']
                    : null,
            ])),
            'conto_contabile_id' => $contoContabileSopravvenienza->id,
        ]);

        // L'evento `created` della voce ha scritto € 0,00 nelle fotografie della gestione (1138): in quella dell'esercizio della fattura va l'importo.
        if ($nellaFotografia && ! ImportoDellaVoce::scriviNellaFotografia($esercizioId, (int) $nuovoConto->id, $importoCent)) {
            // La riga la scrive l'evento `created`; se mancasse, la si scrive qui: l'importo sta nella fotografia, non in `conti`.
            DB::table('fotografie_del_preventivo')->insertOrIgnore(['esercizio_id' => $esercizioId, 'conto_id' => (int) $nuovoConto->id, 'importo' => $importoCent,
                'created_at' => now(), 'updated_at' => now()]);
        }

        if (($logLegale['tipo_ripartizione'] ?? 'millesimale') === 'millesimale' && ! empty($logLegale['tabella_millesimale_id'])) {
            $contoTabellaId = DB::table('conto_tabella_millesimale')->insertGetId([
                'conto_id' => $nuovoConto->id,
                'tabella_id' => $logLegale['tabella_millesimale_id'],
                'coefficiente' => 100.00,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $ripartizioni = [
                ['soggetto' => 'proprietario',  'percentuale' => $logLegale['percentuale_proprietario'] ?? 0],
                ['soggetto' => 'inquilino',     'percentuale' => $logLegale['percentuale_inquilino'] ?? 0],
                ['soggetto' => 'usufruttuario', 'percentuale' => $logLegale['percentuale_usufruttuario'] ?? 0],
            ];

            // 33,4 + 33,3 + 33,3 in virgola mobile non fa 100: senza l'arrotondamento la voce nasceva tutta sul proprietario.
            if (\App\Support\PercentualiDeiSoggetti::somma(array_column($ripartizioni, 'percentuale')) !== 100.0) {
                $ripartizioni = [['soggetto' => 'proprietario', 'percentuale' => 100]];
            }

            foreach ($ripartizioni as $rip) {
                if ($rip['percentuale'] > 0) {
                    DB::table('conto_tabella_ripartizioni')->insert([
                        'conto_tabella_millesimale_id' => $contoTabellaId,
                        'soggetto' => $rip['soggetto'],
                        'percentuale' => $rip['percentuale'],
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }

        return $nuovoConto->id;
    }

    /**
     * La causale della registrazione della fattura, «Ft. {numero} - {ragione sociale}», dentro i 255 caratteri di `scritture_contabili.causale`
     * (Coda 1093): il numero arriva a 50 caratteri e la ragione sociale a 255, e una causale più lunga faceva fallire il salvataggio con un errore del
     * database. Si accorcia la ragione sociale; l'inizio e la fine restano interi.
     */
    public static function causaleDellaFattura(string $inizio, string $ragioneSociale, string $fine = ''): string
    {
        $spazio = 255 - mb_strlen($inizio) - mb_strlen($fine);

        return $inizio . mb_substr($ragioneSociale, 0, max(0, $spazio)) . $fine;
    }

    /**
     * Rilievo M1 dello scettico delle correzioni (1.13.0-beta.3): la parte della fattura mista che si approva con il rendiconto, calcolata dalle righe.
     * Per ogni voce ordinaria (una riga di spesa comune, non «Fuori preventivo», non su un'unità) vale min(le righe della fattura sulla voce; quanto lo
     * speso dell'esercizio con questa fattura supera il preventivo della voce nell'esercizio, mai meno di zero). Le righe sono quelle lorde.
     *
     * @param  array<int, array<string, mixed>>  $righeProcessate  le righe come le scrive la registrazione (centesimi)
     */
    public static function parteOltreIlPreventivoDelleVoci(array $righeProcessate, int $esercizioId): int
    {
        $righePerVoce = [];
        foreach ($righeProcessate as $riga) {
            if (empty($riga['is_sopravvenienza']) && empty($riga['immobile_id']) && ! empty($riga['conto_id'])) {
                $righePerVoce[(int) $riga['conto_id']] = ($righePerVoce[(int) $riga['conto_id']] ?? 0) + (int) $riga['importo_imponibile'] + (int) $riga['importo_iva'];
            }
        }
        $esercizio = $righePerVoce === [] ? null : \App\Models\Esercizio::find($esercizioId);
        if ($esercizio === null) {
            return 0;
        }
        $vociIds = array_keys($righePerVoce);
        $speso = app(SpesaPerVoceService::class)->perEsercizio($esercizio, $vociIds);
        $importi = ImportoDellaVoce::delleVoci(Conto::whereIn('id', $vociIds)->get(['id', 'importo']), $esercizio);

        $parte = 0;
        foreach ($righePerVoce as $voceId => $righe) {
            $oltre = (int) ($speso[$voceId] ?? 0) + $righe - (int) ($importi[$voceId] ?? 0);
            $parte += min(max(0, $righe), max(0, $oltre));
        }

        return $parte;
    }

    /**
     * L'IVA di una riga in registrazione, con le priorità di sempre: (1) l'imposta dichiarata dal documento, distribuita;
     * (2) quella che il chiamante impone riga per riga (lo storno); (3) il calcolo per riga. Estratta perché la legge
     * anche `StoreFatturaRequest` per il tetto della nota collegata: ricalcolando da sé, rifiutava per un centesimo la
     * nota da XML che annulla la sua fattura (V2 della verifica delle correzioni della Fase 1-bis, beta.36).
     *
     * @param  array<int|string, int>  $ivaDistribuita  da `distribuisciImpostaDichiarata`
     */
    public static function ivaDellaRigaCents(array $ivaDistribuita, int|string $indiceRiga, array $riga, int $imponibileRigaCents): int
    {
        return $ivaDistribuita[$indiceRiga]
            ?? (isset($riga['importo_iva_dichiarata'])
                ? (int) round($riga['importo_iva_dichiarata'] * 100)
                : (int) round(($imponibileRigaCents * (float) ($riga['aliquota_iva'] ?? 0)) / 100));
    }

    /** L'IVA del pannello della pregressa: l'imposta dichiarata vince sull'aliquota (vedi `registraFattura`). */
    public static function ivaPregressaCents(array $data, int $imponibileCents): int
    {
        return isset($data['imposta_pregressa'])
            ? (int) round($data['imposta_pregressa'] * 100)
            : (int) round(($imponibileCents * (float) ($data['aliquota_iva_pregressa'] ?? 22)) / 100);
    }

    /**
     * Il totale lordo che `registraFattura` scriverà per questi dati, in centesimi e senza segno: la stessa formula,
     * non una copia. Per la richiesta, che controlla il tetto della nota collegata prima del servizio (V2).
     */
    public static function totaleLordoCents(array $data): int
    {
        if (filter_var($data['is_pregresso'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $imponibile = (int) round(($data['imponibile_pregresso'] ?? 0) * 100);

            return abs($imponibile + self::ivaPregressaCents($data, $imponibile));
        }

        $ivaDistribuita = self::distribuisciImpostaDichiarata($data);
        $totale = 0;
        foreach ((array) ($data['righe'] ?? []) as $indice => $riga) {
            $imponibile = (int) round(((float) ($riga['importo_imponibile'] ?? 0)) * 100);
            $totale += $imponibile + self::ivaDellaRigaCents($ivaDistribuita, $indice, (array) $riga, $imponibile);
        }

        return abs($totale);
    }

    /**
     * Ripartisce fra le righe l'imposta che il documento dichiara nei propri `DatiRiepilogo`.
     *
     * **Perché non basta calcolarla riga per riga.** La fattura elettronica dichiara l'imposta
     * per ogni coppia aliquota/natura, ed è quello il numero che il fornitore chiede. Calcolarla
     * riga per riga significa arrotondare N volte e poi sommare, invece di sommare e arrotondare
     * una volta sola: sul file 06 dei collaudi le tre righe al 22 % (40,61 · 6,93 · −1,80) danno
     * 8,93 + 1,52 − 0,40 = **10,05**, mentre l'imponibile del gruppo (45,74) al 22 % fa **10,06**.
     * Il documento vale € 100,15 e veniva registrato a € 100,14.
     *
     * La regola era già scritta nel progetto e il motore la contraddiceva: il docblock di
     * `FatturaPaFattura::imponibileDichiaratoCents()` dice «è questo il numero da usare per
     * registrare», quello di `sommaRigheCents()` dice «usare questo per registrare è un difetto,
     * non una scorciatoia».
     *
     * **Tre guardie, e nessuna è teorica.**
     *
     * 1. **Peso zero, imposta zero, sempre.** Una riga descrittiva a € 0,00 — i file 04 e 09 ne
     *    hanno — non deve mai ricevere un centesimo: una riga con lordo zero non produce
     *    scrittura contabile, ma con un centesimo di IVA la produrrebbe **senza capitolo**, e
     *    finirebbe nel ramo «impossibile allocare la riga»: 500 con rollback, fattura persa.
     * 2. **Gruppo che non si può normalizzare.** Se le righe di un gruppo sommano a zero, non
     *    c'è proporzione da rispettare: quel gruppo torna al calcolo per riga.
     * 3. **Gruppo senza riepilogo, o riepilogo senza righe.** Si tocca solo ciò che combacia;
     *    tutto il resto resta com'era. Verificato il 06/09/2026 sugli undici file di collaudo:
     *    raggruppando per (aliquota, natura) l'imponibile ricostruito coincide con quello
     *    dichiarato in **tutti e undici**, contributi cassa previdenziale compresi.
     *
     * ⚠️ **La somma delle imposte distribuite vale esattamente l'imposta del gruppo**, perché
     * `distribuisciPesiNormalizzati()` lo garantisce. Non è un dettaglio estetico: `$ivaTotale`
     * finisce nella riga di testata della scrittura contabile, e se le righe non sommassero a
     * quel numero `DoubleEntryValidator` respingerebbe l'intera fattura.
     *
     * @param  array<string, mixed>  $data
     * @return array<int, int>  [indice della riga => imposta in centesimi]. Vuoto se il
     *                          documento non dichiara riepiloghi utilizzabili.
     */
    public static function distribuisciImpostaDichiarata(array $data, ?FatturaPassiva $esistente = null): array
    {
        // ⚠️ **La modifica non riceve il file, quindi non riceve i riepiloghi.** Senza questo
        // ripiego una fattura importata a € 100,15 tornerebbe a € 100,14 al primo salvataggio —
        // bastava correggere una data. È la firma esatta del difetto ② della beta.18: nessun
        // avviso, contabilità in quadratura, importo diverso. Per questo l'imposta dichiarata
        // si conserva in `dati_extra.fiscal.riepiloghi_dichiarati` alla registrazione e si
        // rilegge da lì, invece di essere ricalcolata.
        $riepiloghi = $data['riepiloghi']
            ?? $esistente?->dati_extra['fiscal']['riepiloghi_dichiarati']
            ?? null;
        if (! is_array($riepiloghi) || $riepiloghi === [] || ! isset($data['righe']) || ! is_array($data['righe'])) {
            return [];
        }

        // La chiave del gruppo è la COPPIA aliquota/natura, non la sola aliquota: il tracciato
        // dichiara un riepilogo per coppia, e due blocchi a 0 % con nature diverse sono due
        // gruppi distinti — il file 06 ne ha uno al 22 % e uno a 0 %/N2.2.
        $chiave = static fn ($aliquota, $natura): string => number_format((float) $aliquota, 2, '.', '')
            . '|' . ($natura === null || $natura === '' ? '' : (string) $natura);

        // ⚠️ **Si SOMMA, non si assegna.** Il tracciato ammette piu' blocchi `DatiRiepilogo` sulla
        // stessa coppia (`maxOccurs="unbounded"`, nessun vincolo di unicita' nello schema): due
        // blocchi che differiscono solo per `RiferimentoNormativo` sono legittimi. Con
        // un'assegnazione sopravviveva solo l'ultimo, e l'imposta degli altri spariva.
        //
        // La ragione decisiva non e' pero' quale file possa arrivare: e' che
        // `FatturaPaFattura::impostaDichiarataCents()` somma gia' TUTTI i blocchi con
        // `array_sum`, ed e' quel numero che l'elenco dei file mostra. Sullo stesso documento
        // l'elenco avrebbe detto € 183,00 e la registrazione € 161,00 — due strade dello stesso
        // codice che si contraddicono. Trovato dalla Fase 1-bis della beta.19, da sei lenti.
        $impostaPerGruppo = [];
        $imponibileDichiaratoPerGruppo = [];
        $gruppiSenzaImponibile = [];
        foreach ($riepiloghi as $gruppo) {
            if (! isset($gruppo['aliquota_iva'])) {
                continue;
            }
            $k = $chiave($gruppo['aliquota_iva'], $gruppo['natura'] ?? null);
            $impostaPerGruppo[$k] = ($impostaPerGruppo[$k] ?? 0) + (int) round(($gruppo['imposta'] ?? 0) * 100);

            // ⚠️ **L'assenza dell'imponibile non è uno zero.** Se il gruppo non lo dichiara non
            // abbiamo il metro per giudicare se l'imposta descriva ancora queste righe, e la
            // guardia 4 va semplicemente non applicata — trattare l'assenza come zero la farebbe
            // scattare sempre, spegnendo l'imposta dichiarata su ogni documento.
            if (array_key_exists('imponibile', $gruppo) && is_numeric($gruppo['imponibile'])) {
                $imponibileDichiaratoPerGruppo[$k] = ($imponibileDichiaratoPerGruppo[$k] ?? 0)
                    + (int) round($gruppo['imponibile'] * 100);
            } else {
                $gruppiSenzaImponibile[$k] = true;
            }
        }

        // Un gruppo in cui anche un solo blocco tace l'imponibile non ha un metro attendibile.
        foreach (array_keys($gruppiSenzaImponibile) as $k) {
            unset($imponibileDichiaratoPerGruppo[$k]);
        }

        $pesiPerGruppo = [];
        foreach ($data['righe'] as $i => $riga) {
            $k = $chiave($riga['aliquota_iva'] ?? 0, $riga['natura'] ?? null);
            if (! array_key_exists($k, $impostaPerGruppo)) {
                continue;   // guardia 3: riga di un gruppo che il documento non dichiara
            }
            $pesiPerGruppo[$k][$i] = (int) round(($riga['importo_imponibile'] ?? 0) * 100);
        }

        $distribuita = [];
        foreach ($pesiPerGruppo as $k => $pesi) {
            // guardia 1: le righe a peso zero restano a zero e non entrano nel riparto.
            //
            // ⚠️ **È difensiva, non necessaria — e va detto invece di lasciar credere il
            // contrario.** La Fase 1-bis della beta.19 ha misurato che toglierla non cambia
            // nessun risultato: su 400.000 casi generati con una riga a peso zero e pesi misti,
            // quella riga non riceve mai un centesimo nemmeno senza guardia, perché ha resto 0 e
            // i resti positivi vincono sempre la compensazione. I due test che la nominavano
            // passavano identici senza di essa.
            //
            // Resta perché il costo di sbagliarsi è asimmetrico: una riga a lordo zero non
            // produce scrittura contabile, e un centesimo di IVA sopra la produrrebbe **senza
            // capitolo**, finendo nel ramo «impossibile allocare la riga» — 500 con rollback,
            // fattura persa. Una guardia che non serve costa nulla; quel ramo costa una fattura.
            $conPeso = array_filter($pesi, static fn (int $w): bool => $w !== 0);
            foreach (array_diff_key($pesi, $conPeso) as $i => $_) {
                $distribuita[$i] = 0;
            }
            if ($conPeso === []) {
                continue;
            }

            $somma = array_sum($conPeso);
            if ($somma === 0) {
                continue;   // guardia 2: nessuna proporzione possibile, si torna al calcolo di riga
            }

            // ⚠️ **Guardia 4 — l'imposta dichiarata descrive un imponibile dichiarato.**
            // «Imponibile 45,74, imposta 10,06» e' una frase sola: prenderne la seconda meta'
            // senza controllare la prima significa applicare a righe qualsiasi un numero che
            // descriveva righe precise. Finche' le righe del gruppo sommano all'imponibile che
            // il gruppo dichiara, l'imposta del documento vale; appena divergono, QUEL gruppo —
            // e solo quello — torna al calcolo per riga, che e' il comportamento della beta.18.
            //
            // Fa funzionare il gesto legittimo piu' comune: spezzare una riga da 44,35 in due da
            // 20,00 e 24,35 per addebitarle a capitoli diversi non cambia la somma del gruppo,
            // quindi non costa il centesimo. E fa cedere quello che deve cedere: cambiare un
            // importo, aggiungere o togliere una riga.
            //
            // ⚠️ Il confronto e' sull'imponibile del gruppo, non sul totale del documento: toccare
            // una riga al 22 % non deve disturbare il gruppo a 0 %/N2.2.
            $dichiarato = $imponibileDichiaratoPerGruppo[$k] ?? null;
            if ($dichiarato !== null && array_sum($pesi) !== $dichiarato) {
                foreach ($pesi as $i => $_) {
                    unset($distribuita[$i]);   // anche le righe a peso zero tornano al calcolo di riga
                }

                continue;
            }

            $normalizzati = array_map(static fn (int $w): float => $w / $somma, $conPeso);
            foreach (MoneyHelper::distribuisciPesiNormalizzati($normalizzati, $impostaPerGruppo[$k]) as $i => $iva) {
                $distribuita[$i] = $iva;
            }
        }

        return $distribuita;
    }
}

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Actions\Gestionale\Movimenti;

use App\Helpers\DateHelper;
use App\Enums\TipoMovimentoContabile;
use App\Exceptions\Gestionale\RegolazioneImmediataNonAmmessaException;
use App\Helpers\MoneyHelper;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Services\Gestionale\Esercizi\EsercizioDellaData;
use App\Models\Fornitore;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\ScritturaContabile;
use App\Services\Gestionale\DoubleEntryValidator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Registrazione a regolazione immediata — prima nota diretta costo → banca/cassa.
 *
 * Per i fatti amministrativi che nascono e si estinguono nello stesso momento
 * (imposte di bollo, commissioni bancarie, addebiti automatici, piccole spese):
 * una sola scrittura, nessuna partita fornitore, nessuno stato di pagamento da
 * tracciare.
 *
 *   DARE   conto contabile del capitolo di spesa   importo
 *   AVERE  conto contabile della cassa/banca       importo
 *
 * Non sostituisce il flusso fattura → debito fornitore → pagamento: lo affianca.
 * Il fornitore, se indicato, si scrive sulla registrazione (`fornitore_id`): il registro di
 * contabilità lo nomina. Non movimenta il mastro Debiti v/Fornitori, non genera scadenziario
 * né esposizione.
 *
 * Lo stesso invio due volte con la stessa chiave del modulo (`idempotency_key`) fa una
 * registrazione sola: la seconda volta si rende quella scritta (`wasRecentlyCreated` è falso),
 * cercata dentro il condominio e il tipo di movimento, come il giroconto. La chiave di un altro
 * movimento si rifiuta.
 *
 * Architettura: non è una nuova entità. È la ScritturaContabile che esiste già,
 * senza alcuna FatturaPassiva a monte e quindi senza righe nel pivot
 * fattura_scrittura (cfr. docs/registrazione_e_regolazione_immediata.md §3).
 */
class RegistraRegolazioneImmediataAction
{
    /** Il rifiuto di una voce di entrata: uno solo per la richiesta (sul campo del capitolo) e per l'Action. */
    public static function messaggioVoceDiEntrata(string $nome): string
    {
        return "«{$nome}» è una voce di entrata: la regolazione immediata registra un'uscita di cassa e non si usa per un'entrata. Scegli una voce di spesa.";
    }

    public const CHIAVE_DI_UN_ALTRO_MOVIMENTO = 'La chiave è già usata da un altro movimento: ricarica il modulo.';

    public function execute(array $validated, Condominio $condominio, Esercizio $esercizio): ScritturaContabile
    {
        // L'esercizio e il giorno del giornale li dice la data dell'operazione (1.13.0-beta.2, G06): il terminato se cade lì, l'in corso al suo primo giorno
        // se cade in un anno approvato o bloccato (1096), il rifiuto oltre la fine dell'in corso (1095). L'esercizio del modulo è solo la proposta.
        $dove = EsercizioDellaData::per((int) $condominio->id, (string) $validated['data_operazione']);
        $esercizio = $dove->esercizio;
        $validated['data_operazione'] = $dove->dataNelGiornale;

        $chiave = ! empty($validated['idempotency_key']) ? (string) $validated['idempotency_key'] : null;
        if ($chiave !== null && ($gia = $this->giaRegistrata($chiave, $condominio)) !== null) {
            return $gia;
        }

        try {
            return $this->registra($validated, $condominio, $esercizio, $chiave);
        } catch (QueryException $e) {
            // Due invii insieme con la stessa chiave: il controllo qui sopra non basta, l'indice unico ferma il secondo, che rende il primo.
            if ($chiave !== null && ($gia = $this->giaRegistrata($chiave, $condominio)) !== null) {
                return $gia;
            }
            throw $e;
        }
    }

    /** La regolazione già scritta con questa chiave in questo condominio; la chiave di un altro movimento si rifiuta. */
    private function giaRegistrata(string $chiave, Condominio $condominio): ?ScritturaContabile
    {
        $esistente = ScritturaContabile::withTrashed()->where('idempotency_key', $chiave)->first();
        if ($esistente === null) {
            return null;
        }
        if ((int) $esistente->condominio_id !== (int) $condominio->id || $esistente->tipo_movimento !== TipoMovimentoContabile::REGOLAZIONE_IMMEDIATA
            || $esistente->trashed()) {
            throw new RegolazioneImmediataNonAmmessaException(self::CHIAVE_DI_UN_ALTRO_MOVIMENTO);
        }

        return $esistente;
    }

    private function registra(array $validated, Condominio $condominio, Esercizio $esercizio, ?string $chiave): ScritturaContabile
    {
        $importoCents = MoneyHelper::toCents($validated['importo']);

        if ($importoCents <= 0) {
            throw new RegolazioneImmediataNonAmmessaException(
                'L\'importo di una regolazione immediata deve essere positivo.'
            );
        }

        // ── Guard rail (spec §6): vietata dove serve la struttura del debito ──
        $fornitore = null;

        if (! empty($validated['fornitore_id'])) {
            $fornitore = Fornitore::findOrFail($validated['fornitore_id']);

            // 1. Ritenuta d'acconto: il corrispettivo va spezzato netto/Erario.
            if ($fornitore->soggetto_ritenuta) {
                throw new RegolazioneImmediataNonAmmessaException(
                    "Il fornitore «{$fornitore->ragione_sociale}» è soggetto a ritenuta d'acconto: "
                    .'registra una fattura, così il sistema può separare il netto dovuto al fornitore '
                    .'dalla ritenuta da versare all\'Erario.'
                );
            }
        }

        // 2. Scadenziario / esposizione: se il debito va tracciato nel tempo non è
        //    un fatto che nasce e si estingue nello stesso momento.
        if (! empty($validated['genera_scadenza'])) {
            throw new RegolazioneImmediataNonAmmessaException(
                'La regolazione immediata non alimenta lo scadenziario: se il debito va tracciato '
                .'nel tempo, registra una fattura.'
            );
        }

        return DB::transaction(function () use ($validated, $condominio, $esercizio, $importoCents, $fornitore, $chiave) {

            // ── Capitolo di spesa (DARE) ──────────────────────────────────────
            $capitolo = Conto::findOrFail($validated['conto_id']);

            $pianoConto = $capitolo->pianoConto;
            if (! $pianoConto || $pianoConto->condominio_id !== $condominio->id) {
                throw new RegolazioneImmediataNonAmmessaException(
                    'Il capitolo di spesa selezionato non appartiene a questo condominio.'
                );
            }

            // La regolazione scrive DARE sul costo e AVERE sulla cassa: su un'entrata sarebbe un'uscita di banca che non c'è stata.
            if (Conto::segnoDelTipo((string) $capitolo->tipo) !== 1) {
                throw new RegolazioneImmediataNonAmmessaException(self::messaggioVoceDiEntrata($capitolo->nome));
            }

            if (! $capitolo->conto_contabile_id) {
                throw new RegolazioneImmediataNonAmmessaException(
                    "Il capitolo «{$capitolo->nome}» non ha un ancoraggio in partita doppia: "
                    .'associa un conto contabile prima di registrare movimenti su questo capitolo.'
                );
            }

            // ── Cassa / banca (AVERE) ─────────────────────────────────────────
            $cassa = Cassa::with('contoContabile')->findOrFail($validated['cassa_id']);

            if ($cassa->condominio_id !== $condominio->id) {
                throw new RegolazioneImmediataNonAmmessaException(
                    'La cassa selezionata non appartiene a questo condominio.'
                );
            }

            if (! $cassa->contoContabile) {
                throw new RegolazioneImmediataNonAmmessaException(
                    "La cassa «{$cassa->nome}» non ha un conto contabile associato."
                );
            }

            $dataOperazione = $validated['data_operazione'];

            $scrittura = ScritturaContabile::create([
                'condominio_id' => $condominio->id,
                'esercizio_id' => $esercizio->id,
                'gestione_id' => $validated['gestione_id'],
                'data_registrazione' => DateHelper::oggiUtente(),
                'data_competenza' => $dataOperazione,
                'causale' => mb_substr($validated['causale'], 0, 255),
                'tipo_movimento' => TipoMovimentoContabile::REGOLAZIONE_IMMEDIATA,
                'stato' => 'registrata',
                'created_by' => auth()->id(),
                'idempotency_key' => $chiave,
                // Il fornitore sulla registrazione, non una sua persona sulla riga: senza rappresentanti, o con la rubrica cambiata dopo, resta lui.
                'fornitore_id' => $fornitore?->id,
            ]);

            $scrittura->righe()->create([
                'conto_contabile_id' => $capitolo->conto_contabile_id,
                'voce_spesa_id' => $capitolo->id,
                'tipo_riga' => 'dare',
                'importo' => $importoCents,
                'note' => $validated['causale'],
            ]);

            $scrittura->righe()->create([
                'conto_contabile_id' => $cassa->contoContabile->id,
                'cassa_id' => $cassa->id,
                'tipo_riga' => 'avere',
                'importo' => $importoCents,
                'note' => 'Regolazione immediata — '.$cassa->nome,
            ]);

            // Quadratura verificata fin dal primo giorno: tre dei cinque produttori
            // di scritture oggi non chiamano il validator, non aggiungiamo il quarto.
            DoubleEntryValidator::validateOrFail($scrittura->id);

            return $scrittura;
        });
    }
}

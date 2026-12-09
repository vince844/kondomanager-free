<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Actions\Gestionale\Movimenti;

use App\Services\Gestionale\Esercizi\EsercizioDellaData;
use App\Enums\Fiscale\StatoDelegaF24;
use App\Enums\TipoMovimentoContabile;
use App\Helpers\DateHelper;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\DelegaF24;
use App\Models\Gestionale\ScritturaContabile;
use App\Services\Gestionale\DoubleEntryValidator;
use App\Services\Gestionale\F24\PromemoriaDelleRitenute;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Registra il versamento di una delega F24: **il movimento che chiude il conto 2202**.
 *
 * Fino alla beta.37 quel conto accumulava soltanto. Verificato a database prima di scrivere
 * una riga di questo modulo: `dare = 0` su tutti i condomìni. Le ritenute entravano nel
 * debito verso l'Erario e non ne uscivano mai — non per un errore di calcolo, ma perché il
 * movimento che le versa non esisteva. Questa azione è quella riga mancante.
 *
 * ```
 *   DARE  2202 Debiti v/Erario per Ritenute   ← estingue il debito fiscale
 *   AVERE Banca                               ← esce il denaro
 * ```
 *
 * Due righe, e la partita doppia quadra da sola. La difficoltà non era contabile: era
 * sapere *quali* ritenute, *quando* e con *quale* codice tributo — cioè tutto ciò che sta a
 * monte, in `PlafondRitenuteService` e `GeneraDelegheF24Action`.
 *
 * ## Il sigillo
 *
 * Da qui la delega non si rettifica più: si storna. Non è una scelta tecnica ma il
 * riconoscimento di un fatto — il denaro è uscito e l'Agenzia ha registrato il versamento.
 * Modificare a posteriori significherebbe raccontarlo diversamente da come è avvenuto.
 */
class ConfermaVersamentoF24Action
{
    /** Il rifiuto sul campo della cassa: la cassa mandata non è quella del conto da cui esce il denaro. */
    public const CASSA_NON_DEL_CONTO = 'La cassa scelta non è quella del conto da cui paghi.';

    /**
     * @param  int  $contoBancarioId  conto contabile da cui esce il denaro
     * @param  int|null  $cassaId  la cassa mandata dalla pagina: si confronta con quella del conto, che vince
     */
    public function esegui(
        DelegaF24 $delega,
        string $dataVersamento,
        int $contoBancarioId,
        ?int $cassaId = null,
        ?string $note = null,
    ): DelegaF24 {
        $versata = DB::transaction(function () use ($delega, $dataVersamento, $contoBancarioId, $cassaId, $note) {

            $delega = DelegaF24::whereKey($delega->id)->lockForUpdate()->firstOrFail();

            $this->verificaVersabile($delega);

            return $this->scriviVersamento($delega, $dataVersamento, $contoBancarioId, $cassaId, $note);
        });

        // Dopo il commit: la delega versata non ha più niente da chiedere, e il suo promemoria si chiude (Coda 718).
        if ($versata->condominio !== null) {
            app(PromemoriaDelleRitenute::class)->allineaSenzaFermare($versata->condominio);
        }

        return $versata;
    }

    /**
     * La scrittura del versamento (DARE 2202, AVERE banca, alla data del versamento) e la delega che passa a «versata»: dentro la transazione di
     * chi chiama, con la delega già riletta col lucchetto e già verificata. La usa anche la ritenuta segnata versata fuori dal programma con
     * l'uscita da registrare ({@see SegnaVersataFuoriF24Action}), che fa nascere la delega e la versa nello stesso passo.
     */
    public function scriviVersamento(DelegaF24 $delega, string $dataVersamento, int $contoBancarioId, ?int $cassaId = null, ?string $note = null): DelegaF24
    {
        $contoErario = $this->contoErario($delega->condominio_id);
        $totale = (int) $delega->totale_debito;

        // La cassa si ricava dal conto da cui esce il denaro (una cassa per conto), come nel pagamento di una fattura: una richiesta senza
        // la cassa, o con la cassa di un altro conto, lasciava la riga della banca fuori dal registro per cassa e dal riporto del conto.
        $cassaDelConto = Cassa::where('condominio_id', $delega->condominio_id)->where('conto_contabile_id', $contoBancarioId)->value('id');
        if ($cassaId !== null && $cassaDelConto !== null && (int) $cassaId !== (int) $cassaDelConto) {
            throw new \DomainException(self::CASSA_NON_DEL_CONTO);
        }
        $cassaId = $cassaDelConto === null ? $cassaId : (int) $cassaDelConto;

        // G03 (1.13.0-beta.2): il versamento va nell'esercizio della sua data, non in quello della delega: il terminato se cade lì, l'in corso al suo
        // primo giorno se cade in un anno approvato o bloccato (1096), il rifiuto oltre la fine dell'in corso (1095).
        $dove = EsercizioDellaData::per((int) $delega->condominio_id, (string) $dataVersamento);

        $scrittura = ScritturaContabile::create([
            'condominio_id' => $delega->condominio_id,
            'gestione_id' => $this->gestioneDeiPagamenti($delega),
            'esercizio_id' => $dove->esercizio->id,
            // Annotata oggi, con la data del versamento come data del fatto: il registro confronta le due (i trenta giorni).
            'data_registrazione' => DateHelper::oggiUtente(),
            'data_competenza' => $dove->dataNelGiornale,
            'causale' => $this->causale($delega),
            'tipo_movimento' => TipoMovimentoContabile::PAGAMENTO_F24,
            'stato' => 'registrata',
            'created_by' => Auth::id(),
            'idempotency_key' => (string) Str::uuid(),
        ]);

        // DARE 2202: il debito verso l'Erario si estingue.
        $scrittura->righe()->create([
            'conto_contabile_id' => $contoErario->id,
            'tipo_riga' => 'dare',
            'importo' => $totale,
            'note' => 'Versamento ritenute d\'acconto — delega F24',
        ]);

        // AVERE banca: il denaro esce davvero.
        $scrittura->righe()->create([
            'conto_contabile_id' => $contoBancarioId,
            'cassa_id' => $cassaId,
            'tipo_riga' => 'avere',
            'importo' => $totale,
        ]);

        DoubleEntryValidator::validateOrFail($scrittura->id);

        $delega->update([
            'stato' => StatoDelegaF24::VERSATA,
            'data_versamento' => $dataVersamento,
            'scrittura_contabile_id' => $scrittura->id,
            'conto_corrente_id' => $contoBancarioId,
            'cassa_id' => $cassaId,
            'saldo' => 0,
            'note' => $note ?? $delega->note,
        ]);

        return $delega->fresh(['righe', 'scrittura']);
    }

    /**
     * Le condizioni che rendono versabile una delega, con il motivo scritto.
     *
     * Stesso schema di `FatturaPassiva::motivoBloccoEliminazione()`: una sola funzione che
     * decide e spiega, così la guardia e il messaggio non possono divergere. È la lezione
     * della beta.34, il divieto muto.
     */
    private function verificaVersabile(DelegaF24 $delega): void
    {
        if ($delega->stato === StatoDelegaF24::VERSATA) {
            throw new \DomainException('La delega è già stata versata: per correggerla va stornata.');
        }

        if ($delega->stato === StatoDelegaF24::STORNATA) {
            throw new \DomainException('La delega è stata stornata: non può essere versata di nuovo.');
        }

        if ($delega->stato === StatoDelegaF24::ANNULLATA) {
            throw new \DomainException('La delega è stata annullata: registrane una nuova.');
        }

        if ((int) $delega->totale_debito <= 0) {
            throw new \DomainException('La delega non ha importi da versare.');
        }

        if ($delega->righe()->count() === 0) {
            throw new \DomainException('La delega non ha righe: nulla da versare.');
        }

        // La ritenuta di un pagamento stornato (Coda 754 (10)): versata, andrebbe all'Erario una ritenuta che lo storno ha tolto, e il
        // pagamento registrato di nuovo la porterebbe una seconda volta. Vale per la bozza non rifatta e per la confermata.
        $stornati = $delega->motivoBloccoPerPagamentiStornati();
        if ($stornati !== null) {
            throw new \DomainException($stornati);
        }
    }

    /**
     * La gestione a cui appartiene il versamento, dedotta dai pagamenti che la delega copre.
     *
     * Non è un dettaglio estetico: senza, la scrittura compare nel Libro Giornale con la
     * colonna «Gestione» vuota mentre tutte le altre ce l'hanno, e resta fuori da ogni
     * report costruito per gestione. Ogni altro movimento la valorizza — il giroconto la
     * riceve addirittura dalla request.
     *
     * Quando i pagamenti coperti stanno su **più** gestioni la risposta onesta è `null`: il
     * versamento è unico e non appartiene a nessuna delle due più che all'altra. Spezzarlo
     * per gestione significherebbe presentare due F24 dove la legge ne vuole uno.
     */
    private function gestioneDeiPagamenti(DelegaF24 $delega): ?int
    {
        $gestioni = DB::table('riga_f24_pagamento')
            ->join('righe_f24', 'righe_f24.id', '=', 'riga_f24_pagamento.riga_f24_id')
            ->join('pagamenti_fornitori', 'pagamenti_fornitori.id', '=', 'riga_f24_pagamento.pagamento_fornitore_id')
            ->join('scritture_contabili', 'scritture_contabili.id', '=', 'pagamenti_fornitori.scrittura_contabile_id')
            ->where('righe_f24.delega_f24_id', $delega->id)
            ->whereNotNull('scritture_contabili.gestione_id')
            ->distinct()
            ->pluck('scritture_contabili.gestione_id');

        return $gestioni->count() === 1 ? (int) $gestioni->first() : null;
    }

    private function contoErario(int $condominioId): ContoContabile
    {
        $conto = ContoContabile::where('condominio_id', $condominioId)
            ->where('ruolo', 'debiti_erario_ritenute')
            ->first();

        if (! $conto) {
            throw new \DomainException(
                'Manca il conto «Debiti v/Erario per Ritenute» (2202) nel piano dei conti di questo condominio.'
            );
        }

        return $conto;
    }

    private function causale(DelegaF24 $delega): string
    {
        $codici = $delega->righe->pluck('codice_tributo')->unique()->sort()->implode(', ');

        return $delega->isFuoriDalProgramma()
            ? "Versamento F24 ritenute d'acconto fuori dal programma — cod. {$codici}"
            : "Versamento F24 ritenute d'acconto — cod. {$codici}";
    }
}

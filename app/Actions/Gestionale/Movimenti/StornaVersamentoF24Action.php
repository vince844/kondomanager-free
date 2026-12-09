<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Actions\Gestionale\Movimenti;

use App\Services\Gestionale\Esercizi\EsercizioDellaData;
use App\Enums\Fiscale\StatoDelegaF24;
use App\Enums\TipoMovimentoContabile;
use App\Helpers\DateHelper;
use App\Models\Gestionale\DelegaF24;
use App\Models\Gestionale\ScritturaContabile;
use App\Services\Gestionale\DoubleEntryValidator;
use App\Services\Gestionale\F24\PromemoriaDelleRitenute;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Storna il versamento di una delega F24 già versata.
 *
 * **Rettifica vietata, storno sempre ammesso**: è la regola non negoziabile del design, e
 * qui è l'unica via d'uscita. Il giornale è append-only — non si modifica una scrittura
 * esistente, se ne scrive una uguale e contraria:
 *
 * ```
 *   DARE  Banca                                ← il denaro rientra
 *   AVERE 2202 Debiti v/Erario per Ritenute    ← il debito fiscale si riapre
 * ```
 *
 * Dopo lo storno le ritenute tornano **da versare**: la delega passa a `stornata`, e i
 * pagamenti che copriva rientrano nel calcolo del plafond, perché
 * `GeneraDelegheF24Action` esclude solo quelli agganciati a deleghe non stornate. Torna con loro
 * il promemoria «Prepara le deleghe F24» del condominio (`PromemoriaDelleRitenute`, Coda 718).
 *
 * ## Perché non si riclassifica il versato su un conto crediti
 *
 * Il design prevede, per lo storno *dopo* il versamento, la riclassifica su un conto
 * `1403 crediti_erario_ritenute` — perché se l'Erario ha davvero incassato, quel denaro non
 * torna indietro da solo: diventa un credito da compensare. È corretto, ed è il caso duro
 * descritto al §3 S7. Qui non viene fatto, deliberatamente: quel conto **non esiste** nel
 * piano dei conti, e crearlo su tutti i condomìni è la migrazione M6, che appartiene alla
 * Fase 2 insieme al resto del sigillo.
 *
 * Finché non c'è, questo storno copre il caso reale e frequente — *«ho confermato il
 * versamento per sbaglio, o con la data o il conto sbagliati, e devo rifarlo»* — dove il
 * denaro non è mai uscito o rientra subito. Lo storno di un versamento **realmente
 * incassato dall'Erario** va gestito a mano finché non arriva il conto crediti, e il
 * messaggio della UI lo dirà.
 */
class StornaVersamentoF24Action
{
    public function esegui(DelegaF24 $delega, string $motivo, ?string $dataStorno = null): DelegaF24
    {
        if (trim($motivo) === '') {
            throw new \DomainException('Lo storno di un versamento richiede una motivazione.');
        }

        $stornata = DB::transaction(function () use ($delega, $motivo, $dataStorno) {

            $delega = DelegaF24::whereKey($delega->id)->lockForUpdate()->firstOrFail();

            if ($delega->stato !== StatoDelegaF24::VERSATA) {
                throw new \DomainException(
                    'Si può stornare solo una delega versata. Una delega in bozza o confermata si annulla.'
                );
            }

            $originale = $delega->scrittura;

            // «Annulla la segnatura» di una ritenuta segnata versata fuori dal programma senza l'uscita («È già nel programma»): il programma non
            // aveva scritto niente, e non scrive niente. La delega va «stornata» con il motivo, e le sue ritenute tornano da versare.
            if (! $originale && $delega->isFuoriDalProgramma()) {
                $delega->update([
                    'stato' => StatoDelegaF24::STORNATA,
                    'motivo_annullamento' => $motivo,
                    'saldo' => (int) $delega->totale_debito,
                ]);
                // Nessuna scrittura di storno: la riga del registro la scrive il gesto, con il motivo.
                \App\Services\RegistroModifiche\RegistroModifiche::gesto(\App\Services\RegistroModifiche\GestiDelRegistro::segnaturaAnnullata($delega, $motivo));

                return $delega->fresh(['righe', 'scrittura']);
            }

            if (! $originale) {
                throw new \DomainException('La delega risulta versata ma non ha una scrittura collegata.');
            }

            // Senza una data, l'oggi dell'amministratore (Coda 494): alle 00:30 di Roma `now()` del server è ancora il giorno prima.
            $data = $dataStorno ?? DateHelper::oggiUtente();
            $totale = (int) $delega->totale_debito;

            // G12 (1.13.0-beta.2): lo storno va nell'esercizio della sua data, come il versamento (il terminato se cade lì, l'in corso al suo primo
            // giorno se cade in un anno approvato o bloccato, 1096), non in quello della delega.
            $dove = EsercizioDellaData::per((int) $delega->condominio_id, (string) $data);

            $storno = ScritturaContabile::create([
                'condominio_id' => $delega->condominio_id,
                'esercizio_id' => $dove->esercizio->id,
                // Come ogni altro storno del progetto (StornoIncassoRateAction,
                // PagamentoFornitoreService::stornaPagamento): scrittura inversa collegata
                // all'originale, mai soft-delete — è il contratto già scritto nel docblock di
                // ScritturaContabile::padre()/figlie(). Senza questo collegamento, un lettore che
                // risale dalla scrittura di storno (es. il registro di contabilità, che cerca la
                // delega anche sul padre) non trova più «Erario» come controparte.
                'scrittura_padre_id' => $originale->id,
                // Annotato oggi; la data dello storno è la data del fatto.
                'data_registrazione' => DateHelper::oggiUtente(),
                'data_competenza' => $dove->dataNelGiornale,
                'causale' => "Storno versamento F24 — {$motivo}",
                'tipo_movimento' => TipoMovimentoContabile::STORNO_PAGAMENTO_F24,
                'stato' => 'registrata',
                'created_by' => Auth::id(),
                'idempotency_key' => (string) Str::uuid(),
            ]);

            // Uguale e contraria: il denaro rientra, il debito verso l'Erario si riapre.
            $storno->righe()->create([
                'conto_contabile_id' => $delega->conto_corrente_id,
                'cassa_id' => $delega->cassa_id,
                'tipo_riga' => 'dare',
                'importo' => $totale,
            ]);

            $storno->righe()->create([
                'conto_contabile_id' => $originale->righe()->where('tipo_riga', 'dare')->value('conto_contabile_id'),
                'tipo_riga' => 'avere',
                'importo' => $totale,
                'note' => 'Storno versamento ritenute — il debito torna aperto',
            ]);

            DoubleEntryValidator::validateOrFail($storno->id);

            $delega->update([
                'stato' => StatoDelegaF24::STORNATA,
                'motivo_annullamento' => $motivo,
                'saldo' => $totale,
            ]);

            return $delega->fresh(['righe', 'scrittura']);
        });

        // Dopo il commit: le ritenute tornano senza delega, e torna il «Prepara le deleghe F24» del condominio (Coda 718).
        if ($stornata->condominio !== null) {
            app(PromemoriaDelleRitenute::class)->allineaSenzaFermare($stornata->condominio);
        }

        return $stornata;
    }

    /**
     * L'avviso prima di «Annulla la segnatura» di una ritenuta segnata versata fuori dal programma **senza** la scrittura: l'annullamento non ha una
     * data sua, e la ritenuta torna da versare anche nel passato. Se il giorno del versamento cade in un esercizio chiuso, o con il rendiconto
     * approvato, le stampe di quell'esercizio rifatte da ora cambiano: la scheda lo dice prima. Con la scrittura lo storno ha la sua data e il passato
     * non cambia: nessun avviso. Null anche quando l'esercizio è aperto e senza rendiconto approvato.
     */
    public static function avvisoAnnullaSegnatura(DelegaF24 $delega): ?string
    {
        if (! $delega->isFuoriDalProgramma() || $delega->stato !== StatoDelegaF24::VERSATA || $delega->scrittura_contabile_id !== null
            || $delega->data_versamento === null) {
            return null;
        }
        $data = $delega->data_versamento->toDateString();
        $esercizio = app(SegnaVersataFuoriF24Action::class)->esercizioDellaData((int) $delega->condominio_id, $data);
        if ($esercizio === null) {
            return null;
        }
        $approvata = \App\Models\Gestionale\RendicontoVersione::query()->where('esercizio_id', $esercizio->id)
            ->where('stato', \App\Models\Gestionale\RendicontoVersione::APPROVATA)->whereNotNull('data_delibera')->orderByDesc('numero')->first(['id', 'data_delibera']);
        // Gruppo D della tabella (1.13.0-beta.2): il terminato si corregge ancora; «chiuso» è l'approvato o il bloccato.
        $chiuso = $esercizio->chiusoAllaScrittura();
        if (! $chiuso && $approvata === null) {
            return null;
        }
        $come = implode(', ', array_filter([
            $chiuso ? 'che è '.$esercizio->stato : null,
            $approvata !== null ? 'con il rendiconto approvato il '.\Carbon\Carbon::parse($approvata->data_delibera)->format('d/m/Y') : null,
        ]));

        return 'Il '.$delega->data_versamento->format('d/m/Y').' è nell\'esercizio «'.$esercizio->nome.'», '.$come
            .': le stampe di quell\'esercizio rifatte da ora mostreranno la ritenuta da versare.';
    }
}

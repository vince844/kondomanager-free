<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Inbox;

use App\Enums\StatoPagamentoFattura;
use App\Enums\VisibilityStatus;
use App\Helpers\DateHelper;
use App\Helpers\MoneyHelper;
use App\Models\CategoriaEvento;
use App\Models\Evento;
use App\Models\Gestionale\FatturaPassiva;
use App\Models\Gestionale\PagamentoFornitore;
use App\Models\Gestionale\RispostaPromemoria;
use App\Services\Gestionale\RispostePromemoria;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Enums\CategoriaEventoEnum;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Il compito «Pagare» di una fattura (`pagamento_fornitore`, «Fornitori da pagare»), 1.13.0-beta.1, Coda 947 (registro, n. 1032 e 1047).
 *
 * **Segue la fattura a ogni gesto, con una regola sola** ({@see segui()}): la registrazione, la modifica, lo storno e il suo annullamento, il pagamento, la
 * sua modifica e il suo storno chiamano tutti lo stesso metodo, che rilegge la fattura. Così l'ordine fra la coda (la registrazione e i pagamenti, lavorati
 * dopo) e i gesti diretti non conta.
 *
 * - **C'è ed è aperto solo per un documento che ha qualcosa da pagare:** netto sopra zero, non stornato, non pagato, e non una nota di credito (né quella
 *   dello storno né quella del fornitore). Se manca, nasce (anche dopo una modifica o l'annullamento di uno storno); se c'è, importo, descrizione e giorno
 *   si riscrivono dalla fattura, senza toccare lo stato. Prima nasceva per ogni fattura registrata, e dopo uno storno restavano aperti due «Pagare».
 * - **Si chiude con la frase quando non c'è più niente da pagare** (stornata, eliminata, portata a zero, pagata), dal programma come i compiti delle
 *   assemblee ({@see RispostePromemoria::chiudiDalProgramma()}): resta fra i compiti chiusi, con il motivo nel suo registro, finché la pulizia notturna
 *   non toglie i compiti chiusi da più di un anno (se poi la fattura torna da pagare, il compito rinasce).
 * - **Torna aperto, con la frase, se la ragione della chiusura del programma non c'è più** (lo storno annullato, la fattura di nuovo sopra zero, il
 *   pagamento stornato o modificato). Un «Fatto» o un «Non serve» dell'amministratore restano suoi; tornano aperti solo se un pagamento si storna (1047 (1)).
 *
 * Il motivo della chiusura sta in `meta.chiuso_dal_programma`.
 */
final class CompitoPagareDellaFattura
{
    public const TIPO = 'pagamento_fornitore';

    public const STORNATA = 'stornata';

    public const ELIMINATA = 'eliminata';

    public const A_ZERO = 'a_zero';

    public const NOTA = 'nota';

    public const PAGATA = 'pagata';

    /** I motivi per cui il programma riapre ciò che ha chiuso: la fattura eliminata non torna, la nota non diventa una fattura. */
    private const SI_RIAPRE = [self::STORNATA, self::A_ZERO, self::PAGATA];

    public function __construct(private readonly RispostePromemoria $risposte) {}

    /** Il motivo per cui il documento non chiede un pagamento (nota, stornato, pagato, a zero); null se lo chiede. */
    public static function perCheNonSiPaga(FatturaPassiva $fattura): ?string
    {
        if ($fattura->tipo_documento === 'nota_credito') {
            return self::NOTA;
        }
        if ($fattura->stato_pagamento === StatoPagamentoFattura::STORNATA || ($fattura->dati_extra['is_stornata'] ?? false)) {
            return self::STORNATA;
        }
        if ($fattura->stato_pagamento === StatoPagamentoFattura::PAGATA) {
            return self::PAGATA;
        }

        return (int) $fattura->netto_a_pagare > 0 ? null : self::A_ZERO;
    }

    /** Il documento chiede un «Pagare» aperto. */
    public static function chiedeIlPagamento(FatturaPassiva $fattura): bool
    {
        return self::perCheNonSiPaga($fattura) === null;
    }

    public static function compito(int $fatturaId): ?Evento
    {
        return Evento::where('meta->context->fattura_id', $fatturaId)->where('meta->type', self::TIPO)->orderBy('id')->first();
    }

    /**
     * Dopo un gesto sulla fattura (la registrazione, la modifica, lo storno, il suo annullamento): il «Pagare» si mette in pari con la fattura. Una
     * chiusura dell'amministratore resta sua.
     */
    public function segui(FatturaPassiva $fattura, ?int $userId = null): void
    {
        $this->inPari($fattura, $userId, null, false);
    }

    /** Dopo la registrazione o la modifica di un pagamento: la fattura pagata chiude il «Pagare» con il giorno del pagamento. */
    public function dopoIlPagamento(FatturaPassiva $fattura, PagamentoFornitore $pagamento): void
    {
        $this->inPari($fattura, null, $pagamento, false);
    }

    /** Dopo lo storno di un pagamento: il «Pagare» torna aperto, anche dopo un «Fatto» o un «Non serve» dell'amministratore (registro, n. 1047 (1)). */
    public function dopoLoStornoDelPagamento(FatturaPassiva $fattura, PagamentoFornitore $pagamento): void
    {
        $this->inPari($fattura, null, $pagamento, true);
    }

    /** La fattura si elimina: il suo «Pagare» aperto si chiude con la frase. */
    public function eliminata(FatturaPassiva $fattura): void
    {
        $compito = self::compito((int) $fattura->id);
        if ($compito !== null) {
            $this->chiudi($compito, self::ELIMINATA, self::frase(self::ELIMINATA));
        }
    }

    /**
     * Il riallineamento dei «Pagare» aperti nati prima della 1.13 per documenti che non hanno niente da pagare (le note, le fatture stornate, eliminate,
     * a zero o già pagate: registro, n. 1032 (3) e 1047 (2)). Solo chiude: non riapre e non fa nascere. Con `$scrivi` falso rende solo l'elenco. Ogni
     * compito chiuso va nel log.
     *
     * @return list<array{compito: int, fattura: int, motivo: string, frase: string, titolo: string}>
     */
    public function riallinea(bool $scrivi): array
    {
        $elenco = [];
        Evento::query()->where('meta->type', self::TIPO)->where('is_completed', false)->orderBy('id')
            ->chunkById(200, function ($compiti) use (&$elenco, $scrivi) {
                $ids = $compiti->map(fn (Evento $c) => (int) ($c->meta['context']['fattura_id'] ?? 0))->filter()->unique()->values()->all();
                $fatture = FatturaPassiva::whereIn('id', $ids)->get()->keyBy('id');
                foreach ($compiti as $compito) {
                    $fatturaId = (int) ($compito->meta['context']['fattura_id'] ?? 0);
                    $fattura = $fatture->get($fatturaId);
                    $motivo = $fattura === null ? self::ELIMINATA : self::perCheNonSiPaga($fattura);
                    if ($motivo === null) {
                        continue;
                    }
                    $frase = self::fraseDelRiallineamento($motivo);
                    $elenco[] = ['compito' => (int) $compito->id, 'fattura' => $fatturaId, 'motivo' => $motivo, 'frase' => $frase, 'titolo' => (string) $compito->title];
                    if ($scrivi) {
                        $this->chiudi($compito, $motivo, $frase);
                        Log::info('Coda 947: «Pagare» chiuso con il riallineamento', ['evento_id' => $compito->id, 'fattura_id' => $fatturaId, 'motivo' => $motivo]);
                    }
                }
            });

        return $elenco;
    }

    public static function frase(string $motivo, ?PagamentoFornitore $pagamento = null): string
    {
        $oggi = DateHelper::adessoComeSiLegge()->format('d/m/Y');

        return match ($motivo) {
            self::STORNATA => "Chiuso: la fattura è stata stornata il {$oggi}.",
            self::ELIMINATA => "Chiuso: la fattura è stata eliminata il {$oggi}.",
            self::NOTA => 'Chiuso: è una nota di credito, non c\'è niente da pagare.',
            self::PAGATA => $pagamento?->data_pagamento !== null
                ? 'Chiuso: la fattura è stata pagata il ' . $pagamento->data_pagamento->format('d/m/Y') . '.'
                : 'Chiuso: la fattura è pagata.',
            default => 'Chiuso: la fattura non ha più niente da pagare.',
        };
    }

    public static function fraseDelRiallineamento(string $motivo): string
    {
        return match ($motivo) {
            self::STORNATA => 'Chiuso con l\'aggiornamento: la fattura è stornata.',
            self::ELIMINATA => 'Chiuso con l\'aggiornamento: la fattura non c\'è più.',
            self::NOTA => 'Chiuso con l\'aggiornamento: è una nota di credito, non c\'è niente da pagare.',
            self::PAGATA => 'Chiuso con l\'aggiornamento: la fattura è pagata.',
            default => 'Chiuso con l\'aggiornamento: la fattura non ha niente da pagare.',
        };
    }

    /** La frase della riapertura: dice che cosa è cambiato, cioè perché il programma riapre. */
    public static function fraseDellaRiapertura(?string $motivo, FatturaPassiva $fattura, ?PagamentoFornitore $pagamento, bool $stornoDelPagamento): string
    {
        if ($stornoDelPagamento) {
            return $pagamento?->data_pagamento !== null
                ? 'Riaperto: il pagamento del ' . $pagamento->data_pagamento->format('d/m/Y') . ' è stato stornato.'
                : 'Riaperto: un pagamento è stato stornato.';
        }

        return match ($motivo) {
            self::STORNATA => 'Riaperto: lo storno è stato annullato il ' . DateHelper::adessoComeSiLegge()->format('d/m/Y') . '.',
            self::PAGATA => $pagamento !== null
                ? 'Riaperto: dopo la modifica del pagamento restano ' . MoneyHelper::format(max(0, (int) $fattura->residuo)) . ' da pagare.'
                : 'Riaperto: la fattura ha di nuovo un importo da pagare.',
            default => 'Riaperto: la fattura ha di nuovo un importo da pagare.',
        };
    }

    /**
     * La regola sola: rilegge la fattura e mette il «Pagare» in pari. Niente da pagare → il compito aperto si chiude con il motivo. Qualcosa da pagare →
     * il compito nasce se manca (solo se c'è la categoria dei compiti: senza, il gesto non si ferma), si riscrivono i dati, e si riapre se l'aveva chiuso il
     * programma per una ragione che non c'è più, o se l'aveva chiuso l'amministratore e un pagamento si storna.
     */
    private function inPari(FatturaPassiva $fattura, ?int $userId, ?PagamentoFornitore $pagamento, bool $stornoDelPagamento): void
    {
        $fattura = FatturaPassiva::find($fattura->id);
        if ($fattura === null) {
            return; // eliminata: la chiude {@see eliminata()}, nella transazione dell'eliminazione
        }
        $compito = self::compito((int) $fattura->id);
        $motivo = self::perCheNonSiPaga($fattura);

        if ($motivo !== null) {
            if ($compito !== null) {
                $this->chiudi($compito, $motivo, self::frase($motivo, $pagamento));
            }

            return;
        }
        if ($compito === null) {
            if (CategoriaEvento::cercaDiSerie(CategoriaEventoEnum::SCADENZE_AMMINISTRATIVE) !== null) {
                $this->crea($fattura, $userId);
            }

            return;
        }

        $this->riscriviIDati($compito, $fattura);
        if (! $compito->is_completed) {
            return;
        }
        $chiusoPer = self::chiusoDalProgrammaPer($compito);
        if ($chiusoPer !== null ? in_array($chiusoPer, self::SI_RIAPRE, true) : $stornoDelPagamento) {
            $this->riapri($compito, self::fraseDellaRiapertura($chiusoPer, $fattura, $pagamento, $stornoDelPagamento));
        }
    }

    /**
     * Perché è chiuso un compito chiuso: il motivo del programma, o null se l'ha chiuso l'amministratore («Fatto», «Non serve»). Un compito chiuso senza
     * il motivo e senza una risposta dell'amministratore l'ha chiuso il pagamento, come faceva la 1.12.
     */
    private static function chiusoDalProgrammaPer(Evento $compito): ?string
    {
        $motivo = $compito->meta['chiuso_dal_programma'] ?? null;
        if (is_string($motivo) && $motivo !== '') {
            return $motivo;
        }
        $stato = RispostaPromemoria::where('evento_id', $compito->id)->value('stato');

        return in_array($stato, [RispostePromemoria::FATTO, RispostePromemoria::NON_SERVE], true) ? null : self::PAGATA;
    }

    private function crea(FatturaPassiva $fattura, ?int $userId): void
    {
        $condominio = $fattura->condominio;
        $catAdmin = CategoriaEvento::cercaDiSerie(CategoriaEventoEnum::SCADENZE_AMMINISTRATIVE)
            ?? throw (new ModelNotFoundException())->setModel(CategoriaEvento::class);

        $compito = Evento::updateOrCreate(
            [
                'meta->context->fattura_id' => $fattura->id,
                'meta->type'                => self::TIPO,
            ],
            self::datiDallaFattura($fattura) + [
                'created_by'  => $userId,
                'category_id' => $catAdmin->id,
                'visibility'  => VisibilityStatus::HIDDEN->value ?? 'hidden',
                'is_approved' => true,
                'meta'        => self::metaDallaFattura($fattura) + [
                    // Per esteso, non `self::TIPO`: la guardia `ActionInboxAzioniTest` legge nei sorgenti i tipi scritti così.
                    'type'            => 'pagamento_fornitore',
                    'requires_action' => true,
                    'is_completed'    => false,
                    'titolo_azione'   => 'Registra pagamento',
                    'action_url'      => route('admin.gestionale.pagamenti-fornitori.create', [
                        'condominio' => $condominio->id,
                        'fattura_id' => $fattura->id,
                    ], false),
                ],
            ]
        );
        $compito->condomini()->syncWithoutDetaching([$condominio->id]);
    }

    /** I dati che vengono dalla fattura; lo stato del compito non si tocca. */
    private function riscriviIDati(Evento $compito, FatturaPassiva $fattura): void
    {
        $compito->fill(self::datiDallaFattura($fattura));
        $compito->meta = array_replace((array) $compito->meta, self::metaDallaFattura($fattura));
        if ($compito->isDirty()) {
            $compito->save();
        }
    }

    /** @return array<string, mixed> */
    private static function datiDallaFattura(FatturaPassiva $fattura): array
    {
        $start = $fattura->data_scadenza->copy()->setTime(9, 0);

        return [
            'title'       => "Pagare {$fattura->fornitore->ragione_sociale} ({$fattura->condominio->nome})",
            'start_time'  => $start,
            'end_time'    => $start->copy()->addHour(),
            'description' => "Scadenza fattura n. {$fattura->numero_documento}.\n Importo netto: ". MoneyHelper::format($fattura->netto_a_pagare),
        ];
    }

    /** @return array<string, mixed> */
    private static function metaDallaFattura(FatturaPassiva $fattura): array
    {
        return [
            'condominio_nome'  => $fattura->condominio->nome,
            'importo'          => $fattura->netto_a_pagare,
            'fornitore'        => $fattura->fornitore->ragione_sociale,
            'numero_documento' => $fattura->numero_documento,
            'context'          => [
                'fattura_id'   => $fattura->id,
                'fornitore_id' => $fattura->fornitore->id,
            ],
        ];
    }

    private function chiudi(Evento $compito, string $motivo, string $frase): void
    {
        if ($compito->is_completed) {
            return;
        }
        DB::transaction(function () use ($compito, $motivo, $frase) {
            $this->risposte->chiudiDalProgramma($compito, $frase);
            $compito->refresh();
            $compito->update(['meta' => array_merge((array) $compito->meta, ['chiuso_dal_programma' => $motivo, 'requires_action' => false, 'is_completed' => true])]);
        });
    }

    private function riapri(Evento $compito, string $frase): void
    {
        DB::transaction(function () use ($compito, $frase) {
            $this->risposte->riapriDalProgramma($compito, $frase);
            $compito->refresh();
            $meta = (array) $compito->meta;
            unset($meta['chiuso_dal_programma']);
            $compito->update(['meta' => array_merge($meta, ['requires_action' => true, 'is_completed' => false])]);
        });
    }
}

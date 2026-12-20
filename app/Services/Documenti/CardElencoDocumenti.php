<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Documenti;

use App\Helpers\DateHelper;
use App\Models\Documento;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Le linguette, le card dei numeri e il menu «Filtri» dell'archivio dello studio (decisioni 927, 933 e 965), come quelli
 * dei fornitori ({@see \App\Services\Fornitori\CardElencoFornitori}) e con le linguette di comunicazioni e segnalazioni.
 *
 * - Le linguette (`stato`): «Tutti», «Pubblicati», «Non pubblicati», «Da approvare». Una alla volta.
 * - Le card: le categorie con più documenti, che la pagina sceglie da `documentiPerCategoria()` e filtra con `category_id`,
 *   e «Questo mese» (`card`). Valgono insieme alla linguetta.
 * - Il menu «Filtri»: «Per persone scelte». Le voci che sono già una linguetta o una card non ci sono.
 * - I numeri accanto alle categorie e ai condomini: i documenti dell'archivio in ognuno.
 *
 * Tutto conta solo i documenti dell'archivio (`documentable_type` vuoto), come l'elenco: gli allegati di una persona, di
 * un fornitore o di una fattura stanno nelle loro schede. I numeri non dipendono dalla linguetta, dalle card, dai filtri
 * né dalla ricerca.
 */
class CardElencoDocumenti
{
    public const STATO_PUBBLICATI = 'pubblicati';

    public const STATO_NON_PUBBLICATI = 'non_pubblicati';

    public const STATO_DA_APPROVARE = 'da_approvare';

    /** @var list<string> */
    public const STATI = [self::STATO_PUBBLICATI, self::STATO_NON_PUBBLICATI, self::STATO_DA_APPROVARE];

    public const CARD_QUESTO_MESE = 'questo_mese';

    /** @var list<string> */
    public const CARD = [self::CARD_QUESTO_MESE];

    /**
     * Le voci del menu «Filtri», per gruppo, nell'ordine in cui la pagina le mostra.
     *
     * @var array<string, list<string>>
     */
    public const GRUPPI_FILTRI = [
        'destinatari' => ['per_persone'],
    ];

    /** @return list<string> */
    public static function filtri(): array
    {
        return array_merge(...array_values(self::GRUPPI_FILTRI));
    }

    /**
     * I numeri delle linguette e di «Questo mese».
     *
     * @return array{tutti: int, pubblicati: int, non_pubblicati: int, da_approvare: int, questo_mese: int}
     */
    public function conteggi(): array
    {
        return [
            'tutti' => $this->archivio()->count(),
            'pubblicati' => $this->applicaStato($this->archivio(), self::STATO_PUBBLICATI)->count(),
            'non_pubblicati' => $this->applicaStato($this->archivio(), self::STATO_NON_PUBBLICATI)->count(),
            'da_approvare' => $this->applicaStato($this->archivio(), self::STATO_DA_APPROVARE)->count(),
            'questo_mese' => $this->applicaCard($this->archivio(), self::CARD_QUESTO_MESE)->count(),
        ];
    }

    /**
     * Il numero accanto a ogni voce del menu «Filtri».
     *
     * @return array<string, int>
     */
    public function conteggiFiltri(): array
    {
        $conteggi = [];
        foreach (self::filtri() as $voce) {
            $conteggi[$voce] = $this->archivio()->where(fn (Builder $q) => $this->applicaVoce($q, $voce))->count();
        }

        return $conteggi;
    }

    /**
     * Quanti documenti dell'archivio ha ogni condominio: il numero accanto ai nomi in «Tutti i condomini». Un documento
     * di tre condomini conta in tutti e tre, perché in tutti e tre lo si trova.
     *
     * @return array<int, int> id del condominio => documenti
     */
    public function documentiPerCondominio(): array
    {
        return DB::table('condominio_documento')
            ->join('documenti', 'documenti.id', '=', 'condominio_documento.documento_id')
            ->whereNull('documenti.documentable_type')
            ->groupBy('condominio_documento.condominio_id')
            ->selectRaw('condominio_documento.condominio_id, COUNT(DISTINCT condominio_documento.documento_id) AS documenti')
            ->pluck('documenti', 'condominio_id')
            ->mapWithKeys(fn ($n, $id) => [(int) $id => (int) $n])
            ->all();
    }

    /**
     * Quanti documenti dell'archivio ha ogni categoria: il numero accanto ai nomi in «Tutte le categorie». Come per i
     * condomini, un documento in due categorie conta in tutte e due.
     *
     * @return array<int, int> id della categoria => documenti
     */
    public function documentiPerCategoria(): array
    {
        return DB::table('documento_categoria')
            ->join('documenti', 'documenti.id', '=', 'documento_categoria.documento_id')
            ->whereNull('documenti.documentable_type')
            ->groupBy('documento_categoria.categoria_documento_id')
            ->selectRaw('documento_categoria.categoria_documento_id AS categoria_id, COUNT(DISTINCT documento_categoria.documento_id) AS documenti')
            ->pluck('documenti', 'categoria_id')
            ->mapWithKeys(fn ($n, $id) => [(int) $id => (int) $n])
            ->all();
    }

    /**
     * La linguetta.
     *
     * @param  Builder<Documento>  $query
     * @return Builder<Documento>
     */
    public function applicaStato(Builder $query, ?string $stato): Builder
    {
        return match ($stato) {
            // Nel portale, se sono anche approvati.
            self::STATO_PUBBLICATI => $query->where('documenti.is_published', true),
            // In «Bozza»: restano allo studio.
            self::STATO_NON_PUBBLICATI => $query->where('documenti.is_published', false),
            // Caricati da chi non ha «Pubblica documenti archivio» (un condòmino dal portale, un collaboratore senza quel
            // permesso): nel portale non si vedono finché lo studio non li approva, anche se sono «Pubblicato». Per questo
            // la linguetta sta a parte, dopo una riga: un documento da approvare è anche pubblicato o no.
            self::STATO_DA_APPROVARE => $query->where('documenti.is_approved', false),
            default => $query,
        };
    }

    /**
     * La card «Questo mese».
     *
     * @param  Builder<Documento>  $query
     * @return Builder<Documento>
     */
    public function applicaCard(Builder $query, ?string $card): Builder
    {
        return match ($card) {
            // Dal primo del mese di chi guarda (Roma), con la stessa lettura della statistica di prima
            // (`DocumentoService::inizioMeseUtente`, Coda 547): un intervallo e non `MONTH()`, che SQLite non conosce.
            self::CARD_QUESTO_MESE => $query->where('documenti.created_at', '>=', $this->inizioMese())
                ->where('documenti.created_at', '<', $this->inizioMese()->addMonth()),
            default => $query,
        };
    }

    /**
     * Le voci accese del menu «Filtri»: in OR dentro il gruppo, in AND fra i gruppi.
     *
     * @param  Builder<Documento>  $query
     * @param  list<string>  $voci
     * @return Builder<Documento>
     */
    public function applicaFiltri(Builder $query, array $voci): Builder
    {
        foreach (self::GRUPPI_FILTRI as $gruppo) {
            $accese = array_values(array_intersect($gruppo, $voci));
            if ($accese === []) {
                continue;
            }

            $query->where(function (Builder $q) use ($accese) {
                foreach ($accese as $voce) {
                    $q->orWhere(fn (Builder $una) => $this->applicaVoce($una, $voce));
                }
            });
        }

        return $query;
    }

    /** @return Builder<Documento> */
    private function archivio(): Builder
    {
        return Documento::query()->whereNull('documenti.documentable_type');
    }

    private function inizioMese(): \Carbon\Carbon
    {
        return DateHelper::adessoUtente()->startOfMonth()->setTimezone(config('app.timezone'));
    }

    /**
     * Una voce del menu «Filtri».
     *
     * @param  Builder<Documento>  $q
     * @return Builder<Documento>
     */
    private function applicaVoce(Builder $q, string $voce): Builder
    {
        return match ($voce) {
            // Indirizzati solo ad alcune persone e non a tutto il condominio: una ricevuta, una lettera, una diffida.
            'per_persone' => $q->whereHas('anagrafiche'),
            default => $q,
        };
    }
}

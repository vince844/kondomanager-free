<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Gestionale\Immobile;

use App\Models\Palazzina;
use App\Models\Scala;
use Illuminate\Support\Facades\DB;
use App\Traits\OrdinaElenco;
use Illuminate\Foundation\Http\FormRequest;

class ImmobileIndexRequest extends FormRequest
{
    use OrdinaElenco;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return array_merge([
            'page'       => ['sometimes', 'integer', 'min:1'],
            'per_page'   => ['sometimes', 'integer'],
            'nome'       => ['sometimes', 'string', 'max:255'],
            // Il filtro sulle pertinenze. `da_collegare` è quello che serve davvero: apri
            // l'elenco, filtri, e vedi solo ciò che manca — la bonifica quando si ha voglia,
            // invece di un allarme che insegue riga per riga.
            'pertinenze' => ['sometimes', 'string', 'in:principali,collegate,da_collegare'],
            'search'     => ['nullable', 'string'],
        ], self::regoleOrdinamento(array_keys(self::colonneOrdinabili())));
    }

    /**
     * Le colonne dell'elenco unità che si possono ordinare, e su quale campo.
     *
     * ⚠️ **Non ci sono «Soggetti» né «Dati tecnici», e non è una dimenticanza.**
     *
     * «Soggetti» contiene un **elenco** di persone: un'unità con «Esposito + Russo» non ha una
     * posizione in un ordinamento alfabetico finché qualcuno non decide *quale dei due* faccia
     * da chiave. Finché quella decisione non è presa, l'intestazione non è cliccabile —
     * `enableSorting: false` in `columns.ts` — perché una colonna che non si ordina è meglio di
     * una che ordina per un criterio che nessuno ha scelto.
     *
     * «Dati tecnici» monta superficie e vani in una cella sola: ordinarla vorrebbe dire scegliere
     * per quale dei due, ed è la stessa domanda.
     *
     * «Ubicazione» si ordina per palazzina, scala e interno (decisione 860), ed è l'ordine con cui l'elenco si apre. La
     * palazzina e la scala si leggono con due sottoquery correlate, senza `join`; l'interno è un testo, e si ordina
     * «a numero» («2» prima di «10»), con gli interni che non cominciano con una cifra («B3») dopo quelli che cominciano.
     * L'ordine naturale **dentro il nome** non si fa con un'espressione comune a SQLite e MySQL.
     *
     * ⚠️ **Questa lista e le intestazioni cliccabili devono coincidere esattamente.** Una colonna
     * ammessa qui e non offerta a video è configurazione morta; una offerta a video e non ammessa
     * qui manda l'amministratore in un errore di validazione al primo clic. Lo fissa
     * `OrdinamentoElenchiTest`.
     */
    /** @return array<string, string|\Closure|list<string|\Closure>> */
    public static function colonneOrdinabili(): array
    {
        return [
        'nome'       => 'nome',
        'ubicazione' => [
            fn () => Palazzina::select('name')->whereColumn('palazzine.id', 'immobili.palazzina_id'),
            fn () => Scala::select('name')->whereColumn('scale.id', 'immobili.scala_id'),
            fn () => DB::raw('CASE WHEN '.self::internoComeNumero()." = 0 AND ".self::INTERNO." NOT LIKE '0%' THEN 1 ELSE 0 END"),
            fn () => DB::raw(self::internoComeNumero()),
            fn () => DB::raw(self::INTERNO),
        ],
        'catasto'    => 'codice_catasto',
        ];
    }

    /** L'interno con il nullo letto come vuoto: così i due stanno nello stesso posto. */
    private const INTERNO = "COALESCE(immobili.interno, '')";

    /** «7/A» e «7» valgono 7, «B3» vale 0: lo stesso numero su SQLite e MySQL, che chiamano in modo diverso il tipo intero. */
    private static function internoComeNumero(): string
    {
        return 'CAST('.self::INTERNO.' AS '.(DB::connection()->getDriverName() === 'sqlite' ? 'INTEGER' : 'SIGNED').')';
    }
}

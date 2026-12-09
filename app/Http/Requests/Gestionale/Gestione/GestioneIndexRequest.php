<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Gestionale\Gestione;

use App\Traits\OrdinaElenco;
use Illuminate\Foundation\Http\FormRequest;

class GestioneIndexRequest extends FormRequest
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
            'search'     => ['nullable', 'string'],
        ], self::regoleOrdinamento(array_keys(self::colonneOrdinabili())));
    }

    /**
     * Le colonne ordinabili dell'elenco gestioni: **tutte**, come per gli esercizi.
     */
    /** @return array<string, string|\Closure> */
    public static function colonneOrdinabili(): array
    {
        return [
        'nome'        => 'nome',
        'descrizione' => 'descrizione',
        // Le due date dicono il periodo nell'esercizio della pagina (Coda 967), senza date nella riga quelle dell'esercizio per un'ordinaria e quelle della gestione per le altre: l'ordine segue ciò che si vede.
        'data_inizio' => fn () => \Illuminate\Support\Facades\DB::raw("COALESCE(esercizio_gestione.data_inizio, CASE WHEN gestioni.tipo = 'ordinaria' THEN (SELECT esercizi.data_inizio FROM esercizi WHERE esercizi.id = esercizio_gestione.esercizio_id) ELSE gestioni.data_inizio END)"),
        'data_fine'   => fn () => \Illuminate\Support\Facades\DB::raw("COALESCE(esercizio_gestione.data_fine, CASE WHEN gestioni.tipo = 'ordinaria' THEN (SELECT esercizi.data_fine FROM esercizi WHERE esercizi.id = esercizio_gestione.esercizio_id) ELSE gestioni.data_fine END)"),
        'tipo'        => 'tipo',
        ];
    }

}

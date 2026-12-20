<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Evento;

use App\Models\CategoriaEvento;
use App\Services\Eventi\VistaDellAgenda;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EventoIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Una categoria eliminata (Coda 936) resta nelle pagine e negli indirizzi aperti prima. Si toglie dal filtro invece di rifiutare la richiesta: il rifiuto
     * rimanderebbe allo stesso indirizzo, all'infinito.
     */
    protected function prepareForValidation(): void
    {
        $chieste = $this->input('category_id');
        if (! is_array($chieste)) {
            return;
        }

        $chieste = array_filter($chieste, is_numeric(...));
        $ciSono = CategoriaEvento::query()->whereKey($chieste)->pluck('id');
        $this->merge(['category_id' => array_values(array_filter($chieste, fn ($id) => $ciSono->contains((int) $id)))]);
    }

    public function rules(): array
    {
        return [
            'page'          => ['sometimes', 'integer', 'min:1'],
            'per_page'      => ['sometimes', 'integer'],
            'title'         => ['sometimes', 'string', 'max:255'],
            'category_id'   => ['sometimes', 'array'],
            'category_id.*' => ['integer'],
            'search'        => ['nullable', 'string', 'max:255'],
            'card'          => ['nullable', 'string', 'in:tutti,scaduti,sette,trenta'],
            'date_from'     => ['sometimes', 'date', 'date_format:Y-m-d'],
            'date_to'       => ['sometimes', 'date', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            // Elenco o calendario (Coda 1055): `App\Services\Eventi\VistaDellAgenda`.
            'vista'         => ['sometimes', 'string', Rule::in(VistaDellAgenda::VISTE)],
            'modo'          => ['sometimes', 'string', Rule::in(VistaDellAgenda::MODI)],
            'giorno'        => ['sometimes', 'date_format:Y-m-d'],
        ];
    }

    public function validated($key = null, $default = null)
    {
        $data = parent::validated($key, $default);
        
        // Ensure array for category_id
        if (isset($data['category_id']) && !is_array($data['category_id'])) {
            $data['category_id'] = [$data['category_id']];
        }
        
        return $data;
    }
}
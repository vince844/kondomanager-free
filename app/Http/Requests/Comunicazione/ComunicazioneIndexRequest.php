<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Comunicazione;

use App\Traits\OrdinaElenco;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ComunicazioneIndexRequest extends FormRequest
{
    use OrdinaElenco;

    /** ⚠️ Fuori «Condomini» e «Anagrafiche»: sono elenchi, non valori. */
    public static function colonneOrdinabili(): array
    {
        return [
            'created_at'   => 'created_at',
            'subject'      => 'subject',
            'priority'     => fn () => DB::raw("CASE priority WHEN 'urgente' THEN 4 WHEN 'alta' THEN 3 WHEN 'media' THEN 2 WHEN 'bassa' THEN 1 ELSE 0 END"),
            'is_published' => 'is_published',
            'letture'      => 'letture_aperte_count',
        ];
    }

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
            'page'              => ['sometimes', 'integer', 'min:1'],
            'per_page'          => ['sometimes', 'integer'],
            'subject'           => ['sometimes', 'string', 'max:255'],
            'priority'          => ['sometimes', 'array'],
            'priority.*'        => ['string', 'in:bassa,media,alta,urgente'],
            'condominio_id'     => ['nullable', 'array'],
            'condominio_id.*'   => ['integer'],
            'visibility'        => ['nullable', 'array'],
            'visibility.*'      => ['string', 'in:published,draft,pending,private,scheduled'],
            'solo_private'      => ['sometimes', 'boolean'],
            'search'            => ['nullable', 'string'],
        ], self::regoleOrdinamento(array_keys(self::colonneOrdinabili())));
    }
}

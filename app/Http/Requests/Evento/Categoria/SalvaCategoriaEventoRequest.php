<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Evento\Categoria;

use App\Enums\CategoriaEventoEnum;
use App\Enums\ColoreCategoriaEvento;
use App\Models\CategoriaEvento;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Una categoria dell'agenda, nuova o da modificare (Coda 936). Di una categoria di serie passa solo il colore: il resto di ciò che arriva si ignora.
 */
class SalvaCategoriaEventoRequest extends FormRequest
{
    /** Chi può lo dice la policy, nel controller. */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim((string) preg_replace('/\s+/u', ' ', $this->input('name')))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $colore = ['required', Rule::enum(ColoreCategoriaEvento::class)];

        if ($this->categoria()?->eDiSerie()) {
            return ['colore' => $colore];
        }

        return [
            'name' => ['bail', 'required', 'string', 'max:60', $this->nomeLibero(...)],
            'description' => ['nullable', 'string', 'max:255'],
            'colore' => $colore,
        ];
    }

    /**
     * Due categorie con lo stesso nome non si distinguono, e quello di una di serie resta suo anche finché la riga non c'è. Il confronto si fa qui perché
     * la stessa regola valga con ogni database, maiuscole comprese.
     */
    private function nomeLibero(string $campo, mixed $valore, Closure $errore): void
    {
        $uguale = fn (string $nome) => mb_strtolower($nome) === mb_strtolower((string) $valore);

        $presi = CategoriaEvento::query()
            ->when($this->categoria(), fn ($q, CategoriaEvento $questa) => $q->whereKeyNot($questa->getKey()))
            ->pluck('name')
            ->concat(array_column(CategoriaEventoEnum::cases(), 'value'));

        if ($presi->contains($uguale)) {
            $errore(__('eventi.categorie.nome_preso'));
        }
    }

    private function categoria(): ?CategoriaEvento
    {
        $categoria = $this->route('categoriaEvento');

        return $categoria instanceof CategoriaEvento ? $categoria : null;
    }

    /** I campi da scrivere: la descrizione nel database non può mancare. @return array<string, string> */
    public function campi(): array
    {
        $campi = $this->validated();
        if (array_key_exists('name', $campi)) {
            $campi['description'] = trim((string) ($campi['description'] ?? ''));
        }

        return $campi;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['name' => 'nome', 'description' => 'descrizione', 'colore' => 'colore'];
    }
}

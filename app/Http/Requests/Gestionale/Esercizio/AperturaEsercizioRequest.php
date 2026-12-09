<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Gestionale\Esercizio;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Il clic di «Apri il 2027» (1.13.0-beta.2, tappa 3): `nome`, `data_inizio`, `data_fine`, `gestioni` (le straordinarie spuntate; l'ordinaria si aggancia
 * sempre), `piani` (i piani rate che passano nel nuovo, facoltativo: senza, nessun piano passa), `preventivo` (`importi` o `vuoto`) e `ritorno`. Qui le forme; le regole che leggono il condominio (le date ferme dell'esercizio già creato, il
 * nome, le gestioni proposte, le sovrapposizioni) le rilegge il clic sotto il lucchetto (`AperturaDellEsercizio::apri`).
 */
class AperturaEsercizioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'nome' => ['required', 'string', 'max:255'],
            'data_inizio' => ['required', 'date'],
            'data_fine' => ['required', 'date', 'after_or_equal:data_inizio'],
            'gestioni' => ['sometimes', 'nullable', 'array'],
            'gestioni.*' => ['integer'],
            'piani' => ['sometimes', 'nullable', 'array'],
            'piani.*' => ['integer'],
            'preventivo' => ['required', 'in:importi,vuoto'],
            'ritorno' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'nome.required' => 'Scrivi il nome del nuovo esercizio.',
            'data_inizio.required' => 'Scrivi il primo giorno del nuovo esercizio.',
            'data_inizio.date' => 'Il primo giorno non è una data.',
            'data_fine.required' => 'Scrivi l\'ultimo giorno del nuovo esercizio.',
            'data_fine.date' => 'L\'ultimo giorno non è una data.',
            'data_fine.after_or_equal' => 'L\'esercizio finisce prima di cominciare: l\'ultimo giorno viene dopo il primo.',
            'gestioni.array' => 'Scegli le gestioni straordinarie dall\'elenco.',
            'gestioni.*.integer' => 'Scegli le gestioni straordinarie dall\'elenco.',
            'piani.array' => 'Scegli i piani rate dall\'elenco.',
            'piani.*.integer' => 'Scegli i piani rate dall\'elenco.',
            'preventivo.required' => 'Scegli da dove parte il preventivo: dagli importi dell\'anno che finisce, o vuoto.',
            'preventivo.in' => 'Scegli da dove parte il preventivo: dagli importi dell\'anno che finisce, o vuoto.',
        ];
    }
}

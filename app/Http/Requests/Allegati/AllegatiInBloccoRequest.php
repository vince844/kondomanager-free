<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Allegati;

use App\Support\Allegati\RegoleAllegati;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Gli allegati scelti per «Approva» o «Elimina» in blocco dalla pagina «Allegati» del pannello: al massimo la pagina, 100 righe,
 * come le altre azioni in blocco (`InBloccoRequest`, `CommentiInBloccoRequest`). Quali si possono toccare lo dice la regola della
 * scheda, allegato per allegato, nel servizio: se uno non si può, nessuno cambia.
 */
class AllegatiInBloccoRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Prima delle regole: chi non apre la pagina riceve il rifiuto, non un errore sugli id.
        $user = $this->user();

        return $user !== null && RegoleAllegati::puoAprirePagina($user);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'ids'   => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer', 'min:1'],
        ];
    }

    /**
     * @return list<int>
     */
    public function ids(): array
    {
        return array_map('intval', (array) $this->validated('ids'));
    }
}

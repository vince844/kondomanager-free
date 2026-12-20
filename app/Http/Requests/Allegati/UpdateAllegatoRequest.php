<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Allegati;

use App\Models\Documento;
use App\Support\Allegati\RegoleAllegati;
use App\Support\Segnalazioni\SegnalazioneBloccata;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAllegatoRequest extends FormRequest
{
    public function authorize(): bool|Response
    {
        $user = $this->user();
        $allegato = $this->route('allegato');

        if (! $user || ! $allegato instanceof Documento) {
            return false;
        }

        $elemento = RegoleAllegati::elementoDellAllegato($allegato);
        abort_if($elemento === null, 404);

        // Sulla segnalazione bloccata il rifiuto ha la sua frase (Coda 1122).
        $motivo = SegnalazioneBloccata::motivo($user, $elemento, 'allegati', fn ($el) => RegoleAllegati::puoModificare($user, $allegato, $el));
        if ($motivo !== null) {
            return Response::deny($motivo);
        }

        return RegoleAllegati::puoModificare($user, $allegato, $elemento);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nome' => ['required', 'string', 'max:255'],
        ];
    }
}


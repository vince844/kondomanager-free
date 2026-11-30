<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Resources\Commenti;

use App\Support\Commenti\RegoleCommenti;
use App\Http\Resources\Documenti\DocumentoResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CommentoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();

        return [
            'id'           => $this->id,
            'corpo'        => $this->corpo,
            'stato'        => $this->stato,
            'user_id'      => $this->user_id,
            'created_at'   => $this->created_at?->toISOString(),
            'modificato'   => $this->modificato_at !== null,
            'modificato_at' => $this->modificato_at?->toISOString(),
            'moderato_at'  => $this->moderato_at?->toISOString(),
            'deleted_at'   => $this->deleted_at?->toISOString(),
            // Con l'autore eliminato la relazione è caricata e vuota: il commento resta, con «utente eliminato».
            'autore'       => $this->when($this->resource->relationLoaded('autore'), function () {
                if ($this->autore === null) {
                    return ['id' => null, 'name' => DocumentoResource::AUTORE_ELIMINATO, 'anagrafica' => null];
                }

                return [
                    'id'         => $this->autore->id,
                    'name'       => $this->autore->name,
                    'anagrafica' => $this->autore->relationLoaded('anagrafica')
                        ? ['nome' => $this->autore->anagrafica?->nome]
                        : null,
                ];
            }),
            'azioni'       => [
                'modifica' => $user ? RegoleCommenti::puoModificare($user, $this->resource) : false,
                'elimina'  => $user ? RegoleCommenti::puoEliminare($user, $this->resource) : false,
                'approva'  => $user ? RegoleCommenti::puoApprovare($user, $this->resource) : false,
                'nascondi' => $user ? RegoleCommenti::puoNascondere($user, $this->resource) : false,
                'mostra'   => $user ? RegoleCommenti::puoMostrareDiNuovo($user, $this->resource) : false,
            ],
        ];
    }
}

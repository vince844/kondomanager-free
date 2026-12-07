<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Resources\Gestionale\Tabelle;

use App\Http\Resources\Gestionale\Palazzine\PalazzinaResource;
use App\Http\Resources\Gestionale\Scale\ScalaResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

class TabellaResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    /** @var array<int, bool> una lettura per condominio, non una per riga dell'elenco */
    private static array $palazzine = [];

    private static function haPalazzine(int $condominioId): bool
    {
        return self::$palazzine[$condominioId] ??= \Illuminate\Support\Facades\DB::table('palazzine')->where('condominio_id', $condominioId)->exists();
    }

    public function toArray(Request $request): array
    {
         return [
            'id'                 => $this->id,
            'nome'               => Str::ucfirst($this->nome),
            'descrizione'        => $this->descrizione,
            'tipo'               => $this->tipo,
            'note'               => $this->note,
            'quota'              => $this->quota,
            'numero_decimali'    => $this->numero_decimali,
            // Come si forma la tabella (issue #75): a mano, o in due passaggi.
            'formazione'         => $this->formazione ?? 'a_mano',
            // La voce «Edifici» nel menu: la tabella è già in due passaggi, o il condominio ha delle palazzine fra cui dividere.
            'con_edifici'        => ($this->formazione ?? 'a_mano') === 'due_passaggi' || self::haPalazzine((int) $this->condominio_id),
            'immobili_count'     => $this->whenCounted('quote'),
            'conti_count'        => $this->whenCounted('conti'),
            'palazzina'          => new PalazzinaResource($this->whenLoaded('palazzina')),
            'scala'              => new ScalaResource($this->whenLoaded('scala')),
        ];
    }
}

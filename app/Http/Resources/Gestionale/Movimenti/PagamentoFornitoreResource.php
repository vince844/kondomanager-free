<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Resources\Gestionale\Movimenti;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PagamentoFornitoreResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'                     => $this->id,
            'data_pagamento'         => $this->data_pagamento?->format('Y-m-d'),
            'data_pagamento_fmt'     => $this->data_pagamento?->format('d/m/Y'),
            'metodo_pagamento'       => $this->metodo_pagamento?->value ?? $this->metodo_pagamento,
            'stato'                  => $this->stato?->value ?? $this->stato,
            'importo_lordo'          => $this->importo_lordo,
            'importo_netto'          => $this->importo_netto,
            'importo_ritenuta'       => $this->importo_ritenuta,
            'importo_commissione'    => $this->importo_commissione,
            'iban_beneficiario'      => $this->iban_beneficiario,
            'bonifico_parlante'      => $this->bonifico_parlante,
            'tipo_detrazione'        => $this->tipo_detrazione?->value ?? $this->tipo_detrazione,
            'storno_cross_esercizio' => $this->storno_cross_esercizio,
            // Il motivo scritto confermando lo scoperto del conto o il pagamento oltre il residuo: il dettaglio lo mostra, «Modifica» parte con lui.
            'note_override'          => $this->note_override,
            'fornitore'              => $this->whenLoaded('fornitore', function () {
                return [
                    'id'              => $this->fornitore->id,
                    'ragione_sociale' => $this->fornitore->ragione_sociale,
                ];
            }),
            // Fallback allo snapshot se il fornitore reale è stato eliminato
            'fornitore_snapshot'     => $this->fornitore_snapshot,
            'conto_corrente'         => $this->whenLoaded('contoCorrente', function () {
                return [
                    'id'   => $this->contoCorrente->id,
                    'nome' => $this->contoCorrente->nome,
                    'iban' => $this->contoCorrente->iban,
                ];
            }),
            'scrittura'              => $this->whenLoaded('scrittura', function () {
                return [
                    'id'          => $this->scrittura->id,
                    'descrizione' => $this->scrittura->descrizione,
                ];
            }),
            // v1.9.1-beta.7: campi per navigazione dettaglio scrittura e distinzione record storno
            'is_storno'              => $this->pagamento_padre_id !== null,
            'scrittura_contabile_id' => $this->scrittura_contabile_id,
        ];
    }
}


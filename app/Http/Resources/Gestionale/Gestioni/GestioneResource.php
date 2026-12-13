<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Resources\Gestionale\Gestioni;

use App\Http\Resources\Gestionale\Esercizi\EsercizioResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

class GestioneResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
         
         return [
            'id'                => $this->id,
            'nome'              => Str::ucfirst($this->nome),
            'descrizione'       => $this->descrizione,
            'note'              => $this->note,
            'tipo'              => $this->tipo,
            'data_inizio'       => $this->data_inizio,
            'data_fine'         => $this->data_fine,
            'esercizio'         => EsercizioResource::collection($this->whenLoaded('esercizi')),
            'periodo'           => $this->periodoNellEsercizio(),
            // Coda 1037: nell'elenco delle gestioni, «In corso» nella colonna della fine e «Chiudi i lavori» o «Riapri i lavori» nel menu della riga.
            'lavori'            => $this->resource->relationLoaded('pivot') ? \App\Services\Riparto\LavoriDellOpera::stato($this->resource) : new \Illuminate\Http\Resources\MissingValue(),
        ];
    }

    /**
     * Il periodo della gestione nell'esercizio da cui si guarda (Coda 967), solo per una riga che viene da `$esercizio->gestioni()` e porta quindi la sua
     * riga di `esercizio_gestione`: l'elenco delle gestioni di un esercizio. Una riga senza date nell'esercizio la scrivono la creazione del condominio,
     * «Nuovo esercizio» (fino alla decisione 1216) e l'importatore; per un'ordinaria il periodo è allora l'esercizio (come al clic, all'aggancio e in `CompetenzaDelPiano`), in nero. Per
     * una straordinaria si dicono le date della gestione, con `della_gestione` vero: l'elenco le mostra in grigio, con il suggerimento.
     *
     * @return array{data_inizio: ?string, data_fine: ?string, della_gestione: bool}|\Illuminate\Http\Resources\MissingValue
     */
    private function periodoNellEsercizio(): array|\Illuminate\Http\Resources\MissingValue
    {
        if (! $this->resource->relationLoaded('pivot')) {
            return new \Illuminate\Http\Resources\MissingValue();
        }
        $giorno = fn ($data) => $data === null ? null : substr(is_string($data) ? $data : $data->toDateString(), 0, 10);
        $inizio = $this->resource->pivot->data_inizio;
        $fine = $this->resource->pivot->data_fine;
        if ($inizio !== null && $fine !== null) {
            return ['data_inizio' => $giorno($inizio), 'data_fine' => $giorno($fine), 'della_gestione' => false];
        }
        $esercizio = $this->resource->relationLoaded('esercizi') ? $this->resource->esercizi->firstWhere('id', $this->resource->pivot->esercizio_id) : null;
        if ($this->tipo === 'ordinaria' && $esercizio !== null) {
            return ['data_inizio' => $giorno($esercizio->data_inizio), 'data_fine' => $giorno($esercizio->data_fine), 'della_gestione' => false];
        }

        return ['data_inizio' => $giorno($this->data_inizio), 'data_fine' => $giorno($this->data_fine), 'della_gestione' => true];
    }
}

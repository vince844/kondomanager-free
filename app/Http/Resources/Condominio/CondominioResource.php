<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Resources\Condominio;

use App\Http\Resources\Anagrafica\AnagraficaConIndirizzoResource;
use App\Http\Resources\Gestionale\Esercizi\EsercizioResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

class CondominioResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'                    => $this->id,
            'codice_identificativo' => $this->codice_identificativo,
            'nome'                  => $this->nome ? Str::ucfirst($this->nome) : null,
            'codice_fiscale'        => $this->codice_fiscale ? Str::upper($this->codice_fiscale) : null,
            'email'                 => $this->email,
            'note'                  => $this->note,
            'indirizzo'             => $this->indirizzo ? Str::ucfirst($this->indirizzo) : null,
            // ⚠️ Niente `Str::title()`: spezza le particelle dei nomi italiani — «Reggio
            // nell'Emilia» diventava «Reggio Nell'emilia», «L'Aquila» diventava «L'aquila», e
            // sono 1.145 comuni su 7.894. Da quando il pulsante di ricerca pesca il nome
            // autorevole da ISTAT, questa riga lo distruggeva al primo salvataggio.
            'comune'                => $this->comune,
            'provincia'             => $this->provincia ? Str::upper($this->provincia) : null,
            'cap'                   => $this->cap,
            'anno_costruzione'      => $this->anno_costruzione,
            'anno_acquisizione'     => $this->anno_acquisizione,
            'numero_piani'          => $this->numero_piani,
            'comune_catasto'        => $this->comune_catasto,   // vedi la nota su `comune`
            'codice_catasto'        => $this->codice_catasto ? Str::upper($this->codice_catasto) : null,
            'sezione_catasto'       => $this->sezione_catasto ? Str::upper($this->sezione_catasto) : null,
            'foglio_catasto'        => $this->foglio_catasto ? Str::upper($this->foglio_catasto) : null,
            'particella_catasto'    => $this->particella_catasto ? Str::upper($this->particella_catasto) : null,
            // Le persone del palazzo: l'elenco condomìni le mostra con il nome e, nel pannello, l'indirizzo (Coda 408). Il resto
            // della persona sta nella sua scheda, che chiede «Visualizza anagrafiche».
            'anagrafiche'           => AnagraficaConIndirizzoResource::collection($this->whenLoaded('anagrafiche')),
            // Negli elenchi la relazione è già caricata (Coda 661); altrove si legge qui.
            'esercizio_aperto'      => new EsercizioResource(
                $this->resource->relationLoaded('esercizioAperto')
                    ? $this->resource->esercizioAperto
                    : $this->esercizioAperto()->first()
            ),
            
        ];
    }
}
<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Traits;

use App\Support\TestoFormattato;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * La descrizione di una comunicazione o di una segnalazione scritta con l'editor è HTML. Le pagine che la mostrano come
 * testo (le card della dashboard, l'elenco e la scheda della segnalazione del condòmino) la chiedono senza tag, con
 * `TestoFormattato::inTesto()`: senza, si vedrebbero `<p>` e `<strong>`. Le pagine che la sanno mostrare formattata
 * (la scheda dello studio, la comunicazione aperta) e i moduli di modifica la ricevono com'è.
 *
 * Per le risorse di comunicazioni e segnalazioni, e per le loro figlie del portale.
 */
trait DescrizioneInTesto
{
    /** Vero solo dove la pagina la chiede in testo. */
    public bool $descrizioneInTesto = false;

    /** Una raccolta con la descrizione in testo. */
    public static function raccoltaInTesto(mixed $risorse): AnonymousResourceCollection
    {
        $raccolta = static::collection($risorse);
        $raccolta->collection->each(function ($risorsa): void {
            $risorsa->descrizioneInTesto = true;
        });

        return $raccolta;
    }

    /** Una sola risorsa con la descrizione in testo. */
    public function conDescrizioneInTesto(): static
    {
        $this->descrizioneInTesto = true;

        return $this;
    }

    protected function descrizionePerLaPagina(): ?string
    {
        $descrizione = $this->resource->description;

        return $this->descrizioneInTesto && $descrizione !== null ? TestoFormattato::inTesto($descrizione) : $descrizione;
    }
}

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Events\Comunicazioni;

use App\Models\Comunicazione;
use App\Services\Notifiche\DestinatariNotifica;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Arr;

class NotifyUserOfCreatedComunicazione
{
    use Dispatchable, SerializesModels;

    public array $validated;
    public Comunicazione $comunicazione;

    /**
     * Gli id delle anagrafiche che la vedevano quando è nata. L'ascoltatore gira in coda e avvisa solo loro, se la vedono ancora: chi è
     * aggiunto dopo riceve l'avviso della modifica, non anche questo. Nullo per gli avvisi messi in coda da una versione di prima.
     *
     * @var array<int, int>|null
     */
    public ?array $platea = null;

    public function __construct(array $validated, Comunicazione $comunicazione)
    {
        // I file caricati restano fuori: l'ascoltatore gira in coda, e un file non ci si può mettere (Coda 1252).
        $this->validated = Arr::except($validated, ['allegati']);
        $this->comunicazione = $comunicazione;
        $this->platea = app(DestinatariNotifica::class)->perModello($comunicazione)->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Di chi vede adesso l'oggetto, quelli a cui va l'avviso di `$evento`: per quello della creazione di una comunicazione solo chi la
     * vedeva anche alla nascita, per gli altri eventi tutti. Lo chiamano l'ascoltatore e il conto delle email ferme.
     *
     * @param  \Illuminate\Support\Collection<int, int>  $adesso
     * @return \Illuminate\Support\Collection<int, int>
     */
    public static function soloDiAllora(?object $evento, \Illuminate\Support\Collection $adesso): \Illuminate\Support\Collection
    {
        if (! $evento instanceof self || $evento->platea === null) {
            return $adesso;
        }

        return $adesso->intersect($evento->platea)->values();
    }

}

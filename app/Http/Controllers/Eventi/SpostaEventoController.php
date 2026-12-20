<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Eventi;

use App\Http\Controllers\Controller;
use App\Http\Requests\Evento\SpostaEventoRequest;
use App\Models\Evento;
use App\Services\Eventi\SerieDaCambiareDalModulo;
use App\Services\Eventi\SpostaEvento;
use App\Traits\HandleFlashMessages;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * «Trascina» nel calendario dell'agenda (Coda 1055). Con esito buono non c'è un avviso in testa alla pagina: il calendario dice «Spostato a …», con
 * «Annulla». Un avviso c'è solo se non si è spostato.
 */
class SpostaEventoController extends Controller
{
    use HandleFlashMessages;

    public function __invoke(SpostaEventoRequest $request, Evento $evento, SpostaEvento $servizio): RedirectResponse
    {
        Gate::authorize('sposta', $evento);

        $dati = $request->validated();

        try {
            $servizio->sposta(
                $evento,
                CarbonImmutable::parse($dati['start_time']),
                CarbonImmutable::parse($dati['end_time']),
                $dati['mode'] ?? null,
                empty($dati['occurrence_date']) ? null : CarbonImmutable::parse($dati['occurrence_date']),
            );
        } catch (SerieDaCambiareDalModulo) {
            return back()->with($this->flashError(__('eventi.error_sposta_serie')));
        }

        return back();
    }
}

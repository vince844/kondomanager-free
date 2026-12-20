<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support;

use App\Models\Condominio;
use App\Services\Condomini\CardElencoCondomini;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Il condominio già scelto nella dashboard dello studio, che «Azioni» porta alla pagina nuova (decisione 1469, Coda 1133): `?condominio=<id>`.
 *
 * Vale solo un numero intero positivo scritto con le sole cifre, come il condominio della dashboard (`DashboardController::condominioScelto`), di un
 * condominio che chi scrive vede: con «Visualizza condomini» (`view` sul condominio) e dentro `CardElencoCondomini::baseVisibile`, il perimetro di
 * «Scrivi una comunicazione» (`ComunicazioneController::aiCondomini`). Tutto il resto si ignora: la pagina si apre vuota, come prima, e non dà errore.
 */
final class CondominioGiaScelto
{
    public static function dallaRichiesta(Request $request): ?int
    {
        $chiesto = $request->query('condominio');
        if (! is_string($chiesto) || ! ctype_digit($chiesto) || strlen($chiesto) > 18) {
            return null;
        }

        $id = (int) $chiesto;
        $utente = $request->user();
        if ($id <= 0 || $utente === null || Gate::forUser($utente)->denies('view', Condominio::class)) {
            return null;
        }

        return app(CardElencoCondomini::class)->baseVisibile($utente)->where('condomini.id', $id)->exists() ? $id : null;
    }
}

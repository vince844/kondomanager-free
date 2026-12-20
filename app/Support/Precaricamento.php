<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Una richiesta che il browser fa in anticipo, prima che la persona apra la pagina: non è un'apertura, quindi non toglie «nuovo» a un documento,
 * non segna letta una comunicazione e non cambia il palazzo o la vista ricordati.
 *
 * Due intestazioni (decisione 1554 (5)): `Purpose: prefetch` è quella di Inertia (il menu del palazzo della Casa); `Sec-Purpose` è quella dei browser,
 * per i collegamenti che precaricano da sé, e vale «prefetch» o «prefetch;prerender». Prima si guardava solo la prima, e un precaricamento del browser
 * contava come apertura (lente sicurezza della 1.13.0-beta.5, R3).
 */
final class Precaricamento
{
    public static function e(Request $request): bool
    {
        if (strtolower(trim((string) $request->header('Purpose'))) === 'prefetch') {
            return true;
        }

        return str_starts_with(strtolower(trim((string) $request->header('Sec-Purpose'))), 'prefetch');
    }
}

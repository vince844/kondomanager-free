<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Portale;

use App\Models\Comunicazione;
use App\Models\Documento;
use App\Models\Segnalazione;

/**
 * Il segno di ciò che la persona ha mandato e gli altri non vedono ancora (Coda 389, decisione 262), in un posto solo per le segnalazioni, le comunicazioni
 * e i documenti del portale: `da_approvare` finché lo studio non lo approva, `bozza` se è approvato e non pubblicato, `null` se è uscito.
 *
 * I propri eventi in agenda hanno lo stesso segno, con le loro regole: {@see AgendaDelPortale::propriNonUsciti()}.
 *
 * Negli elenchi del portale ci sono solo i propri non usciti (`scopeVisibiliNelPortale()`), quindi il segno lo legge solo chi l'ha mandato. Una segnalazione o
 * una comunicazione **privata** non ha segno: la vedono solo chi l'ha scritta e lo studio, prima e dopo l'approvazione.
 */
final class NonAncoraUscito
{
    /** @return 'da_approvare'|'bozza'|null */
    public static function stato(Segnalazione|Comunicazione|Documento $elemento): ?string
    {
        if (! $elemento instanceof Documento && $elemento->is_private) {
            return null;
        }

        return match (true) {
            ! (bool) $elemento->is_approved => 'da_approvare',
            ! (bool) $elemento->is_published => 'bozza',
            default => null,
        };
    }
}

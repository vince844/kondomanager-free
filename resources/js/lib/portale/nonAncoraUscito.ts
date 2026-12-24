// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { trans } from 'laravel-vue-i18n';
import type { NonAncoraUscito } from '@/types/portale';

/**
 * Il segno di una tua segnalazione o comunicazione che gli altri non vedono ancora (Coda 389): «Da approvare» finché lo studio non l'approva, «Non
 * pubblicata» se l'ha approvata senza pubblicarla; `null` per una uscita, che non ha segno. Lo dice il server (`NonAncoraUscito::stato()`).
 */
export function etichettaNonUscita(stato: NonAncoraUscito | null | undefined): string | null {
    switch (stato) {
        case 'da_approvare':
            return trans('portale.elenco.da_approvare');
        case 'bozza':
            return trans('portale.elenco.non_pubblicata');
        default:
            return null;
    }
}

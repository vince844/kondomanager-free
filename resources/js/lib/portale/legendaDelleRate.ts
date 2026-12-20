// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import type { RataNelGrafico } from '@/types/portale';

/**
 * La legenda della linea del tempo delle rate, una sola per la Casa e per la pagina della posizione (tappa 14, scelta D8): le regole stanno qui, il disegno in
 * `components/portale/casa/LegendaDelleRate.vue`. I colori dei cerchi sono quelli della linea (`classiDelCerchioLegenda()` di `casa.ts`).
 */

/** Il cerchio della voce «versata in parte»: rosso se la rata pagata in parte è scaduta, arancio se è da pagare. */
export type StatoDelVersamentoParziale = 'scaduta' | 'da_pagare';

/**
 * La voce «versata in parte» c'è solo se sulla linea c'è un giorno pagato in parte: scaduto, da pagare o pagato in parte, con un versato fra zero e
 * l'importo. Il cerchio prende il colore del primo giorno così: `scaduta` se è scaduto, `da_pagare` altrimenti. `null` senza giorni così.
 */
export function statoDelVersamentoParziale(rate: ReadonlyArray<RataNelGrafico>): StatoDelVersamentoParziale | null {
    const trovata = rate.find(
        (rata) =>
            (rata.stato === 'scaduta' || rata.stato === 'parziale' || rata.stato === 'da_pagare') &&
            (rata.versato ?? 0) > 0 &&
            (rata.versato ?? 0) < rata.importo,
    );

    if (!trovata) {
        return null;
    }

    return trovata.stato === 'scaduta' ? 'scaduta' : 'da_pagare';
}

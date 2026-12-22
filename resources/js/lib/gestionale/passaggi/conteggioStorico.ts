// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import type { StoricoTitolaritaDati } from '@/types/gestionale/passaggi';

/**
 * Coda 1247: ciò che il pulsante dello storico conta, nella scheda «Anagrafiche» e in quella dell'unità: « · 2 passaggi», « · 1 passaggio, 1 annullato»,
 * « · 1 annullato». Prima, annullato l'ultimo passaggio, il numero spariva, e sotto il pulsante c'era ancora il passaggio annullato con la sua nota.
 * Senza passaggi in vigore `passaggi` conta le righe chiuse (lo storico importato, una data scritta a mano): si chiamano « · 1 periodo chiuso», come nel cassetto.
 */
export function conteggioStorico(storico: Pick<StoricoTitolaritaDati, 'passaggi' | 'annullati' | 'subentri'>): string {
    const annullati = storico.annullati ?? 0;
    const soloPeriodi = storico.subentri !== undefined && !storico.subentri.some((p) => !p.annullato);
    const [uno, molti] = soloPeriodi ? ['periodo chiuso', 'periodi chiusi'] : ['passaggio', 'passaggi'];
    const parti = [
        storico.passaggi ? `${storico.passaggi} ${storico.passaggi === 1 ? uno : molti}` : '',
        annullati ? `${annullati} ${annullati === 1 ? 'annullato' : 'annullati'}` : '',
    ].filter(Boolean);

    return parti.length ? ` · ${parti.join(', ')}` : '';
}

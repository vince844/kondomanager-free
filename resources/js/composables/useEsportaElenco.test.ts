// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Esporta» e «Stampa» di un elenco (decisione 1466): le parole del menu dopo i due punti e l'ordine delle righe scelte nella finestra.
 */

import { describe, expect, test, vi } from 'vitest';
import { useEsportaElenco } from './useEsportaElenco';

vi.stubGlobal('route', (nome: string) => `/${nome}`);

function usa(elenco: 'anagrafiche' | 'condomini' | 'fornitori', righe: Record<string, unknown>[], scelti: number[], totale = righe.length) {
    return useEsportaElenco({
        elenco,
        rottaElenco: 'x.elenco',
        rottaScelte: 'x.scelte',
        filtri: () => ({}),
        ordine: () => ({}),
        totale: () => totale,
        scelti: () => scelti,
        righe: () => righe,
    });
}

describe('useEsportaElenco', () => {
    test.each([
        ['anagrafiche', 'Tutto l\'elenco: nessuna anagrafica'],
        ['condomini', 'Tutto l\'elenco: nessun condominio'],
        ['fornitori', 'Tutto l\'elenco: nessun fornitore'],
    ] as const)('senza righe, dopo i due punti la parola è minuscola (%s)', (elenco, atteso) => {
        expect(`Tutto l'elenco: ${usa(elenco, [], [], 0).conteggio.value}`).toBe(atteso);
    });

    test('con le righe il conteggio è quello di sempre', () => {
        expect(usa('anagrafiche', [{ id: 1, nome: 'Ada' }], [], 184).conteggio.value).toBe('184 anagrafiche');
    });

    test('le righe scelte vanno in ordine di nome, come il file; tutto l\'elenco resta nell\'ordine della pagina', () => {
        const righe = [
            { id: 1, ragione_sociale: 'Zeta', categoria: 'A' },
            { id: 2, ragione_sociale: 'Alfa', categoria: 'B' },
            { id: 3, ragione_sociale: 'Èra', categoria: 'C' },
            { id: 4, ragione_sociale: 'Beta', categoria: 'D' },
        ];
        const u = usa('fornitori', righe, [1, 2, 3]);
        u.apriStampa('scelte');
        expect(u.finestra.value.righe.map((r) => r.id)).toEqual([2, 3, 1]);
        u.apriStampa('elenco');
        expect(u.finestra.value.righe.map((r) => r.id)).toEqual([1, 2, 3, 4]);

        const p = usa('anagrafiche', [{ id: 1, nome: 'Zeno' }, { id: 2, nome: 'ada' }], [1, 2]);
        p.apriStampa('scelte');
        expect(p.finestra.value.righe.map((r) => r.id)).toEqual([2, 1]);
    });
});

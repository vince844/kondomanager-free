// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le cifre di «Sposta l'acconto»: le rate si riempiono nell'ordine in cui arrivano, il massimo è l'utile e, con rate da pagare, non oltre quanto resta;
 * una destinazione rifiutata non prende niente.
 */
import { describe, expect, test } from 'vitest';
import { distribuisci, fraseDelleRate, importoValido, massimoDelloSpostamento, restaNellaGestione, type DestinazioneDellAcconto, type RataDellaDestinazione } from './spostaAcconto';

const rata = (numero: number, residuo: number, importo = 9000): RataDellaDestinazione => ({ rata_id: numero, rata_quote_id: 10 + numero, numero, piano: 'Rate ordinarie 2026', scadenza: '2026-03-01', importo, residuo });
const destinazione = (extra: Partial<DestinazioneDellAcconto> = {}): DestinazioneDellAcconto => ({
    gestione_id: 1291, nome: 'Contabilità generale', esercizio: 'Esercizio 2026', rate_non_emesse: false, rifiuto: null, da_pagare: 18000, rate: [rata(1, 9000), rata(2, 9000)], ...extra,
});
const euro = (c: number) => `€ ${(c / 100).toFixed(2).replace('.', ',')}`;

describe('distribuisci', () => {
    test('riempie le rate nell\'ordine in cui arrivano: la prima intera, la seconda per il resto', () => {
        const righe = distribuisci([rata(1, 9000), rata(2, 9000)], 15000);
        expect(righe.map((r) => [r.numero, r.paga, r.resta, r.pagata])).toEqual([[1, 9000, 0, true], [2, 6000, 3000, false]]);
    });

    test('non riordina: l\'ordine è quello del server, anche se la seconda ha il numero più basso', () => {
        const righe = distribuisci([rata(2, 4000), rata(1, 9000)], 5000);
        expect(righe.map((r) => [r.numero, r.paga])).toEqual([[2, 4000], [1, 1000]]);
    });

    test('con poco denaro le rate che non si toccano non compaiono; con più denaro del dovuto, ognuna prende al più il suo residuo', () => {
        expect(distribuisci([rata(1, 9000), rata(2, 9000)], 2500).map((r) => r.numero)).toEqual([1]);
        expect(distribuisci([rata(1, 9000)], 50000).map((r) => r.paga)).toEqual([9000]);
        expect(distribuisci([rata(1, 9000)], 0)).toEqual([]);
    });
});

describe('il massimo', () => {
    test('senza rate è l\'utile', () => {
        expect(massimoDelloSpostamento(15000, destinazione({ rate: [], da_pagare: 0 }))).toBe(15000);
    });

    test('con rate da pagare è il minore fra l\'utile e quanto resta da pagare', () => {
        expect(massimoDelloSpostamento(15000, destinazione())).toBe(15000);
        expect(massimoDelloSpostamento(25000, destinazione())).toBe(18000);
    });

    test('una destinazione rifiutata, o nessuna destinazione, non prende niente', () => {
        expect(massimoDelloSpostamento(15000, destinazione({ rate_non_emesse: true, rifiuto: 'ha rate non ancora emesse', rate: [], da_pagare: 0 }))).toBe(0);
        expect(massimoDelloSpostamento(15000, null)).toBe(0);
    });
});

describe('importo, resto e frase', () => {
    test('l\'importo vale da un centesimo al massimo', () => {
        expect(importoValido(15000, 15000)).toBe(true);
        expect(importoValido(15001, 15000)).toBe(false);
        expect(importoValido(0, 15000)).toBe(false);
    });

    test('quello che resta nella gestione dell\'acconto', () => {
        expect(restaNellaGestione(15000, 15000)).toBe(0);
        expect(restaNellaGestione(15000, 6000)).toBe(9000);
        expect(restaNellaGestione(15000, 99999)).toBe(0);
    });

    test('la frase delle rate, al singolare e al plurale, vuota senza rate', () => {
        expect(fraseDelleRate('Anna Bianchi', destinazione(), euro)).toBe('Qui Anna Bianchi ha 2 rate emesse da pagare, € 180,00.');
        expect(fraseDelleRate('Anna Bianchi', destinazione({ rate: [rata(1, 9000)], da_pagare: 9000 }), euro)).toBe('Qui Anna Bianchi ha 1 rata emessa da pagare, € 90,00.');
        expect(fraseDelleRate('Anna Bianchi', destinazione({ rate: [], da_pagare: 0 }), euro)).toBe('');
    });
});

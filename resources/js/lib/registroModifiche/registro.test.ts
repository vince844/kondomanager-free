// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I giorni della «Storia» (decisione 1008): la fascia di un giorno («Oggi», «Ieri», poi la data), le righe divise per giorno con l'ora sola,
 * e il giorno di oggi sull'ora italiana.
 */
import { describe, expect, test } from 'vitest';
import { giornoDellaStoria, oggiInItalia, righePerGiorno } from './registro';

describe('giornoDellaStoria', () => {
    test.each([
        ['04/12/2026', '04/12/2026', 'Oggi, 4 dicembre 2026'],
        ['03/12/2026', '04/12/2026', 'Ieri, 3 dicembre 2026'],
        ['02/12/2026', '04/12/2026', '2 dicembre 2026'],
        ['31/12/2026', '01/01/2027', 'Ieri, 31 dicembre 2026'],
        ['28/02/2027', '01/03/2027', 'Ieri, 28 febbraio 2027'],
        ['05/12/2026', '04/12/2026', '5 dicembre 2026'],
    ])('%s con oggi %s → %s', (data, oggi, attesa) => {
        expect(giornoDellaStoria(data, oggi)).toBe(attesa);
    });
});

describe('righePerGiorno', () => {
    test('nell\'ordine in cui arrivano, un gruppo per giorno, con l\'ora di ogni riga', () => {
        const gruppi = righePerGiorno([
            { id: 4, avvenuta_il: '04/12/2026 22:32' }, { id: 3, avvenuta_il: '04/12/2026 22:29' }, { id: 2, avvenuta_il: '03/12/2026 18:26' },
        ]);
        expect(gruppi.map((g) => [g.giorno, g.righe.map((r) => [r.id, r.ora])])).toEqual([
            ['04/12/2026', [[4, '22:32'], [3, '22:29']]],
            ['03/12/2026', [[2, '18:26']]],
        ]);
        expect(righePerGiorno([])).toEqual([]);
    });
});

describe('oggiInItalia', () => {
    test('il giorno sull\'ora italiana, nella forma delle righe: a mezzanotte e mezza di Roma è già il giorno dopo', () => {
        expect(oggiInItalia(new Date('2026-12-04T23:30:00Z'))).toBe('05/12/2026');
        expect(oggiInItalia(new Date('2026-12-04T10:00:00Z'))).toBe('04/12/2026');
    });
});

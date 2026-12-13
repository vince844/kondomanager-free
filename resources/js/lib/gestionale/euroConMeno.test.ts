// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { describe, expect, it } from 'vitest';
import { euro } from '@/lib/gestionale/fatture/fatturaRettificata';
import { euroConMeno, euroConSegno } from '@/lib/gestionale/euroConMeno';

describe('euroConMeno', () => {
    it('mette il meno davanti all\'euro e lascia com\'erano le cifre positive e lo zero', () => {
        expect(euroConMeno(-7800, euro)).toBe('− € 78,00');
        expect(euroConMeno(-163000, euro)).toBe('− € 1.630,00');
        expect(euroConMeno(7800, euro)).toBe('€ 78,00');
        expect(euroConMeno(0, euro)).toBe('€ 0,00');
    });
    it('con il segno: «+» per le positive, nessun segno per lo zero', () => {
        expect(euroConSegno(-30000, euro)).toBe('− € 300,00');
        expect(euroConSegno(26000, euro)).toBe('+ € 260,00');
        expect(euroConSegno(0, euro)).toBe('€ 0,00');
    });
});

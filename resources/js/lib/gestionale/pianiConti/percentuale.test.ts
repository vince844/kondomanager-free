// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { describe, expect, test } from 'vitest';
import { aDueDecimali, percentualeDalTesto, percentualeScritta } from './percentuale';

describe('le percentuali scritte a mano', () => {
    test.each([['33,33', 33.33], [' 33,33 ', 33.33], ['33.33', 33.33], [33.33, 33.33], ['', 0], [null, 0], ['100', 100], ['33,333', 33.33]])('«%s» è %s', (testo, numero) => {
        expect(percentualeDalTesto(testo)).toBe(numero);
    });

    test.each(['33,3,3', 'tutto', '33%'])('«%s» non è un numero', (testo) => {
        expect(percentualeDalTesto(testo)).toBeNaN();
    });

    test('il residuo si legge con la virgola e senza il resto dei calcoli in virgola mobile', () => {
        expect(100 - 70.1).not.toBe(29.9);
        expect(aDueDecimali(100 - 70.1)).toBe(29.9);
        expect(percentualeScritta(100 - 70.1)).toBe('29,9');
        expect(percentualeScritta(100)).toBe('100');
    });
});

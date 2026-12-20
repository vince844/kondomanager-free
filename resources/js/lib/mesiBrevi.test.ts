// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I mesi abbreviati sono gli stessi in ogni pagina dello studio: «28 nov». Prima si leggeva «Nov» nella bacheca, «nov» nelle segnalazioni e «NOV» nella
 * dashboard (Coda 1070).
 */
import { describe, expect, test } from 'vitest';
import { MESI_BREVI, meseBreve } from './mesiBrevi';

describe('I mesi abbreviati', () => {
    test('dodici, di tre lettere, minuscoli', () => {
        expect(MESI_BREVI).toHaveLength(12);
        expect(MESI_BREVI.every((m) => /^[a-z]{3}$/.test(m))).toBe(true);
    });

    test('il numero del mese, da 1 a 12; un numero che non c\'è non scrive niente', () => {
        expect([1, 9, 12].map(meseBreve)).toEqual(['gen', 'set', 'dic']);
        expect([0, 13, Number.NaN].map(meseBreve)).toEqual(['', '', '']);
    });
});

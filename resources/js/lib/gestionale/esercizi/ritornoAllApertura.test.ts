// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { describe, expect, test } from 'vitest';
import { conIlRitorno } from './ritornoAllApertura';

describe('conIlRitorno (decisione 1229 (1))', () => {
    test('il segno prima del frammento, con «?» o «&»', () => {
        expect(conIlRitorno('/admin/gestionale/12/saldi')).toBe('/admin/gestionale/12/saldi?dall_apertura=1');
        expect(conIlRitorno('/admin/gestionale/12#rendiconto-5')).toBe('/admin/gestionale/12?dall_apertura=1#rendiconto-5');
        expect(conIlRitorno('/admin/gestionale/12/fatture?stato=da_approvare')).toBe('/admin/gestionale/12/fatture?stato=da_approvare&dall_apertura=1');
    });

    test('verso l\'apertura, o con il segno già messo, l\'indirizzo resta com\'è', () => {
        expect(conIlRitorno('/admin/gestionale/12/esercizi/apertura')).toBe('/admin/gestionale/12/esercizi/apertura');
        expect(conIlRitorno('/admin/gestionale/12/saldi?dall_apertura=1')).toBe('/admin/gestionale/12/saldi?dall_apertura=1');
        expect(conIlRitorno('')).toBe('');
    });
});

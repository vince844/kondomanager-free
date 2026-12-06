// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { describe, expect, test } from 'vitest';
import { campiDellaTrappola } from './campoTrappola';

describe('i campi della trappola nel modulo (Coda 944)', () => {
    test('il campo da lasciare vuoto e il momento cifrato, con i nomi che dà il server', () => {
        expect(campiDellaTrappola({ nome: 'my_name_Ab12', nomeDelMomento: 'valid_from', momento: 'cifrato' })).toEqual({ my_name_Ab12: '', valid_from: 'cifrato' });
    });

    test('con il controllo spento il modulo resta com\'era', () => {
        expect(campiDellaTrappola(null)).toEqual({});
        expect(campiDellaTrappola(undefined)).toEqual({});
    });
});

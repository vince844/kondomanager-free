// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le iniziali della persona (decisione 1005): le prime due parole del nome.
 */
import { describe, expect, test } from 'vitest';
import { inizialiPersona } from './inizialiPersona';

describe('inizialiPersona', () => {
    test.each([
        ['Mario Rossi', 'MR'],
        ['ada conti', 'AC'],
        ['Maria Grazia De Luca', 'MG'],
        ['Prova48', 'P'],
    ])('«%s» → %s', (nome, attese) => {
        expect(inizialiPersona(nome)).toBe(attese);
    });

    test('senza nome, il punto di domanda', () => {
        expect(inizialiPersona('  ')).toBe('?');
        expect(inizialiPersona(null)).toBe('?');
    });
});

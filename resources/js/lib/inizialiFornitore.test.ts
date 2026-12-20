// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le iniziali del fornitore (decisione 1004): senza la forma societaria e le preposizioni.
 */
import { describe, expect, test } from 'vitest';
import { inizialiFornitore } from './inizialiFornitore';

describe('inizialiFornitore', () => {
    test.each([
        ['Bianchi Marco', 'BM'],
        ['Mario Rossi Impianti s.r.l', 'MR'],
        ["Idraulica D'Àngelo S.r.l.", 'ID'],
        ['Edil Sud S.p.A.', 'ES'],
        ['Pulizie della Valle snc', 'PV'],
    ])('«%s» → %s', (nome, attese) => {
        expect(inizialiFornitore(nome)).toBe(attese);
    });

    test('senza parole utili, il punto di domanda', () => {
        expect(inizialiFornitore('S.r.l.')).toBe('?');
        expect(inizialiFornitore('')).toBe('?');
        expect(inizialiFornitore(null)).toBe('?');
    });
});

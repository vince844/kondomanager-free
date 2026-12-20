// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le iniziali del condominio (decisione 1000): senza «Condominio», «Supercondominio» e le preposizioni.
 */
import { describe, expect, test } from 'vitest';
import { inizialiCondominio } from './inizialiCondominio';

describe('inizialiCondominio', () => {
    test.each([
        ['Condominio Demo Foto', 'DF'],
        ['Condominio Demo KM', 'DK'],
        ['Condominio Collaudo 46', 'C4'],
        ['Condominio Via dei Tigli 51', 'VT'],
        ['Supercondominio Parco delle Rose', 'PR'],
        ["Condominio dell'Olmo", 'O'],
        ['Condominio Dimostrativo', 'D'],
        ['Via roma', 'VR'],
        ['condominio aurora', 'A'],
    ])('«%s» → %s', (nome, attese) => {
        expect(inizialiCondominio(nome)).toBe(attese);
    });

    test('un nome fatto solo di parole saltate tiene le sue; senza nome, il punto di domanda', () => {
        expect(inizialiCondominio('Condominio')).toBe('C');
        expect(inizialiCondominio('  ')).toBe('?');
        expect(inizialiCondominio(null)).toBe('?');
    });
});

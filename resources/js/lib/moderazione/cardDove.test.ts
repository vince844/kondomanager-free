// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { describe, expect, test } from 'vitest';
import { doveDaSola, vociDopoLaCard } from './cardDove';

describe('Le card «Nelle segnalazioni» e «Nelle comunicazioni» (decisione 971)', () => {
    test('la card è accesa solo quando la sua voce è sola nel gruppo «Dove»', () => {
        expect(doveDaSola([])).toBeNull();
        expect(doveDaSola(['segnalazioni'])).toBe('segnalazioni');
        expect(doveDaSola(['pdf', 'comunicazioni', 'studio'])).toBe('comunicazioni');
        expect(doveDaSola(['segnalazioni', 'comunicazioni'])).toBeNull();
    });

    test('un clic la sceglie da sola nel gruppo e tiene le voci degli altri gruppi; un secondo clic la spegne', () => {
        expect(vociDopoLaCard([], 'segnalazioni')).toEqual(['segnalazioni']);
        expect(vociDopoLaCard(['pdf', 'comunicazioni'], 'segnalazioni')).toEqual(['pdf', 'segnalazioni']);
        expect(vociDopoLaCard(['segnalazioni', 'comunicazioni'], 'comunicazioni')).toEqual(['comunicazioni']);
        expect(vociDopoLaCard(['pdf', 'segnalazioni'], 'segnalazioni')).toEqual(['pdf']);
        expect(vociDopoLaCard(['segnalazioni'], 'segnalazioni')).toBeNull();
    });
});

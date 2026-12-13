// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { describe, expect, test } from 'vitest';
import { fraseDiTesta, spuntateDiSerie, totaleScalato, type PersonaConAcconto } from './accontiDaScalare';

const euro = (c: number) => `€ ${(c / 100).toFixed(2).replace('.', ',')}`;
const persona = (id: number, acconto: number, scalato: number): PersonaConAcconto => ({
    anagrafica_id: id, nome: `P${id}`, acconto, acconto_formattato: euro(acconto), data: '2027-04-20', data_formattata: '20/04/2027', chiede: 30000, chiede_formattato: euro(30000),
    scalato, resta: 30000 - scalato, resta_formattato: euro(30000 - scalato),
});

describe('lo scalo dell\'acconto nella finestra dell\'emissione', () => {
    test('la frase di testa, al singolare e al plurale', () => {
        expect(fraseDiTesta([persona(1, 20000, 20000)], euro)).toBe('1 persona ha un acconto, € 200,00 in tutto: lo scalo dalle sue rate?');
        expect(fraseDiTesta([persona(1, 20000, 20000), persona(2, 25000, 25000)], euro)).toBe('2 persone hanno un acconto, € 450,00 in tutto: lo scalo dalle loro rate?');
    });

    test('le caselle sono tutte spuntate di serie', () => {
        expect(spuntateDiSerie([persona(1, 100, 100), persona(2, 200, 200)])).toEqual([1, 2]);
    });

    test('il totale scalato conta solo le caselle spuntate, e per la rata più piccola dell\'acconto solo quanto chiede', () => {
        const p = [persona(1, 20000, 20000), persona(2, 50000, 30000)];
        expect(totaleScalato(p, [1, 2])).toBe(50000);
        expect(totaleScalato(p, [2])).toBe(30000);
        expect(totaleScalato(p, [])).toBe(0);
    });
});

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La riga «includili» (decisione 1106) nel caso della decisione: piano 2027 (id 27), la coppia Ugo −€ 100,00 / Elsa +€ 100,00 del 2026 (id 26), Rossi
 * € 50,00 del 2027. Spuntata, la card ha tre saldi e il server riceve [26]; tolta, la card ha solo Rossi e il server riceve [].
 */
import { describe, expect, test } from 'vitest';
import { eserciziDeiSaldi, saldiCheEntrano, type AltroEsercizioDeiSaldi } from './saldiDiAltriEsercizi';

const DEL_2026: AltroEsercizioDeiSaldi = { esercizio_id: 26, nome: 'Esercizio 2026', stato: 'terminato', debito: 10000, credito: 10000, righe: 2,
    frase: '€ 100,00 a debito e € 100,00 a credito di saldi dell\'«Esercizio 2026», terminato: includili nel piano' };
const SALDI = [{ id: 1, importo: -10000, esercizio_id: 26 }, { id: 2, importo: 10000, esercizio_id: 26 }, { id: 3, importo: 5000, esercizio_id: 27 }];

describe('la riga «includili»', () => {
    test('spuntata: la card ha i tre saldi e il server riceve il 2026', () => {
        expect(saldiCheEntrano(SALDI, []).map((s) => s.id)).toEqual([1, 2, 3]);
        expect(eserciziDeiSaldi([DEL_2026], [])).toEqual([26]);
    });

    test('tolta: la card ha solo Rossi, e il server riceve una scelta vuota (i saldi del 2026 restano liberi)', () => {
        expect(saldiCheEntrano(SALDI, [26]).map((s) => s.id)).toEqual([3]);
        expect(eserciziDeiSaldi([DEL_2026], [26])).toEqual([]);
    });

    test('senza righe di altri esercizi non si manda niente, e un saldo senza esercizio resta nella card', () => {
        expect(eserciziDeiSaldi([], [])).toBeNull();
        expect(eserciziDeiSaldi(undefined, [])).toBeNull();
        expect(saldiCheEntrano([{ id: 9, esercizio_id: null }, { id: 10 }], [26]).map((s) => s.id)).toEqual([9, 10]);
    });
});

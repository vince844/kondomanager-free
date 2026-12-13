// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I conti della finestra «Riprendi dalle spese» (Coda 962): la stessa aritmetica intera del server (`Beta3_113RiprendiDalleSpeseTest`).
 * Fonte dell'atteso: i conti a mano del caso (+2 %: € 620,00 → € 632,40; € 1.310,00 → € 1.336,20; € 1.150,00 → € 1.173,00, ma le rate chiedono € 1.200,00).
 */

import { describe, expect, test } from 'vitest';
import { alMinimo, centesimiDa, proposta, propostaDellaVoce, puntiBaseDa, type VoceDaRiprendere } from './riprendiDalleSpese';

const voce = (o: Partial<VoceDaRiprendere>): VoceDaRiprendere => ({ id: 1, nome: 'Luce', capitolo: null, preventivo_prima: 120000, spese_prima: 115000, attuale: 120000, minimo: 120000, fissa: false, lucchetto: true, ...o });

describe('la percentuale', () => {
    test.each([['2', 200], ['2,5', 250], ['2,50', 250], ['2.5', 250], ['0', 0], ['', 0], [' 3 % ', 300], ['12,25', 1225]])('«%s» sono %i centesimi di punto', (testo, atteso) => {
        expect(puntiBaseDa(testo)).toBe(atteso);
    });
    test.each([['abc'], ['2,555'], ['-2'], ['1000']])('«%s» non è una percentuale', (testo) => {
        expect(puntiBaseDa(testo)).toBeNull();
    });
});

describe('la proposta', () => {
    test('+2 %: spese × 1,02 al centesimo', () => {
        expect(proposta(62000, 200)).toBe(63240);
        expect(proposta(131000, 200)).toBe(133620);
        expect(proposta(115000, 200)).toBe(117300);
    });
    test('mezzo centesimo va in su, come nel server', () => {
        expect(proposta(50, 100)).toBe(51);
    });
    test('la voce con le rate che chiedono più della proposta resta al minimo', () => {
        expect(propostaDellaVoce(voce({}), 200)).toBe(120000);
        expect(alMinimo(voce({}), 120000)).toBe(true);
    });
    test('la voce senza spese o ferma resta com\'è', () => {
        expect(propostaDellaVoce(voce({ spese_prima: 0, attuale: 50000, minimo: 0 }), 200)).toBe(50000);
        expect(propostaDellaVoce(voce({ fissa: true, spese_prima: 10, attuale: 7 }), 200)).toBe(7);
    });
    test('controprova: una voce che sale sopra il minimo prende la proposta e non ha la nota', () => {
        const v = voce({ nome: 'Pulizie', spese_prima: 131000, attuale: 123000, minimo: 123000 });
        expect(propostaDellaVoce(v, 200)).toBe(133620);
        expect(alMinimo(v, 133620)).toBe(false);
    });
});

describe('le cifre scritte', () => {
    test.each([['1.336,20', 133620], ['1336,2', 133620], ['1336.20', 133620], ['€ 450', 45000], ['0,5', 50]])('«%s» sono %i centesimi', (testo, atteso) => {
        expect(centesimiDa(testo)).toBe(atteso);
    });
    test('un testo che non è una cifra è null', () => {
        expect(centesimiDa('abc')).toBeNull();
        expect(centesimiDa('')).toBeNull();
    });
});

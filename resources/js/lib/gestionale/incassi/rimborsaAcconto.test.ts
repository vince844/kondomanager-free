// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le cifre di «Rimborsa» su un acconto di due parti (decisione 1365 (2)): Bianchi ha € 100,00 di acconto utile e € 50,00 per il 2027. La proposta toglie
 * prima dall'utile; i limiti e le frasi sono quelli del server.
 */
import { describe, expect, test } from 'vitest';
import { dueParti, fraseDellaDivisione, perLAnnoDopo, propostaDellAnnoDopo, rifiutoDellaDivisione } from './rimborsaAcconto';

const euro = (c: number) => `€ ${(c / 100).toFixed(2).replace('.', ',')}`;
const per = 'per il 2027';

describe('le due parti dell\'acconto', () => {
    test('la divisione si chiede solo con tutte e due le parti', () => {
        expect(dueParti({ utile: 10000, anno_dopo: 5000 })).toBe(true);
        expect(dueParti({ utile: 15000, anno_dopo: 0 })).toBe(false);
        expect(dueParti({ utile: 0, anno_dopo: 5000 })).toBe(false);
    });

    test('«per il 2027», o «per l\'anno dopo» senza l\'anno', () => {
        expect(perLAnnoDopo('2027')).toBe('per il 2027');
        expect(perLAnnoDopo(null)).toBe('per l\'anno dopo');
        expect(perLAnnoDopo(' ')).toBe('per l\'anno dopo');
    });

    test('la proposta: prima l\'utile, il resto dall\'anno dopo, non oltre quella parte', () => {
        expect(propostaDellAnnoDopo(12000, 10000, 5000)).toBe(2000);
        expect(propostaDellAnnoDopo(6000, 10000, 5000)).toBe(0);
        expect(propostaDellAnnoDopo(15000, 10000, 5000)).toBe(5000);
        expect(propostaDellAnnoDopo(18000, 10000, 5000)).toBe(5000);
    });

    test('i limiti, con le frasi del server', () => {
        expect(rifiutoDellaDivisione(12000, 2000, 10000, 5000, per, euro)).toBeNull();
        expect(rifiutoDellaDivisione(12000, 5000, 10000, 5000, per, euro)).toBeNull();
        expect(rifiutoDellaDivisione(12000, 6000, 10000, 5000, per, euro)).toBe('Dall\'acconto per il 2027 puoi rimborsare al massimo € 50,00: è quanto ne resta.');
        expect(rifiutoDellaDivisione(12000, -1000, 10000, 5000, per, euro)).toBe('Quanto viene dall\'acconto per il 2027 non può essere sotto zero.');
        expect(rifiutoDellaDivisione(3000, 4000, 10000, 5000, per, euro)).toBe('Quanto viene dall\'acconto per il 2027 non può superare il rimborso, € 30,00.');
        expect(rifiutoDellaDivisione(12000, 1000, 10000, 5000, per, euro))
            .toBe('Dall\'acconto utile puoi rimborsare al massimo € 100,00: scrivi almeno € 20,00 da quello per il 2027.');
    });

    test('la frase della divisione: le due cifre, o una sola quando l\'altra è zero', () => {
        expect(fraseDellaDivisione(12000, 2000, per, euro)).toBe('€ 100,00 dall\'acconto utile e € 20,00 da quello per il 2027');
        expect(fraseDellaDivisione(6000, 0, per, euro)).toBe('€ 60,00 dall\'acconto utile, niente da quello per il 2027');
        expect(fraseDellaDivisione(5000, 5000, per, euro)).toBe('€ 50,00 dall\'acconto per il 2027, niente da quello utile');
    });
});

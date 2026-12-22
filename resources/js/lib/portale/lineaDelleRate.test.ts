// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Lo spazio della linea del tempo delle rate (Coda 1212): `lib/portale/lineaDelleRate.ts`. Il caso è Tobia Cecchino, 13 scadenze da € 46,07: accanto
 * all'assemblea la scheda ha 387 px su un tablet da 820, 550 su uno schermo da 1024 e 694 su uno da 1280.
 */

import { describe, expect, test } from 'vitest';
import { classiDellaLinea, larghezzaDellaLinea } from './lineaDelleRate';

const tante = (n: number, importo: string) => Array.from({ length: n }, () => importo);
const daQuanto = (importi: string[]) => Number(classiDellaLinea(importi).orizzontale.match(/\[(\d+)px\]/)?.[1] ?? Infinity);

describe('la linea sta in orizzontale solo se ci stanno le date e gli importi', () => {
    test('13 rate da € 46,07: in verticale sul tablet e a 1024 px, in orizzontale a 1280', () => {
        const soglia = daQuanto(tante(13, '€\u00a046,07'));

        expect(larghezzaDellaLinea(tante(13, '€\u00a046,07'))).toBe(608);
        expect(soglia).toBeGreaterThan(550);
        expect(soglia).toBeLessThanOrEqual(694);
    });

    test('quattro rate stanno in orizzontale anche sul tablet; dodici da € 1.234,56 no, nemmeno a 1280 px accanto all\'assemblea', () => {
        expect(daQuanto(tante(4, '€\u00a0245,00'))).toBeLessThanOrEqual(387);
        expect(daQuanto(tante(12, '€\u00a01.234,56'))).toBeGreaterThan(694);
    });

    test('decide la colonna più larga; con importi corti decide la data', () => {
        expect(larghezzaDellaLinea(['€\u00a01,30', '€\u00a01.234,56'])).toBe(larghezzaDellaLinea(tante(2, '€\u00a01.234,56')));
        expect(larghezzaDellaLinea(tante(2, '€\u00a01,30'))).toBe(82);
    });

    test('le due linee si danno il cambio alla stessa larghezza; con troppe rate resta la verticale', () => {
        for (let n = 1; n <= 30; n++) {
            const { orizzontale, verticale } = classiDellaLinea(tante(n, '€\u00a046,07'));
            expect(verticale.replace('sm:columns-2 sm:gap-x-6', '').trim(), `${n} rate`).toBe(orizzontale.replace(':grid', ':hidden'));
            const minimo = orizzontale.match(/\[(\d+)px\]/)?.[1];
            if (minimo) expect(Number(minimo), `${n} rate`).toBeGreaterThanOrEqual(larghezzaDellaLinea(tante(n, '€\u00a046,07')));
        }
        expect(classiDellaLinea(tante(30, '€\u00a046,07'))).toEqual({ orizzontale: '', verticale: 'sm:columns-2 sm:gap-x-6' });
    });

    test('in verticale, da sette date in su, due colonne fuori dal telefono: niente vuoto sotto l\'assemblea', () => {
        expect(classiDellaLinea(tante(6, '€\u00a046,07')).verticale).not.toContain('columns');
        expect(classiDellaLinea(tante(7, '€\u00a046,07')).verticale).toContain('sm:columns-2');
    });
});

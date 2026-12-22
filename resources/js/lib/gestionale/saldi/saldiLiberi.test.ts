// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { describe, expect, test } from 'vitest';
import { fraseDeiSaldiLiberi } from './saldiLiberi';

const euro = (c: number) => `€ ${(c / 100).toFixed(2).replace('.', ',')}`;

describe('la frase dei saldi fuori da un piano (Coda 1045)', () => {
    test('debiti e crediti: i debiti da incassare, i crediti li scala la prima rata', () => {
        const f = fraseDeiSaldiLiberi({ numero_debiti: 8, totale_debiti: 194000, numero_crediti: 2, totale_crediti: 31000 }, euro);
        expect(f.principale).toBe('8 saldi non sono ancora in un piano rate: € 1940,00 da incassare.');
        expect(f.crediti).toBe('Altri 2 sono a credito, € 310,00: li scala il piano della gestione che applica i saldi, quando lo crei o al prossimo «Ricalcola», nelle rate che sceglie per i crediti.');
        expect(f.conPulsante).toBe(true);
        expect(f.rimando).toBe('Un saldo si incassa solo dentro una rata.');
    });

    test('un debito e un credito, al singolare', () => {
        const f = fraseDeiSaldiLiberi({ numero_debiti: 1, totale_debiti: 5000, numero_crediti: 1, totale_crediti: 1000 }, euro);
        expect(f.principale).toBe('1 saldo non è ancora in un piano rate: € 50,00 da incassare.');
        expect(f.crediti).toBe('Un altro è a credito, € 10,00: lo scala il piano della gestione che applica i saldi, quando lo crei o al prossimo «Ricalcola», nelle rate che sceglie per i crediti.');
    });

    test('solo debiti: nessuna frase sui crediti', () => {
        const f = fraseDeiSaldiLiberi({ numero_debiti: 3, totale_debiti: 126000, numero_crediti: 0, totale_crediti: 0 }, euro);
        expect(f.principale).toBe('3 saldi non sono ancora in un piano rate: € 1260,00 da incassare.');
        expect(f.crediti).toBeNull();
        expect(f.conPulsante).toBe(true);
    });

    test('solo crediti: niente «da incassare», niente pulsante, mai un meno', () => {
        const f = fraseDeiSaldiLiberi({ numero_debiti: 0, totale_debiti: 0, numero_crediti: 2, totale_crediti: 31000 }, euro);
        expect(f.principale).toBe('2 saldi a credito non sono ancora in un piano rate: € 310,00.');
        expect(f.crediti).toBe('Li scala il piano della gestione che applica i saldi, quando lo crei o al prossimo «Ricalcola», nelle rate che sceglie per i crediti.');
        expect(f.rimando).toBeNull();
        expect(f.conPulsante).toBe(false);
        expect(`${f.principale} ${f.crediti}`).not.toContain('-');
        expect(`${f.principale} ${f.crediti}`).not.toContain('da incassare');
        const uno = fraseDeiSaldiLiberi({ numero_debiti: 0, totale_debiti: 0, numero_crediti: 1, totale_crediti: 5000 }, euro);
        expect(uno.principale).toBe('1 saldo a credito non è ancora in un piano rate: € 50,00.');
        expect(uno.crediti).toBe('Lo scala il piano della gestione che applica i saldi, quando lo crei o al prossimo «Ricalcola», nelle rate che sceglie per i crediti.');
    });

    test('Coda 1177 — il credito non lo scala sempre la prima rata: la frase non nomina una rata, ma il piano che lo prende e la sua scelta', () => {
        // Il nuovo piano rate ha il menu «Crediti pregressi» (la rata 0, la prima, una a scelta, tutte, «A esaurimento»); quello di «Rendi incassabili
        // questi saldi» il «Metodo di distribuzione». La frase dice il vero per tutti e due.
        for (const segno of [{ numero_debiti: 1, totale_debiti: 5000, numero_crediti: 1, totale_crediti: 1000 }, { numero_debiti: 0, totale_debiti: 0, numero_crediti: 2, totale_crediti: 31000 }]) {
            const f = fraseDeiSaldiLiberi(segno, euro);
            expect(f.crediti).not.toContain('prima rata');
            expect(f.crediti).toContain('quando lo crei o al prossimo «Ricalcola», nelle rate che sceglie per i crediti');
        }
    });
});

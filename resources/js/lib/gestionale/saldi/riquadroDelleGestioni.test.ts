// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 1104, decisione 1409: il riquadro che somma le gestioni nella pagina dei saldi iniziali. Le cifre della bozza: Contabilità generale con 3 debiti,
 * € 2.246,00, e un credito di € 80,00; Tetto 2025 con 2 debiti, € 1.250,00; Riscaldamento 2025/26 con 2 saldi col lucchetto, € 310,00.
 */

import { describe, expect, test } from 'vitest';
import { riquadroDelleGestioni } from './riquadroDelleGestioni';

const euro = (c: number) => `€ ${(c / 100).toLocaleString('it-IT', { minimumFractionDigits: 2, maximumFractionDigits: 2, useGrouping: 'always' } as Intl.NumberFormatOptions)}`;
const libero = (gestione_id: number, numero_debiti: number, totale_debiti: number, numero_crediti = 0, totale_crediti = 0) =>
    ({ gestione_id, numero_debiti, totale_debiti, numero_crediti, totale_crediti });

describe('il riquadro che somma le gestioni (Coda 1104)', () => {
    test('il caso della bozza: tre gestioni, le frasi parola per parola', () => {
        const r = riquadroDelleGestioni([libero(1, 3, 224600, 1, 8000), libero(2, 2, 125000)], [{ gestione_id: 3, numero: 2, totale: 31000 }], euro);
        expect(r.gestioni).toBe(3);
        expect(r.conCassetto).toBe(true);
        expect(r.titolo).toBe('Saldi iniziali · 3 gestioni');
        expect(r.principale).toBe('In 2 gestioni ci sono 5 saldi non ancora in un piano rate: € 3.496,00 da incassare.');
        expect(r.crediti).toBe('Un altro è a credito, € 80,00.');
        expect(r.lucchetto).toBe('In 1 gestione ci sono 2 saldi col lucchetto, € 310,00, che nessun piano rate tiene.');
        expect(r.pulsante).toBe('Vedi le 3 gestioni');
        expect(r.gruppoIncassabili).toBe('Da rendere incassabili · € 3.496,00');
    });

    test('con una gestione sola niente cassetto: la pagina resta com\'è', () => {
        expect(riquadroDelleGestioni([libero(1, 3, 224600)], [], euro).conCassetto).toBe(false);
        expect(riquadroDelleGestioni([], [{ gestione_id: 3, numero: 2, totale: 31000 }], euro).conCassetto).toBe(false);
    });

    test('una gestione con saldi liberi e col lucchetto conta una volta', () => {
        const r = riquadroDelleGestioni([libero(1, 3, 224600)], [{ gestione_id: 1, numero: 1, totale: 5000 }], euro);
        expect(r.gestioni).toBe(1);
        expect(r.conCassetto).toBe(false);
    });

    test('due gestioni: una da incassare, una col lucchetto', () => {
        const r = riquadroDelleGestioni([libero(1, 1, 5000)], [{ gestione_id: 2, numero: 1, totale: 5000 }], euro);
        expect(r.conCassetto).toBe(true);
        expect(r.principale).toBe('In 1 gestione c\'è 1 saldo non ancora in un piano rate: € 50,00 da incassare.');
        expect(r.crediti).toBeNull();
        expect(r.lucchetto).toBe('In 1 gestione c\'è 1 saldo col lucchetto, € 50,00, che nessun piano rate tiene.');
        expect(r.pulsante).toBe('Vedi le 2 gestioni');
    });

    test('più crediti accanto ai debiti, al plurale', () => {
        const r = riquadroDelleGestioni([libero(1, 2, 10000, 1, 1000), libero(2, 1, 5000, 2, 3000)], [], euro);
        expect(r.principale).toBe('In 2 gestioni ci sono 3 saldi non ancora in un piano rate: € 150,00 da incassare.');
        expect(r.crediti).toBe('Altri 3 sono a credito, € 40,00.');
    });

    test('solo crediti: niente «da incassare», li scala la prima rata, e il gruppo del cassetto senza cifra', () => {
        const r = riquadroDelleGestioni([libero(1, 0, 0, 1, 1200), libero(2, 0, 0, 2, 3000)], [], euro);
        expect(r.principale).toBe('In 2 gestioni ci sono 3 saldi a credito non ancora in un piano rate: € 42,00.');
        expect(r.crediti).toBe('In ogni gestione li scala il piano che applica i saldi, quando lo crei o al prossimo «Ricalcola», nelle rate che sceglie per i crediti.');
        expect(r.gruppoIncassabili).toBe('Da rendere incassabili');
    });

    test('solo lucchetti in due gestioni: nessuna riga da incassare; il credito di una non si scala dal debito dell\'altra', () => {
        const r = riquadroDelleGestioni([], [{ gestione_id: 1, numero: 1, totale: -2000 }, { gestione_id: 2, numero: 1, totale: 500 }], euro);
        expect(r.conCassetto).toBe(true);
        expect(r.principale).toBeNull();
        expect(r.lucchetto).toBe('In 2 gestioni ci sono 2 saldi col lucchetto, € 5,00, e € 20,00 a credito, che nessun piano rate tiene.');
    });

    test('lucchetti che si annullerebbero: le due cifre restano, niente «€ 0,00»; tutti a credito senza il meno', () => {
        expect(riquadroDelleGestioni([], [{ gestione_id: 1, numero: 1, totale: 1000 }, { gestione_id: 2, numero: 1, totale: -1000 }], euro).lucchetto)
            .toBe('In 2 gestioni ci sono 2 saldi col lucchetto, € 10,00, e € 10,00 a credito, che nessun piano rate tiene.');
        expect(riquadroDelleGestioni([], [{ gestione_id: 1, numero: 2, totale: -1000 }, { gestione_id: 2, numero: 1, totale: -500 }], euro).lucchetto)
            .toBe('In 2 gestioni ci sono 3 saldi col lucchetto, € 15,00 a credito, che nessun piano rate tiene.');
    });

    test('un saldo a credito solo, al singolare', () => {
        const r = riquadroDelleGestioni([libero(1, 0, 0, 1, 1200)], [{ gestione_id: 2, numero: 1, totale: 500 }], euro);
        expect(r.principale).toBe('In 1 gestione c\'è 1 saldo a credito non ancora in un piano rate: € 12,00.');
        expect(r.crediti).toBe('Lo scala il piano della gestione che applica i saldi, quando lo crei o al prossimo «Ricalcola», nelle rate che sceglie per i crediti.');
    });
});

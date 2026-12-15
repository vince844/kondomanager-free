// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { describe, expect, test } from 'vitest';
import {
    daA, fraseDegliInteressi, fraseDelleGestioni, fraseDelleRicevute, fraseDellOrdine, nomiDelleRate, quantePersone, rigaDelControllo, SCELTE_ORDINE_DATE,
    spiegazioneRimetti, titoloDellOrdine, type PropostaOrdine, type RataDellaProposta,
} from './ordineDelleDate';

/**
 * Le parole dei versamenti nell'ordine delle date (1.13.0-beta.4, Coda 1092, bozza del 13/12/2026): il caso di Rossi, rata 10 (30/11/2026) e rata 11
 * (31/01/2027); il versamento del 25/01/2027 è registrato sulla rata 10, e arriva quello del 20/12/2026.
 */

const euro = (c: number) => `€ ${(c / 100).toFixed(2).replace('.', ',')}`;
const rata = (numero: number, importo = 30000, gestione = 'Ordinaria 2026'): RataDellaProposta => ({
    rata_id: numero, numero, descrizione: `Rata n.${numero}`, scadenza: numero === 10 ? '2026-11-30' : '2027-01-31', gestione_id: 1, gestione, importo,
});
const rossi: PropostaOrdine = {
    persona: { id: 1, nome: 'Rossi Mario' },
    nuovo: { data: '2026-12-20', importo: 30000, rate: [rata(10)] },
    spostati: [{
        scrittura_id: 12, protocollo: 'INC-2027-0012', data: '2027-01-25', importo: 30000, prima: [rata(10)], dopo: [rata(11)],
        parte_in_piu_prima: 0, parte_in_piu_dopo: 0, gestioni_prima: ['Ordinaria 2026'], gestioni_dopo: ['Ordinaria 2026'], cambia_gestione: false,
    }],
    restano: [],
    rate: [
        { rata_id: 10, numero: 10, descrizione: 'Rata n.10', scadenza: '2026-11-30', pagata_prima: '2027-01-25', pagata_dopo: '2026-12-20', ritardo_prima: 56, ritardo_dopo: 20 },
        { rata_id: 11, numero: 11, descrizione: 'Rata n.11', scadenza: '2027-01-31', pagata_prima: null, pagata_dopo: '2027-01-25', ritardo_prima: null, ritardo_dopo: 0 },
    ],
    gestioni: [],
    impronta: 'a'.repeat(64),
    interessi: { al: '2027-01-31', registrati: 207, con_l_ordine: 74 },
};

describe('il riquadro del modulo', () => {
    test('il titolo e la riga della bozza', () => {
        expect(titoloDellOrdine(rossi, '2026-12-20')).toBe('Rossi Mario ha un versamento registrato con una data dopo il 20/12/2026');
        expect(fraseDellOrdine(rossi)).toBe('Nell\'ordine delle date questo versamento paga la rata 10, e quello del 25/01 passa alla rata 11.');
        expect(spiegazioneRimetti(rossi)).toBe('Annulla il versamento del 25/01 e lo registra di nuovo sulla rata 11: stessa data, stessa cifra, ricevuta nuova.');
    });

    test('le tre scelte, nell\'ordine, e niente è già scelto', () => {
        expect(SCELTE_ORDINE_DATE.map((s) => s.titolo)).toEqual(['Rimetti in ordine', 'Indicata da chi ha versato', 'Scelta da te']);
    });

    test('con più versamenti dopo', () => {
        const due = { ...rossi, spostati: [rossi.spostati[0], { ...rossi.spostati[0], scrittura_id: 13, data: '2027-02-10' }] };
        expect(titoloDellOrdine(due, '2026-12-20')).toBe('Rossi Mario ha 2 versamenti registrati con una data dopo il 20/12/2026');
        expect(fraseDellOrdine(due)).toBe('Nell\'ordine delle date questo versamento paga la rata 10, e 2 versamenti dopo cambiano rata.');
        expect(spiegazioneRimetti(due)).toContain('Annulla i 2 versamenti dopo');
    });
});

describe('la finestra', () => {
    test('da dove a dove, con la parte in più che diventa credito', () => {
        expect(daA(rossi.spostati[0], euro)).toEqual({ da: 'Rata 10', a: 'Rata 11' });
        expect(daA({ ...rossi.spostati[0], dopo: [rata(11, 20000)], parte_in_piu_dopo: 10000 }, euro)).toEqual({ da: 'Rata 10', a: 'Rata 11 + € 100,00 a credito' });
        expect(nomiDelleRate([rata(1), rata(2), rata(3)])).toBe('Rata 1, Rata 2 e Rata 3');
    });

    test('la ricevuta nuova dice quale sostituisce', () => {
        expect(fraseDelleRicevute(rossi)).toBe('La ricevuta nuova dice «Sostituisce la ricevuta INC-2027-0012 del 25/01/2027: è cambiata solo la rata pagata».');
    });

    test('gli interessi: i giorni di ritardo e le due cifre (la bozza: 20 giorni, non 56)', () => {
        expect(fraseDegliInteressi(rossi, euro)).toBe('Interessi di mora: la rata 10 risulta pagata con 20 giorni di ritardo, non 56. Gli interessi già addebitati a '
            + 'Rossi Mario al 31/01/2027, € 2,07, con l\'ordine giusto sarebbero € 0,74: per cambiarli, annulla l\'addebito e rifai la proposta in «Interessi di mora».');
        expect(fraseDegliInteressi({ ...rossi, interessi: null }, euro)).toBe('Interessi di mora: la rata 10 risulta pagata con 20 giorni di ritardo, non 56.');
        expect(fraseDegliInteressi({ ...rossi, interessi: null, rate: [] }, euro)).toBeNull();
    });

    test('il cambio di gestione', () => {
        expect(fraseDelleGestioni(rossi)).toBeNull();
        const cambia = { ...rossi, gestioni: ['Ordinaria 2027', 'Riscaldamento 2026/2027'], spostati: [{ ...rossi.spostati[0], data: '2027-03-15', cambia_gestione: true,
            gestioni_prima: ['Ordinaria 2027'], gestioni_dopo: ['Riscaldamento 2026/2027'] }] };
        expect(fraseDelleGestioni(cambia)).toBe('Il versamento del 15/03 passa da Ordinaria 2027 a Riscaldamento 2026/2027: cambiano gli incassi di tutte e due le gestioni.');
    });
});

describe('il controllo in «Incassi rate»', () => {
    test('la riga di una persona e il badge', () => {
        const controllo = { ...rossi, nuovo: null };
        expect(rigaDelControllo(controllo, euro)).toBe('25/01/2027 · € 300,00 · Rata 10 → Rata 11');
        expect(rigaDelControllo({ ...controllo, restano: [{ scrittura_id: 9, protocollo: 'INC-1', data: '2027-02-10', importo: 40000, perche: '«Indicata da chi ha versato»', rate: [] }] }, euro))
            .toBe('25/01/2027 · € 300,00 · Rata 10 → Rata 11 · uno resta dove è');
        expect(quantePersone(1)).toBe('1 persona');
        expect(quantePersone(2)).toBe('2 persone');
    });
});

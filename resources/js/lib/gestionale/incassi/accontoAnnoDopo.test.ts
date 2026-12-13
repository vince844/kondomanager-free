// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «In anticipo, per le rate del 2027» (tappa 7, decisione 1352 (2)). Il caso: il 12/12/2026 Mario Rossi versa € 120,00 e ha ancora 9 rate del 2026 da pagare,
 * € 1.238,99 (123.899 centesimi).
 */
import { describe, expect, it, test } from 'vitest';
import { anniDelleFrasi, anticipoPossibile, datiDellaData, fraseDelleRateDaPagare, fraseDelloScalo, fraseDoveVa, ordinarieDellAnticipo, rateDaPagare, type DatiDellAnticipo } from './accontoAnnoDopo';

const ROSSI = 7;
const euro = (c: number) => '€ ' + (c / 100).toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d),)/g, '.');
const dati = (resto: Partial<DatiDellAnticipo> = {}): DatiDellAnticipo => ({
    esercizio: 'Esercizio 2026', dopo: null, anno: '2026', anno_dopo: '2027', persone_con_ordinaria: [ROSSI],
    rate_da_pagare: { [ROSSI]: { 4: { rate: 9, centesimi: 123899 } } }, ...resto,
});
const ORDINARIA = { id: 4, nome: 'Gestione ordinaria 2026', tipo: 'ordinaria' };
const STRAORDINARIA = { id: 5, nome: 'Tetto', tipo: 'straordinaria' };

describe('gli anni delle frasi', () => {
    test('senza l\'esercizio dopo: l\'anno dopo quello in corso', () => {
        expect(anniDelleFrasi(dati())).toEqual({ anno: '2026', annoDopo: '2027' });
    });
    test('con l\'esercizio dopo già aperto: il suo nome, senza la parola «Esercizio»', () => {
        expect(anniDelleFrasi(dati({ dopo: 'Esercizio 2027' }))).toEqual({ anno: '2026', annoDopo: '2027' });
        expect(anniDelleFrasi(dati({ dopo: '2026/2027' })).annoDopo).toBe('2026/2027');
    });
});

describe('quando l\'interruttore c\'è', () => {
    test('per una persona con un\'ordinaria', () => {
        expect(anticipoPossibile(dati(), ROSSI, [ORDINARIA])).toBe(true);
    });
    test('non c\'è senza persona, senza ordinaria o per chi non ha un\'ordinaria', () => {
        expect(anticipoPossibile(dati(), null, [ORDINARIA])).toBe(false);
        expect(anticipoPossibile(dati(), ROSSI, [])).toBe(false);
        expect(anticipoPossibile(dati({ persone_con_ordinaria: [] }), ROSSI, [ORDINARIA])).toBe(false);
        expect(anticipoPossibile(null, ROSSI, [ORDINARIA])).toBe(false);
    });
    test('fra le gestioni dell\'esercizio, solo le ordinarie', () => {
        expect(ordinarieDellAnticipo([ORDINARIA, STRAORDINARIA])).toEqual([ORDINARIA]);
    });
});

describe('le rate dell\'esercizio ancora da pagare', () => {
    test('la lettura della persona nella gestione, o niente', () => {
        expect(rateDaPagare(dati(), ROSSI, 4)).toEqual({ rate: 9, centesimi: 123899 });
        expect(rateDaPagare(dati(), ROSSI, 5)).toBeNull();
        expect(rateDaPagare(dati({ rate_da_pagare: { [ROSSI]: { 4: { rate: 0, centesimi: 0 } } } }), ROSSI, 4)).toBeNull();
    });

    test('la frase del riquadro ambra, con il numero e la cifra, e a chi tocca decidere', () => {
        const f = fraseDelleRateDaPagare('Mario Rossi', '2026', { rate: 9, centesimi: 123899 }, euro);
        expect(f.primo).toBe('Mario Rossi ha ancora 9 rate del 2026 da pagare, € 1.238,99.');
        expect(f.secondo).toContain('art. 1193 c.c.');
        expect(f.secondo).toContain('spegni «In anticipo»');
    });

    test('con una rata sola, il singolare', () => {
        expect(fraseDelleRateDaPagare('Mario Rossi', '2026', { rate: 1, centesimi: 5000 }, euro).primo).toBe('Mario Rossi ha ancora 1 rata del 2026 da pagare, € 50,00.');
    });
});

describe('le frasi di «Dove va il versamento»', () => {
    test('la riga con la cifra, o l\'invito a scriverla', () => {
        expect(fraseDoveVa('Mario Rossi', '2027', 12000, euro)).toBe('€ 120,00 di Mario Rossi per le rate del 2027');
        expect(fraseDoveVa('Mario Rossi', '2027', 0, euro)).toContain('scrivi quanto ha versato');
    });
    test('lo scalo: l\'emissione della prima rata dell\'anno dopo, e le rate del 2026 non si toccano', () => {
        const f = fraseDelloScalo('2027', '2026');
        expect(f).toContain('prima rata del 2027');
        expect(f).toContain('non tocca le rate del 2026, il conguaglio e il riporto');
    });
});


describe('datiDellaData — l\'anno segue la data del versamento (scettico della tappa 7)', () => {
    const dati: DatiDellAnticipo = {
        esercizio: 'Esercizio 2027', dopo: null, anno: '2027', anno_dopo: '2028', persone_con_ordinaria: [1], rate_da_pagare: {},
        per_esercizio: [
            { esercizio: 'Esercizio 2026', dopo: 'Esercizio 2027', anno: '2026', anno_dopo: '2027', persone_con_ordinaria: [1], rate_da_pagare: { 1: { 5: { rate: 1, centesimi: 30000 } } }, data_inizio: '2026-01-01', data_fine: '2026-12-31' },
            { esercizio: 'Esercizio 2027', dopo: null, anno: '2027', anno_dopo: '2028', persone_con_ordinaria: [1], rate_da_pagare: {}, data_inizio: '2027-01-01', data_fine: '2027-12-31' },
        ],
    };

    it('il 10/01/2027 un versamento del 28/12/2026 è «per il 2027», con le rate del 2026', () => {
        const d = datiDellaData(dati, '2026-12-28');

        expect(anniDelleFrasi(d)).toEqual({ anno: '2026', annoDopo: 'Esercizio 2027'.replace('Esercizio ', '') });
        expect(d.rate_da_pagare[1][5]).toEqual({ rate: 1, centesimi: 30000 });
    });

    it('una data del 2027 è «per il 2028»', () => {
        expect(anniDelleFrasi(datiDellaData(dati, '2027-01-10'))).toEqual({ anno: '2027', annoDopo: '2028' });
    });

    it('senza data, o fuori da ogni esercizio, restano i dati dell\'esercizio in corso', () => {
        expect(datiDellaData(dati, '')).toBe(dati);
        expect(datiDellaData(dati, '2030-05-05')).toBe(dati);
    });
});

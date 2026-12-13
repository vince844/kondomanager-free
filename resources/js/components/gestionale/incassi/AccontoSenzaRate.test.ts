// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il riquadro dell'acconto in «Nuovo incasso» (decisione 1311, bozza 6 A): il titolo con il nome, il badge giallo «Acconto», la frase con il debito dei
 * saldi, e la scelta della gestione solo quando le possibili sono più d'una.
 */
import { afterEach, describe, expect, test } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import AccontoSenzaRate from './AccontoSenzaRate.vue';

const ORDINARIA = { id: 1, nome: 'Gestione ordinaria 2027', tipo: 'ordinaria' };
const TETTO = { id: 2, nome: 'Tetto', tipo: 'straordinaria' };
const euro = (c: number) => `€ ${(c / 100).toFixed(2).replace('.', ',')}`;

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; });

const monta = (props: Record<string, unknown>) => (w = mount(AccontoSenzaRate, { props: { nome: 'Bianchi Luca', gestione: ORDINARIA, scelte: [ORDINARIA], debito: null, euro, ...props } }));

describe('il riquadro dell\'acconto', () => {
    test('dice che la persona non ha rate, con il badge giallo rounded-md', () => {
        monta({});
        expect(w!.text()).toContain('Bianchi Luca non ha rate da pagare');
        const badge = w!.get('[data-testid="badge-acconto"]');
        expect(badge.text()).toBe('Acconto');
        expect(badge.classes()).toContain('rounded-md');
        expect(badge.classes().join(' ')).toContain('amber');
        expect(badge.classes()).not.toContain('rounded-full');
    });

    test('con il debito dei saldi lo scrive, con la gestione dell\'acconto', () => {
        monta({ debito: { importo: 20000, esercizio: 'Esercizio 2027', da: '2026' } });
        expect(w!.get('[data-testid="frase-acconto"]').text()).toContain('Nei saldi del 2027 deve € 200,00, portati dal 2026, che nessun piano chiede ancora.');
        expect(w!.get('[data-testid="frase-acconto"]').text()).toContain('«Gestione ordinaria 2027»');
    });

    test('con una gestione sola la scelta non c\'è; con due sì', () => {
        monta({});
        expect(w!.find('[data-testid="scelta-gestione-acconto"]').exists()).toBe(false);
        w!.unmount();
        monta({ scelte: [ORDINARIA, TETTO] });
        expect(w!.find('[data-testid="scelta-gestione-acconto"]').exists()).toBe(true);
    });
});

describe('senza quote nella gestione (Coda 1078, bozza 7)', () => {
    test('il titolo dice che non ha quote, accanto ad «Acconto» c\'è il segno grigio «Senza quote» e la frase dice che il versamento resta lì', () => {
        monta({ nome: 'Paola Galli', gestione: { id: 3, nome: 'Cortile', tipo: 'straordinaria' }, scelte: [{ id: 3, nome: 'Cortile', tipo: 'straordinaria' }], senzaQuote: true });
        expect(w!.get('[data-testid="titolo-acconto"]').text()).toBe('Paola Galli non ha quote nella gestione Cortile');
        const senza = w!.get('[data-testid="badge-senza-quote"]');
        expect(senza.text()).toBe('Senza quote');
        expect(senza.classes()).toContain('rounded-md');
        expect(senza.classes().join(' ')).toContain('slate');
        expect(senza.classes().join(' ')).toContain('dark:');
        // Il segno grigio viene prima del giallo, come nella bozza.
        const segni = w!.findAll('span[data-testid^="badge-"]').map((b) => b.text());
        expect(segni).toEqual(['Senza quote', 'Acconto']);
        expect(w!.get('[data-testid="frase-acconto"]').text()).toBe('Il versamento resta un acconto nella gestione Cortile, e nessuna rata lo scalerà. Se era per un\'altra gestione, sceglila qui sopra; se no, dopo potrai spostarlo o rimborsarlo.');
    });

    test('con le quote il riquadro non cambia: nessun segno, il titolo di sempre', () => {
        monta({ senzaQuote: false });
        expect(w!.get('[data-testid="titolo-acconto"]').text()).toBe('Bianchi Luca non ha rate da pagare');
        expect(w!.find('[data-testid="badge-senza-quote"]').exists()).toBe(false);
    });
});

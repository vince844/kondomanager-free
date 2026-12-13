// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/** Il badge della spesa ordinaria oltre il preventivo: l'etichetta corta in vista (decisione 1335, la cifra sta nella frase della pagina), e come si approva nel suggerimento (richiesta dell'11/12/2026: il testo era troppo lungo). */
import { afterEach, describe, expect, test } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import BadgeOltreIlPreventivo from './BadgeOltreIlPreventivo.vue';

(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

let w: VueWrapper | null = null;
const monta = (props: Record<string, unknown> = {}) => (w = mount(BadgeOltreIlPreventivo, { props, attachTo: document.body }));
const pulito = (t: string | null | undefined) => (t ?? '').replace(/[\s ]+/g, ' ').trim();
const suggerimento = () => document.querySelector('[data-testid="suggerimento-oltre-il-preventivo"]');

afterEach(() => { w?.unmount(); w = null; });

describe('il badge «oltre il preventivo»', () => {
    test('in vista c\'è l\'etichetta corta, senza la cifra; il resto è nel suggerimento, che si apre e si chiude al tocco', async () => {
        const badge = monta({ importo: 18680 });

        expect(pulito(badge.text())).toBe('Oltre il preventivo');
        expect(suggerimento()).toBeNull();

        await badge.find('button').trigger('click');
        await flushPromises();
        expect(pulito(suggerimento()?.textContent)).toContain('Spesa ordinaria: si approva con il rendiconto, senza la ratifica dell\'assemblea.');

        await badge.find('button').trigger('click');
        await flushPromises();
        expect(suggerimento()).toBeNull();
    });

    test('con una spesa urgente nella stessa fattura dice quale parte si ratifica', () => {
        const badge = monta({ importo: 14640, conSpesaUrgente: true });

        expect(pulito(badge.find('button').attributes('aria-label')))
            .toBe('€ 146,40 oltre il preventivo. È la parte ordinaria della fattura: si approva con il rendiconto. Da ratificare in assemblea è solo la spesa urgente.');
    });

    test('il segno dato dalla pagina sta sul pulsante', () => {
        w = mount(BadgeOltreIlPreventivo, { props: { importo: 100 }, attrs: { 'data-testid': 'stato-approvazione' }, attachTo: document.body });

        expect(w.find('button').attributes('data-testid')).toBe('stato-approvazione');
    });

    test('con il rendiconto approvato: «Approvata con il rendiconto» in verde, rounded-md, e il giorno nel suggerimento', () => {
        const badge = monta({ importo: 18680, approvata: true, approvataIl: '10/02/2027' });
        const pulsante = badge.find('button');

        expect(pulito(badge.text())).toBe('Approvata con il rendiconto');
        expect(pulsante.classes()).toEqual(expect.arrayContaining(['rounded-md', 'bg-emerald-50', 'text-emerald-700', 'dark:bg-emerald-950/40', 'dark:text-emerald-300']));
        expect(pulsante.classes()).not.toContain('bg-sky-50');
        expect(pulito(pulsante.attributes('aria-label'))).toBe('€ 186,80 oltre il preventivo. La spesa ordinaria oltre il preventivo è approvata con il rendiconto il 10/02/2027.');
    });

    test('approvata senza il giorno: nessun «il …»', () => {
        expect(pulito(monta({ importo: 100, approvata: true, conSpesaUrgente: true }).find('button').attributes('aria-label')))
            .toBe('€ 1,00 oltre il preventivo. La parte ordinaria della fattura è approvata con il rendiconto.');
    });

    test('senza la cifra resta «Oltre il preventivo»', () => {
        expect(pulito(monta().text())).toBe('Oltre il preventivo');
    });
});

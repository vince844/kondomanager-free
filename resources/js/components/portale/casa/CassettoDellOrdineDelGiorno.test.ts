// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * Il cassetto di «+ altri N punti» nella Casa (decisione 1543): tutto l'ordine del giorno, con «riservato» come nella pagina dell'assemblea;
 * in testa il titolo, il tipo e il giorno, e la crocetta; in fondo «Chiudi» e «Apri l'assemblea», piccoli come gli altri pulsanti del portale.
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number) => `${chiave}#${numero}`,
    getActiveLanguage: () => 'it',
    isLoaded: () => true,
}));
vi.mock('@inertiajs/vue3', () => ({
    Link: { name: 'Link', props: ['href'], template: '<a :href="href" data-link><slot /></a>' },
}));
(globalThis as Record<string, unknown>).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Cassetto = (await import('./CassettoDellOrdineDelGiorno.vue')).default;
const { CLASSE_PULSANTE_NERO } = await import('@/lib/portale/elenco');

const PUNTI = [
    { numero: 1, titolo: 'Il rendiconto', riservato: true },
    { numero: 2, titolo: 'Il preventivo', riservato: false },
    { numero: 3, titolo: 'Lavori nelle parti comuni' },
    { numero: 4, titolo: 'Una questione legale del condominio', riservato: true },
    { numero: 5, titolo: 'Varie ed eventuali', riservato: false },
];

let w: VueWrapper | null = null;
const aspetta = async () => {
    await flushPromises();
    await new Promise((r) => setTimeout(r, 30));
    await flushPromises();
};
const cassetto = () => document.body.querySelector('[data-cassetto="ordine-del-giorno"]') as HTMLElement | null;
const apri = async (altre: Record<string, unknown> = {}) => {
    w = mount(Cassetto, {
        props: { open: true, tipo: 'Assemblea ordinaria', quando: 'giovedì 14/01', punti: PUNTI, href: '/user/assemblee/18', ...altre } as never,
        attachTo: document.body,
    });
    await aspetta();
};

afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
});

describe('CassettoDellOrdineDelGiorno', () => {
    test('chiuso non c\'è', async () => {
        await apri({ open: false });

        expect(cassetto()).toBeNull();
    });

    test('in testa il titolo, il tipo con il giorno e la crocetta senza scritta', async () => {
        await apri();

        expect(cassetto()!.querySelector('[data-campo="titolo"]')!.textContent).toContain('portale.casa.assemblea.cassetto_odg.titolo');
        expect(cassetto()!.querySelector('[data-campo="quando"]')!.textContent).toContain('"tipo":"Assemblea ordinaria"');
        expect(cassetto()!.querySelector('[data-campo="quando"]')!.textContent).toContain('"quando":"giovedì 14/01"');
        const crocetta = cassetto()!.querySelector('[data-azione="chiudi"]') as HTMLElement;
        expect(crocetta.querySelector('.sr-only')!.textContent).toContain('portale.casa.assemblea.cassetto_odg.chiudi');
        expect([...crocetta.childNodes].filter((n) => n.nodeType === 3 && n.textContent!.trim() !== '')).toHaveLength(0);
    });

    test('senza il giorno resta il tipo', async () => {
        await apri({ quando: null });

        expect(cassetto()!.querySelector('[data-campo="quando"]')!.textContent!.trim()).toBe('Assemblea ordinaria');
    });

    test('tutti i punti, in ordine, e «riservato» solo sui punti riservati', async () => {
        await apri();
        const punti = [...cassetto()!.querySelectorAll('[data-punto]')];

        expect(punti.map((p) => p.getAttribute('data-punto'))).toEqual(['1', '2', '3', '4', '5']);
        expect(punti.map((p) => p.querySelector('[data-campo="titolo"]')!.textContent)).toEqual(PUNTI.map((p) => p.titolo));
        expect(punti.filter((p) => p.querySelector('[data-campo="riservato"]')).map((p) => p.getAttribute('data-punto'))).toEqual(['1', '4']);
        // Una colonna sola: il cassetto è stretto.
        expect(cassetto()!.querySelector('[data-ordine-del-giorno]')!.className).not.toContain('columns-2');
    });

    test('in fondo «Chiudi» e «Apri l\'assemblea», piccoli come gli altri pulsanti', async () => {
        await apri();
        const apriAssemblea = cassetto()!.querySelector('[data-azione="apri-assemblea"]') as HTMLAnchorElement;

        expect(apriAssemblea.getAttribute('href')).toBe('/user/assemblee/18');
        expect(apriAssemblea.className).toBe(CLASSE_PULSANTE_NERO);
        expect(cassetto()!.querySelector('[data-azione="chiudi-in-fondo"]')!.textContent).toContain('portale.casa.assemblea.cassetto_odg.chiudi');
    });

    test('senza la pagina dell\'assemblea c\'è solo «Chiudi»', async () => {
        await apri({ href: null });

        expect(cassetto()!.querySelector('[data-azione="apri-assemblea"]')).toBeNull();
        expect(cassetto()!.querySelector('[data-azione="chiudi-in-fondo"]')).not.toBeNull();
    });

    test('«Chiudi» chiede di chiudere', async () => {
        await apri();
        (cassetto()!.querySelector('[data-azione="chiudi-in-fondo"]') as HTMLElement).click();
        await aspetta();

        expect(w!.emitted('update:open')?.at(-1)).toEqual([false]);
    });
});

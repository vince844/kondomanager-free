// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({
        generateRoute: (nome: string) => `admin.${nome}`,
    }),
}));

const route = (nome: string, parametri?: Record<string, unknown>) =>
    `/${nome}/${parametri?.condominio ?? ''}`;
(globalThis as Record<string, unknown>).route = route;
(globalThis as Record<string, unknown>).ResizeObserver = class {
    observe() {}
    unobserve() {}
    disconnect() {}
};

const CassettoCondominiPersona = (await import('./CassettoCondominiPersona.vue')).default;

let wrapper: VueWrapper | null = null;

afterEach(() => {
    wrapper?.unmount();
    wrapper = null;
    document.body.innerHTML = '';
});

describe('CassettoCondominiPersona — cassetto «Condomini della persona»', () => {
    test('elenca i condomini della persona con nome, indirizzo completo e collegamento al gestionale', async () => {
        wrapper = mount(CassettoCondominiPersona, {
            attachTo: document.body,
            props: {
                open: true,
                anagrafica: {
                    id: '7',
                    nome: 'Mario Rossi',
                    codice_fiscale: 'RSSMRA80A01H501U',
                    condomini: [
                        { id: 1, nome: 'Condominio Aurora', indirizzo: 'Via Torino 44', cap: '20123', comune: 'Milano', provincia: 'MI' },
                        { id: 2, nome: 'Via Roma 12', indirizzo: 'Via Roma 12', cap: '20121', comune: 'Milano', provincia: 'MI' },
                    ],
                } as never,
            },
        });
        await flushPromises();

        const cassetto = document.body.querySelector('[data-cassetto-condomini-persona]')!;
        expect(cassetto.textContent).toContain('Condomini della persona');
        expect(cassetto.textContent).toContain('Mario Rossi');
        expect(cassetto.textContent).toContain('RSSMRA80A01H501U');
        expect(cassetto.textContent).toContain('2 condomini');
        expect(cassetto.textContent).toContain('Via Torino 44 · 20123 Milano (MI)');

        const links = Array.from(cassetto.querySelectorAll<HTMLAnchorElement>('[data-cassetto-condominio-link]'));
        expect(links).toHaveLength(2);
        expect(links[0].getAttribute('href')).toBe('/admin.gestionale.index/1');
        expect(links[1].getAttribute('href')).toBe('/admin.gestionale.index/2');
        expect(cassetto.querySelector('[data-campo="cerca-condomini-persona"]')).toBeNull();
    });

    test('con 6 o più condomini mostra il campo di ricerca e filtra per nome o indirizzo', async () => {
        const seiCondomini = [
            { id: 1, nome: 'Condominio Aurora', indirizzo: 'Via Torino 44', comune: 'Milano' },
            { id: 2, nome: 'Via Roma 12', indirizzo: 'Via Roma 12', comune: 'Milano' },
            { id: 3, nome: 'Residenza I Platani', indirizzo: 'Via dei Platani 12', comune: 'Monza' },
            { id: 4, nome: 'Palazzo Dante', indirizzo: 'Via Dante 8', comune: 'Bergamo' },
            { id: 5, nome: 'Parco Elsa', indirizzo: 'Corso Francia 142', comune: 'Torino' },
            { id: 6, nome: 'Condominio Le Vele', indirizzo: 'Via Savona 83', comune: 'Milano' },
        ];
        wrapper = mount(CassettoCondominiPersona, {
            attachTo: document.body,
            props: {
                open: true,
                anagrafica: { id: '14', nome: 'Paolo Lombardi', condomini: seiCondomini } as never,
            },
        });
        await flushPromises();

        const input = document.body.querySelector<HTMLInputElement>('[data-campo="cerca-condomini-persona"]')!;
        expect(input).not.toBeNull();

        input.value = 'Bergamo';
        input.dispatchEvent(new Event('input'));
        await flushPromises();

        const links = document.body.querySelectorAll('[data-cassetto-condominio-link]');
        expect(links).toHaveLength(1);
        expect(links[0].textContent).toContain('Palazzo Dante');
    });
});

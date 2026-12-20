// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

import { router } from '@inertiajs/vue3';
import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, test, vi } from 'vitest';
import { paginaDelCaso } from '@/lib/portale/casiDiProva';
import type { PaginaPosizione } from '@/types/portale';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) =>
        valori ? `${chiave} ${JSON.stringify(valori)}` : chiave,
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) =>
        `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { name: 'Head', props: ['title'], template: '<div data-head :data-titolo="title" />' },
    Link: { name: 'Link', props: ['href'], template: '<a data-link :href="href"><slot /></a>' },
    usePage: () => ({ props: { auth: { user: { id: 1, name: 'Anna Bianchi', email: 'anna@example.it', roles: ['utente'], permissions: [] } } }, url: '/user/posizione' }),
}));

vi.mock('@/layouts/PortaleLayout.vue', () => ({
    default: { name: 'PortaleLayout', props: ['conteggi', 'nomePalazzo'], template: '<div data-layout><slot /></div>' },
}));
vi.mock('@/components/portale/GuidaDellaPosizione.vue', () => ({
    default: { name: 'GuidaDellaPosizione', props: ['open', 'piuPalazzi'], emits: ['update:open'], template: '<div />' },
}));
vi.mock('@/components/eventi/EventDetailsDialog.vue', () => ({
    default: { name: 'EventDetailsDialog', props: ['isOpen', 'evento'], emits: ['close'], template: '<div />' },
}));
vi.mock('vue-chartjs', async () => {
    const { defineComponent, h } = await import('vue');
    const finto = (nome: string) => defineComponent({ name: nome, props: ['data', 'options'], setup: () => () => h('canvas') });

    return { Bar: finto('Bar'), Line: finto('Line') };
});
const rotta = vi.fn((nome?: string, parametri?: Record<string, unknown>) => {
    if (nome === undefined) {
        return { has: () => true, current: () => false };
    }
    if (!parametri || Object.keys(parametri).length === 0) {
        return `/${nome}`;
    }
    const qs = new URLSearchParams(Object.entries(parametri).map(([k, v]) => [k, String(v)])).toString();

    return `/${nome}?${qs}`;
});

(globalThis as Record<string, unknown>).route = rotta;
(globalThis as Record<string, unknown>).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Posizione = (await import('./Posizione.vue')).default;
const monta = (props: PaginaPosizione) => mount(Posizione, { props: props as never, global: { mocks: { route: rotta } } });

beforeEach(() => {
    rotta.mockClear();
    vi.spyOn(router, 'get').mockImplementation(() => undefined as never);
    vi.mocked(router.get).mockClear();
    vi.spyOn(router, 'prefetch').mockImplementation(() => undefined as never);
    vi.mocked(router.prefetch).mockClear();
});

const menu = (w: ReturnType<typeof monta>) => w.find('[data-riga="intestazione"]').findComponent({ name: 'MenuDelPalazzo' });

describe('Posizione — da un palazzo all\'altro col menu, come nella Casa (decisione 1533)', () => {
    test('con più palazzi il menu del palazzo sta nella riga in alto, e le schede dei palazzi non ci sono più', () => {
        const pagina = paginaDelCaso('due_palazzi');
        const w = monta(pagina);

        expect(menu(w).exists()).toBe(true);
        expect(menu(w).props('palazzi')).toEqual(pagina.palazzi);
        expect(menu(w).props('scelto')).toBe(1);
        expect(w.find('[data-riga="piu-palazzi"]').exists()).toBe(false);
        expect(w.find('[data-schede-palazzi]').exists()).toBe(false);
        expect(w.find('[data-azione="apri-palazzo"]').exists()).toBe(false);
    });

    test('scegliere un altro palazzo visita «La mia posizione» di quel palazzo, senza tornare in cima', () => {
        const w = monta(paginaDelCaso('tutti', 2));

        menu(w).vm.$emit('scelto', 4);

        expect(router.get).toHaveBeenCalledTimes(1);
        expect(vi.mocked(router.get).mock.calls[0][0]).toBe('/user.posizione');
        expect(vi.mocked(router.get).mock.calls[0][1]).toEqual({ condominio: 4 });
        expect(vi.mocked(router.get).mock.calls[0][2]).toMatchObject({ preserveScroll: true });
    });

    test('col mouse su un altro palazzo la sua posizione si precarica, con gli stessi parametri della visita', () => {
        const w = monta(paginaDelCaso('due_palazzi'));

        menu(w).vm.$emit('prepara', 2);

        expect(router.prefetch).toHaveBeenCalledWith(
            '/user.posizione',
            { method: 'get', data: { condominio: 2 }, preserveScroll: true },
            { cacheFor: '30s' },
        );
    });

    test('non c\'è il pulsante «I tuoi palazzi» verso ?vista=tutti: con più palazzi c\'è sempre il menu, anche su un palazzo senza cifre', () => {
        for (const [caso, scelto] of [['due_palazzi', 1], ['due_palazzi', 2], ['tutti', 3]] as const) {
            const w = monta(paginaDelCaso(caso, scelto));

            expect(w.find('[data-azione="panoramica"]').exists(), `${caso} ${scelto}`).toBe(false);
            expect(w.findAll('a').some((a) => (a.attributes('href') ?? '').includes('vista=tutti')), `${caso} ${scelto}`).toBe(false);
            expect(menu(w).props('scelto'), `${caso} ${scelto}`).toBe(scelto);
        }
        expect(router.get).not.toHaveBeenCalled();
    });

    test('con un solo palazzo o senza palazzi niente menu', () => {
        expect(menu(monta(paginaDelCaso('con_assemblea'))).exists()).toBe(false);

        const nessuno = monta({ palazzi: [], scelto: null, posizione: null, conteggi: { assemblee: 0, documenti: 0 } });
        expect(menu(nessuno).exists()).toBe(false);
        expect(nessuno.find('[data-riga="nessun-palazzo"]').exists()).toBe(true);
    });
});

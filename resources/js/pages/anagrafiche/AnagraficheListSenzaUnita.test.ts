// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La card «Senza unità» nella rubrica (decisioni 923 e 924, prende il posto della fascia ambra della decisione 830):
 * mostra lo stesso numero che il server manda (`senza_unita.totale`), senza la nota sotto al numero (spostata nella guida,
 * così le card hanno la stessa altezza di quelle dei condomìni), e al clic filtra l'elenco con una visita parziale
 * (`senza_unita=1`, conservando gli altri filtri, l'ordine e le righe per pagina, e tornando a pagina 1).
 * Con il filtro attivo, un secondo clic o «Tutte» toglie `senza_unita`. Con `senza_unita` nullo, la card segna 0.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

const stato = vi.hoisted(() => ({
    filters: {} as Record<string, unknown>,
    sort: null as string | null,
    direction: null as 'asc' | 'desc' | null,
    get: vi.fn(),
}));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    router: { get: stato.get },
    usePage: () => ({
        props: {
            flash: {},
            filters: stato.filters,
            meta: { per_page: 20 },
            sort: stato.sort,
            direction: stato.direction,
            auth: { user: { roles: ['amministratore'], permissions: [] } },
        },
    }),
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (k: string) => k }));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({
        generatePath: (p: string) => `/${p}`,
        generateRoute: (n: string) => n,
        hasPermission: () => true,
        hasRole: () => true,
    }),
}));

(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const AnagraficheList = (await import('./AnagraficheList.vue')).default;

const passa = { template: '<div><slot /></div>' };
function monta(senzaUnita: unknown) {
    return mount(AnagraficheList, {
        props: {
            anagrafiche: [],
            meta: { current_page: 1, per_page: 20, last_page: 1, total: 0 },
            senza_unita: senzaUnita,
        } as never,
        global: {
            mocks: { route: (n: string) => `/${n}` },
            stubs: {
                AppLayout: passa,
                Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
                Alert: true,
                BarraPaginazioneElenco: true,
                ConfirmDialog: true,
                GuidaAnagraficheStudio: true,
                MenuFiltroSelect: true,
                Popover: passa,
                PopoverTrigger: passa,
                PopoverContent: true,
            },
        },
    });
}

const AVVISO = {
    totale: 3,
    condomini: [
        { id: 1, nome: 'Via Roma 1', persone: 2 },
        { id: 2, nome: 'Via Dei Platani 12', persone: 1 },
    ],
};

beforeEach(() => {
    stato.get.mockReset();
    stato.filters = {};
    stato.sort = null;
    stato.direction = null;
});

describe('la card «Senza unità» (prende il posto della fascia ambra)', () => {
    test('mostra il numero senza_unita.totale senza nota nella card e al clic filtra con visita parziale senza_unita=1', async () => {
        stato.filters = { nome: 'ro' };
        const w = monta(AVVISO);

        expect(w.find('[data-testid="avviso-senza-unita"]').exists()).toBe(false);
        const card = w.get('[data-card-filtro="senza_unita"]');

        expect(card.text()).toContain('Senza unità');
        expect(card.text()).toContain('3');
        expect(card.find('[data-nota-senza-unita]').exists()).toBe(false);
        expect(card.text()).not.toContain('Ricevono ancora ciò che va a tutti');

        await card.trigger('click');

        const [url, parametri, opzioni] = stato.get.mock.calls[0];
        expect(url).toBe('/anagrafiche.index');
        expect(parametri).toMatchObject({ nome: 'ro', senza_unita: 1, per_page: 20, page: 1 });
        expect(opzioni.only).toEqual(expect.arrayContaining(['anagrafiche', 'meta', 'filters', 'senza_unita']));
    });

    test('una persona sola: segna 1 senza nota extra', () => {
        const w = monta({ totale: 1, condomini: [{ id: 1, nome: 'Via Roma 1', persone: 1 }] });
        const card = w.get('[data-card-filtro="senza_unita"]');

        expect(card.text()).toContain('1');
        expect(card.find('[data-nota-senza-unita]').exists()).toBe(false);
    });

    test('con molti condomìni mostra il totale senza_unita.totale senza allungare la pagina', () => {
        const molti = ['Aurora', 'Borea', 'Cedri', 'Dante', 'Elsa'].map((nome, i) => ({ id: i + 1, nome, persone: 1 }));
        const w = monta({ totale: 5, condomini: molti });
        const card = w.get('[data-card-filtro="senza_unita"]');

        expect(card.text()).toContain('5');
        expect(card.find('[data-nota-senza-unita]').exists()).toBe(false);
    });

    test('con il filtro attivo la card è selezionata e cliccandola di nuovo (o toccando «Tutte») toglie senza_unita', async () => {
        stato.filters = { senza_unita: '1', nome: 'ro' };
        const w = monta(AVVISO);
        const card = w.get('[data-card-filtro="senza_unita"]');

        expect(card.attributes('aria-pressed')).toBe('true');

        await card.trigger('click');
        const [, parametriToggle] = stato.get.mock.calls[0];
        expect(parametriToggle).toMatchObject({ nome: 'ro', per_page: 20, page: 1 });
        expect(parametriToggle).not.toHaveProperty('senza_unita');

        // Il secondo caso su una pagina nuova: dopo il primo clic la pagina mostra già «Tutte» (la card si accende al clic, 12/12/2026).
        await monta(AVVISO).get('[data-card-filtro="tutte"]').trigger('click');
        const [, parametriTutte] = stato.get.mock.calls.at(-1)!;
        expect(parametriTutte).toMatchObject({ nome: 'ro', per_page: 20, page: 1 });
        expect(parametriTutte).not.toHaveProperty('senza_unita');
    });

    test('senza nessuno da contare (senza_unita nullo) la fascia non c\'è e la card segna 0 senza nota extra', () => {
        const w = monta(null);

        expect(w.find('[data-testid="avviso-senza-unita"]').exists()).toBe(false);
        const card = w.get('[data-card-filtro="senza_unita"]');

        expect(card.text()).toContain('0');
        expect(card.find('[data-nota-senza-unita]').exists()).toBe(false);
    });
});

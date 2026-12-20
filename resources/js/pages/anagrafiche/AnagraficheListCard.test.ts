// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { reactive, ref } from 'vue';

const routerGet = vi.fn();
const routerDelete = vi.fn();
const loadCondominiSpy = vi.fn();

const pageState = reactive<{
    props: {
        flash?: { message?: { message: string; type: string } };
        filters?: {
            nome?: string | null;
            condominio_id?: Array<string | number> | null;
            senza_unita?: string | number | boolean | null;
            filtro?: string | null;
        };
        meta?: { current_page: number; per_page: number; last_page: number; total: number };
        sort?: string | null;
        direction?: 'asc' | 'desc' | null;
        paginazione?: { consentite?: number[] };
    };
}>({
    props: {
        flash: {},
        filters: {},
        meta: { current_page: 2, per_page: 25, last_page: 4, total: 18 },
        sort: 'indirizzo',
        direction: 'desc',
        paginazione: { consentite: [10, 25, 50] },
    },
});

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: {
        props: ['href'],
        template: '<a :href="href"><slot /></a>',
    },
    usePage: () => pageState,
    router: {
        get: (...args: unknown[]) => routerGet(...args),
        delete: (...args: unknown[]) => routerDelete(...args),
    },
}));

vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({
        hasPermission: () => true,
        generateRoute: (nome: string) => `admin.${nome}`,
    }),
}));

vi.mock('@/composables/useCondomini', () => ({
    useCondomini: () => ({
        condomini: ref([
            { value: '1', label: 'Condominio Aurora' },
            { value: '2', label: 'Via Roma 12' },
        ]),
        isLoading: ref(false),
        loadCondomini: loadCondominiSpy,
    }),
}));

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => chiave,
}));

const routeMock = (nome: string, params?: Record<string, unknown>) => {
    if (params && Object.keys(params).length > 0) {
        return `/${nome}?${new URLSearchParams(Object.entries(params).map(([k, v]) => [k, String(v)])).toString()}`;
    }
    return `/${nome}`;
};
(globalThis as Record<string, unknown>).route = routeMock;
(globalThis as Record<string, unknown>).ResizeObserver = class {
    observe() {}
    unobserve() {}
    disconnect() {}
};

const AnagraficheList = (await import('./AnagraficheList.vue')).default;

const CONTEGGI = {
    tutte: 18,
    senza_unita: 3,
    non_convocabili: 4,
    senza_portale: 7,
};

const SENZA_UNITA = {
    totale: 3,
    condomini: [{ id: 1, nome: 'Condominio Aurora', persone: 3 }],
};

const ANAGRAFICHE = [
    {
        id: '7',
        nome: 'Mario Rossi',
        indirizzo: 'Via Roma 12',
        codice_fiscale: 'RSSMRA80A01H501U',
        email: 'mario@example.com',
        email_secondaria: null,
        pec: null,
        telefono: null,
        cellulare: null,
        condomini: [{ id: 1, nome: 'Condominio Aurora', indirizzo: 'Via Dante 1' }],
    },
];

let wrapper: VueWrapper | null = null;

function monta(overrideProps: Record<string, unknown> = {}) {
    const filters = (overrideProps.filters as typeof pageState.props.filters) ?? {};
    const meta = (overrideProps.meta as typeof pageState.props.meta) ?? {
        current_page: 2,
        per_page: 25,
        last_page: 4,
        total: 18,
    };
    const sort = (overrideProps.sort as string | null) ?? 'indirizzo';
    const direction = (overrideProps.direction as 'asc' | 'desc' | null) ?? 'desc';

    pageState.props.filters = filters;
    pageState.props.meta = meta;
    pageState.props.sort = sort;
    pageState.props.direction = direction;

    wrapper = mount(AnagraficheList as never, {
        attachTo: document.body,
        props: {
            anagrafiche: ANAGRAFICHE,
            meta,
            filters,
            sort,
            direction,
            senza_unita: SENZA_UNITA,
            conteggi_card: CONTEGGI,
            ...overrideProps,
        } as never,
        global: {
            mocks: { route: routeMock },
            stubs: {
                AppLayout: { template: '<div><slot /></div>' },
            },
        },
    });
    return wrapper;
}

beforeEach(() => {
    routerGet.mockReset().mockImplementation((_url: unknown, _params: unknown, opts?: { onFinish?: () => void }) => {
        opts?.onFinish?.();
    });
    routerDelete.mockReset();
    loadCondominiSpy.mockReset();
    pageState.props.flash = {};
});

afterEach(() => {
    wrapper?.unmount();
    wrapper = null;
    document.body.innerHTML = '';
});

describe('AnagraficheList — le 4 card dei numeri (decisione 923)', () => {
    test('mostra le 4 card confermate, numeri dal server, niente fascia ambra né badge nuovi sulle righe', () => {
        const w = monta();

        expect(w.find('[data-testid="avviso-senza-unita"]').exists()).toBe(false);

        const gruppo = w.get('[data-card-riepilogo="anagrafiche"]');
        const cards = gruppo.findAll('[data-card-filtro]');
        expect(cards.map((c) => c.attributes('data-card-filtro'))).toEqual([
            'tutte',
            'senza_unita',
            'non_convocabili',
            'senza_portale',
        ]);

        expect(gruppo.get('[data-card-filtro="tutte"]').text()).toContain('Tutte');
        expect(gruppo.get('[data-card-filtro="tutte"]').text()).toContain('18');
        expect(gruppo.get('[data-card-filtro="tutte"]').attributes('aria-pressed')).toBe('true');

        expect(gruppo.get('[data-card-filtro="senza_unita"]').text()).toContain('Senza unità');
        expect(gruppo.get('[data-card-filtro="senza_unita"]').text()).toContain('3');
        expect(gruppo.get('[data-card-filtro="senza_unita"]').text()).not.toContain('Ricevono ancora ciò che va a tutti');
        expect(gruppo.find('[data-nota-senza-unita]').exists()).toBe(false);

        expect(gruppo.get('[data-card-filtro="non_convocabili"]').text()).toContain('Non convocabili');
        expect(gruppo.get('[data-card-filtro="non_convocabili"]').text()).toContain('4');

        expect(gruppo.get('[data-card-filtro="senza_portale"]').text()).toContain('Senza accesso al portale');
        expect(gruppo.get('[data-card-filtro="senza_portale"]').text()).toContain('7');

        expect(gruppo.html()).toContain('tabular-nums');
        expect(gruppo.html()).not.toContain('font-mono');

        // Righe invariate: nessun badge nuovo della bozza
        const riga = w.get('[data-anagrafica-card="7"]');
        expect(riga.text()).not.toContain('Raccomandata');
        expect(riga.text()).not.toContain('Senza portale');
    });

    test('toccare ciascuna card filtra conservando ricerca, condomìni, ordine e righe per pagina e tornando a pagina 1', async () => {
        const w = monta({ filters: { nome: 'Rossi', condominio_id: ['1'] } });

        await w.get('[data-card-filtro="senza_unita"]').trigger('click');
        expect(routerGet).toHaveBeenLastCalledWith(
            '/admin.anagrafiche.index',
            {
                nome: 'Rossi',
                condominio_id: ['1'],
                senza_unita: 1,
                sort: 'indirizzo',
                direction: 'desc',
                per_page: 25,
                page: 1,
            },
            expect.objectContaining({
                only: expect.arrayContaining(['anagrafiche', 'meta', 'filters', 'senza_unita']),
            }),
        );

        await w.get('[data-card-filtro="non_convocabili"]').trigger('click');
        const [, paramsNonConv] = routerGet.mock.calls.at(-1)!;
        expect(paramsNonConv).toEqual({
            nome: 'Rossi',
            condominio_id: ['1'],
            filtro: 'non_convocabili',
            sort: 'indirizzo',
            direction: 'desc',
            per_page: 25,
            page: 1,
        });
        expect(paramsNonConv).not.toHaveProperty('senza_unita');

        await w.get('[data-card-filtro="senza_portale"]').trigger('click');
        const [, paramsPortale] = routerGet.mock.calls.at(-1)!;
        expect(paramsPortale).toEqual({
            nome: 'Rossi',
            condominio_id: ['1'],
            filtro: 'senza_portale',
            sort: 'indirizzo',
            direction: 'desc',
            per_page: 25,
            page: 1,
        });
        expect(paramsPortale).not.toHaveProperty('senza_unita');
    });

    test('passare da «Senza unità» a «Non convocabili» toglie senza_unita, e «Tutte» toglie il filtro della card', async () => {
        const w = monta({ filters: { senza_unita: '1', nome: 'Rossi', condominio_id: ['1'] } });

        await w.get('[data-card-filtro="non_convocabili"]').trigger('click');
        const [, paramsCambio] = routerGet.mock.calls.at(-1)!;
        expect(paramsCambio).toEqual({
            nome: 'Rossi',
            condominio_id: ['1'],
            filtro: 'non_convocabili',
            sort: 'indirizzo',
            direction: 'desc',
            per_page: 25,
            page: 1,
        });
        expect(paramsCambio).not.toHaveProperty('senza_unita');

        w.unmount();
        const w2 = monta({ filters: { filtro: 'non_convocabili', nome: 'Rossi', condominio_id: ['1'] } });
        expect(w2.get('[data-card-filtro="non_convocabili"]').attributes('aria-pressed')).toBe('true');

        await w2.get('[data-card-filtro="tutte"]').trigger('click');
        const [, paramsTutte] = routerGet.mock.calls.at(-1)!;
        expect(paramsTutte).toEqual({
            nome: 'Rossi',
            condominio_id: ['1'],
            sort: 'indirizzo',
            direction: 'desc',
            per_page: 25,
            page: 1,
        });
        expect(paramsTutte).not.toHaveProperty('filtro');
        expect(paramsTutte).not.toHaveProperty('senza_unita');
    });

    test('paginazione conserva il filtro della card attiva e lo stato vuoto filtrato non ha pulsanti', async () => {
        const w = monta({ filters: { filtro: 'senza_portale', condominio_id: ['1'] } });

        await w.get('[data-paginazione="precedente"]').trigger('click');
        expect(routerGet).toHaveBeenLastCalledWith(
            '/admin.anagrafiche.index',
            expect.objectContaining({
                filtro: 'senza_portale',
                condominio_id: ['1'],
                sort: 'indirizzo',
                direction: 'desc',
                per_page: 25,
                page: 1,
            }),
            expect.any(Object),
        );

        w.unmount();
        const wVuoto = monta({
            anagrafiche: [],
            filters: { filtro: 'non_convocabili' },
            meta: { current_page: 1, per_page: 25, last_page: 1, total: 0 },
        });
        await flushPromises();
        const vuoto = wVuoto.get('[data-stato-vuoto]');
        expect(vuoto.text()).toContain('Nessuna persona trovata con questa ricerca');
        expect(vuoto.findAll('button, a')).toHaveLength(0);
    });

    test('la guida dell\'elenco spiega che le persone senza unità ricevono ancora ciò che va a tutti', async () => {
        const w = monta();
        await w.get('[data-azione="guida"]').trigger('click');
        await flushPromises();

        const guida = document.body.querySelector('[data-guida="elenco-anagrafiche-studio"]');
        expect(guida?.textContent).toContain('Senza unità');
        expect(guida?.textContent).toContain('ricevono ancora ciò che va a tutti');
    });
});

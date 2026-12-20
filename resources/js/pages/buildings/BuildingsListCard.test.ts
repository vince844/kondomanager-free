// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { reactive } from 'vue';
import { Permission } from '@/enums/Permission';

const routerGet = vi.fn();
const routerPost = vi.fn();
const routerDelete = vi.fn();

const pageState = reactive<{
    props: {
        flash?: { message?: { message: string; type: string } };
        filters?: { nome?: string | null; filtro?: string | null };
        meta?: { current_page: number; per_page: number; last_page: number; total: number };
        sort?: string | null;
        direction?: 'asc' | 'desc' | null;
        condominioDemo?: { id: number; nome: string } | null;
        paginazione?: { consentite?: number[] };
    };
}>({
    props: {
        flash: {},
        filters: {},
        meta: { current_page: 2, per_page: 20, last_page: 3, total: 5 },
        sort: 'indirizzo',
        direction: 'desc',
        condominioDemo: null,
        paginazione: { consentite: [10, 20, 50] },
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
        post: (...args: unknown[]) => routerPost(...args),
        delete: (...args: unknown[]) => routerDelete(...args),
    },
}));

vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({
        hasPermission: () => true,
        generateRoute: (nome: string) => `admin.${nome}`,
    }),
}));

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => chiave,
    transChoice: (_chiave: string, count: number) => `${count}`,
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

const BuildingsList = (await import('./BuildingsList.vue')).default;

const CONTEGGI = {
    tutti: 14,
    esercizio_da_chiudere: 3,
    senza_unita: 2,
    senza_codice_fiscale: 4,
};

const CONDOMINIO_ESEMPIO = [
    {
        id: 1,
        codice_identificativo: 'CON-001',
        nome: 'Condominio Le Vele',
        codice_fiscale: null,
        email: null,
        note: null,
        indirizzo: 'Via Roma 42',
        comune: 'Milano',
        provincia: 'MI',
        cap: '20121',
        anno_costruzione: null,
        anno_acquisizione: null,
        numero_piani: null,
        comune_catasto: null,
        codice_catasto: null,
        sezione_catasto: null,
        foglio_catasto: null,
        particella_catasto: null,
        esercizio_aperto: { id: 10, nome: 'Esercizio 2025', stato: 'aperto' },
        anagrafiche: [],
    },
];

let wrapper: VueWrapper | null = null;

function monta(overrideProps: Record<string, unknown> = {}) {
    const filters = (overrideProps.filters as { nome?: string | null; filtro?: string | null }) ?? {};
    const meta = (overrideProps.meta as typeof pageState.props.meta) ?? {
        current_page: 2,
        per_page: 20,
        last_page: 3,
        total: 14,
    };
    const sort = (overrideProps.sort as string | null) ?? 'indirizzo';
    const direction = (overrideProps.direction as 'asc' | 'desc' | null) ?? 'desc';

    pageState.props.filters = filters;
    pageState.props.meta = meta;
    pageState.props.sort = sort;
    pageState.props.direction = direction;

    wrapper = mount(BuildingsList as never, {
        attachTo: document.body,
        props: {
            buildings: CONDOMINIO_ESEMPIO,
            meta,
            filters,
            sort,
            direction,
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
    routerPost.mockReset();
    routerDelete.mockReset();
    pageState.props.flash = {};
});

afterEach(() => {
    wrapper?.unmount();
    wrapper = null;
    document.body.innerHTML = '';
});

describe('BuildingsList — le 4 card dei numeri (decisione 923)', () => {
    test('mostra le 4 card con etichette confermate e numeri dal server, senza scrivere «scaduto» né badge nuovi sulle righe', () => {
        const w = monta();

        const gruppo = w.get('[data-card-riepilogo="condomini"]');
        const cards = gruppo.findAll('[data-card-filtro]');
        expect(cards.map((c) => c.attributes('data-card-filtro'))).toEqual([
            'tutti',
            'esercizio_da_chiudere',
            'senza_unita',
            'senza_codice_fiscale',
        ]);

        expect(gruppo.get('[data-card-filtro="tutti"]').text()).toContain('Tutti');
        expect(gruppo.get('[data-card-filtro="tutti"]').text()).toContain('14');
        expect(gruppo.get('[data-card-filtro="tutti"]').attributes('aria-pressed')).toBe('true');

        expect(gruppo.get('[data-card-filtro="esercizio_da_chiudere"]').text()).toContain('Esercizio da chiudere');
        expect(gruppo.get('[data-card-filtro="esercizio_da_chiudere"]').text()).toContain('3');

        expect(gruppo.get('[data-card-filtro="senza_unita"]').text()).toContain('Senza unità');
        expect(gruppo.get('[data-card-filtro="senza_unita"]').text()).toContain('2');

        expect(gruppo.get('[data-card-filtro="senza_codice_fiscale"]').text()).toContain('Senza codice fiscale');
        expect(gruppo.get('[data-card-filtro="senza_codice_fiscale"]').text()).toContain('4');

        // Mai «scaduto», niente font-mono, e righe invariate senza badge nuovi della bozza
        expect(w.text().toLowerCase()).not.toContain('scaduto');
        expect(gruppo.html()).not.toContain('font-mono');
        expect(gruppo.html()).toContain('tabular-nums');

        const riga = w.get('[data-condominio-card="1"]');
        expect(riga.text()).not.toContain('0 unità');
        expect(riga.text()).not.toContain('CF mancante');
    });

    test('toccare ciascuna card filtra l\'elenco conservando ricerca, ordine e righe per pagina e tornando a pagina 1', async () => {
        const w = monta({ filters: { nome: 'Vele' } });

        await w.get('[data-card-filtro="esercizio_da_chiudere"]').trigger('click');
        expect(routerGet).toHaveBeenLastCalledWith(
            '/condomini.index',
            {
                nome: 'Vele',
                filtro: 'esercizio_da_chiudere',
                sort: 'indirizzo',
                direction: 'desc',
                per_page: 20,
                page: 1,
            },
            expect.objectContaining({
                only: expect.arrayContaining(['buildings', 'meta', 'filters']),
                preserveState: true,
                preserveScroll: true,
            }),
        );

        await w.get('[data-card-filtro="senza_unita"]').trigger('click');
        expect(routerGet).toHaveBeenLastCalledWith(
            '/condomini.index',
            expect.objectContaining({
                nome: 'Vele',
                filtro: 'senza_unita',
                sort: 'indirizzo',
                direction: 'desc',
                per_page: 20,
                page: 1,
            }),
            expect.any(Object),
        );

        await w.get('[data-card-filtro="senza_codice_fiscale"]').trigger('click');
        expect(routerGet).toHaveBeenLastCalledWith(
            '/condomini.index',
            expect.objectContaining({
                nome: 'Vele',
                filtro: 'senza_codice_fiscale',
                sort: 'indirizzo',
                direction: 'desc',
                per_page: 20,
                page: 1,
            }),
            expect.any(Object),
        );
    });

    test('«Tutti» o un secondo clic sulla card attiva toglie il filtro conservando il resto e tornando a pagina 1', async () => {
        const w = monta({ filters: { nome: 'Vele', filtro: 'senza_unita' } });

        expect(w.get('[data-card-filtro="senza_unita"]').attributes('aria-pressed')).toBe('true');
        expect(w.get('[data-card-filtro="tutti"]').attributes('aria-pressed')).toBe('false');
        // I numeri restano quelli mandati dal server anche con una card attiva
        expect(w.get('[data-card-filtro="tutti"]').text()).toContain('14');
        expect(w.get('[data-card-filtro="esercizio_da_chiudere"]').text()).toContain('3');

        await w.get('[data-card-filtro="tutti"]').trigger('click');
        const [, paramsTutti] = routerGet.mock.calls.at(-1)!;
        expect(paramsTutti).toEqual({
            nome: 'Vele',
            sort: 'indirizzo',
            direction: 'desc',
            per_page: 20,
            page: 1,
        });
        expect(paramsTutti).not.toHaveProperty('filtro');

        // Il secondo caso su una pagina nuova: dopo il primo clic la pagina mostra già «Tutti» (la card si accende al clic, 12/12/2026), e qui il
        // server finto non manda filtri nuovi.
        await monta({ filters: { nome: 'Vele', filtro: 'senza_unita' } }).get('[data-card-filtro="senza_unita"]').trigger('click');
        const [, paramsToggle] = routerGet.mock.calls.at(-1)!;
        expect(paramsToggle).toEqual({
            nome: 'Vele',
            sort: 'indirizzo',
            direction: 'desc',
            per_page: 20,
            page: 1,
        });
        expect(paramsToggle).not.toHaveProperty('filtro');
    });

    test('paginazione e ordinamento conservano il filtro della card attiva', async () => {
        const w = monta({ filters: { filtro: 'esercizio_da_chiudere' } });

        await w.get('[data-paginazione="precedente"]').trigger('click');
        expect(routerGet).toHaveBeenLastCalledWith(
            '/condomini.index',
            expect.objectContaining({
                filtro: 'esercizio_da_chiudere',
                sort: 'indirizzo',
                direction: 'desc',
                per_page: 20,
                page: 1,
            }),
            expect.any(Object),
        );
    });

    test('stato vuoto filtrato da una card: messaggio dedicato e nessun pulsante', async () => {
        const w = monta({
            buildings: [],
            filters: { filtro: 'senza_unita' },
            meta: { current_page: 1, per_page: 20, last_page: 1, total: 0 },
        });
        await flushPromises();

        const vuoto = w.get('[data-stato-vuoto]');
        expect(vuoto.text()).toContain('Nessun condominio corrisponde a questo filtro');
        expect(vuoto.findAll('button, a')).toHaveLength(0);
    });
});

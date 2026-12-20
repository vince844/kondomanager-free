// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La riga in alto della dashboard dello studio: il menu dei condomini, «Da fare» e «Azioni».
 *
 * - **«Azioni»** (decisione 1469) sta dopo «Da fare» e riceve il condominio scelto nel menu in alto, per compilarlo nella pagina nuova.
 * - **Larga quanto la card sotto** (decisione 1470): da `xl` in su la riga occupa la metà destra della pagina, cioè la colonna della card di destra
 *   dei due riquadri promozionali (`lg:grid-cols-2`) e, quando non ci sono, le ultime due colonne delle card dei numeri (`lg:grid-cols-4`): con il
 *   `gap-4` delle griglie fa `calc(50% - 0.5rem)`. Il menu dei condomini si allarga e riempie lo spazio che resta; «Da fare» e «Azioni» non si
 *   stringono. Sotto `xl` la riga resta com'era: larga quanto serve da `md`, a tutta larghezza sotto, in colonna sul telefono. Fra 640 e 672 pixel
 *   le tre cose non ci stanno su una riga: «Azioni» va sotto, invece di spingere il menu dei condomini fuori dal bordo sinistro.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount, shallowMount } from '@vue/test-utils';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { cronologia } from '@/test/cronologiaFinta';

const pagina = vi.hoisted(() => ({ props: {} as Record<string, unknown> }));
const routerMock = vi.hoisted(() => ({ reload: vi.fn(), get: vi.fn(), visit: vi.fn(), post: vi.fn() }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<div />' },
    Link: { template: '<a><slot /></a>' },
    InfiniteScroll: { template: '<div><slot /></div>' },
    usePage: () => pagina,
    useRemember: (await import('@/test/cronologiaFinta')).useRememberFinto,
    router: routerMock,
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({
        generatePath: (p: string) => `/admin/${p}`,
        generateRoute: (n: string) => `admin.${n}`,
        hasRole: () => true,
        hasPermission: () => true,
    }),
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave }));
vi.mock('axios', () => ({ default: { get: vi.fn(async () => ({ data: [] })) } }));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const Dashboard = (await import('./Dashboard.vue')).default;
const BuildingsDropdown = (await import('@/components/BuildingsDropdown.vue')).default;
const AzioniDelloStudio = (await import('@/components/dashboard/AzioniDelloStudio.vue')).default;

function monta(condominioScelto: number | null = null) {
    pagina.props = {
        auth: { user: { id: 1, email: 'studio@example.com', roles: ['amministratore'], permissions: [] } },
        inbox_count: 868,
        is_demo: true,
        flash: {},
    };

    return shallowMount(Dashboard, {
        props: {
            stats: { total_condomini: 2, segnalazioni_aperte: 0, scadenze_imminenti: 0, storage: { used_bytes: 0, used_formatted: '0 B', total_files: 0 } },
            condomini: [{ id: 46, nome: 'Condominio Collaudo 46' }],
            condominio_scelto: condominioScelto,
            segnalazioni: [],
            comunicazioni: [],
            documenti: [],
            eventi: { total: 0, data: [] },
            pianificatore: null,
        },
        global: { renderStubDefaultSlot: true, mocks: { route: (n: string) => `/${n}` } },
    });
}

beforeEach(() => {
    cronologia.clear();
    window.localStorage.clear();
});

describe('La riga in alto della dashboard dello studio', () => {
    test('«Azioni» sta dopo «Da fare», nella stessa riga, e riceve il condominio scelto', () => {
        const w = monta(46);
        const riga = w.get('[data-riga-in-alto]');
        const azioni = riga.findComponent(AzioniDelloStudio);
        expect(azioni.exists()).toBe(true);
        expect(azioni.props('condominioId')).toBe(46);

        const daFare = riga.get('[data-azione="apri-action-inbox"]').element;
        expect(daFare.compareDocumentPosition(azioni.element) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
        expect(w.findAllComponents(AzioniDelloStudio)).toHaveLength(1);

        expect(monta(null).findComponent(AzioniDelloStudio).props('condominioId')).toBeNull();
    });

    test('da xl in su è larga la metà destra della pagina, meno metà dello spazio fra le colonne; sotto xl resta com\'era', () => {
        const classi = monta().get('[data-riga-in-alto]').classes();
        expect(classi).toEqual(
            expect.arrayContaining(['flex', 'w-full', 'flex-col', 'items-stretch', 'gap-2', 'sm:flex-row', 'sm:items-center', 'sm:justify-end', 'md:w-auto']),
        );
        // Dove le tre cose non ci stanno su una riga (fra 640 e 672 pixel), «Azioni» va sotto invece di spingere fuori il menu dei condomini.
        expect(classi).toContain('sm:flex-wrap');
        expect(classi).toContain('xl:w-[calc(50%-0.5rem)]');
        expect(classi.filter((c) => c.startsWith('xl:'))).toEqual(['xl:w-[calc(50%-0.5rem)]']);
        // È la colonna destra delle due griglie sotto: lo stesso spazio fra le colonne, `gap-4`.
        const sorgente = readFileSync(resolve(process.cwd(), 'resources/js/pages/dashboard/Dashboard.vue'), 'utf8');
        expect(sorgente).toContain('class="order-last grid grid-cols-1 gap-4 sm:order-none"');
        expect(sorgente).toContain("showNewsletterBanner && showPatreonBanner ? 'lg:grid-cols-2' : ''");
        expect(sorgente).toContain('class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4"');
    });

    test('il menu dei condomini riempie lo spazio che resta da xl; «Da fare» non si stringe', () => {
        const w = monta();
        const menu = w.findComponent(BuildingsDropdown);
        expect(menu.props('riempieDaXl')).toBe(true);
        expect(menu.classes()).toEqual(expect.arrayContaining(['w-full', 'sm:w-auto', 'xl:min-w-0', 'xl:flex-1']));
        // Il collegamento che contiene il pulsante «Da fare».
        const daFare = w.get('[data-azione="apri-action-inbox"]').element.parentElement!;
        expect(daFare.getAttribute('href')).toBe('/admin.inbox');
        expect(daFare.classList.contains('xl:shrink-0')).toBe(true);
    });
});

describe('Il menu dei condomini che riempie la riga', () => {
    const condomini = [{ id: 46, nome: 'Condominio Collaudo 46' }];

    test('con `riempie-da-xl` la scelta del condominio riempie il menu da xl, che la pagina allarga; sotto xl resta di 260 px', () => {
        const w = mount(BuildingsDropdown, { props: { modelValue: null, items: condomini, riempieDaXl: true } });
        const scelta = w.get('[role="combobox"]');
        expect(scelta.classes()).toEqual(expect.arrayContaining(['sm:w-[260px]', 'xl:w-auto', 'xl:min-w-0']));
        expect((scelta.element.parentElement as HTMLElement).classList.contains('xl:flex-1')).toBe(true);
    });

    test('senza, com\'era: nessuna classe da xl', () => {
        const w = mount(BuildingsDropdown, { props: { modelValue: null, items: condomini } });
        expect(w.html()).not.toMatch(/xl:/);
        expect(w.get('[role="combobox"]').classes()).toContain('sm:w-[260px]');
    });
});

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { enableAutoUnmount, shallowMount } from '@vue/test-utils';
import type { StatisticheStudio } from '@/lib/dashboard/statisticheStudio';
import { useMenuAmministratore } from '@/composables/useMenuAmministratore';
import { cronologia } from '@/test/cronologiaFinta';

const pagina = vi.hoisted(() => ({ props: {} as Record<string, unknown> }));
// Le prop differite che Inertia sta già portando: le legge `useProp(...).loading` (decisione 1058).
const inViaggio = vi.hoisted(() => new Set<string>());
const routerMock = vi.hoisted(() => ({
    reload: vi.fn(),
    get: vi.fn(),
    visit: vi.fn(),
    post: vi.fn(),
}));

vi.mock('@inertiajs/vue3', async (importOriginal) => {
    const { ref } = await import('vue');

    return {
        ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
        Head: { template: '<div />' },
        Link: { template: '<a><slot /></a>' },
        InfiniteScroll: { template: '<div><slot /></div>' },
        usePage: () => pagina,
        useRemember: (await import('@/test/cronologiaFinta')).useRememberFinto,
        useProp: (nome: string) => ({ loading: ref(inViaggio.has(nome)) }),
        router: routerMock,
    };
});
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({
        generatePath: (p: string) => `/admin/${p}`,
        generateRoute: (n: string) => `admin.${n}`,
        hasRole: () => true,
        hasPermission: () => true,
    }),
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave }));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const Dashboard = (await import('./Dashboard.vue')).default;

const statisticheDiProva: StatisticheStudio = {
    riepilogo: {
        emesso_cents: 100000,
        incassato_cents: 80000,
        tasso_riscossione: 80,
        insoluto_cents: 20000,
        posizioni_scadute: 1,
        scadute_oltre_6_mesi: 0,
        liquidita_cents: 150000,
        uscite_periodo_cents: 50000,
    },
    serie_mensile: [],
    condomini_salute: [
        {
            id: 46,
            nome: 'Condominio Collaudo 46',
            unita: 12,
            emesso_cents: 100000,
            incassato_cents: 80000,
            tasso_riscossione: 80,
            insoluto_cents: 20000,
            liquidita_cents: 150000,
            stato: 'attenzione',
            gestionale_url: '/admin/gestionale/46',
        },
    ],
    operativita: {
        f24_aperti_cents: 0,
        f24_aperti_count: 0,
        fatture_scadenza_30gg_cents: 0,
        fatture_scadenza_30gg_count: 0,
        segnalazioni_chiuse_30gg: 0,
        segnalazioni_totali_30gg: 0,
        assemblee_anno_tenute: 0,
        assemblee_anno_totali: 0,
        prossime_f24: [],
    },
};

function monta(condominioScelto: number | null = null, altreProps: Record<string, unknown> = {}) {
    pagina.props = {
        auth: { user: { id: 1, email: 'studio@example.com', roles: ['amministratore'], permissions: [] } },
        inbox_count: 126,
        is_demo: true,
        flash: {},
    };

    return shallowMount(Dashboard, {
        props: {
            stats: {
                total_condomini: 2,
                segnalazioni_aperte: 1,
                scadenze_imminenti: 2,
                storage: { used_bytes: 100, used_formatted: '100 B', total_files: 3 },
            },
            condomini: [{ id: 46, nome: 'Condominio Collaudo 46' }],
            condominio_scelto: condominioScelto,
            statistiche: statisticheDiProva,
            segnalazioni: [],
            comunicazioni: [],
            documenti: [],
            eventi: { total: 0, data: [] },
            ...altreProps,
        },
        global: { renderStubDefaultSlot: true, mocks: { route: (n: string) => `/${n}` } },
    });
}

// Una pagina rimasta montata da una prova di prima seguirebbe la vista predefinita cambiata e scriverebbe nella cronologia finta.
enableAutoUnmount(afterEach);

beforeEach(() => {
    window.localStorage.clear();
    cronologia.clear();
    inViaggio.clear();
    routerMock.reload.mockClear();
    routerMock.get.mockClear();
    routerMock.visit.mockClear();
    useMenuAmministratore().impostaVistaDashboard('panoramica');
});

describe('Dashboard dello studio — barra a 4 pagine, caricamento differito e pallino vista predefinita', () => {
    test('la barra di navigazione ha 4 pagine, il reset del filtro integrato e nessun accento indigo', () => {
        const w = monta(46);
        const barra = w.get('[data-nav-dashboard]');

        expect(barra.classes()).toContain('bg-card');
        expect(barra.classes()).not.toContain('bg-neutral-950');
        expect(barra.find('[data-tab-dashboard="panoramica"]').exists()).toBe(true);
        expect(barra.find('[data-tab-dashboard="finanze"]').exists()).toBe(true);
        expect(barra.find('[data-tab-dashboard="scadenze"]').exists()).toBe(true);
        expect(barra.find('[data-tab-dashboard="monitoraggio"]').exists()).toBe(true);

        const resetFiltro = barra.get('[data-azione="rimuovi-filtro-condominio"]');
        expect(resetFiltro.text()).toContain('Filtro attivo → Mostra tutti');
        expect(w.find('h1').text()).toBe('Condominio Collaudo 46');
        expect(w.html()).not.toContain('indigo-');
        expect(w.html()).toContain('bg-rose-50');
    });

    test('apre subito la vista salvata come predefinita, usa il pallino minimale senza tooltip e carica Scadenze/Monitoraggio su richiesta', async () => {
        useMenuAmministratore().impostaVistaDashboard('finanze');
        const w = monta();

        expect(w.get('[data-tab-dashboard="finanze"]').attributes('aria-selected')).toBe('true');
        expect(routerMock.reload).not.toHaveBeenCalled();

        const trigger = w.get('[data-azione="imposta-vista-predefinita"]');
        expect(trigger.attributes('data-predefinita')).toBe('si');
        expect(trigger.get('[data-pallino-predefinita]').classes()).toContain('bg-neutral-950');

        await w.get('[data-tab-dashboard="scadenze"]').trigger('click');
        expect(w.get('[data-tab-dashboard="scadenze"]').attributes('aria-selected')).toBe('true');
        expect(routerMock.reload).toHaveBeenCalledWith(
            expect.objectContaining({ only: ['scadenze'], preserveScroll: true, preserveState: true }),
        );

        const triggerScadenze = w.get('[data-voce-dashboard="scadenze"] [data-azione="imposta-vista-predefinita"]');
        expect(triggerScadenze.attributes('data-predefinita')).toBe('no');
        expect(triggerScadenze.get('[data-pallino-predefinita]').classes()).not.toContain('bg-neutral-950');

        await triggerScadenze.trigger('click');
        expect(window.localStorage.getItem('km_admin_dashboard_vista')).toBe('scadenze');
        expect(w.get('[data-voce-dashboard="scadenze"] [data-azione="imposta-vista-predefinita"]').attributes('data-predefinita')).toBe('si');

        await w.get('[data-tab-dashboard="monitoraggio"]').trigger('click');
        expect(routerMock.reload).toHaveBeenCalledWith(
            expect.objectContaining({ only: ['monitoraggio'], preserveScroll: true, preserveState: true }),
        );
    });

    test('non chiede di nuovo una scheda che Inertia sta già portando, né al primo giro né aprendola (decisione 1058)', async () => {
        inViaggio.add('scadenze');
        inViaggio.add('pianificatore_scheda');
        useMenuAmministratore().impostaVistaDashboard('scadenze');
        const w = monta();

        expect(w.get('[data-tab-dashboard="scadenze"]').attributes('aria-selected')).toBe('true');
        expect(routerMock.reload).not.toHaveBeenCalled();

        await w.get('[data-tab-dashboard="pianificatore"]').trigger('click');
        expect(routerMock.reload).not.toHaveBeenCalled();

        // Il Monitoraggio non è in viaggio e non è arrivato (una richiesta finita male): aprendolo lo si chiede.
        await w.get('[data-tab-dashboard="monitoraggio"]').trigger('click');
        expect(routerMock.reload).toHaveBeenCalledTimes(1);
        expect(routerMock.reload).toHaveBeenCalledWith(expect.objectContaining({ only: ['monitoraggio'] }));
    });

    test('non chiede una scheda differita già arrivata (decisione 1058)', async () => {
        const w = monta(null, { scadenze: { voci: [], tipi: [] } });

        await w.get('[data-tab-dashboard="scadenze"]').trigger('click');
        expect(w.get('[data-tab-dashboard="scadenze"]').attributes('aria-selected')).toBe('true');
        expect(routerMock.reload).not.toHaveBeenCalled();
    });

    test('il filtro del condominio non chiede le schede differite: arrivano con la pagina nuova (decisione 1058)', async () => {
        useMenuAmministratore().impostaVistaDashboard('scadenze');
        inViaggio.add('scadenze');
        const w = monta(46);

        await w.get('[data-azione="rimuovi-filtro-condominio"]').trigger('click');
        expect(routerMock.get).toHaveBeenCalledTimes(1);
        const opzioni = routerMock.get.mock.calls[0][2] as { onSuccess?: () => void };
        opzioni.onSuccess?.();
        expect(routerMock.reload).not.toHaveBeenCalled();
    });

    test('in Panoramica mostra Attività recenti unificate e Condomini recenti con salto a Monitoraggio', async () => {
        const w = monta();

        expect(w.find('attivita-recenti-studio-stub').exists()).toBe(true);
        expect(w.find('[data-blocco-condomini-recenti]').text()).toContain('Condominio Collaudo 46');

        await w.get('[data-vai-monitoraggio]').trigger('click');
        expect(w.get('[data-tab-dashboard="monitoraggio"]').attributes('aria-selected')).toBe('true');
    });
});

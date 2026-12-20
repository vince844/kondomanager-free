// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il periodo scelto in testa all'agenda parte dai filtri applicati **adesso**, non da quelli di quando la pagina si è aperta: una ricerca
 * svuotata non ricompare al clic (Coda 880).
 *
 * Nella grafica nuova il periodo si sceglie dal menu «Qualsiasi data» (`[data-periodo]`), e la richiesta la fa `useTabellaServer`, che riparte dai
 * filtri che il server ha applicato (`usePage().props.filters`): qui `useTabellaServer` è quello vero.
 */
import { describe, expect, test, vi } from 'vitest';
import { shallowMount } from '@vue/test-utils';

vi.useFakeTimers({ toFake: ['Date'] });
vi.setSystemTime(new Date(2026, 11, 3, 10, 0, 0));

const visita = vi.fn();
// Le props della pagina come le vede Inertia: i filtri applicati dal server, che cambiano con la risposta.
const inertia = vi.hoisted(() => ({ props: { flash: {}, filters: {} as Record<string, unknown> } }));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    usePage: () => inertia,
    router: { get: (...a: unknown[]) => visita(...a) },
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave, transChoice: (chiave: string) => chiave }));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasRole: () => true, hasPermission: () => true }),
}));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const EventiList = (await import('./EventiList.vue')).default;

describe('il periodo scelto in testa all\'agenda', () => {
    test('porta con sé i filtri applicati adesso', async () => {
        inertia.props.filters = { title: 'assemblea' };
        const w = shallowMount(EventiList as never, {
            props: { eventi: [], meta: { current_page: 1, per_page: 25, last_page: 1, total: 0 }, filters: { title: 'assemblea' } } as never,
            global: { renderStubDefaultSlot: true, mocks: { route: (n: string) => `/${n}` } },
        });

        // La ricerca è stata svuotata: il server risponde senza `title`.
        inertia.props.filters = {};
        await w.setProps({ filters: {} } as never);

        await w.find('[data-periodo="sette"]').trigger('click');

        expect(visita).toHaveBeenCalledWith('/eventi.index', { date_from: '2026-12-03', date_to: '2026-12-10', page: 1 }, expect.anything());
    });
});

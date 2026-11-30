// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il periodo scelto dalle caselle in testa all'agenda parte dai filtri applicati **adesso**, non da quelli di quando la pagina si è aperta: una ricerca
 * svuotata non ricompare al clic (Coda 880).
 */
import { describe, expect, test, vi } from 'vitest';
import { shallowMount } from '@vue/test-utils';

const visita = vi.fn();
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    usePage: () => ({ props: { flash: {} } }),
    router: { get: (...a: unknown[]) => visita(...a) },
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave }));
vi.mock('@/composables/permissions', () => ({ usePermission: () => ({ generateRoute: (n: string) => n, hasPermission: () => true }) }));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const EventiList = (await import('./EventiList.vue')).default;
const EventiStats = (await import('@/components/eventi/EventiStats.vue')).default;

describe('il periodo scelto dalle caselle dell\'agenda', () => {
    test('porta con sé i filtri applicati adesso', async () => {
        const w = shallowMount(EventiList, { props: { eventi: [], stats: {} as never, meta: {} as never, filters: { title: 'assemblea' } }, global: { renderStubDefaultSlot: true } });
        await w.setProps({ filters: {} });

        w.findComponent(EventiStats).vm.$emit('setFilter', { date_from: '2026-01-01', date_to: '2026-01-31' });

        expect(visita).toHaveBeenCalledWith('/eventi.index', { date_from: '2026-01-01', date_to: '2026-01-31', page: 1 }, expect.anything());
    });
});

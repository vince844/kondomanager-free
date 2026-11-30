// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il menu dei condomìni in testa alle pagine usa la regola di `useCondominioDropdown` (Coda 747): da una fattura di un
 * condominio si va all'elenco delle fatture dell'altro, non alla stessa fattura (un 404).
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';

const visita = vi.fn();
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ url: '/admin/gestionale/1/fatture/226', props: {} }),
    router: { visit: (...a: unknown[]) => visita(...a) },
}));
vi.mock('@/composables/permissions', () => ({ usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasPermission: () => false, hasRole: () => false }) }));
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const PageHeaderGuide = (await import('./PageHeaderGuide.vue')).default;
const SceltaCondominio = (await import('./SceltaCondominio.vue')).default;

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; visita.mockReset(); });

describe('il cambio di condominio dall\'intestazione', () => {
    test('dalla fattura di un condominio all\'elenco delle fatture dell\'altro', async () => {
        w = mount(PageHeaderGuide, { props: { pageTitle: 'Fattura', guides: [], condominio: { id: 1, nome: 'Via Roma' },
            condomini: [{ id: 1, nome: 'Via Roma' }, { id: 2, nome: 'Via Po', esercizio_aperto: { id: 40 } }] } as any });

        w.findComponent(SceltaCondominio).vm.$emit('scegli', 2);

        expect(visita).toHaveBeenCalledWith('/admin/gestionale/2/fatture', expect.anything());
    });
});

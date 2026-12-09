// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * L'elenco delle gestioni dopo «Aggancia al 2027» (Coda 968): il redirect va all'elenco di un altro esercizio con lo stesso componente di pagina, e Inertia
 * ne cambia le props senza rimontarlo. Il nome dell'esercizio in testa (`selectedEsercizio` di `PageHeaderGuide`) nasce dalla prop una volta sola: senza
 * una chiave sull'esercizio la testata diceva ancora «2025/2026» sull'elenco del 2026/2027, fino al ricaricamento.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import { nextTick } from 'vue';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ url: '/admin/gestionale/12/esercizi/7/gestioni', props: { flash: {} } }),
    router: { visit: vi.fn() },
}));
vi.mock('@/composables/permissions', () => ({ usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasPermission: () => false, hasRole: () => false }) }));
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Pagina = (await import('./GestioniList.vue')).default;

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; });

const esercizi = [{ id: 8, nome: 'Esercizio 2026/2027' }, { id: 7, nome: 'Esercizio 2025/2026' }];

describe('la testata dell\'elenco delle gestioni segue l\'esercizio della pagina', () => {
    test('passando dall\'elenco del 2025/2026 a quello del 2026/2027 con lo stesso componente, la testata dice l\'esercizio nuovo', async () => {
        w = mount(Pagina, {
            props: { condominio: { id: 12, nome: 'Via Roma 12' }, condomini: [], esercizio: esercizi[1], esercizi, gestioni: [], meta: { current_page: 1, last_page: 1, per_page: 10, total: 0 } } as never,
            global: { stubs: { GestionaleLayout: { template: '<div><slot /></div>' }, DataTable: true, Alert: true, GestioniGuide: true } },
        });
        expect(w.get('[data-testid="nome-esercizio"]').text()).toContain('2025/2026');

        // Come il redirect dell'aggancio: Inertia aggiorna le props del componente già montato.
        await w.setProps({ esercizio: esercizi[0] } as never);
        await nextTick();

        expect(w.get('[data-testid="nome-esercizio"]').text()).toContain('2026/2027');
        expect(w.get('[data-testid="nome-esercizio"]').text()).not.toContain('2025/2026');
    });
});

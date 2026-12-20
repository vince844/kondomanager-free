// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La porta di «Apri gli esercizi» (tappa 4b, decisione 1173): nell'elenco dei condomini, con il numero, solo se almeno un condominio ha l'esercizio in
 * corso già finito. Nella grafica nuova (1.13.0-beta.5, tappa 3) la pagina non ha più la testata di serie: il pulsante sta nella fila delle azioni,
 * accanto a «Nuovo condominio», nero come lui.
 */
import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', () => ({
    Head: { template: '<span />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ props: { flash: {}, filters: {} } }),
    router: { get: vi.fn(), reload: vi.fn(), prefetch: vi.fn() },
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (k: string) => k }));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ hasPermission: () => true, generateRoute: (nome: string) => `admin.${nome}` }),
}));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;
(globalThis as Record<string, unknown>).ResizeObserver = class {
    observe() {}
    unobserve() {}
    disconnect() {}
};

const BuildingsList = (await import('./BuildingsList.vue')).default;

const passa = { template: '<div><slot /></div>' };
const monta = (aperturaInBlocco: unknown) => mount(BuildingsList as never, {
    props: { buildings: [], meta: { current_page: 1, per_page: 10, last_page: 1, total: 0 }, aperturaInBlocco } as never,
    global: { stubs: { AppLayout: passa, DialogCondominioDemo: true, GuidaCondominiStudio: true, CassettoPersoneCondominio: true }, mocks: { route: (n: string) => `/${n}` } },
});

describe('«Apri gli esercizi» nell\'elenco dei condomini', () => {
    test('con il numero, accanto a «Nuovo condominio», come un pulsante nero da 30 px che porta alla pagina', () => {
        const w = monta({ quanti: 6, href: '/admin/apri-gli-esercizi' });
        const p = w.get('[data-testid="apri-gli-esercizi"]');
        expect(p.attributes('href')).toBe('/admin/apri-gli-esercizi');
        expect(p.text()).toBe('Apri gli esercizi6');
        expect(p.get('span').text()).toBe('Apri gli esercizi');
        expect(p.get('[data-testid="numero-da-aprire"]').text()).toBe('6');
        expect(p.get('[data-testid="numero-da-aprire"]').classes()).toContain('rounded-md');
        expect(p.classes().join(' ')).toContain('h-[30px]');
        expect(p.classes().join(' ')).toContain('bg-neutral-950');
        expect(p.attributes('title')).toBe('6 condomini hanno l\'esercizio in corso già finito');
        // Nella stessa fila di «Nuovo condominio», subito dopo.
        const nuovo = w.get('[data-azione="nuovo-condominio"]');
        expect(nuovo.element.parentElement).toBe(p.element.parentElement);
        expect(nuovo.element.nextElementSibling).toBe(p.element);
        w.unmount();
    });

    test('con un condominio solo il titolo dice «1 condominio ha»', () => {
        const w = monta({ quanti: 1, href: '/admin/apri-gli-esercizi' });
        expect(w.get('[data-testid="apri-gli-esercizi"]').attributes('title')).toBe('1 condominio ha l\'esercizio in corso già finito');
        w.unmount();
    });

    test('senza condomini dall\'esercizio finito il pulsante non c\'è', () => {
        for (const valore of [null, undefined]) {
            const w = monta(valore);
            expect(w.find('[data-testid="apri-gli-esercizi"]').exists()).toBe(false);
            w.unmount();
        }
    });
});

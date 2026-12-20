// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * Il telaio secondo chi entra (compito 2, giro di correzioni 1, parte V): `resources/js/layouts/TelaioSecondoIlRuolo.vue`.
 *
 * Le pagine che il condòmino e lo studio condividono (la comunicazione aperta, le impostazioni) non scelgono un layout:
 * usano questo. Per il condòmino è il telaio del portale, `PortaleLayout` (senza numeri e senza palazzo: le pagine di oggi
 * non li ricevono); per lo studio è il layout di sempre, `AppLayout`, con le sue `breadcrumbs`. Chi è condòmino lo dice
 * `usePermission().getRolePrefix()` di `@/composables/permissions`, la stessa regola di tutto il programma: `user` è il
 * condòmino; `admin` chi ha il ruolo di amministratore o di collaboratore, o il permesso «Accesso pannello amministratore».
 * Props: `breadcrumbs?` e `sfondo?` (per lo studio: il fondo grigio delle pagine della grafica nuova). Lo slot di serie è il contenuto della pagina.
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

const stato = vi.hoisted(() => ({ ruoli: ['utente'] as string[], permessi: [] as string[] }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    usePage: () => ({ props: { auth: { user: { id: 1, name: 'Mario Rossi', roles: stato.ruoli, permissions: stato.permessi } } }, url: '/settings/profile' }),
}));
vi.mock('@/layouts/PortaleLayout.vue', () => ({
    default: { name: 'PortaleLayout', props: ['conteggi', 'nomePalazzo'], template: '<div data-telaio-portale><slot /></div>' },
}));
vi.mock('@/layouts/AppLayout.vue', () => ({
    default: { name: 'AppLayout', props: ['breadcrumbs', 'sfondo'], template: '<div data-telaio-studio><slot /></div>' },
}));

const TelaioSecondoIlRuolo = (await import('./TelaioSecondoIlRuolo.vue')).default;

const BRICIOLE = [{ title: 'Impostazioni', href: '/settings/profile' }];
const monta = () => mount(TelaioSecondoIlRuolo, { props: { breadcrumbs: BRICIOLE } as never, slots: { default: '<p data-pagina>La pagina</p>' } });

describe('il telaio secondo chi entra', () => {
    test('il condòmino: il telaio del portale, con la pagina dentro', () => {
        stato.ruoli = ['utente'];
        stato.permessi = [];
        const w = monta();

        expect(w.find('[data-telaio-portale] [data-pagina]').exists()).toBe(true);
        expect(w.findComponent({ name: 'AppLayout' }).exists()).toBe(false);
    });

    test('l\'amministratore e il collaboratore: il layout dello studio, con le briciole', () => {
        for (const ruolo of ['amministratore', 'collaboratore']) {
            stato.ruoli = [ruolo];
            const w = monta();

            expect(w.find('[data-telaio-studio] [data-pagina]').exists()).toBe(true);
            expect(w.findComponent({ name: 'AppLayout' }).props('breadcrumbs')).toEqual(BRICIOLE);
            expect(w.findComponent({ name: 'PortaleLayout' }).exists()).toBe(false);
        }
    });

    test('il fondo grigio delle pagine dello studio arriva ad AppLayout; senza, AppLayout non ne ha', () => {
        stato.ruoli = ['amministratore'];
        stato.permessi = [];
        const conFondo = mount(TelaioSecondoIlRuolo, { props: { breadcrumbs: BRICIOLE, sfondo: 'grigio' } as never, slots: { default: '<p data-pagina>La pagina</p>' } });

        expect(conFondo.findComponent({ name: 'AppLayout' }).props('sfondo')).toBe('grigio');
        expect(monta().findComponent({ name: 'AppLayout' }).props('sfondo')).toBeUndefined();
    });

    test('chi ha il permesso del pannello dello studio, anche con il ruolo di utente: il layout dello studio', () => {
        stato.ruoli = ['utente'];
        stato.permessi = ['Accesso pannello amministratore'];

        expect(monta().find('[data-telaio-studio]').exists()).toBe(true);
    });
});

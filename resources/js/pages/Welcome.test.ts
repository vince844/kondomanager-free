// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La pagina d'ingresso manda alla dashboard giusta con la regola del pannello (la stessa dei menu): l'amministratore, il
 * collaboratore e un ruolo su misura con «Accesso pannello amministratore» al pannello; gli altri al portale. Prima guardava solo il
 * ruolo «amministratore», e un collaboratore finiva sul portale e veniva rimandato indietro.
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

const utente = vi.hoisted(() => ({ roles: [] as string[], permissions: [] as string[] }));
vi.mock('@inertiajs/vue3', () => ({
    Head: { template: '<div />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ props: { auth: { user: { id: 1, roles: utente.roles, permissions: utente.permissions } } } }),
}));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const Welcome = (await import('./Welcome.vue')).default;

function indirizzoDellaDashboard(roles: string[], permissions: string[] = []): string {
    utente.roles = roles;
    utente.permissions = permissions;
    const pagina = mount(Welcome, {
        global: {
            mocks: { route: (n: string) => `/${n}`, $page: { props: { auth: { user: { roles, permissions } }, can_register: false } } },
            stubs: { NotaDiLicenza: true },
        },
    });

    return pagina.find('header nav a').attributes('href') ?? '';
}

describe('Welcome — la dashboard di chi è entrato', () => {
    test.each([
        ['l\'amministratore', ['amministratore'], []],
        ['il collaboratore', ['collaboratore'], []],
        ['un ruolo su misura con il pannello', ['Segreteria'], ['Accesso pannello amministratore']],
    ])('%s va al pannello', (_chi, roles, permissions) => {
        expect(indirizzoDellaDashboard(roles as string[], permissions as string[])).toBe('/admin.dashboard');
    });

    test.each([
        ['il condòmino', ['utente']],
        ['il fornitore', ['fornitore']],
    ])('%s va al portale', (_chi, roles) => {
        expect(indirizzoDellaDashboard(roles as string[])).toBe('/user.dashboard');
    });
});

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La barra di lato del gestionale dice «Nessun esercizio in corso» come la barra in alto (`GestionaleHeader`, 1.13.0-beta.2): la pagina manda
 * `esercizio: null` quando il condominio non ha un esercizio in corso. Una pagina che non manda `esercizio` non dice niente.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { Permission } from '@/enums/Permission';

const stato = vi.hoisted(() => ({
    props: {} as Record<string, unknown>,
}));

vi.mock('@inertiajs/vue3', () => ({
    Link: {
        name: 'Link',
        props: ['href'],
        template: '<a :href="href"><slot /></a>',
    },
    usePage: () => ({ url: '/admin/gestionale/5/immobili', props: stato.props }),
}));

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => chiave,
}));

import GestionaleSidebar from './GestionaleSidebar.vue';
import { useMenuAmministratore } from '@/composables/useMenuAmministratore';

const passa = { template: '<div><slot /></div>' };
const stubs = {
    AppLogoIcon: true,
    UserMenuContent: true,
    Avatar: passa,
    AvatarFallback: passa,
    AvatarImage: true,
    DropdownMenu: passa,
    DropdownMenuContent: passa,
    DropdownMenuTrigger: passa,
    TooltipProvider: passa,
    Tooltip: passa,
    TooltipTrigger: passa,
    TooltipContent: passa,
};

function conEsercizio(esercizio: unknown, mandato = true): void {
    stato.props = {
        name: 'KondoManager',
        auth: { user: { id: 1, name: 'Mario Rossi', email: 'mario@example.it', roles: ['amministratore'], permissions: [Permission.ACCESS_ADMIN_PANEL] } },
        condominio: { id: 5, nome: 'Condominio Via Roma 12' },
        system_update: { available: false },
        ...(mandato ? { esercizio } : {}),
    };
}

beforeEach(() => {
    window.localStorage.clear();
    useMenuAmministratore().impostaRidotta(false);
});

describe('GestionaleSidebar — senza esercizio in corso', () => {
    test('con `esercizio: null` la riga sotto il condominio dice «Nessun esercizio in corso» e porta agli esercizi', () => {
        conEsercizio(null);
        const riga = mount(GestionaleSidebar, { global: { stubs } }).get('[data-contesto-condominio] [data-nessun-esercizio]');

        expect(riga.text()).toBe('Nessun esercizio in corso');
        expect(riga.attributes('href')).toBe('/admin/gestionale/5/esercizi');
    });

    test('con l\'esercizio in corso la riga è il suo nome, senza la scritta', () => {
        conEsercizio({ id: 3, nome: 'Esercizio 2026' });
        const w = mount(GestionaleSidebar, { global: { stubs } });

        expect(w.get('[data-contesto-condominio]').text()).toContain('Esercizio 2026');
        expect(w.find('[data-nessun-esercizio]').exists()).toBe(false);
    });

    test('una pagina che non manda `esercizio` non dice niente', () => {
        conEsercizio(undefined, false);

        expect(mount(GestionaleSidebar, { global: { stubs } }).find('[data-nessun-esercizio]').exists()).toBe(false);
    });

    test('nella barra a sole icone la riga non c\'è, come il nome del condominio', () => {
        conEsercizio(null);
        useMenuAmministratore().impostaRidotta(true);

        expect(mount(GestionaleSidebar, { global: { stubs } }).find('[data-nessun-esercizio]').exists()).toBe(false);
    });

    test('nella barra a sole icone lo dice il suggerimento delle tre voci dell\'esercizio, che portano agli esercizi', () => {
        conEsercizio(null);
        useMenuAmministratore().impostaRidotta(true);
        const w = mount(GestionaleSidebar, { global: { stubs } });
        const avvisi = w.findAll('[data-nessun-esercizio-suggerimento]');

        expect(avvisi).toHaveLength(3);
        expect(avvisi.map((p) => p.text())).toEqual(['Nessun esercizio in corso', 'Nessun esercizio in corso', 'Nessun esercizio in corso']);
        expect(w.findAll('nav a').filter((a) => a.attributes('href') === '/admin/gestionale/5/esercizi').length).toBe(4);

        conEsercizio({ id: 3, nome: 'Esercizio 2026' });
        expect(mount(GestionaleSidebar, { global: { stubs } }).find('[data-nessun-esercizio-suggerimento]').exists()).toBe(false);
    });
});

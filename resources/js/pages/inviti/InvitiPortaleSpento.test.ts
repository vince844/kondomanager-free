// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Gli inviti col portale dei condòmini spento (prop `portale`, dal server): nell'elenco niente «Nuovo invito» e la riga che dice perché; nel modulo, al
 * posto di «Invia invito» la stessa riga, e il modulo non parte. Col portale acceso, come prima.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount, shallowMount } from '@vue/test-utils';
import { router } from '@inertiajs/core';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<div />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ props: { flash: {}, auth: { user: { id: 1, roles: ['amministratore'], permissions: [] } } } }),
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasRole: () => true, hasPermission: () => true }),
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave, wTrans: (chiave: string) => ({ value: chiave }) }));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const ElencoInviti = (await import('./ElencoInviti.vue')).default;
const NuovoInvito = (await import('./NuovoInvito.vue')).default;
const DataTable = (await import('@/components/inviti/DataTable.vue')).default;
const DataTableToolbar = (await import('@/components/inviti/DataTableToolbar.vue')).default;
const RigaDelPortaleSpento = (await import('@/components/portale/RigaDelPortaleSpento.vue')).default;

const SPENTO = { acceso: false, riga: 'Il portale dei condòmini è spento: gli inviti non partono.', url_interruttore: '/impostazioni/generali' };
const ACCESO = { acceso: true, riga: null, url_interruttore: '/impostazioni/generali' };
const globale = { global: { renderStubDefaultSlot: true, mocks: { route: (n: string) => `/${n}` }, stubs: { AppLayout: { template: '<div><slot /></div>' } } } };

beforeEach(() => {
    vi.spyOn(router, 'post').mockImplementation(() => undefined as never);
    vi.mocked(router.post).mockClear();
});

describe('ElencoInviti', () => {
    test('col portale spento la riga c\'è e la tabella non offre «Nuovo invito»', () => {
        const w = shallowMount(ElencoInviti, { props: { inviti: [], portale: SPENTO }, ...globale });

        expect(w.findComponent(RigaDelPortaleSpento).props('portale')).toEqual(SPENTO);
        expect(w.findComponent(DataTable).props('puoInvitare')).toBe(false);
    });

    test('col portale acceso nessuna riga, e «Nuovo invito» c\'è', () => {
        const w = shallowMount(ElencoInviti, { props: { inviti: [], portale: ACCESO }, ...globale });

        expect(w.findComponent(RigaDelPortaleSpento).exists()).toBe(false);
        expect(w.findComponent(DataTable).props('puoInvitare')).toBe(true);
    });

    test('la barra della tabella toglie «Nuovo invito» quando non si può invitare', () => {
        const tabella = { getState: () => ({ columnFilters: [] }), getColumn: () => undefined };
        expect(mount(DataTableToolbar, { props: { table: tabella as never, puoInvitare: false }, ...globale }).text()).not.toContain('Nuovo invito');
        expect(mount(DataTableToolbar, { props: { table: tabella as never }, ...globale }).text()).toContain('Nuovo invito');
    });
});

describe('NuovoInvito', () => {
    test('col portale spento al posto di «Invia invito» la riga, e il modulo non parte', () => {
        const w = shallowMount(NuovoInvito, { props: { buildings: [], portale: SPENTO }, ...globale });

        expect(w.findComponent(RigaDelPortaleSpento).props('portale')).toEqual(SPENTO);
        expect(w.text()).not.toContain('users.actions.send_invite');
        (w.vm as unknown as { $: { setupState: { submit: () => void } } }).$.setupState.submit();
        expect(router.post).not.toHaveBeenCalled();
    });

    test('col portale acceso il pulsante c\'è e la riga no', () => {
        const w = shallowMount(NuovoInvito, { props: { buildings: [], portale: ACCESO }, ...globale });

        expect(w.findComponent(RigaDelPortaleSpento).exists()).toBe(false);
        expect(w.text()).toContain('users.actions.send_invite');
    });
});

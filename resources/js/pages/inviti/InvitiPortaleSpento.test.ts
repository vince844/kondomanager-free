// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Gli inviti col portale dei condòmini spento (prop `portale`, dal server): nell'elenco niente «Nuovo invito» e la riga che dice perché; nel modulo, al
 * posto di «Invia invito» la stessa riga, e il modulo non parte. Col portale acceso, come prima.
 *
 * Le pagine sono quelle della grafica nuova (decisioni 949 e 950): «Nuovo invito» sta nella cornice della sezione (lo spazio `azioni` di
 * `layouts/utenti/Layout.vue`), «Invia» nelle due barre in basso del modulo, quella del computer e quella del telefono.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { shallowMount } from '@vue/test-utils';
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
const RigaDelPortaleSpento = (await import('@/components/portale/RigaDelPortaleSpento.vue')).default;

const SPENTO = { acceso: false, riga: 'Il portale dei condòmini è spento: gli inviti non partono.', url_interruttore: '/impostazioni/generali' };
const ACCESO = { acceso: true, riga: null, url_interruttore: '/impostazioni/generali' };
const globale = {
    global: {
        renderStubDefaultSlot: true,
        mocks: { route: (n: string) => `/${n}` },
        stubs: {
            AppLayout: { template: '<div><slot /></div>' },
            // La cornice della sezione con i suoi due spazi: le azioni in alto («Nuovo invito») e il contenuto.
            UtentiLayout: { template: '<div><nav data-azioni><slot name="azioni" /></nav><slot /></div>' },
        },
    },
};

beforeEach(() => {
    vi.spyOn(router, 'post').mockImplementation(() => undefined as never);
    vi.mocked(router.post).mockClear();
});

describe('ElencoInviti', () => {
    test('col portale spento la riga c\'è e «Nuovo invito» no', () => {
        const w = shallowMount(ElencoInviti, { props: { inviti: [], portale: SPENTO }, ...globale });

        expect(w.findComponent(RigaDelPortaleSpento).props('portale')).toEqual(SPENTO);
        expect(w.find('[data-azione="nuovo-invito"]').exists()).toBe(false);
        // Lo stato vuoto non rimanda a un pulsante che non c'è.
        expect(w.text()).not.toContain('Usa il pulsante «Nuovo invito»');
    });

    test('col portale acceso nessuna riga, e «Nuovo invito» c\'è', () => {
        const w = shallowMount(ElencoInviti, { props: { inviti: [], portale: ACCESO }, ...globale });

        expect(w.findComponent(RigaDelPortaleSpento).exists()).toBe(false);
        expect(w.find('[data-azione="nuovo-invito"]').exists()).toBe(true);
    });

    test('senza la prop `portale` «Nuovo invito» c\'è, come prima', () => {
        const w = shallowMount(ElencoInviti, { props: { inviti: [] }, ...globale });

        expect(w.findComponent(RigaDelPortaleSpento).exists()).toBe(false);
        expect(w.find('[data-azione="nuovo-invito"]').exists()).toBe(true);
    });
});

describe('NuovoInvito', () => {
    test('col portale spento al posto di «Invia invito» la riga, e il modulo non parte', () => {
        const w = shallowMount(NuovoInvito, { props: { buildings: [], portale: SPENTO }, ...globale });

        expect(w.findComponent(RigaDelPortaleSpento).props('portale')).toEqual(SPENTO);
        expect(w.find('[data-azione="invia-basso"]').exists()).toBe(false);
        expect(w.find('[data-azione="invia-mobile"]').exists()).toBe(false);
        expect(w.text()).not.toContain('Invia invito');
        // «Annulla» resta, per tornare all'elenco.
        expect(w.text()).toContain('Annulla');
        (w.vm as unknown as { $: { setupState: { submit: () => void } } }).$.setupState.submit();
        expect(router.post).not.toHaveBeenCalled();
    });

    test('col portale acceso il pulsante c\'è e la riga no', () => {
        const w = shallowMount(NuovoInvito, { props: { buildings: [], portale: ACCESO }, ...globale });

        expect(w.findComponent(RigaDelPortaleSpento).exists()).toBe(false);
        expect(w.find('[data-azione="invia-basso"]').text()).toBe('Invia invito');
    });
});

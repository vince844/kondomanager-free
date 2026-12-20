// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Azioni» della dashboard dello studio (decisione 1469): con un condominio scelto in alto, la pagina nuova lo ha già compilato. Il server lo manda
 * come `condominio_gia_scelto`, solo se chi scrive lo vede (`CondominioGiaScelto`, `AzioniDelloStudioCondominioGiaSceltoTest.php`); qui le pagine:
 *
 * - **la segnalazione**: il condominio del modulo;
 * - **il documento** e **l'evento**: i condomini del modulo, con quel condominio solo, e le sue persone già lette, come quando lo si sceglie a mano;
 * - senza la prop, le tre pagine si aprono vuote come prima.
 *
 * La comunicazione lo legge già (`precompilata.condomini_ids`, decisione 946) e non cambia.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, shallowMount } from '@vue/test-utils';
import { defineComponent } from 'vue';
import axios from 'axios';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<div />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({
        url: '/admin/dashboard',
        props: { auth: { user: { id: 1, roles: ['amministratore'], permissions: ['Accesso pannello amministratore', 'Crea scadenza in agenda'] } } },
    }),
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/admin/${p}`, generateRoute: (n: string) => n, hasRole: () => true, hasPermission: () => true }),
}));
vi.mock('axios', () => ({ default: { get: vi.fn(async () => ({ data: [{ id: 41, nome: 'Anna Neri' }] })), post: vi.fn() } }));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const SegnalazioniNew = (await import('@/pages/segnalazioni/SegnalazioniNew.vue')).default;
const DocumentiNew = (await import('@/pages/documenti/DocumentiNew.vue')).default;
const EventiNew = (await import('@/pages/eventi/EventiNew.vue')).default;

const CONDOMINI = [{ id: 3, nome: 'Aurora', value: 3, label: 'Aurora' }, { id: 46, nome: 'Condominio Collaudo 46', value: 46, label: 'Condominio Collaudo 46' }];

type Modulo = { form: Record<string, unknown> };
const modulo = (w: { vm: unknown }) => (w.vm as { $: { setupState: Modulo } }).$.setupState.form;

const Menu = (nome: string) =>
    defineComponent({
        name: nome,
        props: ['modelValue', 'options', 'id', 'disabled'],
        emits: ['update:modelValue'],
        template: '<div :data-menu="id" :data-valore="JSON.stringify(modelValue)" />',
    });
const STUB_EVENTO = {
    AppLayout: { template: '<div><slot /></div>' },
    GuidaAgendaStudio: true,
    MenuFiltroSelect: Menu('MenuFiltroSelect'),
    MenuFiltroMultiSelect: Menu('MenuFiltroMultiSelect'),
};

const montaSegnalazione = (extra: Record<string, unknown> = {}) =>
    shallowMount(SegnalazioniNew, {
        props: { condomini: CONDOMINI, anagrafiche: [], ...extra } as never,
        global: { renderStubDefaultSlot: true, mocks: { route: (n: string) => `/${n}` } },
    });
const montaDocumento = (extra: Record<string, unknown> = {}) =>
    shallowMount(DocumentiNew, {
        props: { limiteFile: '20 MB', condomini: CONDOMINI, categories: [], anagrafiche: [], ...extra } as never,
        global: { renderStubDefaultSlot: true, mocks: { route: (n: string) => `/${n}` } },
    });
const montaEvento = (extra: Record<string, unknown> = {}) =>
    mount(EventiNew as never, { props: { condomini: CONDOMINI, categorie: [], anagrafiche: [], ...extra } as never, global: { stubs: STUB_EVENTO } });

beforeEach(() => {
    vi.mocked(axios.get).mockClear();
});

describe('La segnalazione con il condominio già scelto', () => {
    test('il condominio del modulo è quello scelto nella dashboard', () => {
        expect(modulo(montaSegnalazione({ condominio_gia_scelto: 46 })).condominio_id).toBe(46);
    });

    test('senza, il condominio resta da scegliere, come prima', () => {
        expect(modulo(montaSegnalazione()).condominio_id).toBe('');
        expect(modulo(montaSegnalazione({ condominio_gia_scelto: null })).condominio_id).toBe('');
    });
});

describe('Il documento con il condominio già scelto', () => {
    test('i condomini del modulo sono quello scelto, e le sue persone si leggono subito', async () => {
        const pagina = montaDocumento({ condominio_gia_scelto: 46 });
        await flushPromises();
        expect(modulo(pagina).condomini_ids).toEqual([46]);
        expect(axios.get).toHaveBeenCalledWith('/admin/fetch-anagrafiche', { params: { condomini_ids: [46] } });
    });

    test('senza, nessun condominio e nessuna lettura delle persone', async () => {
        const pagina = montaDocumento();
        await flushPromises();
        expect(modulo(pagina).condomini_ids).toEqual([]);
        expect(axios.get).not.toHaveBeenCalled();
    });
});

describe('L\'evento con il condominio già scelto', () => {
    test('i condomini del modulo sono quello scelto, e le sue persone si leggono subito', async () => {
        const pagina = montaEvento({ condominio_gia_scelto: 46 });
        await flushPromises();
        expect(pagina.get('[data-menu="condomini_ids"]').attributes('data-valore')).toBe('[46]');
        expect(axios.get).toHaveBeenCalledWith('/admin/fetch-anagrafiche', { params: { condomini_ids: [46] } });
    });

    test('senza, nessun condominio e nessuna lettura delle persone', async () => {
        const pagina = montaEvento();
        await flushPromises();
        expect(pagina.get('[data-menu="condomini_ids"]').attributes('data-valore')).toBe('[]');
        expect(axios.get).not.toHaveBeenCalled();
    });
});

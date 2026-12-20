// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Nuovo utente» nella grafica nuova (decisione 950): il modulo vuoto, il ruolo che porta i suoi permessi nella colonna
 * di destra, i permessi in più che il ruolo non dà già, e l'invio con gli id.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { router } from '@inertiajs/core';

const chiApre = vi.hoisted(() => ({ roles: ['amministratore'] as string[] }));

vi.mock('@inertiajs/vue3', async (importOriginal) => {
    const vero = await importOriginal<typeof import('@inertiajs/vue3')>();
    return {
        ...vero,
        Head: { template: '<div />' },
        usePage: () => ({ props: { auth: { user: { id: 1, roles: chiApre.roles, permissions: ['Visualizza utenti', 'Crea utenti'] } }, flash: {} } }),
    };
});
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave }));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const NuovoUtente = (await import('./NuovoUtente.vue')).default;

const passa = { template: '<div><slot /></div>' };
const MenuFiltroSelect = { name: 'MenuFiltroSelect', props: ['modelValue', 'options', 'id'], emits: ['update:modelValue'], template: '<div />' };
const MenuFiltroMultiSelect = { name: 'MenuFiltroMultiSelect', props: ['modelValue', 'options', 'id'], emits: ['update:modelValue'], template: '<div />' };

const ruoli = [
    { id: 3, name: 'collaboratore', permissions: [{ id: 9, name: 'Visualizza utenti' }, { id: 12, name: 'Visualizza comunicazioni' }] },
    { id: 2, name: 'utente', permissions: [{ id: 12, name: 'Visualizza comunicazioni' }] },
];
const permessi = [
    { id: 1, name: 'Accesso pannello amministratore' },
    { id: 9, name: 'Visualizza utenti' },
    { id: 12, name: 'Visualizza comunicazioni' },
    { id: 20, name: 'Importa dati' },
];

function monta() {
    return mount(NuovoUtente, {
        props: { roles: ruoli as never, permissions: permessi as never, anagrafiche: [{ id: 31, nome: 'Studio Rossi' }] as never },
        global: {
            mocks: { route: (n: string) => `/${n}` },
            stubs: {
                AppLayout: passa,
                Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
                UtentiGuide: true,
                Alert: true,
                AvvisoNonSalvato: true,
                MenuFiltroSelect,
                MenuFiltroMultiSelect,
            },
        },
    });
}

type Pagina = ReturnType<typeof monta>;

const menu = (pagina: Pagina, id: string) =>
    pagina.findAllComponents({ name: id === 'permessi' ? 'MenuFiltroMultiSelect' : 'MenuFiltroSelect' }).find((m) => m.props('id') === id)!;
const nomiProposti = (pagina: Pagina) => (menu(pagina, 'permessi').props('options') as { label: string }[]).map((o) => o.label);

beforeEach(() => {
    vi.spyOn(router, 'post').mockImplementation(() => undefined as never);
    vi.mocked(router.post).mockClear();
    chiApre.roles = ['amministratore'];
});

describe('NuovoUtente', () => {
    test('senza ruolo la colonna di destra invita a sceglierlo, e non c\'è «Storia»', () => {
        const pagina = monta();

        expect(pagina.get('[data-permessi-del-ruolo]').text()).toContain('Scegli il ruolo: qui compaiono i permessi che dà.');
        expect(pagina.find('[data-storia]').exists()).toBe(false);
        expect(pagina.text()).toContain('Qui arriva il link per scegliere la password.');
    });

    test('scelto il ruolo, a destra i suoi permessi; la tendina propone solo quelli che il ruolo non dà', async () => {
        const pagina = monta();
        menu(pagina, 'ruolo').vm.$emit('update:modelValue', '3');
        await pagina.vm.$nextTick();

        expect(pagina.get('[data-permessi-del-ruolo]').text()).toContain('Permessi dal ruolo Collaboratore');
        expect(pagina.get('[data-numero-permessi-ruolo]').text()).toBe('2 permessi');
        expect(nomiProposti(pagina)).toEqual(['Accesso pannello amministratore', 'Importa dati']);
    });

    test('cambiare ruolo toglie dai permessi in più quelli che il ruolo nuovo dà già', async () => {
        const pagina = monta();
        menu(pagina, 'ruolo').vm.$emit('update:modelValue', '2');
        menu(pagina, 'permessi').vm.$emit('update:modelValue', [9, 20]);
        await pagina.vm.$nextTick();
        menu(pagina, 'ruolo').vm.$emit('update:modelValue', '3');
        await pagina.vm.$nextTick();

        expect(menu(pagina, 'permessi').props('modelValue')).toEqual([20]);
    });

    test('«Salva» manda il ruolo, i permessi in più e l\'anagrafica come id', async () => {
        const pagina = monta();
        await pagina.get('#name').setValue('Mario Rossi');
        await pagina.get('#email').setValue('mario@esempio.it');
        menu(pagina, 'ruolo').vm.$emit('update:modelValue', '2');
        menu(pagina, 'permessi').vm.$emit('update:modelValue', [20]);
        menu(pagina, 'anagrafica').vm.$emit('update:modelValue', '31');
        await pagina.vm.$nextTick();

        await pagina.get('form').trigger('submit');

        expect(vi.mocked(router.post).mock.calls.at(-1)![0]).toBe('/utenti.store');
        expect(vi.mocked(router.post).mock.calls.at(-1)![1]).toEqual({
            name: 'Mario Rossi', email: 'mario@esempio.it', roles: 2, permissions: [20], anagrafica: 31,
        });
    });

    test('il pannello come permesso in più la tendina lo propone solo all\'amministratore', () => {
        chiApre.roles = ['collaboratore'];

        expect(nomiProposti(monta())).not.toContain('Accesso pannello amministratore');
    });
});

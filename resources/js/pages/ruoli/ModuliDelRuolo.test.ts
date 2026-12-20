// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * I moduli «Nuovo ruolo» e «Modifica ruolo» nella grafica nuova (decisioni 949 e 950).
 *
 * - Il campo «Permessi» aggiunge: offre i permessi non ancora scelti, e ogni scelta passa nella colonna destra.
 * - In «Nuovo ruolo» la X toglie il permesso dal modulo, e il salvataggio manda gli id dei permessi e l'interruttore.
 * - In «Modifica ruolo» la X di un permesso già salvato lo revoca subito sul server (`ruoli.permissions.destroy`),
 *   come prima; quella di un permesso aggiunto adesso lo toglie dal modulo e non manda niente. Dopo la revoca i
 *   permessi aggiunti e non ancora salvati restano nel modulo.
 * - In alto «‹ Indietro all’elenco» e «Guida»; in «Modifica ruolo» la «Storia» prima di «Guida».
 *
 * La frase dell'accesso al pannello è in `AccessoAlPannello.test.ts`.
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { nextTick } from 'vue';
import { router } from '@inertiajs/core';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
}));

const route = (nome: string, parametri?: Record<string, unknown> | unknown[]) =>
    `/${nome}${parametri ? `/${Object.values(parametri).join('/')}` : ''}`;
(globalThis as Record<string, unknown>).route = route;

const NuovoRuolo = (await import('./NuovoRuolo.vue')).default;
const ModificaRuolo = (await import('./ModificaRuolo.vue')).default;

const passa = { template: '<div><slot /></div>' };
const MenuPermessi = {
    name: 'MenuFiltroMultiSelect',
    props: ['modelValue', 'options', 'placeholder'],
    emits: ['update:modelValue'],
    template: '<div data-menu-permessi>{{ placeholder }}</div>',
};

const CATALOGO = [
    { id: 3, name: 'Crea utenti', description: '' },
    { id: 12, name: 'Visualizza comunicazioni', description: '' },
    { id: 13, name: 'Crea comunicazioni', description: '' },
    { id: 15, name: 'Visualizza segnalazioni', description: '' },
];
const ACCESSO = { id: 1, name: 'Accesso pannello amministratore', description: '' };

const opzioni = {
    mocks: { route },
    stubs: {
        AppLayout: passa,
        UtentiGuide: true,
        StoriaDellaScheda: { props: ['tipo', 'id'], template: '<button type="button" data-testid="pulsante-storia">Storia</button>' },
        Switch: {
            props: ['modelValue'],
            emits: ['update:modelValue'],
            template: '<button type="button" data-interruttore :aria-checked="String(modelValue)" @click="$emit(\'update:modelValue\', !modelValue)" />',
        },
        MenuFiltroMultiSelect: MenuPermessi,
    },
};

function nuovo() {
    return mount(NuovoRuolo as never, { props: { permissions: CATALOGO } as never, global: opzioni });
}

function modifica(permessiDelRuolo = [ACCESSO, CATALOGO[1], CATALOGO[3]]) {
    return mount(ModificaRuolo as never, {
        props: {
            role: { id: 7, name: 'Segreteria', description: 'Il ruolo della segreteria', permissions: permessiDelRuolo },
            permissions: CATALOGO,
        } as never,
        global: opzioni,
    });
}

type Pagina = ReturnType<typeof nuovo>;

const offerti = (pagina: Pagina) => (pagina.findComponent(MenuPermessi).props('options') as { value: number }[]).map((o) => o.value);
const scelti = (pagina: Pagina) => pagina.findAll('[data-permesso-scelto]').map((p) => Number(p.attributes('data-permesso-scelto')));

async function aggiungi(pagina: Pagina, ...id: number[]) {
    for (const uno of id) {
        pagina.findComponent(MenuPermessi).vm.$emit('update:modelValue', [uno]);
        await nextTick();
    }
}

afterEach(() => {
    vi.restoreAllMocks();
});

describe('Nuovo ruolo', () => {
    test('in alto «‹ Ruoli» e «Guida»; in basso «Salva» e «Annulla», che torna all\'elenco', () => {
        const pagina = nuovo();

        expect(pagina.get('[data-azione="torna-elenco"]').attributes('href')).toBe('/ruoli.index');
        expect(pagina.get('[data-azione="torna-elenco"]').text()).toBe('Ruoli');
        expect(pagina.find('[data-azione="guida"]').exists()).toBe(true);
        expect(pagina.find('[data-testid="pulsante-storia"]').exists()).toBe(false);
        expect(pagina.get('[data-azione="annulla-basso"]').attributes('href')).toBe('/ruoli.index');
        expect(pagina.get('[data-azione="salva-basso"]').text()).toBe('Salva');
    });

    test('il campo offre tutti i permessi; quello scelto passa a destra «Da salvare» ed esce dal menu', async () => {
        const pagina = nuovo();
        expect(offerti(pagina)).toEqual([3, 12, 13, 15]);
        expect(pagina.findComponent(MenuPermessi).props('modelValue')).toEqual([]);
        expect(pagina.findComponent(MenuPermessi).props('placeholder')).toBe('Aggiungi un permesso…');

        await aggiungi(pagina, 13, 3);

        expect(scelti(pagina)).toEqual([3, 13]);
        expect(pagina.findAll('[data-da-salvare]')).toHaveLength(2);
        expect(offerti(pagina)).toEqual([12, 15]);
    });

    test('l\'interruttore mette l\'accesso al pannello per primo a destra', async () => {
        const pagina = nuovo();
        expect(pagina.find('[data-permesso-pannello]').exists()).toBe(false);

        await pagina.get('[data-interruttore]').trigger('click');

        expect(pagina.get('[data-permesso-pannello]').text()).toBe('Accesso pannello amministratore');
    });

    test('la X toglie il permesso dal modulo, e torna nel menu', async () => {
        const pagina = nuovo();
        await aggiungi(pagina, 12, 13);

        await pagina.get('[data-permesso-scelto="12"] [data-togli-permesso]').trigger('click');

        expect(scelti(pagina)).toEqual([13]);
        expect(offerti(pagina)).toEqual([3, 12, 15]);
    });

    test('il salvataggio manda il nome, la descrizione, gli id dei permessi e l\'interruttore', async () => {
        const post = vi.spyOn(router, 'post').mockImplementation(() => undefined as never);
        const pagina = nuovo();
        await pagina.get('#name').setValue('Segreteria');
        await pagina.get('#description').setValue('Chi risponde al telefono');
        await aggiungi(pagina, 15, 12);
        await pagina.get('[data-interruttore]').trigger('click');

        await pagina.get('form').trigger('submit');

        const chiamata = post.mock.calls.at(-1)!;
        expect(chiamata[0]).toBe('/ruoli.store');
        expect(chiamata[1]).toEqual({ name: 'Segreteria', description: 'Chi risponde al telefono', permissions: [15, 12], accessAdmin: true });
    });
});

describe('Modifica ruolo', () => {
    test('in alto «‹ Ruoli», poi «Storia» e «Guida» per ultima', () => {
        const pagina = modifica();

        expect(pagina.get('[data-azione="torna-elenco"]').attributes('href')).toBe('/ruoli.index');
        const pulsanti = pagina.findAll('[data-testid="pulsante-storia"], [data-azione="guida"]').map((b) => b.text());
        expect(pulsanti).toEqual(['Storia', 'Guida']);
    });

    test('a destra i permessi salvati, senza «Da salvare»; l\'accesso al pannello per primo; il menu offre gli altri', () => {
        const pagina = modifica();

        expect(pagina.get('[data-permesso-pannello]').exists()).toBe(true);
        expect(scelti(pagina)).toEqual([12, 15]);
        expect(pagina.find('[data-da-salvare]').exists()).toBe(false);
        expect(offerti(pagina)).toEqual([3, 13]);
    });

    test('la X di un permesso già salvato lo revoca subito sul server, tenendo la pagina com\'è', async () => {
        const revoca = vi.spyOn(router, 'delete').mockImplementation(() => undefined as never);
        const pagina = modifica();

        await pagina.get('[data-permesso-scelto="15"] [data-togli-permesso]').trigger('click');

        expect(revoca).toHaveBeenCalledTimes(1);
        expect(revoca.mock.calls[0][0]).toBe('/ruoli.permissions.destroy/7/15');
        expect(revoca.mock.calls[0][1]).toMatchObject({ preserveScroll: true, preserveState: true });
        // Finché il server non risponde, la X aspetta e non parte una seconda revoca.
        expect(pagina.get('[data-permesso-scelto="15"] [data-togli-permesso]').attributes('disabled')).toBeDefined();
        await pagina.get('[data-permesso-scelto="15"] [data-togli-permesso]').trigger('click');
        expect(revoca).toHaveBeenCalledTimes(1);
    });

    test('la X di un permesso aggiunto adesso lo toglie dal modulo, e non manda niente', async () => {
        const revoca = vi.spyOn(router, 'delete').mockImplementation(() => undefined as never);
        const pagina = modifica();
        await aggiungi(pagina, 3);
        expect(pagina.get('[data-permesso-scelto="3"] [data-da-salvare]').exists()).toBe(true);

        await pagina.get('[data-permesso-scelto="3"] [data-togli-permesso]').trigger('click');

        expect(scelti(pagina)).toEqual([12, 15]);
        expect(revoca).not.toHaveBeenCalled();
    });

    test('dopo la revoca, i permessi aggiunti e non salvati restano nel modulo; il salvataggio li manda con i salvati', async () => {
        const put = vi.spyOn(router, 'put').mockImplementation(() => undefined as never);
        const pagina = modifica();
        await aggiungi(pagina, 13);

        // Il server ha revocato «Visualizza segnalazioni» e rimanda il ruolo senza.
        await pagina.setProps({
            role: { id: 7, name: 'Segreteria', description: 'Il ruolo della segreteria', permissions: [ACCESSO, CATALOGO[1]] },
        } as never);

        expect(scelti(pagina)).toEqual([12, 13]);
        expect(pagina.get('[data-permesso-scelto="13"] [data-da-salvare]').exists()).toBe(true);
        expect(pagina.get('[data-permesso-scelto="12"]').find('[data-da-salvare]').exists()).toBe(false);

        await pagina.get('form').trigger('submit');

        const chiamata = put.mock.calls.at(-1)!;
        expect(chiamata[0]).toBe('/ruoli.update/7');
        expect(chiamata[1]).toEqual({ name: 'Segreteria', description: 'Il ruolo della segreteria', permissions: [12, 13], accessAdmin: true });
    });

    test('spento l\'interruttore, l\'accesso al pannello esce dalla colonna e il salvataggio lo toglie', async () => {
        const put = vi.spyOn(router, 'put').mockImplementation(() => undefined as never);
        const pagina = modifica();

        await pagina.get('[data-interruttore]').trigger('click');
        expect(pagina.find('[data-permesso-pannello]').exists()).toBe(false);

        await pagina.get('form').trigger('submit');
        expect(put.mock.calls.at(-1)![1]).toMatchObject({ accessAdmin: false, permissions: [12, 15] });
    });
});

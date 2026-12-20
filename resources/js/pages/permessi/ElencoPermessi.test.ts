// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * L'elenco dei permessi diviso per area (decisione 950 (1)).
 *
 * - Un riquadro per area, nell'ordine di `ELENCO_AREE` («Pannello e impostazioni» per primo), con il numero dei suoi
 *   permessi; dentro, i permessi nell'ordine in cui arrivano, con il nome e la descrizione.
 * - La ricerca guarda il nome e la descrizione; «Tutte le aree» mostra un'area sola. Il conto segue tutti e due.
 * - La pagina è in sola lettura: non ha comandi oltre «Guida», che è nella cornice.
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { nextTick } from 'vue';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    // La pagina legge il messaggio dell'ultima azione (decisione 1349): qui non ce n'è.
    usePage: () => ({ props: { flash: {} } }),
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave }));

const ElencoPermessi = (await import('./ElencoPermessi.vue')).default;

const passa = { template: '<div><slot /></div>' };
const MenuAree = {
    name: 'MenuFiltroSelect',
    props: ['modelValue', 'options', 'placeholder'],
    emits: ['update:modelValue'],
    template: '<div data-menu-aree>{{ placeholder }}</div>',
};

const PERMESSI = [
    { id: 1, name: 'Accesso pannello amministratore', description: 'Permette di dare accesso al layout amministratore' },
    { id: 2, name: 'Crea comunicazioni', description: 'Permette di creare le comunicazioni' },
    { id: 3, name: 'Crea utenti', description: 'Permette di creare nuovi utenti' },
    { id: 4, name: 'Sospendi utenti', description: 'Permette di sospendere e riattivare gli utenti registrati' },
    { id: 5, name: 'Visualizza comunicazioni', description: 'Permette di vedere le comunicazioni' },
    { id: 6, name: 'Gestisci impostazioni generali', description: 'Permette di gestire le impostazioni generali' },
    { id: 7, name: 'Visualizza agenda', description: 'Permette di vedere gli eventi in calendario' },
];

function monta() {
    return mount(ElencoPermessi as never, {
        props: { permissions: PERMESSI } as never,
        global: {
            stubs: {
                AppLayout: passa,
                UtentiLayout: { props: ['titolo'], template: '<div><div data-azioni><slot name="azioni" /></div><slot /></div>' },
                MenuFiltroSelect: MenuAree,
            },
        },
    });
}

type Pagina = ReturnType<typeof monta>;

function aree(pagina: Pagina): string[] {
    return pagina.findAll('[data-area-permessi]').map((a) => a.attributes('data-area-permessi')!);
}

function nomi(pagina: Pagina, area: string): string[] {
    return pagina.get(`[data-area-permessi="${area}"]`).findAll('[data-nome-permesso]').map((n) => n.text());
}

describe('Elenco dei permessi — il raggruppamento per area', () => {
    test('un riquadro per area, «Pannello e impostazioni» per primo, con il titolo e il numero dei suoi permessi', () => {
        const pagina = monta();

        expect(aree(pagina)).toEqual(['pannello', 'utenti', 'comunicazioni', 'agenda']);
        expect(pagina.get('[data-area-permessi="pannello"] [data-titolo-area]').text()).toBe('Pannello e impostazioni');
        expect(pagina.get('[data-area-permessi="pannello"] [data-numero-area]').text()).toBe('2');
        expect(pagina.get('[data-area-permessi="comunicazioni"] [data-numero-area]').text()).toBe('2');
        expect(pagina.get('[data-conteggio-permessi]').text()).toBe('7 permessi');
    });

    test('dentro l\'area i permessi restano nell\'ordine in cui arrivano, ognuno con la sua descrizione', () => {
        const pagina = monta();

        expect(nomi(pagina, 'pannello')).toEqual(['Accesso pannello amministratore', 'Gestisci impostazioni generali']);
        expect(nomi(pagina, 'utenti')).toEqual(['Crea utenti', 'Sospendi utenti']);
        expect(pagina.get('[data-permesso="4"]').text()).toContain('Permette di sospendere e riattivare gli utenti registrati');
    });

    test('la pagina non ha comandi oltre la cornice', () => {
        expect(monta().get('[data-azioni]').text()).toBe('');
    });
});

describe('Elenco dei permessi — la ricerca', () => {
    test('cerca nel nome, senza guardare le maiuscole; il conto segue la ricerca', async () => {
        const pagina = monta();

        await pagina.get('[data-campo="cerca-permessi"]').setValue('SOSPENDI');

        expect(aree(pagina)).toEqual(['utenti']);
        expect(nomi(pagina, 'utenti')).toEqual(['Sospendi utenti']);
        expect(pagina.get('[data-conteggio-permessi]').text()).toBe('1 permesso');
    });

    test('cerca anche nella descrizione', async () => {
        const pagina = monta();

        await pagina.get('[data-campo="cerca-permessi"]').setValue('calendario');

        expect(aree(pagina)).toEqual(['agenda']);
        expect(nomi(pagina, 'agenda')).toEqual(['Visualizza agenda']);
    });

    test('senza risultati c\'è lo stato vuoto, e «mostra tutti i permessi» toglie la ricerca e l\'area', async () => {
        const pagina = monta();
        pagina.findComponent(MenuAree).vm.$emit('update:modelValue', 'utenti');
        await pagina.get('[data-campo="cerca-permessi"]').setValue('niente del genere');

        expect(aree(pagina)).toEqual([]);
        expect(pagina.get('[data-stato-vuoto]').text()).toContain('Nessun permesso con questa ricerca');
        expect(pagina.get('[data-conteggio-permessi]').text()).toBe('0 permessi');

        await pagina.get('[data-azione="azzera-filtri"]').trigger('click');
        expect(aree(pagina)).toEqual(['pannello', 'utenti', 'comunicazioni', 'agenda']);
        expect(pagina.findComponent(MenuAree).props('modelValue')).toBeNull();
    });
});

describe('Elenco dei permessi — «Tutte le aree»', () => {
    test('il menu offre le aree che hanno permessi, nell\'ordine di sempre e con il loro numero', () => {
        const menu = monta().findComponent(MenuAree);

        expect(menu.props('placeholder')).toBe('Tutte le aree');
        expect(menu.props('modelValue')).toBeNull();
        expect(menu.props('options')).toEqual([
            { value: 'pannello', label: 'Pannello e impostazioni', nota: '2' },
            { value: 'utenti', label: 'Utenti', nota: '2' },
            { value: 'comunicazioni', label: 'Comunicazioni', nota: '2' },
            { value: 'agenda', label: 'Agenda', nota: '1' },
        ]);
    });

    test('scelta un\'area, si vede solo quella; la ricerca lavora dentro l\'area', async () => {
        const pagina = monta();

        pagina.findComponent(MenuAree).vm.$emit('update:modelValue', 'comunicazioni');
        await nextTick();

        expect(aree(pagina)).toEqual(['comunicazioni']);
        expect(pagina.get('[data-conteggio-permessi]').text()).toBe('2 permessi');

        await pagina.get('[data-campo="cerca-permessi"]').setValue('crea');
        expect(nomi(pagina, 'comunicazioni')).toEqual(['Crea comunicazioni']);
        expect(pagina.find('[data-area-permessi="utenti"]').exists()).toBe(false);
    });

    test('tolta l\'area, tornano tutte', async () => {
        const pagina = monta();

        pagina.findComponent(MenuAree).vm.$emit('update:modelValue', 'agenda');
        await nextTick();
        pagina.findComponent(MenuAree).vm.$emit('update:modelValue', null);
        await nextTick();

        expect(aree(pagina)).toEqual(['pannello', 'utenti', 'comunicazioni', 'agenda']);
    });
});

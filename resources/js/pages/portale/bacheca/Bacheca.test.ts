// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * La Bacheca del portale nella forma degli elenchi (tappa 14, bozza D): `resources/js/pages/portale/bacheca/Bacheca.vue`.
 *
 * - `[data-riga="intestazione"]`: il titolo nascosto, `MenuDelPalazzo` solo con più palazzi (come nella Casa), «Nuova» solo con `nuova_href`, «Guida».
 * - Le caselle `[data-card-filtro]` «Tutte · Da leggere · Da confermare · Urgenti» con i numeri del server («Da leggere» solo con le aperture
 *   registrate); «Tutte» accesa senza la X. La casella «Urgenti» è la priorità urgente del menu (scelta 2).
 * - La barra: la ricerca (pausa 300 ms), il menu della priorità e l'ordine; ogni scelta è una visita parziale con `parametriDellaBacheca`.
 * - L'elenco piatto, con le in evidenza in testa (scelta 1): una `SchedaDellaComunicazione` per riga, «Mostra le precedenti» se c'è
 *   `precedenti_url`. Senza righe `VuotoDelPortale` nei suoi casi.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { router } from '@inertiajs/core';
import { bachecaDelCaso } from '@/lib/portale/casiDiProva';
import type { PaginaBacheca } from '@/types/portale';

const MESI_IT: Record<string, string> = {
    '01': 'Gennaio', '02': 'Febbraio', '03': 'Marzo', '04': 'Aprile',
    '05': 'Maggio', '06': 'Giugno', '07': 'Luglio', '08': 'Agosto',
    '09': 'Settembre', '10': 'Ottobre', '11': 'Novembre', '12': 'Dicembre',
};
const MESI_BREVI_IT: Record<string, string> = {
    '01': 'gen', '02': 'feb', '03': 'mar', '04': 'apr',
    '05': 'mag', '06': 'giu', '07': 'lug', '08': 'ago',
    '09': 'set', '10': 'ott', '11': 'nov', '12': 'dic',
};

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => {
        if (chiave === 'portale.bacheca.mese' && valori) {
            return `${valori.mese} ${valori.anno}`;
        }
        if (chiave.startsWith('portale.bacheca.mesi.')) {
            return MESI_IT[chiave.slice('portale.bacheca.mesi.'.length)] ?? chiave;
        }
        if (chiave.startsWith('portale.bacheca.mesi_brevi.')) {
            return MESI_BREVI_IT[chiave.slice('portale.bacheca.mesi_brevi.'.length)] ?? chiave;
        }

        return valori ? `${chiave} ${JSON.stringify(valori)}` : chiave;
    },
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) =>
        `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { name: 'Head', props: ['title'], template: '<div data-head :data-titolo="title" />' },
    Link: { name: 'Link', props: ['href'], template: '<a data-link :href="href"><slot /></a>' },
    usePage: () => ({ props: { auth: { user: { id: 1, name: 'Mario Rossi', email: 'mario.rossi@example.it', roles: ['utente'], permissions: [] } }, errors: {} }, url: '/user/comunicazioni' }),
}));
vi.mock('@/layouts/PortaleLayout.vue', () => ({
    default: { name: 'PortaleLayout', props: ['conteggi', 'nomePalazzo'], template: '<div data-layout><slot /></div>' },
}));
vi.mock('@/components/portale/bacheca/GuidaDellaBacheca.vue', () => ({
    default: { name: 'GuidaDellaBacheca', props: ['open'], emits: ['update:open'], template: '<div data-guida-finta />' },
}));
vi.mock('vue-select', () => ({
    default: {
        name: 'VSelect',
        props: ['modelValue', 'options', 'label', 'reduce', 'searchable', 'clearable', 'filterable', 'placeholder', 'getOptionLabel', 'appendToBody'],
        emits: ['update:modelValue', 'option:selected', 'search'],
        template: '<div class="v-select-finto" />',
    },
}));

const rotta = vi.fn((nome?: string) => (nome === undefined ? { has: () => true, current: () => false } : `/${nome}`));
(globalThis as Record<string, unknown>).route = rotta;
(globalThis as Record<string, unknown>).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Bacheca = (await import('./Bacheca.vue')).default;
const monta = (props: PaginaBacheca) => mount(Bacheca, { props: props as never, global: { mocks: { route: rotta } } });
const VISITA_FILTRI = {
    preserveScroll: true,
    preserveState: true,
    replace: true,
    only: ['comunicazioni', 'filtro', 'cerca', 'priorita', 'ordine', 'conteggi', 'precedenti_url'],
};

describe('Bacheca, la forma degli elenchi', () => {
    let visite: ReturnType<typeof vi.spyOn>;
    beforeEach(() => {
        visite = vi.spyOn(router, 'get').mockImplementation(() => undefined as never);
        rotta.mockClear();
    });
    afterEach(() => {
        visite.mockRestore();
        vi.useRealTimers();
    });

    test('la testa: titolo nascosto, «Guida»; il menu del palazzo con più palazzi; «Nuova» solo con il permesso', async () => {
        const w = monta(bachecaDelCaso('con_assemblea'));
        expect(w.find('[data-head]').attributes('data-titolo')).toBe('portale.bacheca.titolo');
        expect(w.find('[data-riga="intestazione"] [data-campo="titolo"]').text()).toBe('portale.bacheca.titolo');
        expect(w.findComponent({ name: 'MenuDelPalazzo' }).exists()).toBe(false);
        expect(w.find('[data-azione="nuova"]').exists()).toBe(false);
        await w.find('[data-azione="guida"]').trigger('click');
        expect(w.findComponent({ name: 'GuidaDellaBacheca' }).props('open')).toBe(true);

        expect(monta(bachecaDelCaso('due_palazzi')).findComponent({ name: 'MenuDelPalazzo' }).exists()).toBe(true);
        const conPermesso = monta({ ...bachecaDelCaso('con_assemblea'), nuova_href: '/user/comunicazioni/create' });
        expect(conPermesso.find('[data-azione="nuova"]').attributes('href')).toBe('/user/comunicazioni/create');
    });

    test('le quattro caselle con i numeri del server; «Tutte» accesa senza la X; senza aperture niente «Da leggere»', () => {
        const pagina = { ...bachecaDelCaso('con_assemblea'), conteggi: { tutte: 14, nuove: 4, da_confermare: 2, urgenti: 1 } };
        const w = monta(pagina);
        const caselle = w.findAll('[data-card-filtro]');
        expect(caselle.map((c) => c.attributes('data-card-filtro'))).toEqual(['tutte', 'nuove', 'da_confermare', 'urgenti']);
        expect(caselle.map((c) => c.text().replace(/\s+/g, ' ').trim())).toEqual([
            'portale.bacheca.caselle.tutte14',
            'portale.bacheca.caselle.da_leggere4',
            'portale.bacheca.caselle.da_confermare2',
            'portale.bacheca.caselle.urgenti1',
        ]);
        expect(caselle[0].attributes('aria-pressed')).toBe('true');
        expect(caselle[0].find('svg').exists()).toBe(false);
        expect(caselle.slice(1).map((c) => c.attributes('aria-pressed'))).toEqual(['false', 'false', 'false']);

        const senzaAperture = monta(bachecaDelCaso('due_palazzi'));
        expect(senzaAperture.findAll('[data-card-filtro]').map((c) => c.attributes('data-card-filtro'))).toEqual(['tutte', 'da_confermare', 'urgenti']);
    });

    test('le caselle e il menu sono visite parziali; «Urgenti» è la priorità urgente, e un secondo clic la toglie', async () => {
        const w = monta(bachecaDelCaso('con_assemblea'));
        await w.find('[data-card-filtro="nuove"]').trigger('click');
        expect(visite).toHaveBeenLastCalledWith('/user.comunicazioni.index', { condominio: 6, filtro: 'nuove' }, VISITA_FILTRI);
        await w.find('[data-card-filtro="urgenti"]').trigger('click');
        expect(visite).toHaveBeenLastCalledWith('/user.comunicazioni.index', { condominio: 6, filtro: 'tutte', priorita: 'urgente' }, VISITA_FILTRI);

        const urgenti = monta(bachecaDelCaso('con_assemblea', { priorita: 'urgente' }));
        expect(urgenti.find('[data-card-filtro="urgenti"]').attributes('aria-pressed')).toBe('true');
        expect(urgenti.find('[data-card-filtro="tutte"]').attributes('aria-pressed')).toBe('false');
        expect(urgenti.find('[data-menu="filtro"]').text()).toContain('portale.bacheca.menu_priorita.urgente');
        await urgenti.find('[data-card-filtro="urgenti"]').trigger('click');
        expect(visite).toHaveBeenLastCalledWith('/user.comunicazioni.index', { condominio: 6, filtro: 'tutte' }, VISITA_FILTRI);

        const menu = w.findAllComponents({ name: 'MenuFiltroSelect' });
        menu[0].vm.$emit('update:modelValue', 'importante');
        expect(visite).toHaveBeenLastCalledWith('/user.comunicazioni.index', { condominio: 6, filtro: 'tutte', priorita: 'importante' }, VISITA_FILTRI);
        menu[1].vm.$emit('update:modelValue', 'vecchie');
        expect(visite).toHaveBeenLastCalledWith('/user.comunicazioni.index', { condominio: 6, filtro: 'tutte', ordine: 'vecchie' }, VISITA_FILTRI);
    });

    test('la ricerca parte dopo la pausa di 300 ms, con i filtri di adesso', async () => {
        vi.useFakeTimers();
        const w = monta(bachecaDelCaso('con_assemblea', { filtro: 'da_confermare' }));
        await w.find('input[data-campo="cerca"]').setValue('tetto');
        expect(visite).not.toHaveBeenCalled();
        vi.advanceTimersByTime(300);
        expect(visite).toHaveBeenCalledWith('/user.comunicazioni.index', { condominio: 6, filtro: 'da_confermare', cerca: 'tetto' }, VISITA_FILTRI);
    });

    test('un elenco solo, senza i mesi, nell\'ordine del server; «Mostra le precedenti» carica le righe in più', async () => {
        const pagina = bachecaDelCaso('con_assemblea');
        const w = monta(pagina);
        expect(w.find('[data-mese]').exists()).toBe(false);
        expect(w.findAll('[data-comunicazione]').map((r) => Number(r.attributes('data-comunicazione')))).toEqual(pagina.comunicazioni.map((c) => c.id));
        expect(w.findAll('[data-scheda]')).toHaveLength(pagina.comunicazioni.length);
        expect(pagina.precedenti_url).not.toBeNull();
        await w.find('[data-azione="precedenti"]').trigger('click');
        expect(visite).toHaveBeenLastCalledWith(pagina.precedenti_url, {}, { preserveScroll: true, preserveState: true, only: ['comunicazioni', 'precedenti_url'] });
        expect(monta(bachecaDelCaso('con_assemblea', { pagina: 2 })).find('[data-azione="precedenti"]').exists()).toBe(false);
    });

    test('vuota come le segnalazioni (1538 (8)): caselle e ricerca sempre; nel riquadro niente pulsante e niente riga dell\'altro palazzo', () => {
        const singolo = monta(bachecaDelCaso('in_regola'));
        const vuoto = singolo.findComponent({ name: 'VuotoDelPortale' });
        expect(vuoto.props('titolo')).toBe('portale.bacheca.vuoti.nessuna_titolo');
        expect(vuoto.props('azione')).toBeNull();
        expect(singolo.find('[data-card-filtro]').exists()).toBe(true);
        const multi = monta(bachecaDelCaso('tutti'));
        // La riga dell'altro palazzo non c'è più nemmeno nel componente: con più palazzi il vuoto è lo stesso.
        const vuotoMulti = multi.findComponent({ name: 'VuotoDelPortale' });
        expect(vuotoMulti.exists()).toBe(true);
        expect(vuotoMulti.props()).not.toHaveProperty('altro');
        expect(vuotoMulti.find('[data-altro-palazzo]').exists()).toBe(false);
    });

    test('vuota con un filtro: verde con «Mostra tutte», che toglie filtro, priorità e ricerca; la ricerca con «Togli la ricerca»', async () => {
        const daConf = monta(bachecaDelCaso('niente_da_fare', { filtro: 'da_confermare' }));
        const vuoto = daConf.findComponent({ name: 'VuotoDelPortale' });
        expect(vuoto.props()).toMatchObject({ tono: 'positivo', titolo: 'portale.bacheca.vuoti.da_confermare_titolo' });
        vuoto.vm.$emit('azione');
        expect(visite).toHaveBeenLastCalledWith('/user.comunicazioni.index', { condominio: 7, filtro: 'tutte' }, VISITA_FILTRI);

        const urgenti = monta({ ...bachecaDelCaso('niente_da_fare', { priorita: 'urgente' }), comunicazioni: [] });
        expect(urgenti.findComponent({ name: 'VuotoDelPortale' }).props('titolo')).toBe('portale.bacheca.vuoti.urgenti_titolo');

        const ricerca = monta(bachecaDelCaso('con_assemblea', { cerca: 'cancello' }));
        expect(ricerca.findComponent({ name: 'VuotoDelPortale' }).props('azione')).toEqual({ etichetta: 'portale.bacheca.vuoti.togli_ricerca' });
    });
});

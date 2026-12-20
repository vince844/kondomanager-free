// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * Le segnalazioni del portale nella forma degli elenchi (tappa 14, bozza C): `resources/js/pages/portale/segnalazioni/Elenco.vue`.
 *
 * - La testa: le linguette «Le tue · Del condominio» con il numero, «Nuova segnalazione» nera (solo con `nuova`), «Guida»; con più palazzi la
 *   scelta del palazzo. La finestra della nuova è aperta da «Nuova segnalazione», e già aperta con `apri_la_nuova`.
 * - Le caselle `[data-card-filtro]` «Tutte · Aperte · In lavorazione · Risolte» con i numeri del server; la pagina si apre su «Tutte», accesa
 *   senza la X; un clic sulla casella accesa torna a «Tutte».
 * - La barra: la ricerca (pausa 300 ms) e l'ordine; ogni scelta è una visita parziale con `parametriDelFiltro`.
 * - Una `SchedaDellaSegnalazione` per riga, nell'ordine del server; senza righe il vuoto della linguetta, della casella o della ricerca, con
 *   «Mostra tutte» quando c'è un filtro.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { router } from '@inertiajs/core';
import { elencoDelleSegnalazioni } from '@/lib/portale/casiDiProva';
import type { PaginaSegnalazioni } from '@/types/portale';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) => `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { name: 'Head', props: ['title'], template: '<div data-head :data-titolo="title" />' },
    Link: { name: 'Link', props: ['href', 'prefetch', 'method', 'as'], template: '<a data-link :href="href"><slot /></a>' },
    usePage: () => ({ props: { auth: { user: { id: 1, name: 'Mario Rossi', email: 'mario.rossi@example.it', roles: ['utente'], permissions: [] } }, errors: {} }, url: '/user/segnalazioni' }),
}));
vi.mock('@/layouts/PortaleLayout.vue', () => ({
    default: { name: 'PortaleLayout', props: ['conteggi', 'nomePalazzo'], template: '<div data-layout><slot /></div>' },
}));
vi.mock('@/components/portale/segnalazioni/GuidaDelleSegnalazioni.vue', () => ({
    default: { name: 'GuidaDelleSegnalazioni', props: ['open'], emits: ['update:open'], template: '<div data-guida-finta />' },
}));
vi.mock('@/components/portale/segnalazioni/FinestraNuovaSegnalazione.vue', () => ({
    default: { name: 'FinestraNuovaSegnalazione', props: ['open', 'nuova'], emits: ['update:open'], template: '<div data-finestra-finta />' },
}));
vi.mock('vue-select', () => ({
    default: {
        name: 'VSelect',
        props: ['modelValue', 'options', 'label', 'reduce', 'searchable', 'clearable', 'filterable', 'placeholder', 'getOptionLabel', 'appendToBody'],
        emits: ['update:modelValue', 'option:selected', 'search'],
        methods: {
            scegli(indice: number) {
                const opzione = (this as any).options[indice];
                (this as any).$emit('option:selected', opzione);
                (this as any).$emit('update:modelValue', (this as any).reduce ? (this as any).reduce(opzione) : opzione);
            },
        },
        template: '<div class="v-select-finto" />',
    },
}));

const rotta = vi.fn((nome?: string) => (nome === undefined ? { has: () => true, current: () => false } : `/${nome}`));
(globalThis as Record<string, unknown>).route = rotta;
(globalThis as Record<string, unknown>).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Elenco = (await import('./Elenco.vue')).default;

const monta = (props: PaginaSegnalazioni) => mount(Elenco, { props: props as never, global: { mocks: { route: rotta } } });
const VISITA = { preserveScroll: true, preserveState: true, replace: true, only: ['segnalazioni', 'filtri', 'numeri'] };

let visita: ReturnType<typeof vi.spyOn>;
beforeEach(() => {
    visita = vi.spyOn(router, 'get').mockImplementation(() => undefined as never);
    rotta.mockClear();
});
afterEach(() => {
    vi.useRealTimers();
    visita.mockRestore();
});

describe('la testa', () => {
    test('il titolo nascosto, le linguette con il numero, «Nuova segnalazione» nera, «Guida»; il telaio con il palazzo', async () => {
        const pagina = elencoDelleSegnalazioni('con_assemblea');
        const w = monta(pagina);
        expect(w.find('[data-head]').attributes('data-titolo')).toBe('portale.segnalazioni.titolo');
        expect(w.find('[data-riga="intestazione"] h1').text()).toBe('portale.segnalazioni.titolo');
        const linguette = w.findAll('[data-schede] [data-stato]');
        expect(linguette.map((l) => l.attributes('data-stato'))).toEqual(['tue', 'palazzo']);
        expect(linguette[0].text()).toContain(String(pagina.numeri.tue));
        const nuova = w.find('button[data-azione="nuova"]');
        expect(nuova.text()).toBe('portale.segnalazioni.nuova');
        expect(nuova.classes()).toEqual(expect.arrayContaining(['bg-neutral-950', 'sm:h-[30px]']));
        expect(w.findComponent({ name: 'MenuDelPalazzo' }).exists()).toBe(false);
        expect(w.findComponent({ name: 'PortaleLayout' }).props('nomePalazzo')).toBe('Condominio Via Roma 12');
        await w.find('[data-azione="guida"]').trigger('click');
        expect(w.findComponent({ name: 'GuidaDelleSegnalazioni' }).props('open')).toBe(true);
    });

    test('«Nuova segnalazione» apre la finestra; con `apri_la_nuova` è già aperta; senza `nuova` né pulsante né finestra', async () => {
        const w = monta(elencoDelleSegnalazioni('con_assemblea'));
        const finestra = () => w.findComponent({ name: 'FinestraNuovaSegnalazione' });
        expect(finestra().props('open')).toBe(false);
        await w.find('[data-azione="nuova"]').trigger('click');
        expect(finestra().props('open')).toBe(true);
        expect(monta(elencoDelleSegnalazioni('con_assemblea', { apriLaNuova: true })).findComponent({ name: 'FinestraNuovaSegnalazione' }).props('open')).toBe(true);
        const senza = monta(elencoDelleSegnalazioni('spenta'));
        expect(senza.find('[data-azione="nuova"]').exists()).toBe(false);
        expect(senza.findComponent({ name: 'FinestraNuovaSegnalazione' }).exists()).toBe(false);
    });

    test('con più palazzi il menu del palazzo, come nella Casa, prima di «Nuova segnalazione»: una visita con il solo palazzo', () => {
        const w = monta(elencoDelleSegnalazioni('due_palazzi'));
        const menu = w.findComponent({ name: 'MenuDelPalazzo' });
        expect(menu.props('scelto')).toBe(w.props('scelto'));
        const testa = w.find('[data-riga="testa"]').html();
        expect(testa.indexOf('data-azione="scegli-palazzo"')).toBeLessThan(testa.indexOf('data-azione="nuova"'));
        menu.vm.$emit('scelto', 2);
        expect(visita).toHaveBeenCalledWith('/user.segnalazioni.index', { condominio: 2 }, expect.objectContaining({ preserveScroll: true }));
    });
});

describe('le caselle, la barra e le linguette', () => {
    test('quattro caselle con i numeri del server; si apre su «Tutte», accesa senza la X', () => {
        const pagina = { ...elencoDelleSegnalazioni('con_assemblea'), numeri: { tue: 4, palazzo: 0, tutte: 4, aperte: 2, in_lavorazione: 1, risolte: 1 } };
        const caselle = monta(pagina).findAll('[data-card-filtro]');
        expect(caselle.map((c) => c.attributes('data-card-filtro'))).toEqual(['tutte', 'aperte', 'in_lavorazione', 'risolte']);
        expect(caselle.map((c) => c.text())).toEqual([
            'portale.segnalazioni.caselle.tutte4',
            'portale.segnalazioni.caselle.aperte2',
            'portale.segnalazioni.caselle.in_lavorazione1',
            'portale.segnalazioni.caselle.risolte1',
        ]);
        expect(caselle.map((c) => c.attributes('aria-pressed'))).toEqual(['true', 'false', 'false', 'false']);
        expect(caselle[0].find('svg').exists()).toBe(false);
    });

    test('una casella, la linguetta e l\'ordine sono visite che tengono il resto; la casella accesa torna a «Tutte»', async () => {
        const w = monta(elencoDelleSegnalazioni('con_assemblea'));
        await w.find('[data-card-filtro="in_lavorazione"]').trigger('click');
        expect(visita).toHaveBeenLastCalledWith('/user.segnalazioni.index', { condominio: 6, scheda: 'tue', stato: 'in_lavorazione' }, VISITA);
        await w.find('[data-schede] [data-stato="palazzo"]').trigger('click');
        expect(visita).toHaveBeenLastCalledWith('/user.segnalazioni.index', { condominio: 6, scheda: 'palazzo', stato: 'tutte' }, VISITA);
        w.findAllComponents({ name: 'MenuFiltroSelect' })[0].vm.$emit('update:modelValue', 'vecchie');
        expect(visita).toHaveBeenLastCalledWith('/user.segnalazioni.index', { condominio: 6, scheda: 'tue', stato: 'tutte', ordine: 'vecchie' }, VISITA);

        const risolte = monta(elencoDelleSegnalazioni('con_assemblea', { stato: 'risolte' }));
        await risolte.find('[data-card-filtro="risolte"]').trigger('click');
        expect(visita).toHaveBeenLastCalledWith('/user.segnalazioni.index', { condominio: 6, scheda: 'tue', stato: 'tutte' }, VISITA);
    });

    test('la ricerca parte 300 ms dopo l\'ultima lettera, una volta sola', async () => {
        vi.useFakeTimers();
        const w = monta(elencoDelleSegnalazioni('con_assemblea'));
        const campo = w.find('input[data-campo="cerca"]');
        expect(campo.attributes('placeholder')).toBe('portale.segnalazioni.cerca_elenco');
        await campo.setValue('por');
        await campo.setValue('portone');
        vi.advanceTimersByTime(299);
        expect(visita).not.toHaveBeenCalled();
        vi.advanceTimersByTime(1);
        expect(visita).toHaveBeenCalledTimes(1);
        expect(visita).toHaveBeenCalledWith('/user.segnalazioni.index', { condominio: 6, scheda: 'tue', stato: 'tutte', cerca: 'portone' }, VISITA);
    });
});

describe('le schede', () => {
    test('una scheda per riga, nell\'ordine del server, con il collegamento alla segnalazione e i tre passi nel piede', () => {
        const pagina = elencoDelleSegnalazioni('con_assemblea');
        const w = monta(pagina);
        const schede = w.findAll('[data-segnalazione]');
        expect(schede.map((s) => Number(s.attributes('data-segnalazione')))).toEqual(pagina.segnalazioni.map((s) => s.id));
        expect(schede[0].find('a[data-campo="titolo"]').attributes('href')).toBe(pagina.segnalazioni[0].href);
        expect(schede[0].findAll('[data-passo]').map((p) => p.attributes('data-passo'))).toEqual(['inviata', 'presa_in_carico', 'risolta']);
        // Al telefono il piede è aperto (scelta 10): niente «Dettagli».
        expect(w.find('[data-azione="dettagli"]').exists()).toBe(false);
    });

    test('vuota: la frase della casella con «Mostra tutte»; della ricerca; della linguetta senza pulsante', async () => {
        const aperte = monta({ ...elencoDelleSegnalazioni('con_assemblea', { stato: 'aperte' }), segnalazioni: [] });
        // Lo stesso vuoto delle altre pagine (`VuotoNellaScheda`, 1532): il titolo e, sotto, la frase della casella.
        expect(aperte.find('[data-stato-vuoto] [data-campo="titolo"]').text()).toBe('portale.segnalazioni.vuoto.titolo_tue');
        expect(aperte.find('[data-stato-vuoto] [data-campo="testo"]').text()).toBe('portale.segnalazioni.vuoto.aperte');
        expect(aperte.find('[data-stato-vuoto] .border-dashed').exists()).toBe(true);
        await aperte.find('[data-azione="mostra-tutte"]').trigger('click');
        expect(visita).toHaveBeenLastCalledWith('/user.segnalazioni.index', { condominio: 6, scheda: 'tue', stato: 'tutte' }, VISITA);

        const cerca = monta({ ...elencoDelleSegnalazioni('con_assemblea', { cerca: 'zzz' }), segnalazioni: [] });
        // La ricerca dice tutto nel titolo.
        expect(cerca.find('[data-stato-vuoto] [data-campo="titolo"]').text()).toBe('portale.segnalazioni.vuoto.cerca {"cerca":"zzz"}');
        expect(cerca.find('[data-stato-vuoto] [data-campo="testo"]').exists()).toBe(false);

        const palazzo = monta({ ...elencoDelleSegnalazioni('con_assemblea', { scheda: 'palazzo' }), segnalazioni: [] });
        expect(palazzo.find('[data-stato-vuoto] [data-campo="testo"]').text()).toBe('portale.segnalazioni.vuoto.palazzo');
        expect(palazzo.find('[data-azione="mostra-tutte"]').exists()).toBe(false);
    });
});

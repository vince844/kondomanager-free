// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * Le assemblee del portale nella forma degli elenchi (tappa 15, bozza approvata): `resources/js/pages/portale/assemblee/Elenco.vue`.
 *
 * - La testa: «Guida» nera e, con più palazzi, il menu del palazzo; il titolo solo per chi legge lo schermo.
 * - Le caselle «In arrivo · Chiuse · Tutte» con i numeri del server; si apre su «Tutte», accesa senza la X; un clic sulla casella accesa torna
 *   a «Tutte»; ogni scelta è una visita parziale.
 * - La ricerca (pausa 300 ms) e l'ordine; senza i parametri di serie.
 * - Le in arrivo in testa, poi le altre divise per anno, con l'anno come etichetta; il vuoto della casella, della ricerca e della pagina.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { router } from '@inertiajs/core';
import { elencoDelCaso } from '@/lib/portale/casiDiProva';
import type { PaginaAssemblee } from '@/types/portale';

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
    usePage: () => ({ props: { auth: { user: { id: 1, name: 'Mario Rossi', email: 'mario.rossi@example.it', roles: ['utente'], permissions: [] } }, errors: {} }, url: '/user/assemblee' }),
}));
vi.mock('@/layouts/PortaleLayout.vue', () => ({
    default: { name: 'PortaleLayout', props: ['conteggi', 'nomePalazzo'], template: '<div data-layout><slot /></div>' },
}));
vi.mock('@/components/portale/assemblee/GuidaDelleAssemblee.vue', () => ({
    default: { name: 'GuidaDelleAssemblee', props: ['open'], emits: ['update:open'], template: '<div data-guida-finta />' },
}));

const rotta = vi.fn((nome?: string) => (nome === undefined ? { has: () => true, current: () => false } : `/${nome}`));
(globalThis as Record<string, unknown>).route = rotta;
(globalThis as Record<string, unknown>).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Elenco = (await import('./Elenco.vue')).default;

const monta = (props: PaginaAssemblee) => mount(Elenco, { props: props as never, global: { mocks: { route: rotta } } });
const VISITA = { preserveScroll: true, preserveState: true, replace: true, only: ['filtri', 'numeri', 'in_arrivo', 'anni'] };

let visita: ReturnType<typeof vi.spyOn>;
beforeEach(() => {
    visita = vi.spyOn(router, 'get').mockImplementation(() => undefined as never);
    rotta.mockClear();
});
afterEach(() => {
    vi.useRealTimers();
    visita.mockRestore();
});

/** La pagina di un caso con i filtri e i numeri scelti. */
function pagina(cambi: Partial<PaginaAssemblee> = {}, scelto?: number): PaginaAssemblee {
    return { ...elencoDelCaso('con_assemblea', scelto), ...cambi };
}

describe('la testa', () => {
    test('il titolo nascosto, «Guida» nera, il telaio con il palazzo; senza il menu con un palazzo solo', async () => {
        const w = monta(pagina());
        expect(w.find('[data-head]').attributes('data-titolo')).toBe('portale.assemblee.titolo');
        expect(w.find('[data-riga="intestazione"] h1').text()).toBe('portale.assemblee.titolo');
        expect(w.find('[data-riga="intestazione"] .sr-only').exists()).toBe(true);
        const guida = w.find('button[data-azione="guida"]');
        expect(guida.classes()).toEqual(expect.arrayContaining(['bg-neutral-950', 'sm:h-[30px]']));
        expect(w.findComponent({ name: 'MenuDelPalazzo' }).exists()).toBe(false);
        expect(w.findComponent({ name: 'PortaleLayout' }).props('nomePalazzo')).toBe('Condominio Via Roma 12');
        await guida.trigger('click');
        expect(w.findComponent({ name: 'GuidaDelleAssemblee' }).props('open')).toBe(true);
    });

    test('con più palazzi il menu del palazzo, prima di «Guida»: una visita con il solo palazzo', () => {
        const due = elencoDelCaso('due_palazzi');
        const w = monta(due);
        const menu = w.findComponent({ name: 'MenuDelPalazzo' });
        expect(menu.exists()).toBe(true);
        const testa = w.find('[data-riga="intestazione"]').html();
        expect(testa.indexOf('data-azione="scegli-palazzo"')).toBeLessThan(testa.indexOf('data-azione="guida"'));
        menu.vm.$emit('scelto', 2);
        expect(visita).toHaveBeenCalledWith('/user.assemblee.index', { condominio: 2 }, expect.objectContaining({ preserveScroll: true }));
    });
});

describe('le caselle e la barra', () => {
    test('tre caselle con i numeri del server; si apre su «Tutte», accesa senza la X', () => {
        const caselle = monta(pagina()).findAll('[data-card-filtro]');
        expect(caselle.map((c) => c.attributes('data-card-filtro'))).toEqual(['in_arrivo', 'chiuse', 'tutte']);
        expect(caselle.map((c) => c.text())).toEqual(['portale.assemblee.caselle.in_arrivo1', 'portale.assemblee.caselle.chiuse3', 'portale.assemblee.caselle.tutte4']);
        expect(caselle.map((c) => c.attributes('aria-pressed'))).toEqual(['false', 'false', 'true']);
        expect(caselle[2].find('svg').exists()).toBe(false);
    });

    test('una casella è una visita che tiene il resto; la casella accesa torna a «Tutte»; i parametri di serie non ci sono', async () => {
        const w = monta(pagina());
        await w.find('[data-card-filtro="in_arrivo"]').trigger('click');
        expect(visita).toHaveBeenLastCalledWith('/user.assemblee.index', { condominio: 6, filtro: 'in_arrivo' }, VISITA);
        w.findAllComponents({ name: 'MenuFiltroSelect' })[0].vm.$emit('update:modelValue', 'vecchie');
        expect(visita).toHaveBeenLastCalledWith('/user.assemblee.index', { condominio: 6, ordine: 'vecchie' }, VISITA);

        const chiuse = monta(pagina({ filtri: { filtro: 'chiuse', cerca: '', ordine: 'recenti' } }));
        await chiuse.find('[data-card-filtro="chiuse"]').trigger('click');
        expect(visita).toHaveBeenLastCalledWith('/user.assemblee.index', { condominio: 6 }, VISITA);
    });

    test('la ricerca parte 300 ms dopo l\'ultima lettera, una volta sola', async () => {
        vi.useFakeTimers();
        const w = monta(pagina());
        const campo = w.find('input[data-campo="cerca"]');
        expect(campo.attributes('placeholder')).toBe('portale.assemblee.cerca_elenco');
        await campo.setValue('te');
        await campo.setValue('tetto');
        vi.advanceTimersByTime(299);
        expect(visita).not.toHaveBeenCalled();
        vi.advanceTimersByTime(1);
        expect(visita).toHaveBeenCalledTimes(1);
        expect(visita).toHaveBeenCalledWith('/user.assemblee.index', { condominio: 6, cerca: 'tetto' }, VISITA);
    });
});

describe('le schede', () => {
    test('in testa quella in arrivo, aperta; poi le altre divise per anno, con l\'anno come etichetta, nell\'ordine del server', () => {
        const p = pagina();
        const w = monta(p);
        expect(w.findAll('[data-in-arrivo]').map((s) => Number(s.attributes('data-assemblea')))).toEqual(p.in_arrivo.map((x) => x.id));
        expect(w.findAll('[data-anno]').map((e) => e.attributes('data-anno'))).toEqual(['2026', '2025']);
        const ordine = w.findAll('[data-assemblea]').map((s) => Number(s.attributes('data-assemblea')));
        expect(ordine).toEqual([...p.in_arrivo.map((x) => x.id), ...p.anni.flatMap((a) => a.assemblee.map((x) => x.id))]);
        // L'etichetta dell'anno sta prima delle sue schede e dopo l'in arrivo.
        const html = w.find('[data-riga="elenco"]').html();
        expect(html.indexOf('data-in-arrivo')).toBeLessThan(html.indexOf('data-anno="2026"'));
        expect(html.indexOf('data-anno="2026"')).toBeLessThan(html.indexOf('data-anno="2025"'));
        // Le altre: il piede chiuso al telefono; l'in arrivo no.
        expect(w.findAll('[data-azione="dettagli"]').length).toBe(p.anni.flatMap((a) => a.assemblee).length);
    });

    test('con la casella «Chiuse» non c\'è l\'in arrivo; con «In arrivo» non ci sono gli anni', () => {
        const chiuse = monta(pagina({ in_arrivo: [], filtri: { filtro: 'chiuse', cerca: '', ordine: 'recenti' } }));
        expect(chiuse.find('[data-in-arrivo]').exists()).toBe(false);
        expect(chiuse.find('[data-anno]').exists()).toBe(true);
        const inArrivo = monta(pagina({ anni: [], filtri: { filtro: 'in_arrivo', cerca: '', ordine: 'recenti' } }));
        expect(inArrivo.find('[data-in-arrivo]').exists()).toBe(true);
        expect(inArrivo.find('[data-anno]').exists()).toBe(false);
    });

    test('un anno senza assemblee non mostra l\'etichetta', () => {
        const p = pagina();
        const w = monta({ ...p, anni: [{ anno: '2024', assemblee: [] }, ...p.anni] });
        expect(w.findAll('[data-anno]').map((e) => e.attributes('data-anno'))).toEqual(['2026', '2025']);
    });
});

describe('il vuoto', () => {
    test('una casella vuota ha le sue parole e «Mostra tutte»; la ricerca senza risultati ha «Togli la ricerca»; la pagina vuota solo icona, titolo e frase', async () => {
        const chiuse = monta(pagina({ in_arrivo: [], anni: [], numeri: { in_arrivo: 1, chiuse: 0, tutte: 1 }, filtri: { filtro: 'chiuse', cerca: '', ordine: 'recenti' } }));
        expect(chiuse.find('[data-vuoto] [data-campo="titolo"]').text()).toBe('portale.assemblee.vuoti.chiuse_titolo');
        expect(chiuse.find('[data-vuoto] [data-campo="testo"]').text()).toBe('portale.assemblee.vuoti.chiuse_testo');
        expect(chiuse.find('[data-vuoto] .border-dashed').exists()).toBe(true);
        await chiuse.find('[data-azione="vuoto"]').trigger('click');
        expect(visita).toHaveBeenLastCalledWith('/user.assemblee.index', { condominio: 6 }, VISITA);

        const cerca = monta(pagina({ in_arrivo: [], anni: [], filtri: { filtro: 'tutte', cerca: 'zzz', ordine: 'recenti' } }));
        expect(cerca.find('[data-vuoto] [data-campo="titolo"]').text()).toBe('portale.assemblee.vuoti.cerca_titolo {"cerca":"zzz"}');
        await cerca.find('[data-azione="vuoto"]').trigger('click');
        expect(visita).toHaveBeenLastCalledWith('/user.assemblee.index', { condominio: 6 }, VISITA);

        const vuota = monta(pagina({ in_arrivo: [], anni: [], numeri: { in_arrivo: 0, chiuse: 0, tutte: 0 } }));
        expect(vuota.find('[data-vuoto] [data-campo="titolo"]').text()).toBe('portale.assemblee.vuoto_titolo');
        // «Il tuo condominio», come la bacheca, l'agenda e i documenti: la frase non prende il nome del palazzo (tappa 16).
        expect(vuota.find('[data-vuoto] [data-campo="testo"]').text()).toBe('portale.assemblee.vuoti.tutte_testo');
        const senzaPalazzo = monta(pagina({ palazzo: null, in_arrivo: [], anni: [], numeri: { in_arrivo: 0, chiuse: 0, tutte: 0 } }));
        expect(senzaPalazzo.find('[data-vuoto] [data-campo="testo"]').text()).toBe('portale.assemblee.vuoti.tutte_testo');
        expect(vuota.find('[data-azione="vuoto"]').exists()).toBe(false);
        // Le caselle e la ricerca ci sono anche senza assemblee.
        expect(vuota.findAll('[data-card-filtro]').length).toBe(3);
        expect(vuota.find('input[data-campo="cerca"]').exists()).toBe(true);
    });
});

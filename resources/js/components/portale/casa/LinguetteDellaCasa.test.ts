// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * La scheda della Casa con le quattro linguette (tappa 14, decisione 1521, Casa G): `LinguetteDellaCasa.vue`.
 *
 * - Riceve `numeri` (`NumeriDelleLinguette`) e la linguetta aperta (`v-model:aperta`); il contenuto di ogni pannello è uno slot con il suo nome.
 * - La barra è quella della dashboard dello studio: `role="tablist"` con la direttiva `v-sfuma-ai-bordi`, ogni linguetta un `button`
 *   `role="tab"` con `aria-selected`, bordo in basso di 2 px, testo di 13,5 px, grassetto se aperta; la larghezza è quella del grassetto.
 * - Il numero: nel badge nero del menu (`CLASSE_FORMA_DEL_NUMERO`, `classiDelNumero`, decisione 1543), grigio chiaro quando è zero; prima era
 *   in azzurro solo per la bacheca con qualcosa da leggere, gli altri `opacity-70`, lo zero
 *   `opacity-40`. Chi non vede lo schermo sente il numero per intero («3 da leggere o da confermare»).
 * - Le frecce, «Inizio» e «Fine» passano da una linguetta all'altra e la aprono; solo la linguetta aperta si raggiunge con il tasto Tab.
 */

import { describe, expect, test, vi } from 'vitest';
import { h } from 'vue';
import { mount } from '@vue/test-utils';

const sfuma = vi.hoisted(() => ({ montate: [] as HTMLElement[] }));
vi.mock('@/lib/sfumaAiBordi', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/sfumaAiBordi')>()),
    vSfumaAiBordi: { mounted: (el: HTMLElement) => sfuma.montate.push(el) },
}));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => chiave,
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) => `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
}));

const LinguetteDellaCasa = (await import('./LinguetteDellaCasa.vue')).default;
const { CLASSE_FORMA_DEL_NUMERO, classiDelNumero } = await import('@/lib/portale/casa');

type Numeri = { bacheca: number | null; segnalazioni: number | null; agenda: number | null; documenti: number | null };

function monta(numeri: Numeri, aperta: string | null = 'bacheca') {
    const w = mount(LinguetteDellaCasa, {
        attachTo: document.body,
        props: {
            numeri,
            aperta,
            'onUpdate:aperta': (valore: string | null) => w.setProps({ aperta: valore } as never),
        } as never,
        slots: {
            bacheca: () => h('p', { 'data-contenuto': 'bacheca' }, 'righe della bacheca'),
            segnalazioni: () => h('p', { 'data-contenuto': 'segnalazioni' }, 'righe delle segnalazioni'),
            agenda: () => h('p', { 'data-contenuto': 'agenda' }, 'date'),
            documenti: () => h('p', { 'data-contenuto': 'documenti' }, 'documenti'),
        },
    });

    return w;
}

const TUTTI: Numeri = { bacheca: 3, segnalazioni: 2, agenda: 6, documenti: 0 };
const voci = (w: ReturnType<typeof monta>) => w.findAll('[role="tab"]');
const aperta = (w: ReturnType<typeof monta>) => w.find('[role="tab"][aria-selected="true"]').attributes('data-linguetta');

describe('la barra delle linguette', () => {
    test('è una barra di schede con la sfumatura ai bordi, che scorre di lato senza la barra di scorrimento', () => {
        sfuma.montate = [];
        const w = monta(TUTTI);
        const barra = w.find('[role="tablist"]');

        expect(barra.element.tagName).toBe('NAV');
        expect(barra.attributes('aria-label')).toBe('portale.casa.linguette.etichetta');
        expect(sfuma.montate).toContain(barra.element);
        expect(barra.classes()).toEqual(expect.arrayContaining(['overflow-x-auto', 'min-w-0', 'flex-1', '[scrollbar-width:none]']));
        // Il bordo in basso è della testa, che tiene anche i pulsanti della linguetta aperta (decisione 1531).
        expect(barra.element.parentElement!.classList.contains('border-b')).toBe(true);
        w.unmount();
    });

    test('ogni linguetta: un pulsante con l\'icona di 16 px, il nome largo quanto il grassetto, il numero; 13,5 px e il bordo in basso di 2 px', () => {
        const w = monta(TUTTI);

        expect(voci(w).map((v) => v.attributes('data-linguetta'))).toEqual(['bacheca', 'segnalazioni', 'agenda', 'documenti']);
        for (const voce of voci(w)) {
            expect(voce.element.tagName).toBe('BUTTON');
            expect(voce.attributes('type')).toBe('button');
            expect(voce.classes()).toEqual(expect.arrayContaining(['h-12', 'shrink-0', 'border-b-2', 'text-[13.5px]', 'whitespace-nowrap']));
            expect(voce.find('svg').classes()).toContain('size-4');
            expect(voce.find('[data-testo]').classes()).toContain('after:content-[attr(data-testo)]');
        }
        expect(voci(w)[0].classes()).toEqual(expect.arrayContaining(['border-foreground', 'font-semibold', 'text-foreground']));
        expect(voci(w)[1].classes()).toEqual(expect.arrayContaining(['border-transparent', 'font-medium', 'text-muted-foreground']));
        w.unmount();
    });

    test('la linguetta aperta è la sola con aria-selected e la sola che il tasto Tab raggiunge; ogni pannello dice da chi dipende', () => {
        const w = monta(TUTTI, 'agenda');
        const scelta = w.find('[data-linguetta="agenda"]');
        const pannello = w.find('[role="tabpanel"][data-pannello="agenda"]');

        expect(voci(w).map((v) => v.attributes('aria-selected'))).toEqual(['false', 'false', 'true', 'false']);
        expect(voci(w).map((v) => v.attributes('tabindex'))).toEqual(['-1', '-1', '0', '-1']);
        expect(pannello.attributes('aria-labelledby')).toBe(scelta.attributes('id'));
        expect(scelta.attributes('aria-controls')).toBe(pannello.attributes('id'));
        expect(pannello.find('[data-contenuto="agenda"]').exists()).toBe(true);
        expect(pannello.attributes('inert')).toBeUndefined();
        expect(pannello.classes()).not.toContain('invisible');
        w.unmount();
    });

    test('i quattro pannelli nella stessa cella: la scheda è alta quanto il più alto e cambiando linguetta non salta (decisione 1531)', () => {
        const w = monta(TUTTI, 'agenda');
        const pannelli = w.findAll('[role="tabpanel"]');

        expect(pannelli.map((p) => p.attributes('data-pannello'))).toEqual(['bacheca', 'segnalazioni', 'agenda', 'documenti']);
        expect([...pannelli[0].element.parentElement!.classList]).toEqual(['grid']);
        for (const p of pannelli) {
            const chiuso = p.attributes('data-pannello') !== 'agenda';
            expect(p.classes()).toContain('[grid-area:1/1]');
            expect(p.classes().includes('invisible'), p.attributes('data-pannello')).toBe(chiuso);
            // L'attributo c'è o manca: `inert="false"` renderebbe inerte anche il pannello aperto.
            expect(p.attributes('inert'), p.attributes('data-pannello')).toBe(chiuso ? '' : undefined);
            expect(p.attributes('aria-hidden'), p.attributes('data-pannello')).toBe(chiuso ? 'true' : undefined);
        }
        w.unmount();
    });

    test('i pulsanti della linguetta aperta stanno in alto, accanto alle linguette (slot `azioni`, decisione 1531)', async () => {
        const w = mount(LinguetteDellaCasa, {
            props: { numeri: TUTTI, aperta: 'bacheca' } as never,
            slots: {
                bacheca: () => h('p', 'righe'),
                azioni: ({ aperta }: { aperta: string }) => h('a', { 'data-pulsante': aperta }, 'Vedi tutte'),
            },
        });
        const testa = w.find('[data-testa-linguette]');

        expect(testa.find('[role="tablist"]').exists()).toBe(true);
        expect(testa.find('[data-azioni-linguetta] [data-pulsante="bacheca"]').exists()).toBe(true);
        expect(testa.classes()).toEqual(expect.arrayContaining(['flex', 'flex-col', 'sm:flex-row', 'border-b']));
        expect(monta(TUTTI).find('[data-azioni-linguetta]').exists()).toBe(false);
    });

    test('un tocco apre la linguetta e il suo pannello', async () => {
        const w = monta(TUTTI);

        await w.find('[data-linguetta="documenti"]').trigger('click');

        expect(w.emitted('update:aperta')!.at(-1)).toEqual(['documenti']);
        expect(aperta(w)).toBe('documenti');
        expect(w.find('[data-pannello="documenti"]').attributes('inert')).toBeUndefined();
        expect(w.find('[data-pannello="bacheca"]').attributes('inert')).toBe('');
        w.unmount();
    });

    test('con la tastiera: le frecce girano in tondo, «Inizio» e «Fine» vanno ai capi, e la linguetta presa ha il fuoco', async () => {
        const w = monta(TUTTI);
        const premi = async (tasto: string) => {
            await w.find('[role="tab"][aria-selected="true"]').trigger('keydown', { key: tasto });
            await w.vm.$nextTick();
            await w.vm.$nextTick();
        };

        await premi('ArrowRight');
        expect(aperta(w)).toBe('segnalazioni');
        expect(document.activeElement?.getAttribute('data-linguetta')).toBe('segnalazioni');
        await premi('End');
        expect(aperta(w)).toBe('documenti');
        await premi('ArrowRight');
        expect(aperta(w)).toBe('bacheca');
        await premi('ArrowLeft');
        expect(aperta(w)).toBe('documenti');
        await premi('Home');
        expect(aperta(w)).toBe('bacheca');
        await premi('a');
        expect(aperta(w)).toBe('bacheca');
        w.unmount();
    });

    test('senza permesso la linguetta non c\'è; le frecce saltano quella che manca', async () => {
        const w = monta({ bacheca: null, segnalazioni: 1, agenda: null, documenti: 4 }, 'segnalazioni');

        expect(voci(w).map((v) => v.attributes('data-linguetta'))).toEqual(['segnalazioni', 'documenti']);
        await w.find('[data-linguetta="segnalazioni"]').trigger('keydown', { key: 'ArrowRight' });
        expect(aperta(w)).toBe('documenti');
        w.unmount();
    });
});

describe('il numero di ogni linguetta', () => {
    const numero = (w: ReturnType<typeof monta>, chiave: string) => w.find(`[data-linguetta="${chiave}"] [data-numero]`);

    test('ogni numero ha la forma e il nero del numero del menu; lo zero è grigio chiaro (decisione 1543)', () => {
        const w = monta(TUTTI);
        const forma = CLASSE_FORMA_DEL_NUMERO.split(' ');

        expect(numero(w, 'bacheca').attributes('data-evidenza')).toBeDefined();
        expect(numero(w, 'segnalazioni').attributes('data-evidenza')).toBeUndefined();
        for (const chiave of ['bacheca', 'segnalazioni', 'agenda'] as const) {
            expect(numero(w, chiave).classes()).toEqual([...forma, ...classiDelNumero(1).split(' ')]);
        }
        expect(numero(w, 'documenti').classes()).toEqual([...forma, ...classiDelNumero(0).split(' ')]);
        w.unmount();

        const zero = monta({ ...TUTTI, bacheca: 0 });
        expect(numero(zero, 'bacheca').classes()).toEqual([...forma, ...classiDelNumero(0).split(' ')]);
        zero.unmount();
    });

    test('il numero è quello ricevuto, scritto all\'italiana; chi non vede lo schermo lo sente per intero', () => {
        const w = monta({ bacheca: 1234, segnalazioni: 2, agenda: 6, documenti: 0 });

        expect(numero(w, 'bacheca').text()).toBe('1.234');
        expect(numero(w, 'agenda').text()).toBe('6');
        expect(numero(w, 'agenda').attributes('aria-hidden')).toBe('true');
        expect(w.find('[data-linguetta="agenda"] .sr-only').text()).toBe('portale.casa.linguette.quante.agenda#6 {"count":"6"}');
        expect(numero(w, 'agenda').attributes('title')).toBe('portale.casa.linguette.quante.agenda#6 {"count":"6"}');
        expect(w.find('[data-linguetta="bacheca"] .sr-only').text()).toBe('portale.casa.linguette.quante.bacheca#1234 {"count":"1.234"}');
        w.unmount();
    });

    test('nessuna classe viola, indaco, porpora o fucsia (decisione 1515)', () => {
        const w = monta(TUTTI);

        expect(w.html()).not.toMatch(/\b(?:violet|indigo|purple|fuchsia)-/);
        w.unmount();
    });
});

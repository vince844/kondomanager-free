// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Riporta a 1000» nella pagina dei millesimi (Coda 1016, decisione 1275): il pulsante accanto a «Incolla da un foglio», per ogni tabella. Cambia i valori
 * nella griglia e **non salva da solo**: si salvano con «Salva quote», come ogni altra modifica. Il totale fa sempre 1000 esatti con i decimali della
 * tabella, e il resto va a chi ha il resto più grande. Con il totale a zero, o già a 1000, il pulsante è spento e il suggerimento dice perché.
 *
 * Il caso: Box A 12.50 e Box C 17.50 diventano 416.67 e 583.33. Un terzo, un terzo, un terzo: 333.34, 333.33, 333.33.
 *
 * Che cosa non copre: la regola in sé, provata in `lib/gestionale/tabelle/tabellaConAlcuneUnita.test.ts` sugli stessi casi del server; il tema scuro.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { nextTick } from 'vue';

const permessi = { valore: ['Modifica condomini'] as string[] };

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    usePage: () => ({ props: { auth: { user: { roles: ['amministratore'], permissions: permessi.valore } } } }),
}));

(globalThis as unknown as { route: unknown }).route = (name: string) => `/${name}`;

const QuoteList = (await import('./QuoteList.vue')).default;

const immobile = (i: number) => ({ id: i, nome: `Box ${i}`, interno: String(i), piano: '1', superficie: 20, palazzina: null, scala: null, particella_catasto: null, subalterno_catasto: null });

/** Le unità della tabella con i valori dati; due unità in più nel condominio, non ancora nella tabella. */
function monta(valori: (string | null)[], decimali = 2) {
    return mount(QuoteList, {
        props: {
            condominio: { id: 28, nome: 'Via Roma 12' } as never,
            tabella: { id: 74, condominio_id: 28, nome: 'Box A e C', tipo: 'standard', quota: 'millesimi', attiva: true, numero_decimali: decimali } as never,
            millesimi: valori.map((v, i) => ({ id: i + 1, immobile: immobile(i + 1), valore: v, coefficienti: null })) as never,
            immobili: [...valori.map((_, i) => immobile(i + 1)), immobile(90)] as never,
        },
        global: {
            mocks: { route: (name: string) => `/${name}` },
            stubs: {
                GestionaleLayout: { template: '<div><slot /></div>' },
                PageHeaderGuide: { template: '<div />' },
                Link: { template: '<a><slot /></a>' },
                'v-select': true,
                // Il suggerimento sta sempre nell'albero, per leggerlo anche col pulsante spento.
                TooltipProvider: { template: '<div><slot /></div>' }, Tooltip: { template: '<div><slot /></div>' },
                TooltipTrigger: { template: '<div><slot /></div>' }, TooltipContent: { template: '<div><slot /></div>' },
            },
        },
    });
}

afterEach(() => {
    permessi.valore = ['Modifica condomini'];
});

type Pagina = ReturnType<typeof monta>;
const caselle = (w: Pagina) => w.findAll('input').map((i) => (i.element as HTMLInputElement).value).filter((v) => /^\d/.test(v));
const pulsante = (w: Pagina) => w.find('[data-test="riporta-a-1000"]');
const suggerimento = (w: Pagina) => w.find('[data-test="riporta-suggerimento"]').text();

describe('«Riporta a 1000» nella pagina dei millesimi', () => {
    test('il pulsante c\'è, accanto a «Incolla da un foglio»', () => {
        const w = monta(['12.50', '17.50']);

        expect(pulsante(w).exists()).toBe(true);
        expect(pulsante(w).text()).toContain('Riporta a 1000');
        const testiDeiPulsanti = w.findAll('button').map((b) => b.text());
        expect(testiDeiPulsanti.indexOf('Riporta a 1000')).toBe(testiDeiPulsanti.indexOf('Incolla da un foglio') + 1);
        expect(pulsante(w).attributes('disabled')).toBeUndefined();
    });

    test('Box A 12.50 e Box C 17.50 diventano 416.67 e 583.33, e il totale in fondo è 1000.00', async () => {
        const w = monta(['12.50', '17.50']);
        expect(w.text()).toContain('30.00');

        await pulsante(w).trigger('click');
        await nextTick();

        expect(caselle(w)).toEqual(['416.67', '583.33']);
        expect(w.text()).toContain('1000.00');
    });

    test('un terzo, un terzo, un terzo: 333.34, 333.33, 333.33 (il resto va al primo)', async () => {
        const w = monta(['1.00', '1.00', '1.00']);

        await pulsante(w).trigger('click');
        await nextTick();

        expect(caselle(w)).toEqual(['333.34', '333.33', '333.33']);
    });

    test('con i decimali della tabella: a tre decimali il totale fa 1000.000', async () => {
        const w = monta(['1.000', '2.000', '4.000'], 3);

        await pulsante(w).trigger('click');
        await nextTick();

        expect(caselle(w)).toEqual(['142.857', '285.714', '571.429']);
        expect(w.text()).toContain('1000.000');
    });

    test('una casella vuota o a zero resta com\'è, e non conta', async () => {
        const w = monta(['10', null, '0']);

        await pulsante(w).trigger('click');
        await nextTick();

        expect(caselle(w)).toEqual(['1000.00', '0.00']);
    });

    test('il totale zero: il pulsante è spento, il suggerimento dice perché e un clic non cambia niente', async () => {
        const w = monta(['0', null]);

        expect(pulsante(w).attributes('disabled')).toBeDefined();
        expect(suggerimento(w)).toBe('Il totale è zero: non c\'è niente da riportare a 1000.');
        await pulsante(w).trigger('click');
        expect(caselle(w)).toEqual(['0.00']);
    });

    test('il totale già 1000: il pulsante è spento e lo dice', () => {
        const w = monta(['500.00', '500.00']);

        expect(pulsante(w).attributes('disabled')).toBeDefined();
        expect(suggerimento(w)).toBe('Il totale è già 1000.');
    });

    test('mentre si scrive, il pulsante segue il totale: appena i valori non sommano più 1000, si accende', async () => {
        const w = monta(['500.00', '500.00']);
        expect(pulsante(w).attributes('disabled')).toBeDefined();

        await w.findAll('input').find((i) => (i.element as HTMLInputElement).value === '500.00')!.setValue('450.00');

        expect(pulsante(w).attributes('disabled')).toBeUndefined();
        expect(suggerimento(w)).toContain('Non salva');
    });

    test('non salva da solo: nessuna richiesta parte finché non si preme «Salva quote»', async () => {
        const richieste = vi.spyOn(globalThis, 'fetch' as never).mockImplementation((() => Promise.reject(new Error('non deve partire'))) as never);
        const xhr = vi.spyOn(XMLHttpRequest.prototype, 'send').mockImplementation(() => undefined);
        const w = monta(['12.50', '17.50']);

        await pulsante(w).trigger('click');
        await nextTick();

        expect(richieste).not.toHaveBeenCalled();
        expect(xhr).not.toHaveBeenCalled();
    });

    test('senza decimali la frase accanto al pulsante dice la verità: i valori si arrotondano a interi, le quote possono cambiare', () => {
        const w = monta(['1', '2'], 0);

        expect(suggerimento(w)).toContain('arrotondati a interi');
        expect(suggerimento(w)).toContain('possono cambiare');
        expect(suggerimento(w)).not.toContain('centesimo');
    });

    test('un valore piccolo che andrebbe a zero ferma «Riporta a 1000»: la griglia non cambia e la frase dice quale unità (5997, 4000 e 3 senza decimali)', async () => {
        const w = monta(['5997', '4000', '3'], 0);

        await pulsante(w).trigger('click');
        await nextTick();

        expect(caselle(w)).toEqual(['5997', '4000', '3']);
        expect(w.find('[data-test="riporta-avviso"]').text()).toBe('Con «Riporta a 1000» Box 3 andrebbe a 0 e non pagherebbe niente: aumenta i decimali della tabella o lascia i valori come sono.');
    });

    test('con due decimali gli stessi valori si riportano: 599.70, 400.00 e 0.30, e nessun avviso', async () => {
        const w = monta(['5997.00', '4000.00', '3.00'], 2);

        await pulsante(w).trigger('click');
        await nextTick();

        expect(caselle(w)).toEqual(['599.70', '400.00', '0.30']);
        expect(w.find('[data-test="riporta-avviso"]').exists()).toBe(false);
    });

    test('senza «Modifica condomini» il pulsante non c\'è, come «Salva quote»', () => {
        permessi.valore = [];
        const w = monta(['12.50', '17.50']);

        expect(pulsante(w).exists()).toBe(false);
    });
});

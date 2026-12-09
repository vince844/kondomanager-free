// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Il conto dopo il pagamento» nella modifica di un pagamento (Coda 1010).
 *
 * Il saldo del conto che arriva alla pagina comprende già il pagamento, che è registrato. La scheda lo toglieva di nuovo: il conto a € 45.671,50,
 * con dentro il pagamento di € 2.440,00, risultava a € 43.231,50 «dopo questo pagamento», e un conto a € 1.000,00 a € −1.440,00, in rosso e con la
 * striscia gialla della liquidità. Il salvataggio invece rimette l'uscita di prima e toglie quella nuova (`PagamentoFornitoreService`, la capienza):
 * la scheda ora fa lo stesso conto, e avvisa negli stessi casi.
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    usePage: () => ({
        props: { auth: { user: { roles: ['amministratore'], permissions: [] } } },
    }),
}));

import PagamentoEdit from './PagamentoEdit.vue';

(globalThis as any).route = (name: string) => `/${name}`;

const stubs = {
    GestionaleLayout: { template: '<div><slot /></div>' },
    PageHeaderGuide: { template: '<div><slot /></div>' },
    Head: { template: '<span />' },
    Link: { template: '<a><slot /></a>' },
    'v-select': true,
    MoneyInput: { name: 'MoneyInput', props: ['modelValue'], template: '<input :value="modelValue" />' },
};

/** Il pagamento 318 del condominio di prova: € 2.440,00 senza commissioni, dal conto 11. */
const pagamento = {
    id: 318,
    fornitore: { id: 3, ragione_sociale: 'Idraulica Rossi S.r.l.' },
    conto_corrente: { id: 11, nome: 'Banca Intesa', iban: 'IT60X0542811101000000123456' },
    data_pagamento: '2026-07-15',
    metodo_pagamento: 'bonifico',
    importo_commissione: 0,
    importo_lordo: 244_000,
    importo_ritenuta: 0,
    importo_netto: 244_000,
    bonifico_parlante: false,
};

function render(saldoConto: number, saldoAltroConto = 0) {
    return mount(PagamentoEdit, {
        props: {
            condominio: { id: 1, nome: 'Condominio Demo KM' },
            condomini: [{ id: 1, nome: 'Condominio Demo KM' }],
            esercizio: { id: 4, nome: '2026', stato: 'aperto' },
            fornitori: [pagamento.fornitore],
            banche: [
                { id: 11, cassa_id: 2, nome: 'Banca Intesa', tipo: 'banca', saldo_attuale: saldoConto },
                { id: 12, cassa_id: 3, nome: 'Posta', tipo: 'banca', saldo_attuale: saldoAltroConto },
            ],
            pagamento,
            esercizio_del_pagamento: { nome: 'Esercizio 2026', data_inizio: '2026-01-01', data_fine: '2026-12-31' },
        },
        global: { stubs, mocks: { route: (name: string) => `/${name}` } },
    });
}

const scheda = (wrapper: ReturnType<typeof render>) => (wrapper.vm as any).bankForecast as { attuale_cents: number; post_cents: number; isRed: boolean };
const striscia = 'Liquidità insufficiente sul conto selezionato';

describe('il conto dopo il pagamento, nella modifica', () => {
    test('senza modifiche il conto resta quello di oggi: il pagamento è già nel saldo', async () => {
        const wrapper = render(4_567_150);

        expect(scheda(wrapper)).toEqual({ attuale_cents: 4_567_150, post_cents: 4_567_150, isRed: false });
        expect(wrapper.text()).toContain('Il conto dopo il pagamento');
        expect(wrapper.text()).toContain('Dopo la modifica');
        expect(wrapper.text()).not.toContain('Treasury');
        expect(wrapper.text()).not.toContain('43.231,50');
    });

    test('un conto a € 1.000,00 non va sotto zero solo perché si apre la modifica', () => {
        const wrapper = render(100_000);

        expect(scheda(wrapper)).toEqual({ attuale_cents: 100_000, post_cents: 100_000, isRed: false });
        expect(wrapper.text()).not.toContain(striscia);
        expect(wrapper.text()).not.toContain('il saldo post-pagamento risulta negativo');
    });

    test('una commissione nuova di € 5,00 su un conto a € 3,00: avvisa, come il salvataggio', async () => {
        const wrapper = render(300);
        (wrapper.vm as any).form.importo_commissioni_euro = 5;
        await wrapper.vm.$nextTick();

        expect(scheda(wrapper)).toEqual({ attuale_cents: 300, post_cents: -200, isRed: true });
        expect(wrapper.text()).toContain(striscia);
    });

    test('su un altro conto l\'uscita si toglie per intero', async () => {
        const wrapper = render(4_567_150, 200_000);
        (wrapper.vm as any).form.conto_corrente_id = 12;
        await wrapper.vm.$nextTick();

        expect(scheda(wrapper)).toEqual({ attuale_cents: 200_000, post_cents: -44_000, isRed: true });
        expect(wrapper.text()).toContain(striscia);
    });

    test('un conto già sotto zero senza modifiche: la cifra è rossa, l\'avviso no', () => {
        const wrapper = render(-50_000);

        expect(scheda(wrapper)).toEqual({ attuale_cents: -50_000, post_cents: -50_000, isRed: false });
        expect(wrapper.text()).not.toContain(striscia);
    });
});

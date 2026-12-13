// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Le pagine «Modifica gestione» e «Nuova gestione» dicono il rifiuto del server: quando le date nuove di una stagione lascerebbero fuori una spesa o una rata
 * (`DateDellaStagione::rifiuto`) il server torna alla pagina con un avviso. Senza un posto dove mostrarlo «Salva» non diceva niente e la data sembrava salvata.
 *
 * Che cosa non copre: quando il server rifiuta, che è nelle prove Pest.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import { nextTick } from 'vue';

const stato = vi.hoisted(() => ({ flash: {} as Record<string, unknown> }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ url: '/admin/gestionale/12/esercizi/7/gestioni', props: { flash: stato.flash } }),
}));
vi.mock('@/composables/permissions', () => ({ usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => [n], hasPermission: () => false, hasRole: () => false }) }));

const pagine = { 'Modifica gestione': (await import('./GestioniEdit.vue')).default, 'Nuova gestione': (await import('./GestioniNew.vue')).default };

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; stato.flash = {}; });

const monta = (pagina: keyof typeof pagine) => mount(pagine[pagina] as never, {
    props: {
        condominio: { id: 12, nome: 'Via Roma 12' }, condomini: [], esercizio: { id: 7, nome: 'Esercizio 2026', data_inizio: '2026-01-01', data_fine: '2026-12-31' },
        gestione: { id: 3, nome: 'Riscaldamento 2025/2026', descrizione: null, note: null, data_inizio: '2025-10-01', data_fine: '2026-09-30', tipo: 'ordinaria' },
    } as never,
    global: { stubs: { GestionaleLayout: { template: '<div><slot /></div>' }, PageHeaderGuide: true, CondominioDropdown: true, EsitiDellaScheda: true, VueDatePicker: true, 'v-select': true } },
});

describe.each(Object.keys(pagine) as (keyof typeof pagine)[])('«%s»', (pagina) => {
    test('il rifiuto del server si legge nella pagina, sopra il modulo', async () => {
        const frase = 'La stagione ha già spese o rate fuori dalle date nuove.';
        stato.flash = { message: { type: 'error', message: frase } };
        w = monta(pagina);
        await nextTick();
        expect(w.get('[data-test="avviso"]').text()).toContain(frase);
        expect(w.html().indexOf('data-test="avviso"')).toBeLessThan(w.html().indexOf('<form'));
    });

    test('senza avvisi il riquadro non c\'è', () => {
        w = monta(pagina);
        expect(w.find('[data-test="avviso"]').exists()).toBe(false);
    });
});

describe('la fine di una straordinaria (Coda 1037, decisione 1348)', () => {
    const finestre = { FinestraChiudiILavori: { props: ['gestioneId'], template: '<div data-testid="finestra-chiudi" />' },
        FinestraRiapriILavori: { props: ['gestioneId'], template: '<div data-testid="finestra-riapri" />' } };
    const montaStraordinaria = (lavori: { in_corso: boolean; fine: string | null; si_riapre: boolean }, fine: { ferma: boolean; frase: string } | null = null) => mount(pagine['Modifica gestione'] as never, {
        props: {
            condominio: { id: 12, nome: 'Via Roma 12' }, condomini: [], esercizio: { id: 7, nome: 'Esercizio 2026', data_inizio: '2026-01-01', data_fine: '2026-12-31' },
            gestione: { id: 4, nome: 'Facciata 2026', descrizione: null, note: null, data_inizio: '2026-03-01', data_fine: lavori.fine, tipo: 'straordinaria' },
            lavori, fine_dell_opera: fine,
        } as never,
        global: { stubs: { GestionaleLayout: { template: '<div><slot /></div>' }, PageHeaderGuide: true, CondominioDropdown: true, EsitiDellaScheda: true, VueDatePicker: true,
            'v-select': true, ...finestre } },
    });

    test('in corso: niente campo della fine, «Lavori in corso» e «Chiudi i lavori», che apre la finestra', async () => {
        w = montaStraordinaria({ in_corso: true, fine: null, si_riapre: false });
        expect(w.find('vue-date-picker-stub[placeholder="Lavori in corso"]').exists()).toBe(false);
        expect(w.get('[data-test="stato-dei-lavori"]').text()).toContain('Lavori in corso');
        expect(w.find('[data-testid="finestra-chiudi"]').exists()).toBe(false);
        await w.get('[data-test="chiudi-lavori"]').trigger('click');
        expect(w.find('[data-testid="finestra-chiudi"]').exists()).toBe(true);
    });

    test('chiusi: «Finiti il …» e «Riapri i lavori»; con l\'anno della fine approvato niente pulsante e la frase che lo dice', () => {
        w = montaStraordinaria({ in_corso: false, fine: '2027-02-15', si_riapre: true });
        expect(w.get('[data-test="stato-dei-lavori"]').text()).toContain('Finiti il 15/02/2027');
        expect(w.find('[data-test="riapri-lavori"]').exists()).toBe(true);
        w.unmount();
        const frase = '«Facciata 2026» è già conguagliata nel rendiconto 2027, che è approvato: la fine resta il 15/02/2027. Le spese scritte dopo la fine si conguagliano nel loro anno.';
        w = montaStraordinaria({ in_corso: false, fine: '2027-02-15', si_riapre: false }, { ferma: true, frase });
        expect(w.find('[data-test="riapri-lavori"]').exists()).toBe(false);
        expect(w.get('[data-test="stato-dei-lavori"]').text()).toContain(frase);
    });
});

describe('«Nuova gestione»: la fine facoltativa solo per le straordinarie', () => {
    test('con «Ordinaria» la «i» della fine facoltativa non c\'è; la frase non sta sotto il campo', () => {
        w = monta('Nuova gestione');
        expect(w.find('[data-testid="fine-facoltativa"]').exists()).toBe(false);
        expect(w.text()).not.toContain('Lasciala vuota');
    });

    test('con una straordinaria la frase sta nella «i» accanto a «Data fine (facoltativa)», non sotto il campo', () => {
        w = mount(pagine['Modifica gestione'] as never, {
            props: {
                condominio: { id: 12, nome: 'Via Roma 12' }, condomini: [], esercizio: { id: 7, nome: 'Esercizio 2026', data_inizio: '2026-01-01', data_fine: '2026-12-31' },
                gestione: { id: 5, nome: 'Tetto', descrizione: null, note: null, data_inizio: '2026-09-01', data_fine: null, tipo: 'straordinaria' }, lavori: null,
            } as never,
            global: { stubs: { GestionaleLayout: { template: '<div><slot /></div>' }, PageHeaderGuide: true, CondominioDropdown: true, EsitiDellaScheda: true, VueDatePicker: true, 'v-select': true } },
        });
        const i = w.get('[data-testid="fine-facoltativa"]');
        expect(i.attributes('aria-label')).toContain('restano in corso finché non premi «Chiudi i lavori»');
        expect(i.element.closest('label')).toBeNull();
        expect(w.text()).toContain('(facoltativa)');
        expect(w.text()).not.toContain('Lasciala vuota');
    });
});

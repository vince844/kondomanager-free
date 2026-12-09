// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La porta di «Apri gli esercizi» (tappa 4b, decisione 1173): nella testata dell'elenco dei condomini, con il numero, solo se almeno un condominio ha
 * l'esercizio in corso già finito. Nella testata, non nella fila di «Crea condominio».
 */
import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { defineComponent, h } from 'vue';

vi.mock('@inertiajs/vue3', () => ({
    Head: { template: '<span />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ props: { flash: {} } }),
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (k: string) => k }));

const BuildingsList = (await import('./BuildingsList.vue')).default;

const passa = { template: '<div><slot /></div>' };
/** La testata di serie, ridotta ai suoi due posti: il titolo e lo spazio dei pulsanti («actions»). */
const Testata = defineComponent({ setup: (_, { slots }) => () => h('header', [h('h1', 'Elenco'), h('div', { 'data-testid': 'pulsanti-intestazione' }, slots.actions?.())]) });
const monta = (aperturaInBlocco: unknown) => mount(BuildingsList as never, {
    props: { buildings: [], meta: { current_page: 1, per_page: 10, last_page: 1, total: 0 }, aperturaInBlocco } as never,
    global: { stubs: { AppLayout: passa, PageHeaderGuide: Testata, DataTable: { template: '<div data-testid="tabella" />' }, Alert: true } },
});

describe('«Apri gli esercizi» nell\'elenco dei condomini', () => {
    test('con il numero, nella testata, come un pulsante nero da 30 px che porta alla pagina', () => {
        const w = monta({ quanti: 6, href: '/admin/apri-gli-esercizi' });
        const p = w.get('[data-testid="pulsanti-intestazione"] [data-testid="apri-gli-esercizi"]');
        expect(p.attributes('href')).toBe('/admin/apri-gli-esercizi');
        expect(p.text()).toBe('Apri gli esercizi6');
        expect(p.get('span').text()).toBe('Apri gli esercizi');
        expect(p.get('[data-testid="numero-da-aprire"]').text()).toBe('6');
        expect(p.get('[data-testid="numero-da-aprire"]').classes()).toContain('rounded-md');
        expect(p.classes().join(' ')).toContain('h-[30px]');
        expect(p.classes().join(' ')).toContain('bg-neutral-950');
        expect(p.attributes('title')).toBe('6 condomini hanno l\'esercizio in corso già finito');
        // Non sta con «Crea condominio», che è nella tabella.
        expect(w.get('[data-testid="tabella"]').find('[data-testid="apri-gli-esercizi"]').exists()).toBe(false);
        w.unmount();
    });

    test('con un condominio solo il titolo dice «1 condominio ha»', () => {
        const w = monta({ quanti: 1, href: '/admin/apri-gli-esercizi' });
        expect(w.get('[data-testid="apri-gli-esercizi"]').attributes('title')).toBe('1 condominio ha l\'esercizio in corso già finito');
        w.unmount();
    });

    test('senza condomini dall\'esercizio finito il pulsante non c\'è', () => {
        for (const valore of [null, undefined]) {
            const w = monta(valore);
            expect(w.find('[data-testid="apri-gli-esercizi"]').exists()).toBe(false);
            w.unmount();
        }
    });
});

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il menu «Le stampe della chiusura (n)» (decisione 1185): un gruppo per ogni approvazione, i collegamenti che aprono il PDF in una scheda nuova,
 * i gruppi di un'approvazione annullata in grigio. Il menu è sostituito da contenitori semplici: si leggono i gruppi e i collegamenti.
 */
import { afterEach, describe, expect, test } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import Menu from './MenuStampeDellaChiusura.vue';

const contenitore = (nome: string) => ({ name: nome, template: '<div><slot /></div>' });
const stubs = {
    DropdownMenu: contenitore('DropdownMenu'), DropdownMenuTrigger: contenitore('DropdownMenuTrigger'), DropdownMenuContent: contenitore('DropdownMenuContent'),
    DropdownMenuLabel: { template: '<div v-bind="$attrs"><slot /></div>' }, DropdownMenuSeparator: { template: '<hr />' }, DropdownMenuItem: contenitore('DropdownMenuItem'),
};
const stampa = (chiave: string, nome: string, sotto: string, href: string) => ({ chiave, nome, sotto, href });
const GRUPPI = [
    { titolo: 'Approvato il 15/04/2027', annullata: false, stampe: [
        stampa('riepilogo', 'Riepilogo della chiusura', 'con il prospetto «chiusura e apertura»', '/r'), stampa('riporto', 'Stampa del riporto', '8 pagine, una per condòmino', '/p'),
        stampa('fascicolo', 'Fascicolo del rendiconto, versione 3', 'rendiconto, riparto e conguaglio per persona', '/f'), stampa('rate_non_pagate', 'Rate non pagate al 15/04/2027', '2 rate, € 350,00', '/n')] },
    { titolo: 'Approvazione annullata il 10/05/2027', annullata: true, stampe: [stampa('riepilogo', 'Riepilogo della chiusura', 'con il prospetto «chiusura e apertura»', '/r0')] },
];

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; });
const monta = (gruppi: unknown[]) => (w = mount(Menu, { props: { gruppi } as never, global: { stubs } }));

describe('il menu delle stampe della chiusura', () => {
    test('il pulsante conta le stampe del gruppo più recente', () => {
        expect(monta(GRUPPI).get('[data-stampe-chiusura]').text()).toBe('Le stampe della chiusura (4)');
    });

    test('un gruppo per approvazione, il più recente prima; ogni stampa apre il PDF in una scheda nuova, con il nome e la riga in piccolo', () => {
        const p = monta(GRUPPI);
        expect(p.findAll('[data-gruppo]').map((g) => g.text())).toEqual(['Approvato il 15/04/2027', 'Approvazione annullata il 10/05/2027']);
        const riporto = p.get('[data-stampa="riporto"]');
        expect(riporto.element.tagName).toBe('A');
        expect(riporto.attributes('href')).toBe('/p');
        expect(riporto.attributes('target')).toBe('_blank');
        expect(riporto.attributes('rel')).toBe('noopener');
        expect(riporto.text()).toContain('8 pagine, una per condòmino');
    });

    test('il gruppo annullato è in grigio e resta in fondo', () => {
        const p = monta(GRUPPI);
        expect(p.get('[data-gruppo="annullato"]').text()).toBe('Approvazione annullata il 10/05/2027');
        expect(p.findAll('a').map((a) => a.classes().includes('opacity-60'))).toEqual([false, false, false, false, true]);
    });

    test('senza gruppi non c\'è niente', () => {
        expect(monta([]).find('[data-stampe-chiusura]').exists()).toBe(false);
    });
});

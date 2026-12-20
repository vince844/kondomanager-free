// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La barra fissa in basso del telefono (decisione 1464), comune alla dashboard dello studio e a `NavSezione`: con le schede è un `tablist` di pulsanti, con
 * i collegamenti una `nav`; con cinque voci il nome scende a 11 pixel; da `md` in su non c'è.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import { defineComponent, h } from 'vue';

vi.mock('@inertiajs/vue3', () => ({
    Link: { props: ['href'], setup: (p: { href: string }, { slots, attrs }: any) => () => h('a', { href: p.href, ...attrs }, slots.default?.()) },
}));

const BarraSchedeInBasso = (await import('./BarraSchedeInBasso.vue')).default;
const Icona = defineComponent({ setup: () => () => h('svg', { 'data-icona': '' }) });

const CINQUE = ['Panoramica', 'Finanze', 'Scadenze', 'Monitoraggio', 'Pianificatore'].map((titolo, i) => ({ chiave: titolo.toLowerCase(), titolo, icona: Icona, attiva: i === 0 }));

let w: VueWrapper | null = null;
afterEach(() => {
    w?.unmount();
    w = null;
});

describe('la barra in basso del telefono', () => {
    test('con le schede: un tablist di cinque pulsanti, la voce aperta su fondo grigio con aria-selected; un tocco manda la scheda scelta', async () => {
        w = mount(BarraSchedeInBasso, {
            props: { voci: CINQUE, etichetta: 'Le schede della dashboard', schede: true },
            slots: { icona: ({ voce }: { voce: { chiave: string } }) => (voce.chiave === 'pianificatore' ? h('span', { 'data-pallino': '' }) : null) },
        });
        const barra = w.get('[data-barra-mobile]');
        expect(barra.element.tagName).toBe('DIV');
        expect(barra.attributes('role')).toBe('tablist');
        expect(barra.attributes('aria-label')).toBe('Le schede della dashboard');
        expect(barra.classes()).toEqual(expect.arrayContaining(['fixed', 'bottom-0', 'md:hidden', 'grid-cols-5']));
        const schede = barra.findAll('button[role="tab"]');
        expect(schede.map((s) => s.text())).toEqual(['Panoramica', 'Finanze', 'Scadenze', 'Monitoraggio', 'Pianificatore']);
        expect(schede.map((s) => s.attributes('aria-selected'))).toEqual(['true', 'false', 'false', 'false', 'false']);
        expect(schede[0].classes()).toContain('bg-muted');
        expect(schede.every((s) => s.find('[data-icona]').exists())).toBe(true);
        // Cinque voci: il nome a 11 pixel, così «Pianificatore» si legge intero a 390 pixel.
        expect(schede[4].get('span.truncate').classes()).toEqual(expect.arrayContaining(['text-[11px]', 'tracking-tight']));
        // Il pallino del pianificatore sull'icona.
        expect(schede[4].find('[data-pallino]').exists()).toBe(true);
        expect(schede[0].find('[data-pallino]').exists()).toBe(false);

        await schede[2].trigger('click');
        expect(w.emitted('scegli')).toEqual([['scadenze']]);
    });

    test('con i collegamenti: una nav, la voce della pagina con aria-current, il nome corto con quello intero al passaggio del mouse; con quattro voci il nome è di 12 pixel', () => {
        w = mount(BarraSchedeInBasso, {
            props: {
                etichetta: 'Sezioni della scheda',
                voci: [
                    { chiave: 'a', titolo: 'Dettagli', href: '/f/9', icona: Icona, attiva: false },
                    { chiave: 'b', titolo: 'Situazione debitoria', breve: 'Debiti', href: '/f/9/debiti', badge: '3', icona: Icona, attiva: true },
                    { chiave: 'c', titolo: 'Referenti', href: '/f/9/referenti', icona: Icona, attiva: false },
                    { chiave: 'd', titolo: 'Documenti', href: '/f/9/documenti', icona: Icona, attiva: false },
                ],
            },
        });
        const barra = w.get('nav[data-barra-mobile]');
        expect(barra.attributes('role')).toBeUndefined();
        const voci = barra.findAll('a');
        expect(voci.map((a) => a.text().replace(/\s+/g, ' ').trim())).toEqual(['Dettagli', 'Debiti (3)', 'Referenti', 'Documenti']);
        expect(voci[1].attributes('aria-current')).toBe('page');
        expect(voci[1].attributes('title')).toBe('Situazione debitoria');
        expect(voci[0].get('span').classes()).toContain('text-xs');
    });
});

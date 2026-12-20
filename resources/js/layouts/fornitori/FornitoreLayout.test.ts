// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Le linguette della scheda del fornitore (11/12): da md in su la card in alto; sul telefono la barra fissa in basso, come nella
 * segnalazione e nella scheda della persona, con «Debiti» al posto di «Situazione debitoria», che in quattro colonne non ci sta.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import { h } from 'vue';

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => ({ props: { testa: { id: 9, conteggi: { referenti: 2, debiti: 3, documenti: 0 } } } }),
    Link: { props: ['href'], setup: (p: { href: string }, { slots, attrs }: any) => () => h('a', { href: p.href, ...attrs }, slots.default?.()) },
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({
        generatePath: (percorso: string, parametri: Record<string, unknown>) => '/admin/' + percorso.replace(':fornitore', String(parametri.fornitore)),
    }),
}));

const FornitoreLayout = (await import('./FornitoreLayout.vue')).default;

let w: VueWrapper | null = null;
afterEach(() => {
    w?.unmount();
    w = null;
    window.history.pushState({}, '', '/');
});

describe('FornitoreLayout', () => {
    test('sul telefono le quattro linguette sono la barra in basso, «Debiti» col nome intero al passaggio del mouse', () => {
        window.history.pushState({}, '', '/admin/fornitori/9/situazione-debitoria');
        w = mount(FornitoreLayout, { slots: { default: '<p>contenuto</p>' } });

        const card = w.get('nav[aria-label="Sezioni della scheda"]:not([data-barra-mobile])');
        expect(card.classes()).toEqual(expect.arrayContaining(['hidden', 'md:flex']));
        expect(card.text()).toContain('Situazione debitoria');

        const barra = w.get('nav[data-barra-mobile]');
        expect(barra.classes()).toEqual(expect.arrayContaining(['md:hidden', 'grid-cols-4']));
        const pulsanti = barra.findAll('a');
        expect(pulsanti.map((a) => a.text().replace(/\s+/g, ' ').trim())).toEqual(['Dettagli', 'Referenti (2)', 'Debiti (3)', 'Documenti (0)']);
        expect(pulsanti[2].attributes('title')).toBe('Situazione debitoria');
        expect(pulsanti[2].attributes('aria-current')).toBe('page');

        // Lo spazio della barra sotto al contenuto, solo sul telefono.
        expect(w.find('div.h-8.md\\:hidden[aria-hidden="true"]').exists()).toBe(true);
    });
});

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Esporta» in testa agli elenchi (decisione 1466): la riga di tutto l'elenco, poi Excel, CSV e Stampa; Excel e CSV sono collegamenti al file,
 * «Stampa» chiede alla pagina la finestra. Sotto `md` lo stesso menu sale dal basso.
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

const MenuEsporta = (await import('./MenuEsporta.vue')).default;

const STUB_MENU = {
    DropdownMenu: { template: '<div data-menu><slot /></div>' },
    DropdownMenuTrigger: { template: '<div><slot /></div>' },
    DropdownMenuContent: { template: '<div data-contenuto><slot /></div>' },
    DropdownMenuItem: { emits: ['select'], template: '<div class="voce" @click="$emit(\'select\')"><slot /></div>' },
    Drawer: { props: ['open'], template: '<div v-if="open" data-cassetto><slot /></div>' },
    DrawerContent: { template: '<div><slot /></div>' },
    DrawerHeader: { template: '<div><slot /></div>' },
    DrawerTitle: { template: '<p><slot /></p>' },
    DrawerDescription: { template: '<p><slot /></p>' },
};

function monta() {
    return mount(MenuEsporta, {
        props: {
            conteggio: '620 anagrafiche',
            urlExcel: '/admin/anagrafiche/esporta-elenco?nome=ros&formato=xlsx',
            urlCsv: '/admin/anagrafiche/esporta-elenco?nome=ros&formato=csv',
            rigaExcel: 'I codici fiscali e i telefoni restano come sono',
        },
        global: { stubs: STUB_MENU },
    });
}

function telefono(si: boolean) {
    vi.stubGlobal('matchMedia', (query: string) => ({
        matches: si && query === '(max-width: 767px)',
        media: query,
        addEventListener: () => {},
        removeEventListener: () => {},
        addListener: () => {},
        removeListener: () => {},
    }));
}

afterEach(() => {
    vi.unstubAllGlobals();
});

describe('MenuEsporta', () => {
    test('la riga di tutto l\'elenco e tre voci: Excel e CSV scaricano, Stampa chiede la finestra', async () => {
        telefono(false);
        const w = monta();
        expect(w.find('[data-cassetto]').exists()).toBe(false);
        expect(w.get('[data-testid="intestazione-esporta"]').text()).toBe("Tutto l'elenco: 620 anagrafiche");
        expect(w.text()).toContain('con i filtri e la ricerca di ora, tutte le pagine');

        const voci = w.findAll('[data-voce-esporta]');
        expect(voci.map((v) => v.attributes('data-voce-esporta'))).toEqual(['xlsx', 'csv', 'stampa']);
        expect(voci.map((v) => v.text())).toEqual([
            'Excel (.xlsx)I codici fiscali e i telefoni restano come sono',
            'CSVPer un altro programma: punto e virgola, accenti giusti',
            'StampaScegli le colonne e il foglio, con lo studio in testa',
        ]);
        expect(voci[0].attributes('href')).toBe('/admin/anagrafiche/esporta-elenco?nome=ros&formato=xlsx');
        expect(voci[1].attributes('href')).toBe('/admin/anagrafiche/esporta-elenco?nome=ros&formato=csv');
        expect(voci[2].attributes('href')).toBeUndefined();

        await voci[2].trigger('click');
        expect(w.emitted('stampa')).toHaveLength(1);
    });

    test('il pulsante è chiaro, alto 30 px, con l\'icona e la freccia', () => {
        telefono(false);
        const pulsante = monta().get('[data-azione="esporta"]');
        expect(pulsante.classes()).toEqual(expect.arrayContaining(['h-[30px]', 'bg-card', 'border-neutral-300', 'dark:bg-neutral-800']));
        expect(pulsante.text()).toBe('Esporta');
        expect(pulsante.findAll('svg')).toHaveLength(2);
    });

    test('sotto md sale dal basso, con le stesse voci alte da toccare', async () => {
        telefono(true);
        const w = monta();
        expect(w.find('[data-menu]').exists()).toBe(false);
        expect(w.find('[data-cassetto]').exists()).toBe(false);

        await w.get('[data-azione="esporta"]').trigger('click');
        const cassetto = w.get('[data-cassetto]');
        expect(cassetto.get('[data-testid="intestazione-esporta"]').text()).toBe("Tutto l'elenco: 620 anagrafiche");
        const voci = cassetto.findAll('[data-voce-esporta]');
        expect(voci.map((v) => v.attributes('data-voce-esporta'))).toEqual(['xlsx', 'csv', 'stampa']);
        expect(voci.every((v) => v.classes().includes('min-h-14'))).toBe(true);
        expect(voci[0].attributes('href')).toContain('formato=xlsx');

        await voci[2].trigger('click');
        expect(w.emitted('stampa')).toHaveLength(1);
        expect(w.find('[data-cassetto]').exists()).toBe(false);
    });
});

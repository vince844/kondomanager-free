// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * I pulsanti della barra della selezione nell'elenco dei fornitori (decisione 946): «Categoria», una per fornitore, con
 * «Nessuna» e la spunta sul valore di tutti, poi «Excel», «CSV» e «Stampa» (decisione 1466). «Elimina» in blocco non c'è (decisione 941 (3)).
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { Permission } from '@/enums/Permission';

const chiGuarda = vi.hoisted(() => ({ permessi: [] as string[] }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    usePage: () => ({ props: { auth: { user: { roles: [], get permissions() { return chiGuarda.permessi; } } } } }),
}));

const AzioniInBloccoFornitori = (await import('./AzioniInBloccoFornitori.vue')).default;

const CATEGORIE = [
    { id: 1, name: 'Idraulico' },
    { id: 2, name: 'Elettricista' },
];
const fornitore = (id: number, categoria_id: number | null) => ({ id, ragione_sociale: `F${id}`, categoria_id });

function monta(scelte: unknown[]) {
    return mount(AzioniInBloccoFornitori, {
        props: {
            scelte: scelte as never,
            categorie: CATEGORIE,
            urlExcel: '/admin/fornitori/esporta-in-blocco?ids[0]=1&formato=xlsx',
            urlCsv: '/admin/fornitori/esporta-in-blocco?ids[0]=1&formato=csv',
            inCorso: false,
        },
        global: {
            stubs: {
                DropdownMenu: { template: '<div class="menu"><slot /></div>' },
                DropdownMenuTrigger: { template: '<div><slot /></div>' },
                DropdownMenuContent: { template: '<div><slot /></div>' },
                DropdownMenuSeparator: true,
                DropdownMenuItem: { emits: ['select'], template: '<button class="voce" @click="$emit(\'select\')"><slot /></button>' },
            },
        },
    });
}
// L'ordine a video lo dà il template; qui conta quali ci sono.
const pulsanti = (w: ReturnType<typeof monta>) => w.findAll('[data-azione-blocco]').map((b) => b.attributes('data-azione-blocco')).sort();

beforeEach(() => {
    chiGuarda.permessi = [Permission.EDIT_ANAGRAFICHE];
});

describe('AzioniInBloccoFornitori', () => {
    test('categoria, Excel, CSV e Stampa; niente elimina', async () => {
        const w = monta([fornitore(1, 1)]);
        expect(pulsanti(w)).toEqual(['categoria', 'csv', 'excel', 'stampa']);
        expect(w.get('[data-azione-blocco="excel"]').attributes('href')).toBe('/admin/fornitori/esporta-in-blocco?ids[0]=1&formato=xlsx');
        expect(w.get('[data-azione-blocco="csv"]').attributes('href')).toBe('/admin/fornitori/esporta-in-blocco?ids[0]=1&formato=csv');
        await w.get('[data-azione-blocco="stampa"]').trigger('click');
        expect(w.emitted('stampa')).toHaveLength(1);
    });

    test('la spunta sulla categoria di tutti, anche «Nessuna»; «Nessuna» chiede null', async () => {
        const w = monta([fornitore(1, null), fornitore(2, null)]);
        const voci = w.findAll('[data-menu-blocco="categoria"] .voce');
        expect(voci.map((v) => v.text())).toEqual(['Idraulico', 'Elettricista', 'Nessuna']);
        expect(voci.map((v) => v.findAll('svg').length)).toEqual([0, 0, 2]);

        await voci[2].trigger('click');
        await voci[0].trigger('click');
        expect(w.emitted('categoria')).toEqual([[null], [1]]);

        const mista = monta([fornitore(1, 1), fornitore(2, 2)]);
        expect(mista.findAll('[data-menu-blocco="categoria"] .voce').map((v) => v.findAll('svg').length)).toEqual([0, 0, 1]);
    });

    test('senza il permesso di modificare resta solo l\'esportazione', () => {
        chiGuarda.permessi = [];
        expect(pulsanti(monta([fornitore(1, 1)]))).toEqual(['csv', 'excel', 'stampa']);
    });
});

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * I pulsanti della barra della selezione nell'archivio dei documenti (decisione 946): «Approva» se almeno uno è da
 * approvare, «Aggiungi una categoria» con la spunta su quella che hanno già tutti, «Scarica ZIP» sempre, «Elimina» con il
 * permesso; chi può eliminare solo i suoi lo vede se fra gli scelti ce n'è uno suo.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { Permission } from '@/enums/Permission';

const chiGuarda = vi.hoisted(() => ({ permessi: [] as string[] }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    usePage: () => ({ props: { auth: { user: { id: 7, roles: [], get permissions() { return chiGuarda.permessi; } } } } }),
}));

const AzioniInBloccoDocumenti = (await import('./AzioniInBloccoDocumenti.vue')).default;

const TUTTI = [Permission.APPROVE_ARCHIVE_DOCUMENTS, Permission.EDIT_ARCHIVE_DOCUMENTS, Permission.DELETE_ARCHIVE_DOCUMENTS];
const CATEGORIE = [
    { id: 1, name: 'Verbali' },
    { id: 2, name: 'Bilanci' },
];
const documento = (id: number, campi: Record<string, unknown> = {}) => ({
    id,
    name: `D${id}`,
    is_approved: true,
    is_published: true,
    categorie: [{ id: 1, name: 'Verbali' }],
    created_by: { user: { id: 3 } },
    ...campi,
});

function monta(scelte: unknown[]) {
    return mount(AzioniInBloccoDocumenti, {
        props: { scelte: scelte as never, categorie: CATEGORIE, urlZip: '/admin/documenti/zip-in-blocco?ids[0]=1', inCorso: false },
        global: {
            stubs: {
                DropdownMenu: { template: '<div class="menu"><slot /></div>' },
                DropdownMenuTrigger: { template: '<div><slot /></div>' },
                DropdownMenuContent: { template: '<div><slot /></div>' },
                DropdownMenuItem: { emits: ['select'], template: '<button class="voce" @click="$emit(\'select\')"><slot /></button>' },
            },
        },
    });
}
// L'ordine a video lo dà il template; qui conta quali ci sono.
const pulsanti = (w: ReturnType<typeof monta>) => w.findAll('[data-azione-blocco]').map((b) => b.attributes('data-azione-blocco')).sort();

beforeEach(() => {
    chiGuarda.permessi = [...TUTTI];
});

describe('AzioniInBloccoDocumenti', () => {
    test('con uno da approvare: approva, categoria, sposta, zip, elimina; lo ZIP porta all\'indirizzo della pagina', () => {
        const w = monta([documento(1), documento(2, { is_approved: false })]);
        expect(pulsanti(w)).toEqual(['approva', 'categoria', 'elimina', 'sposta', 'zip']);
        expect(w.get('[data-azione-blocco="zip"]').attributes('href')).toBe('/admin/documenti/zip-in-blocco?ids[0]=1');
    });

    test('la categoria che hanno già tutti ha la spunta; sceglierne una la chiede', async () => {
        const w = monta([documento(1), documento(2, { categorie: [{ id: 1, name: 'Verbali' }, { id: 2, name: 'Bilanci' }] })]);
        const voci = w.findAll('[data-menu-blocco="categoria"] .voce');
        expect(voci.map((v) => v.find('svg').exists())).toEqual([true, false]);

        await voci[1].trigger('click');
        expect(w.emitted('categoria')).toEqual([[2]]);
    });

    test('«Sposta in»: la spunta solo dove tutti stanno già soltanto lì; sceglierne una la chiede', async () => {
        const w = monta([documento(1), documento(2, { categorie: [{ id: 1, name: 'Verbali' }, { id: 2, name: 'Bilanci' }] })]);
        const voci = w.findAll('[data-menu-blocco="sposta"] .voce');
        expect(voci.map((v) => v.find('svg').exists())).toEqual([false, false]);
        expect(w.get('[data-menu-blocco="sposta"]').text()).toContain('Restano solo in quella scelta');

        const soli = monta([documento(1), documento(3)]);
        expect(soli.findAll('[data-menu-blocco="sposta"] .voce').map((v) => v.find('svg').exists())).toEqual([true, false]);

        await voci[1].trigger('click');
        expect(w.emitted('sposta')).toEqual([[2]]);
        expect(w.emitted('categoria')).toBeUndefined();
    });

    test('senza permessi resta solo lo ZIP; con «Elimina propri» l\'elimina c\'è se uno scelto è suo', () => {
        chiGuarda.permessi = [];
        expect(pulsanti(monta([documento(1, { is_approved: false })]))).toEqual(['zip']);

        chiGuarda.permessi = [Permission.DELETE_OWN_ARCHIVE_DOCUMENTS];
        expect(pulsanti(monta([documento(1)]))).toEqual(['zip']);
        expect(pulsanti(monta([documento(1), documento(2, { created_by: { user: { id: 7 } } })]))).toEqual(['elimina', 'zip']);
    });
});

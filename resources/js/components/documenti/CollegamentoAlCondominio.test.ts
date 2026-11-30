// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La cella «Condomini» dell'elenco dei documenti porta alla pagina del condominio nel gestionale, non a un indirizzo che
 * risponde con una pagina bianca (la scheda `condomini.show` non è mai stata scritta).
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { defineComponent, h } from 'vue';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    router: { get: vi.fn(), put: vi.fn(), post: vi.fn(), delete: vi.fn() },
    usePage: () => ({ props: { auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave, transChoice: (chiave: string) => chiave }));

(globalThis as Record<string, unknown>).route = (nome: string, parametri?: Record<string, unknown>) =>
    `/${nome}${parametri?.condominio ? `/${parametri.condominio}` : ''}`;

const { columns } = await import('@/components/documenti/columns');
const AnagraficheStack = (await import('@/components/AnagraficheStack.vue')).default;

describe('i condomini nell\'elenco dei documenti', () => {
    test('ogni condominio porta alla sua pagina nel gestionale', () => {
        const colonna = (columns as Array<{ accessorKey?: string; cell?: unknown }>).find((c) => c.accessorKey === 'condomini');
        const cella = colonna?.cell as (contesto: unknown) => ReturnType<typeof h>;
        const riga = { id: 4, name: 'Verbale', anagrafiche: [], condomini: { full: [{ id: 3, nome: 'Condominio Via Roma', indirizzo: 'Via Roma 1' }] } };
        const montata = mount(defineComponent({ render: () => cella({ row: { original: riga, index: 0 }, table: { options: { meta: {} } } }) }), {
            global: { stubs: { AnagraficheStack: true } },
        });

        expect(montata.findComponent(AnagraficheStack).props('anagrafiche'))
            .toEqual([expect.objectContaining({ nome: 'Condominio Via Roma', url: '/admin.gestionale.index/3' })]);
    });
});

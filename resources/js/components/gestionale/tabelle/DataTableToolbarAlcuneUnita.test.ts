// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il pulsante «Con alcune unità» nella pagina «Tabelle» (Coda 1016, decisione 1276 (1)): accanto a «Nuova tabella», solo per chi ha «Modifica condomini»;
 * apre la finestra col pulsante «Crea» (contesto «pagina»).
 *
 * Che cosa non copre: la finestra (`TabellaConAlcuneUnitaDialog.test.ts`) e la pagina intera.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

const permessi = { valore: ['Modifica condomini'] as string[] };

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => ({ props: { condominio: { id: 4 }, auth: { user: { roles: ['amministratore'], permissions: permessi.valore } } } }),
    Link: { template: '<a><slot /></a>' },
    router: { get: vi.fn() },
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generateRoute: (n: string) => n, hasPermission: () => permessi.valore.includes('Modifica condomini') }),
}));
vi.mock('@/composables/useTabellaServer', () => ({ useTabellaServer: () => ({ filtra: vi.fn(), filtroIniziale: () => '' }) }));
vi.mock('@/components/gestionale/tabelle/TabellaConAlcuneUnitaDialog.vue', () => ({
    default: { name: 'FinestraFinta', props: ['open', 'condominioId', 'contesto'], emits: ['update:open'], template: '<div />' },
}));
(globalThis as unknown as { route: unknown }).route = (nome: string) => `/${nome}`;

const DataTableToolbar = (await import('./DataTableToolbar.vue')).default;

const monta = () => mount(DataTableToolbar, { props: { table: {} as never }, global: { mocks: { route: (n: string) => `/${n}` } } });

afterEach(() => {
    permessi.valore = ['Modifica condomini'];
});

describe('«Con alcune unità» nella pagina «Tabelle»', () => {
    test('il pulsante c\'è, prima di «Nuova tabella», e la finestra si apre per la pagina', async () => {
        const w = monta();
        const pulsanti = w.findAll('button, a').map((b) => b.text());

        expect(pulsanti.indexOf('Con alcune unità')).toBeGreaterThanOrEqual(0);
        expect(pulsanti.indexOf('Nuova tabella')).toBe(pulsanti.indexOf('Con alcune unità') + 1);
        expect(w.findComponent({ name: 'FinestraFinta' }).exists()).toBe(false);

        await w.find('[data-test="apri-con-alcune-unita"]').trigger('click');

        const finestra = w.findComponent({ name: 'FinestraFinta' });
        expect(finestra.exists()).toBe(true);
        expect(finestra.props('contesto')).toBe('pagina');
        expect(finestra.props('condominioId')).toBe(4);
    });

    test('senza «Modifica condomini» né il pulsante né «Nuova tabella» ci sono', () => {
        permessi.valore = [];
        const w = monta();

        expect(w.find('[data-test="apri-con-alcune-unita"]').exists()).toBe(false);
        expect(w.text()).not.toContain('Nuova tabella');
    });
});

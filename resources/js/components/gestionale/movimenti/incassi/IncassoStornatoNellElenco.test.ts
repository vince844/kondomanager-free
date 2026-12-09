// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * L'elenco degli incassi e lo stornato con il predicato del server (1.13.0-beta.2): l'incasso del 10/12/2026 di Bianca, € 300,00, stornato
 * il 15/01/2027 con il 2026 bloccato, resta «registrata» (decisione 1081) e arriva con `stornato: true`. La riga dice «Stornato», il menu non offre
 * «Storna» e la ricevuta si dice «(annullato)». Il secondo versamento, non stornato, ha «Storna» come prima.
 *
 * Che cosa non copre: il predicato del server e i filtri (`tests/Feature/Gestionale/Beta2_113FiltriDelloStornatoTest.php`).
 */
import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { defineComponent, h } from 'vue';

vi.mock('axios', () => ({ default: { get: vi.fn() } }));
vi.mock('@inertiajs/vue3', () => ({ router: { post: vi.fn(), visit: vi.fn() } }));
vi.mock('@/composables/permissions', () => ({ usePermission: () => ({ generateRoute: (nome: string) => nome }) }));
(globalThis as any).route = (nome: string) => `/${nome}`;

const DataTableRowActions = (await import('./DataTableRowActions.vue')).default;
const { createColumns } = await import('./columns');

const stubs = {
    DropdownMenu: { template: '<div><slot /></div>' }, DropdownMenuTrigger: { template: '<div><slot /></div>' }, DropdownMenuContent: { template: '<div><slot /></div>' },
    DropdownMenuItem: { template: '<div><slot /></div>' }, DropdownMenuLabel: { template: '<div><slot /></div>' }, DropdownMenuSeparator: { template: '<hr />' },
    RicevutaDialog: true, RifiutoEsercizioDaAprire: true, ConfirmDialog: true,
};
const PRIMO = { id: 2, numero_protocollo: 'INC-2026-00002', stato: 'registrata', stornato: true, importo_totale_cents: 30000 };
const SECONDO = { id: 4, numero_protocollo: 'INC-2027-00001', stato: 'registrata', stornato: false, importo_totale_cents: 30000 };

const menu = (incasso: Record<string, unknown>) => mount(DataTableRowActions, { props: { incasso, condominioId: 3 }, global: { stubs } }).text().replace(/\s+/g, ' ');

function badge(riga: Record<string, unknown>) {
    const colonna = createColumns(3).find((c) => (c as { accessorKey?: string }).accessorKey === 'stato')!;
    const render = colonna.cell as (contesto: unknown) => ReturnType<typeof h>;

    return mount(defineComponent({ render: () => render({ row: { original: riga, getValue: (k: string) => riga[k] } }) })).text().trim();
}

describe('l\'incasso stornato che resta «registrata»', () => {
    test('il menu non offre «Storna», e la ricevuta si dice annullata', () => {
        const t = menu(PRIMO);
        expect(t).not.toContain('Storna');
        expect(t).toContain('Stampa o invia ricevuta (annullato)');
    });

    test('la riga dice «Stornato»', () => {
        expect(badge(PRIMO)).toBe('Stornato');
    });

    test('controprova: il secondo versamento ha «Storna» e dice «Confermato»', () => {
        expect(menu(SECONDO)).toContain('Storna');
        expect(badge(SECONDO)).toBe('Confermato');
    });
});

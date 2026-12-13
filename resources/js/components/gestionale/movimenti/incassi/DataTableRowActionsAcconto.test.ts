// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il menu «…» della riga dell'incasso di un acconto senza quote (Coda 1078): «Sposta l'acconto…» e «Rimborsa l'acconto…» prima di «Storna», solo se la riga è
 * un acconto senza quote, con un saldo ancora in piedi e non stornata; ognuna apre la sua finestra, con la persona e la gestione dell'acconto.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';

vi.mock('axios', () => ({ default: { get: vi.fn(() => new Promise(() => {})) } }));
vi.mock('@inertiajs/vue3', () => ({ router: { post: vi.fn(), visit: vi.fn() } }));
vi.mock('@/composables/permissions', () => ({ usePermission: () => ({ generateRoute: (nome: string) => nome }) }));
(globalThis as any).route = (nome: string, p: Record<string, unknown> = {}) => `/${nome}?${Object.values(p).join('-')}`;

const DataTableRowActions = (await import('./DataTableRowActions.vue')).default;
const FinestraSpostaAcconto = (await import('@/components/gestionale/incassi/FinestraSpostaAcconto.vue')).default;
const FinestraRimborsaAcconto = (await import('@/components/gestionale/incassi/FinestraRimborsaAcconto.vue')).default;

const stubs = {
    DropdownMenu: { template: '<div><slot /></div>' },
    DropdownMenuTrigger: { template: '<div><slot /></div>' },
    DropdownMenuContent: { template: '<div><slot /></div>' },
    DropdownMenuItem: { emits: ['click'], template: '<div role="menuitem" @click="$emit(\'click\')"><slot /></div>' },
    DropdownMenuLabel: { template: '<div><slot /></div>' },
    DropdownMenuSeparator: { template: '<hr />' },
    RicevutaDialog: true, ConfirmDialog: true, RifiutoEsercizioDaAprire: true,
    FinestraSpostaAcconto: true, FinestraRimborsaAcconto: true,
};

const acconto = { id: 7, numero_protocollo: 'INC-2026-00007', stato: 'registrata', importo_totale_cents: 8000, acconto: true, senza_quote: true, acconto_saldo: 8000,
    acconto_anagrafica_id: 2020, gestione_id: 1293 };
let w: VueWrapper | null = null;
const monta = (incasso: Record<string, unknown>) => { w = mount(DataTableRowActions, { props: { incasso, condominioId: 302 }, global: { stubs } }); return w; };
afterEach(() => { w?.unmount(); w = null; });
const voce = (p: VueWrapper, testo: string) => p.findAll('[role="menuitem"]').find((v) => v.text() === testo)!;
const voci = (p: VueWrapper) => p.findAll('[role="menuitem"]').map((v) => v.text());

describe('«Sposta l\'acconto…» e «Rimborsa l\'acconto…» nel menu della riga', () => {
    test('su un acconto senza quote con un saldo, prima di «Storna»', () => {
        const p = monta(acconto);
        expect(voci(p)).toEqual(['Dettagli', 'Stampa o invia ricevuta', 'Sposta l\'acconto…', 'Rimborsa l\'acconto…', 'Storna']);
    });

    test('niente su un incasso di rate, su un acconto di chi ha quote, senza saldo, o stornato', () => {
        for (const extra of [{ acconto: false }, { senza_quote: false }, { acconto_saldo: 0 }, { stato: 'annullata' }, { stornato: true }]) {
            const p = monta({ ...acconto, ...extra });
            expect(voci(p).some((v) => v.includes('acconto…')), JSON.stringify(extra)).toBe(false);
            p.unmount();
        }
    });

    test('ogni voce apre la sua finestra con la persona e la gestione dell\'acconto; prima non sono montate', async () => {
        const p = monta(acconto);
        expect(p.findComponent(FinestraSpostaAcconto).exists()).toBe(false);
        expect(p.findComponent(FinestraRimborsaAcconto).exists()).toBe(false);
        await voce(p, 'Sposta l\'acconto…').trigger('click');
        expect(p.findComponent(FinestraSpostaAcconto).props()).toMatchObject({ open: true, condominioId: 302, anagraficaId: 2020, gestioneId: 1293 });
        await voce(p, 'Rimborsa l\'acconto…').trigger('click');
        expect(p.findComponent(FinestraRimborsaAcconto).props()).toMatchObject({ open: true, condominioId: 302, anagraficaId: 2020, gestioneId: 1293 });
        p.findComponent(FinestraSpostaAcconto).vm.$emit('update:open', false);
        await p.vm.$nextTick();
        expect(p.findComponent(FinestraSpostaAcconto).exists()).toBe(false);
    });
});

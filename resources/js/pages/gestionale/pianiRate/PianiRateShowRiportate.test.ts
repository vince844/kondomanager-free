// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * 1.13.0-beta.3 — il piano dell'anno approvato, dopo che la chiusura ha portato le rate non pagate nel nuovo esercizio.
 *
 * Le rate erano azzurre, ma «Saldo netto» diceva ancora «Deve € 200,00»: gli stessi soldi che il saldo del nuovo esercizio chiede già.
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { delete: vi.fn(), post: vi.fn(), get: vi.fn(), visit: vi.fn(), reload: vi.fn() },
    usePage: () => ({ url: '/admin/gestionale/7/esercizi/1/piani-rate/5', props: { flash: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({
        // Come il composable vero: il prefisso del ruolo e i segnaposto del percorso riempiti (`:condominio` diventa l'id).
        generatePath: (percorso: string, parametri: Record<string, number> = {}) => '/admin/' + percorso.replace(/:(\w+)/g, (_, nome: string) => String(parametri[nome])),
        generateRoute: (nome: string) => nome,
        hasPermission: () => true,
        hasRole: () => true,
    }),
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (c: string) => c }));
(globalThis as unknown as { route: unknown }).route = (nome: string, parametri?: Record<string, unknown>) => `/${nome}?${JSON.stringify(parametri ?? {})}`;

const PianiRateShow = (await import('@/pages/gestionale/pianiRate/PianiRateShow.vue')).default;

const rata = (numero: number, dati: Record<string, unknown>) => ({ numero, scadenza: '2026-02-15', emessa: true, scaduta: true, residuo: 0, dettaglio_quote: [], importo: 30000, ...dati });
const persona = { anagrafica: { id: 1, nome: 'Anna Bianchi', indirizzo: 'Via Verdi 1' }, rate: [
    rata(1, { stato: 'pagata', importo_pagato: 30000 }),
    rata(2, { stato: 'riportata', importo_pagato: 10000, riportato: 20000, riportata: '€ 100,00 pagati, € 200,00 riportati nel 2027' }),
] };

let pagina: VueWrapper | null = null;
afterEach(() => { pagina?.unmount(); pagina = null; });

describe('il piano dell\'anno approvato', () => {
    test('il riportato non si deve più qui, e la pagina dice quant\'è', async () => {
        pagina = mount(PianiRateShow, {
            props: {
                condominio: { id: 7, nome: 'Condominio Demo' } as never,
                esercizio: { id: 1, nome: '2026', stato: 'approvato' } as never,
                pianoRate: { id: 5, nome: 'Preventivo 2026', stato: 'approvato', tipo: 'ordinario', numero_rate: 2, totale_capitoli: 60000, budget_movements: [], capitoli: [] },
                quotePerAnagrafica: [persona], quotePerImmobile: [], ratePure: [{ id: 1, numero_rata: 1, is_emessa: true }, { id: 2, numero_rata: 2, is_emessa: true }],
                needsMigration: false, sources: [], destinations: [], copertura: null, fermo_del_piano: null,
            },
            global: {
                stubs: {
                    GestionaleLayout: { template: '<div><slot /></div>' }, VueDatePicker: true, PianoRateSpaccatoSheet: true, ModalSpostaSpesa: true, BudgetHistoryPopover: true,
                    DestinatariWarning: true, DestinatariWarningDefunto: true, ScopertoWarning: true,
                },
                mocks: { route: (n: string, p?: Record<string, unknown>) => `/${n}?${JSON.stringify(p ?? {})}` },
            },
        });
        await flushPromises();
        const testo = pagina.text().replace(/\u00a0/g, ' ');
        expect(testo).toContain('€ 200,00 portati nel nuovo esercizio');
        expect(testo).toContain('Riportato');
        expect(testo).not.toContain('Deve');
        expect(testo).toContain('PAREGGIO');
        // L'incassato è quello vero: € 300,00 della prima e € 100,00 della seconda.
        expect(testo).toContain('€ 400,00');
    });
});

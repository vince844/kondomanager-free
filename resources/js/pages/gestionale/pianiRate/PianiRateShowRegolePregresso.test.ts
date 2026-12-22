// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La scheda del piano dice le due regole dei saldi pregressi scelte alla creazione (revisione della PR 86).
 *
 * Caso: «Ordinario 2027» con i debiti nella rata 3 e i crediti «A esaurimento». Il server manda la frase
 * (`PianoRate::regolePregressoInParole`, provata in `Beta6_113RegoleDelPianoNelRegistroTest`); la pagina la mostra sotto «Distribuzione del preventivo».
 * Un piano fatto prima delle due regole non ha la frase, e la riga non c'è.
 *
 * Cosa resta scoperto: l'aspetto a video.
 */

import { afterEach, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { template: '<a><slot /></a>' },
    router: { delete: vi.fn(), put: vi.fn(), post: vi.fn(), get: vi.fn(), reload: vi.fn() },
    usePage: () => ({ props: { flash: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasPermission: () => true, hasRole: () => true }),
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (c: string) => c }));
(globalThis as unknown as { route: unknown }).route = (nome: string, parametri?: Record<string, unknown>) => `/${nome}?${JSON.stringify(parametri ?? {})}`;

const PianiRateShow = (await import('@/pages/gestionale/pianiRate/PianiRateShow.vue')).default;

let pagina: VueWrapper | null = null;
afterEach(() => {
    pagina?.unmount();
    pagina = null;
    document.body.innerHTML = '';
});

async function monta(regole: string | null) {
    pagina = mount(PianiRateShow, {
        attachTo: document.body,
        props: {
            condominio: { id: 1, nome: 'Condominio Demo' } as never, esercizio: { id: 1, nome: '2027' } as never,
            pianoRate: { id: 5, nome: 'Ordinario 2027', stato: 'bozza', tipo: 'ordinario', numero_rate: 3, totale_capitoli: 90000, budget_movements: [],
                capitoli: [{ id: 2, nome: 'Spese generali', importo: 90000, importo_originale: 90000, is_parent: false }], regole_pregresso: regole },
            quotePerAnagrafica: [], quotePerImmobile: [], ratePure: [], needsMigration: false, sources: [], destinations: [], copertura: null, fermo_del_piano: null,
        },
        global: { stubs: { GestionaleLayout: { template: '<div><slot /></div>' }, PageHeaderGuide: true, VueDatePicker: true, PianoRateSpaccatoSheet: true, ModalSpostaSpesa: true, BudgetHistoryPopover: true, DestinatariWarning: true, DestinatariWarningDefunto: true, ScopertoWarning: true, Head: { template: '<span />' }, Link: { template: '<a><slot /></a>' } }, mocks: { route: (n: string, p?: Record<string, unknown>) => `/${n}?${JSON.stringify(p ?? {})}` } },
    });
    await flushPromises();
}

const riga = () => document.body.querySelector('[data-testid="regole-pregresso"]')?.textContent?.replace(/\s+/g, ' ').trim();

test('un piano con le due regole le dice sotto la distribuzione del preventivo', async () => {
    await monta('Debiti pregressi: «Una rata a scelta», la rata 3 · Crediti pregressi: «A esaurimento»');

    expect(riga()).toBe('Distribuzione dei saldi pregressi: Debiti pregressi: «Una rata a scelta», la rata 3 · Crediti pregressi: «A esaurimento»');
});

test('controllo: un piano fatto prima delle due regole non ha la riga', async () => {
    await monta(null);

    expect(riga()).toBeUndefined();
});

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il pregresso dentro le rate, nel nuovo piano rate: con «Somma alla prima rata ordinaria» o «Spalma matematicamente su tutte le rate» il riquadro sotto il
 * menu dice che cosa succede al pregresso, con le cifre della gestione, e «Usa la rata separata» riporta il menu alla rata 0. Con la rata 0, o sul piano
 * dei soli saldi, il riquadro non c'è. E sotto «Emissione globale» la riga della voce che un altro piano chiede solo in parte.
 *
 * Caso: Ugo con un debito di prima di € 120,00 sull'unità 1, Bice con un credito di prima di € 30,00 sull'unità 2.
 *
 * Cosa resta scoperto: il disegno a 375 px e il tema scuro, a video.
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

const axios = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn() }));
vi.mock('axios', () => ({ default: axios }));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { template: '<a><slot /></a>' },
    router: { get: (_u: string, _d: unknown, o: any) => o.onSuccess({ props: { saldoInfo: { applicabile: true } } }), post: vi.fn(), reload: vi.fn(), flushAll: vi.fn() },
    usePage: () => ({ props: { flash: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasPermission: () => true, hasRole: () => true }),
}));
(globalThis as unknown as { route: unknown }).route = (nome: string) => `/${nome}`;

const PianiRateNew = (await import('@/pages/gestionale/pianiRate/PianiRateNew.vue')).default;

const stubs = {
    GestionaleLayout: { template: '<div><slot /></div>' },
    PageHeaderGuide: { template: '<div><slot /></div>' },
    PianoRateGuide: true,
    ScopertoWarning: true,
    DestinatariWarning: true,
    MoneyInput: { name: 'MoneyInput', props: ['modelValue'], template: '<input :value="modelValue" />' },
    Head: { template: '<span />' },
    Link: { template: '<a><slot /></a>' },
};

const SALDI = [
    { id: 1, tipo: 'nominale', anagrafica_id: 1, soggetto_nome: 'Ugo', immobile_nome: 'Interno 1', immobile_id: 11, ruolo: 'proprietario', importo: 12000, is_debito: true },
    { id: 2, tipo: 'nominale', anagrafica_id: 2, soggetto_nome: 'Bice', immobile_nome: 'Interno 2', immobile_id: 12, ruolo: 'proprietario', importo: -3000, is_debito: false },
];

let pagina: VueWrapper | null = null;
afterEach(() => { pagina?.unmount(); pagina = null; document.body.innerHTML = ''; });

async function monta(precompilato: unknown = null) {
    axios.get.mockReset();
    axios.get.mockImplementation(async (url?: string) => ({ data: url?.includes('fetch-saldi-analitici') ? SALDI.map((s) => ({ ...s })) : [] }));
    pagina = mount(PianiRateNew, {
        attachTo: document.body,
        props: {
            condominio: { id: 16, nome: 'Via roma' } as never, esercizio: { id: 41, nome: '2026' } as never,
            gestioni: [{ id: 35, nome: 'Ordinaria 2026', tipo: 'ordinaria', data_inizio: '2026-01-01' }] as never,
            saldoInfo: { saldo: 9000, applicabile: true, has_movimenti: true, is_primo_anno: false, motivo: '' }, anagraficheDisponibili: [], hasPianoEsistente: false,
            precompilato: precompilato as never,
        },
        global: { stubs, mocks: { route: (n: string) => `/${n}` } },
    });
    await flushPromises();
    form().tipo = 'ordinario';
    form().gestione_id = 35;
    await flushPromises();
}

const form = () => (pagina!.vm as any).form;
const avviso = () => document.body.querySelector('[data-testid="avviso-pregresso-nelle-rate"]');
const testo = (el: Element | null) => (el?.textContent ?? '').replace(/\s+/g, ' ').trim();

describe('il pregresso dentro le rate', () => {
    test('«Somma alla prima rata»: il riquadro con le tre righe a schema e le cifre della gestione; «Usa la rata separata» torna alla rata 0', async () => {
        await monta();
        expect(avviso()).toBeNull();

        form().metodo_distribuzione = 'prima_rata';
        await flushPromises();
        const t = testo(avviso());
        expect(t).toContain('Il pregresso dentro le rate');
        expect(t).toContain('Il pregresso di ognuno si aggiunge alla rata 1.');
        expect(t).toContain('Un debito di prima resta riconoscibile: un versamento parziale lo paga per primo.');
        expect(t).toContain('Un credito di prima riduce la rata e non si vede più a parte.');
        expect(testo(document.body.querySelector('[data-testid="avviso-pregresso-cifre"]')))
            .toBe('In questa gestione: € 120,00 di debiti e € 30,00 di crediti, su 2 unità.');

        (document.body.querySelector('[data-testid="usa-la-rata-separata"]') as HTMLButtonElement).click();
        await flushPromises();
        expect(form().metodo_distribuzione).toBe('rata_zero');
        expect(avviso()).toBeNull();
    });

    test('«Spalma su tutte le rate»: il pregresso si divide fra le rate', async () => {
        await monta();
        form().metodo_distribuzione = 'tutte_rate';
        await flushPromises();

        expect(testo(avviso())).toContain('Il pregresso di ognuno si divide fra le rate.');
        expect(testo(avviso())).not.toContain('si aggiunge alla rata 1');
    });

    test('il piano dei soli saldi non ha il riquadro, anche con «Somma alla prima rata»', async () => {
        await monta({ origine: 'saldi', gestione_id: 35, nome: 'Saldi 2025', numero_rate: 1, metodo_distribuzione: 'prima_rata', totale: 9000 });
        form().metodo_distribuzione = 'prima_rata';
        await flushPromises();

        expect(avviso()).toBeNull();
    });
});

describe('«Emissione globale»', () => {
    test('dice che la voce che un altro piano chiede solo in parte resta fuori', async () => {
        await monta();

        expect(testo(document.body.querySelector('[data-testid="emissione-globale-voce-in-parte"]')))
            .toBe('Una voce che un altro piano chiede solo in parte non la prende: la pagina del piano la mostra fra le voci scoperte, con la cifra che resta.');
    });
});

// Coda 697: le due scritte che spiegano il pulsante spento stanno sotto il pulsante e si leggono anche al telefono, senza passare con il mouse.
describe('il pulsante «Configura riparto saldi» spento dice perché, sempre', () => {
    const perche = () => document.body.querySelector('[data-testid="perche-saldi-spenti"]');

    test('senza la gestione', async () => {
        await monta();
        form().gestione_id = null;
        await flushPromises();

        expect(testo(perche())).toBe('Prima scegli la gestione.');
        expect(perche()!.className).not.toMatch(/opacity-0|pointer-events-none|uppercase/);
    });

    test('con una gestione senza saldi', async () => {
        await monta();
        axios.get.mockImplementation(async () => ({ data: [] }));
        form().gestione_id = 36;
        await flushPromises();

        expect(testo(perche())).toBe('Nessun saldo da configurare.');
        expect(perche()!.className).not.toMatch(/opacity-0|pointer-events-none|uppercase/);
    });

    test('con i saldi non c\'è la scritta', async () => {
        await monta();
        expect(perche()).toBeNull();
    });
});

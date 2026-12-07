// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Caso: Ugo ha un debito pregresso di \u20ac 120,00 sull'unit\u00e0 1, Bice ha
 * un credito pregresso di \u20ac 30,00 sull'unit\u00e0 2. Ogni avviso mostra la
 * propria cifra e la rata scelta mostra la scadenza. La scelta separata
 * si ripristina per un solo segno. Si controllano anche il piano dei soli
 * saldi e la disponibilit\u00e0 del pulsante di configurazione.
 *
 * Cosa resta scoperto: il disegno a 375 px e il tema scuro a video;
 * il calcolo e l'emissione delle quote sono provati in PHP.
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
    axios.post.mockResolvedValue({ data: { date: ['2027-01-05', '2027-02-05', '2027-03-05'], preventivo_cents: 0 } });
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
const elemento = (id: string) => document.body.querySelector('[data-testid="' + id + '"]');
const testo = (el: Element | null) => (el?.textContent ?? '').replace(/\s+/g, ' ').trim();

describe('il pregresso dentro le rate', () => {
    test('debiti e crediti hanno ciascuno il proprio avviso e il proprio ripristino', async () => {
        await monta();
        expect(elemento('avviso-pregresso-debiti')).toBeNull();
        expect(elemento('avviso-pregresso-crediti')).toBeNull();

        form().pregresso.debiti.modo = 'prima_rata';
        form().pregresso.crediti.modo = 'esaurimento';
        await flushPromises();
        expect(testo(elemento('avviso-pregresso-debiti'))).toContain('Un debito di prima resta riconoscibile');
        expect(testo(elemento('avviso-pregresso-crediti'))).toContain('Un credito di prima riduce le rate e non si vede pi\u00f9 a parte.');
        expect(testo(elemento('avviso-pregresso-cifre-debiti'))).toBe('In questa gestione: \u20ac 120,00 di debiti, su 1 unit\u00e0.');
        expect(testo(elemento('avviso-pregresso-cifre-crediti'))).toBe('In questa gestione: \u20ac 30,00 di crediti, su 1 unit\u00e0.');

        (elemento('usa-la-rata-separata-debiti') as HTMLButtonElement).click();
        await flushPromises();
        expect(form().pregresso.debiti.modo).toBe('rata_zero');
        expect(form().pregresso.crediti.modo).toBe('esaurimento');
        expect(elemento('avviso-pregresso-debiti')).toBeNull();
        expect(elemento('avviso-pregresso-crediti')).not.toBeNull();
    });

    test('la rata scelta mostra la data nel menu e nell avviso dei debiti', async () => {
        await monta();
        form().pregresso.debiti.modo = 'rata';
        form().pregresso.debiti.rata = 3;

        await vi.waitFor(() => {
            expect(testo(elemento('pregresso-rata-debiti'))).toContain('Rata 3 \u00b7 05/03/2027');
        });
        expect(testo(elemento('avviso-pregresso-debiti'))).toContain('Il debito degli anni prima scade con la rata 3, il 05/03/2027, non con la prima.');
    });

    test('il piano dei soli saldi usa il metodo precompilato', async () => {
        await monta({ origine: 'saldi', gestione_id: 35, nome: 'Saldi 2025', numero_rate: 1, metodo_distribuzione: 'prima_rata', totale: 9000 });
        expect(elemento('pregresso-debiti')).toBeNull();
        expect(elemento('pregresso-crediti')).toBeNull();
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

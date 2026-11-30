// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La scheda della fattura: la riga addebitata a una sola unità ha la voce comune vuota e la voce dell'addebito in `conto_addebito` (la voce scelta, che
 * decide chi paga): la scheda la mostra come la voce della riga comune. Senza voce, lo dice: la spesa la decide il passaggio di proprietà. La riga
 * comune resta com'era. In testa, le righe sui dati già scritti che le regole di oggi non lascerebbero scrivere (`avvisiSulDato`), con la via.
 */

import { describe, expect, test, vi } from 'vitest';
import { shallowMount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    router: { visit: vi.fn(), post: vi.fn(), delete: vi.fn() },
    usePage: () => ({
        url: '/admin/gestionale/1/fatture/5',
        props: { flash: {}, errors: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } },
    }),
}));

(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const FatturaShow = (await import('./FatturaShow.vue')).default;

const voce = (nome: string, capitolo: string) => ({ id: 9, nome, parent: { id: 8, nome: capitolo } });

function monta(righe: unknown[], avvisiSulDato: string[] = []) {
    return shallowMount(FatturaShow, {
        props: {
            condominio: { id: 1, nome: 'Condominio Test' },
            condomini: [],
            esercizio: { id: 1, nome: 'Esercizio 2026' },
            fattura: {
                id: 5, numero_documento: 'F-1', data_documento: '2026-03-01', data_scadenza: '2026-03-31', stato_pagamento: 'aperta', stato_approvazione: 'approvata',
                fornitore: { ragione_sociale: 'Fabbro Test' }, righe, note_collegate: [], coperture: [], documenti: [], dati_extra: {},
            },
            utenteRatifica: null,
            motivoBloccoModifica: null,
            avvisiSulDato,
        },
        global: { renderStubDefaultSlot: true, mocks: { route: (nome: string) => `/${nome}` } },
    });
}

const testo = (w: ReturnType<typeof monta>) => w.text().replace(/\s+/g, ' ');

describe('FatturaShow — la voce della riga di un\'unità', () => {
    test('la riga di un\'unità mostra la voce dell\'addebito', () => {
        const w = monta([{ id: 1, descrizione: 'Serratura', importo_imponibile: 12000, importo_iva: 0, conto: null, immobile_id: 3, conto_addebito: voce('Serrature', 'Manutenzione') }]);

        expect(w.find('[data-testid="voce-della-riga-1"]').text().replace(/\s+/g, ' ')).toBe('Manutenzione › Serrature');
    });

    test('la riga di un\'unità senza voce lo dice', () => {
        const w = monta([{ id: 2, descrizione: 'Serratura', importo_imponibile: 12000, importo_iva: 0, conto: null, immobile_id: 3, conto_addebito: null }]);

        expect(w.find('[data-testid="voce-della-riga-2"]').text()).toBe('Senza voce: la paga il proprietario alla data della spesa');
    });

    test('la riga comune resta com\'era', () => {
        const w = monta([{ id: 3, descrizione: 'Pulizie', importo_imponibile: 30000, importo_iva: 0, conto: voce('Pulizie', 'Spese generali'), immobile_id: null }]);

        expect(w.find('[data-testid="voce-della-riga-3"]').text().replace(/\s+/g, ' ')).toBe('Spese generali › Pulizie');
        expect(testo(w)).not.toContain('Nessuna voce');
    });
});

describe('FatturaShow — l\'unità accanto alla voce', () => {
    const unita = { id: 3, interno: '3', nome: 'Rossi', etichetta: 'Int. 3' };

    test('la riga di un\'unità scrive l\'unità e poi la voce: «Int. 3 · Manutenzione › Serrature»', () => {
        const w = monta([{ id: 4, descrizione: 'Serratura', importo_imponibile: 12000, importo_iva: 0, conto: null, immobile_id: 3, immobile: unita, conto_addebito: voce('Serrature', 'Manutenzione') }]);

        expect(w.find('[data-testid="unita-della-riga-4"]').text()).toBe('Int. 3');
        expect(testo(w)).toContain('Int. 3 · Manutenzione › Serrature');
    });

    test('anche quando la voce non c\'è: «Int. 3 · Nessuna voce…»', () => {
        const w = monta([{ id: 5, descrizione: 'Serratura', importo_imponibile: 12000, importo_iva: 0, conto: null, immobile_id: 3, immobile: unita, conto_addebito: null }]);

        expect(testo(w)).toContain('Int. 3 · Senza voce: la paga il proprietario alla data della spesa');
    });

    test('la riga comune non ha un\'unità', () => {
        const w = monta([{ id: 6, descrizione: 'Pulizie', importo_imponibile: 30000, importo_iva: 0, conto: voce('Pulizie', 'Spese generali'), immobile_id: null, immobile: null }]);

        expect(w.find('[data-testid="unita-della-riga-6"]').exists()).toBe(false);
    });
});

describe('FatturaShow — i dati già scritti', () => {
    test('le righe sul dato compaiono in testa; senza, niente', () => {
        const avviso = 'Segnata come pregressa, ma la data è dentro la gestione «Ordinaria 2025/26» (01/11/2025 – 31/10/2026): se è una spesa di questa gestione, stornala e registrala di nuovo.';
        expect(testo(monta([], [avviso]))).toContain(avviso);
        expect(monta([]).find('[data-testid="avvisi-sul-dato"]').exists()).toBe(false);
    });
});

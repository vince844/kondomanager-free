// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il suggerimento sulla riga del compito dà il testo intero. La riga mostra l'inizio, che il server accorcia a 140 caratteri: prima il suggerimento ripeteva
 * quello, e di una «Richiesta di correzione dei dati» non si leggeva che cosa correggere.
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Link: { template: '<a><slot /></a>' },
}));

const RigaDelCompito = (await import('./RigaDelCompito.vue')).default;

const INTERO = 'Giulia Verdi (giulia@example.com) ha chiesto il 20/12/2026 di correggere: numero di telefono, indirizzo di residenza. Condominio: Via Verdi 12. '
    + 'Il numero nuovo è 333 0000000, l\'indirizzo è via Roma 8.';
const INIZIO = INTERO.slice(0, 140) + '…';

const incipit = (altro: Record<string, unknown>) => mount(RigaDelCompito, {
    props: {
        riga: {
            id: 1, title: 'Richiesta di correzione dei dati', titolo: 'Richiesta di correzione dei dati', sotto: INIZIO, sotto_dalla_descrizione: true, description: INTERO,
            date: '2026-12-20T09:00:00Z', giorno: '2026-12-20', giorni: -3, fascia: 'ultimi_30', gruppo: 'scaduti', condominio: 'Via Verdi 12', condominio_id: 7,
            type: 'richiesta_correzione_dati', azione: { testo: 'Apri la scheda', url: '/anagrafiche/1' }, context: {}, risposta: null, promemoria_a_parte: false,
            scadenza: null, fatto_spento: null, ...altro,
        },
        puoChiudere: true,
    } as never,
    global: { stubs: { MenuDelCompito: true } },
}).get('[data-testid="incipit"]');

describe('il suggerimento della riga sotto il titolo', () => {
    test('la riga ha l\'inizio, il suggerimento il testo intero', () => {
        const riga = incipit({});

        expect(riga.text()).toBe(INIZIO);
        expect(riga.attributes('title')).toBe(INTERO);
    });

    test('senza la descrizione resta la riga', () => {
        expect(incipit({ description: null }).attributes('title')).toBe(INIZIO);
    });
});

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Lo scadenzario F24 con lo storico dei vecchi esercizi (Coda 314, decisione 154.3).
 *
 * L'elenco mostra anche le deleghe versate, stornate e annullate degli esercizi passati, ognuna con il nome del suo esercizio;
 * il totale «Versato» è solo quello delle deleghe versate dell'esercizio corrente. La carta lo dice, così non lo si confronta
 * con la somma delle righe che si vedono.
 */

import { describe, expect, test, vi } from 'vitest';
import { shallowMount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    Link: { render: () => null },
    router: { post: vi.fn(), visit: vi.fn() },
    usePage: () => ({
        url: '/admin/gestionale/1/f24',
        props: { flash: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } },
    }),
}));

(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const F24List = (await import('./F24List.vue')).default;

function montaElenco(esercizio: { id: number; nome: string } | null, avvisi: { delega_id: number; messaggio: string }[] = [], nota_versato: string | null = null) {
    return shallowMount(F24List, {
        props: {
            condominio: { id: 1, nome: 'Condominio Test' } as any,
            condomini: [],
            esercizio,
            deleghe: { data: [], meta: { current_page: 1, per_page: 15, last_page: 1, total: 0 } },
            riepilogo: { da_versare_cents: 0, versato_cents: 20000, scadute: 0, prossima_scadenza: null, nota_versato },
            soglie: { appalti_cents: 50000, professionisti_cents: 10000 },
            da_calcolare: { numero: 0, totale_cents: 0 },
            fornitori_da_classificare: [],
            avvisi_ritenute_gia_versate: avvisi,
        },
        global: { renderStubDefaultSlot: true, mocks: { route: (nome: string) => `/${nome}` } },
    });
}

describe('F24List — il «Versato»', () => {
    test('Coda 314 — la carta del «Versato» dice di quale esercizio è il totale', () => {
        const paragrafi = montaElenco({ id: 9, nome: 'Esercizio 2027' }).findAll('p').map((p) => p.text().replace(/\s+/g, ' '));

        // Il totale, € 200,00, e subito sotto di che esercizio è.
        const posizione = paragrafi.indexOf('€ 200,00');
        expect(posizione, 'il totale del «Versato» non è stato trovato').toBeGreaterThan(-1);
        expect(paragrafi[posizione + 1]).toBe('dell\'esercizio «Esercizio 2027»');
    });

    test('Coda 314 — senza un esercizio la carta non dice di che esercizio è', () => {
        const paragrafi = montaElenco(null).findAll('p').map((p) => p.text().replace(/\s+/g, ' '));

        expect(paragrafi).toContain('€ 200,00');
        expect(paragrafi.some((t) => t.startsWith('dell\'esercizio «'))).toBe(false);
    });

    test('con una delega versata dopo la fine del suo esercizio, sotto il totale la riga che dice dove è contata', () => {
        const frase = 'Le deleghe del 2026 versate nel 2027 sono nel «Versato» del 2026.';

        expect(montaElenco({ id: 9, nome: 'Esercizio 2027' }, [], frase).get('[data-testid="nota-versato"]').text()).toBe(frase);
        expect(montaElenco({ id: 9, nome: 'Esercizio 2027' }).find('[data-testid="nota-versato"]').exists()).toBe(false);
    });
});

describe('F24List — la ritenuta già versata con un\'altra delega (Coda 754 (10), decisione 704)', () => {
    const messaggio = 'La ritenuta della fattura n. 12 di Edilnord è già stata versata con la delega del 16/12/2026 (il pagamento è stato poi stornato): non versarla di nuovo.';

    test('lo scadenzario dice la frase prima del versamento', () => {
        const pagina = montaElenco({ id: 9, nome: 'Esercizio 2026' }, [{ delega_id: 7, messaggio }]).text().replace(/\s+/g, ' ');

        expect(pagina).toContain('Ritenuta già versata con un\'altra delega');
        expect(pagina).toContain(messaggio);
    });

    test('senza avvisi il riquadro non c\'è', () => {
        expect(montaElenco({ id: 9, nome: 'Esercizio 2026' }).text()).not.toContain('Ritenuta già versata con un\'altra delega');
    });
});

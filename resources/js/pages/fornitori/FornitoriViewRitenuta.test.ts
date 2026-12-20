// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La scheda del fornitore in sola lettura (`FornitoriView.vue`) mostra la ritenuta che le fatture applicano, letta dal server con il motore
 * (`ritenuta_applicata`), non i campi grezzi: con il regime nuovo `perc_ritenuta` e `codice_tributo` sono vuoti, e la scheda stampava «0%» e «—» per
 * un fornitore al 20 % con il 1040. Le cifre del server, scritte qui a mano.
 *
 * Dalla decisione 947 la scheda è nella grafica nuova, nel riquadro «Ritenuta d'acconto» a destra; dove il server non manda
 * `ritenuta_applicata`, la scheda legge i campi grezzi con il nome del regime (`regimeRitenuta`): è l'ultima prova.
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    router: { get: vi.fn(), put: vi.fn(), post: vi.fn(), delete: vi.fn(), visit: vi.fn(), reload: vi.fn() },
    usePage: () => ({ url: '/admin/fornitori/9', props: { flash: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave, transChoice: (chiave: string) => chiave }));

const route = (nome: string) => `/${nome}`;
(globalThis as Record<string, unknown>).route = route;

const SchedaFornitore = (await import('./FornitoriView.vue')).default;
const passa = { template: '<div><slot /></div>' };

function scheda(fornitore: Record<string, unknown>, altro: Record<string, unknown> = {}) {
    return mount(SchedaFornitore as never, {
        props: { fornitore: { id: 9, ragione_sociale: 'Studio Bianchi', stato: 'attivo', soggetto_ritenuta: true, ...fornitore } as never, ...altro },
        global: {
            mocks: { route },
            stubs: {
                AppLayout: passa, FornitoreLayout: passa, TestaSchedaFornitore: true, GuidaSchedaFornitore: true,
                Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
            },
        },
    });
}

const cella = (w: ReturnType<typeof scheda>, nome: string) => w.find(`[data-test="${nome}"]`).text();

describe('la ritenuta nella scheda del fornitore', () => {
    test('lavoro autonomo: 20 % sull\'intero e il 1040, anche con i campi grezzi vuoti', () => {
        const w = scheda({ perc_ritenuta: null, codice_tributo: null, ritenuta_applicata: { regime: 'Lavoro autonomo — 20%', aliquota: 20, base: 100,
            codice_tributo: '1040', mancante: null, esclusa: null } });

        expect([cella(w, 'regime-ritenuta'), cella(w, 'aliquota-ritenuta'), cella(w, 'base-ritenuta'), cella(w, 'tributo-ritenuta')])
            .toEqual(['Lavoro autonomo — 20%', '20%', '100%', '1040']);
    });

    test('le provvigioni con la virgola; l\'appalto senza natura dice che il codice è da decidere; senza aliquota lo dice', () => {
        expect(cella(scheda({ ritenuta_applicata: { regime: 'Provvigioni', aliquota: 11.5, base: 50, codice_tributo: '1038', mancante: null, esclusa: null } }), 'aliquota-ritenuta'))
            .toBe('11,5%');
        expect(cella(scheda({ ritenuta_applicata: { regime: 'Appalto', aliquota: 4, base: 100, codice_tributo: 'Da decidere: serve la natura del percipiente',
            mancante: null, esclusa: null } }), 'tributo-ritenuta')).toBe('Da decidere: serve la natura del percipiente');
        expect(cella(scheda({ ritenuta_applicata: { regime: 'Percentuale scritta sulla scheda', aliquota: null, base: null, codice_tributo: null,
            mancante: 'Aliquota mancante', esclusa: null } }), 'aliquota-ritenuta')).toBe('Aliquota mancante');
    });

    test('il regime forfetario: la ritenuta esclusa, senza cifre', () => {
        const w = scheda({ ritenuta_applicata: { regime: 'Lavoro autonomo — 20%', aliquota: null, base: null, codice_tributo: null, mancante: null,
            esclusa: 'Regime forfetario' } });

        expect(cella(w, 'ritenuta-esclusa')).toBe('Esclusa: Regime forfetario');
        expect(w.find('[data-test="aliquota-ritenuta"]').exists()).toBe(false);
    });

    test('senza `ritenuta_applicata` legge i campi della scheda, con il nome del regime; un fornitore non soggetto lo dice', () => {
        const w = scheda({ perc_ritenuta: '20.00', perc_imponibile_ritenuta: '50.00', codice_tributo: '1040' }, { regimeRitenuta: 'Lavoro autonomo — 20%' });

        expect([cella(w, 'regime-ritenuta'), cella(w, 'aliquota-ritenuta'), cella(w, 'base-ritenuta'), cella(w, 'tributo-ritenuta')])
            .toEqual(['Lavoro autonomo — 20%', '20%', '50%', '1040']);

        const nonSoggetto = scheda({ soggetto_ritenuta: false });
        expect(nonSoggetto.find('[data-test="regime-ritenuta"]').exists()).toBe(false);
        expect(nonSoggetto.get('[data-card-ritenuta]').text()).toContain('Le sue fatture non hanno la ritenuta d\'acconto.');
    });
});

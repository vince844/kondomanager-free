// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * L'elenco dei piani rate di un esercizio terminato: «Nuovo piano rate» è spento e la riga sotto dice perché, con la frase del server (decisione 1081,
 * riga P01; 1.13.0-beta.2). Nell'esercizio in corso il pulsante porta alla creazione, come prima.
 *
 * Che cosa non copre: il rifiuto al salvataggio, che fa il server.
 */
import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

const pagina = vi.hoisted(() => ({ props: {} as Record<string, unknown> }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    router: { get: vi.fn(), post: vi.fn(), delete: vi.fn() },
    usePage: () => pagina,
    Link: { props: ['href'], template: '<a :href="href" v-bind="$attrs"><slot /></a>' },
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave }));
const rotta = (nome: string) => `/${nome}`;
(globalThis as Record<string, unknown>).route = rotta;

const Barra = (await import('./DataTableToolbar.vue')).default;

function monta(esercizio: Record<string, unknown>) {
    pagina.props = { filters: {}, meta: { per_page: 10 }, sort: null, direction: null, condominio: { id: 1 }, esercizio, auth: { user: { roles: [], permissions: [] } } };

    return mount(Barra as never, { props: { table: { reset: vi.fn(), getColumn: () => undefined } } as never, global: { mocks: { route: rotta } } });
}

describe('«Nuovo piano rate» e l\'esercizio della pagina', () => {
    test('nel terminato: spento, e la frase dice perché', () => {
        const w = monta({ id: 2, nome: 'Esercizio anno 2026', stato: 'terminato' });
        const pulsante = w.get('[data-testid="nuovo-piano"]');

        expect(pulsante.element.tagName).toBe('BUTTON');
        expect(pulsante.attributes('disabled')).toBeDefined();
        expect(w.get('[data-testid="nuovo-piano-spento"]').text())
            .toBe('I piani rate si creano nell\'anno in corso: l\'esercizio «Esercizio anno 2026», terminato, non ne riceve di nuovi.');
        expect(w.find('a[href*="piani-rate.create"]').exists()).toBe(false);
    });

    test('nell\'in corso: il collegamento alla creazione, senza frase', () => {
        const w = monta({ id: 3, nome: 'Esercizio anno 2027', stato: 'aperto' });

        expect(w.get('[data-testid="nuovo-piano"]').element.tagName).toBe('A');
        expect(w.find('[data-testid="nuovo-piano-spento"]').exists()).toBe(false);
    });
});

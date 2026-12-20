// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Coda 412 (a) — la casella di ricerca nasce con ciò che il server ha già applicato (la pagina ricaricata, un segnalibro): prima nasceva vuota sopra un
 * elenco filtrato. E la barra manda il nome del parametro che il server legge (le Casse mandavano `name`, il server filtra per `nome`).
 *
 * Che cosa non copre: le barre di comunicazioni e segnalazioni, pagine che si rifanno con la grafica nuova. Nei rami della grafica nuova non ci sono più
 * nemmeno quelle dei condomini e dei documenti del fornitore: la ricerca sta nella pagina nuova, e queste due righe si tolgono dall'elenco.
 */
import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

const inertia = vi.hoisted(() => ({ get: vi.fn() }));
const pagina = vi.hoisted(() => ({ props: {} as Record<string, unknown> }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    router: { get: inertia.get, post: vi.fn(), delete: vi.fn() },
    usePage: () => pagina,
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave }));
const rotta = (nome: string) => `/${nome}`;
(globalThis as Record<string, unknown>).route = rotta;

/** Le barre e il parametro che il loro controller legge. */
const BARRE: [string, string, () => Promise<{ default: unknown }>][] = [
    ['gestionale/scale', 'name', () => import('./gestionale/scale/DataTableToolbar.vue')],
    ['gestionale/tabelle', 'nome', () => import('./gestionale/tabelle/DataTableToolbar.vue')],
    ['gestionale/pianiRate', 'nome', () => import('./gestionale/pianiRate/DataTableToolbar.vue')],
    ['gestionale/esercizi', 'nome', () => import('./gestionale/esercizi/DataTableToolbar.vue')],
    ['gestionale/gestioni', 'nome', () => import('./gestionale/gestioni/DataTableToolbar.vue')],
    ['gestionale/pianiDeiConti', 'nome', () => import('./gestionale/pianiDeiConti/DataTableToolbar.vue')],
    ['gestionale/casse', 'nome', () => import('./gestionale/casse/DataTableToolbar.vue')],
    ['gestionale/palazzine', 'name', () => import('./gestionale/palazzine/DataTableToolbar.vue')],
    ['gestionale/immobili', 'nome', () => import('./gestionale/immobili/DataTableToolbar.vue')],
    ['gestionale/immobili/documenti', 'name', () => import('./gestionale/immobili/documenti/DataTableToolbar.vue')],
    ['anagrafiche', 'nome', () => import('./anagrafiche/DataTableToolbar.vue')],
    ['eventi', 'title', () => import('./eventi/DataTableToolbar.vue')],
    ['documenti/categories', 'name', () => import('./documenti/categories/DataTableToolbar.vue')],
];

async function monta(carica: () => Promise<{ default: unknown }>, filters: Record<string, unknown>) {
    pagina.props = {
        filters, meta: { per_page: 10 }, sort: null, direction: null, condominio: { id: 1 }, esercizio: { id: 2 }, immobile: { id: 3 },
        fornitore: { id: 4 }, auth: { user: { roles: [], permissions: [] } },
    };
    const barra = (await carica()).default;

    return mount(barra as never, {
        props: { table: { reset: vi.fn(), getColumn: () => undefined } } as never,
        global: { stubs: { Link: true }, mocks: { route: rotta } },
    });
}

beforeEach(() => {
    vi.useRealTimers();
    inertia.get.mockReset();
});

describe('Coda 412 (a) — le caselle di ricerca', () => {
    test.each(BARRE)('%s: la casella nasce con il valore del server, senza richieste', async (_, chiave, carica) => {
        const w = await monta(carica, { [chiave]: 'Scala A' });

        expect((w.find('input').element as HTMLInputElement).value).toBe('Scala A');
        await new Promise((r) => setTimeout(r, 400));
        expect(inertia.get).not.toHaveBeenCalled();
    });

    test.each(BARRE)('%s: scrivendo manda il parametro che il server legge', async (_, chiave, carica) => {
        const w = await monta(carica, {});

        expect((w.find('input').element as HTMLInputElement).value).toBe('');
        await w.find('input').setValue('Rossi');
        await new Promise((r) => setTimeout(r, 400));

        expect(inertia.get.mock.calls.at(-1)?.[1]).toMatchObject({ [chiave]: 'Rossi' });
    });
});

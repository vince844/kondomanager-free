// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * L'avviso della rubrica: «N persone non hanno più un'unità nel loro condominio», con i condomìni e il conteggio, «Ricevono ancora ciò che va «a tutti».»
 * e «Guardale», che filtra l'elenco con una visita parziale (`senza_unita=1`, i filtri di prima restano); con il filtro attivo, «Mostra tutte» lo toglie.
 * Senza nessuno da contare (`senza_unita` nullo) l'avviso non c'è. I conteggi li fa il server (`AnagraficaController::senzaUnita`).
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

const stato = vi.hoisted(() => ({ filters: {} as Record<string, unknown>, get: vi.fn() }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    router: { get: stato.get },
    usePage: () => ({ props: { flash: {}, filters: stato.filters, meta: { per_page: 20 }, sort: null, direction: null, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (k: string) => k }));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasPermission: () => true, hasRole: () => true }),
}));

(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const AnagraficheList = (await import('./AnagraficheList.vue')).default;

const passa = { template: '<div><slot /></div>' };
function monta(senzaUnita: unknown) {
    return mount(AnagraficheList, {
        props: { anagrafiche: [], meta: { current_page: 1, per_page: 20, last_page: 1, total: 0 }, senza_unita: senzaUnita } as never,
        global: { mocks: { route: (n: string) => `/${n}` }, stubs: { AppLayout: passa, PageHeaderGuide: true, DataTable: true, Alert: true } },
    });
}

const AVVISO = { totale: 3, condomini: [{ id: 1, nome: 'Via Roma 1', persone: 2 }, { id: 2, nome: 'Via Dei Platani 12', persone: 1 }] };

beforeEach(() => {
    stato.get.mockReset();
    stato.filters = {};
});

describe('l\'avviso di chi non ha più un\'unità', () => {
    test('dice quante sono, dove, che ricevono ancora ciò che va «a tutti»; «Guardale» filtra con una visita parziale', async () => {
        stato.filters = { nome: 'ro' };
        const w = monta(AVVISO);
        const avviso = w.find('[data-testid="avviso-senza-unita"]');

        expect(avviso.text()).toContain('3 persone non hanno più un\'unità nel loro condominio');
        expect(avviso.text()).toContain('Via Roma 1 (2) · Via Dei Platani 12 (1). Ricevono ancora ciò che va «a tutti».');
        await avviso.find('button').trigger('click');

        expect(avviso.find('button').text()).toBe('Guardale');
        const [url, parametri, opzioni] = stato.get.mock.calls[0];
        expect(url).toBe('/anagrafiche.index');
        expect(parametri).toMatchObject({ nome: 'ro', senza_unita: 1, page: 1 });
        expect(opzioni.only).toEqual(expect.arrayContaining(['anagrafiche', 'meta', 'filters', 'senza_unita']));
    });

    test('una persona sola: il singolare', () => {
        const w = monta({ totale: 1, condomini: [{ id: 1, nome: 'Via Roma 1', persone: 1 }] });

        expect(w.find('[data-testid="avviso-senza-unita"]').text()).toContain('1 persona non ha più un\'unità nel suo condominio');
        expect(w.find('[data-testid="avviso-senza-unita"]').text()).toContain('Riceve ancora ciò che va «a tutti».');
    });

    test('con molti condomìni ne nomina tre e conta gli altri, invece di un elenco lungo', () => {
        const molti = ['Aurora', 'Borea', 'Cedri', 'Dante', 'Elsa'].map((nome, i) => ({ id: i + 1, nome, persone: 1 }));
        const w = monta({ totale: 5, condomini: molti });
        const testo = w.find('[data-testid="avviso-senza-unita"]').text();

        expect(testo).toContain('Aurora (1) · Borea (1) · Cedri (1) e altri 2 condomìni. Ricevono ancora ciò che va «a tutti».');
        expect(testo).not.toContain('Dante');
        const quattro = monta({ totale: 4, condomini: molti.slice(0, 4) }).find('[data-testid="avviso-senza-unita"]').text();
        expect(quattro).toContain('Cedri (1) e un altro condominio.');
    });

    test('con il filtro attivo il pulsante è «Mostra tutte», e lo toglie', async () => {
        stato.filters = { senza_unita: '1', nome: 'ro' };
        const w = monta(AVVISO);
        const bottone = w.find('[data-testid="avviso-senza-unita"] button');

        expect(bottone.text()).toBe('Mostra tutte');
        await bottone.trigger('click');
        const [, parametri] = stato.get.mock.calls[0];
        expect(parametri).toMatchObject({ nome: 'ro', page: 1 });
        expect(parametri).not.toHaveProperty('senza_unita');
    });

    test('senza nessuno da contare l\'avviso non c\'è', () => {
        expect(monta(null).find('[data-testid="avviso-senza-unita"]').exists()).toBe(false);
    });
});

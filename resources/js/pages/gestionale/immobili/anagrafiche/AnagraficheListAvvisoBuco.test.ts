// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * L'avviso sopra la tabella dei titolari quando una riga scritta a mano conta dalla sua data al posto di chi è uscito senza un passaggio, e le righe entrate
 * dopo valgono più della sua quota: forse è un comproprietario da prima con la data sbagliata. Senza avvisi non c'è niente.
 *
 * Cosa NON copre: il server che decide quando l'avviso c'è (`BucoFraDueTitolariTest.php`).
 */

import { describe, expect, test, vi } from 'vitest';
import { shallowMount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { template: '<a><slot /></a>' },
    usePage: () => ({ props: { flash: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));

vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasPermission: () => true, hasRole: () => true }),
}));

(globalThis as unknown as { route: unknown }).route = (name: string) => `/${name}`;

const AnagraficheList = (await import('./AnagraficheList.vue')).default;

function monta(avvisi?: { nome: string; dal: string; al_posto_di: string }[]) {
    return shallowMount(AnagraficheList, {
        props: {
            condominio: { id: 1, nome: 'Condominio Demo' } as never,
            immobile: { id: 3, nome: 'Interno 3', interno: '3', anagrafiche: [] } as never,
            storico: { passaggi: 0, periodi_chiusi: 1, righe: [], gruppi: [], subentri: [] } as never,
            oggi: '2026-11-29',
            prospettoOneri: null,
            avvisi_buco: avvisi,
        },
        global: { renderStubDefaultSlot: true, mocks: { route: (name: string) => `/${name}` } },
    });
}

describe('AnagraficheList — chi conta al posto di chi è uscito', () => {
    test('la frase corta, con il nome, la data e chi è uscito', () => {
        const w = monta([{ nome: 'Gialli', dal: '2026-07-05', al_posto_di: 'Bianchi' }]);
        const avviso = w.find('[data-testid="avviso-buco"]');
        expect(avviso.exists()).toBe(true);
        expect(avviso.text().replace(/\s+/g, ' ')).toBe('Gialli conta dal 5 luglio 2026, al posto di Bianchi. Se è comproprietario da prima, correggi la sua data.');
    });

    test('senza avvisi non c\'è niente', () => {
        expect(monta([]).find('[data-testid="avviso-buco"]').exists()).toBe(false);
        expect(monta().find('[data-testid="avviso-buco"]').exists()).toBe(false);
    });
});

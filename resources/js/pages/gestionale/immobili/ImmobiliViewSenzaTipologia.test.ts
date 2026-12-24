// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La scheda di un'unità senza tipologia: l'importazione la lascia vuota quando non riconosce il nome, e la scheda si rompeva invece di aprirsi.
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

const ImmobiliView = (await import('./ImmobiliView.vue')).default;

function tipologiaScritta(tipologia: { id: number; nome: string } | null) {
    const w = shallowMount(ImmobiliView, {
        props: {
            condominio: { id: 1, nome: 'Condominio Demo' } as never,
            immobile: { id: 3, nome: 'Interno 3', interno: '3', piano: '1', superficie: null, tipologia, palazzina: null, scala: null } as never,
            storico: { passaggi: 0, periodi_chiusi: 0, annullati: 0, righe: [], gruppi: [], subentri: [] } as never,
        },
        global: { renderStubDefaultSlot: true },
    });

    return w.findAll('p').find((p) => p.text() === 'Tipologia')!.element.nextElementSibling!.textContent;
}

describe('ImmobiliView — la tipologia', () => {
    test('senza tipologia la scheda si apre e scrive «—»', () => {
        expect(tipologiaScritta(null)).toBe('—');
    });

    test('con la tipologia la scrive', () => {
        expect(tipologiaScritta({ id: 1, nome: 'Appartamento' })).toBe('Appartamento');
    });
});

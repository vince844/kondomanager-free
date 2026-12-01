// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/** Coda 900: la ricerca del libro giornale trova anche il nome di chi ha pagato (Coda 859), e il campo lo dice. */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => ({ props: { condominio: { id: 1 }, esercizio: { id: 2 }, tipiMovimento: [], stati: [], filters: {} } }),
}));
vi.mock('@/composables/permissions', () => ({ usePermission: () => ({ generateRoute: (n: string) => n }) }));
vi.mock('@/composables/useTabellaServer', () => ({ useTabellaServer: () => ({ filtra: vi.fn() }) }));

const Toolbar = (await import('./DataTableToolbar.vue')).default;

describe('la ricerca del libro giornale', () => {
    test('il campo nomina il protocollo, la causale e il nome', () => {
        const w = mount(Toolbar, { props: { table: {} as never } });

        expect(w.find('input').attributes('placeholder')).toBe('Cerca protocollo, causale o nome...');
    });
});

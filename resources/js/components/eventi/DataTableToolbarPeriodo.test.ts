// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Coda 111 — il filtro del periodo dell'agenda: scelti il primo e l'ultimo giorno uno dopo l'altro (entro i 300 ms di attesa della barra),
 * parte una sola richiesta, con tutti e due, nei numeri scelti sul calendario.
 *
 * La richiesta in volo che non si perde è in `composables/useTabellaServer.test.ts`; qui si prova la pagina: la barra, il calendario e la
 * richiesta che ne esce. Il fuso del test è quello di Roma: passando da Greenwich il giorno diventava quello di prima.
 *
 * Che cosa non copre: il calendario vero (qui è finto: si guarda ciò che la barra fa con il periodo che riceve), il tasto «Cancella» e gli
 * altri filtri.
 */
process.env.TZ = 'Europe/Rome';

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { enableAutoUnmount, mount } from '@vue/test-utils';
import { CalendarDate } from '@internationalized/date';

const inertia = vi.hoisted(() => ({ get: vi.fn() }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Link: { template: '<a><slot /></a>' },
    router: { get: inertia.get },
    usePage: () => ({ props: { filters: {}, meta: { per_page: 10 }, sort: null, direction: null } }),
}));
vi.mock('@/composables/permissions', () => ({ usePermission: () => ({ generateRoute: (n: string) => n, hasPermission: () => false }) }));
vi.mock('@/composables/useCategorieEventi', () => ({ useCategorieEventi: () => ({ categorie: [], isLoading: false, loadCategorie: vi.fn() }) }));

(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

import DataTableToolbar from './DataTableToolbar.vue';

const conIlSuoContenuto = { template: '<div><slot /></div>' };
const stubs = {
    Popover: conIlSuoContenuto,
    PopoverTrigger: conIlSuoContenuto,
    PopoverContent: conIlSuoContenuto,
    RangeCalendar: { name: 'RangeCalendar', props: ['modelValue'], emits: ['update:modelValue'], template: '<div />' },
};

enableAutoUnmount(afterEach);

beforeEach(() => {
    inertia.get.mockReset();
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
});
afterEach(() => vi.useRealTimers());

describe('il periodo scelto nel calendario dell\'agenda', () => {
    test('primo e ultimo giorno entro l\'attesa: una sola richiesta con date_from e date_to', async () => {
        const w = mount(DataTableToolbar as never, {
            props: { table: { getColumn: () => undefined } } as never,
            global: { stubs, mocks: { route: (n: string) => `/${n}` } },
        });
        const calendario = w.findComponent({ name: 'RangeCalendar' });

        // Il primo clic sceglie solo l'inizio; il secondo arriva prima che la barra chieda al server.
        calendario.vm.$emit('update:modelValue', { start: new CalendarDate(2026, 11, 1), end: undefined });
        await vi.advanceTimersByTimeAsync(100);
        expect(inertia.get).not.toHaveBeenCalled();
        calendario.vm.$emit('update:modelValue', { start: new CalendarDate(2026, 11, 1), end: new CalendarDate(2026, 11, 30) });
        await vi.advanceTimersByTimeAsync(1000);

        expect(inertia.get).toHaveBeenCalledTimes(1);
        expect(inertia.get.mock.calls[0][1]).toMatchObject({ date_from: '2026-11-01', date_to: '2026-11-30', page: 1 });
    });
});

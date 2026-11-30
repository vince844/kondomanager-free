// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La carta «Ultimi 7 giorni» dell'agenda: dice il periodo, non «Scaduti» (non conta le cose scadute), non è rossa, e cliccandola
 * chiede l'elenco dai sette giorni prima a oggi nel calendario di chi guarda.
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import EventiStats from './EventiStats.vue';

afterEach(() => vi.useRealTimers());

function monta() {
    return mount(EventiStats, {
        props: { stats: { next_seven_days: 0, next_fourteen_days: 0, next_twentyeight_days: 0, expired_last_seven_days: 3 } },
    });
}

describe('EventiStats — la carta «Ultimi 7 giorni»', () => {
    test('si chiama «Ultimi 7 giorni», mostra il numero e non è rossa', () => {
        const carta = monta().findAll('h3').at(0)!.element.closest('div.cursor-pointer')!;

        expect(carta.textContent).toContain('Ultimi 7 giorni');
        expect(carta.textContent).not.toMatch(/Scadut/i);
        expect(carta.textContent).toContain('3');
        expect(carta.outerHTML).not.toMatch(/red-\d/);
    });

    test('cliccandola chiede gli ultimi sette giorni fino a oggi, nel giorno di chi guarda', async () => {
        vi.useFakeTimers();
        vi.setSystemTime(new Date(2026, 10, 30, 0, 30));
        const pagina = monta();

        await pagina.findAll('div.cursor-pointer').at(0)!.trigger('click');

        expect(pagina.emitted('setFilter')![0]).toEqual([{ date_from: '2026-11-23', date_to: '2026-11-30' }]);
    });
});

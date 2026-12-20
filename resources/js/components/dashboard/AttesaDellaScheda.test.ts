// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * L'attesa di una scheda della dashboard dello studio (decisione 1446): lo spazio della scheda resta, i riquadri grigi non ci sono più, e solo se
 * l'attesa supera il ritardo degli elenchi compare l'icona degli elenchi (decisione 1345) con la sua frase.
 */
import { enableAutoUnmount, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { nextTick } from 'vue';
import { RITARDO_ICONA_CARICAMENTO } from '@/composables/useTabellaServer';
import AttesaDellaScheda from './AttesaDellaScheda.vue';

const monta = (props: { frase: string; compatta?: boolean }) =>
    mount(AttesaDellaScheda, {
        props,
        attrs: { 'data-caricamento-statistiche': '' },
        slots: { default: '<div data-posto class="h-80" />' },
    });

enableAutoUnmount(afterEach);
beforeEach(() => vi.useFakeTimers());
afterEach(() => vi.useRealTimers());

describe('AttesaDellaScheda', () => {
    test('una risposta veloce non mostra niente: prima del ritardo degli elenchi c\'è solo lo spazio, invisibile', async () => {
        const w = monta({ frase: 'Carico le cifre…' });
        await nextTick();
        vi.advanceTimersByTime(RITARDO_ICONA_CARICAMENTO - 1);
        await nextTick();

        expect(w.find('[data-icona-caricamento]').exists()).toBe(false);
        expect(w.attributes('data-caricamento-statistiche')).toBe('');
        expect(w.attributes('aria-busy')).toBe('true');
        expect(w.get('[data-posto]').element.parentElement!.classList.contains('invisible')).toBe(true);
        expect(w.find('.animate-pulse').exists()).toBe(false);
    });

    test('se l\'attesa si allunga compare il cerchio che gira con la frase, al posto di niente: lo spazio della scheda resta', async () => {
        const w = monta({ frase: 'Carico le cifre…' });
        await nextTick();
        vi.advanceTimersByTime(RITARDO_ICONA_CARICAMENTO);
        await nextTick();

        const icona = w.get('[data-icona-caricamento]');
        expect(icona.attributes('role')).toBe('status');
        expect(icona.text()).toBe('Carico le cifre…');
        expect(icona.find('.animate-spin.rounded-full.size-7').exists()).toBe(true);
        expect(w.find('[data-posto]').exists()).toBe(true);
        expect(w.find('.animate-pulse').exists()).toBe(false);
    });

    test('compatta, per un riquadro basso: il cerchio e la frase su una riga, in mezzo', async () => {
        const w = monta({ frase: 'Carico i condomini…', compatta: true });
        await nextTick();
        vi.advanceTimersByTime(RITARDO_ICONA_CARICAMENTO);
        await nextTick();

        const icona = w.get('[data-icona-caricamento]');
        expect(icona.text()).toBe('Carico i condomini…');
        expect(icona.find('.animate-spin.size-5').exists()).toBe(true);
        expect(icona.find('.sticky').exists()).toBe(false);
    });

    test('tolta prima del ritardo (i dati sono arrivati), l\'icona non compare più', async () => {
        const w = monta({ frase: 'Carico le scadenze…' });
        await nextTick();
        w.unmount();
        expect(vi.getTimerCount()).toBe(0);
    });
});

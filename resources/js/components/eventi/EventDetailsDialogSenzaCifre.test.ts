// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La finestra di un evento senza cifre (un'assemblea, la pulizia delle scale): dalla dashboard dello studio e dal portale.
 *
 * - È stretta e alta quanto serve; quella di una rata resta larga, con le due colonne.
 * - Dice ciò che dice la riga da cui si apre: quando, come si ripete, i condomìni, la categoria; la descrizione sotto, se c'è.
 * - Il giorno e l'ora vengono da `occurs_at`, l'unica forma che arriva anche al portale, e non cambiano con il fuso di chi guarda.
 *
 * Il disegno (colori, tema scuro, telefono) si guarda a video. Il `Dialog` è quello vero e si legge da `document.body`.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import EventDetailsDialog from '@/components/eventi/EventDetailsDialog.vue';

(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const evento = (campi: Record<string, unknown> = {}) => ({
    id: 7, title: 'Lettura dei contatori', description: null, occurs_at: '14/12/2026 alle 09:00',
    start_time: '2026-12-14T08:00:00.000000Z', end_time: '2026-12-14T09:00:00.000000Z', recurrence_id: null,
    categoria: { id: 2, name: 'Pulizia', colore: 'verde' }, condomini: [{ id: 3, nome: 'Condominio Aurora' }], meta: null, ...campi,
});

let pagina: VueWrapper | null = null;
async function apri(campi: Record<string, unknown> = {}): Promise<HTMLElement> {
    pagina = mount(EventDetailsDialog, { props: { isOpen: true, evento: evento(campi) }, attachTo: document.body });
    await flushPromises();
    return document.querySelector('[role="dialog"]')!;
}
const riga = (nome: string) => document.querySelector(`[data-${nome}]`)?.textContent?.trim() ?? null;

beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date('2026-12-11T10:00:00Z'));
});
afterEach(() => {
    pagina?.unmount();
    pagina = null;
    document.body.innerHTML = '';
    vi.useRealTimers();
});

describe('la finestra di un evento senza cifre', () => {
    test('è stretta, senza altezza minima, e dice quando, dove e che cosa', async () => {
        const finestra = await apri();

        expect(finestra.className).toContain('sm:max-w-md');
        expect(finestra.innerHTML).not.toContain('min-h-[450px]');
        expect(finestra.textContent).toContain('Lettura dei contatori');
        expect(riga('quando')).toBe('Lunedì 14 dicembre, 09:00 – 10:00');
        expect(riga('condomini')).toBe('Condominio Aurora');
        expect(riga('categoria')).toBe('Pulizia');
        expect(document.querySelector('[data-categoria] .bg-emerald-500')).not.toBeNull();
        expect(riga('serie')).toBeNull();
        expect(riga('descrizione')).toBeNull();
    });

    test('una rata resta larga, con le due colonne', async () => {
        const finestra = await apri({ meta: { type: 'scadenza_rata_condomino', numero_rata: 2, importo_originale: 15000, importo_restante: 15000, is_emitted: true } });

        expect(finestra.className).toContain('sm:max-w-5xl');
        expect(finestra.innerHTML).toContain('min-h-[450px]');
        expect(document.querySelector('[data-finestra-evento]')).toBeNull();
    });

    test.each([
        ['senza una fine', { end_time: null }, 'Lunedì 14 dicembre alle 09:00'],
        ['con la fine uguale all\'inizio', { end_time: '2026-12-14T08:00:00.000000Z' }, 'Lunedì 14 dicembre alle 09:00'],
        ['una scadenza senza ora', { occurs_at: '14/12/2026 alle 00:00', end_time: null }, 'Lunedì 14 dicembre, tutto il giorno'],
        ['un altro anno', { occurs_at: '14/01/2027 alle 09:00', end_time: null }, 'Giovedì 14 gennaio 2027 alle 09:00'],
        ['più giorni', { end_time: '2026-12-16T17:00:00.000000Z' }, 'Da lunedì 14 dicembre, 09:00, a mercoledì 16 dicembre, 18:00'],
    ])('quando: %s', async (_nome, campi, atteso) => {
        await apri(campi);
        expect(riga('quando')).toBe(atteso);
    });

    test('una serie dice come si ripete', async () => {
        await apri({ recurrence_id: 4, ricorrenza: { frequency: 'weekly', interval: 2, by_day: ['MO', 'TH'], until: null } });
        expect(riga('serie')).toBe('Ogni 2 settimane, il lunedì e il giovedì');
    });

    test('nel portale la serie arriva senza la regola: la riga non c\'è e il resto sì', async () => {
        await apri({ recurrence_id: 4 });
        expect(riga('serie')).toBeNull();
        expect(riga('quando')).toBe('Lunedì 14 dicembre, 09:00 – 10:00');
    });

    test('molti condomini: i primi due e quanti altri', async () => {
        await apri({ condomini: ['Aurora', 'Betulle', 'Cedri', 'Dalie'].map((nome, i) => ({ id: i, nome })) });
        expect(riga('condomini')).toBe('Aurora, Betulle e altri 2');
    });

    test('la descrizione sta sotto, e il cursore non finisce sulla «×»', async () => {
        const finestra = await apri({ description: 'Sala condominiale' });
        expect(riga('descrizione')).toBe('Sala condominiale');
        expect(document.activeElement).toBe(finestra);
    });
});

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La selezione degli elenchi dello studio per le azioni in blocco (decisione 946): «Seleziona tutti» prende solo le righe
 * con la casella, la selezione tiene solo le righe che ci sono ancora, e `invia` manda gli id con una visita parziale di
 * Inertia; dopo un'eliminazione si svuota, dopo un cambio di valore resta.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { nextTick, ref } from 'vue';

const spy = vi.hoisted(() => ({ post: vi.fn() }));

vi.mock('@inertiajs/vue3', () => ({ router: { post: spy.post } }));

const { useSceltaElenco } = await import('./useSceltaElenco');

type Riga = { id: number; singolo: boolean; is_featured: boolean };
const riga = (id: number, singolo = true): Riga => ({ id, singolo, is_featured: false });

beforeEach(() => {
    spy.post.mockReset();
});

describe('useSceltaElenco', () => {
    test('«Seleziona tutti» prende solo le righe sceglibili; alterna mette e toglie', () => {
        const righe = ref([riga(1), riga(2, false), riga(3)]);
        const s = useSceltaElenco(() => righe.value, (r) => r.singolo);

        s.tutti();
        expect(s.scelti.value).toEqual([1, 3]);
        expect(s.sceglibili.value.map((r) => r.id)).toEqual([1, 3]);

        s.alterna(righe.value[0]);
        expect(s.scelti.value).toEqual([3]);
        expect(s.scelto(righe.value[2])).toBe(true);
        expect(s.scelte.value.map((r) => r.id)).toEqual([3]);

        s.nessuno();
        expect(s.scelti.value).toEqual([]);
    });

    test('quando l\'elenco cambia restano scelte solo le righe che ci sono ancora', async () => {
        const righe = ref([riga(1), riga(2), riga(3)]);
        const s = useSceltaElenco(() => righe.value);
        s.tutti();

        righe.value = [riga(2), riga(4)];
        await nextTick();

        expect(s.scelti.value).toEqual([2]);
    });

    test('invia: gli id e i dati alla rotta, con la visita parziale e la cache da buttare', () => {
        const righe = ref([riga(1), riga(2)]);
        const s = useSceltaElenco(() => righe.value);
        s.tutti();

        s.invia('/admin/comunicazioni/evidenza-in-blocco', { in_evidenza: true }, {
            only: ['comunicazioni', 'flash'],
            tag: 'comunicazioni-elenco',
            ottimista: { prop: 'comunicazioni', cambia: () => ({ is_featured: true }) },
        });

        expect(spy.post).toHaveBeenCalledTimes(1);
        const [url, dati, opzioni] = spy.post.mock.calls[0];
        expect(url).toBe('/admin/comunicazioni/evidenza-in-blocco');
        expect(dati).toEqual({ ids: [1, 2], in_evidenza: true });
        expect(opzioni).toMatchObject({ only: ['comunicazioni', 'flash'], preserveState: true, preserveScroll: true, invalidateCacheTags: ['comunicazioni-elenco'] });
        // La card cambia subito, solo quelle scelte.
        const pagina = { comunicazioni: [riga(1), riga(2), riga(9)] };
        expect(opzioni.optimistic(pagina).comunicazioni.map((r: Riga) => r.is_featured)).toEqual([true, true, false]);

        // Mentre la richiesta è in corso non ne parte un'altra.
        expect(s.inCorso.value).toBe(true);
        s.invia('/x', {}, { only: [], tag: 't' });
        expect(spy.post).toHaveBeenCalledTimes(1);

        // Dopo un cambio di valore la selezione resta.
        opzioni.onSuccess();
        opzioni.onFinish();
        expect(s.scelti.value).toEqual([1, 2]);
        expect(s.inCorso.value).toBe(false);
    });

    test('dopo un\'eliminazione la selezione si svuota e la finestra si chiude', () => {
        const righe = ref([riga(1), riga(2)]);
        const s = useSceltaElenco(() => righe.value);
        const chiusa = vi.fn();
        s.alterna(righe.value[1]);

        s.invia('/admin/documenti/elimina-in-blocco', {}, { only: ['documenti'], tag: 'documenti-elenco', svuota: true, allaFine: chiusa });
        const opzioni = spy.post.mock.calls[0][2];
        expect(spy.post.mock.calls[0][1]).toEqual({ ids: [2] });
        expect(opzioni.optimistic).toBeUndefined();

        opzioni.onSuccess();
        opzioni.onFinish();
        expect(s.scelti.value).toEqual([]);
        expect(chiusa).toHaveBeenCalledTimes(1);
    });

    test('senza niente di scelto non parte nessuna richiesta', () => {
        const s = useSceltaElenco(() => [riga(1)]);
        s.invia('/x', {}, { only: [], tag: 't' });
        expect(spy.post).not.toHaveBeenCalled();
    });
});

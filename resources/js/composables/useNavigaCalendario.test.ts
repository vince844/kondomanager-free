// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Muoversi nel calendario dell'agenda (Coda 1055): nello stesso mese non parte nessuna richiesta, un mese precaricato compare con i suoi eventi, un mese
 * che non c'è si vede subito e gli eventi lo seguono.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { defineComponent, h, nextTick, reactive } from 'vue';
import { router } from '@inertiajs/vue3';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    router: { get: vi.fn(), replace: vi.fn(), prefetch: vi.fn(), getCached: vi.fn(() => null), flushByCacheTags: vi.fn() },
}));

const { useNavigaCalendario } = await import('./useNavigaCalendario');

const GENNAIO = { da: '2026-12-28', a: '2027-01-31' };
const FEBBRAIO = { da: '2027-02-01', a: '2027-02-28' };

type Opzioni = { only: string[]; showProgress: boolean; onNetworkError: () => void; onHttpException: () => void };

function avvia(iniziale: Record<string, unknown> = {}) {
    const stato = reactive({ modo: 'mese' as 'mese' | 'settimana' | 'giorno', giorno: '2027-01-12', periodo: GENNAIO as typeof GENNAIO | null, filtri: { search: '', category_id: [] as string[] }, righe: [] as unknown[], ...iniziale });
    let naviga!: ReturnType<typeof useNavigaCalendario>;
    const pagina = mount(defineComponent({
        setup() {
            naviga = useNavigaCalendario(() => 'http://localhost/admin/eventi', () => stato, '2027-01-12');
            naviga.tieniProntiIVicini(() => stato.righe);
            return () => h('div');
        },
    }));
    return { stato, naviga, pagina };
}

const ultimoReplace = () => vi.mocked(router.replace).mock.calls.at(-1)![0] as unknown as { url: string; props: (p: Record<string, unknown>) => Record<string, unknown> };
const ultimoGet = () => vi.mocked(router.get).mock.calls.at(-1) as unknown as [string, Record<string, unknown>, Opzioni];
const precaricati = () => vi.mocked(router.prefetch).mock.calls.map(([url]) => String(url));

beforeEach(() => {
    vi.useFakeTimers();
    for (const metodo of ['get', 'replace', 'prefetch', 'flushByCacheTags'] as const) vi.mocked(router[metodo]).mockClear();
    vi.mocked(router.getCached).mockReset().mockReturnValue(null);
});
afterEach(() => vi.useRealTimers());

describe('Nello stesso mese', () => {
    test('la settimana, un giorno e un’altra settimana cambiano nel browser, senza richieste', () => {
        const { naviga } = avvia();
        naviga.guarda('settimana', '2027-01-12');
        expect(ultimoReplace().url).toBe('/admin/eventi?vista=calendario&modo=settimana&giorno=2027-01-12');
        // La settimana a cavallo, dal 28 dicembre: è già nella griglia di gennaio.
        naviga.guarda('settimana', '2026-12-30');
        naviga.guarda('giorno', '2027-01-20');
        expect(router.get).not.toHaveBeenCalled();
        expect(ultimoReplace().props({ altro: 1, flash: { message: { type: 'success' }, esito: 2 } })).toEqual({
            altro: 1, modo: 'giorno', giorno: '2027-01-20', flash: { message: null, esito: 2 },
            filters: { vista: 'calendario', modo: 'giorno', giorno: '2027-01-20', search: null, category_id: [] },
        });
    });

    test('la ricerca e le categorie stanno nell’indirizzo, e l’avviso resta', () => {
        const { stato, naviga } = avvia();
        stato.filtri = { search: 'via Po', category_id: ['3', '5'] };
        naviga.scriviIndirizzo();
        expect(ultimoReplace().url).toBe('/admin/eventi?vista=calendario&modo=mese&giorno=2027-01-12&search=via+Po&category_id%5B%5D=3&category_id%5B%5D=5');
        expect(ultimoReplace().props({ flash: { message: 'ok' } }).flash).toEqual({ message: 'ok' });
        expect(router.get).not.toHaveBeenCalled();
    });
});

describe('Un altro mese', () => {
    test('non ancora arrivato: si vede subito, poi una sola richiesta per i suoi eventi', async () => {
        const { stato, naviga } = avvia();
        naviga.guarda('mese', '2027-02-01');
        expect(ultimoReplace().url).toContain('giorno=2027-02-01');
        expect(router.get).not.toHaveBeenCalled();

        stato.giorno = '2027-02-01';
        await nextTick();
        expect(naviga.arrivato.value).toBe(false);
        expect(ultimoGet()[0]).toBe('/admin/eventi?vista=calendario&modo=mese&giorno=2027-02-01');
        expect(ultimoGet()[2]).toMatchObject({ showProgress: false, only: expect.arrayContaining(['eventi', 'periodo', 'flash']) });

        stato.periodo = FEBBRAIO;
        await nextTick();
        expect(naviga.arrivato.value).toBe(true);
        expect(router.get).toHaveBeenCalledTimes(1);
    });

    test('già precaricato: arriva insieme ai suoi eventi, senza passare da una griglia vuota', () => {
        vi.mocked(router.getCached).mockReturnValue({} as never);
        const { naviga } = avvia();
        naviga.guarda('mese', '2027-02-01');
        expect(router.replace).not.toHaveBeenCalled();
        expect(ultimoGet()[0]).toContain('giorno=2027-02-01');
    });

    test('«Carico…» solo se ci mette un po’', async () => {
        const { stato, naviga } = avvia();
        stato.giorno = '2027-02-01';
        await nextTick();
        expect(naviga.lento.value).toBe(false);
        vi.advanceTimersByTime(601);
        expect(naviga.lento.value).toBe(true);
        stato.periodo = FEBBRAIO;
        await nextTick();
        expect(naviga.lento.value).toBe(false);
    });

    test('se gli eventi non arrivano lo dice, e si riprova; arrivati, l’errore sparisce', async () => {
        const { stato, naviga } = avvia();
        stato.giorno = '2027-02-01';
        await nextTick();
        ultimoGet()[2].onNetworkError();
        expect(naviga.fallito.value).toBe(true);
        naviga.riprova();
        expect(naviga.fallito.value).toBe(false);
        ultimoGet()[2].onHttpException();
        expect(naviga.fallito.value).toBe(true);
        stato.periodo = FEBBRAIO;
        await nextTick();
        expect(naviga.fallito.value).toBe(false);
    });

    test('una richiesta che non torna più: dopo dodici secondi si può riprovare', async () => {
        const { stato, naviga } = avvia();
        stato.giorno = '2027-02-01';
        await nextTick();
        vi.advanceTimersByTime(11_000);
        expect(naviga.fallito.value).toBe(false);
        vi.advanceTimersByTime(1_001);
        expect(naviga.fallito.value).toBe(true);
    });

    test('un’azione partita dal mese di prima riporta quegli eventi: quelli del mese che si guarda si richiedono', async () => {
        const { stato } = avvia({ giorno: '2027-02-01', periodo: FEBBRAIO });
        stato.periodo = GENNAIO;
        await nextTick();
        expect(ultimoGet()[0]).toContain('giorno=2027-02-01');
    });
});

describe('I mesi vicini', () => {
    test('si precaricano, e di nuovo dopo un’azione; entrando si butta la cache di prima', async () => {
        const { stato } = avvia();
        expect(router.flushByCacheTags).toHaveBeenCalledWith('agenda-calendario');
        vi.advanceTimersByTime(300);
        expect(precaricati()).toEqual([
            '/admin/eventi?vista=calendario&modo=mese&giorno=2027-02-01',
            '/admin/eventi?vista=calendario&modo=mese&giorno=2026-12-01',
        ]);
        expect(vi.mocked(router.prefetch).mock.calls[0][2]).toEqual({ cacheFor: '30s', cacheTags: ['agenda-calendario'] });
        stato.righe = [1];
        await nextTick();
        vi.advanceTimersByTime(300);
        expect(router.prefetch).toHaveBeenCalledTimes(4);
    });

    test('nella settimana solo quando la prossima esce dal mese arrivato', async () => {
        const { naviga } = avvia({ modo: 'settimana' });
        vi.advanceTimersByTime(300);
        expect(router.prefetch).not.toHaveBeenCalled();
        naviga.precarica('settimana', '2027-02-02');
        expect(precaricati()).toEqual(['/admin/eventi?vista=calendario&modo=settimana&giorno=2027-02-02']);
    });

    test('la pagina aperta al clic dall’elenco non chiede niente da sé: i suoi eventi stanno arrivando', async () => {
        const { stato, naviga } = avvia({ periodo: null });
        stato.giorno = '2027-01-13';
        await nextTick();
        vi.advanceTimersByTime(700);
        expect(router.get).not.toHaveBeenCalled();
        expect(router.prefetch).not.toHaveBeenCalled();
        expect(naviga.lento.value).toBe(true);
    });
});

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 412 (b) — la ricerca scritta mentre la precedente è in volo non si perde: parte quando quella finisce, con l'ultimo valore. E 412 (a): il valore
 * con cui nasce una casella di ricerca è quello che il server ha già applicato.
 *
 * Il router è finto e non chiude la richiesta da solo: la chiude la prova, con `finisci()`.
 */
import { beforeEach, describe, expect, test, vi } from 'vitest';

type Opzioni = { onSuccess?: () => void; onFinish?: (visita?: { cancelled?: boolean; interrupted?: boolean }) => void };

const inertia = vi.hoisted(() => ({
    get: vi.fn(),
    prefetch: vi.fn(),
    flushByCacheTags: vi.fn(),
    ascolti: {} as Record<string, ((evento: { detail: { visit: Record<string, unknown> } }) => void)[]>,
}));
const pagina = vi.hoisted(() => ({ props: {} as Record<string, unknown> }));

vi.mock('@inertiajs/vue3', () => ({
    router: {
        get: inertia.get,
        prefetch: inertia.prefetch,
        flushByCacheTags: inertia.flushByCacheTags,
        on: (tipo: string, fn: (evento: { detail: { visit: Record<string, unknown> } }) => void) => {
            (inertia.ascolti[tipo] ??= []).push(fn);
            return () => { inertia.ascolti[tipo] = inertia.ascolti[tipo].filter((f) => f !== fn); };
        },
    },
    usePage: () => pagina,
}));

const { useTabellaServer } = await import('./useTabellaServer');

const richieste = () => inertia.get.mock.calls.map((c) => c[1] as Record<string, unknown>);
/** La risposta dell'ultima richiesta: il server rimanda i filtri che ha applicato, poi la richiesta finisce. */
function finisci(visita?: { cancelled?: boolean; interrupted?: boolean }) {
    const [, parametri, opzioni] = inertia.get.mock.calls.at(-1) as [string, Record<string, unknown>, Opzioni];
    pagina.props = { ...pagina.props, filters: { ...(parametri.nome ? { nome: parametri.nome } : {}) } };
    opzioni.onSuccess?.();
    opzioni.onFinish?.(visita);
}

beforeEach(() => {
    inertia.get.mockReset();
    inertia.prefetch.mockReset();
    inertia.flushByCacheTags.mockReset();
    inertia.ascolti = {};
    pagina.props = { filters: {}, meta: { per_page: 10 }, sort: null, direction: null };
});

describe('Coda 412 (b) — la richiesta in volo non scarta la successiva', () => {
    test('la seconda ricerca parte dopo la prima, con il valore nuovo', () => {
        const { filtra } = useTabellaServer(() => '/elenco');

        filtra({ nome: 'Rossi' });
        filtra({ nome: 'Rosso' });
        expect(richieste()).toHaveLength(1);

        finisci();
        expect(richieste()).toHaveLength(2);
        expect(richieste()[1]).toMatchObject({ nome: 'Rosso', page: 1, per_page: 10 });
    });

    test('più ricerche mentre è in volo: parte solo l\'ultima', () => {
        const { filtra } = useTabellaServer(() => '/elenco');

        filtra({ nome: 'R' });
        filtra({ nome: 'Ro' });
        filtra({ nome: 'Ros' });
        finisci();
        finisci();

        expect(richieste().map((r) => r.nome)).toEqual(['R', 'Ros']);
    });

    test('svuotata la casella mentre è in volo: la seconda richiesta toglie il filtro', () => {
        const { filtra } = useTabellaServer(() => '/elenco');

        filtra({ nome: 'Rossi' });
        filtra({ nome: null });
        finisci();

        expect(richieste()).toHaveLength(2);
        expect(richieste()[1]).not.toHaveProperty('nome');
    });

    test('le modifiche in attesa si sommano: il filtro e l\'ordinamento viaggiano insieme', () => {
        const { filtra, vai } = useTabellaServer(() => '/elenco');

        filtra({ nome: 'A' });
        filtra({ nome: 'B' });
        vai({ sort: 'nome', direction: 'asc' });
        finisci();

        expect(richieste()[1]).toMatchObject({ nome: 'B', sort: 'nome', direction: 'asc' });
    });

    test.each([['annullata', { cancelled: true }], ['interrotta', { interrupted: true }]])(
        'la richiesta %s (si è andati altrove) non ne fa partire un\'altra, e la tabella torna libera', (_, visita) => {
            const { filtra } = useTabellaServer(() => '/elenco');

            filtra({ nome: 'Rossi' });
            filtra({ nome: 'Rosso' });
            const opzioni = inertia.get.mock.calls[0][2] as Opzioni;
            opzioni.onFinish?.(visita);
            expect(richieste()).toHaveLength(1);

            filtra({ nome: 'Verdi' });
            expect(richieste()).toHaveLength(2);
        });

    test('il «dopo» dell\'ultima modifica in attesa si chiama quando la sua richiesta è andata', () => {
        const dopo = vi.fn();
        const { filtra } = useTabellaServer(() => '/elenco');

        filtra({ nome: 'Rossi' });
        filtra({ nome: null }, dopo);
        finisci();
        expect(dopo).not.toHaveBeenCalled();
        finisci();
        expect(dopo).toHaveBeenCalledTimes(1);
    });
});

describe('Coda 412 (a) — il valore iniziale di una casella di ricerca', () => {
    test('è quello che il server ha applicato; senza filtro, o con un filtro a più valori, è vuoto', () => {
        pagina.props = { filters: { nome: 'Scala A', pagina: 3, ruoli: ['a', 'b'] } };
        const { filtroIniziale } = useTabellaServer(() => '/elenco');

        expect(filtroIniziale('nome')).toBe('Scala A');
        expect(filtroIniziale('pagina')).toBe('3');
        expect(filtroIniziale('ruoli')).toBe('');
        expect(filtroIniziale('name')).toBe('');
        pagina.props = {};
        expect(useTabellaServer(() => '/elenco').filtroIniziale('nome')).toBe('');
    });
});

/** Un evento globale di Inertia, come lo manda il router a ogni visita. */
const evento = (tipo: string, visit: Record<string, unknown>) => (inertia.ascolti[tipo] ?? []).forEach((fn) => fn({ detail: { visit } }));

describe('Le card che filtrano (12/12/2026): solo ciò che serve, risposta preparata, card accesa al clic', () => {
    test('con «only» la richiesta chiede solo le prop dell\'elenco, e la preparazione ha gli stessi parametri del clic', () => {
        pagina.props = { filters: { nome: 'Rossi' }, meta: { per_page: 20 }, sort: 'nome', direction: 'desc' };
        const only = ['righe', 'meta', 'filters', 'sort', 'direction', 'conteggi_card'];
        const { filtra, precaricaFiltro } = useTabellaServer(() => '/elenco', { only });

        precaricaFiltro({ card: 'da_pagare' });
        filtra({ card: 'da_pagare' });

        const [urlPreparata, opzioniPreparate, cache] = inertia.prefetch.mock.calls[0];
        const [urlClic, parametriClic, opzioniClic] = inertia.get.mock.calls[0];
        expect(urlPreparata).toBe(urlClic);
        expect(opzioniPreparate.data).toEqual(parametriClic);
        expect(parametriClic).toEqual({ nome: 'Rossi', per_page: 20, sort: 'nome', direction: 'desc', card: 'da_pagare', page: 1 });
        expect(opzioniPreparate.only).toEqual(only);
        expect(opzioniPreparate.method).toBe('get');
        expect(opzioniClic.only).toEqual(only);
        expect(cache).toMatchObject({ cacheFor: '15s' });
        expect(cache.cacheTags).toHaveLength(2);
    });

    test('senza «only» la richiesta resta intera, come prima', () => {
        const { filtra } = useTabellaServer(() => '/elenco');

        filtra({ card: 'tutti' });

        expect(inertia.get.mock.calls[0][2]).not.toHaveProperty('only');
    });

    test('niente preparazione mentre la tabella aspetta una risposta', () => {
        const { filtra, precaricaFiltro } = useTabellaServer(() => '/elenco');

        filtra({ card: 'a' });
        precaricaFiltro({ card: 'b' });
        expect(inertia.prefetch).not.toHaveBeenCalled();

        finisci();
        precaricaFiltro({ card: 'b' });
        expect(inertia.prefetch).toHaveBeenCalledTimes(1);
    });

    test('una tabella che non prepara niente non ascolta le visite', () => {
        const { filtra } = useTabellaServer(() => '/elenco');

        filtra({ card: 'a' });
        finisci();

        expect(inertia.ascolti.finish ?? []).toHaveLength(0);
        expect(inertia.flushByCacheTags).not.toHaveBeenCalled();
    });

    test('un\'eliminazione butta i dati preparati, anche quelli che arrivano dopo: il clic successivo va al server', () => {
        const { filtra, precaricaFiltro } = useTabellaServer(() => '/elenco');

        precaricaFiltro({ card: 'b' });
        const [etichetta, diGenerazione] = inertia.prefetch.mock.calls[0][2].cacheTags as string[];
        expect(diGenerazione).toBe(`${etichetta}@0`);

        evento('finish', { id: 'canc-1', method: 'delete' });
        expect(inertia.flushByCacheTags).toHaveBeenLastCalledWith(etichetta);

        filtra({ card: 'b' });
        expect(inertia.flushByCacheTags).toHaveBeenLastCalledWith([`${etichetta}@0`]);
    });

    test('le visite della tabella e le preparazioni non rendono vecchio niente', () => {
        const { filtra, precaricaFiltro } = useTabellaServer(() => '/elenco');

        precaricaFiltro({ card: 'a' });
        filtra({ card: 'a' });
        (inertia.get.mock.calls[0][2] as { onBefore: (v: { id: string }) => void }).onBefore({ id: 'mia-1' });
        evento('finish', { id: 'prep-1', method: 'get', prefetch: true });
        evento('finish', { id: 'mia-1', method: 'get' });
        finisci();
        precaricaFiltro({ card: 'b' });
        filtra({ card: 'b' });

        expect(inertia.flushByCacheTags).not.toHaveBeenCalled();
        expect(inertia.prefetch.mock.calls[1][2].cacheTags[1]).toMatch(/@0$/);
    });

    test('la fine della preparazione, che Inertia annuncia come una visita qualunque, non butta ciò che ha preparato', () => {
        const { filtra, precaricaFiltro } = useTabellaServer(() => '/elenco');

        precaricaFiltro({ card: 'b' });
        (inertia.prefetch.mock.calls[0][1] as { onBefore: (v: { id: string }) => void }).onBefore({ id: 'prep-2' });
        evento('finish', { id: 'prep-2', method: 'get', prefetch: false });
        filtra({ card: 'b' });

        expect(inertia.flushByCacheTags).not.toHaveBeenCalled();
    });

    test('la card si accende al clic; arrivata la risposta comanda il server; annullata la richiesta torna com\'era', () => {
        pagina.props = { filters: { card: null } };
        const { filtra, filtroMostrato } = useTabellaServer(() => '/elenco');

        filtra({ card: 'da_pagare' });
        expect(filtroMostrato('card')).toBe('da_pagare');

        pagina.props = { filters: { card: 'senza_iban' } };
        expect(filtroMostrato('card')).toBe('senza_iban');
        (inertia.get.mock.calls[0][2] as { onFinish: () => void }).onFinish();

        filtra({ card: 'con_ritenuta' });
        expect(filtroMostrato('card')).toBe('con_ritenuta');
        const opzioni = inertia.get.mock.calls[1][2] as { onFinish: (v: { cancelled: boolean }) => void };
        opzioni.onFinish({ cancelled: true });
        expect(filtroMostrato('card')).toBe('senza_iban');
    });

    test('un errore del server rimette la card com\'era', () => {
        pagina.props = { filters: {} };
        const { filtra, filtroMostrato } = useTabellaServer(() => '/elenco');

        filtra({ card: 'da_pagare' });
        (inertia.get.mock.calls[0][2] as { onHttpException: () => void }).onHttpException();

        expect(filtroMostrato('card')).toBeUndefined();
    });

    test('l\'icona del caricamento compare solo se l\'attesa supera il quarto di secondo', async () => {
        vi.useFakeTimers();
        try {
            const { filtra, caricamentoVisibile } = useTabellaServer(() => '/elenco');

            filtra({ card: 'a' });
            await vi.advanceTimersByTimeAsync(200);
            expect(caricamentoVisibile.value).toBe(false);
            await vi.advanceTimersByTimeAsync(100);
            expect(caricamentoVisibile.value).toBe(true);

            // Accesa da 50 ms: resta fino a 300, perché l'elenco nuovo non compaia e sparisca in un lampo.
            finisci();
            await vi.advanceTimersByTimeAsync(249);
            expect(caricamentoVisibile.value).toBe(true);
            await vi.advanceTimersByTimeAsync(1);
            expect(caricamentoVisibile.value).toBe(false);

            filtra({ card: 'b' });
            await vi.advanceTimersByTimeAsync(100);
            finisci();
            await vi.advanceTimersByTimeAsync(500);
            expect(caricamentoVisibile.value).toBe(false);
        } finally {
            vi.useRealTimers();
        }
    });

    test('accesa da più del minimo, l\'icona sparisce appena arriva la risposta; un clic nuovo mentre resta la tiene accesa', async () => {
        vi.useFakeTimers();
        try {
            const { filtra, caricamentoVisibile } = useTabellaServer(() => '/elenco');

            filtra({ card: 'a' });
            await vi.advanceTimersByTimeAsync(900);
            finisci();
            await vi.advanceTimersByTimeAsync(0);
            expect(caricamentoVisibile.value).toBe(false);

            filtra({ card: 'b' });
            await vi.advanceTimersByTimeAsync(260);
            finisci();
            filtra({ card: 'c' });
            await vi.advanceTimersByTimeAsync(600);
            expect(caricamentoVisibile.value).toBe(true);
            finisci();
            await vi.advanceTimersByTimeAsync(0);
            expect(caricamentoVisibile.value).toBe(false);
        } finally {
            vi.useRealTimers();
        }
    });
});

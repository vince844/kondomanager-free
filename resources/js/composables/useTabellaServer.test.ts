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

const inertia = vi.hoisted(() => ({ get: vi.fn() }));
const pagina = vi.hoisted(() => ({ props: {} as Record<string, unknown> }));

vi.mock('@inertiajs/vue3', () => ({ router: { get: inertia.get }, usePage: () => pagina }));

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

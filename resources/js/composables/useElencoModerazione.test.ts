// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Allegati e commenti dello studio (12/12/2026): passando sopra una card si prepara la stessa richiesta del clic, e la card si accende al clic.
 */
import { beforeEach, describe, expect, test, vi } from 'vitest';
import type { FiltriModerazione } from './useElencoModerazione';

const inertia = vi.hoisted(() => ({ get: vi.fn(), prefetch: vi.fn(), flushByCacheTags: vi.fn(), on: vi.fn(() => () => {}) }));
vi.mock('@inertiajs/vue3', () => ({ router: inertia }));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const { useElencoModerazione } = await import('./useElencoModerazione');

const vuoti: FiltriModerazione = { cerca: '', stato: '', card: '', filtri: ['pdf'], tipo: '', condominio_id: null, dal: '', al: '' };
let filtri: FiltriModerazione;
const elenco = () => useElencoModerazione({ rotta: 'admin.allegati.index', filtri: () => filtri, perPage: () => 25, only: ['allegati', 'filtri', 'flash'] });

beforeEach(() => {
    Object.values(inertia).forEach((f) => f.mockClear());
    filtri = { ...vuoti };
});

describe('useElencoModerazione — la preparazione e la card accesa al clic', () => {
    test('la preparazione ha l\'indirizzo, i parametri e le prop del clic', () => {
        const { vai, precarica } = elenco();

        precarica({ card: 'questo_mese' });
        vai({ card: 'questo_mese' });

        const [urlPreparata, opzioni] = inertia.prefetch.mock.calls[0];
        const [urlClic, dati, opzioniClic] = inertia.get.mock.calls[0];
        expect(urlPreparata).toBe(urlClic);
        expect(opzioni.data).toEqual(dati);
        expect(dati).toEqual({ card: 'questo_mese', filtri: ['pdf'], per_page: 25, page: 1 });
        expect(opzioni.only).toEqual(opzioniClic.only);
    });

    test('la card si accende al clic e lascia il posto ai filtri del server quando arrivano', () => {
        const { vai, filtroMostrato } = elenco();

        vai({ card: 'questo_mese' });
        expect(filtroMostrato('card')).toBe('questo_mese');

        filtri = { ...vuoti, card: 'altro' };
        expect(filtroMostrato('card')).toBe('altro');
    });

    test('un filtro tolto si mostra vuoto come lo rimanda il server, non nullo', () => {
        const { vai, filtroMostrato } = elenco();

        vai({ filtri: null, card: null });

        expect(filtroMostrato('filtri')).toEqual([]);
        expect(filtroMostrato('card')).toBe('');
    });

    test('annullata la richiesta, la card torna com\'era', () => {
        const { vai, filtroMostrato } = elenco();

        vai({ card: 'questo_mese' });
        (inertia.get.mock.calls[0][2] as { onFinish: (v: { cancelled: boolean }) => void }).onFinish({ cancelled: true });

        expect(filtroMostrato('card')).toBe('');
    });
});

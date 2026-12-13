// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La rata che la chiusura dell'esercizio ha portato nel nuovo (1.13.0-beta.3): nell'elenco del condòmino non è «Pagato», perché nessuno ha versato quella
 * parte. Non copre la finestra del promemoria e la pagina del piano.
 */
import { describe, expect, it } from 'vitest';
import { useEventStyling } from '@/composables/useEventStyling';

const { getEventStyle } = useEventStyling();

const promemoria = (meta: Record<string, unknown>) => ({ start_time: '2026-12-05T00:00:00', meta: { type: 'scadenza_rata_condomino', numero_rata: 4, is_emitted: true, status: 'paid',
    importo_originale: 30000, importo_pagato: 30000, importo_restante: 0, ...meta } });

describe('la rata riportata nel nuovo esercizio', () => {
    it('dice dove è stata riportata, anche se una parte era pagata', () => {
        expect(getEventStyle(promemoria({ importo_versato: 10000, importo_riportato: 20000, riportata_nel: '2027' })).label).toBe('Riportata nel 2027');
        expect(getEventStyle(promemoria({ importo_versato: 0, importo_riportato: 30000, riportata_nel: '2026/2027' })).label).toBe('Riportata nel 2026/2027');
    });

    it('una rata pagata davvero resta «Pagato»', () => {
        expect(getEventStyle(promemoria({ importo_versato: 30000 })).label).toBe('Pagato');
    });
});

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { describe, expect, test } from 'vitest';
import { statoDelVersamentoParziale } from './legendaDelleRate';
import type { RataNelGrafico } from '@/types/portale';

/**
 * La voce «versata in parte» della legenda della linea delle rate (tappa 14, scelta D8): c'è solo con un giorno pagato in parte, e il suo cerchio è
 * rosso se quel giorno è scaduto, arancio altrimenti. La stessa regola della Casa.
 */

const giorno = (stato: RataNelGrafico['stato'], importo: number, versato?: number): RataNelGrafico =>
    ({ etichetta: '05/01', importo, stato, pagata_il: null, passata: false, versato }) as RataNelGrafico;

describe('statoDelVersamentoParziale', () => {
    test('senza giorni pagati in parte non c\'è la voce', () => {
        expect(statoDelVersamentoParziale([])).toBeNull();
        expect(statoDelVersamentoParziale([giorno('pagata', 1000, 1000), giorno('scaduta', 1000, 0), giorno('non_emessa', 1000)])).toBeNull();
    });

    test('un giorno scaduto pagato in parte: rosso', () => {
        expect(statoDelVersamentoParziale([giorno('pagata', 1000, 1000), giorno('scaduta', 16203, 16094)])).toBe('scaduta');
    });

    test('un giorno da pagare, o pagato in parte e non scaduto: arancio', () => {
        expect(statoDelVersamentoParziale([giorno('da_pagare', 1000, 400)])).toBe('da_pagare');
        expect(statoDelVersamentoParziale([giorno('parziale', 1000, 400)])).toBe('da_pagare');
    });

    test('conta il primo giorno pagato in parte, nell\'ordine della linea', () => {
        expect(statoDelVersamentoParziale([giorno('da_pagare', 1000, 400), giorno('scaduta', 1000, 400)])).toBe('da_pagare');
    });

    test('un versato pari all\'importo, o oltre, non è «in parte»', () => {
        expect(statoDelVersamentoParziale([giorno('scaduta', 1000, 1000), giorno('da_pagare', 1000, 1200)])).toBeNull();
    });
});

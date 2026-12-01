// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 900: il programma non ha la riconciliazione bancaria (lo dice la guida della situazione patrimoniale), quindi i riquadri in testa a «Risorse e
 * fondi» e ai movimenti non la promettono. Letti nel sorgente; le traduzioni della stessa frase stanno in `TestiDelProgrammaTest`.
 */

import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, test } from 'vitest';

const sorgente = (file: string) => readFileSync(resolve(process.cwd(), file), 'utf8');

describe('nessun riquadro promette la riconciliazione', () => {
    test.each(['resources/js/pages/gestionale/casse/CasseList.vue', 'resources/js/pages/gestionale/movimenti/MovimentiList.vue'])('%s', (file) => {
        expect(sorgente(file)).not.toMatch(/riconcilia/i);
    });

    test('«Conti correnti» dice dove finisce l\'IBAN', () => {
        expect(sorgente('resources/js/pages/gestionale/casse/CasseList.vue'))
            .toContain('l\\\'IBAN si può mettere nelle lettere, per il bonifico, e compare nella distinta dei pagamenti.');
    });
});

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, test } from 'vitest';

// Coda 319: le percentuali delle detrazioni cambiano con le leggi di bilancio; le etichette dicono solo il tipo.
describe('le etichette delle detrazioni nei moduli del pagamento', () => {
    test.each(['PagamentoNew.vue', 'PagamentoEdit.vue'])('%s non scrive percentuali', (file) => {
        const sorgente = readFileSync(resolve(__dirname, file), 'utf8');
        const etichette = [...sorgente.matchAll(/value:\s*'(ristrutturazione|ecobonus|sismabonus|superbonus|altro)',\s*label:\s*'([^']*)'/g)];

        expect(etichette.length).toBeGreaterThanOrEqual(4);
        for (const [, , etichetta] of etichette) {
            expect(etichetta).not.toContain('%');
        }
    });
});

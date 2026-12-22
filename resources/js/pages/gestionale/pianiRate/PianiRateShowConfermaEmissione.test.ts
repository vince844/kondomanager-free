// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La finestra «Conferma emissione» del piano resta nello schermo anche con molti acconti. Il caso: 25 condòmini con un acconto da € 200,00; prima la
 * finestra era alta 2.126 px su uno schermo di 767, il titolo usciva in alto e «Emetti ora» 600 px sotto il bordo, e non si poteva più emettere. Ora il
 * corpo della finestra scorre (il titolo e i pulsanti stanno fuori dal corpo, in `ConfirmDialog`), e l'elenco delle persone scorre dentro il riquadro.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, test } from 'vitest';

const pagina = readFileSync(resolve(__dirname, 'PianiRateShow.vue'), 'utf-8');

describe('la finestra «Conferma emissione» con molti acconti', () => {
    test('il corpo della finestra ha un\'altezza massima legata allo schermo e scorre', () => {
        const blocco = pagina.slice(pagina.indexOf('title="Conferma emissione"'));
        const corpo = blocco.match(/<div data-testid="corpo-conferma-emissione" class="([^"]*)"/);
        expect(corpo, 'il corpo della finestra non c\'è').not.toBeNull();
        expect(corpo![1]).toContain('max-h-[calc(100dvh-11rem)]');
        expect(corpo![1]).toContain('overflow-y-auto');
        // Più larga della conferma di serie (512 px): 672 px, così le righe delle persone stanno su una riga sola.
        expect(blocco.slice(0, blocco.indexOf('>'))).toContain('size="lg"');
        // Il riquadro dell'acconto sta dentro il corpo che scorre.
        expect(blocco.indexOf('<AccontiDaScalare')).toBeGreaterThan(blocco.indexOf('corpo-conferma-emissione'));
    });
});

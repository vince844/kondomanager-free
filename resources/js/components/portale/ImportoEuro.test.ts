// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * Un importo: `ImportoEuro` riceve `centesimi` e scrive gli euro con il simbolo davanti, in `[data-importo]`, con le
 * cifre allineate (`tabular-nums`) e mai con un carattere a spaziatura fissa. Non divide per cento da sé: usa
 * `useCurrencyFormatter`.
 */

import { describe, expect, test } from 'vitest';
import { mount } from '@vue/test-utils';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

const ImportoEuro = (await import('./ImportoEuro.vue')).default;

const scritto = (centesimi: number) => mount(ImportoEuro, { props: { centesimi } as never }).find('[data-importo]');

describe('ImportoEuro', () => {
    test.each([[24500, '€ 245,00'], [0, '€ 0,00'], [99, '€ 0,99'], [123456, '€ 1.234,56']])('%i centesimi sono %s', (centesimi, atteso) => {
        expect(scritto(centesimi).text().split(String.fromCharCode(160)).join(' ')).toBe(atteso);
    });

    test('le cifre sono allineate, senza il carattere a spaziatura fissa', () => {
        const classi = scritto(100).classes();

        expect(classi).toContain('tabular-nums');
        expect(classi).not.toContain('font-mono');
    });

    test('la conversione in euro è quella del programma, non una divisione scritta qui', () => {
        const sorgente = readFileSync(resolve(process.cwd(), 'resources/js/components/portale/ImportoEuro.vue'), 'utf8');

        expect(sorgente).toContain('useCurrencyFormatter');
        expect(sorgente).not.toMatch(/\/\s*100\b/);
    });
});

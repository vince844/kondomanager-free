// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, test } from 'vitest';

/**
 * Nel portale niente viola (decisione 1515, scelta D15 della tappa 14): la guardia legge i file di «La mia posizione» e quelli che la pagina mostra, e
 * non vi trova classi viola, indaco, porpora o fucsia. Le assemblee stanno nell'azzurro, la nota delle rate nel grigio.
 */

const RADICE = join(__dirname, '..', '..', '..');

const FILE = [
    'pages/portale/posizione/Posizione.vue',
    'components/portale/DaPagareAdesso.vue',
    'components/portale/RateDellUnita.vue',
    'components/portale/GuidaDellaPosizione.vue',
    'components/portale/ModuloDelBonifico.vue',
    'components/portale/CheCosaPaghi.vue',
    'components/portale/GestioneAParte.vue',
    'components/portale/GraficoDeiMesi.vue',
    'components/portale/PosizioneNonDisponibile.vue',
    'components/portale/casa/LegendaDelleRate.vue',
    'components/portale/casa/LineaDelleRate.vue',
    'lib/portale/posizione.ts',
    'lib/portale/grafici.ts',
    'lib/portale/legendaDelleRate.ts',
];

const VIOLA = /\b(?:[a-z0-9-]+:)*(?:bg|text|border|ring|fill|stroke|divide|from|to|via|outline|decoration|shadow|accent|caret)-(?:violet|indigo|purple|fuchsia)-\d{2,3}\b/g;

describe('«La mia posizione» senza viola (decisione 1515)', () => {
    test.each(FILE)('%s', (file) => {
        const trovate = readFileSync(join(RADICE, file), 'utf8').match(VIOLA) ?? [];

        expect(trovate, file).toEqual([]);
    });

    test('la guardia riconosce il viola', () => {
        expect('class="bg-violet-600 dark:bg-violet-400 md:text-indigo-700"'.match(VIOLA)).toEqual(['bg-violet-600', 'dark:bg-violet-400', 'md:text-indigo-700']);
    });
});

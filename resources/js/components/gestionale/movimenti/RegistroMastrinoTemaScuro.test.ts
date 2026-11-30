// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 552: il registro di contabilità e il mastrino col tema scuro erano una lastra bianca con il testo grigio chiaro. Ogni classe chiara dei loro
 * file ha la coppia scura nella stessa stringa.
 *
 * Che cosa non copre: il contrasto vero a video. I colori dei badge di categoria e di stato vengono dal Libro Giornale (`scritture/columns.ts`): li guarda `ElenchiTemaScuro.test.ts`.
 */
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, test } from 'vitest';
import { chiareSenzaCoppia, righeSenzaCoppiaScura } from '@/test/coppieTemaScuro';

const RADICE = join(__dirname, '../../..');

const FILE = [
    ...['registroContabilita', 'mastrino'].flatMap((cartella) => ['Datatable.vue', 'DataTableToolbar.vue', 'RigaEspansa.vue', 'columns.ts']
        .map((f) => `components/gestionale/movimenti/${cartella}/${f}`)),
    'pages/gestionale/movimenti/mastrino/Show.vue',
    'pages/gestionale/movimenti/registroContabilita/List.vue',
];

describe('registro di contabilità e mastrino nel tema scuro', () => {
    test.each(FILE)('%s non ha classi chiare senza la coppia scura', (file) => {
        expect(righeSenzaCoppiaScura(readFileSync(join(RADICE, file), 'utf8'), { vue: file.endsWith('.vue') })).toEqual([]);
    });
});

describe('la lettura delle coppie', () => {
    test('trova sfondi, testi e bordi chiari senza coppia, e accetta la coppia nella stessa stringa', () => {
        expect(chiareSenzaCoppia('bg-white text-slate-500 border-slate-200')).toEqual(['bg-white', 'text-slate-500', 'border-slate-200']);
        expect(chiareSenzaCoppia('bg-white dark:bg-slate-950 text-slate-500 dark:text-slate-400 border border-slate-200 dark:border-slate-800')).toEqual([]);
        expect(chiareSenzaCoppia('hover:bg-gray-50/50 dark:bg-slate-900')).toEqual(['hover:bg-gray-50/50']);
        // `dark:text-[11px]` è una misura, non un colore.
        expect(chiareSenzaCoppia('text-slate-700 dark:text-[11px]')).toEqual(['text-slate-700']);
        // Un testo chiaro (200, 300) e il bianco su un fondo scuro non chiedono coppia.
        expect(chiareSenzaCoppia('text-slate-300 text-white text-primary')).toEqual([]);
    });

    test('le condizioni si leggono una stringa alla volta, e i commenti non contano', () => {
        const vue = `<script setup>const x = 'bg-white'; // 'bg-gray-50'</script>
<template><!-- class="bg-white" --><div :class="ok ? 'text-rose-600 dark:text-rose-400' : 'text-slate-700'" class="dark:text-slate-300">l'esercizio</div></template>`;
        expect(righeSenzaCoppiaScura(vue)).toEqual(['1: bg-white', '2: text-slate-700']);
    });
});

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I selettori a segmenti del portale (decisione 1547, punto 25 del giro del portale): la scelta attiva è nera come le linguette del profilo, la barra
 * nel tema scuro è grigio neutro, e i tre posti che li usano prendono le classi da `lib/portale/segmenti.ts`, non le riscrivono.
 */
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, test } from 'vitest';
import { classeDelSegmento, CORNICE_DEI_SEGMENTI, SEGMENTO } from './segmenti';

const RADICE = join(__dirname, '..', '..');
const classi = (testo: string) => testo.split(/\s+/).filter(Boolean);

describe('i selettori a segmenti del portale', () => {
    test('la scelta attiva è nera (bianca nel tema scuro), come le linguette del profilo', () => {
        expect(classi(classeDelSegmento(true))).toEqual(expect.arrayContaining(['bg-neutral-950', 'font-semibold', 'text-white', 'dark:bg-white', 'dark:text-neutral-950']));
        expect(classi(classeDelSegmento(true))).not.toContain('bg-card');
    });

    test('le altre sono grigie sulla barra, senza fondo; tutte e due con il bordo trasparente, alte uguali', () => {
        expect(classi(classeDelSegmento(false))).toEqual(expect.arrayContaining(['font-medium', 'text-muted-foreground', 'border-transparent']));
        expect(classi(classeDelSegmento(false)).some((c) => c.startsWith('bg-'))).toBe(false);
        expect(classi(classeDelSegmento(true))).toContain('border-transparent');
        expect(classi(SEGMENTO)).toEqual(expect.arrayContaining(['flex-1', 'py-1.5', 'text-[13px]']));
    });

    test('nel tema scuro la barra è il grigio neutro dello studio, non l\'ardesia', () => {
        expect(CORNICE_DEI_SEGMENTI).toContain('dark:bg-neutral-900/70');
        expect(CORNICE_DEI_SEGMENTI).not.toMatch(/slate-9/);
    });

    test.each([
        'pages/portale/profilo/Avvisi.vue',
        'components/portale/assemblee/FinestraDelega.vue',
        'components/portale/segnalazioni/FinestraNuovaSegnalazione.vue',
    ])('%s prende le classi da qui', (file) => {
        const sorgente = readFileSync(join(RADICE, file), 'utf8');

        expect(sorgente).toContain("from '@/lib/portale/segmenti'");
        expect(sorgente).toContain('CORNICE_DEI_SEGMENTI');
        expect(sorgente).not.toContain('border border-border bg-card text-foreground shadow-2xs');
    });
});

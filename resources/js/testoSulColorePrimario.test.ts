// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 412 (h) — nel tema scuro il colore primario è quasi bianco: un testo `text-white` sopra `bg-primary` è bianco su bianco. Il colore del testo giusto è
 * `text-primary-foreground`, quello del componente `Button`. E nelle due barre del fornitore, al telefono, i pulsanti vanno a capo e non escono.
 *
 * Che cosa non copre: l'aspetto a video (il tema scuro e 390 punti), e le classi composte su più righe.
 */
import { readFileSync, readdirSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, test } from 'vitest';

function sorgenti(cartella: string): string[] {
    return readdirSync(cartella, { withFileTypes: true }).flatMap((voce) => {
        const percorso = join(cartella, voce.name);
        if (voce.isDirectory()) return sorgenti(percorso);

        return /\.(ts|vue)$/.test(voce.name) && !voce.name.endsWith('.test.ts') ? [percorso] : [];
    });
}

describe('Coda 412 (h) — il testo sopra il colore primario', () => {
    test('nessuna riga mette «bg-primary» e «text-white» insieme', () => {
        const trovate = sorgenti('resources/js').flatMap((file) => readFileSync(file, 'utf8').split('\n').flatMap((riga, i) => {
            const classi = riga.split(/[\s"'`{}[\],]+/);

            return classi.includes('bg-primary') && classi.includes('text-white') ? [`${file}:${i + 1}`] : [];
        }));

        expect(trovate).toEqual([]);
    });

    test.each(['anagrafiche', 'documenti'])('la barra «%s» del fornitore va a capo al telefono, senza pulsanti larghi tutta la riga', (barra) => {
        const sorgente = readFileSync(`resources/js/components/fornitori/${barra}/DataTableToolbar.vue`, 'utf8');
        const template = sorgente.slice(sorgente.indexOf('<template>'));

        expect(template).toContain('flex-wrap');
        expect(template).not.toMatch(/(^|[\s"'])w-full lg:w-auto/);
    });
});

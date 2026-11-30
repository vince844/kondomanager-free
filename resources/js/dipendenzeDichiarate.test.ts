// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 412 (f) — ogni pacchetto che i sorgenti importano è dichiarato in `package.json`. Uno che arriva solo dentro un altro (`date-fns` dal selettore delle
 * date, `lodash` da uno strumento di sviluppo) sparisce quando quell'altro cambia o non si installa.
 *
 * Che cosa non copre: le versioni, i pacchetti importati dalle prove, quelli di `vite.config.ts` e delle altre configurazioni.
 */
import { readFileSync, readdirSync } from 'node:fs';
import { builtinModules } from 'node:module';
import { join } from 'node:path';
import { describe, expect, test } from 'vitest';

/** I sorgenti di `resources/js` che finiscono nel programma: tutti, tranne le prove. */
function sorgenti(cartella: string): string[] {
    return readdirSync(cartella, { withFileTypes: true }).flatMap((voce) => {
        const percorso = join(cartella, voce.name);
        if (voce.isDirectory()) return sorgenti(percorso);

        return /\.(ts|vue|js)$/.test(voce.name) && !voce.name.endsWith('.test.ts') ? [percorso] : [];
    });
}

/** `@scope/nome` o `nome`: il resto è il percorso dentro il pacchetto. */
const pacchettoDi = (importato: string) => importato.split('/').slice(0, importato.startsWith('@') ? 2 : 1).join('/');

/** Le righe di importazione: `import … from '…'`, `export … from '…'`, `import '…'` e `import('…')`, a inizio riga. */
const IMPORTAZIONI = [
    /^[ \t]*(?:import|export)\b[^'";]*?\bfrom[ \t]*['"]([^'"\n]+)['"]/gm,
    /^[ \t]*import[ \t]*['"]([^'"\n]+)['"]/gm,
    /\bimport\([ \t]*['"]([^'"\n]+)['"]/g,
];

describe('Coda 412 (f) — le dipendenze dichiarate', () => {
    test('ogni pacchetto importato in resources/js sta in dependencies o devDependencies', () => {
        const manifesto = JSON.parse(readFileSync('package.json', 'utf8')) as { dependencies: Record<string, string>; devDependencies: Record<string, string> };
        const dichiarati = new Set([...Object.keys(manifesto.dependencies), ...Object.keys(manifesto.devDependencies), ...builtinModules]);

        const mancanti: Record<string, string[]> = {};
        for (const file of sorgenti('resources/js')) {
            const testo = readFileSync(file, 'utf8');
            for (const schema of IMPORTAZIONI) {
                for (const [, importato] of testo.matchAll(schema)) {
                    if (/^(\.|\/|@\/|~|node:|virtual:)/.test(importato)) continue;
                    const pacchetto = pacchettoDi(importato);
                    if (!dichiarati.has(pacchetto)) (mancanti[pacchetto] ??= []).push(file);
                }
            }
        }

        expect(mancanti).toEqual({});
    });
});

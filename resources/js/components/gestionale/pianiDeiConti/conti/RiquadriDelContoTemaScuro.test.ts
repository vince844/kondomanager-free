// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 284: due cose rimaste chiare nel tema scuro.
 * - (1) la riga «N voci incluse • …» sotto «Copertura spese», nella pagina del piano rate;
 * - (3) nelle finestre «Nuova voce» e «Modifica voce» del piano dei conti, il riquadro del fornitore suggerito e della natura della spesa e quello delle
 *   percentuali di proprietario, inquilino e usufruttuario.
 *
 * Che cosa non copre: il resto delle due finestre, e come si vede a video.
 */
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, test } from 'vitest';
import { righeSenzaCoppiaScura } from '@/test/coppieTemaScuro';

const leggi = (file: string) => readFileSync(join(__dirname, '../../../..', file), 'utf8');

/** Il riquadro che comincia con quella riga, fino alla sua chiusura (il primo `</div>` con lo stesso rientro). */
function riquadro(sorgente: string, segno: RegExp): string {
    const righe = sorgente.split('\n');
    const inizio = righe.findIndex((r) => segno.test(r));
    expect(inizio, String(segno)).toBeGreaterThan(-1);
    const rientro = righe[inizio].match(/^\s*/)![0];
    const fine = righe.findIndex((r, i) => i > inizio && r === `${rientro}</div>`);
    expect(fine, String(segno)).toBeGreaterThan(inizio);

    return `<template>\n${righe.slice(inizio, fine + 1).join('\n')}\n</template>`;
}

describe('Coda 284 (3) — i riquadri delle finestre del conto', () => {
    for (const finestra of ['ModalNuovoConto.vue', 'ModalModificaConto.vue']) {
        test(`${finestra}: fornitore e natura, e le percentuali, hanno il tema scuro`, () => {
            const sorgente = leggi(`components/gestionale/pianiDeiConti/conti/${finestra}`);

            for (const segno of [/class="bg-slate-50 [^"]*grid grid-cols-2/, /class="grid grid-cols-3 [^"]*bg-gray-50/]) {
                expect(righeSenzaCoppiaScura(riquadro(sorgente, segno))).toEqual([]);
            }
        });
    }
});

describe('Coda 284 (1) — la riga delle voci incluse nella pagina del piano', () => {
    test('è scritta a 11 px e ha il colore scuro', () => {
        const riga = leggi('pages/gestionale/pianiRate/PianiRateShow.vue').match(/<p class="([^"]*)">\s*\{\{ vociIncluse \}\} •/);

        expect(riga).not.toBeNull();
        expect(riga![1].split(' ')).toEqual(expect.arrayContaining(['text-[11px]', 'text-gray-500', 'dark:text-slate-400']));
    });
});

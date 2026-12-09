// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La guida del piano dei conti, lo sforo da coprire con una rata integrativa: fuori dall'esercizio in corso il collegamento «Crea il piano rate» non
 * c'è, e la riga dice perché. La riga porta la prova sul riquadro.
 *
 * Che cosa non copre: il riquadro, che prova `DettaglioContoSforoTerminato.test.ts`.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, test } from 'vitest';

const leggi = (percorso: string) => readFileSync(resolve(process.cwd(), percorso), 'utf8');
const guida = leggi('resources/js/components/guides/OperazioniContiGuide.vue');
const piatta = guida.replace(/<!--[\s\S]*?-->/g, '').replace(/<[^>]+>/g, '').replace(/\s+/g, ' ');

describe('la guida del piano dei conti: lo sforo fuori dall\'esercizio in corso', () => {
    test('la riga della rata integrativa dice il terminato, l\'approvato e il bloccato', () => {
        expect(piatta).toContain('Nella pagina di un esercizio terminato, approvato o bloccato il collegamento non c\'è: i piani rate si creano nell\'anno in corso, e la riga lo dice.');
    });

    test('la prova: il file e la riga esistono, e la riga contiene il testo', () => {
        const prova = guida.match(/<!-- prova: (resources\/js\/components\/gestionale\/pianiDeiConti\/conti\/DettaglioConto\.vue):(\d+) «([^»]+)» -->/);
        expect(prova).not.toBeNull();
        const righe = leggi(prova![1]).split('\n');
        expect(righe[Number(prova![2]) - 1]).toContain(prova![3]);
    });
});

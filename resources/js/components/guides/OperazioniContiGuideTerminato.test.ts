// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La guida del piano dei conti dice la pagina di un esercizio terminato (C4, decisioni 1138 e 1140; 1.13.0-beta.2): l'importo spento in
 * «Modifica», con il caso di Pulizie da € 1.200,00 a € 1.300,00; una voce che non diventa capitolo; una voce nuova a € 0,00. Le righe portano la prova.
 *
 * Che cosa non copre: il comportamento dei modali, che prova `ModalVoceTerminato.test.ts`.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, test } from 'vitest';

const leggi = (percorso: string) => readFileSync(resolve(process.cwd(), percorso), 'utf8');
const guida = leggi('resources/js/components/guides/OperazioniContiGuide.vue');
const piatta = guida.replace(/<!--[\s\S]*?-->/g, '').replace(/\s+/g, ' ');

describe('la guida del piano dei conti: il terminato', () => {
    test('tre righe: l\'importo spento con il caso, la voce che non diventa capitolo, la voce nuova a € 0,00', () => {
        expect(piatta).toContain('Nella pagina di un esercizio terminato il preventivo è fermato all\'apertura dell\'esercizio dopo:');
        expect(piatta).toContain('Pulizie a € 1.200,00 nel 2026 terminato non passa a € 1.300,00 da lì: si cambia dalla pagina dell\'esercizio in corso;');
        expect(piatta).toContain('una voce non diventa capitolo, perché porterebbe a € 0,00 il preventivo dell\'esercizio in corso; un capitolo può tornare voce;');
        expect(piatta).toContain('una voce nuova nasce a € 0,00.');
        const sezione = piatta.slice(piatta.indexOf('Nella pagina di un esercizio terminato'), piatta.indexOf('una voce nuova nasce a € 0,00.'));
        expect(sezione).not.toContain('chiuso');
        // Il terminato non si chiama «chiuso» in nessuna riga della guida: anche le letture di fine anno dicono terminato, approvato o bloccato.
        expect(piatta).not.toMatch(/\bchiuso\b/);
    });

    test('le prove: il file e la riga esistono, e la riga contiene il testo', () => {
        const prove = [...guida.matchAll(/<!-- prova: ([^\s:]+):(\d+) «([^»]+)» -->/g)].filter((p) => /ModalModificaConto|ModalNuovoConto/.test(p[1]));
        expect(prove).toHaveLength(2);
        for (const [, file, riga, testo] of prove) {
            expect(leggi(file).split('\n')[Number(riga) - 1], `${file}:${riga}`).toContain(testo);
        }
    });
});

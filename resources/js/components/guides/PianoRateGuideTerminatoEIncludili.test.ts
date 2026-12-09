// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La guida della creazione del piano dice le due cose della 1.13.0-beta.2:
 * - «Nuovo piano rate» spento nell'elenco di un esercizio terminato, approvato o bloccato (decisione 1081, riga P01);
 * - la riga «includili» dei saldi di un altro esercizio, già spuntata, e che cosa fa la spunta (decisione 1106).
 * Ogni riga porta la sua prova (`file:riga «testo»`): la riga c'è e contiene il testo.
 *
 * Che cosa non copre: il comportamento, che provano `DataTableToolbarNuovoPiano.test.ts` e `PianiRateNewIncludili.test.ts`.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, test } from 'vitest';

const leggi = (percorso: string) => readFileSync(resolve(process.cwd(), percorso), 'utf8');
const guida = leggi('resources/js/components/guides/PianoRateGuide.vue');
const piatta = guida.replace(/\s+/g, ' ');

describe('la guida della creazione del piano: la 1.13.0-beta.2', () => {
    test('«Nuovo piano rate» spento fuori dall\'esercizio in corso', () => {
        expect(piatta).toContain('Un piano nasce nell\'esercizio in corso');
        expect(piatta).toContain('Nell\'elenco dei piani di un esercizio terminato, approvato o bloccato «Nuovo piano rate» è spento, e la riga sotto dice perché.');
    });

    test('la riga «includili»: a parte, già spuntata, e che cosa fa la spunta', () => {
        expect(piatta).toContain('i saldi liberi di un altro esercizio compaiono a parte, già spuntati');
        expect(piatta).toContain('Spuntati, entrano nel piano con il loro esercizio');
        expect(piatta).toContain('Senza spunta restano liberi per un altro piano, e la card dei saldi non li conta.');
        // La frase d'esempio è quella che il server scrive (`SaldiDelPiano::liberiDiAltriEsercizi`).
        expect(leggi('app/Services/Gestionale/SaldiDelPiano.php')).toContain('\' di saldi \' . AperturaDellEsercizio::nominato((string) $e->nome, \'del\') . \', \' . Esercizio::statoInParole($e->stato) . \': includili nel piano\'');
        expect(piatta).toContain('di saldi dell\'«Esercizio 2026», terminato: includili nel piano');
    });

    test('le prove delle due righe: il file e la riga esistono, e la riga contiene il testo', () => {
        const prove = [...guida.matchAll(/<!-- prova: ([^\s:]+):(\d+) «([^»]+)» -->/g)]
            .filter((p) => p[1].endsWith('nuovoPiano.ts') || p[1].endsWith('PianiRateNew.vue'));
        expect(prove).toHaveLength(2);
        for (const [, file, riga, testo] of prove) {
            expect(leggi(file).split('\n')[Number(riga) - 1], `${file}:${riga}`).toContain(testo);
        }
    });
});

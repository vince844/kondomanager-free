// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La guida dell'elenco dei pagamenti dice la domanda dello storno (decisione 1099; 1.13.0-beta.2): dall'elenco e dal dettaglio, le due
 * scelte con la loro data, nessuna già presa, e l'esercizio approvato o bloccato. La riga porta la sua prova (`file:riga «testo»`).
 *
 * Che cosa non copre: la finestra, che prova `resources/js/components/gestionale/movimenti/pagamenti/StornoPagamentoNatura.test.ts`.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, test } from 'vitest';

const leggi = (percorso: string) => readFileSync(resolve(process.cwd(), percorso), 'utf8');
const guida = leggi('resources/js/components/guides/PagamentiGuide.vue');
const piatta = guida.replace(/\s+/g, ' ');

describe('la guida dei pagamenti: perché lo storni', () => {
    test('una riga sua, con le due date e dove si apre', () => {
        expect(piatta).toContain('dal menu ⋯ dell\'elenco o dal dettaglio del pagamento, e chiede <strong>perché lo storni</strong>');
        expect(piatta).toContain('una registrazione sbagliata vale dal giorno del pagamento');
        expect(piatta).toContain('vale da oggi. Nessuna delle due è già scelta.');
        expect(piatta).toContain('la registrazione sbagliata va nell\'esercizio in corso, dal suo primo giorno.');
    });

    test('la prova della riga: il file e la riga esistono, e la riga contiene il testo; la finestra dice le stesse date', () => {
        const prove = [...guida.matchAll(/<!-- prova: ([^\s:]+):(\d+) «([^»]+)» -->/g)].filter((p) => p[1].endsWith('stornoDelPagamento.ts'));
        expect(prove).toHaveLength(1);
        const [, file, riga, testo] = prove[0];
        expect(leggi(file).split('\n')[Number(riga) - 1]).toContain(testo);
        const scelte = leggi('resources/js/lib/gestionale/pagamenti/stornoDelPagamento.ts');
        expect(scelte).toContain('Vale dal giorno del pagamento.');
        expect(scelte).toContain('Vale da oggi.');
    });
});

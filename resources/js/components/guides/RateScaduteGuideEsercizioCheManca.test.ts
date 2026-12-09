// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La guida delle rate scadute dice la cella della data dei sei mesi quando manca l'esercizio che contiene la scadenza (1.13.0-beta.2): la data
 * si calcola dopo l'apertura del nuovo esercizio, che il programma fa dall'elenco degli esercizi. La riga porta la sua prova (`file:riga «testo»`), e la
 * stessa frase la dice il server, nel riquadro dei sei mesi.
 *
 * Che cosa non copre: quale esercizio manca, che prova il server (`tests/Feature/Gestionale/RateScaduteSeiMesiTest.php`).
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, test } from 'vitest';

const leggi = (percorso: string) => readFileSync(resolve(process.cwd(), percorso), 'utf8');
const guida = leggi('resources/js/components/guides/RateScaduteGuide.vue');

describe('la guida delle rate scadute: l\'esercizio che manca', () => {
    test('una riga sua, che dice dove si apre il nuovo e non dice che il programma non lo apre', () => {
        expect(guida).toContain('la cella lo dice: la data si calcola dopo l\'apertura del nuovo esercizio, dall\'elenco degli esercizi.');
        expect(guida).not.toContain('non apre l\'esercizio');
    });

    test('la prova della riga: il file e la riga esistono, e la riga contiene il testo; il server dice la stessa frase', () => {
        const prove = [...guida.matchAll(/<!-- prova: ([^\s:]+):(\d+) «([^»]+)» -->/g)].filter((p) => p[1].endsWith('rateScadute.ts'));
        expect(prove).toHaveLength(1);
        const [, file, riga, testo] = prove[0];
        expect(leggi(file).split('\n')[Number(riga) - 1]).toContain(testo);
        expect(leggi('app/Services/Gestionale/Debiti/SeiMesi.php')).toContain('la data si calcola dopo l\\\'apertura del nuovo esercizio, dall\\\'elenco degli esercizi.');
    });
});

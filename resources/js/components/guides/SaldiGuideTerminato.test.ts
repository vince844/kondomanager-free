// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La guida dei saldi dice l'esercizio terminato (S02, decisione 1105; 1.13.0-beta.2): i due esercizi in alto, che cosa si corregge da qui
 * (il saldo di Rossi da € 320,00 a € 230,00) e che cosa dal piano, che nel terminato non si aggiunge e che approvato e bloccato non si scelgono. La riga
 * porta la sua prova (`file:riga «testo»`).
 *
 * Che cosa non copre: la pagina e il pannello (`resources/js/pages/gestionale/saldi/SaldiDelTerminato.test.ts`), il server
 * (`tests/Feature/Gestionale/Beta2_113SaldiDelTerminatoNellaPaginaTest.php`).
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, test } from 'vitest';

const leggi = (percorso: string) => readFileSync(resolve(process.cwd(), percorso), 'utf8');
const guida = leggi('resources/js/components/guides/SaldiGuide.vue');
const piatta = guida.replace(/\s+/g, ' ');

describe('la guida dei saldi: l\'esercizio terminato', () => {
    test('una sezione sua, a schema, con il caso di Rossi', () => {
        expect(piatta).toContain('<h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">I saldi dell\'esercizio terminato</h3>');
        expect(piatta).toContain('in alto ci sono i due esercizi: quello in corso e quello terminato. Nel terminato i saldi si leggono e si correggono.');
        expect(piatta).toContain('Il saldo iniziale 2026 di Rossi era € 320,00 e doveva essere € 230,00: si corregge dalla pagina del 2026.');
        expect(piatta).toContain('<strong>Si corregge dal piano</strong>: il saldo che un piano ha già preso. Ha il lucchetto, che dice quale piano.');
        expect(piatta).toContain('<strong>Non si aggiunge</strong>: un saldo nuovo si scrive nell\'esercizio in corso.');
        expect(piatta).toContain('<strong>Approvato o bloccato</strong>: non si sceglie, e i suoi saldi non cambiano più.');
        expect(piatta).not.toMatch(/I saldi dell'esercizio terminato.{0,1200}\bchiuso\b/);
    });

    test('la prova della riga: il file e la riga esistono, e la riga contiene il testo', () => {
        const prove = [...guida.matchAll(/<!-- prova: ([^\s:]+):(\d+) «([^»]+)» -->/g)].filter((p) => p[1].endsWith('SaldoInizialeController.php'));
        expect(prove).toHaveLength(1);
        const [, file, riga, testo] = prove[0];
        expect(leggi(file).split('\n')[Number(riga) - 1]).toContain(testo);
    });
});

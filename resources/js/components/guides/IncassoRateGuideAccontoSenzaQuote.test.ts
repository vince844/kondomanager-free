// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La guida dell'incasso dice il versamento di chi non ha quote nella gestione (Coda 1078, bozza 7): la frase arancio sotto la gestione, il riquadro con «Senza
 * quote» accanto ad «Acconto», «Sposta l'acconto…» e «Rimborsa l'acconto…» dopo, il segno nell'elenco. La riga porta la sua prova, e i nomi fra virgolette
 * sono quelli della pagina e dei suoi pezzi.
 *
 * Che cosa non copre: il comportamento, che provano `IncassoRateNewAcconto.test.ts` e `Beta3_113AccontoTest.php`.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, test } from 'vitest';

const leggi = (percorso: string) => readFileSync(resolve(process.cwd(), percorso), 'utf8');
const guida = leggi('resources/js/components/guides/IncassoRateGuide.vue');
const sezione = guida.match(/<section data-testid="guida-acconto-senza-quote">[\s\S]*?<\/section>/)?.[0] ?? '';
const testo = sezione.replace(/<!--[\s\S]*?-->/g, ' ').replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ');
const pagina = [
    'resources/js/pages/gestionale/movimenti/incassi/IncassoRateNew.vue', 'resources/js/components/gestionale/incassi/AccontoSenzaRate.vue',
    'resources/js/components/gestionale/movimenti/incassi/DataTableRowActions.vue', 'resources/js/components/gestionale/movimenti/incassi/columns.ts',
    'resources/js/pages/gestionale/dashboard/components/RigaCreditoDaCompensare.vue', 'resources/js/pages/gestionale/pianiRate/EstrattoContoAnagrafica.vue',
].map(leggi).join('\n').replace(/\\'/g, '\'').replace(/\s+/g, ' ');

describe('la guida dell\'incasso: il versamento di chi non ha quote nella gestione', () => {
    test('la sezione c\'è e dice la frase, il riquadro, i due gesti dopo e il segno nell\'elenco', () => {
        expect(sezione).not.toBe('');
        for (const frase of ['non ha quote nella gestione Cortile.', 'Nessuna rata della gestione può ricevere il denaro', '«Senza quote» accanto ad «Acconto»',
            'il versamento resta un acconto lì, e nessuna rata lo scalerà', '«Sposta l\'acconto…» e «Rimborsa l\'acconto…»', 'dal menu della riga dell\'incasso',
            'la riga ha il segno «Senza quote» accanto ad «Acconto»', 'Chi ha quote nella gestione ma nessuna rata da pagare vede il riquadro di prima']) {
            expect(testo, frase).toContain(frase);
        }
    });

    test('i nomi fra virgolette sono quelli della pagina', () => {
        const nomi = [...testo.matchAll(/«([^»]+)»/g)].map((m) => m[1]).filter((n) => !/[.!?]$/.test(n));
        expect(nomi.length).toBeGreaterThan(4);
        expect(nomi.filter((n) => !pagina.includes(n))).toEqual([]);
    });

    test('la prova: il file e la riga esistono, e la riga contiene il testo', () => {
        const prove = [...sezione.matchAll(/<!-- prova: ([^\s:]+):(\d+) «([^»]+)» -->/g)];
        expect(prove).toHaveLength(1);
        const [, file, riga, frase] = prove[0];
        expect(leggi(file).split('\n')[Number(riga) - 1]).toContain(frase);
    });

    test('nessuna pillola e nessuna scritta sotto i 12 px', () => {
        expect(sezione).not.toContain('rounded-full');
        expect(sezione).not.toMatch(/text-\[(9|10|11)px\]/);
    });
});

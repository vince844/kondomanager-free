// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La guida della dashboard del condominio dice la prossima azione delle rate senza la data dei sei mesi quando manca l'esercizio dopo quello in corso:
 * «Apri il 2027», la porta dell'apertura come nell'elenco degli esercizi. Senza un esercizio prima da cui aprirlo l'azione è il piano rate:
 * quell'anno lo crea solo l'importazione, e «Crea l'esercizio» non c'è più («Nuovo esercizio» è andato via, decisione 1216).
 * La riga porta la sua prova (`file:riga «testo»`).
 *
 * Che cosa non copre: il perché e l'etichetta del server (`tests/Feature/Gestionale/SeiMesiSenzaDataTest.php`), il riquadro
 * (`resources/js/components/gestionale/seiMesi/SeiMesiPerAgireWidget.test.ts`).
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, test } from 'vitest';

const leggi = (percorso: string) => readFileSync(resolve(process.cwd(), percorso), 'utf8');
const guida = leggi('resources/js/components/guides/DashboardCondominioGuide.vue');

describe('la guida della dashboard: le rate senza la data dei sei mesi', () => {
    test('una riga sua: la porta dell\'apertura quando manca l\'esercizio dopo quello in corso, il piano rate senza un esercizio prima', () => {
        const piatta = guida.replace(/\s+/g, ' ');
        expect(piatta).toContain('Se manca l\'esercizio dopo quello in corso, l\'azione apre il nuovo esercizio, come nell\'elenco degli esercizi; dopo l\'apertura la data si calcola.');
        expect(piatta).toContain('Senza un esercizio prima da cui aprirlo, apre il piano rate.');
        expect(piatta).not.toContain('crea l\'esercizio');
    });

    test('la prova della riga: il file e la riga esistono, e la riga contiene il testo', () => {
        const prove = [...guida.matchAll(/<!-- prova: ([^\s:]+):(\d+) «([^»]+)» -->/g)].filter((p) => p[3].includes('esercizi.apertura'));
        expect(prove).toHaveLength(1);
        const [, file, riga, testo] = prove[0];
        expect(leggi(file).split('\n')[Number(riga) - 1]).toContain(testo);
    });
});

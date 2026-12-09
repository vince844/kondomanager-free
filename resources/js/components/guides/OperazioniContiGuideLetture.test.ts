// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La guida del piano dei conti (`OperazioniContiGuide.vue`) e le letture di fine anno dei sottocontatori di una voce (`LettureDiFineAnno.vue`,
 * `Beta15LettureDiFineAnnoTest`): dove si scrivono, che cosa, l'esempio, che cosa cambia, con il piano approvato, nell'esercizio terminato e in quello
 * approvato o bloccato (la riga porta la prova della regola del server, che rifiuta solo questi due).
 *
 * Si monta la guida con i segnaposto del foglio e si legge il testo con gli spazi normalizzati; la guida è solo in italiano.
 *
 * Cosa resta scoperto: la traduzione; il tema scuro.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, test } from 'vitest';
import { mount } from '@vue/test-utils';

import OperazioniContiGuide from './OperazioniContiGuide.vue';

function testoDellaGuida(): string {
    const w = mount(OperazioniContiGuide, {
        props: { open: true },
        global: {
            stubs: {
                Sheet: { template: '<div><slot /></div>' }, SheetContent: { template: '<div><slot /></div>' }, SheetHeader: { template: '<div><slot /></div>' },
                SheetTitle: { template: '<div><slot /></div>' }, SheetDescription: { template: '<div><slot /></div>' },
            },
        },
    });

    return w.text().replace(/\s+/g, ' ');
}

describe('OperazioniContiGuide — le letture di fine anno', () => {
    test('a schema: dove, che cosa si scrive, l\'esempio, che cosa cambia, il piano approvato, il terminato, l\'approvato o bloccato, dove si vede', () => {
        const t = testoDellaGuida();
        expect(t).toContain('Le letture di fine anno');
        expect(t).toContain('Dove: nel dettaglio della voce, il riquadro «Le letture di fine anno».');
        expect(t).toContain('Che cosa si scrive: per il contatore generale e per ogni tabella, la lettura iniziale e quella finale. In alternativa, per una tabella, la percentuale; al più una tabella «per differenza».');
        expect(t).toContain('Il consumo: lo calcola il programma, finale meno iniziale. La spesa si divide sui consumi.');
        expect(t).toContain('Hai già il consumo? Scrivi 0 come iniziale e il consumo come finale.');
        expect(t).toContain('L\'anno dopo: per la stessa voce e tabella, come iniziale trovi già la finale salvata nell\'esercizio di prima; la puoi cambiare. Non compare se allora l\'iniziale era 0 o mancava.');
        expect(t).toContain('Esempio: generale da 40.000 a 50.000 kWh (consumo 10.000), ascensore da 12.000 a 17.000 (5.000), impianto termico da 3.000 a 5.000 (2.000), luci per differenza (3.000): 50 %, 20 %, 30 %.');
        expect(t).toContain('Letture senza iniziale: quelle salvate prima si calcolano come prima, il numero scritto vale come consumo. Il riquadro lo dice.');
        expect(t).toContain('Che cosa cambia: il conguaglio divide la spesa con queste percentuali; le rate del preventivo restano.');
        expect(t).toContain('Con il piano approvato: si scrivono lo stesso, anche nell\'esercizio terminato. In un esercizio approvato o bloccato no: si leggono soltanto.');
        expect(t).not.toContain('esercizio chiuso');
    });

    test('la riga dell\'approvato o bloccato porta la prova: il file e la riga esistono, e la riga contiene il testo', () => {
        const guida = readFileSync(resolve(process.cwd(), 'resources/js/components/guides/OperazioniContiGuide.vue'), 'utf8');
        const prova = guida.match(/<!-- prova: (app\/Http\/Controllers\/Gestionale\/PianiConti\/Conti\/LettureDiFineAnnoController\.php):(\d+) «([^»]+)» -->/);
        expect(prova).not.toBeNull();
        const righe = readFileSync(resolve(process.cwd(), prova![1]), 'utf8').split('\n');
        expect(righe[Number(prova![2]) - 1]).toContain(prova![3]);
    });
});

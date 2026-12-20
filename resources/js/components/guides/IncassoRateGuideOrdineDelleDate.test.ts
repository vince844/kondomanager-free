// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La guida dell'incasso dice l'ordine delle date dei versamenti (1.13.0-beta.4, Coda 1092, decisioni 1377 e 1380): con una data prima di versamenti
 * già registrati il modulo mostra le rate di quel giorno e chiede «Rimetti in ordine», «Indicata da chi ha versato» o «Scelta da te»; senza scelta
 * non registra; il riquadro «Versamenti fuori dall'ordine delle date» nell'elenco; la casella dello storno. I nomi fra «» sono quelli delle pagine:
 * la prova li cerca anche nei sorgenti.
 *
 * Che cosa NON copre: che ogni frase sia vera sul server; quelle le provano `Beta4_113OrdineDelleDateTest` e le prove del modulo.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, test } from 'vitest';
import { mount } from '@vue/test-utils';

import IncassoRateGuide from './IncassoRateGuide.vue';

const passa = { template: '<div><slot /></div>' };

function testoDellaGuida(): string {
    const w = mount(IncassoRateGuide, {
        props: { open: true },
        global: {
            stubs: {
                Sheet: passa, SheetContent: passa, SheetHeader: passa, SheetTitle: passa, SheetDescription: passa,
                Tabs: passa, TabsList: passa, TabsTrigger: passa, TabsContent: passa,
            },
        },
    });

    return w.text().replace(/\s+/g, ' ');
}

const leggi = (file: string) => readFileSync(resolve(process.cwd(), file), 'utf8');
const sorgenti = [
    'resources/js/pages/gestionale/movimenti/incassi/IncassoRateNew.vue',
    'resources/js/pages/gestionale/movimenti/incassi/IncassoRateList.vue',
    'resources/js/lib/gestionale/incassi/ordineDelleDate.ts',
].map(leggi).join('\n');

describe('IncassoRateGuide — l\'ordine delle date dei versamenti', () => {
    test('con una data prima di versamenti già registrati, le rate di quel giorno e le tre scelte, senza niente di già scelto', () => {
        const testo = testoDellaGuida();

        expect(testo).toContain('Un versamento con una data prima di altri già registrati');
        expect(testo).toContain('il modulo mostra le rate come erano quel giorno');
        expect(testo).toContain('«oggi pagata dal versamento del …»');
        expect(testo).toContain('Annulla i versamenti dopo e li registra di nuovo nell\'ordine delle date: stesse date, stesse cifre, ricevute nuove.');
        expect(testo).toContain('«Indicata da chi ha versato» o «Scelta da te»');
        expect(testo).toContain('Questo versamento va sulle rate aperte oggi, e niente si sposta.');
        expect(testo).toContain('Il pulsante diventa «Conferma e rimetti in ordine».');
        expect(testo).toContain('Niente è già scelto');
    });

    test('senza una scelta non si registra; che cosa resta fermo; gli interessi già addebitati', () => {
        const testo = testoDellaGuida();

        expect(testo).toContain('Senza una scelta «Conferma incasso» resta spento. Anche il programma rifiuta il versamento se, con quella data, pagherebbe su una rata più di quanto oggi le resta');
        expect(testo).toContain('Per l\'ordine delle scadenze il programma non rifiuta l\'incasso');
        expect(testo).toContain('Per l\'ordine delle date, nella sezione qui sotto, sì.');
        expect(testo).toContain('gli incassi con «Indicata da chi ha versato» o «Scelta da te», quelli dell\'accordo di rientro');
        expect(testo).toContain('quelli con una parte in più che è un credito di chi ha versato o è già scalata da una rata');
        expect(testo).toContain('quelli di un anno approvato o bloccato: se uno di loro ha già pagato la rata, il modulo lo dice nel messaggio');
        expect(testo).toContain('Il totale di ogni versamento, la data e la cassa non cambiano: cambia quale rata è pagata.');
        expect(testo).toContain('annulli l\'addebito e rifai la proposta in «Interessi di mora»');
    });

    test('il riquadro dell\'elenco e la casella dello storno', () => {
        const testo = testoDellaGuida();

        expect(testo).toContain('Il riquadro «Versamenti fuori dall\'ordine delle date» elenca le persone');
        expect(testo).toContain('Anche questo si chiude con «Chiudi», e torna se i casi cambiano.');
        expect(testo).toContain('la casella «Rimetti in ordine anche i versamenti dopo», già spuntata');
    });

    test('le frasi delle pagine che la guida cita ci sono davvero', () => {
        for (const frase of [
            'Rimetti in ordine', 'Indicata da chi ha versato', 'Scelta da te', 'Conferma e rimetti in ordine',
            'Versamenti fuori dall\'ordine delle date', 'Rimetti in ordine anche i versamenti dopo',
            'Questo versamento va sulle rate aperte oggi, e niente si sposta.',
            'stesse date, stesse cifre, ricevute nuove.',
            'annulla l\'addebito e rifai la proposta in «Interessi di mora»',
        ]) {
            expect(sorgenti, frase).toContain(frase);
        }
    });
});

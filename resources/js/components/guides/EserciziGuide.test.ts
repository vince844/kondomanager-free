// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La guida a cassetto «Guida: gli esercizi» (Coda 989, decisione 1194 (2)): tre schede, «Gli stati», «Fine anno» e «Dopo il clic», con l'anno vero
 * del pulsante dell'apertura («2026/2027» in un anno a cavallo). Il cassetto e le schede sono sostituiti da contenitori semplici: si leggono le frasi.
 */
import { afterEach, describe, expect, test } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import EserciziGuide from './EserciziGuide.vue';

const contenitore = (nome: string) => ({ name: nome, template: '<div><slot /></div>' });
const stubs = {
    Sheet: contenitore('Sheet'), SheetContent: { name: 'SheetContent', template: '<div data-testid="guida-esercizi"><slot /></div>' },
    SheetHeader: contenitore('SheetHeader'), SheetTitle: contenitore('SheetTitle'), SheetDescription: contenitore('SheetDescription'),
    Tabs: contenitore('Tabs'), TabsList: contenitore('TabsList'),
    TabsTrigger: { name: 'TabsTrigger', props: ['value'], template: '<button :data-scheda-nome="value"><slot /></button>' },
    TabsContent: { name: 'TabsContent', props: ['value'], template: '<section :data-contenuto="value"><slot /></section>' },
};

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; });
const monta = (anno: string | null) => (w = mount(EserciziGuide, { props: { open: true, anno }, global: { stubs } }));
const testo = (p: VueWrapper, scheda: string) => p.get(`[data-contenuto="${scheda}"]`).text().replace(/\s+/g, ' ');

describe('«Guida: gli esercizi»', () => {
    test('il titolo e le tre schede, nell\'ordine', () => {
        const p = monta('2027');
        expect(p.text()).toContain('Guida: gli esercizi');
        expect(p.findAll('[data-scheda-nome]').map((b) => b.text())).toEqual(['Gli stati', 'Fine anno', 'Dopo il clic']);
    });

    test('«Gli stati»: i quattro stati e che lo stato non si cambia a mano', () => {
        const t = testo(monta('2027'), 'stati');
        expect(t).toContain('In corso riceve ciò che è datato nel suo periodo; uno solo per condominio.');
        expect(t).toContain('Terminato riceve ancora ciò che è datato nel suo periodo, fino alla chiusura dell\'esercizio.');
        expect(t).toContain('Approvato Bloccato in sola lettura: una correzione va nell\'in corso, al suo primo giorno.');
        expect(t).toContain('Lo stato non si cambia a mano: lo cambiano i passaggi dell\'anno.');
        // La 1226 e la Coda 1200: come cambia lo stato, con l'approvato di «Approva il …» e il bloccato di «Blocca».
        expect(t).toContain('Come cambia lo stato');
        expect(t).not.toContain('Attenzione');
        expect(t).toMatch(/Terminato\s*→\s*Approvato\s*con «Approva il …», dopo la delibera dell'assemblea\. «Registra l'approvazione» del rendiconto da sola non cambia lo stato\./);
        expect(t).toMatch(/Approvato\s*→\s*Bloccato\s*con «Blocca», quando sono passati i trenta giorni per impugnare\./);
        expect(t).toContain('Bloccati sono anche gli esercizi chiusi con le versioni di prima e finiti da più di 180 giorni.');
        expect(t).not.toContain('In questa versione');
    });

    test('«Fine anno»: i cinque passi e l\'anno vero del pulsante, anche a cavallo', () => {
        const t = testo(monta('2026/2027'), 'fine');
        expect(t).toContain('1 Controlli · 2 Le date · 3 Le gestioni · 4 Il preventivo · 5 Conferma');
        expect(t).toContain('«Apri il 2026/2027» si accende dal giorno dopo la fine dell\'anno; prima dice da quando.');
        expect(t).toContain('Nessun controllo ferma l\'apertura.');
        expect(t).toContain('L\'apertura non scrive nel giornale.');
        expect(t).toContain('Più condomini, uno dopo l\'altro: «Apri gli esercizi» nell\'elenco dei condomini.');
    });

    test('«Dopo il clic»: il riepilogo, il piano rate con l\'anno, le dispense', () => {
        const t = testo(monta('2027'), 'dopo');
        expect(t).toContain('«Riepilogo dell\'apertura», sotto il nome del nuovo: il PDF di com\'erano le cose al clic.');
        expect(t).toContain('«Crea il piano rate del 2027», subito dopo il clic: già compilato, nasce con «Salva il piano».');
        expect(t).toContain('art. 1129 c. 9 c.c.');
        expect(t).toContain('«Le stampe della chiusura», sotto il nome dell\'anno approvato: riepilogo della chiusura, stampa del riporto, fascicolo della versione e rate non pagate');
    });

    test('senza un esercizio in corso non dice un anno', () => {
        const p = monta(null);
        expect(testo(p, 'fine')).toContain('Il pulsante dell\'apertura si accende dal giorno dopo la fine dell\'anno');
        expect(testo(p, 'dopo')).toContain('«Crea il piano rate del nuovo esercizio»');
        expect(p.text()).not.toMatch(/Apri il \d/);
    });
});

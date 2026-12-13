// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * 1.13.0-beta.3 — Coda 1008 (decisioni 1231 (1) e 1352 (3)): la guida «Registrare un passaggio» ha la riga «L'atto in un anno già approvato: pareggiare i
 * giorni», con il caso di Paola Galli e Luca Neri (atto del 15/06/2025, 2025 approvato) e le cifre della bozza: € 1.374,00 di spese approvate, 200 giorni su 365,
 * € 752,88.
 */
import { describe, expect, test } from 'vitest';
import { mount } from '@vue/test-utils';

import PassaggioProprietaGuide from './PassaggioProprietaGuide.vue';

const passa = { template: '<div><slot /></div>' };
const stubs = {
    Sheet: passa, SheetContent: passa, SheetHeader: passa, SheetTitle: passa, SheetDescription: passa,
    Tabs: passa, TabsList: passa, TabsTrigger: passa, TabsContent: passa,
    Accordion: passa, AccordionItem: passa, AccordionTrigger: passa, AccordionContent: passa,
};

describe('la guida del passaggio, i giorni dell\'anno chiuso della vendita', () => {
    test('1008 — il caso con le cifre, le due scelte, solo l\'ordinaria e l\'annullamento', () => {
        const w = mount(PassaggioProprietaGuide as never, { props: { open: true }, global: { stubs } });
        const riga = w.get('[data-testid="guida-pareggia-i-giorni"]').text().replace(/\s+/g, ' ');

        expect(riga).toContain('L\'atto in un anno già approvato: pareggiare i giorni');
        expect(riga).toContain('Paola Galli vende l\'Interno 3 a Luca Neri con l\'atto del 15/06/2025.');
        expect(riga).toContain('«Restano a Paola Galli» è la proposta e non scrive niente.');
        expect(riga).toContain('con l\'origine «vendita del 15/06/2025»');
        expect(riga).toContain('€ 1.374,00, conguaglio compreso');
        expect(riga).toContain('Dal 15/06 al 31/12 sono 200 giorni su 365, cioè € 752,88.');
        expect(riga).toContain('Paola Galli −€ 752,88 (credito), Luca Neri +€ 752,88 (debito)');
        expect(riga).toContain('una riparazione fatta in un giorno solo si mette «Alla data»');
        expect(riga).toContain('la cifra scende da € 752,88 a € 732,33');
        expect(riga).toContain('le straordinarie seguono la delibera');
        expect(riga).toContain('annullare il passaggio toglie anche le due righe');
    });
});

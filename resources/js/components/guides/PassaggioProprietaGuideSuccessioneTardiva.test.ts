// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * 1.13.0-beta.2 — decisioni 1143 e 1146: la guida «Registrare un passaggio» ha la riga «Il decesso in un anno già approvato», con il caso di
 * Rossi (decesso del 10/09/2026, 2026 approvato, successione registrata il 15/03/2027) e le due scelte del riquadro.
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

describe('la guida del passaggio, la successione registrata dopo l\'approvazione dell\'anno del decesso', () => {
    test('1143 e 1146 — gli eredi nei conti dal primo giorno dell\'in corso, il giorno del decesso che resta, le due scelte del riquadro', () => {
        const w = mount(PassaggioProprietaGuide as never, { props: { open: true }, global: { stubs } });
        const riga = w.get('[data-testid="guida-successione-tardiva"]').text().replace(/\s+/g, ' ');

        expect(riga).toContain('Il decesso in un anno già approvato');
        expect(riga).toContain('Nei conti gli eredi entrano dal 01/01/2027, il primo giorno del primo esercizio non ancora approvato: qui l\'esercizio in corso.');
        // Decisione 1407: un anno terminato in mezzo non è chiuso.
        expect(riga).toContain('Con il 2027 terminato e il 2028 in corso gli eredi entrano lo stesso dal 01/01/2027: il 2027 si ricalcola con loro, e il riquadro prende solo il 2026.');
        expect(riga).toContain('Il giorno del decesso resta scritto: lo leggono gli interessi del defunto, il debito ereditato e il piano del defunto.');
        expect(riga).toContain('«Restano a Rossi» è la proposta e non scrive niente: il 2026 non cambia.');
        expect(riga).toContain('«Passano agli eredi nel 2027» scrive un conguaglio nei saldi del 2027');
        expect(riga).toContain('Con l\'arretrato agli eredi le due scelte danno a ogni erede la stessa cifra.');
        expect(riga).toContain('Senza un esercizio in corso «Passano agli eredi» è spenta: il conguaglio non ha dove andare. Senza nessun esercizio dopo il 2026 la successione non si registra. In tutti e due i casi prima apri il nuovo esercizio.');
        expect(riga).toContain('Con il 2026 terminato la successione vale dal giorno del decesso, come sempre, e il riquadro non c\'è.');
    });
});

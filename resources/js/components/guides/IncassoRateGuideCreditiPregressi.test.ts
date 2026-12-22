// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La guida dell'incasso, «Da quale conto esce il credito»: il credito degli anni prima sta nella rata che dice la scelta del piano per i «Crediti
 * pregressi» (PR 86, Coda 782), non più solo nella rata 0, nella prima o in tutte. Il caso: un piano con i crediti «A esaurimento» mette i € 100,00 di
 * Rossi nella rata 1 e nella rata 2, e la guida non lo diceva (B2 dello scettico della tappa della PR 86).
 *
 * Che cosa NON copre: che l'emissione porti il credito a giornale (`Beta6_113ChiusuraConLeDueRegoleTest.php`, `PianoRateSaldiPregressiTest.php`).
 */
import { expect, test } from 'vitest';
import { mount } from '@vue/test-utils';

import IncassoRateGuide from './IncassoRateGuide.vue';

const passa = { template: '<div><slot /></div>' };

test('il credito di prima sta nella rata che dice la scelta per i «Crediti pregressi», con tutte e cinque le scelte', () => {
    const w = mount(IncassoRateGuide, {
        props: { open: true },
        global: { stubs: { Sheet: passa, SheetContent: passa, SheetHeader: passa, SheetTitle: passa, SheetDescription: passa, Tabs: passa, TabsList: passa, TabsTrigger: passa, TabsContent: passa } },
    });
    const t = w.text().replace(/\s+/g, ' ');

    expect(t).toContain('la quota a credito della rata che dice la scelta del piano per i «Crediti pregressi»: la rata 0, la prima, una rata a scelta, ogni rata con «Tutte le rate in parti uguali», o le rate una dopo l\'altra con «A esaurimento» — entra nel libro giornale con l\'emissione della sua rata.');
    expect(t).not.toContain('la rata zero, la prima, o ogni rata con «tutte le rate»');
});

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/** Coda 777: la guida dell'incasso nomina le due righe in cui si divide il versamento di un erede, «Sul debito ereditato» e «Sulle sue rate». */

import { describe, expect, test } from 'vitest';
import { mount } from '@vue/test-utils';

import IncassoRateGuide from './IncassoRateGuide.vue';

const passa = { template: '<div><slot /></div>' };

describe('la sezione del debito ereditato', () => {
    test('nomina le due parti del versamento, come le scrivono il modulo e il dettaglio', () => {
        const w = mount(IncassoRateGuide, {
            props: { open: true },
            global: { stubs: { Sheet: passa, SheetContent: passa, SheetHeader: passa, SheetTitle: passa, SheetDescription: passa, Tabs: passa, TabsList: passa, TabsTrigger: passa, TabsContent: passa } },
        });
        const sezione = w.get('[data-testid="guida-debito-ereditato"]').text().replace(/\s+/g, ' ');

        expect(sezione).toContain('Nel totale del modulo e nel dettaglio dell\'incasso');
        expect(sezione).toContain('Sul debito ereditato');
        expect(sezione).toContain('Sulle sue rate');
    });
});

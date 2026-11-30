// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La guida della pagina del piano (`PianoRateDettaglioGuide.vue`) dice i riquadri in testa alla pagina: il capitolo chiesto più di quanto vale, il già
 * versato tolto due volte, il passaggio da seguire; e il messaggio che nomina la voce, la tabella o l'unità quando nessuna quota è calcolata.
 *
 * Cosa resta scoperto: le altre schede.
 */
import { describe, expect, test } from 'vitest';
import { mount } from '@vue/test-utils';

import PianoRateDettaglioGuide from './PianoRateDettaglioGuide.vue';

const passa = { template: '<div><slot /></div>' };

function sezione(): string {
    return mount(PianoRateDettaglioGuide, {
        props: { open: true },
        global: { stubs: { Sheet: passa, SheetContent: passa, SheetHeader: passa, SheetTitle: passa, SheetDescription: passa, Tabs: passa, TabsList: passa, TabsTrigger: passa, TabsContent: passa } },
    }).get('[data-testid="guida-riquadri-del-piano"]').text().replace(/\s+/g, ' ');
}

describe('PianoRateDettaglioGuide — i riquadri in testa alla pagina', () => {
    test('i tre riquadri, con la strada di ognuno', () => {
        const testo = sezione();

        expect(testo).toContain('«Il capitolo … è chiesto più di quanto vale»');
        expect(testo).toContain('Il programma non cambia niente: correggi tu il piano che serve.');
        expect(testo).toContain('«Il già versato è stato tolto due volte»');
        expect(testo).toContain('In bozza «Ricalcola»; con le rate emesse, prima annulla le emissioni; con gli incassi, un addebito.');
        expect(testo).toContain('«Il piano deve seguire un passaggio di proprietà»');
    });

    test('nessuna quota calcolata: il messaggio dice che cosa manca', () => {
        expect(sezione()).toContain('quale voce non ha una tabella, quale tabella non ha millesimi o quale unità non ha un condòmino');
    });
});

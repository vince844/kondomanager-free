// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La guida del piano dei conti (`OperazioniContiGuide.vue`) dice la regola del codice di una voce: facoltativo, unico nel piano (`CodiceDellaVoce`).
 */
import { describe, expect, test } from 'vitest';
import { mount } from '@vue/test-utils';

import OperazioniContiGuide from './OperazioniContiGuide.vue';

const passa = { template: '<div><slot /></div>' };

describe('OperazioniContiGuide — il codice di una voce', () => {
    test('fra i punti della struttura: «Codice: facoltativo, unico nel piano.»', () => {
        const testo = mount(OperazioniContiGuide, {
            props: { open: true },
            global: { stubs: { Sheet: passa, SheetContent: passa, SheetHeader: passa, SheetTitle: passa, SheetDescription: passa } },
        }).text().replace(/\s+/g, ' ');

        expect(testo).toContain('Codice: facoltativo, unico nel piano.');
    });
});

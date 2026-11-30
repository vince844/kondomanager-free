// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La colonna «Pagamento» dell'elenco delle fatture: la nota nata da uno storno nasce «aperta» ma non ha niente da pagare, e porta il segno «Storno»
 * invece di «Da pagare». Il server la riconosce (`e_nata_da_storno`, anche le note più vecchie senza la loro chiave). La nota vera del fornitore
 * e la fattura stornata restano come prima.
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { defineComponent, type VNode } from 'vue';

vi.mock('./DataTableRowActions.vue', () => ({ default: { template: '<span />' } }));
vi.mock('@/components/gestionale/movimenti/fatture/DataTableColumnHeader.vue', () => ({ default: { template: '<span />' } }));

const { createColumns } = await import('./columns');

const statoDi = (fattura: Record<string, unknown>): string => {
    const colonna = createColumns(1).find((c) => (c as { accessorKey?: string }).accessorKey === 'stato_pagamento') as { cell: (ctx: unknown) => VNode };
    const w = mount(defineComponent({ render: () => colonna.cell({ row: { original: fattura } }) }));

    return w.text().trim();
};

describe('la colonna del pagamento', () => {
    test('la nota dello storno dice «Storno», non «Da pagare»', () => {
        expect(statoDi({ tipo_documento: 'nota_credito', stato_pagamento: 'aperta', e_nata_da_storno: true, dati_extra: {} })).toBe('Storno');
    });

    test('la nota vera del fornitore, aperta, resta «Da pagare»; la fattura stornata resta «Stornata»', () => {
        expect(statoDi({ tipo_documento: 'nota_credito', stato_pagamento: 'aperta', e_nata_da_storno: false, dati_extra: {} })).toBe('Da pagare');
        expect(statoDi({ tipo_documento: 'fattura', stato_pagamento: 'stornata', dati_extra: { is_stornata: true } })).toBe('Stornata');
    });
});

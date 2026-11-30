// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/** Coda 859: nella colonna «Causale» del libro giornale, sotto la causale, il nome di chi ha pagato; senza nome, la causale da sola. */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { defineComponent, type VNode } from 'vue';

vi.mock('@/components/gestionale/movimenti/fatture/DataTableColumnHeader.vue', () => ({ default: { template: '<span />' } }));

const { createColumns } = await import('./columns');

const causaleDi = (scrittura: Record<string, unknown>) => {
    const colonna = createColumns().find((c) => (c as { accessorKey?: string }).accessorKey === 'causale') as { cell: (ctx: unknown) => VNode };

    return mount(defineComponent({ render: () => colonna.cell({ row: { original: scrittura } }) }));
};

describe('la causale del libro giornale', () => {
    test('con il nome: una seconda riga piccola sotto la causale', () => {
        const w = causaleDi({ causale: 'Incasso rate', persona: 'Anna Rossi per conto di Mario Rossi' });

        const nome = w.get('[data-testid="chi-della-scrittura"]');
        expect(nome.text()).toBe('Anna Rossi per conto di Mario Rossi');
        expect(nome.classes()).toContain('text-muted-foreground');
        expect(w.text().indexOf('Incasso rate')).toBeLessThan(w.text().indexOf('Anna Rossi'));
    });

    test('senza nome: la causale da sola', () => {
        const w = causaleDi({ causale: 'Emissione rata', persona: null });

        expect(w.text()).toBe('Emissione rata');
        expect(w.find('[data-testid="chi-della-scrittura"]').exists()).toBe(false);
    });
});

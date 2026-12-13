// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La colonna «Gestione» del registro. Un incasso che paga rate di due gestioni dice quanto è andato a ognuna; con le righe di una gestione sola, diversa
 * dall'intestazione, dice quella delle righe; senza `gestioni` la gestione dell'intestazione, come sempre. Un nome lungo si accorcia, la cifra resta intera.
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { defineComponent, type VNode } from 'vue';

vi.mock('@/components/gestionale/movimenti/fatture/DataTableColumnHeader.vue', () => ({ default: { template: '<span />' } }));

const { createColumns } = await import('./columns');

const cella = (scrittura: Record<string, unknown>) => {
    const colonna = createColumns().find((c) => (c as { id?: string }).id === 'gestione') as { cell: (ctx: unknown) => VNode };

    return mount(defineComponent({ render: () => colonna.cell({ row: { original: scrittura } }) }));
};

const pulito = (t: string) => t.replace(/[\s\u00a0]+/g, ' ').trim();
/** Il testo pezzo per pezzo (gli elementi senza figli): nome e cifra stanno in due elementi, con lo spazio che li separa fatto dallo stile. */
const testo = (w: ReturnType<typeof cella>) => Array.from(w.element.querySelectorAll('span')).filter((n) => n.children.length === 0).map((n) => pulito(n.textContent ?? '')).join(' ');

describe('la gestione nel registro', () => {
    test('due gestioni: nome e cifra di ognuna', () => {
        const w = cella({ gestione: { id: 1, nome: 'Ordinaria' }, gestioni: [{ id: 1, nome: 'Ordinaria', importo: 12000 }, { id: 2, nome: 'Tetto', importo: 8000 }] });

        expect(testo(w)).toBe('Ordinaria € 120,00 Tetto € 80,00');
    });

    test('una gestione sola diversa dall\'intestazione: quella delle righe, con la sua cifra', () => {
        const w = cella({ gestione: { id: 2, nome: 'Tetto' }, gestioni: [{ id: 1, nome: 'Ordinaria', importo: 12000 }] });

        expect(testo(w)).toBe('Ordinaria € 120,00');
        expect(testo(w)).not.toContain('Tetto');
    });

    test('senza `gestioni` la gestione dell\'intestazione', () => {
        expect(cella({ gestione: { id: 2, nome: 'Tetto' }, gestioni: null }).text()).toBe('Tetto');
        expect(cella({ gestione: null }).text()).toBe('—');
    });

    test('un nome lungo si accorcia da solo e la cifra non è nel testo accorciato', () => {
        const nome = 'Lavori straordinari di rifacimento della facciata e del tetto 2026';
        const w = cella({ gestione: { id: 1, nome }, gestioni: [{ id: 1, nome, importo: 12345 }, { id: 2, nome: 'Tetto', importo: 8000 }] });
        const riga = w.findAll('span').find((s) => s.attributes('title') === nome)!;
        const figli = riga.findAll(':scope > span');

        expect(figli[0].classes()).toContain('truncate');
        expect(figli[0].text()).toBe(nome);
        expect(figli[1].classes()).toContain('shrink-0');
        expect(figli[1].classes()).not.toContain('truncate');
        expect(pulito(figli[1].text())).toBe('€ 123,45');
    });
});

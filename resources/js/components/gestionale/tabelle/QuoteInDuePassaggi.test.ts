// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La pagina delle quote di una tabella in due passaggi (issue #75): si legge e basta.
 *
 * I millesimi li scrive il programma: la pagina li mostra per intero, con il calcolo accanto a
 * ogni unità, e non offre nessun modo di cambiarli — né una casella, né «Salva quote».
 */

import { describe, expect, test } from 'vitest';
import { mount } from '@vue/test-utils';
import QuoteInDuePassaggi from './QuoteInDuePassaggi.vue';

(globalThis as unknown as { route: unknown }).route = (name: string, p: Record<string, number>) => `/${name}/${p.condominio}/${p.tabella}`;

const quota = (id: number, nome: string, palazzina: string, valore: string) => ({ id, valore, immobile: { id, nome, palazzina: { name: palazzina } } });

function monta(nonPronti: { palazzina_id: number; edificio: string; motivo: string }[] = []) {
    return mount(QuoteInDuePassaggi, {
        props: {
            condominioId: 28,
            tabella: { id: 74, nome: 'Millesimi complesso', numero_decimali: 2 },
            millesimi: [quota(2, 'Appartamento 1', 'Edificio D', '15.28051'), quota(1, 'Appartamento 1', 'Edificio A', '51.60000'), quota(3, 'Appartamento 2', 'Edificio A', '34.40000')] as never,
            calcolo: { 1: 'Edificio A 86 × 600 / 1.000', 2: 'Edificio D 161 × 94,91 / 1.000', 3: 'Edificio A 86 × 400 / 1.000' },
            nonPronti,
        },
        global: { mocks: { route: (globalThis as unknown as { route: unknown }).route }, stubs: { Link: { template: '<a><slot /></a>' } } },
    });
}

describe('la pagina delle quote di una tabella in due passaggi', () => {
    test('ogni unità ha il suo valore con cinque decimali e il calcolo accanto, edificio per edificio', () => {
        const w = monta();
        const righe = w.findAll('tbody tr').map((tr) => tr.findAll('td').map((td) => (td.findAll('div').length > 0 ? td.findAll('div').map((d) => d.text()).join(' ') : td.text()).replace(/\s+/g, ' ')));

        expect(righe).toEqual([
            ['Appartamento 1 Edificio A Edificio A 86 × 600 / 1.000', 'Edificio A 86 × 600 / 1.000', '51,60000'],
            ['Appartamento 2 Edificio A Edificio A 86 × 400 / 1.000', 'Edificio A 86 × 400 / 1.000', '34,40000'],
            ['Appartamento 1 Edificio D Edificio D 161 × 94,91 / 1.000', 'Edificio D 161 × 94,91 / 1.000', '15,28051'],
        ]);
        expect(w.find('[data-test="quote-totale"]').text()).toBe('101,28051');
    });

    test('non c\'è niente da scrivere né da salvare', () => {
        const w = monta();

        expect(w.findAll('input')).toHaveLength(0);
        expect(w.findAll('button[type="submit"]')).toHaveLength(0);
        expect(w.text()).not.toContain('Salva quote');
        expect(w.text()).not.toContain('Associa in blocco');
        expect(w.text()).toContain('in due passaggi');
        expect(w.find('[data-test="vai-agli-edifici"]').exists()).toBe(true);
    });

    test('un edificio non pronto si dice in testa, con il motivo', () => {
        expect(monta().find('[data-test="quote-non-pronti"]').exists()).toBe(false);

        const w = monta([{ palazzina_id: 9, edificio: 'Edificio C', motivo: 'non ha una tabella interna' }]);

        expect(w.find('[data-test="quote-non-pronti"]').text().replace(/\s+/g, ' ')).toContain('Edificio C non ha una tabella interna.');
        expect(w.find('[data-test="quote-non-pronti"]').text()).toContain('il piano rate non si genera');
    });
});

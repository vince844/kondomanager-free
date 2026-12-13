// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Rilievo M4 dello scettico della tappa 2: lo sforo di una voce è uno, con l'elenco delle fatture che lo hanno portato. Il caso: Pulizia scale, preventivo
 * € 2.400,00, due fatture ordinarie oltre il preventivo che portano lo speso a € 2.820,00: una scheda da € 420,00, non due.
 */
import { describe, expect, test } from 'vitest';
import { mount } from '@vue/test-utils';

const DettaglioConto = (await import('./DettaglioConto.vue')).default;

const pulizia = {
    id: 7, nome: 'Pulizia scale', tipo: 'spesa', parent_id: 3, is_capitolo: false, is_tecnico: false,
    importo: '€ 2.820,00', importo_raw: 282000, budget_originale_raw: 240000, speso_raw: 282000, impegnato: 0,
    percentuale_copertura: 0, tabelle_millesimali: [], sottoconti: [],
    strategie_sforo: [{
        strategia: 'conguaglio_fine_anno', importo: 42000, motivazione: 'aumento ISTAT',
        fatture: [
            { numero: 'FT-1', data: '20/10/2026', importo: 252000, strada: 'rendiconto', strategia: 'conguaglio_fine_anno', nota: 'aumento ISTAT' },
            { numero: 'FT-2', data: '25/10/2026', importo: 30000, strada: 'rendiconto', strategia: 'conguaglio_fine_anno', nota: null },
        ],
    }],
};

describe('la scheda dello sforo della voce', () => {
    test('una scheda sola da € 420,00, con l\'elenco delle fatture (numero, data, importo, strada, nota)', () => {
        const w = mount(DettaglioConto, { props: { conto: pulizia, condominioId: 1, esercizioId: 4, gestioneId: 9 }, global: { stubs: { Link: { template: '<a><slot /></a>' } } } });
        const testo = w.text().replace(/[\s ]+/g, ' ');

        // Una scheda sola (un solo badge «A Consuntivo»), non una per fattura.
        expect(w.text().match(/A Consuntivo/g)).toHaveLength(1);
        const righe = w.findAll('[data-testid="fattura-dello-sforo"]').map((r) => r.text().replace(/[\s ]+/g, ' '));
        expect(righe).toEqual([
            'Fattura n. FT-1, 20/10/2026, € 2.520,00: si approva con il rendiconto, attesa del conguaglio (aumento ISTAT)',
            'Fattura n. FT-2, 25/10/2026, € 300,00: si approva con il rendiconto, attesa del conguaglio',
        ]);
        expect(testo).toContain('A Consuntivo');
    });

    test('con una fattura sola la nota sta sotto il badge, e i dati di prima (senza l\'elenco) si leggono ancora', () => {
        const una = { ...pulizia, strategie_sforo: [{ ...pulizia.strategie_sforo[0], fatture: [pulizia.strategie_sforo[0].fatture![0]] }] };
        const w = mount(DettaglioConto, { props: { conto: una, condominioId: 1, esercizioId: 4, gestioneId: 9 }, global: { stubs: { Link: { template: '<a><slot /></a>' } } } });
        expect(w.text()).toContain('aumento ISTAT');

        const vecchia = { ...pulizia, strategie_sforo: [{ strategia: 'conguaglio_fine_anno', importo: 42000, motivazione: 'Nessuna nota' }] };
        const v = mount(DettaglioConto, { props: { conto: vecchia, condominioId: 1, esercizioId: 4, gestioneId: 9 }, global: { stubs: { Link: { template: '<a><slot /></a>' } } } });
        expect(v.findAll('[data-testid="fattura-dello-sforo"]')).toHaveLength(0);
        expect(v.text()).toContain('Nessuna nota');
    });

    // Rilievo M4 dello scettico delle correzioni: la scheda dice una strategia sola per la voce (la più urgente), ma ogni fattura dice la sua.
    test('due fatture con due strategie: ogni riga dice la sua, dopo la strada', () => {
        const mista = {
            ...pulizia,
            strategie_sforo: [{
                strategia: 'rata_integrativa', importo: 40000, motivazione: 'aumento ISTAT',
                fatture: [
                    { numero: 'FT-1', data: '20/10/2026', importo: 250000, strada: 'urgente', strategia: 'fondo_riserva', nota: 'perdita dalla colonna' },
                    { numero: 'FT-2', data: '25/10/2026', importo: 30000, strada: 'urgente', strategia: 'rata_integrativa', nota: null },
                ],
            }],
        };
        const w = mount(DettaglioConto, { props: { conto: mista, condominioId: 1, esercizioId: 4, gestioneId: 9 }, global: { stubs: { Link: { template: '<a><slot /></a>' } } } });
        const righe = w.findAll('[data-testid="fattura-dello-sforo"]').map((r) => r.text().replace(/[\s ]+/g, ' '));

        expect(righe).toEqual([
            'Fattura n. FT-1, 20/10/2026, € 2.500,00: lavori urgenti, con la ratifica, dal fondo di riserva (perdita dalla colonna)',
            'Fattura n. FT-2, 25/10/2026, € 300,00: lavori urgenti, con la ratifica, rata integrativa',
        ]);
    });
});

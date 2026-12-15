// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La finestra «Rimetti in ordine i versamenti di …» (1.13.0-beta.4, Coda 1092, bozza del 13/12/2026, sezioni 2 e 3): le righe «Si registra», «Si annulla
 * e si registra di nuovo» e «Resta dove è», la ricevuta, il cambio di gestione e gli interessi; il pulsante spento finché la proposta non c'è.
 */

import { describe, expect, test } from 'vitest';
import { mount } from '@vue/test-utils';
import FinestraRimettiInOrdine from './FinestraRimettiInOrdine.vue';
import type { PropostaOrdine } from '@/lib/gestionale/incassi/ordineDelleDate';

const passa = { template: '<div><slot /></div>' };
const stubs = { Dialog: passa, DialogContent: passa, DialogHeader: passa, DialogTitle: passa, DialogDescription: passa };
const rata = (numero: number, gestione = 'Ordinaria 2027') => ({ rata_id: numero, numero, descrizione: `Rata n.${numero}`, scadenza: '2027-01-31', gestione_id: 1, gestione, importo: 125000 });
const bianchi: PropostaOrdine = {
    persona: { id: 2, nome: 'Bianchi' }, nuovo: null, rate: [], impronta: 'c'.repeat(64), gestioni: ['Ordinaria 2027', 'Riscaldamento 2026/2027'],
    spostati: [{ scrittura_id: 44, protocollo: 'INC-2027-0044', data: '2027-03-15', importo: 125000, prima: [rata(3)], dopo: [rata(4, 'Riscaldamento 2026/2027')],
        parte_in_piu_prima: 0, parte_in_piu_dopo: 0, gestioni_prima: ['Ordinaria 2027'], gestioni_dopo: ['Riscaldamento 2026/2027'], cambia_gestione: true }],
    restano: [
        { scrittura_id: 40, protocollo: 'INC-2027-0040', data: '2027-02-10', importo: 40000, perche: '«Indicata da chi ha versato»', rate: [{ rata_id: 5, numero: 5, importo: 40000 }] },
        { scrittura_id: 30, protocollo: 'INC-2026-0030', data: '2026-12-28', importo: 125000, perche: 'l\'esercizio 2026 è approvato', rate: [{ rata_id: 2, numero: 2, importo: 125000 }] },
    ],
};

const monta = (props: Record<string, unknown>) => mount(FinestraRimettiInOrdine, { props: { open: true, ...props }, global: { stubs } });

describe('la finestra di Bianchi (bozza, sezione 3)', () => {
    test('le righe, nell\'ordine, con il perché di chi resta', () => {
        const w = monta({ proposta: bianchi });
        expect(w.text()).toContain('Rimetti in ordine i versamenti di Bianchi');
        const annulla = w.findAll('[data-testid="rimetti-si-annulla"]');
        expect(annulla).toHaveLength(1);
        expect(annulla[0].text()).toContain('15/03/2027 · INC-2027-0044');
        expect(annulla[0].text()).toContain('Rata 3 → Rata 4');
        expect(w.findAll('[data-testid="rimetti-resta"]').map((r) => r.text())).toEqual([
            expect.stringContaining('10/02/2027 · «Indicata da chi ha versato»'),
            expect.stringContaining('28/12/2026 · l\'esercizio 2026 è approvato'),
        ]);
        expect(w.find('[data-testid="rimetti-si-registra"]').exists()).toBe(false);
        expect(w.get('[data-testid="rimetti-gestioni"]').text()).toBe('Il versamento del 15/03 passa da Ordinaria 2027 a Riscaldamento 2026/2027: cambiano gli incassi di tutte e due le gestioni.');
        expect(w.get('[data-testid="rimetti-ricevute"]').text()).toContain('Sostituisce la ricevuta INC-2027-0044 del 15/03/2027');
    });

    test('«Rimetti in ordine» manda la conferma; mentre legge, o senza impronta, è spento', async () => {
        const w = monta({ proposta: bianchi });
        await w.get('[data-testid="rimetti-conferma"]').trigger('click');
        expect(w.emitted('conferma')).toHaveLength(1);

        expect(monta({ proposta: null, inLettura: true }).get('[data-testid="rimetti-conferma"]').attributes('disabled')).toBeDefined();
        expect(monta({ proposta: { ...bianchi, impronta: null } }).get('[data-testid="rimetti-conferma"]').attributes('disabled')).toBeDefined();
    });

    test('il rifiuto del server resta nella finestra', () => {
        const w = monta({ proposta: bianchi, errore: 'Nel frattempo i versamenti di Bianchi sono cambiati: rileggi che cosa si rimette in ordine e riprova.' });
        expect(w.get('[data-testid="rimetti-errore"]').text()).toContain('Nel frattempo i versamenti di Bianchi sono cambiati');
    });
});

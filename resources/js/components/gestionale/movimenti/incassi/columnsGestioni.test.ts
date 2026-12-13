// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/** Il badge della gestione nell'elenco degli incassi: con rate di due gestioni se ne vedono due, uno per gestione; con una sola come sempre. */

import { describe, expect, test } from 'vitest';
import { mount } from '@vue/test-utils';
import { defineComponent, h } from 'vue';

const { createColumns } = await import('./columns');

const base = {
    id: 90, numero_protocollo: 'INC-2026-0090', data_competenza: '2026-11-25', data_registrazione: '2026-11-25', causale: 'Bonifico', gestione_nome: 'Ordinaria',
    cassa_nome: 'Banca', stato: 'registrata', importo_totale_raw: 200, importo_totale_cents: 20000, importo_totale_formatted: '€ 200,00', cassa_tipo_label: 'Conto Corrente',
    dettagli_rate: [], anagrafica_id_principale: 7,
    pagante: { principale: 'Mario Rossi', altri_count: 0, lista_completa: 'Mario Rossi', ruolo: 'Proprietario', versato_da: null },
};

function cella(riga: Record<string, unknown>) {
    const colonna = createColumns(16).find((c) => (c as { accessorKey?: string }).accessorKey === 'causale')!;
    const render = colonna.cell as (contesto: unknown) => ReturnType<typeof h>;

    return mount(defineComponent({ render: () => render({ row: { original: riga, getValue: (k: string) => riga[k] } }) }));
}

const badge = (w: ReturnType<typeof cella>) => w.findAll('span.uppercase').map((s) => s.text()).filter((t) => t === 'Ordinaria' || t === 'Tetto' || t === 'Generica');

describe('il badge della gestione nell\'elenco degli incassi', () => {
    test('con rate di due gestioni, un badge per gestione', () => {
        expect(badge(cella({ ...base, gestione_nome: 'Ordinaria, Tetto', gestioni_nomi: ['Ordinaria', 'Tetto'] }))).toEqual(['Ordinaria', 'Tetto']);
    });

    test('con una gestione sola, quella di sempre', () => {
        expect(badge(cella({ ...base, gestioni_nomi: [] }))).toEqual(['Ordinaria']);
        expect(badge(cella({ ...base }))).toEqual(['Ordinaria']);
    });

    test('due rate «n. 1» di due gestioni sono due rate, non una', () => {
        const rata = (rata_id: number, gestione: string) => ({ rata_id, numero: 1, gestione, scadenza: '30/11/2026', immobile: 'Int. 1', importo_formatted: '€ 80,00', tipo: 'contanti', credito_di: null });
        const testo = (dettagli_rate: unknown[]) => cella({ ...base, dettagli_rate }).text();

        expect(testo([rata(91, 'Ordinaria'), rata(95, 'Tetto')])).toContain('2 rate');
        // La stessa rata su due unità resta una.
        expect(testo([rata(91, 'Ordinaria'), rata(91, 'Ordinaria')])).toContain('1 rata');
    });
});

describe('il badge «Acconto» nell\'elenco degli incassi (decisione 1311)', () => {
    test('il versamento senza rata nella gestione ha il badge giallo rounded-md; un incasso di rate no', () => {
        const con = cella({ ...base, acconto: true });
        const badgeAcconto = con.get('[data-testid="badge-acconto"]');
        expect(badgeAcconto.text()).toBe('Acconto');
        expect(badgeAcconto.classes()).toContain('rounded-md');
        expect(badgeAcconto.classes()).toContain('bg-amber-100');
        expect(cella({ ...base, acconto: false }).find('[data-testid="badge-acconto"]').exists()).toBe(false);
        expect(cella({ ...base }).find('[data-testid="badge-acconto"]').exists()).toBe(false);
    });

    test('Coda 1078: «Senza quote» è un badge grigio rounded-md accanto al giallo «Acconto», solo su un acconto senza quote', () => {
        const con = cella({ ...base, acconto: true, senza_quote: true });
        const senza = con.get('[data-testid="badge-senza-quote"]');
        expect(senza.text()).toBe('Senza quote');
        expect(senza.classes()).toContain('rounded-md');
        expect(senza.classes()).toContain('bg-slate-100');
        expect(senza.classes()).not.toContain('rounded-full');
        // Accanto: i due segni sono nella stessa riga.
        expect(senza.element.parentElement).toBe(con.get('[data-testid="badge-acconto"]').element.parentElement);
        // Un acconto di chi ha quote, e un incasso di rate, non lo hanno.
        expect(cella({ ...base, acconto: true, senza_quote: false }).find('[data-testid="badge-senza-quote"]').exists()).toBe(false);
        expect(cella({ ...base, acconto: false, senza_quote: true }).find('[data-testid="badge-senza-quote"]').exists()).toBe(false);
        expect(cella({ ...base, acconto: true }).find('[data-testid="badge-senza-quote"]').exists()).toBe(false);
    });
});

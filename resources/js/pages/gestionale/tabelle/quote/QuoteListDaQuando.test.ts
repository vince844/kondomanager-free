// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La griglia dei millesimi con gli anni già fatti (Coda 956, vista 2 della bozza): una colonna «2026» in sola lettura prima della colonna «Dal 2027», per
 * tutte le unità, con il fondo segnato per quelle diverse; «Nascondi il 2026» la toglie e lascia la frase; sul telefono la colonna non c'è e la cifra sta
 * sotto il nome («2026: 100.00»); con il 2026 approvato la colonna resta e il pulsante «Usa» no.
 *
 * Che cosa non copre: i valori li manda il server (prova Pest); qui si guarda come la griglia li mostra, e le classi del telefono, non lo schermo vero.
 */
import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    usePage: () => ({ props: { auth: { user: { roles: ['amministratore'], permissions: ['Modifica condomini'] } } } }),
}));

(globalThis as unknown as { route: unknown }).route = (name: string) => `/${name}`;

const QuoteList = (await import('./QuoteList.vue')).default;

const immobile = (i: number) => ({ id: i, nome: `Interno ${i}`, interno: String(i), piano: '1', superficie: 20, palazzina: null, scala: null, particella_catasto: null, subalterno_catasto: null });

const riga = (approvato = false, puo = true) => ({
    genere: 'millesimi', nome: 'Riscaldamento', prossimo: '2027', puo_usarli: puo, anni: puo ? ['2026'] : [],
    righe: [{ id: 1, nome: '2026', approvato, unita_diverse: 2, diversi: [2, 3], valori: { '1': '150.00', '2': '100.00', '3': '200.00' } }],
});

function monta(daQuandoRiga: unknown, quota = 'millesimi') {
    return mount(QuoteList, {
        props: {
            condominio: { id: 28, nome: 'Via Roma 12' } as never,
            tabella: { id: 74, condominio_id: 28, nome: 'Riscaldamento', tipo: 'standard', quota, attiva: true, numero_decimali: 2 } as never,
            millesimi: [['150.00', 1], ['120.00', 2], ['180.00', 3]].map(([v, i]) => ({ id: i, immobile: immobile(i as number), valore: v, coefficienti: null })) as never,
            immobili: [1, 2, 3].map(immobile) as never,
            daQuandoRiga: daQuandoRiga as never,
        },
        global: {
            mocks: { route: (name: string) => `/${name}` },
            stubs: {
                GestionaleLayout: { template: '<div><slot /></div>' }, PageHeaderGuide: { template: '<div />' }, Link: { template: '<a><slot /></a>' }, 'v-select': true,
                TooltipProvider: { template: '<div><slot /></div>' }, Tooltip: { template: '<div><slot /></div>' },
                TooltipTrigger: { template: '<div><slot /></div>' }, TooltipContent: { template: '<div><slot /></div>' },
            },
        },
    });
}

describe('la misura della tabella', () => {
    test.each([
        ['millesimi', 'Millesimi', 'Scrivi i millesimi di ogni unità.'],
        ['mtcubi', 'Metri cubi', 'Scrivi il consumo di ogni unità, in metri cubi.'],
        ['kwatt', 'Kilowatt', 'Scrivi il consumo di ogni unità, in kilowatt.'],
        ['persone', 'Persone', 'Scrivi le persone di ogni unità.'],
        ['quote', 'Quote', 'Scrivi le quote di ogni unità.'],
    ])('con «%s» la colonna si chiama «%s» e la frase sopra l\'elenco dice che cosa si scrive', (quota, nome, frase) => {
        const w = monta(null, quota);
        expect(w.findAll('thead th').map((t) => t.text())).toContain(nome);
        expect(w.text()).toContain(frase);
        expect(w.text()).not.toContain('Mtcubi');
    });
});

describe('la griglia con gli anni già fatti', () => {
    test('una colonna «2026» per tutte le unità, in sola lettura, prima della colonna «Dal 2027»', () => {
        const w = monta(riga());
        const intestazioni = w.findAll('thead th').map((t) => t.text());
        expect(intestazioni.indexOf('2026')).toBeGreaterThan(-1);
        expect(intestazioni.indexOf('2026')).toBeLessThan(intestazioni.findIndex((t) => t.startsWith('Dal 2027')));
        const celle = w.findAll('tbody tr').map((tr) => tr.findAll('td')[1].text());
        expect(celle).toEqual(['150.00', '100.00', '200.00']);
        expect(w.findAll('tbody tr')[0].findAll('td')[1].find('input').exists()).toBe(false);
    });

    test('le unità diverse hanno il fondo segnato, le altre no', () => {
        const righe = monta(riga()).findAll('tbody tr');
        expect(righe[0].classes().join(' ')).not.toContain('bg-slate-100');
        expect(righe[1].classes().join(' ')).toContain('bg-slate-100');
        expect(righe[2].classes().join(' ')).toContain('bg-slate-100');
    });

    test('sul telefono la colonna è nascosta dalle classi e la cifra sta sotto il nome', () => {
        const w = monta(riga());
        expect(w.find('thead th[data-testid=colonna-anno]').classes()).toContain('hidden');
        expect(w.find('thead th[data-testid=colonna-anno]').classes()).toContain('sm:table-cell');
        const sotto = w.findAll('[data-testid=anno-telefono]');
        expect(sotto).toHaveLength(3);
        expect(sotto[1].text()).toBe('2026: 100.00');
        expect(sotto[1].classes()).toContain('sm:hidden');
    });

    test('«Nascondi il 2026» toglie la colonna e lascia la frase, con «Mostra il 2026»', async () => {
        const w = monta(riga());
        await w.get('[data-testid=da-quando-nascondi]').trigger('click');
        expect(w.findAll('thead th[data-testid=colonna-anno]')).toHaveLength(0);
        expect(w.findAll('[data-testid=anno-telefono]')).toHaveLength(0);
        expect(w.get('[data-testid=da-quando-riga]').text()).toContain('Questi millesimi valgono dal 2027.');
        expect(w.get('[data-testid=da-quando-nascondi]').text()).toBe('Mostra il 2026');
        await w.get('[data-testid=da-quando-nascondi]').trigger('click');
        expect(w.findAll('thead th[data-testid=colonna-anno]')).toHaveLength(1);
    });

    test('con il 2026 approvato la colonna resta e il pulsante «Usa questi anche» non c\'è', () => {
        const w = monta(riga(true, false));
        expect(w.findAll('thead th[data-testid=colonna-anno]')).toHaveLength(1);
        expect(w.text()).not.toContain('Usa questi anche');
    });

    test('senza riga la griglia è quella di sempre', () => {
        const w = monta(null);
        expect(w.findAll('thead th[data-testid=colonna-anno]')).toHaveLength(0);
        expect(w.find('[data-testid=da-quando-riga]').exists()).toBe(false);
    });
});

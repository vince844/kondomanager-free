// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La colonna «Rendiconto» dell'elenco degli esercizi: lo stato che il server manda per ogni esercizio (in bozza, fermato per l'assemblea, approvato),
 * in breve, con la frase intera nel titolo; senza lo stato, un trattino.
 */
import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { defineComponent, h } from 'vue';

vi.mock('@/components/gestionale/esercizi/DataTableRowActions.vue', () => ({ default: { template: '<span />' } }));
vi.mock('@/components/gestionale/esercizi/DataTableColumnHeader.vue', () => ({ default: { template: '<span />' } }));

const { getColumns } = await import('./columns');

const cella = (stati: Record<number, any>, id: number) => {
    const colonna = getColumns({ id: 3, nome: 'Via Verdi' } as any, stati).find((c) => c.id === 'rendiconto')!;
    const Cella = defineComponent({ render: () => h('div', [(colonna.cell as any)({ row: { original: { id } } })]) });

    return mount(Cella).find('div');
};

describe('la colonna del rendiconto negli esercizi', () => {
    test('fermato e approvato in breve, la frase intera nel titolo', () => {
        const stati = {
            9: { stato: 'presentata', frase: 'Fermato per l\'assemblea il 01/03/2027.', breve: 'Fermato il 01/03/2027' },
            8: { stato: 'approvata', frase: 'Approvato il 15/03/2026 (verbale n. 4).', breve: 'Approvato il 15/03/2026' },
        };
        expect(cella(stati, 9).text()).toBe('Fermato il 01/03/2027');
        expect(cella(stati, 9).find('[data-stato-rendiconto]').attributes('title')).toBe('Fermato per l\'assemblea il 01/03/2027.');
        expect(cella(stati, 8).find('[data-stato-rendiconto="approvata"]').text()).toBe('Approvato il 15/03/2026');
    });

    test('senza lo stato, un trattino', () => {
        expect(cella({}, 9).text()).toBe('–');
    });
});

describe('l\'avviso delle date sovrapposte', () => {
    const cellaDelNome = (sovrapposizioni: Record<number, string[]>, id: number) => {
        const colonna = getColumns({ id: 3, nome: 'Via Verdi' } as any, {}, sovrapposizioni).find((c: any) => c.accessorKey === 'nome')!;
        const Cella = defineComponent({ render: () => h('div', [(colonna.cell as any)({ row: { original: { id }, getValue: () => '2025' } })]) });

        return mount(Cella);
    };

    test('sulla riga di un esercizio sovrapposto dice con quali', () => {
        expect(cellaDelNome({ 9: ['2025 bis'] }, 9).find('[data-sovrapposizione]').text()).toBe('Si sovrappone a «2025 bis»');
        expect(cellaDelNome({ 9: ['A', 'B', 'C'] }, 9).find('[data-sovrapposizione]').text()).toBe('Si sovrappone a «A», «B» e «C»');
    });

    test('senza sovrapposizioni c\'è solo il nome', () => {
        const w = cellaDelNome({ 9: ['x'] }, 8);
        expect(w.find('[data-sovrapposizione]').exists()).toBe(false);
        expect(w.text()).toBe('2025');
    });
});

describe('il badge dei quattro momenti (decisione 1081, bozza approvata, decisione 1145)', () => {
    const cellaDelloStato = (stato: string) => {
        const colonna = getColumns({ id: 3, nome: 'Via Verdi' } as any).find((c: any) => c.accessorKey === 'stato')!;
        const Cella = defineComponent({ render: () => h('div', [(colonna.cell as any)({ row: { original: { id: 1, stato }, getValue: () => stato } })]) });

        return mount(Cella).find('[data-momento]');
    };

    test('in corso verde, terminato, approvato e bloccato grigi: badge rounded-md, mai pillole', () => {
        expect(cellaDelloStato('aperto').text()).toBe('In corso');
        expect(cellaDelloStato('aperto').classes()).toEqual(expect.arrayContaining(['rounded-md', 'bg-emerald-50']));
        expect(cellaDelloStato('terminato').text()).toBe('Terminato');
        expect(cellaDelloStato('approvato').text()).toBe('Approvato');
        expect(cellaDelloStato('bloccato').text()).toBe('Bloccato');
        for (const stato of ['terminato', 'approvato', 'bloccato']) {
            expect(cellaDelloStato(stato).classes()).toEqual(expect.arrayContaining(['rounded-md', 'bg-slate-100']));
            expect(cellaDelloStato(stato).classes()).not.toContain('rounded-full');
        }
    });

    test('nessun «Aperto» né «Chiuso» con l\'icona di prima; uno stato rimasto da una versione di prima si legge com\'è', () => {
        expect(cellaDelloStato('aperto').text()).not.toBe('Aperto');
        expect(cellaDelloStato('chiuso').text()).toBe('Chiuso');
        expect(cellaDelloStato('chiuso').find('svg').exists()).toBe(false);
    });
});

describe('il riepilogo dell\'apertura sotto il nome (decisione 1154)', () => {
    const cellaDelNome = (riepiloghi: Record<number, string>, id: number) => {
        const colonna = getColumns({ id: 3, nome: 'Via Verdi' } as any, {}, {}, riepiloghi).find((c: any) => c.accessorKey === 'nome')!;
        const Cella = defineComponent({ render: () => h('div', [(colonna.cell as any)({ row: { original: { id }, getValue: () => 'Esercizio 2027' } })]) });

        return mount(Cella);
    };

    test('l\'esercizio aperto con il clic ha «Riepilogo dell\'apertura», che apre il PDF in un\'altra scheda', () => {
        const link = cellaDelNome({ 9: '/admin/gestionale/3/esercizi/9/riepilogo-apertura' }, 9).get('[data-riepilogo]');
        expect(link.element.tagName).toBe('A');
        expect(link.text()).toBe('Riepilogo dell\'apertura');
        expect(link.attributes('href')).toBe('/admin/gestionale/3/esercizi/9/riepilogo-apertura');
        expect(link.attributes('target')).toBe('_blank');
        expect(link.attributes('rel')).toBe('noopener');
        expect(link.classes()).toContain('text-xs');
    });

    test('un esercizio senza riepilogo ha solo il nome', () => {
        const w = cellaDelNome({ 9: '/x' }, 8);
        expect(w.find('[data-riepilogo]').exists()).toBe(false);
        expect(w.text()).toBe('Esercizio 2027');
    });
});

describe('«Le stampe della chiusura (n)» sotto il nome (decisione 1185)', () => {
    const gruppo = (titolo: string, annullata: boolean, n: number) => ({ titolo, annullata, stampe: Array.from({ length: n }, (_, i) => ({ chiave: 'riepilogo', nome: `Stampa ${i}`, sotto: '', href: `/s/${i}` })) });
    const cellaDelNome = (stampe: Record<number, unknown[]>, id: number) => {
        const colonna = getColumns({ id: 3, nome: 'Via Verdi' } as any, {}, {}, {}, {}, stampe as any).find((c: any) => c.accessorKey === 'nome')!;
        const Cella = defineComponent({ render: () => h('div', [(colonna.cell as any)({ row: { original: { id }, getValue: () => 'Esercizio 2026' } })]) });

        return mount(Cella);
    };

    test('il menu conta le stampe del gruppo più recente', () => {
        const w = cellaDelNome({ 9: [gruppo('Approvato il 15/04/2027', false, 4), gruppo('Approvazione annullata il 10/05/2027', true, 3)] }, 9);
        expect(w.get('[data-stampe-chiusura]').text()).toBe('Le stampe della chiusura (4)');
    });

    test('un esercizio senza stampe ha solo il nome', () => {
        const w = cellaDelNome({ 9: [gruppo('x', false, 1)] }, 8);
        expect(w.find('[data-stampe-chiusura]').exists()).toBe(false);
        expect(w.text()).toBe('Esercizio 2026');
    });
});

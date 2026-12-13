// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Le colonne «Inizio» e «Fine» dell'elenco delle gestioni (Coda 967): il periodo della gestione nell'esercizio della pagina, non le date del suo primo
 * anno. Se la riga non ha date nell'esercizio si vedono quelle della gestione, in grigio, con il suggerimento che lo dice.
 */
import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { defineComponent, h } from 'vue';

vi.mock('@inertiajs/vue3', () => ({ Link: { props: ['href'], template: '<a :href="href"><slot /></a>' }, router: { post: vi.fn(), delete: vi.fn() } }));
vi.mock('@/composables/permissions', () => ({ usePermission: () => ({ generateRoute: (nome: string) => nome }) }));
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const { createColumns } = await import('./columns');

const esercizio = { id: 8, nome: 'Esercizio 2026/2027', data_inizio: '2026-11-01T00:00:00.000000Z', data_fine: '2027-10-31T00:00:00.000000Z' } as never;
const condominio = { id: 12 } as never;
const colonna = (accessorKey: string) => (createColumns(condominio, esercizio) as Array<{ accessorKey?: string; cell?: (c: unknown) => unknown }>).find((c) => c.accessorKey === accessorKey)!;
const cella = (accessorKey: string, gestione: unknown) => mount(defineComponent({ render: () => h('div', [colonna(accessorKey).cell!({ row: { original: gestione } }) as never]) }),
    { global: { stubs: { Tooltip: { template: '<div><slot /></div>' }, TooltipProvider: { template: '<div><slot /></div>' }, TooltipTrigger: { template: '<div><slot /></div>' },
        TooltipContent: { template: '<p data-testid="suggerimento"><slot /></p>' } } } });

// L'ordinaria agganciata di anno in anno: le sue date sono quelle del primo anno, il periodo nel 2026/2027 è un altro.
const ordinaria = { id: 1, nome: 'Ordinaria', tipo: 'ordinaria', data_inizio: '2024-11-01', data_fine: '2025-10-31',
    periodo: { data_inizio: '2026-11-01', data_fine: '2027-10-31', della_gestione: false } };

describe('«Inizio» e «Fine» dell\'elenco delle gestioni', () => {
    test('dicono il periodo nell\'esercizio della pagina, non le date della gestione', () => {
        expect(cella('data_inizio', ordinaria).text()).toBe('01/11/2026');
        expect(cella('data_fine', ordinaria).text()).toBe('31/10/2027');
        expect(cella('data_inizio', ordinaria).find('[data-testid="suggerimento"]').exists()).toBe(false);
    });

    test('una riga senza date nell\'esercizio mostra quelle della gestione, in grigio, con il suggerimento', () => {
        const ascensore = { id: 2, nome: 'Sostituzione ascensore', tipo: 'straordinaria', data_inizio: '2026-01-01', data_fine: '2026-06-30',
            periodo: { data_inizio: '2026-01-01', data_fine: '2026-06-30', della_gestione: true } };
        const fine = cella('data_fine', ascensore);
        expect(fine.get('[data-testid="data-della-gestione"] > span').text()).toBe('30/06/2026');
        expect(fine.get('[data-testid="data-della-gestione"]').classes()).toContain('text-slate-500');
        // Il suggerimento si apre anche da tastiera (Tab) e al tocco: la «i» prende il fuoco, ha il testo per chi legge, e un clic la apre.
        const info = fine.get('[data-testid="info-data-della-gestione"]');
        expect(info.attributes('tabindex')).toBe('0');
        expect(info.attributes('aria-label')).toBe('Le date della gestione: nel 2026/2027 non ha un periodo');
        expect(fine.get('[data-testid="suggerimento"]').text()).toBe('Le date della gestione: nel 2026/2027 non ha un periodo');
    });

    test('senza `periodo` (la pagina non lo manda) restano le date della gestione, senza suggerimento', () => {
        const g = { id: 3, nome: 'Altra', tipo: 'ordinaria', data_inizio: '2026-01-01', data_fine: '2026-12-31' };
        expect(cella('data_inizio', g).text()).toBe('01/01/2026');
        expect(cella('data_inizio', g).find('[data-testid="suggerimento"]').exists()).toBe(false);
    });
});

describe('«In corso» nella colonna «Fine» (Coda 1037)', () => {
    test('una straordinaria con i lavori in corso dice «In corso», non il 31/12 dell\'esercizio; finiti, dice il giorno', () => {
        const facciata = { id: 4, nome: 'Facciata 2026', tipo: 'straordinaria', data_inizio: '2026-03-01', data_fine: null,
            periodo: { data_inizio: '2026-11-01', data_fine: '2027-10-31', della_gestione: false }, lavori: { in_corso: true, fine: null, si_riapre: false } };
        const fine = cella('data_fine', facciata);
        expect(fine.get('[data-test="lavori-in-corso"]').text()).toBe('In corso');
        expect(fine.get('[data-test="lavori-in-corso"]').classes()).toContain('rounded-md');
        expect(fine.text()).not.toContain('31/10/2027');
        const finiti = { ...facciata, data_fine: '2027-02-15', periodo: { data_inizio: '2026-11-01', data_fine: '2027-02-15', della_gestione: false },
            lavori: { in_corso: false, fine: '2027-02-15', si_riapre: true } };
        expect(cella('data_fine', finiti).text()).toBe('15/02/2027');
    });
});

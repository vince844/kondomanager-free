// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il cassetto con le persone di una rata raggruppata dell'agenda dello studio: chi la deve pagare e quanto, il totale, il
 * nome che porta alla scheda solo a chi ha «Visualizza anagrafiche», il filtro dalle sei persone in su, «Apri il piano rate».
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';

const chiGuarda = vi.hoisted(() => ({ permessi: [] as string[] }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    usePage: () => ({ props: { auth: { user: { id: 1, roles: ['collaboratore'], get permissions() { return chiGuarda.permessi; } } } } }),
}));

const route = (nome: string, parametri?: Record<string, unknown>) => `/${nome}/${parametri?.anagrafica ?? ''}`;
(globalThis as Record<string, unknown>).route = route;

const CassettoPersoneRata = (await import('./CassettoPersoneRata.vue')).default;

beforeEach(() => {
    chiGuarda.permessi = ['Accesso pannello amministratore', 'Visualizza anagrafiche'];
});

const DUE = [
    { evento_id: 1, anagrafica_id: 11, nome: 'Elsa Acquirente', importo: 10000 },
    { evento_id: 2, anagrafica_id: 9, nome: 'Ugo Venditore', importo: 1500 },
];

function monta(persone = DUE, pianoUrl: string | null = '/admin/gestionale/16/esercizi/29/piani-rate/141') {
    return mount(CassettoPersoneRata, {
        props: {
            open: true,
            evento: {
                id: 2626,
                title: 'Scadenza rata 12 - Preventivo 2026',
                condomini: [{ id: 16, nome: 'Prova subentro B3a' }],
                gruppo: { persone, totale: persone.reduce((s, p) => s + p.importo, 0), numero_rata: 12, piano_url: pianoUrl },
            } as never,
        },
        global: {
            mocks: { route },
            stubs: {
                Sheet: { template: '<div><slot /></div>' },
                SheetContent: { template: '<div data-cassetto-persone-rata><slot /></div>' },
                SheetHeader: { template: '<div><slot /></div>' },
                SheetTitle: { template: '<h2><slot /></h2>' },
                SheetDescription: { template: '<p data-descrizione><slot /></p>' },
                Link: { props: ['href'], template: '<a :href="href" data-link><slot /></a>' },
            },
        },
    });
}

const righe = (pagina: ReturnType<typeof monta>) =>
    pagina.findAll('[data-persona-della-rata]').map((r) => `${r.find('[data-nome]').text()} ${r.find('[data-importo]').text()}`);

describe('il cassetto delle persone della rata', () => {
    test('il titolo, la rata e il condominio; chi la deve pagare e quanto; il totale; il piano rate', () => {
        const pagina = monta();
        expect(pagina.find('h2').text()).toBe('Persone della rata');
        expect(pagina.find('[data-descrizione]').text().replace(/\s+/g, ' ')).toBe('Scadenza rata 12 - Preventivo 2026 · Prova subentro B3a');
        expect(pagina.find('[data-numero-persone]').text()).toBe('2 persone');
        expect(righe(pagina)).toEqual(['Elsa Acquirente € 100,00', 'Ugo Venditore € 15,00']);
        expect(pagina.find('[data-totale-rata] strong').text()).toBe('€ 115,00');
        expect(pagina.find('[data-azione="apri-piano-rate"]').attributes('href')).toBe('/admin/gestionale/16/esercizi/29/piani-rate/141');
    });

    test('il nome porta alla scheda della persona a chi ha «Visualizza anagrafiche»', () => {
        const pagina = monta();
        expect(pagina.findAll('[data-persona-della-rata] a').map((a) => a.attributes('href'))).toEqual(['/admin.anagrafiche.show/11', '/admin.anagrafiche.show/9']);
    });

    test('senza «Visualizza anagrafiche» il nome non porta da nessuna parte; senza piano, niente «Apri il piano rate»', () => {
        chiGuarda.permessi = ['Accesso pannello amministratore'];
        const pagina = monta(DUE, null);
        expect(pagina.find('[data-persona-della-rata] a').exists()).toBe(false);
        expect(righe(pagina)).toHaveLength(2);
        expect(pagina.find('[data-azione="apri-piano-rate"]').exists()).toBe(false);
    });

    test('il filtro c’è dalle sei persone in su, cerca nel nome e lascia il totale della rata', async () => {
        expect(monta().find('[data-campo="cerca-persone-rata"]').exists()).toBe(false);

        const sei = ['Anna Bianchi', 'Bruno Neri', 'Carla Rossi', 'Dario Verdi', 'Elena Gialli', 'Franco Blu'].map((nome, i) => ({
            evento_id: i + 1,
            anagrafica_id: i + 1,
            nome,
            importo: 1000,
        }));
        const pagina = monta(sei);
        await pagina.find('[data-campo="cerca-persone-rata"]').setValue('ross');
        await flushPromises();
        expect(righe(pagina)).toEqual(['Carla Rossi € 10,00']);
        expect(pagina.find('[data-numero-persone]').text()).toBe('1 persona');
        expect(pagina.find('[data-totale-rata] strong').text()).toBe('€ 60,00');

        await pagina.find('[data-campo="cerca-persone-rata"]').setValue('zzz');
        await flushPromises();
        expect(pagina.text()).toContain('Nessuna persona corrisponde alla ricerca.');
    });
});

describe('CassettoPersoneRata — le persone di un evento qualunque (12/12)', () => {
    test('«Persone dell’evento», «Chi lo vede», i nomi senza importi e senza totale', () => {
        const pagina = mount(CassettoPersoneRata, {
            props: {
                open: true,
                evento: {
                    id: 3001,
                    title: 'Lettura dei contatori',
                    condomini: [{ id: 16, nome: 'Via roma' }],
                    anagrafiche: [{ id: 9, nome: 'Marta Acciaioli' }, { id: 11, nome: 'Cecilia Angeli' }],
                    gruppo: null,
                } as never,
            },
            global: {
                mocks: { route },
                stubs: {
                    Sheet: { template: '<div><slot /></div>' },
                    SheetContent: { template: '<div data-cassetto-persone-rata><slot /></div>' },
                    SheetHeader: { template: '<div><slot /></div>' },
                    SheetTitle: { template: '<h2><slot /></h2>' },
                    SheetDescription: { template: '<p data-descrizione><slot /></p>' },
                    Link: { props: ['href'], template: '<a :href="href" data-link><slot /></a>' },
                },
            },
        });
        expect(pagina.get('h2').text()).toBe('Persone dell’evento');
        expect(pagina.text()).toContain('Chi lo vede');
        expect(pagina.get('[data-numero-persone]').text()).toBe('2 persone');
        expect(pagina.findAll('[data-persona-della-rata] [data-nome]').map((n) => n.text())).toEqual(['Marta Acciaioli', 'Cecilia Angeli']);
        expect(pagina.find('[data-importo]').exists()).toBe(false);
        expect(pagina.find('[data-totale-rata]').exists()).toBe(false);
        expect(pagina.find('[data-azione="apri-piano-rate"]').exists()).toBe(false);
        expect(pagina.findAll('[data-link]').map((a) => a.attributes('href'))).toEqual(['/admin.anagrafiche.show/9', '/admin.anagrafiche.show/11']);
    });
});

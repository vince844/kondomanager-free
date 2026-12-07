// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La pagina «Edifici» di una tabella in due passaggi (issue #75): il primo passaggio.
 *
 * Le cose che la pagina deve dire giuste, e che a occhio sfuggono: lo stato di ogni tabella interna con i numeri scritti come li legge
 * l'amministratore, il segno «provvisoria» che viene dalla colonna e non dal nome, il pulsante delle parti uguali solo dove serve, il menu con
 * il solo nome della tabella, e «Torna a mano» che prima chiede.
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

const permessi = vi.hoisted(() => ({ elenco: ['Modifica condomini'] as string[] }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    usePage: () => ({
        props: { flash: {}, auth: { user: { roles: ['amministratore'], permissions: permessi.elenco } } },
    }),
}));

// Il menu della tabella interna: le sue voci come testo, per leggere che cosa propone.
vi.mock('vue-select', () => ({
    default: { props: ['options'], template: '<ul class="menu"><li v-for="o in options" :key="String(o.id)">{{ o.label }}</li></ul>' },
}));

(globalThis as unknown as { route: unknown }).route = (name: string) => `/${name}`;

const EdificiList = (await import('./EdificiList.vue')).default;

const interna = (id: number, nome: string, palazzina: number, extra: Record<string, unknown> = {}) =>
    ({ id, nome, palazzina_id: palazzina, unita: 6, vuoti: 0, totale: '1000', provvisoria: false, ...extra });

function monta(formazione: 'a_mano' | 'due_passaggi' = 'due_passaggi') {
    return mount(EdificiList, {
        props: {
            condominio: { id: 28, nome: 'Condominio Demo KM' } as never,
            tabella: { id: 74, nome: 'Millesimi complesso', formazione },
            edifici: [
                { palazzina_id: 1, edificio: 'Palazzina A', unita: 6, valore: '86', tabella_interna_id: 10, proposta_id: 10 },
                { palazzina_id: 2, edificio: 'Palazzina B', unita: 4, valore: '108', tabella_interna_id: 11, proposta_id: null },
                { palazzina_id: 3, edificio: 'Palazzina C', unita: 4, valore: '161', tabella_interna_id: null, proposta_id: null },
            ],
            interne: [
                interna(10, 'Proprietà — Palazzina A', 1, { totale: '1000.5' }),
                // Rinominata dall'amministratore: il segno resta, perché viene dalla colonna.
                interna(11, 'Palazzina B', 2, { unita: 4, provvisoria: true }),
            ],
            non_pronti: [],
            scritti_a_mano: 0,
            usata_da: [],
        },
        global: {
            mocks: { route: (name: string) => `/${name}` },
            stubs: {
                GestionaleLayout: { template: '<div><slot /></div>' },
                PageHeaderGuide: { template: '<div />' },
                TabellaInDuePassaggiGuide: true,
                ConfirmDialog: { props: ['modelValue', 'title'], template: '<div v-if="modelValue" data-test="conferma"><strong>{{ title }}</strong><slot /></div>' },
                Link: { template: '<a><slot /></a>' },
            },
        },
    });
}

describe('la pagina «Edifici» della tabella in due passaggi', () => {
    test('accanto a ogni tabella interna pronta: le unità e il totale, con il punto in mezzo spaziato e le migliaia', () => {
        const w = monta();

        expect(w.get('[data-test="edificio-1"]').text()).toContain('6 unità · totale 1.000,5');
        expect(w.get('[data-test="edificio-2"]').text()).toContain('4 unità · totale 1.000');
    });

    test('il segno «provvisoria» viene dalla colonna, anche se il nome non lo dice più, ed è un badge squadrato', () => {
        const w = monta();
        const segno = w.get('[data-test="edificio-provvisoria-2"]');

        expect(segno.text()).toBe('provvisoria');
        expect(segno.classes()).toContain('rounded-md');
        expect(segno.classes()).not.toContain('rounded-full');
        expect(w.find('[data-test="edificio-provvisoria-1"]').exists()).toBe(false);
    });

    test('le parti uguali si propongono solo all\'edificio senza tabella interna pronta', () => {
        const w = monta();

        expect(w.find('[data-test="edificio-parti-uguali-3"]').exists()).toBe(true);
        expect(w.find('[data-test="edificio-parti-uguali-1"]').exists()).toBe(false);
        expect(w.find('[data-test="edificio-parti-uguali-2"]').exists()).toBe(false);
    });

    test('il menu della tabella interna porta solo il nome della tabella', () => {
        const voci = monta().get('[data-test="edificio-1"]').findAll('.menu li').map((li) => li.text());

        expect(voci).toEqual(['— nessuna —', 'Proprietà — Palazzina A', 'Palazzina B']);
    });

    test('«Torna a mano» prima chiede, e dice che cosa resta delle righe e dei millesimi', async () => {
        const w = monta();
        expect(w.find('[data-test="conferma"]').exists()).toBe(false);

        await w.get('[data-test="edifici-torna-a-mano"]').trigger('click');
        const conferma = w.get('[data-test="conferma"]').text();

        expect(conferma).toContain('Tornare alla tabella a mano?');
        expect(conferma).toContain('Le righe degli edifici si tolgono');
        expect(conferma).toContain('I millesimi delle unità restano quelli calcolati adesso');
    });
});

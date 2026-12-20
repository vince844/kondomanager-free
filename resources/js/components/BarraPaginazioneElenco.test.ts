// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

const stato = vi.hoisted(() => ({
    consentite: [10, 20, 50, 100] as number[],
}));

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => ({
        props: {
            paginazione: { consentite: stato.consentite },
        },
    }),
}));

vi.mock('@/components/ui/select', () => ({
    Select: {
        name: 'Select',
        props: ['modelValue'],
        emits: ['update:modelValue'],
        template:
            '<div data-select-stub :data-value="modelValue"><slot /><button type="button" data-simula-cambio-50 @click="$emit(\'update:modelValue\', \'50\')">50</button><button type="button" data-simula-stesso @click="$emit(\'update:modelValue\', String(modelValue))">stesso</button></div>',
    },
    SelectTrigger: { name: 'SelectTrigger', template: '<button type="button"><slot /></button>' },
    SelectValue: { name: 'SelectValue', props: ['placeholder'], template: '<span>{{ placeholder }}</span>' },
    SelectContent: { name: 'SelectContent', template: '<div><slot /></div>' },
    SelectItem: {
        name: 'SelectItem',
        props: ['value'],
        template: '<div data-select-item :data-item-value="value"><slot /></div>',
    },
}));

import BarraPaginazioneElenco from './BarraPaginazioneElenco.vue';

beforeEach(() => {
    stato.consentite = [10, 20, 50, 100];
});

describe('BarraPaginazioneElenco — selettore righe per pagina e frecce prima/precedente/successiva/ultima', () => {
    test('resta nascosta quando meta.total è 0', () => {
        const w = mount(BarraPaginazioneElenco, {
            props: {
                meta: { current_page: 1, last_page: 1, per_page: 10, total: 0 },
            },
        });

        expect(w.find('nav').exists()).toBe(false);
    });

    test('resta visibile con una sola pagina quando ci sono elementi e include sempre meta.per_page tra le opzioni', () => {
        const w = mount(BarraPaginazioneElenco, {
            props: {
                meta: { current_page: 1, last_page: 1, per_page: 15, total: 6 },
            },
        });

        expect(w.find('nav').exists()).toBe(true);
        const opzioni = w.findAll('[data-select-item]').map((el) => el.attributes('data-item-value'));
        expect(opzioni).toEqual(['10', '15', '20', '50', '100']);

        expect(w.get('[data-paginazione="prima"]').attributes('disabled')).toBeDefined();
        expect(w.get('[data-paginazione="precedente"]').attributes('disabled')).toBeDefined();
        expect(w.get('[data-paginazione="successiva"]').attributes('disabled')).toBeDefined();
        expect(w.get('[data-paginazione="ultima"]').attributes('disabled')).toBeDefined();
    });

    test('emette cambia-pagina e precarica-pagina per prima, precedente, successiva e ultima', async () => {
        const w = mount(BarraPaginazioneElenco, {
            props: {
                meta: { current_page: 2, last_page: 4, per_page: 10, total: 35 },
                ariaLabel: 'Paginazione comunicazioni',
            },
        });

        expect(w.get('nav').attributes('aria-label')).toBe('Paginazione comunicazioni');

        await w.get('[data-paginazione="prima"]').trigger('mouseenter');
        await w.get('[data-paginazione="precedente"]').trigger('mouseenter');
        await w.get('[data-paginazione="successiva"]').trigger('mouseenter');
        await w.get('[data-paginazione="ultima"]').trigger('mouseenter');
        expect(w.emitted('precarica-pagina')).toEqual([[1], [1], [3], [4]]);

        await w.get('[data-paginazione="prima"]').trigger('click');
        await w.get('[data-paginazione="precedente"]').trigger('click');
        await w.get('[data-paginazione="successiva"]').trigger('click');
        await w.get('[data-paginazione="ultima"]').trigger('click');
        expect(w.emitted('cambia-pagina')).toEqual([[1], [1], [3], [4]]);
    });

    test('emette cambia-righe solo quando il numero scelto cambia davvero', async () => {
        const w = mount(BarraPaginazioneElenco, {
            props: {
                meta: { current_page: 2, last_page: 4, per_page: 10, total: 35 },
            },
        });

        await w.get('[data-simula-stesso]').trigger('click');
        expect(w.emitted('cambia-righe')).toBeUndefined();

        await w.get('[data-simula-cambio-50]').trigger('click');
        expect(w.emitted('cambia-righe')).toEqual([[50]]);
    });

    test('con «righe» offre quelle dell\'elenco, non quelle del server (i registri accettano 10, 25, 50, 100), e tiene sempre il valore in uso', () => {
        const opzioni = (perPage: number) => mount(BarraPaginazioneElenco, {
            props: { meta: { current_page: 1, last_page: 3, per_page: perPage, total: 25 }, righe: [10, 25, 50, 100] },
        }).findAll('[data-select-item]').map((el) => el.attributes('data-item-value'));

        expect(opzioni(10)).toEqual(['10', '25', '50', '100']);
        expect(opzioni(15)).toEqual(['10', '15', '25', '50', '100']);
    });
});

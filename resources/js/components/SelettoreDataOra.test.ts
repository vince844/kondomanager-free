// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Selettore data e ora in italiano (Proposta C sul campo + popover Proposta A).
 *
 * Sostituisce l'input nativo `datetime-local` per garantire sempre lingua italiana,
 * rispetto del minimo consentito e coerenza visiva con la grafica dello studio.
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { CalendarDate } from '@internationalized/date';
import SelettoreDataOra from './SelettoreDataOra.vue';

const stubsPopover = {
    Popover: {
        props: ['open'],
        emits: ['update:open'],
        template: '<div data-popover :data-open="String(Boolean(open))"><slot /></div>',
    },
    PopoverTrigger: { template: '<div data-trigger><slot /></div>' },
    PopoverContent: { template: '<div data-popover-content><slot /></div>' },
    Calendar: {
        name: 'Calendar',
        props: ['modelValue', 'minValue', 'defaultPlaceholder', 'locale', 'weekStartsOn'],
        emits: ['update:modelValue'],
        template: '<div data-calendar :data-locale="locale" :data-min="minValue ? String(minValue) : \'\'" />',
    },
};

function monta(props: Record<string, unknown> = {}) {
    return mount(SelettoreDataOra, {
        props: {
            modelValue: '',
            ...props,
        },
        global: { stubs: stubsPopover },
    });
}

afterEach(() => {
    vi.useRealTimers();
});

describe('SelettoreDataOra', () => {
    test('mostra il segnaposto quando è vuoto e la data formattata in italiano quando è compilato', () => {
        const vuoto = monta();
        expect(vuoto.get('[data-azione="apri-data-ora"]').text()).toContain('Scegli data e ora');

        const compilato = monta({ modelValue: '2026-11-30T09:15' });
        expect(compilato.get('[data-azione="apri-data-ora"]').text()).toContain('Lun 30 nov 2026 · 09:15');
    });

    test('usa il calendario in italiano e passa la data minima al calendario', () => {
        const pagina = monta({ min: '2026-11-29T14:20' });
        const cal = pagina.get('[data-calendar]');
        expect(cal.attributes('data-locale')).toBe('it-IT');
        expect(cal.attributes('data-min')).toBe('2026-11-29');
    });

    test('scegliendo giorno, ora e minuti emette il formato YYYY-MM-DDTHH:mm', async () => {
        const pagina = monta({ modelValue: '2026-11-30T09:00', min: '2026-11-29T14:00' });

        await pagina.get('button[data-ora="16"]').trigger('click');
        expect(pagina.emitted('update:modelValue')?.at(-1)).toEqual(['2026-11-30T16:00']);

        await pagina.setProps({ modelValue: '2026-11-30T16:00' });
        await pagina.get('button[data-min="30"]').trigger('click');
        expect(pagina.emitted('update:modelValue')?.at(-1)).toEqual(['2026-11-30T16:30']);

        pagina.findComponent({ name: 'Calendar' }).vm.$emit('update:modelValue', new CalendarDate(2026, 12, 5));
        await flushPromises();
        expect(pagina.emitted('update:modelValue')?.at(-1)).toEqual(['2026-12-05T16:00']);
    });

    test('disabilita ore e minuti precedenti al minimo nello stesso giorno', () => {
        const pagina = monta({ modelValue: '2026-11-29T14:30', min: '2026-11-29T14:20' });

        expect(pagina.get('button[data-ora="13"]').attributes('disabled')).toBeDefined();
        expect(pagina.get('button[data-ora="14"]').attributes('disabled')).toBeUndefined();
        expect(pagina.get('button[data-min="15"]').attributes('disabled')).toBeDefined();
        expect(pagina.get('button[data-min="20"]').attributes('disabled')).toBeUndefined();
    });

    test('Pulisci svuota il valore e Oggi propone una fascia valida dal minimo', async () => {
        vi.useFakeTimers({ now: new Date('2026-11-29T13:12:00Z') });   // a Roma le 14:12, l'ora di `min`
        const pagina = monta({ modelValue: '2026-11-30T09:00', min: '2026-11-29T14:12' });

        await pagina.get('button[data-azione="pulisci"]').trigger('click');
        expect(pagina.emitted('update:modelValue')?.at(-1)).toEqual(['']);

        await pagina.get('button[data-azione="oggi"]').trigger('click');
        expect(pagina.emitted('update:modelValue')?.at(-1)).toEqual(['2026-11-29T14:15']);
    });

    test('Oggi mette l\'ora di Roma, e dopo il minimo quella di adesso', async () => {
        vi.useFakeTimers({ now: new Date('2026-12-10T23:31:00Z') });   // a Roma è già l'11 dicembre, le 00:31
        const senzaMinimo = monta();
        await senzaMinimo.get('[data-azione="oggi"]').trigger('click');
        expect(senzaMinimo.emitted('update:modelValue')?.at(-1)).toEqual(['2026-12-11T00:35']);

        const minimoPassato = monta({ min: '2026-11-29T14:12' });
        await minimoPassato.get('[data-azione="oggi"]').trigger('click');
        expect(minimoPassato.emitted('update:modelValue')?.at(-1)).toEqual(['2026-12-11T00:35']);
    });

    test('con il minimo in un giorno che deve ancora venire «Oggi» non c\'è', async () => {
        vi.useFakeTimers({ now: new Date('2026-12-10T09:00:00Z') });
        const pagina = monta({ min: '2027-03-20T18:35' });
        pagina.getComponent(stubsPopover.Popover as never).vm.$emit('update:open', true);
        await pagina.vm.$nextTick();
        expect(pagina.find('[data-azione="oggi"]').exists()).toBe(false);
        expect(pagina.find('[data-azione="conferma"]').exists()).toBe(true);
    });

    test('vuoto, la colonna delle ore si apre sull\'ora da cui si parte: le 09, quella del minimo se è più tardi, o quella proposta', async () => {
        const viste: (string | null)[] = [];
        const prima = Element.prototype.scrollIntoView;
        Element.prototype.scrollIntoView = function (this: Element) { viste.push(this.getAttribute('data-ora')); };
        try {
            for (const props of [{}, { min: '2026-11-29T07:10' }, { min: '2026-11-29T14:20' }, { min: '2027-03-20T18:35', proposta: '2027-03-20T19:30' }]) {
                const pagina = monta(props);
                pagina.getComponent(stubsPopover.Popover as never).vm.$emit('update:open', true);
                await flushPromises();
            }
        } finally {
            Element.prototype.scrollIntoView = prima;
        }
        expect(viste).toEqual(['09', '09', '14', '19']);
    });

    describe('la proposta: da dove parte un campo vuoto', () => {
        const fine = { min: '2027-03-20T18:35', proposta: '2027-03-20T19:30' };

        test('il campo resta vuoto, e il calendario si apre su quel giorno', () => {
            const pagina = monta(fine);
            expect(pagina.get('[data-azione="apri-data-ora"]').text()).toContain('Scegli data e ora');
            expect(pagina.emitted('update:modelValue')).toBeUndefined();
            expect(String(pagina.findComponent({ name: 'Calendar' }).props('defaultPlaceholder'))).toBe('2027-03-20');
        });

        test('un\'ora scelta per prima vale per quel giorno; un giorno scelto per primo prende quell\'ora', async () => {
            const ora = monta(fine);
            expect(ora.get('button[data-ora="17"]').attributes('disabled')).toBeDefined();
            await ora.get('button[data-ora="21"]').trigger('click');
            expect(ora.emitted('update:modelValue')?.at(-1)).toEqual(['2027-03-20T21:30']);

            const giorno = monta(fine);
            giorno.findComponent({ name: 'Calendar' }).vm.$emit('update:modelValue', new CalendarDate(2027, 3, 21));
            await flushPromises();
            expect(giorno.emitted('update:modelValue')?.at(-1)).toEqual(['2027-03-21T19:30']);
        });

        test('con un valore già scelto non conta', async () => {
            const pagina = monta({ ...fine, modelValue: '2027-03-22T10:00' });
            expect(pagina.findComponent({ name: 'Calendar' }).props('defaultPlaceholder')).toBeUndefined();
            await pagina.get('button[data-ora="12"]').trigger('click');
            expect(pagina.emitted('update:modelValue')?.at(-1)).toEqual(['2027-03-22T12:00']);
        });
    });

    test('mostra il bordo di errore quando errore è vero', () => {
        const pagina = monta({ errore: true });
        expect(pagina.get('[data-azione="apri-data-ora"]').classes()).toContain('border-red-500');
    });
});

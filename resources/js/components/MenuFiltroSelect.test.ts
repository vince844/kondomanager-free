// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import MenuFiltroSelect from './MenuFiltroSelect.vue';

const stubs = {
    Popover: {
        props: ['open'],
        emits: ['update:open'],
        template: '<div :data-aperto="String(open)"><slot /></div>',
    },
    PopoverTrigger: {
        template: '<div @click="$parent.$emit(\'update:open\', !$parent.open)"><slot /></div>',
    },
    PopoverContent: {
        template: '<div data-menu-contenuto><slot /></div>',
    },
};

const opzioni = [
    { value: '1', label: 'Residenza Parco Nord' },
    { value: '2', label: 'Parco degli Ulivi' },
    { value: '3', label: 'Condominio Aurora' },
];

describe('MenuFiltroSelect', () => {
    test('mostra il campo di ricerca nel menu, filtra le voci ed emette il valore scelto', async () => {
        const w = mount(MenuFiltroSelect, {
            props: {
                modelValue: null,
                options: opzioni,
                placeholder: 'Tutti i condomini',
                searchable: true,
                clearable: true,
                testoVuoto: 'Nessun condominio trovato',
            },
            global: { stubs },
        });

        expect(w.get('[data-menu-filtro]').text()).toContain('Tutti i condomini');
        const campoRicerca = w.get('[data-menu-filtro-ricerca]');
        await campoRicerca.setValue('aurora');

        const visibili = w.findAll('[data-menu-filtro-opzione]');
        expect(visibili).toHaveLength(1);
        expect(visibili[0].text()).toContain('Condominio Aurora');

        await visibili[0].trigger('click');
        expect(w.emitted('update:modelValue')?.[0]).toEqual(['3']);
    });

    test('con valore selezionato mostra il pulsante di azzeramento e con searchable=false nasconde la ricerca', async () => {
        const w = mount(MenuFiltroSelect, {
            props: {
                modelValue: '2',
                options: opzioni,
                searchable: false,
                clearable: true,
            },
            global: { stubs },
        });

        expect(w.find('[data-menu-filtro-ricerca]').exists()).toBe(false);
        expect(w.get('[data-menu-filtro]').text()).toContain('Parco degli Ulivi');

        await w.get('[data-menu-filtro-azzera]').trigger('click');
        expect(w.emitted('update:modelValue')?.[0]).toEqual([null]);
    });

    test('fino a otto voci il menu compatto le mostra tutte; le liste più lunghe e i menu normali scorrono come prima', () => {
        const altezza = (quante: number, compatto: boolean) =>
            mount(MenuFiltroSelect, {
                props: { modelValue: null, compatto, options: Array.from({ length: quante }, (_, i) => ({ value: String(i), label: `Voce ${i}` })) },
                global: { stubs },
            })
                .get('[role="listbox"]')
                .classes()
                .find((c) => c.startsWith('max-h-'));

        expect(altezza(8, true)).toBe('max-h-[250px]');
        expect(altezza(9, true)).toBe('max-h-[210px]');
        expect(altezza(8, false)).toBe('max-h-[210px]');
    });

    test('aperto, la voce scelta si vede senza scorrere; il cursore va nella ricerca (decisione 1050 (5))', async () => {
        const viste: string[] = [];
        const prima = Element.prototype.scrollIntoView;
        Element.prototype.scrollIntoView = vi.fn(function (this: Element) { viste.push(this.textContent!.trim()); });
        try {
            const w = mount(MenuFiltroSelect, {
                props: { modelValue: '3', options: opzioni, searchable: true, clearable: false },
                global: { stubs },
                attachTo: document.body,
            });
            expect(viste).toEqual([]);
            await w.get('[data-menu-filtro]').trigger('click');
            await flushPromises();
            expect(viste).toEqual(['Condominio Aurora']);
            expect(document.activeElement).toBe(w.get('[data-menu-filtro-ricerca]').element);
            w.unmount();
        } finally {
            Element.prototype.scrollIntoView = prima;
        }
    });

    test('il nome viene da «ariaLabel» o dall\'etichetta del campo, mai dal segnaposto (Coda 1075)', () => {
        const senzaNome = mount(MenuFiltroSelect, {
            props: { modelValue: '2', options: opzioni, id: 'condominio', placeholder: 'Scegli un condominio' },
            global: { stubs },
        });
        // Senza «ariaLabel» il pulsante non ha un nome suo: lo prende dal <label for="condominio"> del modulo.
        expect(senzaNome.get('[data-menu-filtro]').attributes('aria-label')).toBeUndefined();
        expect(senzaNome.get('[data-menu-filtro]').attributes('id')).toBe('condominio');

        const conNome = mount(MenuFiltroSelect, {
            props: { modelValue: null, options: opzioni, placeholder: 'Tutti i condomini', ariaLabel: 'Filtra per condominio' },
            global: { stubs },
        });
        expect(conNome.get('[data-menu-filtro]').attributes('aria-label')).toBe('Filtra per condominio');
    });
});

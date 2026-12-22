// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Nuova segnalazione» e «Modifica» dello studio hanno «Dove» (1.13.0-beta.6, Coda 1179, decisioni 1600 e 1601), nel riquadro «Condominio e destinatari», sotto
 * «Condominio»: un menu delle otto parti (con «Appartamento»), facoltativo, che si svuota. Solo con «Altro» scelto compare «Dove, a parole», facoltativo, al massimo
 * 60 caratteri; con un'altra parte sparisce e il testo si svuota. In «Modifica» il menu parte dal valore salvato.
 */

import { describe, expect, test, vi } from 'vitest';
import { shallowMount } from '@vue/test-utils';
import MenuFiltroSelect from '@/components/MenuFiltroSelect.vue';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<div />' },
    Link: { template: '<a><slot /></a>' },
    usePage: () => ({ props: { auth: { user: { id: 1, roles: ['amministratore'], permissions: [] } } } }),
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasRole: () => true, hasPermission: () => true }),
}));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const SegnalazioniNew = (await import('./SegnalazioniNew.vue')).default;
const SegnalazioniEdit = (await import('./SegnalazioniEdit.vue')).default;

const OPZIONI = [
    { value: 'ingresso', label: 'Ingresso' }, { value: 'scale', label: 'Scale' }, { value: 'ascensore', label: 'Ascensore' }, { value: 'cortile', label: 'Cortile' },
    { value: 'tetto_facciata', label: 'Tetto e facciata' }, { value: 'box_cantine', label: 'Box e cantine' }, { value: 'casa_mia', label: 'Appartamento' },
    { value: 'altro', label: 'Altro' },
];
const global = { renderStubDefaultSlot: true, mocks: { route: (n: string) => `/${n}` } };

const nuova = () => shallowMount(SegnalazioniNew, { props: { condomini: [], anagrafiche: [], dove_opzioni: OPZIONI } as never, global });
const modifica = (campi: Record<string, unknown> = {}) => shallowMount(SegnalazioniEdit, {
    props: {
        condomini: [], anagrafiche: [], dove_opzioni: OPZIONI,
        segnalazione: {
            id: 9, subject: 'Macchia sul soffitto', description: 'Viene giù.', priority: 'media', stato: 'aperta', is_private: false, is_published: true, is_approved: true,
            is_featured: false, can_comment: true, condominio: { option: { value: 3, label: 'Condominio Aurora' }, full: { nome: 'Condominio Aurora' } }, anagrafiche: [],
            ...campi,
        },
    } as never,
    global,
});

const menu = (w: ReturnType<typeof nuova>) => w.findAllComponents(MenuFiltroSelect).find((m) => m.attributes('id') === 'dove')!;
const formDi = (w: ReturnType<typeof nuova>) => (w.vm as unknown as { $: { setupState: { form: Record<string, unknown> } } }).$.setupState.form;

describe.each([['Nuova segnalazione', nuova], ['Modifica', modifica]] as const)('%s — «Dove»', (_nome, monta) => {
    test('c\'è sotto «Condominio», con le otto parti, facoltativo e svuotabile', () => {
        const w = monta();
        const m = menu(w);
        expect(m.props('options')).toEqual(OPZIONI);
        expect(m.props('options').find((o: { value: string }) => o.value === 'casa_mia').label).toBe('Appartamento');
        expect(m.props('clearable')).toBe(true);
        expect(m.props('searchable')).toBe(false);
        expect(m.props('placeholder')).toBe('Nessuna parte del palazzo');
        const gruppo = m.element.parentElement!.textContent!;
        expect(gruppo).toContain('Dove');
        expect(gruppo).toContain('Facoltativo');
        expect(gruppo).toContain('La parte del palazzo dove si vede il problema. Nel portale la sceglie chi la manda.');
    });

    test('«Dove, a parole» compare solo con «Altro», e sparisce con un\'altra parte', async () => {
        const w = monta();
        expect(w.find('[data-dove-altro]').exists()).toBe(false);
        await menu(w).vm.$emit('update:modelValue', 'altro');
        expect(w.find('[data-dove-altro]').exists()).toBe(true);
        expect(w.get('[data-dove-altro]').text()).toContain('Dove, a parole');
        expect(w.get('[data-dove-altro]').text()).toContain('Facoltativo');
        expect(w.get('#dove_altro').attributes('maxlength')).toBe('60');
        expect(w.get('#dove_altro').attributes('placeholder')).toBe('Per esempio: locale caldaia');
        await w.get('#dove_altro').setValue('locale caldaia');
        expect(formDi(w).dove_altro).toBe('locale caldaia');
        await menu(w).vm.$emit('update:modelValue', 'ingresso');
        expect(w.find('[data-dove-altro]').exists()).toBe(false);
        expect(formDi(w).dove_altro).toBe('');
        await menu(w).vm.$emit('update:modelValue', null);
        expect(formDi(w).dove).toBeNull();
    });
});

describe('Modifica — parte dal valore salvato', () => {
    test('«Casa mia» di Lucia parte scelta, e il menu si cambia in «Tetto e facciata»', async () => {
        const w = modifica({ dove: 'casa_mia', dove_parola: 'Appartamento' });
        expect(menu(w).props('modelValue')).toBe('casa_mia');
        await menu(w).vm.$emit('update:modelValue', 'tetto_facciata');
        expect(formDi(w).dove).toBe('tetto_facciata');
    });

    test('con «Altro» e il testo salvato il campo c\'è già, con il testo di Paolo', () => {
        const w = modifica({ dove: 'altro', dove_altro: 'locale caldaia' });
        expect((w.get('#dove_altro').element as HTMLInputElement).value).toBe('locale caldaia');
    });

    test('senza «Dove» salvato il menu parte vuoto', () => {
        expect(menu(modifica({ dove: null })).props('modelValue')).toBeNull();
    });
});

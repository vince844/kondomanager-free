// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { router } from '@inertiajs/core';
import { Permission } from '@/enums/Permission';

const axiosSpy = vi.hoisted(() => ({
    get: vi.fn(async () => ({ data: [{ id: 101, nome: 'Mario Rossi' }] })),
}));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<div />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({
        props: {
            auth: {
                user: {
                    id: 1,
                    name: 'Vincenzo',
                    roles: ['amministratore'],
                    permissions: [
                        Permission.ACCESS_ADMIN_PANEL,
                        Permission.CREATE_COMUNICAZIONI,
                        Permission.CREATE_ATTACHMENTS_COMUNICAZIONI,
                    ],
                },
            },
        },
    }),
}));

vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({
        generatePath: (p: string) => `/admin/${p}`,
        generateRoute: (n: string) => `admin.${n}`,
        getRolePrefix: () => 'admin',
        hasRole: () => true,
        hasPermission: () => true,
    }),
}));

vi.mock('laravel-vue-i18n', () => ({
    trans: (k: string) => k,
    transChoice: (k: string) => k,
}));

vi.mock('axios', () => ({ default: axiosSpy }));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

import ComunicazioniNew from './ComunicazioniNew.vue';
import ComunicazioniView from './ComunicazioniView.vue';

const stubs = {
    AppLayout: { template: '<div><slot /></div>' },
    EditorTestoSemplice: {
        name: 'EditorTestoSemplice',
        props: ['modelValue', 'id', 'etichetta', 'placeholder', 'errore'],
        emits: ['update:modelValue', 'focus'],
        template: '<div data-editor-stub :data-id="id" :data-placeholder="placeholder" />',
    },
    AllegatiCampoModuli: {
        name: 'AllegatiCampoModuli',
        props: ['modelValue', 'aspetto', 'massimo', 'rimasti', 'limiteFile', 'formati', 'error'],
        template: '<div data-allegati-stub :data-aspetto="aspetto" />',
    },
    MenuFiltroSelect: {
        name: 'MenuFiltroSelect',
        props: { id: String, modelValue: [String, Object], options: Array, searchable: Boolean, clearable: Boolean, altezzaMedia: Boolean, errore: Boolean },
        emits: ['update:modelValue'],
        template: '<div data-select-stub :id="id" :data-val="modelValue" />',
    },
    MenuFiltroMultiSelect: {
        name: 'MenuFiltroMultiSelect',
        props: { id: String, modelValue: Array, options: Array, disabled: Boolean, errore: Boolean },
        emits: ['update:modelValue'],
        template: '<div data-multi-stub :id="id" :data-disabled="disabled ? \'si\' : \'no\'" />',
    },
    Switch: {
        name: 'Switch',
        props: { id: String, modelValue: Boolean, disabled: Boolean },
        emits: ['update:modelValue'],
        template: '<button type="button" role="switch" :id="id" :aria-checked="modelValue ? \'true\' : \'false\'" :disabled="disabled" @click="$emit(\'update:modelValue\', !modelValue)" />',
    },
    GuidaNuovaComunicazioneStudio: {
        name: 'GuidaNuovaComunicazioneStudio',
        props: { open: Boolean },
        template: '<div data-guida-nuova-comunicazione :data-open="open ? \'si\' : \'no\'" />',
    },
    PageHeaderGuide: { template: '<div />' },
    LettureComunicazione: { template: '<div />' },
    PresaVisione: { template: '<div />' },
    AllegatiRiquadro: { template: '<div />' },
    DiscussioniComunicazione: { template: '<div />' },
    ConfirmDialog: { template: '<div />' },
    Dialog: { template: '<div />' },
};

const globalMount = {
    stubs,
    mocks: {
        route: (nome: string) => `/${nome}`,
    },
};

beforeEach(() => {
    vi.spyOn(router, 'post').mockImplementation(() => undefined as never);
    vi.mocked(router.post).mockClear();
    axiosSpy.get.mockClear();
});

describe('ComunicazioniNew — layout studio a 2 colonne, editor Assemblee, pulsanti compatti e opzioni', () => {
    test('usa EditorTestoSemplice senza dicitura «Editor del verbale», allegati in forma zona e pulsanti compatti h-[30px] con icona × su Annulla', () => {
        const w = mount(ComunicazioniNew, {
            props: {
                condomini: [{ id: 1, nome: 'Condominio Via Roma' }],
                anagrafiche: [],
                allegati_massimo: 5,
                allegati_limite_file: '10 MB',
                allegati_formati: ['pdf', 'jpg'],
                commenti_moderati_di_serie: true,
                puo_scegliere_moderazione: true,
                programmazione: { puo_programmare: true, fuso: 'Europe/Rome', pianificatore_attivo: true, adesso: '2026-12-01T09:00' },
            } as never,
            global: globalMount,
        });

        expect(w.find('[data-editor-stub]').exists()).toBe(true);
        expect(w.get('[data-editor-stub]').attributes('data-placeholder')).toContain('comunicazione');
        expect(w.get('[data-editor-stub]').attributes('data-placeholder')).not.toContain('problema');
        expect(w.text()).toContain('Aggiunge il tasto «comunicazioni.readings.confirm_button» nel portale. Non ha valore legale.');
        expect(w.text()).not.toContain('Editor del verbale');
        expect(w.get('[data-allegati-stub]').attributes('data-aspetto')).toBe('zona');

        // Condomìni multi-select attivo, Residenti disabilitato finché non si sceglie almeno un condominio
        expect(w.get('#condomini_ids').attributes('data-disabled')).toBe('no');
        expect(w.get('#anagrafiche').attributes('data-disabled')).toBe('si');

        // Pulsanti compatti solo in basso con icona × dentro Annulla
        expect(w.find('[data-azione="salva-alto"]').exists()).toBe(false);
        expect(w.get('[data-azione="salva-basso"]').classes()).toContain('h-[30px]');
        expect(w.get('[data-testid="annulla"]').classes()).toContain('h-[30px]');
        expect(w.get('[data-testid="annulla"] svg').exists()).toBe(true);

        // 3 pulsanti di pubblicazione: Pubblicata / Bozza / Programmata
        expect(w.find('[data-pub="published"]').exists()).toBe(true);
        expect(w.find('[data-pub="draft"]').exists()).toBe(true);
        expect(w.find('[data-pub="scheduled"]').exists()).toBe(true);
    });

    test('apre il cassetto Guida al clic e carica i residenti quando si seleziona un condominio', async () => {
        const w = mount(ComunicazioniNew, {
            props: {
                condomini: [{ id: 7, nome: 'Palazzo San Marco' }],
                anagrafiche: [],
                allegati_massimo: 5,
                commenti_moderati_di_serie: true,
                programmazione: { puo_programmare: true, fuso: 'Europe/Rome', pianificatore_attivo: true, adesso: '2026-12-01T09:00' },
            } as never,
            global: globalMount,
        });

        expect(w.get('[data-guida-nuova-comunicazione]').attributes('data-open')).toBe('no');
        await w.get('[data-azione="guida"]').trigger('click');
        expect(w.get('[data-guida-nuova-comunicazione]').attributes('data-open')).toBe('si');

        const multiCondomini = w.findAllComponents({ name: 'MenuFiltroMultiSelect' }).find((c) => c.props('id') === 'condomini_ids')!;
        multiCondomini.vm.$emit('update:modelValue', [7]);
        await flushPromises();

        expect(axiosSpy.get).toHaveBeenCalledWith('/admin/fetch-anagrafiche', { params: { condomini_ids: [7] } });
        expect(w.get('#anagrafiche').attributes('data-disabled')).toBe('no');
    });
});

describe('ComunicazioniView — resa sicura del testo formattato', () => {
    test('rende l\'HTML sanificato con data-descrizione-formattata rimuovendo script e mantiene il testo semplice com\'è', () => {
        const w = mount(ComunicazioniView, {
            props: {
                comunicazione: {
                    id: 12,
                    subject: 'Manutenzione',
                    description: '<h2>Avviso</h2><p><strong>Giovedì</strong> ore 9</p><script>alert(1)</script>',
                    priority: 'urgente',
                    is_published: true,
                    is_approved: true,
                    is_featured: false,
                    is_private: false,
                    can_comment: false,
                    commenti_moderati: false,
                    created_at: '01/12/2026',
                    condomini: { full: [], options: [] },
                    anagrafiche: [],
                    created_by: { user: { name: 'Admin' } },
                },
            } as never,
            global: globalMount,
        });

        const htmlBox = w.get('[data-descrizione-formattata]');
        expect(htmlBox.html()).toContain('<h2>Avviso</h2>');
        expect(htmlBox.html()).toContain('<strong>Giovedì</strong>');
        expect(htmlBox.html()).not.toContain('<script');
    });
});

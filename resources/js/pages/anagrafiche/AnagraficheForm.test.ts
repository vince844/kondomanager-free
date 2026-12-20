// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { defineComponent, h, reactive } from 'vue';
import { Permission } from '@/enums/Permission';

const postSpy = vi.fn();
const putSpy = vi.fn();
let ultimoForm: Record<string, any> | null = null;

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: {
        props: ['href'],
        template: '<a :href="href"><slot /></a>',
    },
    router: {
        on: () => () => {},
    },
    usePage: () => ({
        url: '/admin/anagrafiche/create',
        props: {
            flash: {},
            auth: {
                user: {
                    id: 1,
                    roles: ['amministratore'],
                    permissions: [
                        Permission.ACCESS_ADMIN_PANEL,
                        Permission.VIEW_ANAGRAFICHE,
                        Permission.CREATE_ANAGRAFICHE,
                        Permission.EDIT_ANAGRAFICHE,
                        Permission.VIEW_CONDOMINI,
                        Permission.CREATE_CONDOMINI,
                    ],
                },
            },
        },
    }),
    useForm: (dati: Record<string, unknown>) => {
        const stato = reactive({
            ...dati,
            errors: {} as Record<string, string | undefined>,
            processing: false,
            post: postSpy,
            put: putSpy,
            reset: vi.fn(),
            clearErrors(campo?: string) {
                if (campo) {
                    delete stato.errors[campo];
                } else {
                    stato.errors = {};
                }
            },
        });
        ultimoForm = stato;
        return stato;
    },
}));

vi.mock('vue-select', () => ({
    default: {
        name: 'VSelect',
        props: ['modelValue', 'options', 'placeholder'],
        template: '<div class="v-select-finto">{{ placeholder }}</div>',
    },
}));

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => chiave,
    transChoice: (chiave: string) => chiave,
}));

const routeMock = (nome: string, params?: Record<string, unknown>) => {
    if (params?.id) {
        return `/${nome}/${params.id}`;
    }
    return `/${nome}`;
};
(globalThis as Record<string, unknown>).route = routeMock;
(globalThis as Record<string, unknown>).ResizeObserver = class {
    observe() {}
    unobserve() {}
    disconnect() {}
};

const AnagraficheNew = (await import('./AnagraficheNew.vue')).default;
const AnagraficheEdit = (await import('./AnagraficheEdit.vue')).default;

const StoriaStub = defineComponent({
    name: 'StoriaDellaScheda',
    props: ['tipo', 'id'],
    setup(props) {
        return () =>
            h('button', { type: 'button', 'data-testid': 'pulsante-storia', 'data-tipo': props.tipo, 'data-id': props.id }, 'Storia');
    },
});

const passa = { template: '<div><slot /></div>' };
const stubs = {
    AppLayout: passa,
    StoriaDellaScheda: StoriaStub,
    HoverCard: passa,
    HoverCardTrigger: passa,
    HoverCardContent: passa,
};

let wrapper: VueWrapper | null = null;

beforeEach(() => {
    postSpy.mockReset();
    putSpy.mockReset();
    ultimoForm = null;
});

afterEach(() => {
    wrapper?.unmount();
    wrapper = null;
    document.body.innerHTML = '';
});

describe('AnagraficheNew — nuova grafica modulo studio', () => {
    test('nessun blocco titolo visibile (h1 sr-only), modulo subito sotto i pulsanti, niente select/input[type=date] e Guida nera', async () => {
        wrapper = mount(AnagraficheNew as never, {
            attachTo: document.body,
            props: { condomini: [{ id: 1, nome: 'Condominio Aurora' }] } as never,
            global: { mocks: { route: routeMock }, stubs },
        });

        expect(wrapper.get('h1').classes()).toContain('sr-only');
        expect(wrapper.text()).not.toContain('anagrafiche.header.new_resident_description');
        expect(wrapper.find('select').exists()).toBe(false);
        expect(wrapper.find('input[type="date"]').exists()).toBe(false);

        const barraSuperiore = wrapper.get('[data-azione="torna-elenco"]').element.closest('form > div')!;
        expect(barraSuperiore.nextElementSibling!.classList.contains('grid')).toBe(true);

        // Campi principali e date via CampoGiorno
        for (const id of ['nome', 'luogo_nascita', 'data_nascita', 'indirizzo', 'telefono', 'cellulare', 'email', 'email_secondaria', 'pec', 'codice_fiscale', 'tipologia_documento', 'numero_documento', 'scadenza_documento', 'note']) {
            expect(wrapper.find(`#${id}`).exists(), `Campo mancante: #${id}`).toBe(true);
        }

        const guida = wrapper.get('[data-azione="guida"]');
        expect(guida.classes()).toContain('bg-neutral-950');
        await guida.trigger('click');
        await flushPromises();
        expect(document.body.querySelector('[data-guida="nuova-anagrafica-studio"]')).not.toBeNull();

        ultimoForm!.errors.codice_fiscale = 'Codice fiscale già registrato';
        await flushPromises();
        await wrapper.get('#codice_fiscale').setValue('RSSMRA80A01H501U');
        expect(ultimoForm!.errors.codice_fiscale).toBeUndefined();

        await wrapper.get('form').trigger('submit');
        expect(postSpy).toHaveBeenCalledWith('/admin.anagrafiche.store', expect.objectContaining({ preserveScroll: 'errors' }));
    });
});

describe('AnagraficheEdit — nuova grafica modulo studio', () => {
    test('nessun blocco titolo visibile, Storia tipo anagrafica, Guida nera e PUT con preserveScroll errors', async () => {
        wrapper = mount(AnagraficheEdit as never, {
            attachTo: document.body,
            props: {
                anagrafica: {
                    id: 7,
                    nome: 'Mario Rossi',
                    indirizzo: 'Via Roma 12',
                    codice_fiscale: 'RSSMRA80A01H501U',
                    condomini: [{ id: 1, nome: 'Condominio Aurora' }],
                },
                condomini: [{ id: 1, nome: 'Condominio Aurora' }],
            } as never,
            global: { mocks: { route: routeMock }, stubs },
        });

        expect(wrapper.get('h1').classes()).toContain('sr-only');
        expect(wrapper.text()).not.toContain('anagrafiche.header.edit_resident_description');

        const barraSuperiore = wrapper.get('[data-azione="torna-elenco"]').element.closest('form > div')!;
        expect(barraSuperiore.nextElementSibling!.classList.contains('grid')).toBe(true);

        const storia = wrapper.get('[data-testid="pulsante-storia"]');
        expect(storia.attributes('data-tipo')).toBe('anagrafica');
        expect(storia.attributes('data-id')).toBe('7');

        const guida = wrapper.get('[data-azione="guida"]');
        expect(guida.classes()).toContain('bg-neutral-950');
        await guida.trigger('click');
        await flushPromises();
        expect(document.body.querySelector('[data-guida="modifica-anagrafica-studio"]')).not.toBeNull();

        await wrapper.get('form').trigger('submit');
        expect(putSpy).toHaveBeenCalledWith('/admin.anagrafiche.update/7', expect.objectContaining({ preserveScroll: 'errors' }));
    });
});

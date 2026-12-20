// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { defineComponent, h, reactive } from 'vue';

const postSpy = vi.fn();
const putSpy = vi.fn();
let ultimoForm: Record<string, any> | null = null;

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: {
        props: ['href'],
        template: '<a :href="href"><slot /></a>',
    },
    usePage: () => ({ props: {} }),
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

vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({
        hasPermission: () => true,
        hasRole: () => false,
        generateRoute: (nome: string) => `admin.${nome}`,
    }),
}));

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => chiave,
    transChoice: (chiave: string) => chiave,
}));

const routeMock = (nome: string, params?: Record<string, unknown>) => {
    if (params && Object.keys(params).length > 0) {
        return `/${nome}?${new URLSearchParams(Object.entries(params).map(([k, v]) => [k, String(v)])).toString()}`;
    }
    return `/${nome}`;
};

(globalThis as Record<string, unknown>).route = routeMock;

(globalThis as Record<string, unknown>).ResizeObserver = class {
    observe() {}
    unobserve() {}
    disconnect() {}
};

const BuildingsNew = (await import('./BuildingsNew.vue')).default;
const BuildingsEdit = (await import('./BuildingsEdit.vue')).default;

const CercaComuneStub = defineComponent({
    name: 'CercaComune',
    emits: ['scelto'],
    setup(_, { emit }) {
        return () =>
            h(
                'button',
                {
                    type: 'button',
                    'data-testid': 'cerca-comune-stub',
                    onClick: () => emit('scelto', { nome: 'Milano', codice_catasto: 'F205' }),
                },
                'Cerca comune',
            );
    },
});

const StoriaStub = defineComponent({
    name: 'StoriaDellaScheda',
    props: ['tipo', 'id'],
    setup(props) {
        return () => h('button', { type: 'button', 'data-testid': 'pulsante-storia', 'data-tipo': props.tipo, 'data-id': props.id }, 'Storia');
    },
});

const TUTTI_I_16_CAMPI = [
    'nome',
    'codice_fiscale',
    'email',
    'note',
    'indirizzo',
    'comune',
    'provincia',
    'cap',
    'anno_costruzione',
    'anno_acquisizione',
    'numero_piani',
    'comune_catasto',
    'codice_catasto',
    'sezione_catasto',
    'foglio_catasto',
    'particella_catasto',
];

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

describe('BuildingsNew — creazione condominio con grafica nuova', () => {
    test('espone tutti i 16 campi, invia POST su condomini.store, usa CercaComune e spegne errore codice fiscale su input', async () => {
        wrapper = mount(BuildingsNew as never, {
            attachTo: document.body,
            global: {
                mocks: { route: routeMock },
                stubs: {
                    AppLayout: { template: '<div><slot /></div>' },
                    CercaComune: CercaComuneStub,
                },
            },
        });

        for (const campo of TUTTI_I_16_CAMPI) {
            expect(wrapper.find(`#${campo}`).exists(), `Campo mancante: ${campo}`).toBe(true);
            expect(wrapper.find(`label[for="${campo}"]`).exists(), `Label mancante: ${campo}`).toBe(true);
        }

        expect(wrapper.find('[data-riepilogo-condominio]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="pulsante-storia"]').exists()).toBe(false);

        const guida = wrapper.get('[data-azione="guida"]');
        expect(guida.classes()).toContain('bg-neutral-950');
        await guida.trigger('click');
        await flushPromises();
        expect(document.body.querySelector('[data-guida="nuovo-condominio-studio"]')).not.toBeNull();

        await wrapper.get('[data-testid="cerca-comune-stub"]').trigger('click');
        expect(ultimoForm!.comune_catasto).toBe('Milano');
        expect(ultimoForm!.codice_catasto).toBe('F205');

        ultimoForm!.errors.codice_fiscale = 'Esiste già un condominio registrato con questo codice fiscale';
        ultimoForm!.errors.provincia = 'La provincia deve essere composta da esattamente 2 caratteri.';
        ultimoForm!.errors.anno_acquisizione = "L'anno di acquisizione non può essere nel futuro.";
        await flushPromises();

        expect(wrapper.text()).toContain('Esiste già un condominio registrato con questo codice fiscale');
        expect(wrapper.get('[data-errore="provincia"]').classes()).toContain('sm:col-span-6');
        expect(wrapper.get('[data-errore="anno_acquisizione"]').classes()).toContain('sm:col-span-2');

        await wrapper.get('#codice_fiscale').setValue('97543210158');
        expect(ultimoForm!.errors.codice_fiscale).toBeUndefined();

        await wrapper.get('form').trigger('submit');
        expect(postSpy).toHaveBeenCalledWith('/condomini.store', expect.objectContaining({ preserveScroll: true }));
    });

    test('non mostra titolo né frase visibile: h1 sr-only e modulo subito sotto la fila dei pulsanti', () => {
        wrapper = mount(BuildingsNew as never, {
            attachTo: document.body,
            global: {
                mocks: { route: routeMock },
                stubs: {
                    AppLayout: { template: '<div><slot /></div>' },
                    CercaComune: CercaComuneStub,
                },
            },
        });

        expect(wrapper.get('h1').classes()).toContain('sr-only');
        expect(wrapper.text()).not.toContain('condomini.header.new_building_description');

        const barraSuperiore = wrapper.get('[data-azione="torna-elenco"]').element.closest('form > div')!;
        const elementoSuccessivo = barraSuperiore.nextElementSibling!;
        expect(elementoSuccessivo.classList.contains('grid')).toBe(true);
    });
});

describe('BuildingsEdit — modifica condominio con grafica nuova', () => {
    const buildingDiProva = {
        id: 7,
        codice_identificativo: 'CON-MIL000007',
        nome: 'Condominio Le Vele',
        codice_fiscale: '97543210158',
        email: 'levele@condominio.it',
        note: 'Codice portone 1234#',
        indirizzo: 'Via Roma 42',
        comune: 'Milano',
        provincia: 'MI',
        cap: '20121',
        anno_costruzione: 1982,
        anno_acquisizione: 2024,
        numero_piani: 5,
        comune_catasto: 'Milano',
        codice_catasto: 'F205',
        sezione_catasto: 'A',
        foglio_catasto: '214',
        particella_catasto: '88',
        esercizio_aperto: { id: 11, nome: 'Gestione ordinaria 2026', stato: 'aperto' },
        anagrafiche: [],
    };

    test('espone i 16 campi, Storia tipo condominio, riquadro Scheda condominio e invia PUT su condomini.update', async () => {
        wrapper = mount(BuildingsEdit as never, {
            attachTo: document.body,
            props: { building: buildingDiProva } as never,
            global: {
                mocks: { route: routeMock },
                stubs: {
                    AppLayout: { template: '<div><slot /></div>' },
                    CercaComune: CercaComuneStub,
                    StoriaDellaScheda: StoriaStub,
                },
            },
        });

        for (const campo of TUTTI_I_16_CAMPI) {
            expect(wrapper.find(`#${campo}`).exists(), `Campo mancante: ${campo}`).toBe(true);
            expect(wrapper.find(`label[for="${campo}"]`).exists(), `Label mancante: ${campo}`).toBe(true);
        }

        const storia = wrapper.get('[data-testid="pulsante-storia"]');
        expect(storia.attributes('data-tipo')).toBe('condominio');
        expect(storia.attributes('data-id')).toBe('7');

        const guida = wrapper.get('[data-azione="guida"]');
        expect(guida.classes()).toContain('bg-neutral-950');

        const riepilogo = wrapper.get('[data-riepilogo-condominio]');
        expect(riepilogo.text()).toContain('CON-MIL000007');
        expect(riepilogo.text()).toContain('Gestione ordinaria 2026');
        expect(riepilogo.get('[data-azione="apri-gestionale-scheda"]').attributes('href')).toBe('/admin.gestionale.index?condominio=7');
        expect(riepilogo.html()).not.toContain('text-right');

        ultimoForm!.errors.codice_fiscale = 'Esiste già un condominio registrato con questo codice fiscale';
        await flushPromises();
        await wrapper.get('#codice_fiscale').setValue('97543210159');
        expect(ultimoForm!.errors.codice_fiscale).toBeUndefined();

        await wrapper.get('[data-testid="cerca-comune-stub"]').trigger('click');
        expect(ultimoForm!.comune_catasto).toBe('Milano');
        expect(ultimoForm!.codice_catasto).toBe('F205');

        await wrapper.get('form').trigger('submit');
        expect(putSpy).toHaveBeenCalledWith('/condomini.update?id=7', expect.objectContaining({ preserveScroll: true }));
    });

    test('non mostra blocco titolo visibile né descrizione: h1 sr-only, modulo subito sotto i pulsanti, restano Scheda condominio e Storia', () => {
        wrapper = mount(BuildingsEdit as never, {
            attachTo: document.body,
            props: { building: buildingDiProva } as never,
            global: {
                mocks: { route: routeMock },
                stubs: {
                    AppLayout: { template: '<div><slot /></div>' },
                    CercaComune: CercaComuneStub,
                    StoriaDellaScheda: StoriaStub,
                },
            },
        });

        expect(wrapper.get('h1').classes()).toContain('sr-only');
        expect(wrapper.text()).not.toContain('condomini.header.edit_building_description');

        const barraSuperiore = wrapper.get('[data-azione="torna-elenco"]').element.closest('form > div')!;
        const elementoSuccessivo = barraSuperiore.nextElementSibling!;
        expect(elementoSuccessivo.classList.contains('grid')).toBe(true);

        expect(wrapper.find('[data-riepilogo-condominio]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="pulsante-storia"]').exists()).toBe(true);
    });
});

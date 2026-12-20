// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Nei dieci moduli della decisione 924 (nuovo e modifica di condominio, anagrafica, segnalazione,
 * comunicazione e documento della persona), quando «Salva» in basso torna con errori di validazione,
 * la pagina scorre al primo campo con errore e vi posiziona il cursore. Lo stesso nei moduli venuti dopo: fornitori (decisione 925),
 * archivio dei documenti (decisione 933), agenda dello studio (decisione 935).
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { defineComponent, h, nextTick, reactive } from 'vue';
import { Permission } from '@/enums/Permission';

let ultimaRichiesta: {
    opzioni?: { onError?: (errors: Record<string, string>) => void };
} | null = null;

/** I moduli creati dall'ultimo montaggio, per accendere e spegnere gli errori come fa Inertia. */
let formCreati: Array<{ errors: Record<string, string | undefined>; hasErrors: boolean }> = [];

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    Link: {
        props: ['href'],
        template: '<a :href="href"><slot /></a>',
    },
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
                        Permission.CREATE_SEGNALAZIONI,
                        Permission.CREATE_ATTACHMENTS_SEGNALAZIONI,
                        Permission.APPROVE_SEGNALAZIONI,
                        Permission.APPROVE_COMUNICAZIONI,
                        Permission.CREATE_CONDOMINI,
                        Permission.EDIT_CONDOMINI,
                    ],
                },
            },
        },
    }),
    useForm: (dati: Record<string, unknown>) => {
        const form = reactive({
            ...dati,
            errors: {} as Record<string, string | undefined>,
            // Come in Inertia: vero finché c'è almeno un errore.
            get hasErrors(): boolean {
                return Object.values(this.errors).some(Boolean);
            },
            processing: false,
            transform: () => form,
            post: vi.fn((_url: string, opzioni?: { onError?: (errors: Record<string, string>) => void }) => {
                ultimaRichiesta = { opzioni };
            }),
            put: vi.fn((_url: string, opzioni?: { onError?: (errors: Record<string, string>) => void }) => {
                ultimaRichiesta = { opzioni };
            }),
            reset: vi.fn(),
            setError: vi.fn(),
            // Come in Inertia: spegne davvero gli errori dei campi indicati (tutti se non ne indica nessuno). Un finto che
            // non spegne niente nascondeva il difetto del 03/12: il fuoco dato dallo scorrimento cancellava l'errore.
            clearErrors: vi.fn((...campi: string[]) => {
                for (const chiave of campi.length > 0 ? campi : Object.keys(form.errors)) {
                    form.errors[chiave] = undefined;
                }
            }),
        });
        formCreati.push(form as never);
        return form;
    },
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
    getActiveLanguage: () => 'it',
    transChoice: (k: string) => k,
}));

vi.mock('axios', () => ({
    default: {
        get: vi.fn(async () => ({ data: [] })),
    },
}));

const routeMock = (nome: string) => `/${nome}`;
(globalThis as Record<string, unknown>).route = routeMock;
(globalThis as Record<string, unknown>).ResizeObserver = class {
    observe() {}
    unobserve() {}
    disconnect() {}
};

const SegnalazioniNew = (await import('./segnalazioni/SegnalazioniNew.vue')).default;
const SegnalazioniEdit = (await import('./segnalazioni/SegnalazioniEdit.vue')).default;
const ComunicazioniNew = (await import('./comunicazioni/ComunicazioniNew.vue')).default;
const ComunicazioniEdit = (await import('./comunicazioni/ComunicazioniEdit.vue')).default;
const BuildingsNew = (await import('./buildings/BuildingsNew.vue')).default;
const BuildingsEdit = (await import('./buildings/BuildingsEdit.vue')).default;
const AnagraficheNew = (await import('./anagrafiche/AnagraficheNew.vue')).default;
const AnagraficheEdit = (await import('./anagrafiche/AnagraficheEdit.vue')).default;
const DocumentiNew = (await import('./anagrafiche/documenti/DocumentiNew.vue')).default;
const DocumentiEdit = (await import('./anagrafiche/documenti/DocumentiEdit.vue')).default;
const DocumentiStudioNew = (await import('./documenti/DocumentiNew.vue')).default;
const DocumentiStudioEdit = (await import('./documenti/DocumentiEdit.vue')).default;
const EventiNew = (await import('./eventi/EventiNew.vue')).default;
const EventiEdit = (await import('./eventi/EventiEdit.vue')).default;

const StoriaStub = defineComponent({
    name: 'StoriaDellaScheda',
    props: ['tipo', 'id'],
    setup() {
        return () => h('button', { type: 'button', 'data-testid': 'pulsante-storia' }, 'Storia');
    },
});

const stubs = {
    AppLayout: { template: '<div><slot /></div>' },
    StoriaDellaScheda: StoriaStub,
    EditorTestoSemplice: { template: '<div />' },
    AllegatiCampoModuli: { template: '<div />' },
    MenuFiltroSelect: { props: ['id'], template: '<button :id="id" type="button" />' },
    MenuFiltroMultiSelect: { props: ['id'], template: '<button :id="id" type="button" />' },
    SelettoreDataOra: { props: ['id'], template: '<button :id="id" type="button" />' },
    Switch: { template: '<button type="button" role="switch" />' },
    CercaComune: { template: '<div />' },
    GuidaNuovaSegnalazioneStudio: { template: '<div />' },
    GuidaNuovaComunicazioneStudio: { template: '<div />' },
    GuidaCondominiStudio: { template: '<div />' },
    GuidaAnagraficheStudio: { template: '<div />' },
    ComeSiConvoca: { template: '<div />' },
    CampoGiorno: { props: ['id'], template: '<button :id="id" type="button" />' },
    HoverCard: { template: '<div><slot /></div>' },
    HoverCardTrigger: { template: '<div><slot /></div>' },
    HoverCardContent: { template: '<div><slot /></div>' },
    Sheet: { template: '<div><slot /></div>' },
    SheetContent: { template: '<div><slot /></div>' },
    SheetHeader: { template: '<div><slot /></div>' },
    SheetTitle: { template: '<div><slot /></div>' },
    SheetDescription: { template: '<div><slot /></div>' },
    VersioniDiPrima: { template: '<div />' },
    GuidaDocumentiStudio: { template: '<div />' },
    GuidaAgendaStudio: { template: '<div />' },
    FinestraCategoriaDocumento: { template: '<div />' },
};

const casi: Array<{
    nome: string;
    componente: unknown;
    props: Record<string, unknown>;
    campoInCima: string;
    errori: Record<string, string>;
}> = [
    {
        nome: 'BuildingsNew.vue',
        componente: BuildingsNew,
        props: {},
        campoInCima: 'nome',
        errori: { note: 'Note troppo lunghe', nome: 'Il nome è obbligatorio' },
    },
    {
        nome: 'BuildingsEdit.vue',
        componente: BuildingsEdit,
        props: {
            building: {
                id: 7,
                codice_identificativo: 'CON-MIL000007',
                nome: 'Condominio Le Vele',
                codice_fiscale: '97543210158',
                email: null,
                note: null,
                indirizzo: 'Via Roma 42',
                comune: 'Milano',
                provincia: 'MI',
                cap: '20121',
                anno_costruzione: null,
                anno_acquisizione: null,
                numero_piani: null,
                comune_catasto: null,
                codice_catasto: null,
                sezione_catasto: null,
                foglio_catasto: null,
                particella_catasto: null,
                esercizio_aperto: null,
                anagrafiche: [],
            },
        },
        campoInCima: 'nome',
        errori: { note: 'Note troppo lunghe', nome: 'Il nome è obbligatorio' },
    },
    {
        nome: 'AnagraficheNew.vue',
        componente: AnagraficheNew,
        props: { condomini: [] },
        campoInCima: 'nome',
        errori: { note: 'Note troppo lunghe', nome: 'Il nome è obbligatorio' },
    },
    {
        nome: 'AnagraficheEdit.vue',
        componente: AnagraficheEdit,
        props: {
            anagrafica: { id: 7, nome: 'Mario Rossi', indirizzo: 'Via Roma 12', condomini: [] },
            condomini: [],
        },
        campoInCima: 'nome',
        errori: { note: 'Note troppo lunghe', nome: 'Il nome è obbligatorio' },
    },
    {
        nome: 'SegnalazioniNew.vue',
        componente: SegnalazioniNew,
        props: { condomini: [], anagrafiche: [] },
        campoInCima: 'subject',
        errori: { condominio_id: 'Scegli un condominio', subject: 'Oggetto obbligatorio' },
    },
    {
        nome: 'SegnalazioniEdit.vue',
        componente: SegnalazioniEdit,
        props: {
            condomini: [],
            anagrafiche: [],
            segnalazione: {
                id: 9,
                subject: 'Guasto luce scale',
                description: 'Lampada spenta al secondo piano',
                priority: 'normale',
                stato: 'aperta',
                is_private: false,
                is_published: true,
                is_approved: true,
                is_featured: false,
                can_comment: true,
                condominio: { option: { value: 1, label: 'Condominio Le Vele' }, full: { nome: 'Condominio Le Vele' } },
                anagrafiche: [],
            },
        },
        campoInCima: 'subject',
        errori: { condominio_id: 'Scegli un condominio', subject: 'Oggetto obbligatorio' },
    },
    {
        nome: 'ComunicazioniNew.vue',
        componente: ComunicazioniNew,
        props: {
            condomini: [],
            anagrafiche: [],
            programmazione: { puo_programmare: true, fuso: 'Europe/Rome', pianificatore_attivo: true, adesso: '2026-12-01T09:00' },
        },
        campoInCima: 'subject',
        errori: { condomini_ids: 'Scegli almeno un condominio', subject: 'Oggetto obbligatorio' },
    },
    {
        nome: 'ComunicazioniEdit.vue',
        componente: ComunicazioniEdit,
        props: {
            condomini: [],
            anagrafiche: [],
            comunicazione: {
                id: 11,
                subject: 'Pulizia garage',
                description: 'Intervento previsto lunedì',
                priority: 'normale',
                is_private: false,
                is_published: true,
                is_approved: true,
                is_featured: false,
                can_comment: true,
                condomini: { options: [{ value: 1, label: 'Condominio Le Vele' }], full: [] },
                anagrafiche: [],
            },
        },
        campoInCima: 'subject',
        errori: { condomini_ids: 'Scegli almeno un condominio', subject: 'Oggetto obbligatorio' },
    },
    {
        nome: 'DocumentiNew.vue',
        componente: DocumentiNew,
        props: {
            anagrafica: { id: 7, nome: 'Mario Rossi' },
            limiteFile: '20 MB',
        },
        campoInCima: 'name',
        errori: { is_published: 'Visibilità obbligatoria', name: 'Il nome è obbligatorio' },
    },
    {
        nome: 'DocumentiEdit.vue',
        componente: DocumentiEdit,
        props: {
            anagrafica: { id: 7, nome: 'Mario Rossi' },
            documento: {
                id: 42,
                name: 'Carta identità',
                description: null,
                is_published: true,
                is_approved: true,
                mime_type: 'application/pdf',
            },
            limiteFile: '20 MB',
            versioni: [],
        },
        campoInCima: 'name',
        errori: { is_published: 'Visibilità obbligatoria', name: 'Il nome è obbligatorio' },
    },
    {
        nome: 'documenti/DocumentiNew.vue (archivio dello studio)',
        componente: DocumentiStudioNew,
        props: { condomini: [], categories: [], anagrafiche: [], limiteFile: '20 MB' },
        campoInCima: 'name',
        errori: { categorie: 'Il campo categorie è richiesto', name: 'Il nome è obbligatorio' },
    },
    {
        nome: 'documenti/DocumentiEdit.vue (archivio dello studio)',
        componente: DocumentiStudioEdit,
        props: {
            condomini: [],
            categories: [],
            anagrafiche: [],
            limiteFile: '20 MB',
            versioni: [],
            documento: {
                id: 42,
                name: 'Verbale di ottobre',
                description: 'Assemblea ordinaria',
                is_published: true,
                is_approved: true,
                mime_type: 'PDF',
                condomini: { options: [], full: [] },
                anagrafiche: [],
                categorie: [],
            },
        },
        campoInCima: 'name',
        errori: { categorie: 'Il campo categorie è richiesto', name: 'Il nome è obbligatorio' },
    },
    {
        nome: 'eventi/EventiNew.vue (agenda dello studio)',
        componente: EventiNew,
        props: { condomini: [], categorie: [], anagrafiche: [] },
        campoInCima: 'title',
        errori: { category_id: 'Il campo categoria è richiesto', title: 'Il campo titolo è richiesto' },
    },
    {
        nome: 'eventi/EventiEdit.vue (agenda dello studio)',
        componente: EventiEdit,
        props: { condomini: [], categorie: [], anagrafiche: [], evento: {
                id: 21,
                title: 'Pulizia delle scale',
                description: null,
                note: null,
                visibility: 'public',
                category_id: 3,
                recurrence_id: null,
                start_time: '2026-12-09T09:00',
                end_time: '2026-12-09T10:00',
                condomini_ids: [],
                anagrafiche: [],
                recurrence: null,
            } },
        campoInCima: 'title',
        errori: { category_id: 'Il campo categoria è richiesto', title: 'Il campo titolo è richiesto' },
    },
];

describe('Scorrimento al primo campo con errore nei dieci moduli dello studio', () => {
    const scrollIntoViewMock = vi.fn();
    let originalScrollIntoView: unknown;

    beforeEach(() => {
        ultimaRichiesta = null;
        scrollIntoViewMock.mockClear();
        originalScrollIntoView = (Element.prototype as unknown as { scrollIntoView?: unknown }).scrollIntoView;
        (Element.prototype as unknown as { scrollIntoView: unknown }).scrollIntoView = scrollIntoViewMock;
    });

    afterEach(() => {
        if (originalScrollIntoView === undefined) {
            delete (Element.prototype as unknown as { scrollIntoView?: unknown }).scrollIntoView;
        } else {
            (Element.prototype as unknown as { scrollIntoView: unknown }).scrollIntoView = originalScrollIntoView;
        }
    });

    test.each(casi)('$nome: un errore sul campo in cima scorre a quel campo e vi porta il cursore', async ({ componente, props, campoInCima, errori }) => {
        const wrapper = mount(componente as never, {
            props,
            attachTo: document.body,
            global: {
                stubs,
                mocks: { route: routeMock },
            },
        });

        try {
            await wrapper.find('form').trigger('submit');

            expect(ultimaRichiesta?.opzioni?.onError).toBeTypeOf('function');
            await ultimaRichiesta!.opzioni!.onError!(errori);

            const campo = wrapper.find(`#${campoInCima}`).element as HTMLElement;
            expect(scrollIntoViewMock).toHaveBeenCalledTimes(1);
            expect(scrollIntoViewMock.mock.instances[0]).toBe(campo);
            expect(scrollIntoViewMock).toHaveBeenCalledWith({
                behavior: 'smooth',
                block: 'center',
                inline: 'nearest',
            });
            expect(document.activeElement).toBe(campo);
        } finally {
            wrapper.unmount();
        }
    });

    test.each(casi)('$nome: dopo lo scorrimento il messaggio d\'errore del campo in cima si legge ancora', async ({ componente, props, campoInCima, errori }) => {
        formCreati = [];
        const wrapper = mount(componente as never, {
            props,
            attachTo: document.body,
            global: {
                stubs,
                mocks: { route: routeMock },
            },
        });

        try {
            await wrapper.find('form').trigger('submit');
            // Inertia scrive gli errori nel modulo prima di chiamare onError.
            Object.assign(formCreati[0].errors, errori);
            await ultimaRichiesta!.opzioni!.onError!(errori);
            await nextTick();

            const campo = wrapper.find(`#${campoInCima}`).element as HTMLElement;
            expect(document.activeElement).toBe(campo);
            // Il fuoco sul campo non deve spegnere il suo errore: si spegne quando si scrive.
            expect(formCreati[0].errors[campoInCima]).toBe(errori[campoInCima]);
            expect(wrapper.text()).toContain(errori[campoInCima]);
        } finally {
            wrapper.unmount();
        }
    });
});

describe('La riga «Non salvato» nella barra in basso dei dieci moduli (decisione 924)', () => {
    test.each(casi)('$nome: con errori la riga c\'è nelle due barre, e se ne va quando gli errori si spengono', async ({ componente, props, errori }) => {
        formCreati = [];
        const wrapper = mount(componente as never, {
            props,
            attachTo: document.body,
            global: {
                stubs,
                mocks: { route: routeMock },
            },
        });

        try {
            expect(wrapper.findAll('[data-avviso-non-salvato]')).toHaveLength(0);

            const form = formCreati[0];
            Object.assign(form.errors, errori);
            await nextTick();

            const righe = wrapper.findAll('[data-avviso-non-salvato]');
            // Una nella barra del computer, accanto a «Salva», e una in quella del telefono, sopra i due pulsanti.
            expect(righe).toHaveLength(2);
            for (const riga of righe) {
                expect(riga.text()).toBe('Non salvato: correggi i campi segnati.');
                expect(riga.attributes('role')).toBe('alert');
            }
            expect(wrapper.find('div.sticky.bottom-0 [data-avviso-non-salvato]').exists()).toBe(true);
            expect(wrapper.find('div.fixed.bottom-0 [data-avviso-non-salvato]').exists()).toBe(true);

            for (const chiave of Object.keys(errori)) {
                form.errors[chiave] = undefined;
            }
            await nextTick();
            expect(wrapper.findAll('[data-avviso-non-salvato]')).toHaveLength(0);
        } finally {
            wrapper.unmount();
        }
    });

    test.each(casi)('$nome: la barra in basso ha lo stesso grigio della pagina (layout con sfondo «grigio»)', ({ componente, props }) => {
        const wrapper = mount(componente as never, {
            props,
            global: {
                stubs,
                mocks: { route: routeMock },
            },
        });

        try {
            const barra = wrapper.find('div.sticky.bottom-0');
            expect(barra.classes()).toContain('bg-slate-50');
            expect(barra.classes()).toContain('dark:bg-zinc-950');
            expect(barra.classes()).not.toContain('bg-zinc-50');
        } finally {
            wrapper.unmount();
        }
    });
});

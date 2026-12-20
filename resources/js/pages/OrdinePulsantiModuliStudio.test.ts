// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Regola dei pulsanti nei dieci moduli dello studio (creazione e modifica di segnalazioni, comunicazioni,
 * condomini, anagrafiche e documenti della persona), nei due dei fornitori (decisione 925), nei due dell'archivio dei documenti
 * (decisione 933) e nei due dell’agenda dello studio (decisione 935):
 * - in alto: niente «Salva» né «Annulla»; restano solo «‹ Torna», «Storia» (in modifica) e «Guida» per ultima;
 * - in basso (computer): barra sticky bottom-0 con sfondo pagina e bordo sopra, «Salva» poi «Annulla», h-[30px] text-xs, icona Check;
 * - al telefono: barra fissa in basso, «Salva» poi «Annulla», h-[34px] text-xs, icona Check, e padding inferiore sul modulo.
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { Check, Plus } from 'lucide-vue-next';
import { defineComponent, h, reactive } from 'vue';
import { Permission } from '@/enums/Permission';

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
    useForm: (dati: Record<string, unknown>) =>
        reactive({
            ...dati,
            errors: {} as Record<string, string | undefined>,
            hasErrors: false,
            processing: false,
            // `usePuliziaErrori` (moduli dei fornitori) legge i valori con `data()`.
            data: () => ({ ...dati }),
            post: vi.fn(),
            put: vi.fn(),
            reset: vi.fn(),
            clearErrors: vi.fn(),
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
const FornitoriNew = (await import('./fornitori/FornitoriNew.vue')).default;
const FornitoriEdit = (await import('./fornitori/FornitoriEdit.vue')).default;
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
    MenuFiltroSelect: { template: '<div />' },
    MenuFiltroMultiSelect: { template: '<div />' },
    SelettoreDataOra: { template: '<div />' },
    Switch: { template: '<button type="button" role="switch" />' },
    CercaComune: { template: '<div />' },
    GuidaNuovaSegnalazioneStudio: { template: '<div />' },
    GuidaNuovaComunicazioneStudio: { template: '<div />' },
    GuidaCondominiStudio: { template: '<div />' },
    GuidaAnagraficheStudio: { template: '<div />' },
    ComeSiConvoca: { template: '<div />' },
    CampoGiorno: { template: '<div />' },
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
    GuidaFornitoriStudio: { template: '<div />' },
    NuovaCategoriaFornitore: { template: '<div />' },
    CercaAteco: { template: '<div />' },
    MoneyInput: { template: '<input />' },
};

const globalMount = {
    stubs,
    mocks: { route: routeMock },
};

type RuoloPulsante = 'salva' | 'annulla' | 'storia' | 'guida';

function classifica(el: Element): RuoloPulsante {
    const azione = el.getAttribute('data-azione');
    if (azione === 'salva-alto' || azione === 'salva-basso' || azione === 'salva-mobile') {
        return 'salva';
    }
    if (azione === 'guida') {
        return 'guida';
    }
    if (el.getAttribute('data-testid') === 'pulsante-storia') {
        return 'storia';
    }
    if (
        el.tagName === 'A' ||
        azione === 'annulla-basso' ||
        el.getAttribute('data-testid') === 'annulla' ||
        el.textContent?.includes('.actions.cancel')
    ) {
        return 'annulla';
    }
    throw new Error(`Pulsante non riconosciuto: ${el.outerHTML}`);
}

function ruoliInOrdine(contenitore: Element): RuoloPulsante[] {
    return Array.from(contenitore.querySelectorAll('a, button')).map(classifica);
}

const casi: Array<{
    nome: string;
    componente: unknown;
    props: Record<string, unknown>;
    attesiAlto: RuoloPulsante[];
}> = [
    {
        nome: 'SegnalazioniNew.vue',
        componente: SegnalazioniNew,
        props: { condomini: [], anagrafiche: [] },
        attesiAlto: ['guida'],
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
        attesiAlto: ['storia', 'guida'],
    },
    {
        nome: 'ComunicazioniNew.vue',
        componente: ComunicazioniNew,
        props: {
            condomini: [],
            anagrafiche: [],
            programmazione: { puo_programmare: true, fuso: 'Europe/Rome', pianificatore_attivo: true, adesso: '2026-12-01T09:00' },
        },
        attesiAlto: ['guida'],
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
        attesiAlto: ['storia', 'guida'],
    },
    {
        nome: 'BuildingsNew.vue',
        componente: BuildingsNew,
        props: {},
        attesiAlto: ['guida'],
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
        attesiAlto: ['storia', 'guida'],
    },
    {
        nome: 'AnagraficheNew.vue',
        componente: AnagraficheNew,
        props: { condomini: [] },
        attesiAlto: ['guida'],
    },
    {
        nome: 'AnagraficheEdit.vue',
        componente: AnagraficheEdit,
        props: {
            anagrafica: { id: 7, nome: 'Mario Rossi', indirizzo: 'Via Roma 12', condomini: [] },
            condomini: [],
        },
        attesiAlto: ['storia', 'guida'],
    },
    {
        nome: 'DocumentiNew.vue',
        componente: DocumentiNew,
        props: {
            anagrafica: { id: 7, nome: 'Mario Rossi' },
            limiteFile: '20 MB',
        },
        attesiAlto: ['guida'],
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
        attesiAlto: ['storia', 'guida'],
    },
    {
        nome: 'FornitoriNew.vue',
        componente: FornitoriNew,
        props: { anagrafiche: [], ruoliRappresentante: [], categorie: [], tipiRitenuta: [], natureRecipiente: [] },
        attesiAlto: ['guida'],
    },
    {
        nome: 'FornitoriEdit.vue',
        componente: FornitoriEdit,
        props: {
            fornitore: { id: '9', ragione_sociale: 'Mario Rossi Impianti s.r.l', stato: 'attivo', certificazione_iso: false, soggetto_ritenuta: false },
            categorie: [],
            tipiRitenuta: [],
            natureRecipiente: [],
        },
        attesiAlto: ['storia', 'guida'],
    },
    {
        nome: 'documenti/DocumentiNew.vue (archivio dello studio)',
        componente: DocumentiStudioNew,
        props: { condomini: [], categories: [], anagrafiche: [], limiteFile: '20 MB' },
        attesiAlto: ['guida'],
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
        attesiAlto: ['storia', 'guida'],
    },
    {
        nome: 'eventi/EventiNew.vue (agenda dello studio)',
        componente: EventiNew,
        props: { condomini: [], categorie: [], anagrafiche: [] },
        attesiAlto: ['guida'],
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
        attesiAlto: ['guida'],
    },
];

describe('Ordine dei pulsanti nei moduli dello studio', () => {
    test.each(casi)(
        '$nome: in alto solo Storia/Guida; in basso barra sticky con Salva (Check, h-[30px]) poi Annulla; barra mobile h-[34px]',
        ({ componente, props, attesiAlto }) => {
            const w = mount(componente as never, {
                props: props as never,
                global: globalMount,
            });

            // Nessun Salva in alto
            expect(w.find('[data-azione="salva-alto"]').exists()).toBe(false);

            // In alto a destra solo [guida] o [storia, guida]
            const barraAlta = w.get('[data-azione="guida"]').element.parentElement!;
            expect(ruoliInOrdine(barraAlta)).toEqual(attesiAlto);
            expect(barraAlta.classList.contains('flex-row-reverse')).toBe(false);

            // Spazio inferiore su mobile per non coprire l'ultimo campo
            const formEl = w.get('form').element;
            expect(formEl.classList.contains('pb-24')).toBe(true);

            // Barra bassa desktop: figlia diretta del form, sticky bottom-0 con bordo sopra, sotto il cassetto guida (z < 50)
            const salvaBasso = w.get('[data-azione="salva-basso"]');
            const barraBassa = salvaBasso.element.parentElement!;
            expect(barraBassa.parentElement).toBe(formEl);
            expect(ruoliInOrdine(barraBassa)).toEqual(['salva', 'annulla']);
            expect(barraBassa.classList.contains('flex-col-reverse')).toBe(false);
            expect(barraBassa.classList.contains('flex-row-reverse')).toBe(false);
            expect(barraBassa.classList.contains('sticky')).toBe(true);
            expect(barraBassa.classList.contains('bottom-0')).toBe(true);
            expect(barraBassa.classList.contains('border-t')).toBe(true);
            expect(barraBassa.classList.contains('z-50')).toBe(false);

            // Pulsanti piccoli desktop (h-[30px] text-xs) e icona Check su Salva
            const azioniBasse = Array.from(barraBassa.querySelectorAll('a, button'));
            for (const el of azioniBasse) {
                expect(el.classList.contains('h-[30px]')).toBe(true);
                expect(el.classList.contains('text-xs')).toBe(true);
                expect(el.classList.contains('h-9')).toBe(false);
            }
            expect(salvaBasso.findComponent(Check).exists()).toBe(true);
            expect(salvaBasso.findComponent(Plus).exists()).toBe(false);

            // Barra fissa mobile: presente su tutti i moduli, h-[34px], icona Check
            const salvaMobile = w.get('[data-azione="salva-mobile"]');
            const barraMobile = salvaMobile.element.parentElement!;
            expect(ruoliInOrdine(barraMobile)).toEqual(['salva', 'annulla']);
            expect(barraMobile.classList.contains('flex-row-reverse')).toBe(false);
            expect(barraMobile.classList.contains('fixed')).toBe(true);
            expect(barraMobile.classList.contains('bottom-0')).toBe(true);
            expect(barraMobile.classList.contains('md:hidden')).toBe(true);
            const azioniMobile = Array.from(barraMobile.querySelectorAll('a, button'));
            for (const el of azioniMobile) {
                expect(el.classList.contains('h-[34px]')).toBe(true);
                expect(el.classList.contains('h-9')).toBe(false);
            }
            expect(salvaMobile.findComponent(Check).exists()).toBe(true);
            expect(salvaMobile.findComponent(Plus).exists()).toBe(false);

            w.unmount();
        },
    );
});

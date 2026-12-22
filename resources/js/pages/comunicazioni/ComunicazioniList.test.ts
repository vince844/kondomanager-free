// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { ref } from 'vue';
import { mount } from '@vue/test-utils';
import { Permission } from '@/enums/Permission';
import type { Comunicazione } from '@/types/comunicazioni';

const spy = vi.hoisted(() => ({
    get: vi.fn(),
    prefetch: vi.fn(),
    put: vi.fn(),
    delete: vi.fn(),
    post: vi.fn(),
    permessi: [] as string[],
}));

vi.mock('@inertiajs/vue3', () => ({
    Head: { name: 'Head', props: ['title'], template: '<div />' },
    Link: { name: 'Link', props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({
        url: '/admin/comunicazioni',
        props: {
            flash: {},
            auth: {
                user: {
                    id: 1,
                    name: 'Vincenzo Vecchio',
                    email: 'v@example.it',
                    roles: ['amministratore'],
                    permissions: spy.permessi,
                },
            },
        },
    }),
    router: {
        get: spy.get,
        prefetch: spy.prefetch,
        put: spy.put,
        delete: spy.delete,
        post: spy.post,
    },
}));

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => chiave,
}));

vi.mock('@/composables/useCondomini', () => ({
    useCondomini: () => ({
        condomini: ref([{ value: '1', label: 'Via Roma 12' }]),
        isLoading: ref(false),
        loadCondomini: vi.fn(),
    }),
}));

(globalThis as Record<string, unknown>).route = (nome: string, params?: Record<string, unknown>) =>
    params?.id ? `/${nome}/${params.id}` : `/${nome}`;

import ComunicazioniList from './ComunicazioniList.vue';

const passa = { template: '<div><slot /></div>' };
const stubs = {
    AppLayout: passa,
    Alert: true,
    MenuFiltroSelect: {
        name: 'MenuFiltroSelect',
        props: { modelValue: null, options: Array, placeholder: String, searchable: Boolean, clearable: Boolean },
        emits: ['update:modelValue', 'open'],
        template: '<div data-menu-filtro-stub :data-placeholder="placeholder" :data-searchable="String(searchable)" />',
    },
    CassettoDestinatariComunicazione: {
        name: 'CassettoDestinatariComunicazione',
        props: ['open', 'comunicazione'],
        emits: ['update:open'],
        template: '<div data-cassetto-destinatari-stub :data-aperto="String(open)" :data-id="comunicazione?.id ?? \'\'" />',
    },
    GuidaDellaBachecaStudio: {
        name: 'GuidaDellaBachecaStudio',
        props: ['open'],
        emits: ['update:open'],
        template: '<div data-guida-bacheca-stub :data-aperta="String(open)" />',
    },
    ConfirmDialog: {
        name: 'ConfirmDialog',
        props: ['modelValue', 'title', 'description', 'confirmText'],
        emits: ['update:modelValue', 'confirm'],
        template: '<div data-confirm-stub :data-aperto="String(modelValue)" />',
    },
    DropdownMenu: passa,
    DropdownMenuTrigger: passa,
    DropdownMenuContent: passa,
    DropdownMenuItem: { template: '<div @click="$emit(\'click\')"><slot /></div>' },
    DropdownMenuSeparator: true,
};

const comunicazioneDiProva = (extra: Partial<Comunicazione> = {}): Comunicazione =>
    ({
        id: 101,
        subject: 'Chiusura temporanea acqua potabile',
        description: 'Giovedì 4 dicembre interruzione dalle 08:30 alle 13:00.',
        created_at: '2 ore fa',
        data_riferimento: '2026-11-28',
        data_programmata: null,
        created_by: {
            user: { id: 1, name: 'Vincenzo Vecchio', email: 'v@example.it' },
            anagrafica: null,
        },
        condomini: {
            options: [
                { value: 1, label: 'Via Roma 12' },
                { value: 2, label: 'Parco degli Ulivi' },
                { value: 3, label: 'Residenza Bellavista' },
                { value: 4, label: 'Condominio Verdi 8' },
            ],
            full: [
                { id: 1, nome: 'Via Roma 12' },
                { id: 2, nome: 'Parco degli Ulivi' },
                { id: 3, nome: 'Residenza Bellavista' },
                { id: 4, nome: 'Condominio Verdi 8' },
            ],
        },
        priority: 'urgente',
        is_featured: true,
        is_private: false,
        is_published: true,
        is_approved: true,
        can_comment: true,
        chiedi_presa_visione: true,
        letture: { aperte: 19, prese_visione: 14 },
        contatori: { commenti: 5, allegati: 1, in_attesa: 2 },
        anagrafiche: [],
        ...extra,
    }) as unknown as Comunicazione;

beforeEach(() => {
    spy.get.mockReset();
    spy.prefetch.mockReset();
    spy.put.mockReset();
    spy.delete.mockReset();
    spy.post.mockReset();
    spy.permessi = [
        Permission.ACCESS_ADMIN_PANEL,
        Permission.VIEW_COMUNICAZIONI,
        Permission.CREATE_COMUNICAZIONI,
        Permission.EDIT_COMUNICAZIONI,
        Permission.APPROVE_COMUNICAZIONI,
        Permission.DELETE_COMUNICAZIONI,
    ];
});

describe('ComunicazioniList — Bacheca studio (Proposta B)', () => {
    test('mostra la barra A2 con Da approvare, i 4 KPI cliccabili, v-select, «Inviata da» e nessun testo Visualizzate', async () => {
        const w = mount(ComunicazioniList, {
            props: {
                comunicazioni: [comunicazioneDiProva()],
                stats: { urgente: 1, alta: 2, media: 2, bassa: 1 },
                conteggi_stato: { tutte: 6, pubblicate: 3, programmate: 1, bozze: 1, da_approvare: 1 },
                meta: { current_page: 1, last_page: 1, per_page: 15, total: 6 },
            },
            global: { stubs },
        });

        // Barra A2 con 5 schede inclusa Da approvare
        const stati = w.findAll('[data-nav-stati] button[data-stato]').map((b) => b.attributes('data-stato'));
        expect(stati).toEqual(['all', 'published', 'scheduled', 'draft', 'pending']);
        expect(w.get('[data-stato="pending"]').text()).toContain('Da approvare');

        // 4 KPI cliccabili e tendine filtro con ricerca interna sul condominio
        expect(w.findAll('[data-kpi-priorita] button[data-kpi]')).toHaveLength(4);
        const tendine = w.findAll('[data-menu-filtro-stub]');
        expect(tendine.length).toBeGreaterThanOrEqual(2);
        expect(tendine[0].attributes('aria-label')).toBe('Filtra per condominio');
        expect(tendine[0].attributes('data-searchable')).toBe('true');

        // Nessun testo "Visualizzate" e nessuna frase ridondante "6 di 6"
        expect(w.text()).not.toContain('Visualizzate');
        expect(w.text()).toContain('Inviata da Vincenzo Vecchio');

        // Icona da moderare senza box ambra
        const mod = w.get('[data-da-moderare]');
        expect(mod.text()).toContain('2 da moderare');
        expect(mod.classes()).not.toContain('border');

        // Clic su chip multi-condominio (+3) apre il cassetto destinatari
        await w.get('[data-apri-destinatari]').trigger('click');
        expect(w.get('[data-cassetto-destinatari-stub]').attributes('data-aperto')).toBe('true');
        expect(w.get('[data-cassetto-destinatari-stub]').attributes('data-id')).toBe('101');

        // Clic su Guida apre il cassetto guida
        await w.get('[data-azione="guida"]').trigger('click');
        expect(w.get('[data-guida-bacheca-stub]').attributes('data-aperta')).toBe('true');
    });

    test('il cassetto mobile Dettagli è chiuso di default e si apre col tap; i filtri interrogano il server con solo_private', async () => {
        const w = mount(ComunicazioniList, {
            props: {
                comunicazioni: [comunicazioneDiProva()],
                stats: { urgente: 1, alta: 0, media: 0, bassa: 0 },
                conteggi_stato: { tutte: 1, pubblicate: 1, programmate: 0, bozze: 0, da_approvare: 0 },
                meta: { current_page: 1, last_page: 1, per_page: 15, total: 1 },
            },
            global: { stubs },
        });

        expect(w.find('[data-cassetto-mobile-contenuto]').exists()).toBe(false);
        await w.get('[data-cassetto-mobile-toggle]').trigger('click');
        expect(w.find('[data-cassetto-mobile-contenuto]').exists()).toBe(true);
        expect(w.get('[data-cassetto-mobile-contenuto]').text()).toContain('Inviata da');

        await w.get('[data-stato="pending"]').trigger('click');
        expect(spy.get).toHaveBeenCalledWith(
            '/admin.comunicazioni.index',
            expect.objectContaining({ visibility: ['pending'] }),
            expect.objectContaining({
                only: ['comunicazioni', 'meta', 'filters', 'sort', 'direction'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
                showProgress: false,
            }),
        );

        await w.get('[data-azione="solo-private"]').trigger('click');
        expect(spy.get).toHaveBeenLastCalledWith(
            '/admin.comunicazioni.index',
            expect.objectContaining({ visibility: ['pending'], solo_private: 1 }),
            expect.objectContaining({
                only: ['comunicazioni', 'meta', 'filters', 'sort', 'direction'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
                showProgress: false,
            }),
        );
    });

    test('stato vuoto senza pulsanti duplicati, skeleton al cambio da tab vuota a Tutte e prefetch Inertia al passaggio', async () => {
        const w = mount(ComunicazioniList, {
            props: {
                comunicazioni: [],
                stats: { urgente: 1, alta: 0, media: 0, bassa: 0 },
                conteggi_stato: { tutte: 4, pubblicate: 4, programmate: 0, bozze: 0, da_approvare: 0 },
                meta: { current_page: 1, last_page: 1, per_page: 15, total: 0 },
                filters: { visibility: ['draft'] },
            },
            global: { stubs },
        });

        // Stato vuoto senza pulsanti
        const vuoto = w.get('[data-stato-vuoto]');
        expect(vuoto.find('button').exists()).toBe(false);
        expect(vuoto.find('a').exists()).toBe(false);

        // Hover su Tutte precarica con router.prefetch
        await w.get('[data-stato="all"]').trigger('mouseenter');
        expect(spy.prefetch).toHaveBeenCalledWith(
            '/admin.comunicazioni.index',
            expect.objectContaining({
                method: 'get',
                only: ['comunicazioni', 'meta', 'filters', 'sort', 'direction'],
            }),
            { cacheFor: '30s', cacheTags: 'comunicazioni-elenco' },
        );

        // Clic su Tutte da tab vuota mostra subito lo skeleton e NON lampeggia «Nessuna comunicazione in bacheca»
        await w.get('[data-stato="all"]').trigger('click');
        expect(w.find('[data-caricamento-elenco]').exists()).toBe(true);
        expect(w.find('[data-stato-vuoto]').exists()).toBe(false);
    });

    test('barra di paginazione originale invia per_page al cambio righe e lo conserva nel cambio pagina con prefetch', async () => {
        const w = mount(ComunicazioniList, {
            props: {
                comunicazioni: [comunicazioneDiProva()],
                stats: { urgente: 1, alta: 0, media: 0, bassa: 0 },
                conteggi_stato: { tutte: 25, pubblicate: 25, programmate: 0, bozze: 0, da_approvare: 0 },
                meta: { current_page: 1, last_page: 3, per_page: 10, total: 25 },
            },
            global: { stubs },
        });

        await w.get('[data-paginazione="successiva"]').trigger('mouseenter');
        expect(spy.prefetch).toHaveBeenCalledWith(
            '/admin.comunicazioni.index',
            expect.objectContaining({
                method: 'get',
                data: expect.objectContaining({ page: 2, per_page: 10 }),
            }),
            { cacheFor: '30s', cacheTags: 'comunicazioni-elenco' },
        );

        await w.get('[data-paginazione="successiva"]').trigger('click');
        expect(spy.get).toHaveBeenCalledWith(
            '/admin.comunicazioni.index',
            expect.objectContaining({ page: 2, per_page: 10 }),
            expect.objectContaining({ only: ['comunicazioni', 'meta', 'filters', 'sort', 'direction'], showProgress: false }),
        );

        const barra = w.findComponent({ name: 'BarraPaginazioneElenco' });
        barra.vm.$emit('cambia-righe', 50);
        await w.vm.$nextTick();

        expect(spy.get).toHaveBeenLastCalledWith(
            '/admin.comunicazioni.index',
            expect.objectContaining({ page: 1, per_page: 50 }),
            expect.objectContaining({
                only: ['comunicazioni', 'meta', 'filters', 'sort', 'direction'],
                invalidateCacheTags: ['comunicazioni-elenco'],
            }),
        );
    });

    test('mostra il badge ambra In evidenza con stella piena su computer e telefono solo quando is_featured è vero', () => {
        const w = mount(ComunicazioniList, {
            props: {
                comunicazioni: [comunicazioneDiProva({ is_featured: true })],
                stats: { urgente: 1, alta: 0, media: 0, bassa: 0 },
                conteggi_stato: { tutte: 1, pubblicate: 1, programmate: 0, bozze: 0, da_approvare: 0 },
                meta: { current_page: 1, last_page: 1, per_page: 15, total: 1 },
            },
            global: { stubs },
        });

        const badge = w.findAll('[data-in-evidenza]');
        expect(badge).toHaveLength(2);
        for (const el of badge) {
            expect(el.text()).toContain('comunicazioni.label.in_evidenza');
            expect(el.classes()).toContain('bg-amber-50/80');
            expect(el.classes()).toContain('text-amber-800');
            expect(el.classes()).not.toContain('bg-muted/60');
            expect(el.find('svg').classes()).toContain('fill-current');
        }

        const wSenza = mount(ComunicazioniList, {
            props: {
                comunicazioni: [comunicazioneDiProva({ is_featured: false })],
                stats: { urgente: 1, alta: 0, media: 0, bassa: 0 },
                conteggi_stato: { tutte: 1, pubblicate: 1, programmate: 0, bozze: 0, da_approvare: 0 },
                meta: { current_page: 1, last_page: 1, per_page: 15, total: 1 },
            },
            global: { stubs },
        });
        expect(wSenza.findAll('[data-in-evidenza]')).toHaveLength(0);
    });

    test('le azioni in blocco (decisione 946): la casella sceglie, la barra prende il posto dei filtri, «Approva» chiede conferma per quelle da approvare', async () => {
        const w = mount(ComunicazioniList, {
            props: {
                comunicazioni: [
                    comunicazioneDiProva({ id: 101, is_featured: false }),
                    comunicazioneDiProva({ id: 102, subject: 'Assemblea di maggio', is_approved: false, is_published: false, is_featured: false }),
                ],
                stats: { urgente: 2, alta: 0, media: 0, bassa: 0 },
                conteggi_stato: { tutte: 2, pubblicate: 1, programmate: 0, bozze: 0, da_approvare: 1 },
                meta: { current_page: 1, last_page: 1, per_page: 15, total: 2 },
            },
            global: { stubs },
        });

        expect(w.find('[data-barra-blocco]').exists()).toBe(false);
        expect(w.find('[data-campo="cerca-comunicazioni"]').exists()).toBe(true);

        // «Seleziona tutti» accanto alla ricerca: la riga dei filtri diventa la barra.
        await w.get('[data-scegli-tutti]').trigger('click');
        expect(w.get('[data-quanti-scelti]').text()).toBe('2 selezionati');
        expect(w.find('[data-campo="cerca-comunicazioni"]').exists()).toBe(false);
        expect(w.findAll('[data-azione-blocco]').map((b) => b.attributes('data-azione-blocco'))).toEqual(['approva', 'evidenza', 'elimina']);

        // La conferma dice quante escono e che le altre restano come sono.
        await w.get('[data-azione-blocco="approva"]').trigger('click');
        const conferma = w.findAllComponents({ name: 'ConfirmDialog' }).find((c) => c.props('modelValue') === true);
        expect(conferma?.props('title')).toBe('Approvi e pubblichi 1 comunicazione?');
        expect(conferma?.props('description')).toContain("partono le email dell'avviso");
        expect(conferma?.props('description')).toContain("L'altra scelta resta com'è");

        conferma?.vm.$emit('confirm');
        expect(spy.post).toHaveBeenCalledTimes(1);
        const [url, dati, opzioni] = spy.post.mock.calls[0];
        expect(url).toBe('/admin.comunicazioni.approva-in-blocco');
        expect(dati).toEqual({ ids: [101, 102] });
        expect(opzioni.only).toEqual(expect.arrayContaining(['comunicazioni', 'stats', 'conteggi_stato', 'flash']));
        expect(opzioni.invalidateCacheTags).toEqual(['comunicazioni-elenco']);

        // «Togli la selezione» riporta i filtri.
        opzioni.onFinish();
        await w.vm.$nextTick();
        await w.get('[data-annulla-scelta]').trigger('click');
        expect(w.find('[data-campo="cerca-comunicazioni"]').exists()).toBe(true);
    });

    test('la casella di una card sceglie solo quella; «Metti in evidenza» cambia subito la card', async () => {
        const w = mount(ComunicazioniList, {
            props: {
                comunicazioni: [comunicazioneDiProva({ id: 101, is_featured: false }), comunicazioneDiProva({ id: 102, is_featured: false })],
                stats: { urgente: 2, alta: 0, media: 0, bassa: 0 },
                conteggi_stato: { tutte: 2, pubblicate: 2, programmate: 0, bozze: 0, da_approvare: 0 },
                meta: { current_page: 1, last_page: 1, per_page: 15, total: 2 },
            },
            global: { stubs },
        });

        await w.get('[data-comunicazione-card="102"] [data-scegli]').trigger('click');
        expect(w.get('[data-quanti-scelti]').text()).toBe('1 selezionato');
        expect(w.get('[data-comunicazione-card="102"]').classes()).toContain('border-foreground/40');
        expect(w.find('[data-azione-blocco="approva"]').exists()).toBe(false);

        await w.get('[data-azione-blocco="evidenza"]').trigger('click');
        const [url, dati, opzioni] = spy.post.mock.calls[0];
        expect(url).toBe('/admin.comunicazioni.evidenza-in-blocco');
        expect(dati).toEqual({ ids: [102], in_evidenza: true });
        const pagina = { comunicazioni: [{ id: 101, is_featured: false }, { id: 102, is_featured: false }] };
        expect(opzioni.optimistic(pagina).comunicazioni).toEqual([{ id: 101, is_featured: false }, { id: 102, is_featured: true }]);
    });
});


describe('ComunicazioniList — «Approva» in blocco col portale dei condòmini spento (D2 della tappa 16)', () => {
    const SPENTO = {
        acceso: false,
        riga: "Il portale dei condòmini è spento: la comunicazione resta nell'archivio come bozza, nessun condòmino la vede e non parte nessuna email.",
        url_interruttore: '/impostazioni/generali',
    };
    const ACCESO = { acceso: true, riga: null, url_interruttore: '/impostazioni/generali' };
    const daApprovare = (id: number) => comunicazioneDiProva({ id, is_approved: false, is_published: false, is_featured: false });

    async function chiedi(comunicazioni: Comunicazione[], portale: unknown) {
        const w = mount(ComunicazioniList, {
            props: {
                comunicazioni,
                stats: { urgente: comunicazioni.length, alta: 0, media: 0, bassa: 0 },
                conteggi_stato: { tutte: comunicazioni.length, pubblicate: 0, programmate: 0, bozze: 0, da_approvare: comunicazioni.length },
                meta: { current_page: 1, last_page: 1, per_page: 15, total: comunicazioni.length },
                portale,
            } as never,
            global: { stubs },
        });
        await w.get('[data-scegli-tutti]').trigger('click');
        await w.get('[data-azione-blocco="approva"]').trigger('click');

        return w.findAllComponents({ name: 'ConfirmDialog' }).find((c) => c.props('modelValue') === true)!;
    }

    test('tre da approvare: la finestra dice prima che restano bozze e che non parte nessuna email; titolo e pulsante non promettono la pubblicazione', async () => {
        const conferma = await chiedi([daApprovare(201), daApprovare(202), daApprovare(203)], SPENTO);

        expect(conferma.props('title')).toBe('Approvi 3 comunicazioni?');
        expect(conferma.props('description')).toBe(
            "Il portale dei condòmini è spento: restano nell'archivio come bozze, nessun condòmino le vede e non parte nessuna email.",
        );
        expect(conferma.props('confirmText')).toBe('Approva 3');
    });

    test('una da approvare e una no: la frase al singolare, e l\'altra resta com\'è', async () => {
        const conferma = await chiedi([daApprovare(201), comunicazioneDiProva({ id: 101 })], SPENTO);

        expect(conferma.props('title')).toBe('Approvi 1 comunicazione?');
        expect(conferma.props('description')).toBe(
            "Il portale dei condòmini è spento: resta nell'archivio come bozza, nessun condòmino la vede e non parte nessuna email. L'altra scelta resta com'è: non sono da approvare.",
        );
        expect(conferma.props('confirmText')).toBe('Approva 1');
    });

    test('col portale acceso la finestra di oggi, uguale', async () => {
        const conferma = await chiedi([daApprovare(201), daApprovare(202), daApprovare(203)], ACCESO);

        expect(conferma.props('title')).toBe('Approvi e pubblichi 3 comunicazioni?');
        expect(conferma.props('description')).toBe("Escono subito in bacheca e partono le email dell'avviso ai destinatari che lo ricevono, come dalla card.");
        expect(conferma.props('confirmText')).toBe('Approva 3');
    });
});

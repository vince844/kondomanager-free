// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { ref } from 'vue';
import { mount } from '@vue/test-utils';
import { Permission } from '@/enums/Permission';
import type { Segnalazione } from '@/types/segnalazioni';

const spy = vi.hoisted(() => ({
    get: vi.fn(),
    prefetch: vi.fn(),
    put: vi.fn(),
    post: vi.fn(),
    delete: vi.fn(),
    permessi: [] as string[],
}));

vi.mock('@inertiajs/vue3', () => ({
    Head: { name: 'Head', props: ['title'], template: '<div />' },
    Link: { name: 'Link', props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({
        url: '/admin/segnalazioni',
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
        post: spy.post,
        delete: spy.delete,
    },
}));

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => chiave,
}));

vi.mock('@/composables/useCondomini', () => ({
    useCondomini: () => ({
        condomini: ref([{ value: '1', label: 'Residenza Parco Nord' }]),
        isLoading: ref(false),
        loadCondomini: vi.fn(),
    }),
}));

(globalThis as Record<string, unknown>).route = (nome: string, params?: Record<string, unknown>) =>
    params?.id ? `/${nome}/${params.id}` : `/${nome}`;

import SegnalazioniList from './SegnalazioniList.vue';

const passa = { template: '<div><slot /></div>' };
const stubs = {
    AppLayout: passa,
    Alert: true,
    TooltipProvider: passa,
    Tooltip: passa,
    TooltipTrigger: passa,
    TooltipContent: { template: '<span data-tooltip-content><slot /></span>' },
    MenuFiltroSelect: {
        name: 'MenuFiltroSelect',
        props: { modelValue: null, options: Array, placeholder: String, searchable: Boolean, clearable: Boolean },
        emits: ['update:modelValue', 'open'],
        template: '<div data-menu-filtro-stub :data-placeholder="placeholder" :data-searchable="String(searchable)" />',
    },
    CassettoPersoneSegnalazione: {
        name: 'CassettoPersoneSegnalazione',
        props: ['open', 'segnalazione'],
        emits: ['update:open'],
        template: '<div data-cassetto-persone-stub :data-aperto="String(open)" :data-id="segnalazione?.id ?? \'\'" />',
    },
    GuidaElencoSegnalazioniStudio: {
        name: 'GuidaElencoSegnalazioniStudio',
        props: ['open'],
        emits: ['update:open'],
        template: '<div data-guida-segnalazioni-stub :data-aperta="String(open)" />',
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

const segnalazioneDiProva = (extra: Partial<Segnalazione> = {}): Segnalazione =>
    ({
        id: 148,
        subject: 'Infiltrazione dal soffitto nei box interrati',
        description: 'Macchia umida vicino al quadro luci del corsello box.',
        created_at: '2 ore fa',
        creata_il: '28/11/2026 09:30',
        data_riferimento: '2026-11-28',
        created_by: {
            user: { id: 10, name: 'cneri', email: 'c@example.it' },
            anagrafica: { id: 4, nome: 'Chiara Neri' },
        },
        assegnata_a: { id: 2, name: 'Andrea Bianchi', attivo: false },
        condominio: {
            option: { value: 1, label: 'Residenza Parco Nord' },
            full: { id: 1, nome: 'Residenza Parco Nord' },
        },
        priority: 'urgente',
        stato: 'aperta',
        is_resolved: false,
        is_locked: true,
        is_featured: false,
        is_private: true,
        is_published: true,
        is_approved: true,
        can_comment: true,
        anagrafiche: [
            { id: 4, nome: 'Chiara Neri' },
            { id: 5, nome: 'Roberto Ferri' },
        ],
        contatori: { commenti: 3, allegati: 2, in_attesa: 2 },
        ...extra,
    }) as unknown as Segnalazione;

beforeEach(() => {
    spy.get.mockReset();
    spy.prefetch.mockReset();
    spy.put.mockReset();
    spy.post.mockReset();
    spy.delete.mockReset();
    spy.permessi = [
        Permission.ACCESS_ADMIN_PANEL,
        Permission.VIEW_SEGNALAZIONI,
        Permission.CREATE_SEGNALAZIONI,
        Permission.EDIT_SEGNALAZIONI,
        Permission.APPROVE_SEGNALAZIONI,
        Permission.DELETE_SEGNALAZIONI,
    ];
});

describe('SegnalazioniList — Elenco segnalazioni dello studio', () => {
    test('mostra la barra A2 completa, i 4 KPI, le tendine v-select, tooltip, cassetto persone e guida', async () => {
        const w = mount(SegnalazioniList, {
            props: {
                segnalazioni: [segnalazioneDiProva()],
                stats: { urgente: 2, alta: 2, media: 2, bassa: 2 },
                conteggi_stato: { tutte: 8, aperte: 3, in_lavorazione: 3, chiuse: 2, da_approvare: 2, bozze: 1 },
                meta: { current_page: 1, last_page: 1, per_page: 15, total: 8 },
                assegnatari: [{ id: 2, name: 'Giulia Conti' }],
            },
            global: { stubs },
        });

        const stati = w.findAll('[data-nav-stati] button[data-stato]').map((b) => b.attributes('data-stato'));
        expect(stati).toEqual(['all', 'aperta', 'in lavorazione', 'chiusa', 'pending', 'draft']);
        expect(w.get('[data-stato="pending"]').text()).toContain('Da approvare');

        expect(w.findAll('[data-kpi-priorita] button[data-kpi]')).toHaveLength(4);
        const tendine = w.findAll('[data-menu-filtro-stub]');
        expect(tendine.length).toBeGreaterThanOrEqual(3);
        expect(tendine[0].attributes('data-searchable')).toBe('true');
        expect(tendine[1].attributes('data-searchable')).toBe('true');
        // Il nome letto dal lettore di schermo resta lo scopo del menu, anche quando mostra il condominio scelto.
        expect(tendine[0].attributes('aria-label')).toBe('Filtra per condominio');
        expect(tendine[1].attributes('aria-label')).toBe('Filtra per chi la segue');

        expect(w.text()).toContain('Residenza Parco Nord');
        expect(w.text()).toContain('Inviata da Chiara Neri');
        expect(w.text()).toContain('Seguita da Andrea Bianchi');
        expect(w.find('[data-assegnatario-non-attivo]').exists()).toBe(true);
        expect(w.text()).toContain('Collaboratore non più attivo sulle segnalazioni');
        expect(w.get('[data-da-moderare]').text()).toContain('2 da moderare');

        // Cassetto persone coinvolte
        await w.get('[data-apri-persone]').trigger('click');
        expect(w.get('[data-cassetto-persone-stub]').attributes('data-aperto')).toBe('true');
        expect(w.get('[data-cassetto-persone-stub]').attributes('data-id')).toBe('148');

        // Guida
        await w.get('[data-azione="guida"]').trigger('click');
        expect(w.get('[data-guida-segnalazioni-stub]').attributes('data-aperta')).toBe('true');
    });

    test('tab, KPI e Solo private fanno visite parziali Inertia silenziose senza ricaricare stats/conteggi', async () => {
        const w = mount(SegnalazioniList, {
            props: {
                segnalazioni: [segnalazioneDiProva()],
                stats: { urgente: 1, alta: 0, media: 0, bassa: 0 },
                conteggi_stato: { tutte: 1, aperte: 1, in_lavorazione: 0, chiuse: 0, da_approvare: 0, bozze: 0 },
                meta: { current_page: 1, last_page: 1, per_page: 15, total: 1 },
            },
            global: { stubs },
        });

        await w.get('[data-stato="aperta"]').trigger('click');
        expect(spy.get).toHaveBeenLastCalledWith(
            '/admin.segnalazioni.index',
            expect.objectContaining({ stato: ['aperta'] }),
            expect.objectContaining({
                only: ['segnalazioni', 'meta', 'filters', 'sort', 'direction'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
                showProgress: false,
            }),
        );

        await w.get('[data-kpi="urgente"]').trigger('click');
        expect(spy.get).toHaveBeenLastCalledWith(
            '/admin.segnalazioni.index',
            expect.objectContaining({ stato: ['aperta'], priority: ['urgente'] }),
            expect.objectContaining({
                only: ['segnalazioni', 'meta', 'filters', 'sort', 'direction'],
                showProgress: false,
            }),
        );

        await w.get('[data-azione="solo-private"]').trigger('click');
        expect(spy.get).toHaveBeenLastCalledWith(
            '/admin.segnalazioni.index',
            expect.objectContaining({ stato: ['aperta'], priority: ['urgente'], solo_private: 1 }),
            expect.objectContaining({
                only: ['segnalazioni', 'meta', 'filters', 'sort', 'direction'],
                showProgress: false,
            }),
        );
    });

    test('le azioni rapide del menu ··· (approva e blocca) usano visite parziali silenziose con preserveState', async () => {
        const w = mount(SegnalazioniList, {
            props: {
                segnalazioni: [segnalazioneDiProva({ is_approved: false, is_locked: false })],
                stats: { urgente: 1, alta: 0, media: 0, bassa: 0 },
                conteggi_stato: { tutte: 1, aperte: 1, in_lavorazione: 0, chiuse: 0, da_approvare: 1, bozze: 0 },
                meta: { current_page: 1, last_page: 1, per_page: 15, total: 1 },
            },
            global: { stubs },
        });

        await w.get('[data-azione-menu="approvazione"]').trigger('click');
        expect(spy.put).toHaveBeenCalledWith(
            '/admin.segnalazioni.toggle-approval/148',
            {},
            expect.objectContaining({
                only: ['segnalazioni', 'meta', 'stats', 'conteggi_stato', 'flash', 'inbox_count'],
                preserveState: true,
                preserveScroll: true,
                showProgress: false,
            }),
        );

        await w.get('[data-azione-menu="blocco"]').trigger('click');
        expect(spy.post).toHaveBeenCalledWith(
            '/admin.segnalazioni.toggleResolve/148',
            {},
            expect.objectContaining({
                only: ['segnalazioni', 'meta', 'stats', 'conteggi_stato', 'flash', 'inbox_count'],
                preserveState: true,
                preserveScroll: true,
                showProgress: false,
            }),
        );
    });

    test('lo stato vuoto senza filtri non ripete il pulsante Nuova segnalazione; il cassetto mobile si apre col tap', async () => {
        const vuoto = mount(SegnalazioniList, {
            props: {
                segnalazioni: [],
                stats: { urgente: 0, alta: 0, media: 0, bassa: 0 },
                conteggi_stato: { tutte: 0, aperte: 0, in_lavorazione: 0, chiuse: 0, da_approvare: 0, bozze: 0 },
                meta: { current_page: 1, last_page: 1, per_page: 15, total: 0 },
            },
            global: { stubs },
        });

        const boxVuoto = vuoto.get('[data-stato-vuoto]');
        expect(boxVuoto.text()).toContain('Nessuna segnalazione presente');
        expect(boxVuoto.find('a').exists()).toBe(false);
        expect(boxVuoto.find('button').exists()).toBe(false);

        const pieno = mount(SegnalazioniList, {
            props: {
                segnalazioni: [segnalazioneDiProva()],
                stats: { urgente: 1, alta: 0, media: 0, bassa: 0 },
                conteggi_stato: { tutte: 1, aperte: 1, in_lavorazione: 0, chiuse: 0, da_approvare: 0, bozze: 0 },
                meta: { current_page: 1, last_page: 1, per_page: 15, total: 1 },
            },
            global: { stubs },
        });

        expect(pieno.find('[data-cassetto-mobile-contenuto]').exists()).toBe(false);
        await pieno.get('[data-cassetto-mobile-toggle]').trigger('click');
        expect(pieno.find('[data-cassetto-mobile-contenuto]').exists()).toBe(true);
    });

    test('passando da una tab vuota a Tutte mostra lo skeleton senza flash, e precarica al passaggio del mouse', async () => {
        const w = mount(SegnalazioniList, {
            props: {
                segnalazioni: [],
                stats: { urgente: 1, alta: 0, media: 0, bassa: 0 },
                conteggi_stato: { tutte: 3, aperte: 2, in_lavorazione: 1, chiuse: 0, da_approvare: 0, bozze: 0 },
                meta: { current_page: 1, last_page: 1, per_page: 15, total: 0 },
                filters: { visibility: ['draft'] },
            },
            global: { stubs },
        });

        expect(w.get('[data-stato-vuoto]').find('button').exists()).toBe(false);

        await w.get('[data-stato="all"]').trigger('mouseenter');
        expect(spy.prefetch).toHaveBeenCalledWith(
            '/admin.segnalazioni.index',
            expect.objectContaining({
                method: 'get',
                only: ['segnalazioni', 'meta', 'filters', 'sort', 'direction'],
            }),
            { cacheFor: '30s', cacheTags: 'segnalazioni-elenco' },
        );

        await w.get('[data-stato="all"]').trigger('click');
        expect(w.find('[data-caricamento-elenco]').exists()).toBe(true);
        expect(w.find('[data-stato-vuoto]').exists()).toBe(false);
    });

    test('barra di paginazione originale invia per_page al cambio righe e lo conserva nel cambio pagina con prefetch', async () => {
        const w = mount(SegnalazioniList, {
            props: {
                segnalazioni: [segnalazioneDiProva()],
                stats: { urgente: 1, alta: 0, media: 0, bassa: 0 },
                conteggi_stato: { tutte: 25, aperte: 25, in_lavorazione: 0, chiuse: 0, da_approvare: 0, bozze: 0 },
                meta: { current_page: 1, last_page: 3, per_page: 10, total: 25 },
            },
            global: { stubs },
        });

        await w.get('[data-paginazione="successiva"]').trigger('mouseenter');
        expect(spy.prefetch).toHaveBeenCalledWith(
            '/admin.segnalazioni.index',
            expect.objectContaining({
                method: 'get',
                data: expect.objectContaining({ page: 2, per_page: 10 }),
            }),
            { cacheFor: '30s', cacheTags: 'segnalazioni-elenco' },
        );

        await w.get('[data-paginazione="successiva"]').trigger('click');
        expect(spy.get).toHaveBeenCalledWith(
            '/admin.segnalazioni.index',
            expect.objectContaining({ page: 2, per_page: 10 }),
            expect.objectContaining({ only: ['segnalazioni', 'meta', 'filters', 'sort', 'direction'], showProgress: false }),
        );

        const barra = w.findComponent({ name: 'BarraPaginazioneElenco' });
        barra.vm.$emit('cambia-righe', 50);
        await w.vm.$nextTick();

        expect(spy.get).toHaveBeenLastCalledWith(
            '/admin.segnalazioni.index',
            expect.objectContaining({ page: 1, per_page: 50 }),
            expect.objectContaining({
                only: ['segnalazioni', 'meta', 'filters', 'sort', 'direction'],
                invalidateCacheTags: ['segnalazioni-elenco'],
            }),
        );
    });

    test('mostra il badge ambra In evidenza con stella piena su computer e telefono solo quando is_featured è vero', () => {
        const w = mount(SegnalazioniList, {
            props: {
                segnalazioni: [segnalazioneDiProva({ is_featured: true })],
                stats: { urgente: 1, alta: 0, media: 0, bassa: 0 },
                conteggi_stato: { tutte: 1, aperte: 1, in_lavorazione: 0, chiuse: 0, da_approvare: 0, bozze: 0 },
                meta: { current_page: 1, last_page: 1, per_page: 15, total: 1 },
            },
            global: { stubs },
        });

        const badge = w.findAll('[data-in-evidenza]');
        expect(badge).toHaveLength(2);
        for (const el of badge) {
            expect(el.text()).toContain('In evidenza');
            expect(el.classes()).toContain('bg-amber-50/80');
            expect(el.classes()).toContain('text-amber-800');
            expect(el.find('svg').classes()).toContain('fill-current');
        }

        const wSenza = mount(SegnalazioniList, {
            props: {
                segnalazioni: [segnalazioneDiProva({ is_featured: false })],
                stats: { urgente: 1, alta: 0, media: 0, bassa: 0 },
                conteggi_stato: { tutte: 1, aperte: 1, in_lavorazione: 0, chiuse: 0, da_approvare: 0, bozze: 0 },
                meta: { current_page: 1, last_page: 1, per_page: 15, total: 1 },
            },
            global: { stubs },
        });
        expect(wSenza.findAll('[data-in-evidenza]')).toHaveLength(0);
    });
});

describe('SegnalazioniList — «Approva» col portale dei condòmini spento (decisione 1555 (1))', () => {
    const SPENTO = {
        acceso: false,
        riga: "Il portale dei condòmini è spento: la segnalazione resta non pubblicata, nel portale la vede solo chi l'ha scritta e non parte nessuna email.",
        url_interruttore: '/impostazioni/generali',
    };
    const ACCESO = { acceso: true, riga: null, url_interruttore: '/impostazioni/generali' };
    const daApprovare = (id: number) => segnalazioneDiProva({ id, subject: `Segnalazione ${id}`, is_approved: false, is_published: false });

    const monta = (segnalazioni: Segnalazione[], portale: unknown) =>
        mount(SegnalazioniList, {
            props: {
                segnalazioni,
                stats: { urgente: segnalazioni.length, alta: 0, media: 0, bassa: 0 },
                conteggi_stato: { tutte: segnalazioni.length, aperte: segnalazioni.length, in_lavorazione: 0, chiuse: 0, da_approvare: segnalazioni.length, bozze: 0 },
                meta: { current_page: 1, last_page: 1, per_page: 15, total: segnalazioni.length },
                portale,
            } as never,
            global: { stubs },
        });
    const aperta = (w: ReturnType<typeof monta>) => w.findAllComponents({ name: 'ConfirmDialog' }).find((c) => c.props('modelValue') === true);
    const ottimista = (chiamata: unknown[], righe: Segnalazione[]) =>
        (chiamata[2] as { optimistic: (p: Record<string, unknown>) => { segnalazioni: Segnalazione[] } }).optimistic({ segnalazioni: righe, conteggi_stato: {} }).segnalazioni;

    describe('in blocco', () => {
        test('tre da approvare: la finestra lo dice prima, senza promettere la pubblicazione; confermata, manda e la card resta non pubblicata', async () => {
            const righe = [daApprovare(201), daApprovare(202), daApprovare(203)];
            const w = monta(righe, SPENTO);
            await w.get('[data-scegli-tutti]').trigger('click');
            await w.get('[data-azione-blocco="approva"]').trigger('click');

            const conferma = aperta(w)!;
            expect(conferma.props('title')).toBe('Approvi 3 segnalazioni?');
            expect(conferma.props('description')).toBe(
                "Il portale dei condòmini è spento: restano non pubblicate, nel portale ognuna la vede solo chi l'ha scritta e non parte nessuna email.",
            );
            expect(conferma.props('confirmText')).toBe('Approva 3');
            expect(spy.post).not.toHaveBeenCalled();

            conferma.vm.$emit('confirm');
            expect(spy.post).toHaveBeenCalledTimes(1);
            expect(spy.post.mock.calls[0][0]).toBe('/admin.segnalazioni.approva-in-blocco');
            expect(spy.post.mock.calls[0][1]).toEqual({ ids: [201, 202, 203] });
            expect(ottimista(spy.post.mock.calls[0], righe).map((s) => [s.is_approved, s.is_published])).toEqual([[true, false], [true, false], [true, false]]);
        });

        test('una da approvare e una già approvata: la frase al singolare, e l\'altra resta com\'è', async () => {
            const w = monta([daApprovare(201), segnalazioneDiProva({ id: 148 })], SPENTO);
            await w.get('[data-scegli-tutti]').trigger('click');
            await w.get('[data-azione-blocco="approva"]').trigger('click');

            const conferma = aperta(w)!;
            expect(conferma.props('title')).toBe('Approvi 1 segnalazione?');
            expect(conferma.props('description')).toBe(
                "Il portale dei condòmini è spento: resta non pubblicata, nel portale la vede solo chi l'ha scritta e non parte nessuna email. L'altra scelta resta com'è: è già approvata.",
            );
            expect(conferma.props('confirmText')).toBe('Approva 1');
        });

        test('col portale acceso come oggi: nessuna finestra, la richiesta parte subito e la card è pubblicata', async () => {
            const righe = [daApprovare(201), daApprovare(202)];
            const w = monta(righe, ACCESO);
            await w.get('[data-scegli-tutti]').trigger('click');
            await w.get('[data-azione-blocco="approva"]').trigger('click');

            expect(aperta(w)).toBeUndefined();
            expect(spy.post.mock.calls[0][0]).toBe('/admin.segnalazioni.approva-in-blocco');
            expect(ottimista(spy.post.mock.calls[0], righe).map((s) => [s.is_approved, s.is_published])).toEqual([[true, true], [true, true]]);
        });
    });

    describe('sulla card', () => {
        test('il menu dice «Approva» e apre la finestra con la frase del portale; confermata, manda e la card resta non pubblicata', async () => {
            const riga = daApprovare(201);
            const w = monta([riga], SPENTO);
            const voce = w.get('[data-azione-menu="approvazione"]');
            expect(voce.text()).toBe('Approva');

            await voce.trigger('click');
            const conferma = aperta(w)!;
            expect(conferma.props('title')).toBe('Approvare «Segnalazione 201»?');
            expect(conferma.props('description')).toBe(
                "Il portale dei condòmini è spento: la segnalazione resta non pubblicata, nel portale la vede solo chi l'ha scritta e non parte nessuna email.",
            );
            expect(conferma.props('confirmText')).toBe('Approva');
            expect(spy.put).not.toHaveBeenCalled();

            conferma.vm.$emit('confirm');
            expect(spy.put).toHaveBeenCalledTimes(1);
            expect(spy.put.mock.calls[0][0]).toBe('/admin.segnalazioni.toggle-approval/201');
            const [dopo] = ottimista(spy.put.mock.calls[0], [riga]);
            expect([dopo.is_approved, dopo.is_published]).toEqual([true, false]);
        });

        test('col portale acceso come oggi: «Approva e pubblica», nessuna finestra, la richiesta parte subito', async () => {
            const riga = daApprovare(201);
            const w = monta([riga], ACCESO);
            const voce = w.get('[data-azione-menu="approvazione"]');
            expect(voce.text()).toBe('Approva e pubblica');

            await voce.trigger('click');
            expect(aperta(w)).toBeUndefined();
            expect(spy.put.mock.calls[0][0]).toBe('/admin.segnalazioni.toggle-approval/201');
            const [dopo] = ottimista(spy.put.mock.calls[0], [riga]);
            expect([dopo.is_approved, dopo.is_published]).toEqual([true, true]);
        });

        test('«Togli approvazione» non chiede niente, anche col portale spento', async () => {
            const w = monta([segnalazioneDiProva({ id: 148 })], SPENTO);
            const voce = w.get('[data-azione-menu="approvazione"]');
            expect(voce.text()).toBe('Togli approvazione');

            await voce.trigger('click');
            expect(aperta(w)).toBeUndefined();
            expect(spy.put.mock.calls[0][0]).toBe('/admin.segnalazioni.toggle-approval/148');
        });
    });
});

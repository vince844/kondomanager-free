// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { reactive } from 'vue';
import { Permission } from '@/enums/Permission';

const routerGet = vi.fn();
const routerPost = vi.fn();
const routerDelete = vi.fn();

const pageState = reactive<{
    props: {
        flash?: { message?: { message: string; type: string } };
        filters?: { nome?: string | null };
        meta?: { current_page: number; per_page: number; last_page: number; total: number };
        sort?: string | null;
        direction?: 'asc' | 'desc' | null;
        condominioDemo?: { id: number; nome: string } | null;
        paginazione?: { consentite?: number[] };
    };
}>({
    props: {
        flash: {},
        filters: {},
        meta: { current_page: 1, per_page: 10, last_page: 2, total: 12 },
        sort: null,
        direction: null,
        condominioDemo: null,
        paginazione: { consentite: [10, 20, 50] },
    },
});

const permessiAttivi = reactive({ lista: [Permission.CREATE_CONDOMINI, Permission.EDIT_CONDOMINI, Permission.DELETE_CONDOMINI] as string[] });

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: {
        props: ['href'],
        template: '<a :href="href"><slot /></a>',
    },
    usePage: () => pageState,
    router: {
        get: (...args: unknown[]) => routerGet(...args),
        post: (...args: unknown[]) => routerPost(...args),
        delete: (...args: unknown[]) => routerDelete(...args),
    },
}));

vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({
        hasPermission: (richiesti: string[]) => richiesti.some((p) => permessiAttivi.lista.includes(p)),
        generateRoute: (nome: string) => `admin.${nome}`,
    }),
}));

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => {
        const mappa: Record<string, string> = {
            'condomini.header.list_buildings_head': 'Elenco condomini',
            'condomini.header.list_buildings_title': 'Elenco condomini',
            'condomini.header.list_buildings_description': 'Gestisci i condomini dello studio.',
            'condomini.actions.new_building': 'Nuovo condominio',
            'condomini.actions.edit_building': 'Modifica',
            'condomini.actions.delete_building': 'Elimina',
            'condomini.table.filter_by_name': 'Filtra per nome...',
            'condomini.table.residents': 'Anagrafiche',
            'condomini.table.residents_desc': 'Elenco delle persone associate.',
            'condomini.dialogs.no_buildings_created': 'Nessun condominio ancora creato',
            'condomini.placeholder.no_address': 'Indirizzo non presente',
        };
        return mappa[chiave] ?? chiave;
    },
    transChoice: (_chiave: string, count: number) => (count === 1 ? '1 in totale' : `${count} in totale`),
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

const BuildingsList = (await import('./BuildingsList.vue')).default;
const MenuEsporta = (await import('@/components/esporta/MenuEsporta.vue')).default;
const FinestraStampaElenco = (await import('@/components/esporta/FinestraStampaElenco.vue')).default;

const condominiDiProva = [
    {
        id: 1,
        codice_identificativo: 'CON-MIL000001',
        nome: 'Condominio Le Vele',
        codice_fiscale: '97543210158',
        email: 'levele@condominio.it',
        note: null,
        indirizzo: 'Via Roma 42',
        comune: 'Milano',
        provincia: 'MI',
        cap: '20121',
        anno_costruzione: 1982,
        anno_acquisizione: 2024,
        numero_piani: 5,
        comune_catasto: 'Milano',
        codice_catasto: 'F205',
        sezione_catasto: null,
        foglio_catasto: null,
        particella_catasto: null,
        esercizio_aperto: { id: 10, nome: 'Gestione ordinaria 2026', stato: 'aperto' },
        anagrafiche: [
            { id: 101, nome: 'Marco Bianchi', indirizzo: 'Via Roma 42, Int. 1' },
            { id: 102, nome: 'Elena Conti', indirizzo: null },
        ],
    },
    {
        id: 2,
        codice_identificativo: 'CON-TOR000002',
        nome: 'Condominio Giardino',
        codice_fiscale: '97810290012',
        email: null,
        note: null,
        indirizzo: 'Corso Francia 210',
        comune: 'Torino',
        provincia: 'TO',
        cap: '10146',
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
];

let wrapper: VueWrapper | null = null;

function monta(overrideProps: Record<string, unknown> = {}) {
    const meta = (overrideProps.meta as typeof pageState.props.meta) ?? {
        current_page: 1,
        per_page: 10,
        last_page: 2,
        total: 12,
    };
    pageState.props.meta = meta;
    pageState.props.filters = (overrideProps.filters as { nome?: string | null }) ?? {};
    pageState.props.sort = (overrideProps.sort as string | null) ?? null;
    pageState.props.direction = (overrideProps.direction as 'asc' | 'desc' | null) ?? null;
    pageState.props.condominioDemo = (overrideProps.condominioDemo as { id: number; nome: string } | null) ?? null;

    wrapper = mount(BuildingsList as never, {
        attachTo: document.body,
        props: {
            buildings: condominiDiProva,
            meta,
            filters: pageState.props.filters,
            sort: pageState.props.sort,
            direction: pageState.props.direction,
            condominioDemo: pageState.props.condominioDemo,
            ...overrideProps,
        } as never,
        global: {
            mocks: { route: routeMock },
            stubs: {
                AppLayout: { template: '<div><slot /></div>' },
            },
        },
    });
    return wrapper;
}

beforeEach(() => {
    vi.useFakeTimers();
    routerGet.mockReset().mockImplementation((_url: unknown, _params: unknown, opts?: { onFinish?: () => void }) => {
        opts?.onFinish?.();
    });
    routerPost.mockReset();
    routerDelete.mockReset();
    pageState.props.flash = {};
    permessiAttivi.lista = [Permission.CREATE_CONDOMINI, Permission.EDIT_CONDOMINI, Permission.DELETE_CONDOMINI];
});

afterEach(() => {
    wrapper?.unmount();
    wrapper = null;
    document.body.innerHTML = '';
    vi.useRealTimers();
});

describe('BuildingsList — nuovo elenco condomini dello studio', () => {
    test('mostra le card con nome collegato al gestionale, codice identificativo, esercizio, Apri gestionale e nessun select nativo', () => {
        const w = monta();

        expect(w.find('select').exists()).toBe(false);
        const card = w.get('[data-condominio-card="1"]');
        const linkNome = card.get('[data-azione="apri-condominio"]');
        expect(linkNome.text()).toContain('Condominio Le Vele');
        expect(linkNome.attributes('href')).toBe('/admin.gestionale.index?condominio=1');
        // Il quadrato con le iniziali, senza «Condominio» (decisione 1000): «Condominio Le Vele» → «LV»; nessuna icona del palazzo.
        expect(card.get('[data-iniziali-condominio]').text()).toBe('LV');
        expect(card.find('[data-iniziali-condominio] svg').exists()).toBe(false);

        expect(card.text()).toContain('CON-MIL000001');
        expect(card.text()).toContain('Via Roma 42');
        expect(card.text()).toContain('Gestione ordinaria 2026');
        expect(card.text()).toContain('97543210158');
        expect(card.get('[data-azione="apri-gestionale-card"]').attributes('href')).toBe('/admin.gestionale.index?condominio=1');

        const card2 = w.get('[data-condominio-card="2"]');
        expect(card2.text()).toContain('Nessun esercizio aperto');
        expect(card2.text()).toContain('Nessuna persona associata');
    });

    test('pulsante Nuovo condominio e pulsante Guida nero con guida a cassetto', async () => {
        const w = monta();

        const nuovo = w.get('[data-azione="nuovo-condominio"]');
        expect(nuovo.text()).toContain('Nuovo condominio');
        expect(nuovo.attributes('href')).toBe('/condomini.create');

        const guida = w.get('[data-azione="guida"]');
        expect(guida.classes()).toContain('bg-neutral-950');
        expect(guida.text()).toContain('Guida');

        await guida.trigger('click');
        await flushPromises();
        expect(document.body.querySelector('[data-guida="elenco-condomini-studio"]')).not.toBeNull();
    });

    test('ricerca parte da filters.nome, ha una sola crocetta senza type="search" e invia al server dopo 300 ms', async () => {
        const w = monta({ filters: { nome: 'Vele' } });
        const input = w.get<HTMLInputElement>('[data-campo="cerca-condomini"]');

        expect(input.attributes('type')).toBe('text');
        expect(input.element.value).toBe('Vele');
        expect(w.find('[data-azione="azzera-ricerca"]').exists()).toBe(true);
        expect(w.text()).not.toContain('Azzera ricerca');
        expect(routerGet).not.toHaveBeenCalled();

        await input.setValue('Parco');
        vi.advanceTimersByTime(250);
        expect(routerGet).not.toHaveBeenCalled();

        vi.advanceTimersByTime(60);
        expect(routerGet).toHaveBeenCalledTimes(1);
        expect(routerGet).toHaveBeenCalledWith(
            '/condomini.index',
            expect.objectContaining({ nome: 'Parco', page: 1, per_page: 10 }),
            expect.any(Object),
        );

        await w.get('[data-azione="azzera-ricerca"]').trigger('click');
        expect(input.element.value).toBe('');
        expect(routerGet).toHaveBeenLastCalledWith(
            '/condomini.index',
            expect.objectContaining({ page: 1, per_page: 10 }),
            expect.any(Object),
        );
        expect((routerGet.mock.calls.at(-1)?.[1] as Record<string, unknown>).nome).toBeUndefined();
    });

    test('ordinamento per nome e indirizzo usa MenuFiltroSelect e invia sort e direction via useTabellaServer', async () => {
        const w = monta({ sort: 'indirizzo', direction: 'desc' });
        const selettore = w.get('[data-menu-filtro]');
        expect(selettore.text()).toContain('Indirizzo (Z–A)');

        await selettore.trigger('click');
        await flushPromises();

        const opzioni = Array.from(document.body.querySelectorAll<HTMLButtonElement>('[data-menu-filtro-opzione]'));
        const scelta = opzioni.find((b) => b.textContent?.includes('Indirizzo (A–Z)'));
        expect(scelta).toBeDefined();
        scelta!.click();
        await flushPromises();

        expect(routerGet).toHaveBeenCalledWith(
            '/condomini.index',
            expect.objectContaining({ sort: 'indirizzo', direction: 'asc', page: 1, per_page: 10 }),
            expect.any(Object),
        );
    });

    test('paginazione tramite BarraPaginazioneElenco conserva filtri e ordinamento', async () => {
        const w = monta({ filters: { nome: 'Le' }, sort: 'nome', direction: 'desc' });

        await w.get('[data-paginazione="successiva"]').trigger('click');
        expect(routerGet).toHaveBeenCalledWith(
            '/condomini.index',
            expect.objectContaining({ nome: 'Le', sort: 'nome', direction: 'desc', page: 2, per_page: 10 }),
            expect.any(Object),
        );
    });

    test('le persone del palazzo si aprono nel pannello con nome e indirizzo', async () => {
        const w = monta();

        await w.get('[data-condominio-card="1"] [data-apri-persone]').trigger('click');
        await flushPromises();

        const cassetto = document.body.querySelector('[data-cassetto-persone-condominio]');
        expect(cassetto).not.toBeNull();
        expect(cassetto!.textContent).toContain('Marco Bianchi');
        expect(cassetto!.textContent).toContain('Via Roma 42, Int. 1');
        expect(cassetto!.textContent).toContain('Elena Conti');
        expect(cassetto!.textContent).toContain('Indirizzo non presente');
    });

    test('rispetta i permessi su Nuovo condominio, condominio di esempio, Modifica ed Elimina', () => {
        permessiAttivi.lista = [];
        const w = monta();

        expect(w.find('[data-azione="nuovo-condominio"]').exists()).toBe(false);
        expect(w.find('[data-azione="condominio-demo"]').exists()).toBe(false);
        expect(w.find('[data-azione="menu-condominio"]').exists()).toBe(false);
    });

    test('condominio di esempio: crea e rimozione con conferma in due passi', async () => {
        const w = monta({ condominioDemo: null });
        const btnDemo = w.get('[data-azione="condominio-demo"]');
        expect(btnDemo.text()).toContain('Crea un condominio di esempio');

        await btnDemo.trigger('click');
        await flushPromises();
        expect(document.body.textContent).toContain('Un condominio già pronto');

        const btnCrea = document.body.querySelector<HTMLButtonElement>('[data-azione="demo-crea"]');
        expect(btnCrea).not.toBeNull();
        btnCrea!.click();
        expect(routerPost).toHaveBeenCalledWith('/condomini.dimostrativo.crea', {}, expect.any(Object));

        w.unmount();
        const w2 = monta({ condominioDemo: { id: 99, nome: 'Condominio di esempio' } });
        const btnDemoRem = w2.get('[data-azione="condominio-demo"]');
        expect(btnDemoRem.text()).toContain('Rimuovi il condominio di esempio');

        await btnDemoRem.trigger('click');
        await flushPromises();
        expect(document.body.textContent).toContain('Aprilo invece');

        const btnRimuovi = document.body.querySelector<HTMLButtonElement>('[data-azione="demo-rimuovi"]');
        expect(btnRimuovi?.textContent).toContain('Rimuovilo');
        btnRimuovi!.click();
        await flushPromises();

        expect(routerDelete).not.toHaveBeenCalled();
        expect(document.body.textContent).toContain('Confermi? Sparisce tutto');
        expect(document.body.textContent).toContain('Verranno cancellati anche i suoi movimenti contabili');

        btnRimuovi!.click();
        expect(routerDelete).toHaveBeenCalledWith('/condomini.dimostrativo.elimina?condominio=99', expect.any(Object));
    });

    test('mostra il messaggio dopo il salvataggio e gli stati vuoti senza pulsanti', async () => {
        pageState.props.flash = { message: { message: 'Il nuovo condominio è stato creato con successo.', type: 'success' } };
        const w = monta({
            buildings: [],
            meta: { current_page: 1, per_page: 10, last_page: 1, total: 0 },
        });
        await flushPromises();

        expect(w.text()).toContain('Il nuovo condominio è stato creato con successo.');
        const vuoto = w.get('[data-stato-vuoto]');
        expect(vuoto.text()).toContain('Nessun condominio ancora creato');
        expect(vuoto.findAll('button')).toHaveLength(0);
        expect(vuoto.findAll('a')).toHaveLength(0);

        w.unmount();
        const wFiltrato = monta({
            buildings: [],
            filters: { nome: 'Inesistente' },
            meta: { current_page: 1, per_page: 10, last_page: 1, total: 0 },
        });
        const vuotoFiltrato = wFiltrato.get('[data-stato-vuoto]');
        expect(vuotoFiltrato.text()).toContain('Nessun condominio corrisponde alla ricerca');
        expect(vuotoFiltrato.findAll('button')).toHaveLength(0);
        expect(vuotoFiltrato.findAll('a')).toHaveLength(0);
    });

    test('nel cassetto mobile i valori stanno accanto alle etichette senza text-right', async () => {
        const w = monta();
        await w.get('[data-condominio-card="1"] [data-cassetto-mobile-toggle]').trigger('click');
        const cassettoMobile = w.get('[data-condominio-card="1"] [data-cassetto-mobile-contenuto]');

        expect(cassettoMobile.html()).not.toContain('text-right');
        expect(cassettoMobile.html()).not.toContain('justify-between');
        expect(cassettoMobile.text()).toContain('97543210158');
    });

    test('eliminazione dal menu azioni chiede conferma prima di inviare DELETE', async () => {
        const w = monta();
        const card = w.get('[data-condominio-card="1"]');
        const confirm = card.findComponent({ name: 'ConfirmDialog' });
        expect(confirm.exists()).toBe(true);
        expect(confirm.props('title')).toBe('Eliminare «Condominio Le Vele»?');
        expect(confirm.props('confirmText')).toBe('Elimina');
        expect(confirm.props('variant')).toBe('destructive');

        confirm.vm.$emit('confirm');
        await flushPromises();
        expect(routerDelete).toHaveBeenCalledWith('/condomini.destroy?id=1', expect.objectContaining({ preserveScroll: true }));
    });

    test('intestazione compatta come segnalazioni: h1 sr-only senza descrizione, pulsanti alti 30 px con demo bianco prima di Guida e conteggio nella card ricerca', () => {
        const w = monta();

        const h1 = w.get('h1');
        expect(h1.classes()).toContain('sr-only');
        expect(w.text()).not.toContain('Gestisci i condomini dello studio.');

        const nuovo = w.get('[data-azione="nuovo-condominio"]');
        const demo = w.get('[data-azione="condominio-demo"]');
        const guida = w.get('[data-azione="guida"]');

        for (const pulsante of [nuovo, demo, guida]) {
            expect(pulsante.classes()).toContain('h-[30px]');
            expect(pulsante.classes()).not.toContain('h-8');
        }

        // Ordine nella barra azioni: «Esporta» (decisione 1466), azione principale, condominio di esempio, Guida per ultima
        const barraAzioni = nuovo.element.parentElement!;
        const azioniInOrdine = Array.from(barraAzioni.querySelectorAll('[data-azione]')).map((el) =>
            el.getAttribute('data-azione'),
        );
        expect(azioniInOrdine).toEqual(['esporta', 'nuovo-condominio', 'condominio-demo', 'guida']);

        // Condominio di esempio bianco col bordo (senza tinte indigo/rose), sia crea sia rimuovi; il bordo più scuro nel tema chiaro (decisione 962 (2))
        expect(demo.classes()).toContain('bg-card');
        expect(demo.classes()).toEqual(expect.arrayContaining(['border-neutral-300', 'dark:border-neutral-700', 'dark:bg-neutral-800']));
        expect(demo.classes()).not.toContain('bg-indigo-50');
        expect(demo.classes()).not.toContain('bg-rose-50');

        // Conteggio dei condomini nella card della ricerca
        const cardRicerca = w.get('[data-card-ricerca]');
        expect(cardRicerca.get('[data-conteggio-condomini]').text()).toContain('12 condomini');

        w.unmount();
        const wConDemo = monta({ condominioDemo: { id: 99, nome: 'Condominio di esempio' } });
        const demoAttivo = wConDemo.get('[data-azione="condominio-demo"]');
        expect(demoAttivo.classes()).toContain('h-[30px]');
        expect(demoAttivo.classes()).toContain('bg-card');
        expect(demoAttivo.classes()).toEqual(expect.arrayContaining(['border-neutral-300', 'dark:border-neutral-700', 'dark:bg-neutral-800']));
        expect(demoAttivo.classes()).not.toContain('bg-rose-50');
    });
});

describe('BuildingsList — «Esporta» e «Stampa» (decisione 1466)', () => {
    test('il menu porta la card, la ricerca e l\'ordine di ora; la barra in blocco ha Excel, CSV e Stampa', async () => {
        const w = monta({ filters: { nome: 'aur', filtro: 'senza_unita' }, sort: 'nome', direction: 'asc' });
        const menu = w.getComponent(MenuEsporta);
        expect(menu.props('conteggio')).toBe('12 condomini');
        expect(menu.props('urlExcel')).toBe('/condomini.esporta-elenco?nome=aur&filtro=senza_unita&sort=nome&direction=asc&formato=xlsx');
        expect(menu.props('urlCsv')).toBe('/condomini.esporta-elenco?nome=aur&filtro=senza_unita&sort=nome&direction=asc&formato=csv');

        await w.get('[data-scegli-tutti]').trigger('click');
        expect(w.findAll('[data-azione-blocco]').map((a) => a.attributes('data-azione-blocco')).slice(-3)).toEqual(['excel', 'csv', 'stampa']);
        expect(w.get('[data-azione-blocco="excel"]').attributes('href')).toBe('/condomini.esporta-in-blocco?ids=1%2C2&formato=xlsx');
        await w.get('[data-azione-blocco="stampa"]').trigger('click');
        const finestra = w.getComponent(FinestraStampaElenco);
        expect(finestra.props('open')).toBe(true);
        expect(finestra.props('descrizione')).toBe('I 2 condomini scelti.');
    });
});

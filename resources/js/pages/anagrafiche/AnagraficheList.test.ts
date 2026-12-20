// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { reactive, ref } from 'vue';
import { Permission } from '@/enums/Permission';

const routerGet = vi.fn();
const routerDelete = vi.fn();
const loadCondominiSpy = vi.fn();
const condominiOpzioni = ref([
    { value: '1', label: 'Condominio Aurora' },
    { value: '2', label: 'Via Roma 12' },
    { value: '3', label: 'Residenza Parco' },
]);

const pageState = reactive<{
    props: {
        flash?: { message?: { message: string; type: string } };
        filters?: { nome?: string | null; condominio_id?: Array<string | number> | null };
        meta?: { current_page: number; per_page: number; last_page: number; total: number };
        sort?: string | null;
        direction?: 'asc' | 'desc' | null;
        paginazione?: { consentite?: number[] };
    };
}>({
    props: {
        flash: {},
        filters: {},
        meta: { current_page: 1, per_page: 25, last_page: 8, total: 184 },
        sort: null,
        direction: null,
        paginazione: { consentite: [10, 25, 50] },
    },
});

const permessiAttivi = reactive({
    lista: [
        Permission.VIEW_ANAGRAFICHE,
        Permission.CREATE_ANAGRAFICHE,
        Permission.EDIT_ANAGRAFICHE,
        Permission.DELETE_ANAGRAFICHE,
    ] as string[],
});

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: {
        props: ['href'],
        template: '<a :href="href"><slot /></a>',
    },
    usePage: () => pageState,
    router: {
        get: (...args: unknown[]) => routerGet(...args),
        delete: (...args: unknown[]) => routerDelete(...args),
    },
}));

vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({
        hasPermission: (richiesti: string[]) => richiesti.some((p) => permessiAttivi.lista.includes(p)),
        generateRoute: (nome: string) => `admin.${nome}`,
    }),
}));

vi.mock('@/composables/useCondomini', () => ({
    useCondomini: () => ({
        condomini: condominiOpzioni,
        isLoading: ref(false),
        loadCondomini: loadCondominiSpy,
    }),
}));

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => {
        const mappa: Record<string, string> = {
            'anagrafiche.header.list_residents_head': 'Elenco anagrafiche',
            'anagrafiche.header.list_residents_title': 'Elenco anagrafiche in rubrica',
            'anagrafiche.header.list_residents_description': 'Descrizione vecchia',
            'anagrafiche.table.name': 'Nome e cognome',
            'anagrafiche.table.contacts': 'Contatti',
            'anagrafiche.table.address': 'Indirizzo',
            'anagrafiche.table.buildings': 'Condomini',
            'anagrafiche.table.actions': 'Azioni',
            'anagrafiche.table.filter': 'Filtra per nome...',
            'anagrafiche.table.no_contacts': 'Nessun contatto',
            'anagrafiche.actions.new_resident': 'Crea anagrafica',
            'anagrafiche.actions.edit_resident': 'Modifica',
            'anagrafiche.actions.delete_resident': 'Elimina',
            'anagrafiche.dialogs.no_residents_created': 'Nessuna anagrafica ancora creata',
            'anagrafiche.dialogs.delete_resident_title': 'Sei sicuro di volere eliminare questa anagrafica?',
            'anagrafiche.dialogs.delete_resident_description': 'Questa azione non è reversibile.',
        };
        return mappa[chiave] ?? chiave;
    },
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

const AnagraficheList = (await import('./AnagraficheList.vue')).default;
const MenuEsporta = (await import('@/components/esporta/MenuEsporta.vue')).default;
const FinestraStampaElenco = (await import('@/components/esporta/FinestraStampaElenco.vue')).default;

const anagraficheDiProva = [
    {
        id: '7',
        nome: 'Mario Rossi',
        indirizzo: 'Via Roma 12, int. 3 — Milano',
        codice_fiscale: 'RSSMRA80A01H501U',
        email: 'mario.rossi@example.com',
        email_secondaria: null,
        pec: 'mario.rossi@pec.it',
        telefono: '02 5412 8890',
        cellulare: '+39 338 412 9087',
        condomini: [
            { id: 1, nome: 'Condominio Aurora', indirizzo: 'Via Dante 1' },
            { id: 2, nome: 'Via Roma 12', indirizzo: 'Via Roma 12' },
            { id: 3, nome: 'Residenza Parco', indirizzo: 'Via Verdi 5' },
        ],
    },
    {
        id: '8',
        nome: 'Anna Bianchi',
        indirizzo: 'Via Po 4',
        codice_fiscale: null,
        email: null,
        email_secondaria: null,
        pec: 'anna.bianchi@pec.it',
        telefono: '02 9988 7766',
        cellulare: null,
        condomini: [],
    },
];

let wrapper: VueWrapper | null = null;

function monta(extraProps: Record<string, unknown> = {}) {
    wrapper = mount(AnagraficheList as never, {
        attachTo: document.body,
        props: {
            anagrafiche: anagraficheDiProva,
            meta: pageState.props.meta,
            filters: pageState.props.filters,
            sort: pageState.props.sort,
            direction: pageState.props.direction,
            ...extraProps,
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
    routerGet.mockReset();
    routerDelete.mockReset();
    loadCondominiSpy.mockReset();
    pageState.props.flash = {};
    pageState.props.filters = {};
    pageState.props.meta = { current_page: 1, per_page: 25, last_page: 8, total: 184 };
    pageState.props.sort = null;
    pageState.props.direction = null;
    permessiAttivi.lista = [
        Permission.VIEW_ANAGRAFICHE,
        Permission.CREATE_ANAGRAFICHE,
        Permission.EDIT_ANAGRAFICHE,
        Permission.DELETE_ANAGRAFICHE,
    ];
});

afterEach(() => {
    wrapper?.unmount();
    wrapper = null;
    document.body.innerHTML = '';
    vi.useRealTimers();
});

describe('AnagraficheList — intestazione 916, righe senza badge PEC e ricerca/filtri', () => {
    test('intestazione 916: h1 sr-only, pulsanti 30 px, Guida nera a cassetto e conteggio nella card ricerca', async () => {
        const w = monta();

        expect(w.get('h1').classes()).toContain('sr-only');
        expect(w.text()).not.toContain('Descrizione vecchia');

        const nuova = w.get('[data-azione="nuova-anagrafica"]');
        expect(nuova.classes()).toContain('h-[30px]');
        expect(nuova.attributes('href')).toBe('/admin.anagrafiche.create');

        const guida = w.get('[data-azione="guida"]');
        expect(guida.classes()).toContain('h-[30px]');
        expect(guida.classes()).toContain('bg-neutral-950');

        const cardRicerca = w.get('[data-card-ricerca]');
        expect(cardRicerca.get('[data-conteggio-anagrafiche]').text()).toBe('184 anagrafiche');
        expect(w.find('select').exists()).toBe(false);

        await guida.trigger('click');
        await flushPromises();
        expect(document.body.querySelector('[data-guida="elenco-anagrafiche-studio"]')).not.toBeNull();
    });

    test('card: nome alla scheda, contatti email·telefono·cellulare senza badge PEC, N condomini apre il cassetto e niente intestazioni colonna', async () => {
        const w = monta();

        expect(w.find('[data-anagrafica-card="7"]').exists()).toBe(true);
        expect(w.find('[data-anagrafica-card="8"]').exists()).toBe(true);
        // Via le intestazioni delle colonne: ordine solo dal menu «Nome (A–Z)»
        expect(w.text()).not.toContain('Nome e cognome');
        expect(w.text()).not.toContain('Azioni');

        const linkMario = w.findAll('a').find((a) => a.text().includes('Mario Rossi'));
        expect(linkMario?.attributes('href')).toBe('/admin.anagrafiche.show?anagrafica=7');
        expect(w.text()).toContain('RSSMRA80A01H501U');
        expect(w.text()).toContain('mario.rossi@example.com');
        expect(w.text()).toContain('02 5412 8890');
        expect(w.text()).toContain('+39 338 412 9087');
        // La persona senza email mostra la PEC sotto l'etichetta «Email», mai un badge «PEC»
        expect(w.text()).toContain('anna.bianchi@pec.it');
        expect(w.find('[data-badge-pec]').exists()).toBe(false);
        expect(w.findAll('span').some((s) => s.text().trim() === 'PEC')).toBe(false);

        // Niente «+1», invece «3 condomini» apre il cassetto «Condomini della persona»
        expect(w.text()).not.toContain('+1');
        expect(w.text()).toContain('3 condomini');
        expect(w.text()).toContain('Nessun condominio');

        await w.get('[data-anagrafica-card="7"] [data-apri-condomini]').trigger('click');
        await flushPromises();
        const cassetto = document.body.querySelector('[data-cassetto-condomini-persona]');
        expect(cassetto).not.toBeNull();
        expect(cassetto!.textContent).toContain('Condomini della persona');
        expect(cassetto!.textContent).toContain('Condominio Aurora');
        expect(cassetto!.textContent).toContain('Via Roma 12');
        expect(cassetto!.textContent).toContain('Residenza Parco');
    });

    test('il menu del filtro dice «Tutti i condomini» senza icona palazzo e mantiene chip e «Azzera filtri»', async () => {
        const w = monta();

        const trigger = w.get('[data-filtro-condomini]');
        expect(trigger.text()).toContain('Tutti i condomini');
        expect(trigger.find('[data-icona-palazzo]').exists()).toBe(false);
        expect(trigger.findAll('svg')).toHaveLength(1); // solo la freccia del menu
    });

    test('ricerca per nome: type="text" con una sola crocetta e debounce 300 ms via useTabellaServer', async () => {
        vi.useFakeTimers();
        const w = monta();

        const input = w.get('[data-campo="cerca-anagrafiche"]');
        expect(input.attributes('type')).toBe('text');
        expect(w.find('input[type="search"]').exists()).toBe(false);
        expect(w.find('[data-azione="azzera-ricerca"]').exists()).toBe(false);

        await input.setValue('Rossi');
        expect(w.findAll('[data-azione="azzera-ricerca"]')).toHaveLength(1);

        vi.advanceTimersByTime(300);
        await flushPromises();
        expect(routerGet).toHaveBeenCalledWith(
            '/admin.anagrafiche.index',
            expect.objectContaining({ nome: 'Rossi', page: 1 }),
            expect.objectContaining({ preserveState: true, preserveScroll: true }),
        );

        await w.get('[data-azione="azzera-ricerca"]').trigger('click');
        await flushPromises();
        expect((input.element as HTMLInputElement).value).toBe('');
    });

    test('filtro condomini carica le opzioni al clic e manda condominio_id al server', async () => {
        const w = monta();

        await w.get('[data-filtro-condomini]').trigger('click');
        await flushPromises();
        expect(loadCondominiSpy).toHaveBeenCalledTimes(1);

        const opzione = Array.from(document.body.querySelectorAll<HTMLButtonElement>('[data-opzione-condominio]')).find((b) =>
            b.textContent?.includes('Via Roma 12'),
        );
        expect(opzione).toBeDefined();
        opzione!.click();
        await flushPromises();

        expect(routerGet).toHaveBeenCalledWith(
            '/admin.anagrafiche.index',
            expect.objectContaining({ condominio_id: ['2'], page: 1 }),
            expect.any(Object),
        );
    });
});

describe('AnagraficheList — stati vuoti senza pulsanti e permesso creazione', () => {
    test('con ricerca o filtro senza risultati mostra uno stato vuoto dedicato e senza pulsanti', () => {
        pageState.props.filters = { nome: 'Zzzzz' };
        pageState.props.meta = { current_page: 1, per_page: 25, last_page: 1, total: 0 };
        const w = monta({ anagrafiche: [] });

        const vuoto = w.get('[data-stato-vuoto]');
        expect(vuoto.text()).toContain('Nessuna persona trovata con questa ricerca');
        expect(vuoto.text()).not.toContain('Nessuna anagrafica ancora creata');
        expect(vuoto.findAll('button, a')).toHaveLength(0);
    });

    test('senza anagrafiche e con CREATE_ANAGRAFICHE cita «Nuova anagrafica», senza pulsanti', () => {
        pageState.props.meta = { current_page: 1, per_page: 25, last_page: 1, total: 0 };
        const w = monta({ anagrafiche: [] });

        const vuoto = w.get('[data-stato-vuoto]');
        expect(vuoto.text()).toContain('Nessuna anagrafica ancora creata');
        expect(vuoto.text()).toContain('Nuova anagrafica');
        expect(vuoto.findAll('button, a')).toHaveLength(0);
    });

    test('senza anagrafiche e senza CREATE_ANAGRAFICHE non mostra né il pulsante né la frase che nomina «Nuova anagrafica»', () => {
        permessiAttivi.lista = [Permission.VIEW_ANAGRAFICHE];
        pageState.props.meta = { current_page: 1, per_page: 25, last_page: 1, total: 0 };
        const w = monta({ anagrafiche: [] });

        expect(w.find('[data-azione="nuova-anagrafica"]').exists()).toBe(false);
        const vuoto = w.get('[data-stato-vuoto]');
        expect(vuoto.text()).toContain('Nessuna anagrafica ancora creata');
        expect(vuoto.text()).not.toContain('Nuova anagrafica');
        expect(vuoto.findAll('button, a')).toHaveLength(0);
    });
});

describe('AnagraficheList — «Nuova anagrafica» chiede il permesso del modulo nuovo (decisioni 137 e 138.1)', () => {
    test('con «Crea anagrafiche» e «Crea utenti», come i ruoli di serie, il pulsante c\'è e apre il modulo nuovo', () => {
        permessiAttivi.lista = [
            Permission.ACCESS_ADMIN_PANEL,
            Permission.CREATE_USERS,
            Permission.VIEW_ANAGRAFICHE,
            Permission.CREATE_ANAGRAFICHE,
        ];
        const pulsante = monta().find('[data-azione="nuova-anagrafica"]');

        expect(pulsante.exists()).toBe(true);
        expect(pulsante.attributes('href')).toBe('/admin.anagrafiche.create');
        expect(pulsante.text()).toContain('Nuova anagrafica');
    });

    test('decisione 138 — con «Crea anagrafiche» senza «Crea utenti» il pulsante c\'è', () => {
        permessiAttivi.lista = [
            Permission.ACCESS_ADMIN_PANEL,
            Permission.VIEW_ANAGRAFICHE,
            Permission.CREATE_ANAGRAFICHE,
        ];

        expect(monta().find('[data-azione="nuova-anagrafica"]').exists()).toBe(true);
    });

    test('decisione 138 — con «Crea utenti» senza «Crea anagrafiche» il pulsante non c\'è', () => {
        permessiAttivi.lista = [
            Permission.ACCESS_ADMIN_PANEL,
            Permission.VIEW_ANAGRAFICHE,
            Permission.CREATE_USERS,
        ];

        expect(monta().find('[data-azione="nuova-anagrafica"]').exists()).toBe(false);
    });

    test('decisione 138 — con «Modifica anagrafiche» senza «Crea anagrafiche» il pulsante non c\'è', () => {
        permessiAttivi.lista = [
            Permission.ACCESS_ADMIN_PANEL,
            Permission.VIEW_ANAGRAFICHE,
            Permission.EDIT_ANAGRAFICHE,
        ];

        expect(monta().find('[data-azione="nuova-anagrafica"]').exists()).toBe(false);
    });

    test('con la sola consultazione il pulsante non c\'è', () => {
        permessiAttivi.lista = [
            Permission.ACCESS_ADMIN_PANEL,
            Permission.VIEW_ANAGRAFICHE,
        ];

        expect(monta().find('[data-azione="nuova-anagrafica"]').exists()).toBe(false);
    });
});

describe('AnagraficheList — «Esporta» e «Stampa» (decisione 1466)', () => {
    test('il menu porta i filtri, la ricerca e l\'ordine di ora negli indirizzi di Excel e CSV', () => {
        const w = monta({ filters: { nome: 'ros', condominio_id: ['1', '3'], filtro: 'senza_unita', senza_unita: null }, sort: 'nome', direction: 'desc' });
        const menu = w.getComponent(MenuEsporta);
        expect(menu.props('conteggio')).toBe('184 anagrafiche');
        expect(menu.props('urlExcel')).toBe('/admin.anagrafiche.esporta-elenco?nome=ros&condominio_id=1%2C3&filtro=senza_unita&sort=nome&direction=desc&formato=xlsx');
        expect(menu.props('urlCsv')).toBe('/admin.anagrafiche.esporta-elenco?nome=ros&condominio_id=1%2C3&filtro=senza_unita&sort=nome&direction=desc&formato=csv');
        // Prima di «Nuova anagrafica», nella stessa riga.
        const riga = w.get('[data-azione="nuova-anagrafica"]').element.parentElement!;
        expect(Array.from(riga.querySelectorAll('[data-azione]')).map((e) => e.getAttribute('data-azione'))).toEqual(['esporta', 'nuova-anagrafica', 'guida']);
    });

    test('«Stampa» dal menu apre la finestra per tutto l\'elenco, con le righe della pagina', async () => {
        const w = monta({ filters: { nome: 'ros' } });
        const finestra = w.getComponent(FinestraStampaElenco);
        expect(finestra.props('open')).toBe(false);
        w.getComponent(MenuEsporta).vm.$emit('stampa');
        await flushPromises();
        expect(finestra.props('open')).toBe(true);
        expect(finestra.props('descrizione')).toBe('184 anagrafiche, con i filtri e la ricerca di ora.');
        expect(finestra.props('rigaDelFoglio')).toBe('184 anagrafiche');
        expect((finestra.props('righe') as unknown[]).length).toBe(2);
        expect(finestra.props('indirizzo')({ colonne: ['nome', 'email'], foglio: 'verticale' })).toBe(
            '/admin.anagrafiche.esporta-elenco?nome=ros&formato=pdf&colonne=nome%2Cemail&foglio=verticale',
        );
    });

    test('la barra in blocco ha Excel, CSV e Stampa delle righe scelte', async () => {
        const w = monta();
        await w.get('[data-scegli-tutti]').trigger('click');
        const azioni = w.findAll('[data-azione-blocco]').map((a) => a.attributes('data-azione-blocco'));
        expect(azioni.slice(-3)).toEqual(['excel', 'csv', 'stampa']);
        expect(azioni).not.toContain('esporta');
        expect(w.get('[data-azione-blocco="excel"]').attributes('href')).toBe('/admin.anagrafiche.esporta-in-blocco?ids=7%2C8&formato=xlsx');
        expect(w.get('[data-azione-blocco="csv"]').attributes('href')).toBe('/admin.anagrafiche.esporta-in-blocco?ids=7%2C8&formato=csv');

        await w.get('[data-azione-blocco="stampa"]').trigger('click');
        const finestra = w.getComponent(FinestraStampaElenco);
        expect(finestra.props('open')).toBe(true);
        expect(finestra.props('descrizione')).toBe('Le 2 anagrafiche scelte.');
        expect(finestra.props('rigaDelFoglio')).toBe('2 anagrafiche scelte');
        expect(finestra.props('indirizzo')({ colonne: ['nome'], foglio: 'verticale' })).toBe(
            '/admin.anagrafiche.esporta-in-blocco?ids=7%2C8&formato=pdf&colonne=nome&foglio=verticale',
        );
    });
});

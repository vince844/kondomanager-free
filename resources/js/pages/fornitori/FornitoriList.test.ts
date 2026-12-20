// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * L'elenco dei fornitori a card (decisioni 925 e 926).
 *
 * - «Nuovo fornitore» chiede «Crea anagrafiche», come «Crea fornitori» nella barra di prima (Coda 402).
 * - Le card mandano `card`, una alla volta; il secondo clic torna a «Tutti».
 * - Il menu «Filtri» e le etichette sotto la barra mandano `filtri[]`; «Azzera filtri» toglie tutto.
 * - Eliminare un fornitore con fatture non apre la conferma: apre la finestra che lo vieta e consiglia «Cessato».
 *
 * Le regole dei numeri sono nel server (`CardElencoFornitoriTest.php`): qui si guarda che cosa la pagina manda.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { ref } from 'vue';

const chiGuarda = vi.hoisted(() => ({ ruoli: [] as string[], permessi: [] as string[] }));
const tabella = vi.hoisted(() => ({ filtra: vi.fn(), vai: vi.fn(), suPaginazione: vi.fn(), precaricaFiltro: vi.fn() }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    router: { get: vi.fn(), put: vi.fn(), post: vi.fn(), delete: vi.fn(), visit: vi.fn() },
    usePage: () => ({
        url: '/admin/fornitori',
        props: {
            flash: {},
            auth: { user: { get roles() { return chiGuarda.ruoli; }, get permissions() { return chiGuarda.permessi; } } },
        },
    }),
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave, transChoice: (chiave: string) => chiave }));
vi.mock('@/composables/useTabellaServer', () => ({
    useTabellaServer: () => ({
        inCorso: ref(false),
        caricamentoVisibile: ref(false),
        filtriAttivi: () => ({}),
        righePerPagina: () => 25,
        filtroMostrato: (_chiave: string, dalServer: unknown) => dalServer,
        ...tabella,
    }),
}));
vi.mock('@/composables/useCondomini', () => ({
    useCondomini: () => ({ condomini: ref([{ label: 'Condominio Aurora', value: '16' }]), isLoading: ref(false), loadCondomini: vi.fn() }),
}));

const route = (nome: string, parametri?: Record<string, unknown>) => `/${nome}${parametri ? `/${Object.values(parametri).join('/')}` : ''}`;
(globalThis as Record<string, unknown>).route = route;

const FornitoriList = (await import('./FornitoriList.vue')).default;
const MenuEsporta = (await import('@/components/esporta/MenuEsporta.vue')).default;
const FinestraStampaElenco = (await import('@/components/esporta/FinestraStampaElenco.vue')).default;

const ANAGRAFICHE = ['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Crea anagrafiche', 'Modifica anagrafiche', 'Elimina anagrafiche'];
const CONSULTAZIONE = ['Accesso pannello amministratore', 'Visualizza anagrafiche'];

function come(ruolo: string, permessi: string[]) {
    chiGuarda.ruoli = [ruolo];
    chiGuarda.permessi = permessi;
}

beforeEach(() => {
    come('amministratore', ANAGRAFICHE);
    tabella.filtra.mockClear();
    tabella.vai.mockClear();
});

const passa = { template: '<div><slot /></div>' };

const fornitore = (id: string, ragione_sociale: string, extra: Record<string, unknown> = {}) => ({
    id, ragione_sociale, stato: 'attivo', certificazione_iso: false, soggetto_ritenuta: false, referenti: [], referenti_ruoli: [],
    fatture_count: 0, fatture_da_pagare: 0, ...extra,
});

function monta(props: Record<string, unknown> = {}) {
    return mount(FornitoriList as never, {
        props: {
            fornitori: [fornitore('9', 'Mario Rossi Impianti s.r.l', { fatture_count: 11 }), fornitore('12', 'Pulizie Etna', { fatture_count: 0 })],
            meta: { current_page: 1, per_page: 25, last_page: 1, total: 2 },
            categorie: [{ id: 3, name: 'Idraulico' }],
            filters: {},
            conteggi_card: { tutti: 18, da_pagare: 11, senza_iban: 17, con_ritenuta: 4 },
            conteggi_filtri: { senza_categoria: 16, stato_attivo: 18, stato_cessato: 0 },
            fornitori_per_condominio: { 16: 1 },
            ...props,
        } as never,
        global: {
            mocks: { route },
            stubs: {
                AppLayout: passa,
                Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
                Popover: passa, PopoverTrigger: passa, PopoverContent: passa,
                MenuFiltroSelect: true,
                BarraPaginazioneElenco: true,
                GuidaFornitoriStudio: true,
                CassettoReferentiFornitore: true,
                ConfirmDialog: { props: ['modelValue', 'title'], template: '<div v-if="modelValue" data-conferma>{{ title }}</div>' },
                AlertDialog: { props: ['open'], template: '<div v-if="open"><slot /></div>' },
                AlertDialogContent: { template: '<div data-eliminazione-bloccata><slot /></div>' },
                AlertDialogHeader: passa, AlertDialogFooter: passa, AlertDialogTitle: passa, AlertDialogDescription: passa,
                AlertDialogCancel: { template: '<button><slot /></button>' },
                CardFornitoreStudio: {
                    props: ['fornitore'],
                    emits: ['elimina', 'referenti'],
                    template: '<div :data-card="fornitore.id"><button data-elimina @click="$emit(\'elimina\', fornitore)">elimina</button></div>',
                },
            },
        },
    });
}

describe('Elenco dei fornitori — «Nuovo fornitore» chiede «Crea anagrafiche»', () => {
    test('con «Crea anagrafiche» il comando c\'è e porta al modulo', () => {
        expect(monta().find('[data-azione="nuovo-fornitore"]').attributes('href')).toBe('/admin.fornitori.create');
    });

    test('con la sola consultazione non c\'è; «Categorie» e «Guida» restano', () => {
        come('Su misura', CONSULTAZIONE);
        const pagina = monta();
        expect(pagina.find('[data-azione="nuovo-fornitore"]').exists()).toBe(false);
        expect(pagina.find('[data-azione="categorie"]').attributes('href')).toBe('/admin.categorie-fornitore.index');
        expect(pagina.find('[data-azione="guida"]').exists()).toBe(true);
    });
});

describe('Elenco dei fornitori — le 4 card (decisione 926)', () => {
    test('mostrano i numeri del server', () => {
        const testi = monta().findAll('[data-card-filtro]').map((c) => c.text().replace(/\s+/g, ''));
        expect(testi).toEqual(['Tutti18', 'Dapagare11', 'SenzaIBAN17', 'Conritenuta4']);
    });

    test('un clic manda la card, il secondo sulla stessa torna a «Tutti»', async () => {
        await monta().find('[data-card-filtro="da_pagare"]').trigger('click');
        expect(tabella.filtra).toHaveBeenLastCalledWith({ card: 'da_pagare' });

        await monta({ filters: { card: 'da_pagare' } }).find('[data-card-filtro="da_pagare"]').trigger('click');
        expect(tabella.filtra).toHaveBeenLastCalledWith({ card: null });
    });

    test('passando sopra una card la risposta si prepara, con la stessa richiesta del clic (12/12/2026)', async () => {
        tabella.precaricaFiltro.mockClear();
        const pagina = monta({ filters: { card: 'da_pagare' } });

        await pagina.find('[data-card-filtro="senza_iban"]').trigger('pointerenter');
        expect(tabella.precaricaFiltro).toHaveBeenLastCalledWith({ card: 'senza_iban' });
        await pagina.find('[data-card-filtro="da_pagare"]').trigger('focus');
        expect(tabella.precaricaFiltro).toHaveBeenLastCalledWith({ card: null });
        await pagina.find('[data-card-filtro="tutti"]').trigger('pointerenter');
        expect(tabella.precaricaFiltro).toHaveBeenLastCalledWith({ card: null });

        // Su «Tutti» già acceso non c'è niente da preparare.
        tabella.precaricaFiltro.mockClear();
        await monta().find('[data-card-filtro="tutti"]').trigger('pointerenter');
        expect(tabella.precaricaFiltro).not.toHaveBeenCalled();
    });

    test('con nessun fornitore le card non ci sono', () => {
        const pagina = monta({ fornitori: [], conteggi_card: { tutti: 0, da_pagare: 0, senza_iban: 0, con_ritenuta: 0 } });
        expect(pagina.find('[data-card-riepilogo]').exists()).toBe(false);
        expect(pagina.find('[data-stato-vuoto]').text()).toContain('Nessun fornitore ancora registrato');
    });
});

describe('Elenco dei fornitori — il menu «Filtri» e le etichette', () => {
    test('una voce del menu manda `filtri`, nell\'ordine dei gruppi', async () => {
        const pagina = monta({ filters: { filtri: ['stato_cessato'] } });
        await pagina.find('[data-voce-filtro="senza_categoria"]').trigger('click');
        expect(tabella.filtra).toHaveBeenLastCalledWith({ filtri: ['senza_categoria', 'stato_cessato'] });
    });

    test('il numero accanto alla voce è quello del server', () => {
        expect(monta().find('[data-voce-filtro="senza_categoria"]').text()).toContain('16');
    });

    test('le voci accese diventano etichette; lo stato si legge «Stato: cessati»', () => {
        const etichette = monta({ filters: { filtri: ['senza_categoria', 'stato_cessato'] } })
            .findAll('[data-chip-voce]')
            .map((c) => c.text().trim());
        expect(etichette).toEqual(['Senza categoria', 'Stato: cessati']);
    });

    test('«Azzera filtri» toglie ricerca, card, categorie, condomini e voci', async () => {
        const pagina = monta({ filters: { ragione_sociale: 'rossi', card: 'senza_iban', categoria_id: ['3'], condominio_id: ['16'], filtri: ['forfetari'] } });
        expect(pagina.find('[data-chip-filtri]').text()).toContain('Idraulico');
        expect(pagina.find('[data-chip-filtri]').text()).toContain('Condominio Aurora');
        await pagina.find('[data-azione="azzera-filtri"]').trigger('click');
        expect(tabella.filtra).toHaveBeenLastCalledWith({ ragione_sociale: null, categoria_id: null, condominio_id: null, filtri: null, card: null });
    });
});

describe('Elenco dei fornitori — eliminare', () => {
    test('senza fatture si apre la conferma', async () => {
        const pagina = monta();
        await pagina.find('[data-card="12"] [data-elimina]').trigger('click');
        expect(pagina.find('[data-conferma]').text()).toBe('Eliminare «Pulizie Etna»?');
        expect(pagina.find('[data-eliminazione-bloccata]').exists()).toBe(false);
    });

    test('con fatture registrate si apre la finestra che lo vieta, senza «Elimina», e consiglia «Cessato»', async () => {
        const pagina = monta();
        await pagina.find('[data-card="9"] [data-elimina]').trigger('click');
        const blocco = pagina.find('[data-eliminazione-bloccata]');
        expect(blocco.text()).toContain('Non si può: ha 11 fatture registrate.');
        expect(blocco.text()).toContain('mettilo «Cessato»');
        expect(blocco.findAll('button').map((b) => b.text().trim())).toEqual(['Annulla']);
        expect(pagina.find('[data-conferma]').exists()).toBe(false);
    });
});

describe('FornitoriList — «Esporta» e «Stampa» (decisione 1466)', () => {
    test('il menu porta i filtri di ora; dalla barra in blocco «Stampa» apre la finestra per i fornitori scelti', async () => {
        const w = monta({ filters: { ragione_sociale: 'ros', categoria_id: '3', filtri: ['senza_categoria'] }, sort: 'ragione_sociale', direction: 'desc' });
        const menu = w.getComponent(MenuEsporta);
        expect(menu.props('conteggio')).toBe('2 fornitori');
        expect(menu.props('urlExcel')).toBe('/admin.fornitori.esporta-elenco/ros/3/senza_categoria/ragione_sociale/desc/xlsx');
        expect(menu.props('urlCsv')).toBe('/admin.fornitori.esporta-elenco/ros/3/senza_categoria/ragione_sociale/desc/csv');

        await w.get('[data-scegli-tutti]').trigger('click');
        expect(w.get('[data-azione-blocco="excel"]').attributes('href')).toBe('/admin.fornitori.esporta-in-blocco/9,12/xlsx');
        await w.get('[data-azione-blocco="stampa"]').trigger('click');
        const finestra = w.getComponent(FinestraStampaElenco);
        expect(finestra.props('open')).toBe(true);
        expect(finestra.props('descrizione')).toBe('I 2 fornitori scelti.');
    });
});

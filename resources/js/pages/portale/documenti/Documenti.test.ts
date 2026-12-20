// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { router } from '@inertiajs/core';
import type { DocumentoDelPortale, PaginaCartellaDocumenti, PaginaDocumenti } from '@/types/portale';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) =>
        valori ? `${chiave} ${JSON.stringify(valori)}` : chiave,
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) =>
        `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { name: 'Head', props: ['title'], template: '<div data-head :data-titolo="title" />' },
    Link: { name: 'Link', props: ['href'], template: '<a data-link :href="href"><slot /></a>' },
    usePage: () => ({
        props: {
            auth: { user: { id: 1, name: 'Mario Rossi', email: 'mario.rossi@example.it', roles: ['utente'], permissions: [] } },
            errors: {},
        },
        url: '/user/categorie-documenti',
    }),
}));

vi.mock('@/layouts/PortaleLayout.vue', () => ({
    default: { name: 'PortaleLayout', props: ['conteggi', 'nomePalazzo'], template: '<div data-layout><slot /></div>' },
}));

vi.mock('@/components/portale/documenti/GuidaDeiDocumenti.vue', () => ({
    default: { name: 'GuidaDeiDocumenti', props: ['open'], emits: ['update:open'], template: '<div data-guida-finta :data-aperta="String(open)" />' },
}));

vi.mock('vue-select', () => ({
    default: {
        name: 'VSelect',
        props: ['modelValue', 'options', 'label', 'reduce', 'searchable', 'clearable', 'filterable', 'placeholder', 'getOptionLabel', 'appendToBody'],
        emits: ['update:modelValue', 'option:selected'],
        template: '<div class="v-select-finto" />',
    },
}));

import Cartella from '@/pages/portale/documenti/Cartella.vue';
import Documenti from '@/pages/portale/documenti/Documenti.vue';

const DOC_NUOVO: DocumentoDelPortale = {
    id: 990981,
    nome: 'Regolamento di condominio.pdf',
    descrizione: "Approvato dall'assemblea del 20/03/2026.",
    tipo: 'pdf',
    peso: 1258291,
    caricato_il: '2026-11-20',
    nuovo: true,
    cartella_id: 993601,
    cartella_nome: 'Regolamenti',
    scarica_url: '/user/documenti/990981/download',
};

const DOC_FOGLIO: DocumentoDelPortale = {
    id: 990982,
    nome: 'Tabelle millesimali.xlsx',
    descrizione: 'Proprietà, scale, ascensore, riscaldamento.',
    tipo: 'foglio',
    peso: 86016,
    caricato_il: '2025-04-14',
    nuovo: false,
    cartella_id: 993601,
    cartella_nome: 'Regolamenti',
    scarica_url: '/user/documenti/990982/download',
};

function propsDocumenti(override: Partial<PaginaDocumenti> = {}): PaginaDocumenti {
    return {
        palazzi: [
            {
                id: 6,
                nome: 'Condominio Via Roma 12',
                qualifica: 'Proprietario',
                disponibile: true,
                motivo: null,
                riepilogo: null,
            },
        ],
        scelto: 6,
        palazzo: 'Condominio Via Roma 12',
        cerca: '',
        totale_documenti: 2,
        nuovi: [DOC_NUOVO],
        cartelle: [
            {
                id: 993601,
                nome: 'Regolamenti',
                descrizione: 'Il regolamento e le tabelle millesimali.',
                documenti: 2,
                nuovi: 1,
                href: '/user/categorie-documenti/993601',
            },
        ],
        risultati: [],
        conteggi_menu: { assemblee: 1, documenti: 1 },
        ...override,
    };
}

describe('Documenti.vue e Cartella.vue', () => {
    beforeEach(() => {
        (globalThis as Record<string, unknown>).route = (nome: string, id?: number) =>
            id ? `/${nome}/${id}` : `/${nome}`;
        vi.spyOn(router, 'get').mockImplementation(() => undefined as never);
    });

    afterEach(() => {
        vi.restoreAllMocks();
    });

    test('Documenti.vue mostra Nuovi come download diretto, griglia cartelle e guida', async () => {
        const wrapper = mount(Documenti, { props: propsDocumenti() });

        const nuovoLink = wrapper.find('a[data-documento-nuovo="990981"]');
        expect(nuovoLink.exists()).toBe(true);
        expect(nuovoLink.attributes('data-link')).toBeUndefined();
        expect(nuovoLink.attributes('href')).toBe('/user/documenti/990981/download');

        expect(wrapper.find('[data-cartella="993601"]').attributes('href')).toBe('/user/categorie-documenti/993601');

        await wrapper.find('[data-azione="guida"]').trigger('click');
        expect(wrapper.find('[data-guida-finta]').attributes('data-aperta')).toBe('true');
    });

    test('Documenti.vue senza titolo visibile, le cartelle come piccole schede in un\'unica scheda accanto ai nuovi (1535)', () => {
        const wrapper = mount(Documenti, { props: propsDocumenti() });

        // Il titolo e il numero restano per la sintesi vocale; in alto si vedono la ricerca e «Guida».
        const testa = wrapper.find('[data-riga="intestazione"]');
        expect(testa.find('.sr-only h1').text()).toBe('portale.documenti.titolo');
        expect(testa.find('.sr-only [data-campo="quanti"]').text()).toBe('portale.documenti.quanti_documenti#2');
        expect(testa.find('[data-campo="cerca"]').exists()).toBe(true);
        expect(wrapper.find('[data-riquadro="archivio"]').exists()).toBe(false);

        // Un'unica scheda «Le cartelle», col numero delle cartelle nel badge.
        const scheda = wrapper.find('[data-riga="cartelle"]');
        expect(scheda.find('h2').text()).toBe('portale.documenti.cartelle_titolo');
        expect(scheda.find('[data-campo="quante-cartelle"] .sr-only').text()).toMatch(/^portale\.documenti\.quante_cartelle#\d+$/);
        expect(scheda.findAll('[data-elenco="cartelle"] [data-cartella]').length).toBeGreaterThan(0);

        const cartella = scheda.find('[data-cartella="993601"]');
        expect(cartella.element.tagName).toBe('A');
        expect(cartella.find('[data-campo="titolo"]').text()).toBe('Regolamenti');
        // Forma A (decisione 1538): il nome su una riga con i puntini, intero al passaggio del mouse.
        expect(cartella.attributes('title')).toBe('Regolamenti');
        expect(cartella.find('[data-campo="titolo"]').classes()).toContain('truncate');
        expect(cartella.find('[data-campo="badge"]').text()).toBe('portale.documenti.quanti_nuovi#1');
        expect(cartella.find('[data-campo="descrizione"]').text()).toBe('Il regolamento e le tabelle millesimali.');
        expect(cartella.find('[data-campo="quanti"]').text()).toBe('portale.documenti.quanti_documenti#2');

        const nuovo = wrapper.find('[data-documento-nuovo="990981"]');
        expect(nuovo.find('[data-campo="badge"]').text()).toBe('portale.documenti.tipi.pdf · 1,2 MB');
        expect(nuovo.find('[data-campo="dettagli"]').text()).toBe('Regolamenti · 20/11/2026');
    });

    test('Documenti.vue: con più palazzi il menu del palazzo, come nella Casa; il cambio visita la pagina dei documenti del palazzo', () => {
        const due = propsDocumenti({
            palazzi: [
                { id: 6, nome: 'Condominio Via Roma 12', qualifica: 'Proprietario', disponibile: true, motivo: null, riepilogo: null },
                { id: 7, nome: 'Condominio delle Magnolie', qualifica: 'Inquilino', disponibile: true, motivo: null, riepilogo: null },
            ],
        });
        const wrapper = mount(Documenti, { props: due });
        const menu = wrapper.findComponent({ name: 'MenuDelPalazzo' });

        expect(menu.props('scelto')).toBe(6);
        menu.vm.$emit('scelto', 7);
        expect(vi.mocked(router.get).mock.calls[0][0]).toBe('/user.categorie-documenti.index');
        expect(vi.mocked(router.get).mock.calls[0][1]).toEqual({ condominio: 7 });
        expect(mount(Documenti, { props: propsDocumenti() }).findComponent({ name: 'MenuDelPalazzo' }).exists()).toBe(false);
    });

    test('Documenti.vue mostra risultati di ricerca con colonna cartella e vuoto pulito', () => {
        const conRisultati = mount(Documenti, {
            props: propsDocumenti({ cerca: 'regolamento', risultati: [DOC_NUOVO] }),
        });
        expect(conRisultati.find('[data-riga="risultati"]').exists()).toBe(true);
        expect(conRisultati.find('[data-campo="cartella"]').text()).toBe('Regolamenti');

        const vuoto = mount(Documenti, {
            props: propsDocumenti({
                totale_documenti: 0,
                nuovi: [],
                cartelle: [],
            }),
        });
        expect(vuoto.find('[data-vuoto]').exists()).toBe(true);
        expect(vuoto.find('a[href="/user/categorie-documenti?condominio=2"]').exists()).toBe(false);
    });

    test('Cartella.vue con la testata 2a, come la comunicazione: il ritorno in alto, nella scheda il nome, il numero, la ricerca; una scheda per documento (1535)', () => {
        const wrapper = mount(Cartella, { props: propsCartella() });

        expect(wrapper.find('[data-riga="intestazione"] [data-azione="torna-documenti"]').attributes('href')).toBe('/user/categorie-documenti?condominio=6');
        const testata = wrapper.find('[data-riga="testata"]');
        expect(testata.find('h1[data-campo="titolo"]').text()).toBe('Regolamenti');
        expect(testata.find('[data-campo="descrizione"]').text()).toBe('Il regolamento e le tabelle millesimali.');
        expect(testata.find('[data-campo="quanti"] .sr-only').text()).toBe('portale.documenti.quanti_documenti#2');
        expect(testata.find('[data-campo="quanti"]').text()).toContain('portale.documenti.parola_documenti#2');
        // La ricerca e l'ordine dentro la stessa scheda, sotto la riga.
        expect(testata.find('[data-barra]').classes()).toContain('border-t');
        expect(testata.find('[data-barra]').classes()).not.toContain('shadow-2xs');
        expect(wrapper.findAll('[data-documento]')).toHaveLength(2);

        const scheda = wrapper.find('[data-documento="990981"]');
        expect(scheda.attributes('data-scheda')).toBeDefined();
        expect(scheda.find('a[data-campo="titolo"]').attributes('href')).toBe('/user/documenti/990981/download');
        expect(scheda.find('a[data-campo="titolo"]').attributes('data-link')).toBeUndefined();
        expect(scheda.find('[data-campo="testo"]').text()).toBe("Approvato dall'assemblea del 20/03/2026.");
        expect(scheda.find('[data-badge="nuovo"]').text()).toBe('portale.documenti.nuovo_badge');
        expect(scheda.find('[data-badge="tipo"]').text()).toBe('portale.documenti.tipi.pdf');
        expect(scheda.find('[data-campo="caricato"]').text()).toBe('portale.documenti.caricato_il {"giorno":"20/11/2026"}');
        expect(scheda.find('[data-campo="peso"]').text()).toBe('1,2 MB');
        expect(scheda.find('[data-campo="cartella"]').exists()).toBe(false);

        const scarica = scheda.find('a[data-azione="scarica"]');
        expect(scarica.attributes('data-link')).toBeUndefined();
        expect(scarica.attributes('href')).toBe('/user/documenti/990981/download');
        expect(wrapper.find('[data-documento="990982"] [data-badge="nuovo"]').exists()).toBe(false);
        expect(wrapper.find('[data-documento="990982"] [data-badge="tipo"]').text()).toBe('portale.documenti.tipi.foglio');
    });

    test('tappa 16: «Carica documento» in alto, nero come «Nuova» della bacheca, prima di «Guida», solo con carica_href', () => {
        expect(mount(Documenti, { props: propsDocumenti() }).find('[data-azione="carica"]').exists()).toBe(false);

        const wrapper = mount(Documenti, { props: propsDocumenti({ carica_href: '/user/documenti/create' }) });
        const carica = wrapper.find('[data-azione="carica"]');
        expect(carica.attributes('data-link')).toBeDefined();
        expect(carica.attributes('href')).toBe('/user/documenti/create');
        expect(carica.text()).toBe('portale.documenti.azioni.carica');
        expect(carica.classes()).toEqual(expect.arrayContaining(['bg-neutral-950', 'sm:h-[30px]']));
        const guida = wrapper.find('[data-azione="guida"]').element;
        expect(Boolean(carica.element.compareDocumentPosition(guida) & Node.DOCUMENT_POSITION_FOLLOWING)).toBe(true);
    });

    test('tappa 16: nella cartella «Carica documento» in alto con la cartella, e «Modifica» nel piede del documento che il server manda con modifica_href', () => {
        const senza = mount(Cartella, { props: propsCartella() });
        expect(senza.find('[data-azione="carica"]').exists()).toBe(false);
        expect(senza.find('[data-azione="modifica"]').exists()).toBe(false);

        const wrapper = mount(Cartella, {
            props: propsCartella({
                carica_href: '/user/documenti/create?categoria=993601',
                documenti: [{ ...DOC_NUOVO, modifica_href: '/user/documenti/990981/edit' }, DOC_FOGLIO],
            }),
        });
        const carica = wrapper.find('[data-riga="intestazione"] [data-azione="carica"]');
        expect(carica.attributes('href')).toBe('/user/documenti/create?categoria=993601');
        expect(carica.text()).toBe('portale.documenti.azioni.carica');

        const modifica = wrapper.find('[data-documento="990981"] [data-azione="modifica"]');
        expect(modifica.attributes('data-link')).toBeDefined();
        expect(modifica.attributes('href')).toBe('/user/documenti/990981/edit');
        expect(modifica.text()).toBe('portale.documenti.azioni.modifica');
        expect(wrapper.find('[data-documento="990982"] [data-azione="modifica"]').exists()).toBe(false);
    });

    test('il tuo documento che aspetta lo studio ha per primo «Da approvare», grigio con il pallino come nella Coda 389; «Bozza» se è approvato e non pubblicato (19/12/2026)', () => {
        const inAttesa: DocumentoDelPortale = { ...DOC_NUOVO, nuovo: false, stato: 'da_approvare' };
        const inBozza: DocumentoDelPortale = { ...DOC_FOGLIO, stato: 'bozza' };

        // Nella cartella, e nella ricerca, la scheda: lo stato prima del tipo, niente «Nuovo»; il file si scarica.
        const cartella = mount(Cartella, { props: propsCartella({ documenti: [inAttesa, inBozza] }) });
        const scheda = cartella.find('[data-documento="990981"]');
        const badge = scheda.findAll('[data-badge]');
        expect(badge.map((b) => b.attributes('data-badge'))).toEqual(['stato', 'tipo']);
        expect(badge[0].text()).toBe('portale.documenti.in_attesa');
        expect(badge[0].find('[class*="bg-slate-400"]').exists()).toBe(true);
        expect(scheda.find('a[data-azione="scarica"]').attributes('href')).toBe('/user/documenti/990981/download');
        expect(cartella.find('[data-documento="990982"] [data-badge="stato"]').text()).toBe('portale.documenti.in_attesa');

        const ricerca = mount(Documenti, { props: propsDocumenti({ cerca: 'regolamento', risultati: [inAttesa] }) });
        expect(ricerca.find('[data-riga="risultati"] [data-badge="stato"]').text()).toBe('portale.documenti.in_attesa');

        // Fra i «Nuovi» la riga ha un badge solo: lo stato al posto del tipo.
        const pagina = mount(Documenti, { props: propsDocumenti({ nuovi: [inAttesa] }) });
        const riga = pagina.find('[data-documento-nuovo="990981"]');
        expect(riga.find('[data-campo="badge"]').text()).toBe('portale.documenti.in_attesa');
        expect(riga.attributes('href')).toBe('/user/documenti/990981/download');

        // Un documento uscito non ha il segno.
        expect(mount(Cartella, { props: propsCartella() }).find('[data-badge="stato"]').exists()).toBe(false);
    });

    test('Cartella.vue: l\'ordine si sceglie nella pagina, dal più recente di serie, poi dal più vecchio o per nome, senza chiedere al server', async () => {
        const terzo: DocumentoDelPortale = { ...DOC_FOGLIO, id: 990983, nome: 'Assicurazione 2026.pdf', caricato_il: '2026-01-10', tipo: 'pdf' };
        const wrapper = mount(Cartella, { props: propsCartella({ documenti: [DOC_FOGLIO, terzo, DOC_NUOVO] }) });
        const ordine = () => wrapper.findAll('[data-documento]').map((d) => Number(d.attributes('data-documento')));
        const barra = wrapper.findComponent({ name: 'BarraDellElenco' });

        expect(ordine()).toEqual([990981, 990983, 990982]);
        barra.vm.$emit('update:ordine', 'vecchi');
        await wrapper.vm.$nextTick();
        expect(ordine()).toEqual([990982, 990983, 990981]);
        barra.vm.$emit('update:ordine', 'nome');
        await wrapper.vm.$nextTick();
        expect(ordine()).toEqual([990983, 990981, 990982]);
        expect(router.get).not.toHaveBeenCalled();
    });
});

function propsCartella(override: Partial<PaginaCartellaDocumenti> = {}): PaginaCartellaDocumenti {
    return {
        palazzo: 'Condominio Via Roma 12',
        cartella: {
            id: 993601,
            nome: 'Regolamenti',
            descrizione: 'Il regolamento e le tabelle millesimali.',
        },
        cerca: '',
        documenti: [DOC_NUOVO, DOC_FOGLIO],
        documenti_href: '/user/categorie-documenti?condominio=6',
        conteggi_menu: { assemblee: 1, documenti: 1 },
        ...override,
    };
}

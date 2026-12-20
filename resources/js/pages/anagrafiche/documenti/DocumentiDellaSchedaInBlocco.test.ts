// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Le caselle e lo scaricamento nelle linguette «Documenti» della persona e del fornitore (decisione 1006), come
 * nell'archivio:
 *
 * - ogni card ha la casella, e accanto alla ricerca c'è quella di tutti; con qualcosa di scelto la barra delle azioni
 *   prende il posto della ricerca;
 * - persona: «Scarica ZIP», «Pubblica» se almeno uno non è pubblicato, «Nascondi» se almeno uno lo è, «Elimina» con la
 *   conferma; fornitore: «Scarica ZIP» ed «Elimina», niente «Pubblica»;
 * - con la sola consultazione restano la casella e «Scarica ZIP»;
 * - il nome del documento della persona scarica il file dalla rotta della persona, e «Scarica» è la prima voce del menu.
 *
 * Le rotte sono finte: `route()` restituisce il nome e i parametri, così si vede quale rotta parte e con che cosa.
 */
import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

const chiGuarda = vi.hoisted(() => ({ permessi: [] as string[] }));
const posta = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { get: vi.fn(), delete: vi.fn(), put: vi.fn(), post: posta },
    usePage: () => ({
        url: '/admin/anagrafiche/7/documenti',
        props: { flash: {}, auth: { user: { roles: ['Su misura'], get permissions() { return chiGuarda.permessi; } } } },
    }),
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave, transChoice: (chiave: string) => chiave }));

const route = (nome: string, parametri?: Record<string, unknown>) => `/${nome}${parametri ? `?${JSON.stringify(parametri)}` : ''}`;
(globalThis as Record<string, unknown>).route = route;

const DocumentiPersona = (await import('./DocumentiList.vue')).default;
const DocumentiFornitore = (await import('../../fornitori/documenti/DocumentiList.vue')).default;

const CONSULTA = ['Accesso pannello amministratore', 'Visualizza anagrafiche'];
const MODIFICA = [...CONSULTA, 'Modifica anagrafiche'];

const passa = { template: '<div><slot /></div>' };
const stubs = {
    AppLayout: passa, AnagraficaLayout: passa, FornitoreLayout: passa, TestaSchedaAnagrafica: true, TestaSchedaFornitore: true,
    GuidaAnagraficheStudio: true, GuidaSchedaFornitore: true, BarraPaginazioneElenco: true, Alert: true,
    ConfirmDialog: { props: ['modelValue', 'title'], emits: ['confirm'], template: '<div v-if="modelValue" data-conferma>{{ title }}<button data-conferma-si @click="$emit(\'confirm\')" /></div>' },
    DropdownMenu: passa, DropdownMenuTrigger: passa, DropdownMenuContent: passa, DropdownMenuSeparator: true,
    DropdownMenuItem: { emits: ['select'], template: '<div class="voce" @click="$emit(\'select\')"><slot /></div>' },
};

const meta = { current_page: 1, last_page: 1, per_page: 10, total: 2 };

function persona() {
    return mount(DocumentiPersona as never, {
        props: {
            anagrafica: { id: 7, nome: 'Ada Conti' },
            documenti: [
                { id: 11, name: 'Carta', mime_type: 'PDF', is_published: true, is_approved: true },
                { id: 12, name: 'Delega', mime_type: 'PDF', is_published: false, is_approved: true },
            ],
            meta,
            limiteFile: '20 MB',
        },
        global: { mocks: { route }, stubs },
    });
}

function fornitore() {
    return mount(DocumentiFornitore as never, {
        props: {
            fornitore: { id: 9, ragione_sociale: 'Bianchi Marco', stato: 'attivo' },
            documenti: [
                { id: 31, name: 'DURC 2026', is_published: true, is_approved: true },
                { id: 32, name: 'Polizza RC', is_published: false, is_approved: true },
            ],
            meta,
        },
        global: { mocks: { route }, stubs },
    });
}

const azioni = (w: ReturnType<typeof persona>) => w.findAll('[data-azione-blocco]').map((a) => a.attributes('data-azione-blocco'));

beforeEach(() => {
    chiGuarda.permessi = MODIFICA;
    posta.mockReset();
});

describe('Documenti della persona — le caselle e la barra delle azioni', () => {
    test('ogni card ha la casella; scelta una, la barra prende il posto della ricerca', async () => {
        const w = persona();
        expect(w.findAll('[data-documento-card] [data-scegli]').length).toBeGreaterThanOrEqual(2);
        expect(w.find('[data-scegli-tutti]').exists()).toBe(true);
        expect(w.find('[data-barra-blocco]').exists()).toBe(false);

        await w.get('[data-documento-card="12"] [data-scegli]').trigger('click');

        expect(w.find('[data-barra-blocco]').exists()).toBe(true);
        expect(w.find('[data-campo="cerca-documenti"]').exists()).toBe(false);
        expect(w.get('[data-quanti-scelti]').text()).toBe('1 selezionato');
    });

    test('«Pubblica» se almeno uno non è pubblicato, «Nascondi» se almeno uno lo è; lo ZIP porta gli id scelti', async () => {
        const w = persona();
        await w.get('[data-documento-card="12"] [data-scegli]').trigger('click');
        expect(azioni(w)).toEqual(['zip', 'pubblica', 'elimina']);

        await w.get('[data-scegli-tutti]').trigger('click'); // con qualcosa di scelto toglie la selezione
        await w.get('[data-scegli-tutti]').trigger('click'); // vuota sceglie tutti
        expect(azioni(w)).toEqual(['zip', 'pubblica', 'nascondi', 'elimina']);
        expect(w.get('[data-azione-blocco="zip"]').attributes('href')).toBe(
            `/admin.anagrafiche.documenti.zip-in-blocco?${JSON.stringify({ anagrafica: 7, ids: [11, 12] })}`,
        );
    });

    test('«Pubblica» e «Nascondi» mandano gli id scelti alla rotta della persona', async () => {
        const w = persona();
        await w.get('[data-scegli-tutti]').trigger('click');

        await w.get('[data-azione-blocco="pubblica"]').trigger('click');
        expect(posta).toHaveBeenLastCalledWith(
            `/admin.anagrafiche.documenti.pubblica-in-blocco?${JSON.stringify({ anagrafica: 7 })}`,
            { ids: [11, 12] },
            expect.objectContaining({ only: ['documenti', 'meta', 'flash'] }),
        );
    });

    test('«Elimina» chiede conferma, poi manda gli id scelti', async () => {
        const w = persona();
        await w.get('[data-documento-card="11"] [data-scegli]').trigger('click');

        await w.get('[data-azione-blocco="elimina"]').trigger('click');
        expect(posta).not.toHaveBeenCalled();
        expect(w.get('[data-conferma]').text()).toContain('Eliminare 1 documento?');

        await w.get('[data-conferma-si]').trigger('click');
        expect(posta).toHaveBeenCalledWith(
            `/admin.anagrafiche.documenti.elimina-in-blocco?${JSON.stringify({ anagrafica: 7 })}`,
            { ids: [11] },
            expect.anything(),
        );
    });

    test('con la sola consultazione restano la casella e «Scarica ZIP»', async () => {
        chiGuarda.permessi = CONSULTA;
        const w = persona();
        await w.get('[data-scegli-tutti]').trigger('click');

        expect(azioni(w)).toEqual(['zip']);
    });

    test('il nome scarica il file dalla rotta della persona, e «Scarica» è la prima voce del menu', () => {
        const w = persona();
        const card = w.get('[data-documento-card="11"]');
        const atteso = `/admin.anagrafiche.documenti.download?${JSON.stringify({ anagrafica: 7, documento: 11 })}`;

        expect(card.get('[data-azione="scarica-documento"]').attributes('href')).toBe(atteso);
        expect(card.get('[data-azione-menu="scarica"]').attributes('href')).toBe(atteso);
        expect(card.findAll('.voce')[0].text()).toBe('Scarica');
    });
});

describe('Documenti del fornitore — le caselle e la barra delle azioni', () => {
    test('«Scarica ZIP» ed «Elimina», niente «Pubblica»', async () => {
        const w = fornitore();
        await w.get('[data-scegli-tutti]').trigger('click');

        expect(azioni(w)).toEqual(['zip', 'elimina']);
        expect(w.get('[data-azione-blocco="zip"]').attributes('href')).toBe(
            `/admin.fornitori.documenti.zip-in-blocco?${JSON.stringify({ fornitore: 9, ids: [31, 32] })}`,
        );

        await w.get('[data-azione-blocco="elimina"]').trigger('click');
        await w.get('[data-conferma-si]').trigger('click');
        expect(posta).toHaveBeenCalledWith(
            `/admin.fornitori.documenti.elimina-in-blocco?${JSON.stringify({ fornitore: 9 })}`,
            { ids: [31, 32] },
            expect.anything(),
        );
    });

    test('con la sola consultazione resta «Scarica ZIP»', async () => {
        chiGuarda.permessi = CONSULTA;
        const w = fornitore();
        await w.get('[data-documento-card="31"] [data-scegli]').trigger('click');

        expect(azioni(w)).toEqual(['zip']);
    });
});

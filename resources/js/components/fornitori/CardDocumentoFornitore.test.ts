// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La scheda «Documenti» del fornitore: scaricare e approvare un documento passano dalle rotte del fornitore.
 *
 * Le rotte dell'archivio (`admin.documenti.download`, `admin.documenti.toggle-approval`) lavorano solo sui documenti
 * dell'archivio, quelli senza un proprietario. Il nome del documento scarica il file da
 * `admin.fornitori.documenti.download`, con il fornitore e il documento; «Approva» e «Togli l'approvazione» nel menu «…»
 * chiamano `admin.fornitori.documenti.toggle-approval`, e ci sono con «Modifica anagrafiche» (la sua rotta,
 * `FornitorePolicy::update`) e «Approva documenti archivio», il permesso dell'interruttore. I ruoli di serie che aprono la
 * scheda li hanno tutti e due. Dalla decisione 947 il documento è una card (`CardDocumentoFornitore.vue`), senza
 * «Pubblicato». La descrizione: una riga al computer, due al telefono; tagliata, apre il cassetto con il testo intero (decisione 1449).
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import CassettoTestoIntero from '@/components/CassettoTestoIntero.vue';
import DescrizioneTagliata from '@/components/DescrizioneTagliata.vue';
import { simulaLeMisure } from '@/components/testoTagliatoDiProva';

const inertia = vi.hoisted(() => ({ put: vi.fn() }));
const chiGuarda = vi.hoisted(() => ({ permessi: [] as string[] }));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    router: { put: inertia.put, get: vi.fn(), post: vi.fn(), delete: vi.fn() },
    usePage: () => ({ props: { auth: { user: { roles: ['collaboratore'], get permissions() { return chiGuarda.permessi; } } } } }),
}));

const route = (nome: string, parametri: Record<string, unknown> = {}) => `/${nome}?${new URLSearchParams(parametri as Record<string, string>).toString()}`;
(globalThis as Record<string, unknown>).route = route;

const CardDocumentoFornitore = (await import('./CardDocumentoFornitore.vue')).default;

const passa = { template: '<div><slot /></div>' };
const durc = { id: 31, name: 'DURC 2026', description: 'Scade a dicembre', is_approved: true, is_published: true, file_size: 20, mime_type: 'pdf', created_at_data: '04/06/2026' };

function card(documento: Record<string, unknown> = {}) {
    return mount(CardDocumentoFornitore, {
        props: { documento: { ...durc, ...documento } as never, fornitoreId: 7 },
        global: {
            mocks: { route },
            stubs: {
                DropdownMenu: passa, DropdownMenuTrigger: passa, DropdownMenuContent: passa, DropdownMenuSeparator: true,
                DropdownMenuItem: { emits: ['select'], template: '<div class="voce" @click="$emit(\'select\')"><slot /></div>' },
                Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
            },
        },
    });
}

const voci = (w: ReturnType<typeof card>) => w.findAll('.voce').map((v) => v.text().trim());

beforeEach(() => {
    inertia.put.mockClear();
    chiGuarda.permessi = ['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Modifica anagrafiche', 'Approva documenti archivio'];
});

describe('i documenti del fornitore si scaricano e si approvano dalla scheda del fornitore', () => {
    test('il nome del documento scarica il file dalla rotta del fornitore', () => {
        const nome = card().get('[data-azione="scarica-documento"]');

        expect(nome.text()).toBe('DURC 2026');
        expect(nome.attributes('href')).toBe('/admin.fornitori.documenti.download?fornitore=7&documento=31');
    });

    test('«Togli l\'approvazione» chiama la rotta del fornitore, con il fornitore e il documento', async () => {
        const w = card();
        expect(voci(w)).toEqual(['Scarica', 'Modifica', 'Togli l’approvazione', 'Elimina']);

        await w.get('[data-azione-menu="approvazione"]').trigger('click');

        expect(inertia.put).toHaveBeenCalledTimes(1);
        expect(inertia.put.mock.calls[0][0]).toBe('/admin.fornitori.documenti.toggle-approval?fornitore=7&documento=31');
    });

    test('un documento da approvare lo dice, e il menu offre «Approva»', () => {
        const w = card({ is_approved: false });

        expect(w.find('[data-stato-documento="da-approvare"]').exists()).toBe(true);
        expect(voci(w)).toEqual(['Scarica', 'Modifica', 'Approva', 'Elimina']);
    });

    test('senza «Modifica anagrafiche» il menu non c\'è, anche con «Approva documenti archivio»; il nome scarica lo stesso', () => {
        chiGuarda.permessi = ['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Approva documenti archivio'];
        const w = card();

        expect(voci(w)).toEqual([]);
        expect(w.find('[data-azione="scarica-documento"]').exists()).toBe(true);
    });

    test('senza «Approva documenti archivio» l\'approvazione non c\'è, anche con «Modifica anagrafiche»', () => {
        chiGuarda.permessi = ['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Modifica anagrafiche'];

        expect(voci(card())).toEqual(['Scarica', 'Modifica', 'Elimina']);
    });

    test('«Pubblicato» non c\'è più: il fornitore non ha un\'area riservata (decisione 947 (3))', () => {
        expect(card().text()).not.toContain('Pubblicato');
    });
});

describe('sul telefono la striscia del documento in un cassetto «Dettagli» (11/12/2026)', () => {
    test('la striscia si vede solo sul computer; sul telefono il cassetto parte chiuso e «Dettagli» lo apre', async () => {
        const w = card();
        expect(w.get('[data-striscia]').classes()).toEqual(expect.arrayContaining(['hidden', 'md:flex']));
        const toggle = w.get('[data-cassetto-mobile-toggle]');
        expect(toggle.text()).toBe('Dettagli');
        expect(w.find('[data-cassetto-mobile-contenuto]').exists()).toBe(false);

        await toggle.trigger('click');
        expect(toggle.text()).toBe('Nascondi');
        const cassetto = w.get('[data-cassetto-mobile-contenuto]');
        expect(cassetto.classes()).toContain('md:hidden');
        expect(cassetto.findAll('[data-cassetto-voce]').map((v) => v.attributes('data-cassetto-voce'))).toEqual(['caricato', 'dimensione']);
        expect(cassetto.text()).toContain('04/06/2026');
    });

    test('sul telefono i badge vanno in fondo accanto a «Dettagli»; accanto al nome restano per il computer', () => {
        const w = card({ is_approved: false });
        const riga = w.get('[data-riga-telefono]');
        expect(riga.classes()).toContain('md:hidden');
        expect(riga.text()).toContain('pdf');
        expect(riga.text()).toContain('Da approvare');
        expect(w.get('[data-badge-tipo]').classes()).toContain('max-md:hidden');
        expect(w.get('[data-stato-documento="da-approvare"]').classes()).toContain('max-md:hidden');
    });
});

describe('la descrizione tagliata (decisione 1449)', () => {
    let rimetti: (() => void) | null = null;
    afterEach(() => {
        rimetti?.();
        rimetti = null;
    });

    test('la card è una sola per i due schermi: due righe al telefono e una al computer, con il nome del documento nella testa del cassetto', () => {
        const descrizioni = card().findAllComponents(DescrizioneTagliata);
        expect(descrizioni).toHaveLength(1);
        expect(descrizioni[0].props()).toMatchObject({ testo: 'Scade a dicembre', sottotitolo: 'DURC 2026', righe: 1, righeAlTelefono: 2 });
        expect(descrizioni[0].attributes()).toHaveProperty('data-descrizione-documento');
    });

    test('una descrizione lunga è sottolineata a puntini e apre il cassetto «Descrizione»; una corta no', async () => {
        rimetti = simulaLeMisure();
        const lunga = card({ description: 'Duis euismod, lorem in tristique pulvinar, ipsum nibh feugiat sem, a viverra lacus metus nec risus. Seconda riga del riparto.' });
        await flushPromises();
        await lunga.get('[data-apri-descrizione]').trigger('click');
        expect(lunga.getComponent(CassettoTestoIntero).props()).toMatchObject({ open: true, titolo: 'Descrizione', sottotitolo: 'DURC 2026' });

        const corta = card();
        await flushPromises();
        expect(corta.find('[data-apri-descrizione]').exists()).toBe(false);
    });
});

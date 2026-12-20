// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La card del singolo documento della persona (`CardDocumentoPersona.vue`):
 * data (`created_at_data`, mai `created_at`) e dimensione (`formatFileSize`, solo se `file_size` c'è),
 * i due stati («Pubblicato» verde, «Non pubblicato» grigio, in badge `rounded-md`),
 * e il menù «…» con «Modifica» ed «Elimina» legato al permesso «Modifica anagrafiche» (Coda 402).
 * La descrizione: una riga al computer, due al telefono; tagliata, apre il cassetto con il testo intero (decisione 1449).
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import CassettoTestoIntero from '@/components/CassettoTestoIntero.vue';
import DescrizioneTagliata from '@/components/DescrizioneTagliata.vue';
import { simulaLeMisure } from '@/components/testoTagliatoDiProva';

const chiGuarda = vi.hoisted(() => ({ ruoli: [] as string[], permessi: [] as string[] }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    usePage: () => ({
        props: {
            auth: {
                user: {
                    get roles() {
                        return chiGuarda.ruoli;
                    },
                    get permissions() {
                        return chiGuarda.permessi;
                    },
                },
            },
        },
    }),
}));

const route = (nome: string, parametri?: Record<string, unknown>) =>
    `/${nome}/${parametri?.anagrafica ?? ''}/${parametri?.documento ?? ''}`;
(globalThis as Record<string, unknown>).route = route;

const CardDocumentoPersona = (await import('./CardDocumentoPersona.vue')).default;

function monta(extra: Record<string, unknown> = {}) {
    return mount(CardDocumentoPersona, {
        props: {
            anagraficaId: 7,
            documento: {
                id: 11,
                name: "Carta d'identità",
                description: 'Documento valido fino al 2030',
                mime_type: 'PDF',
                created_at: '0 secondi fa',
                created_at_data: '02/12/2026',
                file_size: 1200000,
                is_published: true,
                is_approved: true,
                ...extra,
            } as never,
        },
        global: {
            mocks: { route },
            stubs: {
                DropdownMenu: { template: '<div data-menu><slot /></div>' },
                DropdownMenuContent: { template: '<div><slot /></div>' },
                DropdownMenuTrigger: { template: '<div><slot /></div>' },
                DropdownMenuSeparator: true,
                DropdownMenuItem: { template: '<div class="voce"><slot /></div>' },
                Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
            },
        },
    });
}

beforeEach(() => {
    chiGuarda.ruoli = ['amministratore'];
    chiGuarda.permessi = ['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Modifica anagrafiche'];
});

describe('CardDocumentoPersona — data, dimensione e contenuti', () => {
    test('mostra nome, badge del tipo, descrizione, «Caricato il» con created_at_data (mai created_at) e «Dimensione» con formatFileSize', async () => {
        const w = monta();

        expect(w.find('[data-documento-card="11"]').exists()).toBe(true);
        expect(w.text()).toContain("Carta d'identità");
        expect(w.get('[data-badge-tipo]').text()).toBe('PDF');
        expect(w.get('[data-descrizione-documento]').text()).toBe('Documento valido fino al 2030');

        const strisciaDesktop = w.get('[data-striscia-desktop]');
        expect(strisciaDesktop.text()).toContain('Caricato il');
        expect(strisciaDesktop.text()).toContain('02/12/2026');
        expect(strisciaDesktop.text()).toContain('Dimensione');
        expect(strisciaDesktop.text()).toContain('1,2 MB');
        expect(w.text()).not.toContain('0 secondi fa');

        // Sul telefono la striscia è in un cassetto chiuso: si apre con «Dettagli» (11/12/2026).
        expect(w.find('[data-striscia-mobile]').exists()).toBe(false);
        await w.get('[data-cassetto-mobile-toggle]').trigger('click');
        const strisciaMobile = w.get('[data-striscia-mobile]');
        expect(strisciaMobile.text()).toContain('Caricato il');
        expect(strisciaMobile.text()).toContain('02/12/2026');
        expect(strisciaMobile.text()).toContain('Dimensione');
        expect(strisciaMobile.text()).toContain('1,2 MB');
    });

    test('senza descrizione né file_size omette la descrizione e la voce «Dimensione»', () => {
        const w = monta({ description: null, file_size: undefined });

        expect(w.find('[data-descrizione-documento]').exists()).toBe(false);
        expect(w.get('[data-striscia-desktop]').text()).toContain('Caricato il');
        expect(w.get('[data-striscia-desktop]').text()).toContain('02/12/2026');
        expect(w.text()).not.toContain('Dimensione');
    });
});

describe('CardDocumentoPersona — sul telefono la striscia in un cassetto «Dettagli» (11/12/2026)', () => {
    test('il cassetto parte chiuso; «Dettagli» lo apre con una riga per voce e diventa «Nascondi»; i badge stanno in fondo accanto a «Dettagli»', async () => {
        const w = monta();
        const toggle = w.get('[data-cassetto-mobile-toggle]');
        expect(toggle.attributes('aria-expanded')).toBe('false');
        expect(toggle.text()).toBe('Dettagli');
        expect(toggle.element.parentElement?.textContent).toContain('Pubblicato');

        await toggle.trigger('click');
        expect(toggle.attributes('aria-expanded')).toBe('true');
        expect(toggle.text()).toBe('Nascondi');
        const voci = w.findAll('[data-cassetto-mobile-contenuto] [data-cassetto-voce]').map((v) => v.attributes('data-cassetto-voce'));
        expect(voci).toEqual(['caricato', 'dimensione']);
    });

    test('senza data né dimensione «Dettagli» non c\'è', () => {
        const w = monta({ created_at_data: null, file_size: undefined });
        expect(w.find('[data-cassetto-mobile-toggle]').exists()).toBe(false);
    });
});

describe('CardDocumentoPersona — i due stati di pubblicazione', () => {
    test('se pubblicato mostra il badge verde rounded-md «Pubblicato»', () => {
        const w = monta({ is_published: true });
        const badge = w.get('[data-stato-documento="pubblicato"]');

        expect(badge.text()).toBe('Pubblicato');
        expect(badge.classes()).toContain('rounded-md');
        expect(badge.attributes('class')).toContain('emerald');
        expect(w.find('[data-stato-documento="non-pubblicato"]').exists()).toBe(false);
    });

    test('se non pubblicato mostra il badge grigio rounded-md «Non pubblicato»', () => {
        const w = monta({ is_published: false });
        const badge = w.get('[data-stato-documento="non-pubblicato"]');

        expect(badge.text()).toBe('Non pubblicato');
        expect(badge.classes()).toContain('rounded-md');
        expect(badge.attributes('class')).toContain('bg-muted');
        expect(w.find('[data-stato-documento="pubblicato"]').exists()).toBe(false);
    });
});

describe('CardDocumentoPersona — il menù con e senza i permessi (Coda 402)', () => {
    test('con «Modifica anagrafiche» mostra il menù con «Modifica» (link alla modifica) ed «Elimina» (emette elimina)', async () => {
        const w = monta();

        expect(w.find('[data-menu]').exists()).toBe(true);
        const modifica = w.get('[data-azione-menu="modifica"]');
        expect(modifica.text()).toContain('Modifica');
        expect(modifica.attributes('href')).toBe('/admin.anagrafiche.documenti.edit/7/11');

        const elimina = w.get('[data-azione-menu="elimina"]');
        expect(elimina.text()).toContain('Elimina');
        await elimina.trigger('click');
        expect(w.emitted('elimina')).toHaveLength(1);
        expect(w.emitted('elimina')![0][0]).toMatchObject({ id: 11, name: "Carta d'identità" });
    });

    test('senza «Modifica anagrafiche» (sola consultazione) nasconde il menù e le azioni', () => {
        chiGuarda.ruoli = ['Consultazione'];
        chiGuarda.permessi = ['Accesso pannello amministratore', 'Visualizza anagrafiche'];

        const w = monta();

        expect(w.find('[data-menu]').exists()).toBe(false);
        expect(w.text()).not.toContain('Modifica');
        expect(w.text()).not.toContain('Elimina');
    });
});

describe('CardDocumentoPersona — la descrizione tagliata (decisione 1449)', () => {
    let rimetti: (() => void) | null = null;
    afterEach(() => {
        rimetti?.();
        rimetti = null;
    });

    test('una riga al computer e due al telefono, con il nome del documento nella testa del cassetto', () => {
        const w = monta();
        const [computer, telefono] = w.findAllComponents(DescrizioneTagliata);
        expect(computer.props()).toMatchObject({ testo: 'Documento valido fino al 2030', sottotitolo: "Carta d'identità", righe: 1 });
        expect(computer.attributes()).toHaveProperty('data-descrizione-documento');
        expect(computer.element.closest('.md\\:hidden')).toBeNull();
        expect(telefono.props()).toMatchObject({ testo: 'Documento valido fino al 2030', sottotitolo: "Carta d'identità", righe: 2 });
        expect(telefono.element.closest('.md\\:hidden')).not.toBeNull();
    });

    test('una descrizione lunga è sottolineata a puntini e apre il cassetto «Descrizione»; una corta no', async () => {
        rimetti = simulaLeMisure();
        const lunga = monta({ description: 'Duis euismod, lorem in tristique pulvinar, ipsum nibh feugiat sem, a viverra lacus metus nec risus. Seconda riga del riparto.' });
        await flushPromises();
        expect(lunga.findAll('[data-apri-descrizione]')).toHaveLength(2);
        await lunga.get('[data-apri-descrizione]').trigger('click');
        expect(lunga.getComponent(CassettoTestoIntero).props()).toMatchObject({ open: true, titolo: 'Descrizione', sottotitolo: "Carta d'identità" });

        const corta = monta();
        await flushPromises();
        expect(corta.find('[data-apri-descrizione]').exists()).toBe(false);
    });
});

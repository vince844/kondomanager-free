// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La card del fornitore (`CardFornitoreStudio.vue`, decisioni 925 e 926) offre solo ciò che il server accetterebbe:
 * gli stessi casi di `DataTableRowActions.test.ts` (Coda 402) e del nome del referente in `columns.ts` (decisione 138),
 * sul componente nuovo. In più: partita IVA o codice fiscale, indirizzo, «N fatture da pagare», contatti e referenti
 * (nessuno, uno con il ruolo, due o più con il cassetto).
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

const chiGuarda = vi.hoisted(() => ({ ruoli: [] as string[], permessi: [] as string[] }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    router: { get: vi.fn(), put: vi.fn(), post: vi.fn(), delete: vi.fn() },
    usePage: () => ({
        props: { auth: { user: { get roles() { return chiGuarda.ruoli; }, get permissions() { return chiGuarda.permessi; } } } },
    }),
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave, transChoice: (chiave: string) => chiave }));

const route = (nome: string, parametri?: Record<string, unknown>) => `/${nome}/${parametri?.fornitore ?? parametri?.anagrafica ?? ''}`;
(globalThis as Record<string, unknown>).route = route;

const CardFornitoreStudio = (await import('./CardFornitoreStudio.vue')).default;

const ANAGRAFICHE = ['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Crea anagrafiche', 'Modifica anagrafiche', 'Elimina anagrafiche'];
const COLLABORATORE = ['Accesso pannello amministratore', 'Crea utenti', 'Modifica utenti', 'Visualizza utenti', 'Crea anagrafiche', 'Modifica anagrafiche', 'Visualizza anagrafiche'];

function come(ruolo: string, permessi: string[]) {
    chiGuarda.ruoli = [ruolo];
    chiGuarda.permessi = permessi;
}

beforeEach(() => come('amministratore', ANAGRAFICHE));

const referente = (id: number, nome: string) => ({ id, nome, pivot: { fornitore_id: 9, anagrafica_id: id, ruolo: 'titolare', referente_principale: false } });

function monta(extra: Record<string, unknown> = {}) {
    return mount(CardFornitoreStudio, {
        props: {
            fornitore: {
                id: '9',
                ragione_sociale: 'Mario Rossi Impianti s.r.l',
                partita_iva: '01234567890',
                codice_fiscale: 'RSSMRA80A01H501U',
                indirizzo: 'Via Roma 1',
                cap: '95100',
                comune: 'Catania',
                provincia: 'CT',
                email: 'mario@example.com',
                pec: '',
                telefono: '095 643456',
                cellulare: '',
                stato: 'attivo',
                certificazione_iso: false,
                soggetto_ritenuta: false,
                categoria: { id: 3, name: 'Idraulico' },
                referenti: [],
                referenti_ruoli: [],
                fatture_count: 0,
                fatture_da_pagare: 0,
                ...extra,
            } as never,
        },
        global: {
            mocks: { route },
            stubs: {
                DropdownMenu: { template: '<div class="menu"><slot /></div>' },
                DropdownMenuContent: { template: '<div><slot /></div>' },
                DropdownMenuTrigger: { template: '<div><slot /></div>' },
                DropdownMenuSeparator: true,
                DropdownMenuItem: { template: '<div class="voce" @click="$emit(\'click\')"><slot /></div>' },
                Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
            },
        },
    });
}

/** Il testo senza spazi: fra le parti di una riga lo spazio lo fa il `gap` del contenitore, non il testo. */
const compatto = (testo: string) => testo.replace(/\s+/g, '');

/** Le voci del primo menu (la parte desktop): la mobile ripete le stesse. */
function voci(card = monta()): string {
    const menu = card.find('.menu');
    if (!menu.exists()) return '';
    return menu.findAll('.voce').map((v) => v.text().trim()).join('|');
}

describe('CardFornitoreStudio — ogni comando chiede il permesso della sua azione (Coda 402)', () => {
    test('con i permessi delle anagrafiche il menu offre «Modifica» ed «Elimina»', () => {
        const card = monta();
        expect(voci(card)).toBe('Modifica fornitore|Elimina fornitore');
        expect(card.find('[data-azione-menu="modifica"]').attributes('href')).toBe('/admin.fornitori.edit/9');
    });

    test('al collaboratore di serie il menu offre «Modifica» e non «Elimina»', () => {
        come('collaboratore', COLLABORATORE);
        expect(voci()).toBe('Modifica fornitore');
    });

    test('con «Elimina anagrafiche» senza «Modifica anagrafiche» il menu offre soltanto «Elimina»', () => {
        come('Su misura', ['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Elimina anagrafiche']);
        expect(voci()).toBe('Elimina fornitore');
    });

    test('con la sola consultazione il menu non compare', () => {
        come('Su misura', ['Accesso pannello amministratore', 'Visualizza anagrafiche']);
        const card = monta();
        expect(card.find('.menu').exists()).toBe(false);
        expect(card.findAll('.voce')).toHaveLength(0);
    });

    test('«Elimina» manda su il fornitore, non decide da sola', async () => {
        const card = monta();
        await card.find('[data-azione-menu="elimina"]').trigger('click');
        expect(card.emitted('elimina')?.[0]?.[0]).toMatchObject({ id: '9' });
    });
});

describe('CardFornitoreStudio — che cosa mostra', () => {
    test('il nome apre la scheda, con la partita IVA nel piede, la categoria e l\'indirizzo completo', () => {
        const card = monta();
        expect(card.find('[data-azione="apri-fornitore"]').attributes('href')).toBe('/admin.fornitori.show/9');
        // La partita IVA apre il piede, come una voce dei contatti (decisione 997).
        expect(card.find('[data-identificativo-fiscale]').text()).toMatch(/^Partita IVA\s*01234567890$/);
        expect(card.get('[data-contatti-desktop]').text()).toMatch(/^Partita IVA\s*01234567890\s*·/);
        expect(card.find('[data-categoria]').text()).toBe('Idraulico');
        expect(card.text()).toContain('Via Roma 1, 95100 Catania (CT)');
        // Sul telefono l'indirizzo sta sotto il nome, accanto alle iniziali, come nell'elenco delle persone (11/12).
        const indirizzo = card.get('[data-indirizzo-telefono]');
        expect(indirizzo.text()).toBe('Via Roma 1, 95100 Catania (CT)');
        expect(indirizzo.element.parentElement!.className).toContain('flex-1');
        expect(indirizzo.element.previousElementSibling?.textContent?.trim()).toBe(card.vm.$props.fornitore.ragione_sociale);
    });

    test('senza partita IVA mostra il codice fiscale; senza tutti e due nessuna etichetta', () => {
        expect(monta({ partita_iva: '' }).find('[data-identificativo-fiscale]').text()).toMatch(/^Codice fiscale\s*RSSMRA80A01H501U$/);
        expect(monta({ partita_iva: '', codice_fiscale: '' }).find('[data-identificativo-fiscale]').exists()).toBe(false);
    });

    test('le iniziali saltano la forma societaria', () => {
        expect(monta().find('[aria-hidden="true"]').text()).toBe('MR');
    });

    test('«N fatture da pagare» solo quando ce ne sono, al singolare con una', () => {
        expect(monta().find('[data-da-pagare]').exists()).toBe(false);
        expect(monta({ fatture_da_pagare: 1 }).find('[data-da-pagare]').text()).toBe('1 fattura da pagare');
        expect(monta({ fatture_da_pagare: 6 }).find('[data-da-pagare]').text()).toBe('6 fatture da pagare');
    });

    test('i contatti a parole nella striscia, «Nessun contatto» se mancano tutti', () => {
        expect(compatto(monta().find('[data-contatti-desktop]').text())).toBe(compatto('Partita IVA 01234567890 · Email mario@example.com · Telefono 095 643456'));
        expect(compatto(monta({ email: '', telefono: '' }).find('[data-contatti-desktop]').text())).toBe(compatto('Partita IVA 01234567890 · Nessun contatto'));
        expect(monta({ email: '', telefono: '', partita_iva: '', codice_fiscale: '' }).find('[data-contatti-desktop]').text()).toBe('Nessun contatto');
    });
});

describe('CardFornitoreStudio — i referenti (decisione 138)', () => {
    test('nessun referente', () => {
        expect(monta().find('[data-referenti]').text()).toBe('Nessun referente');
    });

    test('uno: il nome con il ruolo porta alla scheda della persona con «Visualizza anagrafiche»', () => {
        const card = monta({ referenti: [referente(41, 'Mario Rossi')], referenti_ruoli: [{ id: 41, ruolo: 'Titolare' }] });
        const link = card.find('[data-referente-link]');
        expect(link.attributes('href')).toBe('/admin.anagrafiche.show/41');
        expect(compatto(link.text())).toBe(compatto('Mario Rossi · Titolare'));
    });

    test('uno, senza «Visualizza anagrafiche»: resta un nome, senza indirizzo', () => {
        come('Su misura', ['Accesso pannello amministratore', 'Modifica anagrafiche']);
        const card = monta({ referenti: [referente(41, 'Mario Rossi')], referenti_ruoli: [{ id: 41, ruolo: 'Titolare' }] });
        expect(card.find('[data-referente-link]').exists()).toBe(false);
        expect(compatto(card.find('[data-referente-nome]').text())).toBe(compatto('Mario Rossi · Titolare'));
        expect(card.findAll('a').some((a) => a.attributes('href')?.includes('anagrafiche.show'))).toBe(false);
    });

    test('due o più: «N referenti» apre il cassetto', async () => {
        const card = monta({ referenti: [referente(41, 'Mario Rossi'), referente(42, 'Anna Bianchi')] });
        const pulsante = card.find('[data-apri-referenti]');
        expect(pulsante.text()).toBe('2 referenti');
        await pulsante.trigger('click');
        expect(card.emitted('referenti')).toHaveLength(1);
    });
});

describe('CardFornitoreStudio — sul telefono la striscia in un cassetto «Dettagli» (11/12/2026)', () => {
    test('il cassetto parte chiuso; «Dettagli» lo apre con partita IVA, contatti e referente; la categoria e le fatture da pagare stanno in fondo accanto a «Dettagli»', async () => {
        const card = monta({ fatture_da_pagare: 2, referenti: [referente(41, 'Mario Rossi')], referenti_ruoli: [{ id: 41, ruolo: 'Titolare' }] });
        expect(card.find('[data-striscia-mobile]').exists()).toBe(false);
        const riga = card.get('[data-riga-telefono]');
        expect(riga.text()).toContain('2 fatture da pagare');
        expect(riga.text()).toContain('Idraulico');

        const toggle = card.get('[data-cassetto-mobile-toggle]');
        expect(toggle.text()).toBe('Dettagli');
        await toggle.trigger('click');
        expect(toggle.text()).toBe('Nascondi');
        const voci = card.findAll('[data-cassetto-mobile-contenuto] [data-cassetto-voce]').map((v) => v.attributes('data-cassetto-voce'));
        expect(voci).toEqual(['identificativo', 'email', 'telefono', 'referenti']);
        expect(card.get('[data-cassetto-mobile-contenuto]').text()).toContain('P. IVA');
        expect(card.get('[data-cassetto-mobile-contenuto]').text()).toContain('Mario Rossi');
    });

    test('senza partita IVA, contatti né referenti «Dettagli» non c\'è', () => {
        const card = monta({ partita_iva: '', codice_fiscale: '', email: '', telefono: '' });
        expect(card.find('[data-cassetto-mobile-toggle]').exists()).toBe(false);
    });
});

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La card di un documento dell'archivio dello studio (decisioni 927 e 933).
 *
 * - Lo stato: «Da approvare» da solo se aspetta l'approvazione; altrimenti «Pubblicato» o «Non pubblicato».
 * - Il nome apre «Modifica» a chi può modificare, agli altri scarica il PDF.
 * - Il menu: «Scarica» sempre; «Modifica», «Approva» o «Togli l'approvazione», «Elimina» ognuno con il suo permesso, e
 *   «Modifica/Elimina propri documenti archivio» valgono sui documenti caricati da chi guarda, come la policy.
 * - La striscia: «Caricato il … da …», la dimensione, i condomini, le persone, le versioni di prima.
 * - La descrizione: una riga al computer, due al telefono; tagliata, apre il cassetto con il testo intero (decisione 1449; la riga
 *   e il cassetto li prova `DescrizioneTagliata.test.ts`).
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import CassettoTestoIntero from '@/components/CassettoTestoIntero.vue';
import DescrizioneTagliata from '@/components/DescrizioneTagliata.vue';
import { simulaLeMisure } from '@/components/testoTagliatoDiProva';

const chiGuarda = vi.hoisted(() => ({ id: 1, ruoli: [] as string[], permessi: [] as string[] }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    usePage: () => ({
        props: {
            auth: {
                user: {
                    get id() { return chiGuarda.id; },
                    get roles() { return chiGuarda.ruoli; },
                    get permissions() { return chiGuarda.permessi; },
                },
            },
        },
    }),
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave, transChoice: (chiave: string) => chiave }));

const route = (nome: string, parametri?: Record<string, unknown>) => `/${nome}/${parametri?.documento ?? ''}`;
(globalThis as Record<string, unknown>).route = route;

const CardDocumentoStudio = (await import('./CardDocumentoStudio.vue')).default;

const TUTTI = ['Accesso pannello amministratore', 'Visualizza documenti archivio', 'Modifica documenti archivio', 'Elimina documenti archvio',
    'Approva documenti archivio'];
const PROPRI = ['Accesso pannello amministratore', 'Visualizza documenti archivio', 'Modifica propri documenti archivio', 'Elimina propri documenti archivio'];
const LETTURA = ['Accesso pannello amministratore', 'Visualizza documenti archivio'];

function come(permessi: string[], id = 1) {
    chiGuarda.ruoli = ['collaboratore'];
    chiGuarda.permessi = permessi;
    chiGuarda.id = id;
}

beforeEach(() => come(TUTTI));

function monta(extra: Record<string, unknown> = {}, altre: Record<string, unknown> = {}) {
    return mount(CardDocumentoStudio, {
        props: {
            ...altre,
            documento: {
                id: 204,
                name: 'Bilancio consuntivo 2025',
                description: 'Rendiconto approvato il 14/05/2026, con il riparto.',
                is_published: true,
                is_approved: true,
                mime_type: 'PDF',
                file_size: 845824,
                created_at: '',
                created_at_data: '20/05/2026',
                created_by: { user: { id: 1, name: 'Vincenzo Vecchio' }, anagrafica: null },
                condomini: { options: [{ label: 'Condominio Via dei Gelsi', value: 174 }], full: [] },
                anagrafiche: [],
                categorie: [{ id: 2, name: 'Bilanci' }],
                versioni_count: 0,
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
                DropdownMenuItem: { template: '<div class="voce" @click="$emit(\'click\'); $emit(\'select\')"><slot /></div>' },
                DropdownMenuSub: { template: '<div class="sottomenu"><slot /></div>' },
                DropdownMenuSubTrigger: { template: '<div class="voce-sottomenu"><slot /></div>' },
                DropdownMenuSubContent: { template: '<div class="contenuto-sottomenu"><slot /></div>' },
                Link: { props: ['href'], template: '<a :href="href" data-link><slot /></a>' },
            },
        },
    });
}

const vociDelMenu = (pagina: ReturnType<typeof monta>) =>
    pagina.find('.hidden.md\\:block .menu').findAll('.voce').map((v) => v.text().trim());

describe('Card del documento — lo stato', () => {
    test('approvato e pubblicato: «Pubblicato»', () => {
        expect(monta().find('[data-stato-documento]').attributes('data-stato-documento')).toBe('pubblicato');
    });

    test('approvato in bozza: «Non pubblicato»', () => {
        expect(monta({ is_published: false }).find('[data-stato-documento]').text()).toBe('Non pubblicato');
    });

    test('da approvare: solo «Da approvare», anche se è «Pubblicato»', () => {
        const pagina = monta({ is_approved: false, is_published: true });
        const stati = pagina.findAll('[data-stato-documento]');
        expect(stati).toHaveLength(1);
        expect(stati[0].text()).toBe('Da approvare');
    });
});

describe('Card del documento — il nome e il menu', () => {
    test('con tutti i permessi: il nome apre «Modifica»; menu Scarica, Modifica, Togli l’approvazione, Elimina', () => {
        const pagina = monta();
        expect(pagina.find('[data-nome-documento]').attributes('href')).toBe('/admin.documenti.edit/204');
        expect(vociDelMenu(pagina)).toEqual(['Scarica', 'Modifica', 'Togli l’approvazione', 'Elimina']);
    });

    test('da approvare, la voce è «Approva», e il clic lo chiede alla pagina', async () => {
        const pagina = monta({ is_approved: false });
        expect(vociDelMenu(pagina)).toContain('Approva');
        await pagina.find('[data-azione-menu="approva"]').trigger('click');
        expect(pagina.emitted('approvazione')?.[0]?.[0]).toMatchObject({ id: 204 });
    });

    test('«Sposta in» (decisione 1356): le categorie con la spunta su quella del documento, spenta se è solo lì; un clic lo chiede alla pagina', async () => {
        const categorie = [{ id: 2, name: 'Bilanci' }, { id: 5, name: 'Verbali' }];
        const pagina = monta({}, { categorie });
        const sposta = pagina.find('.hidden.md\\:block .sottomenu');
        expect(sposta.find('[data-azione-menu="sposta"]').text()).toBe('Sposta in');
        const voci = sposta.findAll('.voce');
        expect(voci.map((v) => v.text().trim())).toEqual(['Bilanci', 'Verbali']);
        expect(voci[0].find('svg').exists()).toBe(true);
        // Il finto menu della prova scrive l'attributo com'è: «true» spenta, «false» accesa.
        expect(voci[0].attributes('disabled')).toBe('true');
        expect(voci[1].attributes('disabled')).toBe('false');
        await voci[1].trigger('click');
        expect(pagina.emitted('sposta')?.[0]).toEqual([expect.objectContaining({ id: 204 }), 5]);
        // Anche nel menu del telefono.
        expect(pagina.findAll('[data-azione-menu="sposta"]')).toHaveLength(2);
    });

    test('«Sposta in» con più categorie: tutte spuntate e tutte cliccabili, perché il documento resterà solo in quella scelta', () => {
        const pagina = monta({ categorie: [{ id: 2, name: 'Bilanci' }, { id: 5, name: 'Verbali' }] }, { categorie: [{ id: 2, name: 'Bilanci' }, { id: 5, name: 'Verbali' }] });
        const voci = pagina.find('.hidden.md\\:block .sottomenu').findAll('.voce');
        expect(voci.map((v) => v.find('svg').exists())).toEqual([true, true]);
        expect(voci.map((v) => v.attributes('disabled'))).toEqual(['false', 'false']);
    });

    test('«Sposta in» non c\'è in sola lettura, né dove la pagina non passa le categorie', () => {
        expect(monta().find('[data-azione-menu="sposta"]').exists()).toBe(false);
        come(LETTURA);
        expect(monta({}, { categorie: [{ id: 5, name: 'Verbali' }] }).find('[data-azione-menu="sposta"]').exists()).toBe(false);
    });

    test('in sola lettura: il nome scarica il PDF, e il menu ha solo «Scarica»', () => {
        come(LETTURA);
        const pagina = monta();
        expect(pagina.find('[data-nome-documento]').attributes('href')).toBe('/admin.documenti.download/204');
        expect(vociDelMenu(pagina)).toEqual(['Scarica']);
    });

    test('con i soli permessi «propri»: Modifica ed Elimina sui suoi documenti, non su quelli degli altri', () => {
        come(PROPRI, 1);
        expect(vociDelMenu(monta())).toEqual(['Scarica', 'Modifica', 'Elimina']);
        come(PROPRI, 7);
        expect(vociDelMenu(monta())).toEqual(['Scarica']);
    });
});

describe('Card del documento — la striscia', () => {
    test('il condominio in un badge, caricato il … da …, la dimensione; le persone e le versioni solo se ci sono', () => {
        // Le parole stanno in elementi flessibili separati dallo spazio del `gap`: il testo si confronta senza spazi.
        const senzaSpazi = (t: string) => t.replace(/\s+/g, '');
        const testo = senzaSpazi(monta().find('[data-striscia-desktop]').text());
        expect(testo).toContain('Caricatoil20/05/2026daVincenzoVecchio');
        // Il condominio apre la striscia, in un badge senza l'etichetta (decisione 997 (5)).
        expect(testo.startsWith('CondominioViadeiGelsi·')).toBe(true);
        expect(monta().find('[data-striscia-desktop] [data-striscia-voce="condomini"] [data-badge-condominio]').text()).toBe('Condominio Via dei Gelsi');
        expect(testo).toContain('Dimensione');
        expect(testo).not.toContain('Soloper');
        expect(testo).not.toContain('Versionidiprima');

        const conTutto = senzaSpazi(monta({ anagrafiche: [{ id: 168, nome: 'Aurora Bassi' }], versioni_count: 2 })
            .find('[data-striscia-desktop]').text());
        expect(conTutto).toContain('SoloperAuroraBassi');
        expect(conTutto).toContain('Versionidiprima2');
    });

    test('sul telefono la striscia sta in un cassetto chiuso che si apre con «Dettagli», come nelle comunicazioni', async () => {
        const card = monta();
        const dettagli = card.get('[data-cassetto-mobile-toggle]');

        expect(card.find('[data-striscia-mobile]').exists()).toBe(false);
        expect(dettagli.attributes('aria-expanded')).toBe('false');
        expect(dettagli.text()).toContain('Dettagli');

        await dettagli.trigger('click');
        const cassetto = card.get('[data-striscia-mobile]');
        expect(dettagli.attributes('aria-expanded')).toBe('true');
        expect(dettagli.text()).toContain('Nascondi');
        expect(cassetto.get('[data-striscia-voce="caricato"]').text().replace(/\s+/g, '')).toContain('20/05/2026daVincenzoVecchio');
        expect(cassetto.find('[data-striscia-voce="condomini"] [data-badge-condominio]').text()).toBe('Condominio Via dei Gelsi');

        await dettagli.trigger('click');
        expect(card.find('[data-striscia-mobile]').exists()).toBe(false);
    });
});

describe('Card del documento — le categorie su una riga sola (11/12)', () => {
    const desktop = (pagina: ReturnType<typeof monta>) => pagina.get('.hidden.md\\:block');
    const telefono = (pagina: ReturnType<typeof monta>) => pagina.get('[data-riga-telefono]');

    test('una categoria: il suo nome, sul computer e sul telefono', () => {
        const pagina = monta();
        expect(desktop(pagina).get('[data-badge-categoria]').text()).toBe('Bilanci');
        expect(telefono(pagina).get('[data-badge-categoria]').text()).toBe('Bilanci');
        expect(pagina.find('[data-apri-categorie]').exists()).toBe(false);
    });

    test('tre categorie: il contatore «3» con i nomi in ordine alfabetico al passaggio del mouse, niente nomi sulla card', () => {
        const pagina = monta({ categorie: [{ id: 3, name: 'Verbali' }, { id: 2, name: 'Bilanci' }, { id: 5, name: 'Assemblee' }] });
        for (const zona of [desktop(pagina), telefono(pagina)]) {
            expect(zona.find('[data-badge-categoria]').exists()).toBe(false);
            const contatore = zona.get('[data-apri-categorie]');
            expect(contatore.text()).toBe('3');
            expect(contatore.attributes('title')).toBe('Assemblee, Bilanci, Verbali');
            expect(contatore.attributes('aria-label')).toBe("3 categorie: Assemblee, Bilanci, Verbali. Apri l'elenco");
        }
    });

    test('nessuna categoria: niente sulla card', () => {
        const pagina = monta({ categorie: [] });
        expect(pagina.find('[data-badge-categoria]').exists()).toBe(false);
        expect(pagina.find('[data-apri-categorie]').exists()).toBe(false);
    });

    test('sul telefono la riga dei badge non va a capo', () => {
        const riga = telefono(monta()).get('div');
        expect(riga.classes()).toContain('min-w-0');
        expect(riga.classes()).not.toContain('flex-wrap');
    });
});

describe('Card del documento — la descrizione tagliata (decisione 1449)', () => {
    let rimetti: (() => void) | null = null;
    afterEach(() => {
        rimetti?.();
        rimetti = null;
    });

    test('una riga al computer e due al telefono, con il nome del documento nella testa del cassetto', () => {
        const w = monta();
        const computer = w.get('.hidden.md\\:block').findComponent(DescrizioneTagliata);
        const telefono = w.get('.md\\:hidden').findComponent(DescrizioneTagliata);
        const testo = 'Rendiconto approvato il 14/05/2026, con il riparto.';
        expect(computer.props()).toMatchObject({ testo, sottotitolo: 'Bilancio consuntivo 2025', righe: 1 });
        expect(computer.attributes()).toHaveProperty('data-descrizione-documento');
        expect(telefono.props()).toMatchObject({ testo, sottotitolo: 'Bilancio consuntivo 2025', righe: 2 });
    });

    test('una descrizione lunga è sottolineata a puntini e apre il cassetto «Descrizione»; una corta no', async () => {
        rimetti = simulaLeMisure();
        const lunga = monta({ description: 'Duis euismod, lorem in tristique pulvinar, ipsum nibh feugiat sem, a viverra lacus metus nec risus. Seconda riga del riparto.' });
        await flushPromises();
        expect(lunga.findAll('[data-apri-descrizione]')).toHaveLength(2);
        await lunga.get('.md\\:hidden [data-apri-descrizione]').trigger('click');
        expect(lunga.getComponent(CassettoTestoIntero).props()).toMatchObject({ open: true, titolo: 'Descrizione', sottotitolo: 'Bilancio consuntivo 2025' });

        const corta = monta();
        await flushPromises();
        expect(corta.find('[data-apri-descrizione]').exists()).toBe(false);
    });
});

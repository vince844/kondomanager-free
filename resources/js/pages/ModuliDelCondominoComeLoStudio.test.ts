// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * I sette moduli del condòmino con i permessi in più hanno la forma dei moduli dello studio (decisione 1547 (3), tappa 16 della
 * 1.13.0-beta.5): nuova e modifica della comunicazione e dell'evento, modifica della segnalazione, nuovo e modifica del documento.
 *
 * - In alto niente «Salva» né «Elenco»: solo il ritorno all'elenco del portale e «Guida».
 * - In fondo la barra con «Salva» e poi «Annulla», al computer e al telefono; «Annulla» torna all'elenco del portale da cui si arriva.
 * - «Guida» apre la guida a cassetto della sua famiglia.
 * - Niente intestazione di prima (`Heading`, «Compila il seguente modulo…»).
 * - Niente ardesia (`slate`) nella pagina: il tema scuro usa i grigi dello studio.
 * - Con gli errori del server il cursore va sul primo campo sbagliato, nell'ordine della pagina e non in quello del server.
 */

import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { afterEach, beforeAll, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { router } from '@inertiajs/core';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ url: '/user', props: { auth: { user: { id: 2, roles: ['utente'], permissions: [] } }, flash: {} } }),
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({
        generatePath: (p: string) => `/user/${p}`, generateRoute: (n: string) => `user.${n}`, hasRole: () => false, hasPermission: () => true,
    }),
}));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => chiave,
    transChoice: (chiave: string) => chiave,
    getActiveLanguage: () => 'it',
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));
vi.mock('axios', () => ({ default: { get: vi.fn(async () => ({ data: [] })) } }));

const route = (nome: string, parametri?: Record<string, unknown>) => `/${nome}${parametri ? `/${Object.values(parametri).join('/')}` : ''}`;
(globalThis as Record<string, unknown>).route = route;
(globalThis as Record<string, unknown>).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const passa = { template: '<div><slot /></div>' };
const CONDOMINI = [{ value: 3, label: 'Condominio Aurora', id: 3, nome: 'Condominio Aurora' }];
const CATEGORIE_EVENTO = [{ id: 2, name: 'Pulizie', colore: 'verde' }];

interface Pagina {
    /** Il file, da `resources/js/pages/`. */
    file: string;
    carica: () => Promise<{ default: unknown }>;
    props: Record<string, unknown>;
    famiglia: 'comunicazione' | 'evento' | 'segnalazione' | 'documento';
    /** Dove porta «Annulla». */
    annulla: string;
    /** Il primo campo della pagina, e un errore più in basso mandato prima dal server. */
    primo: string;
    sotto: string;
    /** I componenti che la pagina usa per il modulo, letti anch'essi come testo. */
    sorgenti?: string[];
}

const PAGINE: Pagina[] = [
    {
        file: 'comunicazioni/user/ComunicazioniNew.vue', carica: () => import('@/pages/comunicazioni/user/ComunicazioniNew.vue'),
        props: { condomini: CONDOMINI, allegati_massimo: 5 }, famiglia: 'comunicazione', annulla: '/user.comunicazioni.index', primo: 'subject', sotto: 'priority',
    },
    {
        file: 'comunicazioni/user/ComunicazioniEdit.vue', carica: () => import('@/pages/comunicazioni/user/ComunicazioniEdit.vue'),
        props: {
            condomini: CONDOMINI,
            comunicazione: {
                id: 4, subject: 'Cena di cortile', description: 'Sabato sera', priority: 'bassa', is_private: false, is_featured: false, is_published: true,
                condomini: { options: [{ value: 3, label: 'Condominio Aurora' }], full: [] }, anagrafiche: [], created_at: '5 minuti fa',
            },
        },
        famiglia: 'comunicazione', annulla: '/user.comunicazioni.index', primo: 'subject', sotto: 'condomini_ids',
    },
    {
        file: 'segnalazioni/user/SegnalazioniEdit.vue', carica: () => import('@/pages/segnalazioni/user/SegnalazioniEdit.vue'),
        props: {
            condomini: CONDOMINI,
            segnalazione: {
                id: 9, subject: 'Muffa in camera', description: 'Dietro l\'armadio', priority: 'alta', stato: 'aperta', is_private: false, is_published: true,
                is_approved: true, condominio: { option: { value: 3, label: 'Condominio Aurora' }, full: { id: 3, nome: 'Condominio Aurora' } },
                created_by: { user: { name: 'Mario Rossi' } }, anagrafiche: [], created_at: '5 minuti fa',
            },
        },
        famiglia: 'segnalazione', annulla: '/user.segnalazioni.index', primo: 'subject', sotto: 'condominio_id',
    },
    {
        file: 'documenti/user/DocumentiNew.vue', carica: () => import('@/pages/documenti/user/DocumentiNew.vue'),
        props: { condomini: CONDOMINI, limiteFile: '20 MB', categoria: 1, categories: [{ id: 1, name: 'Verbali' }] },
        famiglia: 'documento', annulla: '/user.categorie-documenti.show/1', primo: 'name', sotto: 'categorie',
    },
    // «Carica documento» dalla pagina dei documenti (tappa 16): senza cartella, «Annulla» torna ai documenti.
    {
        file: 'documenti/user/DocumentiNew.vue', carica: () => import('@/pages/documenti/user/DocumentiNew.vue'),
        props: { condomini: CONDOMINI, limiteFile: '20 MB', categoria: null, categories: [{ id: 1, name: 'Verbali' }] },
        famiglia: 'documento', annulla: '/user.categorie-documenti.index', primo: 'name', sotto: 'categorie',
    },
    {
        file: 'documenti/user/DocumentiEdit.vue', carica: () => import('@/pages/documenti/user/DocumentiEdit.vue'),
        props: {
            limiteFile: '20 MB', categories: [{ id: 1, name: 'Verbali' }],
            documento: { id: 7, name: 'Planimetria', description: 'Piano terra', is_published: true, file_size: 2048, created_at_data: '05/12/2026', categorie: [{ id: 1, name: 'Verbali' }] },
        },
        famiglia: 'documento', annulla: '/user.categorie-documenti.index', primo: 'name', sotto: 'categorie',
    },
    {
        file: 'eventi/user/EventiNew.vue', carica: () => import('@/pages/eventi/user/EventiNew.vue'),
        props: { condomini: [{ id: 3, nome: 'Condominio Aurora' }], categorie: CATEGORIE_EVENTO },
        famiglia: 'evento', annulla: '/user.eventi.index', primo: 'title', sotto: 'condomini_ids',
        sorgenti: ['../components/portale/moduli/ModuloEventoDelCondomino.vue'],
    },
    {
        file: 'eventi/user/EventiEdit.vue', carica: () => import('@/pages/eventi/user/EventiEdit.vue'),
        props: {
            evento: {
                id: 21, title: 'Letture', description: '', note: '', visibility: 'public', category_id: 2, condomini_ids: [3], recurrence: null,
                start_time: '2027-03-01T09:00', end_time: '2027-03-01T10:30',
            },
            condomini: [{ value: 3, label: 'Condominio Aurora' }], categorie: CATEGORIE_EVENTO, mode: 'all',
        },
        famiglia: 'evento', annulla: '/user.eventi.index', primo: 'title', sotto: 'category_id',
        sorgenti: ['../components/portale/moduli/ModuloEventoDelCondomino.vue'],
    },
];

/** Una classe dell'ardesia (`bg-slate-50`, `dark:border-slate-800`): «translate-x-3.5» dell'interruttore non lo è. */
const ARDESIA = /\bslate-/;

const leggi = (percorso: string) => readFileSync(fileURLToPath(new URL(percorso, import.meta.url)), 'utf8');

const scorri = vi.fn();
let pagina: VueWrapper | null = null;

async function apri(p: Pagina): Promise<VueWrapper> {
    pagina = mount((await p.carica()).default as never, {
        props: p.props as never,
        attachTo: document.body,
        global: { mocks: { route }, stubs: { PortaleLayout: passa, AppLayout: passa } },
    });
    await flushPromises();

    return pagina;
}

const aspetta = async () => {
    await flushPromises();
    await new Promise((r) => setTimeout(r, 30));
    await flushPromises();
};

/** Vero se `a` viene prima di `b` nella pagina. */
const prima = (a: Element, b: Element) => Boolean(a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING);

beforeAll(async () => {
    for (const p of PAGINE) await p.carica();
}, 60_000);

beforeEach(() => {
    scorri.mockClear();
    (Element.prototype as unknown as { scrollIntoView: unknown }).scrollIntoView = scorri;
    vi.spyOn(router, 'post').mockImplementation(() => undefined as never);
    vi.spyOn(router, 'put').mockImplementation(() => undefined as never);
    vi.mocked(router.post).mockClear();
    vi.mocked(router.put).mockClear();
});

afterEach(() => {
    pagina?.unmount();
    pagina = null;
    document.body.innerHTML = '';
});

describe.each(PAGINE)('$file come i moduli dello studio', (p) => {
    test('in alto solo il ritorno e «Guida»: niente «Salva» né «Elenco»', async () => {
        const w = await apri(p);
        const alto = w.get('[data-riga="intestazione"]');

        expect(alto.find('[type="submit"]').exists()).toBe(false);
        expect(alto.findAll('a, button').map((e) => e.attributes('data-azione'))).toEqual([expect.any(String), 'guida']);
        expect(alto.text()).not.toMatch(/salva|save|elenco|list_/i);
        expect(w.text()).not.toMatch(/\.list_|Elenco/);
        // «Salva» è uno solo per barra, e le barre sono in fondo, dopo l'ultimo campo.
        const salva = w.findAll('[type="submit"]');
        expect(salva.map((s) => s.attributes('data-azione'))).toEqual(['salva-basso', 'salva-mobile']);
        const campi = w.findAll('input, textarea');
        expect(prima(campi.at(-1)!.element, salva[0].element)).toBe(true);
    });

    test('in fondo «Salva» e poi «Annulla», al computer e al telefono; «Annulla» torna all\'elenco del portale', async () => {
        const w = await apri(p);

        for (const [barra, salva, annulla] of [['computer', 'salva-basso', 'annulla-basso'], ['telefono', 'salva-mobile', 'annulla-mobile']]) {
            const fondo = w.get(`[data-barra-modulo="${barra}"]`);
            const pulsanti = fondo.findAll('button, a');
            expect(pulsanti.map((e) => e.attributes('data-azione'))).toEqual([salva, annulla]);
            expect(pulsanti[0].attributes('type')).toBe('submit');
            expect(pulsanti[0].text()).toBe('portale.moduli.salva');
            expect(pulsanti[1].text()).toBe('portale.moduli.annulla');
            expect(pulsanti[1].attributes('href')).toBe(p.annulla);
        }
        // Al computer 30 px, al telefono 34 px, come nello studio; il telefono del portale arriva fino a `lg`.
        expect(w.get('[data-azione="salva-basso"]').classes()).toContain('h-[30px]');
        expect(w.get('[data-azione="salva-mobile"]').classes()).toContain('h-[34px]');
        expect(w.get('[data-barra-modulo="computer"]').classes()).toEqual(expect.arrayContaining(['sticky', 'hidden', 'lg:flex']));
        expect(w.get('[data-barra-modulo="telefono"]').classes()).toEqual(expect.arrayContaining(['fixed', 'lg:hidden']));
    });

    test('«Guida» apre la guida della sua famiglia', async () => {
        const w = await apri(p);
        expect(document.body.querySelector(`[data-guida="modulo-${p.famiglia}"]`)).toBeNull();

        await w.get('[data-azione="guida"]').trigger('click');
        await aspetta();

        const guida = document.body.querySelector(`[data-guida="modulo-${p.famiglia}"]`) as HTMLElement;
        expect(guida).not.toBeNull();
        expect(guida.textContent).toContain(`portale.guida.moduli.${p.famiglia}.titolo`);
        expect(guida.querySelectorAll('[data-voce-guida]').length).toBeGreaterThanOrEqual(4);
        expect(guida.outerHTML).not.toMatch(ARDESIA);
    });

    test('niente intestazione di prima e niente ardesia', async () => {
        const w = await apri(p);
        const sorgente = [leggi(p.file), ...(p.sorgenti ?? []).map(leggi)].join('\n');

        expect(w.findComponent({ name: 'Heading' }).exists()).toBe(false);
        expect(sorgente).not.toMatch(/@\/components\/Heading\.vue|<Heading\b|Compila il seguente modulo|_description'\)/);
        expect(w.html()).not.toMatch(/Compila il seguente modulo|_description/);
        expect(w.html()).not.toMatch(ARDESIA);
        expect(sorgente).not.toMatch(ARDESIA);
    });

    test('con gli errori del server il cursore va sul primo campo sbagliato della pagina', async () => {
        const w = await apri(p);

        await w.get('form').trigger('submit');
        const chiamate = [...vi.mocked(router.post).mock.calls, ...vi.mocked(router.put).mock.calls];
        expect(chiamate.length, 'il modulo non è partito').toBeGreaterThan(0);
        const opzioni = chiamate.at(-1)![2] as { onError: (e: Record<string, string>) => void };
        opzioni.onError({ [p.sotto]: 'Errore più in basso', [p.primo]: 'Errore da leggere' });
        await flushPromises();

        const campo = document.getElementById(p.primo);
        expect(campo, 'il campo non c\'è').not.toBeNull();
        expect(scorri.mock.instances[0]).toBe(campo);
        expect(document.activeElement).toBe(campo);
        expect(w.text()).toContain('Errore da leggere');
    });
});

describe('gli allegati della nuova comunicazione', () => {
    test('il riquadro dello studio; con un allegato rifiutato si va al riquadro, prima dei campi più in basso', async () => {
        const w = await apri(PAGINE[0]);
        expect(w.find('[data-zona-allegati]').exists()).toBe(true);

        await w.get('form').trigger('submit');
        const opzioni = vi.mocked(router.post).mock.calls.at(-1)![2] as { onError: (e: Record<string, string>) => void };
        opzioni.onError({ priority: 'Scegli la priorità', allegati: 'File troppo grande' });
        await flushPromises();

        const bersaglio = scorri.mock.instances[0] as unknown as HTMLElement;
        expect(bersaglio.tagName).toBe('LABEL');
        expect(bersaglio.getAttribute('for')).toMatch(/^allegati-file-/);
    });
});

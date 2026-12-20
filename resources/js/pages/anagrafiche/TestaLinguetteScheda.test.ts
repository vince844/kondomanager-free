// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { defineComponent, h } from 'vue';

const statoPagina = vi.hoisted(() => ({
    url: '/admin/anagrafiche/7/documenti',
    permessi: [
        'Accesso pannello amministratore',
        'Visualizza anagrafiche',
        'Modifica anagrafiche',
        'Vede le assemblee',
    ] as string[],
}));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    Link: {
        props: ['href'],
        template: '<a :href="href"><slot /></a>',
    },
    usePage: () => ({
        url: statoPagina.url,
        props: {
            flash: {},
            anagrafica: { id: 7 },
            assemblee_riepilogo: { totale: 3 },
            auth: { user: { roles: ['amministratore'], permissions: statoPagina.permessi } },
        },
    }),
}));

const routeMock = (nome: string, params?: Record<string, unknown>) => {
    if (params?.anagrafica) return `/${nome}/${params.anagrafica}`;
    return `/${nome}`;
};
(globalThis as Record<string, unknown>).route = routeMock;
(globalThis as Record<string, unknown>).ResizeObserver = class {
    observe() {}
    unobserve() {}
    disconnect() {}
};

const AnagraficheView = (await import('./AnagraficheView.vue')).default;
const DocumentiList = (await import('./documenti/DocumentiList.vue')).default;
const AnagraficheAssemblee = (await import('./AnagraficheAssemblee.vue')).default;
const TestaSchedaAnagrafica = (await import('@/components/anagrafiche/TestaSchedaAnagrafica.vue')).default;

const StoriaStub = defineComponent({
    name: 'StoriaDellaScheda',
    props: ['tipo', 'id'],
    setup(props) {
        return () =>
            h('button', { type: 'button', 'data-testid': 'pulsante-storia', 'data-tipo': props.tipo, 'data-id': props.id }, 'Storia');
    },
});

const AppLayoutStub = defineComponent({
    name: 'AppLayout',
    props: { breadcrumbs: { type: Array, default: () => [] } },
    setup(props, { slots }) {
        return () => h('div', { 'data-breadcrumbs-len': String(props.breadcrumbs.length) }, slots.default?.());
    },
});

function precede(prima: Element, dopo: Element): boolean {
    return Boolean(prima.compareDocumentPosition(dopo) & Node.DOCUMENT_POSITION_FOLLOWING);
}

let wrapper: VueWrapper | null = null;

function montaDocumenti(anagraficaExtra: Record<string, unknown> = {}, limiteFile = '15 MB') {
    statoPagina.url = '/admin/anagrafiche/7/documenti';
    window.history.pushState({}, '', '/admin/anagrafiche/7/documenti');
    wrapper = mount(DocumentiList as never, {
        attachTo: document.body,
        props: {
            anagrafica: {
                id: 7,
                nome: 'Mario Rossi',
                codice_fiscale: 'RSSMRA80A01H501U',
                ...anagraficaExtra,
            },
            documenti: [],
            meta: { current_page: 1, last_page: 1, per_page: 10, total: 0 },
            limiteFile,
        } as never,
        global: {
            mocks: { route: routeMock },
            stubs: {
                AppLayout: AppLayoutStub,
                AnagraficaLayout: { template: '<div data-layout-anagrafica><slot /></div>' },
                StoriaDellaScheda: StoriaStub,
                ConfirmDialog: true,
                Alert: true,
            },
        },
    });
    return wrapper;
}

function montaAssemblee(anagraficaExtra: Record<string, unknown> = {}) {
    statoPagina.url = '/admin/anagrafiche/7/assemblee';
    window.history.pushState({}, '', '/admin/anagrafiche/7/assemblee');
    wrapper = mount(AnagraficheAssemblee as never, {
        attachTo: document.body,
        props: {
            anagrafica: {
                id: 7,
                nome: 'Mario Rossi',
                codice_fiscale: 'RSSMRA80A01H501U',
                mezzo_convocazione: 'pec',
                ...anagraficaExtra,
            },
            riepilogo: { totale: 3, condomini: 1, ultima: '15/12/2026', puo_impugnare: { quante: 0, fino_al: null } },
            righe: [],
            meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 },
            condomini: [{ id: 3, nome: 'Via Roma 12' }],
            anni: [2026],
            filtri: { condominio: null, anno: null },
        } as never,
        global: {
            mocks: { route: routeMock },
            stubs: {
                AppLayout: AppLayoutStub,
                AnagraficaLayout: { template: '<div data-layout-anagrafica><slot /></div>' },
                StoriaDellaScheda: StoriaStub,
                ElencoAssembleeDellaPersona: true,
                PagineDelRegistro: true,
            },
        },
    });
    return wrapper;
}

beforeEach(() => {
    statoPagina.permessi = [
        'Accesso pannello amministratore',
        'Visualizza anagrafiche',
        'Modifica anagrafiche',
        'Vede le assemblee',
    ];
});

afterEach(() => {
    wrapper?.unmount();
    wrapper = null;
    document.body.innerHTML = '';
    window.history.pushState({}, '', '/');
});

describe('Testa unificata e guida a cassetto su «Documenti»', () => {
    test('ha la stessa testa di Dettagli (fila 30 px e card del nome), senza briciole né «Indietro»', () => {
        const w = montaDocumenti();

        expect(w.get('[data-breadcrumbs-len]').attributes('data-breadcrumbs-len')).toBe('0');
        expect(w.text()).not.toContain('Indietro');

        const torna = w.get('[data-azione="torna-elenco"]');
        expect(torna.text()).toContain('Anagrafiche');
        expect(torna.classes()).toContain('h-[30px]');

        const modifica = w.get('header a');
        const storia = w.get('[data-testid="pulsante-storia"]');
        const guida = w.get('[data-azione="guida"]');

        expect(modifica.text()).toContain('Modifica dati');
        expect(modifica.attributes('href')).toBe('/admin.anagrafiche.edit/7');
        expect(modifica.classes()).toContain('h-[30px]');
        // Sul telefono la fila sta su una riga: «Modifica dati» è la sola matita, il nome resta al lettore di schermo e al passaggio del mouse (11/12).
        expect(modifica.classes()).toEqual(expect.arrayContaining(['max-md:w-[30px]', 'max-md:px-0']));
        expect(modifica.get('span').classes()).toContain('max-md:sr-only');
        expect(modifica.attributes('title')).toBe('Modifica dati');
        expect(torna.element.parentElement!.className).not.toMatch(/(^|\s)flex-wrap(\s|$)/);
        expect(storia.attributes('data-tipo')).toBe('anagrafica');
        expect(storia.attributes('data-id')).toBe('7');
        expect(guida.classes()).toContain('h-[30px]');
        expect(guida.classes()).toContain('bg-neutral-950');
        expect(precede(modifica.element, storia.element)).toBe(true);
        expect(precede(storia.element, guida.element)).toBe(true);

        const card = w.get('[data-card-persona]');
        expect(card.get('h1').text()).toBe('Mario Rossi');
        expect(card.text()).toContain('RSSMRA80A01H501U');
    });

    test('senza «Modifica anagrafiche» nasconde «Modifica dati»; i condomìni non stanno nella testata anche quando il server li manda (decisione 1448)', () => {
        statoPagina.permessi = ['Accesso pannello amministratore', 'Visualizza anagrafiche'];
        const w = montaDocumenti({
            condomini: [
                { id: 1, nome: 'Condominio Aurora' },
                { id: 2, nome: 'Via Roma 12' },
            ],
        });

        expect(w.find('header a').exists()).toBe(false);
        const card = w.get('[data-card-persona]');
        expect(card.text()).not.toContain('Condominio Aurora');
        expect(card.text()).not.toContain('Via Roma 12');
        expect(card.findAll('[data-badge-condominio], .rounded-md.border')).toHaveLength(0);
        expect(card.text()).toContain('RSSMRA80A01H501U');
    });

    test('la guida a cassetto ha le tre voci con limiteFile dal server', async () => {
        const w = montaDocumenti({}, '25 MB');

        await w.get('[data-azione="guida"]').trigger('click');
        await flushPromises();

        const cassetto = document.body.querySelector('[data-guida="documenti-anagrafica-studio"]');
        expect(cassetto).not.toBeNull();
        const testo = (cassetto!.textContent ?? '').replace(/\s+/g, ' ');
        expect(testo).toContain('Documenti della persona');
        expect(testo).toContain("Copia del documento d'identità, deleghe, contratti: quello che riguarda questa persona e non il condominio.");
        expect(testo).toContain('Solo PDF');
        expect(testo).toContain('Il file deve essere un PDF e non superare 25 MB: è il limite che accetta questo server, non una scelta della schermata.');
        expect(testo).toContain('Pubblicato o no');
        expect(testo).toContain('Un documento non pubblicato resta archiviato ma la persona non lo vede nella sua area riservata.');
    });
});

describe('Testa unificata e guida a cassetto su «Assemblee»', () => {
    test('ha la stessa testa di Dettagli (fila 30 px e card del nome), senza briciole né «Indietro»', () => {
        const w = montaAssemblee();

        expect(w.get('[data-breadcrumbs-len]').attributes('data-breadcrumbs-len')).toBe('0');
        expect(w.text()).not.toContain('Indietro');

        const torna = w.get('[data-azione="torna-elenco"]');
        expect(torna.text()).toContain('Anagrafiche');
        expect(torna.classes()).toContain('h-[30px]');

        const modifica = w.get('header a');
        const storia = w.get('[data-testid="pulsante-storia"]');
        const guida = w.get('[data-azione="guida"]');

        expect(modifica.text()).toContain('Modifica dati');
        expect(modifica.attributes('href')).toBe('/admin.anagrafiche.edit/7');
        expect(modifica.classes()).toContain('h-[30px]');
        expect(storia.attributes('data-tipo')).toBe('anagrafica');
        expect(storia.attributes('data-id')).toBe('7');
        expect(guida.classes()).toContain('h-[30px]');
        expect(guida.classes()).toContain('bg-neutral-950');
        expect(precede(modifica.element, storia.element)).toBe(true);
        expect(precede(storia.element, guida.element)).toBe(true);

        const card = w.get('[data-card-persona]');
        expect(card.get('h1').text()).toBe('Mario Rossi');
        expect(card.text()).toContain('RSSMRA80A01H501U');
    });

    test('senza «Modifica anagrafiche» nasconde «Modifica dati»; i condomìni non stanno nella testata anche quando il server li manda (decisione 1448)', () => {
        statoPagina.permessi = ['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Vede le assemblee'];
        const w = montaAssemblee({
            condomini: [{ id: 2, nome: 'Via Roma 12' }],
        });

        expect(w.find('header a').exists()).toBe(false);
        expect(w.get('[data-card-persona]').text()).not.toContain('Via Roma 12');
        expect(w.get('[data-card-persona]').text()).toContain('RSSMRA80A01H501U');
    });

    test('la guida a cassetto ha le tre voci di Assemblee', async () => {
        const w = montaAssemblee();

        await w.get('[data-azione="guida"]').trigger('click');
        await flushPromises();

        const cassetto = document.body.querySelector('[data-guida="assemblee-anagrafica-studio"]');
        expect(cassetto).not.toBeNull();
        const testo = (cassetto!.textContent ?? '').replace(/\s+/g, ' ');
        expect(testo).toContain('Le sue assemblee');
        expect(testo).toContain('Tutte le assemblee in cui è convocata, di ogni condominio, con ciò che la riguarda.');
        expect(testo).toContain('Può impugnare');
        expect(testo).toContain("Finché corre il termine di trenta giorni, l'assemblea è segnata in ambra.");
        expect(testo).toContain('Solo lo studio');
        expect(testo).toContain('La persona non la vede nel suo portale.');
    });
});

describe('Componente unico TestaSchedaAnagrafica nelle tre linguette', () => {
    test('Dettagli, Documenti e Assemblee usano tutte TestaSchedaAnagrafica', () => {
        const dettagli = mount(AnagraficheView as never, {
            props: {
                anagrafica: {
                    id: 7,
                    nome: 'Mario Rossi',
                    indirizzo: null,
                    email: null,
                    email_secondaria: null,
                    pec: null,
                    telefono: null,
                    cellulare: null,
                    codice_fiscale: 'RSSMRA80A01H501U',
                    condomini: [],
                },
                immobili: [],
                documenti_count: 0,
            } as never,
            global: {
                mocks: { route: routeMock },
                stubs: {
                    AppLayout: AppLayoutStub,
                    AnagraficaLayout: { template: '<div><slot /></div>' },
                    StoriaDellaScheda: StoriaStub,
                    TooltipProvider: { template: '<div><slot /></div>' },
                    Tooltip: { template: '<div><slot /></div>' },
                    TooltipTrigger: { template: '<div><slot /></div>' },
                    TooltipContent: { template: '<div><slot /></div>' },
                },
            },
        });
        expect(dettagli.findComponent(TestaSchedaAnagrafica).exists()).toBe(true);
        dettagli.unmount();

        expect(montaDocumenti().findComponent(TestaSchedaAnagrafica).exists()).toBe(true);
        wrapper?.unmount();
        wrapper = null;

        expect(montaAssemblee().findComponent(TestaSchedaAnagrafica).exists()).toBe(true);
    });
});

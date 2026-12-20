// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { defineComponent, h } from 'vue';
import { Permission } from '@/enums/Permission';

const statoPagina = vi.hoisted(() => ({
    url: '/admin/anagrafiche/7',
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
            assemblee_riepilogo: { totale: 7 },
            auth: { user: { roles: ['amministratore'], permissions: statoPagina.permessi } },
        },
    }),
}));

const routeMock = (nome: string, params?: Record<string, unknown>) => {
    if (params?.anagrafica) return `/${nome}/${params.anagrafica}`;
    if (params?.condominio) return `/${nome}/${params.condominio}`;
    return `/${nome}`;
};
(globalThis as Record<string, unknown>).route = routeMock;
(globalThis as Record<string, unknown>).ResizeObserver = class {
    observe() {}
    unobserve() {}
    disconnect() {}
};

const AnagraficheView = (await import('./AnagraficheView.vue')).default;
const NavSezione = (await import('@/components/NavSezione.vue')).default;

const StoriaStub = defineComponent({
    name: 'StoriaDellaScheda',
    props: ['tipo', 'id'],
    setup(props) {
        return () =>
            h('button', { type: 'button', 'data-testid': 'pulsante-storia', 'data-tipo': props.tipo, 'data-id': props.id }, 'Storia');
    },
});

function precede(prima: Element, dopo: Element): boolean {
    return Boolean(prima.compareDocumentPosition(dopo) & Node.DOCUMENT_POSITION_FOLLOWING);
}

let wrapper: VueWrapper | null = null;

function montaScheda(extra: Record<string, unknown> = {}) {
    window.history.pushState({}, '', '/admin/anagrafiche/7');
    wrapper = mount(AnagraficheView as never, {
        attachTo: document.body,
        props: {
            anagrafica: {
                id: 7,
                nome: 'Mario Rossi',
                indirizzo: 'Via Roma 12, int. 3',
                email: 'mario.rossi@example.com',
                email_secondaria: 'm.rossi.studio@example.com',
                pec: 'mario.rossi@pec.it',
                mezzo_convocazione: 'pec',
                pec_comunicata_il: '2026-03-02',
                telefono: '02 5412 8890',
                cellulare: '+39 338 412 9087',
                codice_fiscale: 'RSSMRA80A01H501U',
                tipologia_documento: 'id_card',
                numero_documento: 'CA 48291 XY',
                scadenza_documento: '2031-06-15',
                condomini: [
                    { id: 1, nome: 'Condominio Aurora' },
                    { id: 2, nome: 'Via Roma 12' },
                ],
                user: { id: 99, email: 'mario.rossi@example.com' },
            },
            immobili: [
                {
                    id: 10,
                    etichetta: 'Int. 3 (Appartamento, Piano 2)',
                    condominio: 'Via Roma 12',
                    tipologia: 'proprietario',
                    quota: 100,
                    attivo: true,
                    data_inizio: '2021-03-01',
                    data_fine: null,
                },
                {
                    id: 11,
                    etichetta: 'Box 14 (Autorimessa, Piano S1)',
                    condominio: 'Via Roma 12',
                    tipologia: 'proprietario',
                    quota: 50,
                    attivo: false,
                    data_inizio: '2018-01-01',
                    data_fine: '2021-02-28',
                },
            ],
            documenti_count: 2,
            assemblee_riepilogo: { totale: 7, condomini: 2, ultima: '15/12/2026' },
            ...extra,
        } as never,
        global: {
            mocks: { route: routeMock },
            stubs: {
                AppLayout: { template: '<div><slot /></div>' },
                StoriaDellaScheda: StoriaStub,
                TooltipProvider: { template: '<div><slot /></div>' },
                Tooltip: { template: '<div><slot /></div>' },
                TooltipTrigger: { template: '<div><slot /></div>' },
                TooltipContent: { template: '<div><slot /></div>' },
            },
        },
    });
    return wrapper;
}

beforeEach(() => {
    statoPagina.permessi = [
        Permission.ACCESS_ADMIN_PANEL,
        Permission.VIEW_ANAGRAFICHE,
        Permission.EDIT_ANAGRAFICHE,
        Permission.VIEW_ASSEMBLEE,
    ];
});

afterEach(() => {
    wrapper?.unmount();
    wrapper = null;
    document.body.innerHTML = '';
    window.history.pushState({}, '', '/');
});

describe('AnagraficheView — scheda persona rinnovata', () => {
    test('testa in una fila (Anagrafiche | Modifica dati, Storia, Guida 30 px), card del nome senza «Anagrafica in rubrica»', async () => {
        const w = montaScheda();

        const torna = w.get('[data-azione="torna-elenco"]');
        expect(torna.text()).toContain('Anagrafiche');
        expect(torna.classes()).toContain('h-[30px]');

        const modifica = w.get('header a');
        const storia = w.get('[data-testid="pulsante-storia"]');
        const guida = w.get('[data-azione="guida"]');

        expect(modifica.text()).toContain('Modifica dati');
        expect(modifica.classes()).toContain('h-[30px]');
        expect(guida.classes()).toContain('h-[30px]');
        expect(guida.classes()).toContain('bg-neutral-950');
        expect(precede(modifica.element, storia.element)).toBe(true);
        expect(precede(storia.element, guida.element)).toBe(true);

        const cardNome = w.get('[data-card-persona]');
        expect(cardNome.get('h1').text()).toBe('Mario Rossi');
        expect(cardNome.text()).toContain('RSSMRA80A01H501U');
        // I condomìni non stanno più nella testata (decisione 1448): sono nella card «Condomini».
        expect(cardNome.text()).not.toContain('Condominio Aurora');
        expect(cardNome.text()).not.toContain('Via Roma 12');
        expect(w.text()).toContain('Condominio Aurora');
        expect(w.text()).not.toContain('Anagrafica in rubrica');

        await guida.trigger('click');
        await flushPromises();
        expect(document.body.querySelector('[data-guida="scheda-anagrafica-studio"]')).not.toBeNull();
    });

    test('linguette su una riga scorrevole senza numero su Documenti, PEC senza badge, quote all’italiana e Vedi le sue assemblee senza «·»', () => {
        const w = montaScheda();

        const nav = w.findComponent(NavSezione).get('nav');
        expect(nav.classes()).toContain('flex-nowrap');
        expect(nav.classes()).toContain('overflow-x-auto');

        const tabDoc = nav.findAll('a').find((a) => a.text().includes('Documenti'))!;
        expect(tabDoc.text().trim()).toBe('Documenti');

        const tabAss = nav.findAll('a').find((a) => a.text().includes('Assemblee'))!;
        expect(tabAss.text()).toContain('7');

        // PEC: nessun badge PEC accanto all'indirizzo
        const rigaPec = w.get('[data-riga-pec]');
        expect(rigaPec.text()).toContain('mario.rossi@pec.it');
        expect(rigaPec.findAll('span').filter((s) => s.text().trim() === 'PEC')).toHaveLength(1); // solo l'etichetta

        // «Vedi le sue assemblee» su riga sua senza «·» davanti
        const rigaAssemblee = w.get('[data-testid="riga-assemblee"]');
        expect(rigaAssemblee.text().replace(/\s+/g, ' ')).not.toContain('· Vedi le sue assemblee');
        expect(rigaAssemblee.get('a').text()).toBe('Vedi le sue assemblee');

        // Quote all'italiana: «100 %», «50 %»
        const unita = w.get('[data-card-unita]').text();
        expect(unita).toMatch(/100\s%/);
        expect(unita).toMatch(/50\s%/);
        expect(unita).not.toContain('100%');
        expect(unita).not.toContain('50%');
    });

    test('«Convocazione delle assemblee» è una card a sé, con il titolo come «Recapiti e contatti» e «Unità immobiliari» e le sue tre righe (decisione 1448)', () => {
        const w = montaScheda();

        const sinistra = w.get('[data-card-unita]').element.parentElement!;
        const titoli = [...sinistra.querySelectorAll(':scope > section')].map((card) => card.querySelector('h2')?.textContent?.trim());
        expect(titoli).toEqual(['Recapiti e contatti', 'Convocazione delle assemblee', 'Unità immobiliari']);

        const recapiti = w.get('[data-card-recapiti]');
        expect(recapiti.text()).not.toContain('Convocazione delle assemblee');
        expect(recapiti.text()).not.toContain('Come si convoca');

        const convocazione = w.get('[data-testid="convocazione-della-persona"]');
        expect(convocazione.element.tagName).toBe('SECTION');
        expect(convocazione.get('h2').classes()).toEqual(recapiti.get('h2').classes());
        expect(convocazione.get('h2').element.parentElement!.className).toBe(recapiti.get('h2').element.parentElement!.className);
        const righe = convocazione.findAll('.divide-y > div').map((r) => [...r.element.children].map((c) => c.textContent!.replace(/\s+/g, ' ').trim()));
        expect(righe.map(([etichetta]) => etichetta)).toEqual(['Come si convoca', 'PEC comunicata dalla persona il', 'Assemblee']);
        expect(righe[0][1]).toBe('PEC');
        expect(righe[1][1]).toBe('02/03/2026');
    });

    test('formatta le quote decimali del server all’italiana: 100.00 → 100 %, 50.00 → 50 %, 33.3333 → 33,3333 %, 50.50 → 50,5 %', () => {
        const w = montaScheda({
            immobili: [
                { id: 1, etichetta: 'Int. 1', condominio: 'Via Roma 12', tipologia: 'proprietario', quota: '100.00', attivo: true, data_inizio: null, data_fine: null },
                { id: 2, etichetta: 'Int. 2', condominio: 'Via Roma 12', tipologia: 'proprietario', quota: '50.00', attivo: true, data_inizio: null, data_fine: null },
                { id: 3, etichetta: 'Int. 3', condominio: 'Via Roma 12', tipologia: 'proprietario', quota: '33.3333', attivo: true, data_inizio: null, data_fine: null },
                { id: 4, etichetta: 'Int. 4', condominio: 'Via Roma 12', tipologia: 'proprietario', quota: '50.50', attivo: true, data_inizio: null, data_fine: null },
            ],
        });

        const unita = w.get('[data-card-unita]').text();
        expect(unita).toMatch(/100\s%/);
        expect(unita).toMatch(/50\s%/);
        expect(unita).toMatch(/33,3333\s%/);
        expect(unita).toMatch(/50,5\s%/);
        expect(unita).not.toContain('100.00');
        expect(unita).not.toContain('50.00');
        expect(unita).not.toContain('33.3333');
        expect(unita).not.toContain('50.50');
    });
});

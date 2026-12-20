// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

const routerGet = vi.fn();
const chiGuarda = vi.hoisted(() => ({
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
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { get: (...args: unknown[]) => routerGet(...args), delete: vi.fn() },
    usePage: () => ({
        url: '/admin/anagrafiche/7/documenti',
        props: {
            flash: {},
            anagrafica: { id: 7 },
            assemblee_riepilogo: { totale: 7 },
            paginazione: { consentite: [10, 20, 50] },
            auth: { user: { roles: ['amministratore'], get permissions() { return chiGuarda.permessi; } } },
        },
    }),
}));

const routeMock = (nome: string, parametri?: Record<string, unknown>) =>
    `/${nome}${parametri?.anagrafica ? `/${parametri.anagrafica}` : ''}`;
(globalThis as Record<string, unknown>).route = routeMock;
(globalThis as Record<string, unknown>).ResizeObserver = class {
    observe() {}
    unobserve() {}
    disconnect() {}
};

const DocumentiList = (await import('./documenti/DocumentiList.vue')).default;
const AnagraficheAssemblee = (await import('./AnagraficheAssemblee.vue')).default;
const BarraPaginazioneElenco = (await import('@/components/BarraPaginazioneElenco.vue')).default;
const MenuFiltroSelect = (await import('@/components/MenuFiltroSelect.vue')).default;

let wrapper: VueWrapper | null = null;

beforeEach(() => {
    routerGet.mockReset();
    chiGuarda.permessi = [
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
});

describe('Grafica interna delle linguette Documenti e Assemblee', () => {
    test('nei documenti non c’è nessuna tabella e nelle due pagine nessun colore slate', () => {
        const sorgenteDocumenti = readFileSync(
            resolve(process.cwd(), 'resources/js/pages/anagrafiche/documenti/DocumentiList.vue'),
            'utf8',
        );
        const sorgenteCardDocumento = readFileSync(
            resolve(process.cwd(), 'resources/js/components/anagrafiche/CardDocumentoPersona.vue'),
            'utf8',
        );
        const sorgenteAssemblee = readFileSync(
            resolve(process.cwd(), 'resources/js/pages/anagrafiche/AnagraficheAssemblee.vue'),
            'utf8',
        );

        expect(sorgenteDocumenti).not.toMatch(/<Table\b|<table\b|components\/ui\/table/);
        expect(sorgenteDocumenti).not.toMatch(/\bslate-\d+/);
        expect(sorgenteCardDocumento).not.toMatch(/<Table\b|<table\b|components\/ui\/table/);
        expect(sorgenteCardDocumento).not.toMatch(/\bslate-\d+/);
        expect(sorgenteAssemblee).not.toMatch(/\bslate-\d+/);
        expect(sorgenteAssemblee).not.toContain('v-select');
        expect(sorgenteAssemblee).not.toContain('PagineDelRegistro');
    });

    test('DocumentiList mostra barra «N documenti» + «Carica documento» nero 30 px, una card per documento e BarraPaginazioneElenco con page e per_page', async () => {
        wrapper = mount(DocumentiList as never, {
            attachTo: document.body,
            props: {
                anagrafica: { id: 7, nome: 'Mario Rossi', codice_fiscale: 'RSSMRA80A01H501U' },
                documenti: [
                    {
                        id: 1,
                        name: "Carta d'identità",
                        description: 'Scade nel 2030',
                        mime_type: 'PDF',
                        created_at: '0 secondi fa',
                        created_at_data: '12/11/2026',
                        file_size: 1200000,
                        is_published: true,
                    },
                    {
                        id: 2,
                        name: 'Delega assemblea',
                        description: null,
                        mime_type: 'PDF',
                        created_at: '1 secondo fa',
                        created_at_data: '03/12/2026',
                        file_size: null,
                        is_published: false,
                    },
                ],
                meta: { current_page: 1, last_page: 2, per_page: 10, total: 14 },
                limiteFile: '10 MB',
            } as never,
            global: {
                mocks: { route: routeMock },
                stubs: {
                    AppLayout: { template: '<div><slot /></div>' },
                    AnagraficaLayout: { template: '<div><slot /></div>' },
                    TestaSchedaAnagrafica: true,
                    ConfirmDialog: true,
                    Alert: true,
                },
            },
        });

        expect(wrapper.find('table').exists()).toBe(false);
        expect(wrapper.findAll('[data-documento-card]')).toHaveLength(2);
        expect(wrapper.get('[data-conteggio-documenti]').text()).toBe('14 documenti');
        expect(wrapper.text()).toContain("Carta d'identità");
        expect(wrapper.text()).toContain('Scade nel 2030');
        expect(wrapper.text()).toContain('Pubblicato');
        expect(wrapper.text()).toContain('Non pubblicato');
        expect(wrapper.text()).toContain('Caricato il');
        expect(wrapper.text()).toContain('12/11/2026');
        expect(wrapper.text()).not.toContain('0 secondi fa');

        const carica = wrapper.get('[data-azione="carica-documento"]');
        expect(carica.classes()).toContain('h-[30px]');
        expect(carica.classes()).toContain('bg-neutral-950');

        const paginazione = wrapper.findComponent(BarraPaginazioneElenco);
        expect(paginazione.exists()).toBe(true);

        await wrapper.get('[data-paginazione="successiva"]').trigger('click');
        await flushPromises();
        expect(routerGet).toHaveBeenCalledWith(
            '/admin.anagrafiche.documenti.index/7',
            { page: 2, per_page: 10 },
            expect.objectContaining({ preserveState: true, preserveScroll: true }),
        );

        paginazione.vm.$emit('cambia-righe', 20);
        await flushPromises();
        expect(routerGet).toHaveBeenLastCalledWith(
            '/admin.anagrafiche.documenti.index/7',
            { page: 1, per_page: 20 },
            expect.objectContaining({ preserveState: true, preserveScroll: true }),
        );
    });

    test('AnagraficheAssemblee usa MenuFiltroSelect (Tutti i condomini, Tutti gli anni) e BarraPaginazioneElenco', () => {
        wrapper = mount(AnagraficheAssemblee as never, {
            attachTo: document.body,
            props: {
                anagrafica: { id: 7, nome: 'Mario Rossi', codice_fiscale: 'RSSMRA80A01H501U', mezzo_convocazione: 'pec' },
                riepilogo: { totale: 7, condomini: 2, ultima: '15/12/2026', puo_impugnare: { quante: 1, fino_al: '21/12/2026' } },
                righe: [],
                meta: { current_page: 1, last_page: 3, per_page: 20, total: 45 },
                condomini: [{ id: 3, nome: 'Via Roma 12' }],
                anni: [2026, 2025],
                filtri: { condominio: null, anno: null },
            } as never,
            global: {
                mocks: { route: routeMock },
                stubs: {
                    AppLayout: { template: '<div><slot /></div>' },
                    AnagraficaLayout: { template: '<div><slot /></div>' },
                    TestaSchedaAnagrafica: true,
                    ElencoAssembleeDellaPersona: true,
                },
            },
        });

        expect(wrapper.findAllComponents(MenuFiltroSelect)).toHaveLength(2);
        expect(wrapper.get('[data-testid="filtro-condominio"]').text()).toContain('Tutti i condomini');
        expect(wrapper.get('[data-testid="filtro-anno"]').text()).toContain('Tutti gli anni');
        expect(wrapper.findComponent(BarraPaginazioneElenco).exists()).toBe(true);
    });
});

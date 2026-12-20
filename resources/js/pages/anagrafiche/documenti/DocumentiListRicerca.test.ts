// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La ricerca nella linguetta «Documenti» della persona (`DocumentiList.vue`):
 * - campo «Cerca documento…» (`type="text"`, una sola crocetta per azzerare);
 * - invia `name` al server tornando a `page: 1` e tenendo `per_page`;
 * - svuotando la ricerca omette `name` (perché `AnagraficaDocumentoIndexRequest` valida `sometimes|string`);
 * - cambiando pagina o righe con ricerca attiva mantiene `name`;
 * - quando non trova niente mostra lo stato vuoto filtrato, senza pulsanti.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

const routerGet = vi.fn();
const filtriPagina = vi.hoisted(() => ({ name: undefined as string | undefined }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { get: (...args: unknown[]) => routerGet(...args), delete: vi.fn() },
    usePage: () => ({
        url: '/admin/anagrafiche/7/documenti',
        props: {
            flash: {},
            filters: { ...filtriPagina },
            anagrafica: { id: 7 },
            paginazione: { consentite: [10, 20, 50] },
            auth: {
                user: {
                    roles: ['amministratore'],
                    permissions: ['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Modifica anagrafiche'],
                },
            },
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

const DocumentiList = (await import('./DocumentiList.vue')).default;
const BarraPaginazioneElenco = (await import('@/components/BarraPaginazioneElenco.vue')).default;

const carta = {
    id: 3,
    name: "Carta d'identità",
    description: 'Scade nel 2030',
    mime_type: 'PDF',
    created_at: 'un mese fa',
    created_at_data: '02/12/2026',
    file_size: 1200000,
    is_published: true,
};

let w: VueWrapper | null = null;

function monta(opzioni: {
    documenti?: unknown[];
    meta?: { current_page: number; last_page: number; per_page: number; total: number };
    filters?: { name?: string | null };
} = {}) {
    w = mount(DocumentiList as never, {
        attachTo: document.body,
        props: {
            anagrafica: { id: 7, nome: 'Mario Rossi' },
            documenti: opzioni.documenti ?? [carta],
            meta: opzioni.meta ?? { current_page: 3, last_page: 4, per_page: 20, total: 65 },
            limiteFile: '10 MB',
            ...(opzioni.filters ? { filters: opzioni.filters } : {}),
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
    return w;
}

beforeEach(() => {
    vi.useFakeTimers();
    routerGet.mockReset();
    filtriPagina.name = undefined;
});

afterEach(() => {
    w?.unmount();
    w = null;
    vi.useRealTimers();
    document.body.innerHTML = '';
});

describe('Ricerca nella linguetta «Documenti»', () => {
    test('scrivere nel campo «Cerca documento…» invia name tornando a pagina 1 e tenendo per_page', async () => {
        const pagina = monta({ meta: { current_page: 3, last_page: 4, per_page: 20, total: 65 } });

        const campo = pagina.get<HTMLInputElement>('[data-campo="cerca-documenti"]');
        expect(campo.attributes('type')).toBe('text');
        expect(campo.attributes('placeholder')).toBe('Cerca documento…');
        expect(pagina.find('[data-azione="azzera-ricerca"]').exists()).toBe(false);

        await campo.setValue('carta');
        vi.advanceTimersByTime(350);
        await flushPromises();

        expect(routerGet).toHaveBeenCalledWith(
            '/admin.anagrafiche.documenti.index/7',
            { page: 1, per_page: 20, name: 'carta' },
            expect.objectContaining({
                only: ['documenti', 'meta', 'filters'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
            }),
        );
    });

    test('la crocetta svuota la ricerca, torna a pagina 1 tenendo per_page e non manda name vuoto', async () => {
        const pagina = monta({
            meta: { current_page: 2, last_page: 3, per_page: 20, total: 25 },
            filters: { name: 'delega' },
        });

        const campo = pagina.get<HTMLInputElement>('[data-campo="cerca-documenti"]');
        expect(campo.element.value).toBe('delega');

        await pagina.get('[data-azione="azzera-ricerca"]').trigger('click');
        await flushPromises();

        expect(campo.element.value).toBe('');
        expect(routerGet).toHaveBeenCalledWith(
            '/admin.anagrafiche.documenti.index/7',
            { page: 1, per_page: 20 },
            expect.objectContaining({ preserveState: true, preserveScroll: true, replace: true }),
        );
    });

    test('cambiare pagina o righe per pagina con ricerca attiva mantiene il parametro name', async () => {
        const pagina = monta({
            meta: { current_page: 1, last_page: 3, per_page: 20, total: 50 },
            filters: { name: 'contratto' },
        });

        const paginazione = pagina.findComponent(BarraPaginazioneElenco);
        paginazione.vm.$emit('cambia-pagina', 2);
        await flushPromises();

        expect(routerGet).toHaveBeenLastCalledWith(
            '/admin.anagrafiche.documenti.index/7',
            { page: 2, per_page: 20, name: 'contratto' },
            expect.objectContaining({ preserveState: true, preserveScroll: true }),
        );

        paginazione.vm.$emit('cambia-righe', 50);
        await flushPromises();

        expect(routerGet).toHaveBeenLastCalledWith(
            '/admin.anagrafiche.documenti.index/7',
            { page: 1, per_page: 50, name: 'contratto' },
            expect.objectContaining({ preserveState: true, preserveScroll: true }),
        );
    });

    test('quando la ricerca non trova documenti mostra lo stato vuoto filtrato senza pulsanti', () => {
        const pagina = monta({
            documenti: [],
            meta: { current_page: 1, last_page: 1, per_page: 10, total: 0 },
            filters: { name: 'inesistente' },
        });

        const vuoto = pagina.get('[data-stato-vuoto]');
        expect(vuoto.attributes('data-stato-vuoto-filtrato')).toBe('true');
        expect(vuoto.text()).toContain('Nessun documento trovato per questa ricerca.');
        expect(vuoto.text()).not.toContain('Nessun documento archiviato su questa persona.');
        expect(vuoto.findAll('button, a')).toHaveLength(0);
    });
});

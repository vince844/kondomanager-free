// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * «Chiedi una correzione» (compito 7, fase 6): l'elenco delle segnalazioni passa alla finestra `gia_scritta`, che arriva nei
 * dati quando si viene dal profilo (`PaginaSegnalazioni.gia_scritta`); la finestra è già aperta, come con «Nuova» della Casa.
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { elencoDelleSegnalazioni, giaScrittaDelCaso } from '@/lib/portale/casiDiProva';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number) => `${chiave}#${numero}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { name: 'Head', props: ['title'], template: '<div data-head />' },
    Link: { name: 'Link', props: ['href', 'prefetch'], template: '<a data-link :href="href"><slot /></a>' },
    usePage: () => ({ props: { auth: { user: { id: 1, name: 'Mario Rossi' } }, errors: {} }, url: '/user/segnalazioni' }),
}));
vi.mock('@/layouts/PortaleLayout.vue', () => ({
    default: { name: 'PortaleLayout', props: ['conteggi', 'nomePalazzo'], template: '<div data-layout><slot /></div>' },
}));
vi.mock('@/components/portale/segnalazioni/GuidaDelleSegnalazioni.vue', () => ({
    default: { name: 'GuidaDelleSegnalazioni', props: ['open'], template: '<div />' },
}));
vi.mock('@/components/portale/segnalazioni/FinestraNuovaSegnalazione.vue', () => ({
    default: { name: 'FinestraNuovaSegnalazione', props: ['open', 'nuova', 'giaScritta'], emits: ['update:open'], template: '<div data-finestra-finta />' },
}));
const rotta = vi.fn((nome?: string) => (nome === undefined ? { has: () => true, current: () => false } : `/${nome}`));
(globalThis as Record<string, unknown>).route = rotta;
(globalThis as Record<string, unknown>).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Elenco = (await import('./Elenco.vue')).default;

describe('l\'elenco con la segnalazione già scritta', () => {
    test('la finestra è aperta e riceve il testo già scritto; senza, riceve null', () => {
        const gia = giaScrittaDelCaso('con_assemblea');
        const con = mount(Elenco, { props: elencoDelleSegnalazioni('con_assemblea', { apriLaNuova: true, giaScritta: gia }) as never, global: { mocks: { route: rotta } } });
        const finestra = con.findComponent({ name: 'FinestraNuovaSegnalazione' });
        expect(finestra.props('open')).toBe(true);
        expect(finestra.props('giaScritta')).toEqual(gia);

        const senza = mount(Elenco, { props: elencoDelleSegnalazioni('con_assemblea') as never, global: { mocks: { route: rotta } } });
        expect(senza.findComponent({ name: 'FinestraNuovaSegnalazione' }).props('giaScritta')).toBeNull();
    });
});

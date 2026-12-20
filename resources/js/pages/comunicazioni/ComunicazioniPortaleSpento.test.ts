// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Le comunicazioni del pannello col portale dei condòmini spento (prop `portale`, dal server).
 *
 * - Nuova: al posto delle scelte «Pubblicata / Bozza / Programmata» la riga del server (`RigaDelPortaleSpento`); parte bozza, senza ora.
 * - In modifica una bozza o una programmata: la stessa riga, e parte bozza senza ora.
 * - In modifica una già pubblicata: resta pubblicata, le scelte non offrono «Programmata», e al posto di «Avvisa i destinatari» la riga che dice che
 *   non parte nessuna email.
 * - Col portale acceso, tutto come prima.
 *
 * Nella grafica nuova le scelte della pubblicazione sono i pulsanti `button[data-pub]` dentro `#stato`, non più la tendina `v-select`.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { shallowMount, type VueWrapper } from '@vue/test-utils';
import { router } from '@inertiajs/core';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<div />' },
    Link: { template: '<a><slot /></a>' },
    usePage: () => ({ props: { auth: { user: { id: 1, roles: ['amministratore'], permissions: [] } } } }),
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({
        generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasRole: () => true, hasPermission: () => true,
    }),
}));
vi.mock('axios', () => ({ default: { get: vi.fn(async () => ({ data: [] })) } }));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const ComunicazioniNew = (await import('./ComunicazioniNew.vue')).default;
const ComunicazioniEdit = (await import('./ComunicazioniEdit.vue')).default;
const RigaDelPortaleSpento = (await import('@/components/portale/RigaDelPortaleSpento.vue')).default;

const RIGA = 'Il portale dei condòmini è spento: la comunicazione resta nell\'archivio come bozza, nessun condòmino la vede e non parte nessuna email.';
const SPENTO = { acceso: false, riga: RIGA, url_interruttore: '/impostazioni/generali' };
const ACCESO = { acceso: true, riga: null, url_interruttore: '/impostazioni/generali' };
const PROGRAMMAZIONE = { puo_programmare: true, fuso: 'Europe/Rome', pianificatore_attivo: true, adesso: '2026-11-12T11:00' };
const montaggio = { global: { renderStubDefaultSlot: true, mocks: { route: (n: string) => `/${n}` } } };

const nuova = (portale: unknown) => shallowMount(ComunicazioniNew, {
    props: { condomini: [], anagrafiche: [], commenti_moderati_di_serie: true, programmazione: PROGRAMMAZIONE, portale } as never, ...montaggio,
});
const modifica = (portale: unknown, campi: Record<string, unknown> = {}) => shallowMount(ComunicazioniEdit, {
    props: {
        condomini: [], anagrafiche: [], programmazione: PROGRAMMAZIONE, portale,
        comunicazione: {
            id: 11, subject: 'Chiusura dell\'acqua', description: 'Martedì dalle 9 alle 12.', priority: 'media', is_private: false, is_published: false,
            is_approved: true, is_featured: false, can_comment: true, data_programmata: '2027-01-15T09:00',
            condomini: { options: [{ value: 3, label: 'Condominio Aurora' }], full: [] }, anagrafiche: [], ...campi,
        },
    } as never,
    ...montaggio,
});

const scelte = (w: VueWrapper) => w.findAll('#stato button[data-pub]').map((b) => b.attributes('data-pub'));
const scelta = (w: VueWrapper) => w.find('#stato button[data-pub][aria-checked="true"]').attributes('data-pub');
const senzaScelte = (w: VueWrapper) => !w.find('#stato').exists();
const righe = (w: VueWrapper) => w.findAllComponents(RigaDelPortaleSpento);
function invia(w: VueWrapper) {
    (w.vm as unknown as { $: { setupState: { submit: () => void } } }).$.setupState.submit();
}

beforeEach(() => {
    vi.spyOn(router, 'post').mockImplementation(() => undefined as never);
    vi.spyOn(router, 'put').mockImplementation(() => undefined as never);
    vi.mocked(router.post).mockClear();
    vi.mocked(router.put).mockClear();
});

describe('ComunicazioniNew col portale spento', () => {
    test('al posto della tendina la riga del server, e parte bozza senza ora', () => {
        const w = nuova(SPENTO);

        expect(senzaScelte(w)).toBe(true);
        expect(righe(w)).toHaveLength(1);
        expect(righe(w)[0].props('portale')).toEqual(SPENTO);

        invia(w);
        expect(vi.mocked(router.post).mock.calls.at(-1)![1]).toMatchObject({ is_published: false, data_programmata: null });
    });

    test('col portale acceso la tendina c\'è, con «Programmata», e nessuna riga', () => {
        const w = nuova(ACCESO);

        expect(scelte(w)).toEqual(expect.arrayContaining(['published', 'draft', 'scheduled']));
        expect(righe(w)).toHaveLength(0);
    });
});

describe('ComunicazioniEdit col portale spento', () => {
    test('una programmata resta bozza: la riga al posto della tendina, e parte senza ora', () => {
        const w = modifica(SPENTO);

        expect(senzaScelte(w)).toBe(true);
        expect(righe(w)[0].props('portale')).toEqual(SPENTO);
        expect(w.find('#avvisa_destinatari').exists()).toBe(false);

        invia(w);
        expect(vi.mocked(router.put).mock.calls.at(-1)![1]).toMatchObject({ is_published: false, data_programmata: null });
    });

    test('una già pubblicata resta pubblicata, senza «Programmata», e al posto dell\'avviso la riga che non parte nessuna email', () => {
        const w = modifica(SPENTO, { is_published: true, data_programmata: null });
        expect(scelte(w)).toEqual(expect.arrayContaining(['published', 'draft']));
        expect(scelte(w)).not.toContain('scheduled');
        expect(w.find('#avvisa_destinatari').exists()).toBe(false);
        expect(righe(w)).toHaveLength(1);
        expect(righe(w)[0].props('testo')).toBe('Il portale dei condòmini è spento: salvando non parte nessuna email ai destinatari.');

        invia(w);
        expect(vi.mocked(router.put).mock.calls.at(-1)![1]).toMatchObject({ is_published: true, avvisa_destinatari: false });
    });

    test('col portale acceso, come prima: la programmata resta programmata e «Avvisa i destinatari» c\'è', () => {
        const w = modifica(ACCESO);

        expect(scelta(w)).toBe('scheduled');
        expect(w.find('#avvisa_destinatari').exists()).toBe(true);
        expect(righe(w)).toHaveLength(0);
    });
});

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * Il telaio del portale con le pagine del compito 2: la voce del menu è evidenziata anche nelle pagine interne della sua
 * sezione. «Assemblee» (`user.assemblee.index`) lo è nella pagina di un'assemblea (`user.assemblee.show`), «Segnalazioni»
 * (`user.segnalazioni.index`) nella scheda di una segnalazione. La regola, in `PortaleLayout.vue`: una voce è in corso se
 * `route().current(<rotta>)`, oppure, per una rotta che finisce in `.index`, `route().current(<la stessa senza .index>.*)`.
 * «Casa» (`user.dashboard`) resta esatta. «Documenti» (`user.categorie-documenti.index`) è accesa anche in «Nuovo» e «Modifica» di un
 * documento, che sono `user.documenti.create` e `user.documenti.edit` (punto 31 della tappa 16): `altrePagineDellaVoce()` in
 * `lib/portale/menu.ts`.
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';

const stato = vi.hoisted(() => ({ corrente: 'user.assemblee.show' }));

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number) => `${chiave}#${numero}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<div />' },
    Link: { name: 'Link', props: ['href', 'method', 'as', 'prefetch'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({
        props: { auth: { user: { id: 1, name: 'Mario Rossi', email: 'mario.rossi@example.it', roles: ['utente'], permissions: ['Visualizza comunicazioni', 'Visualizza segnalazioni', 'Visualizza documenti archivio', 'Visualizza scadenze in agenda'] } } },
        url: '/user/assemblee/990801',
    }),
}));
vi.mock('@/composables/useAppearance', async () => {
    const { ref } = await import('vue');
    const appearance = ref('system');

    return { useAppearance: () => ({ appearance, updateAppearance: (v: string) => { appearance.value = v; } }), updateTheme: () => undefined, initializeTheme: () => undefined };
});

// Come Ziggy: `*` vale qualunque seguito.
const corrisponde = (modello: string, nome: string) => new RegExp(`^${modello.split('.').join('\\.').split('*').join('.*')}$`).test(nome);
const route = (nome?: string) =>
    nome === undefined ? { has: () => true, current: (n?: string) => (n === undefined ? stato.corrente : corrisponde(n, stato.corrente)) } : `/${nome}`;
(globalThis as Record<string, unknown>).route = route;
(globalThis as Record<string, unknown>).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const PortaleLayout = (await import('./PortaleLayout.vue')).default;

let w: VueWrapper | null = null;
const monta = () => {
    w = mount(PortaleLayout, {
        props: { conteggi: { assemblee: 1, documenti: 0 }, nomePalazzo: 'Condominio Via Roma 12' } as never,
        slots: { default: '<div data-pagina />' },
        attachTo: document.body,
        global: { mocks: { route } },
    });

    return w;
};
const inCorso = () => [...document.querySelectorAll('[data-telaio-alto] [aria-current="page"]')].map((a) => a.getAttribute('href'));

afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
});

describe('la voce in corso nelle pagine interne', () => {
    test('nella pagina di un\'assemblea è «Assemblee», e solo lei', () => {
        stato.corrente = 'user.assemblee.show';
        monta();

        expect(inCorso()).toEqual(['/user.assemblee.index']);
    });

    test('nella scheda di una segnalazione è «Segnalazioni»', () => {
        stato.corrente = 'user.segnalazioni.show.anteprima';
        monta();

        expect(inCorso()).toEqual(['/user.segnalazioni.index']);
    });

    test.each(['user.documenti.create', 'user.documenti.edit'])('in «Nuovo» e «Modifica» di un documento (%s) è «Documenti», e solo lei', (rotta) => {
        stato.corrente = rotta;
        monta();

        expect(inCorso()).toEqual(['/user.categorie-documenti.index']);
    });

    test('«Casa» resta esatta: una pagina che comincia con lo stesso nome non la evidenzia', () => {
        stato.corrente = 'user.dashboard.altro';
        monta();

        expect(inCorso()).toEqual([]);
    });
});

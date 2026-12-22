// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La testa della pagina iniziale (1.13.0-beta.6, Coda 1194, decisione 1605): sul computer il testo sta al centro dell'altezza del palazzo, non alla sua
 * base. Prima il titolo «Il tuo condominio, in un posto solo.» era allineato in basso (`items-end` e 56 px sotto il testo), e a 1440 px in alto a
 * sinistra restavano circa 170 px vuoti; centrato, il badge sta all'altezza della card «Rata di marzo». Il badge «Area riservata dei condòmini» resta.
 * Sul telefono non cambia niente: il testo è sopra il palazzo.
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Link: { template: '<a><slot /></a>' },
}));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const TestaPalazzo = (await import('./TestaPalazzo.vue')).default;

function monta() {
    return mount(TestaPalazzo, {
        props: { nome: 'Studio Bianchi Amministrazioni', sottotitolo: null, iniziali: 'SB', logoUrl: null, registrazioniAperte: false, area: null },
        global: { mocks: { route: (n: string) => `/${n}` } },
    });
}

describe('TestaPalazzo — il testo al centro del palazzo (Coda 1194)', () => {
    test('sul computer la griglia del testo e del palazzo centra in altezza, sul telefono resta com\'era', () => {
        const titolo = monta().get('h1');
        const colonnaDelTesto = titolo.element.parentElement as HTMLElement;
        const griglia = colonnaDelTesto.parentElement as HTMLElement;

        expect(griglia.classList).toContain('lg:items-center');
        expect(griglia.classList).toContain('items-end');
        expect(colonnaDelTesto.classList).not.toContain('lg:pb-14');
    });

    test('il badge «Area riservata dei condòmini» resta sopra il titolo', () => {
        const colonnaDelTesto = monta().get('h1').element.parentElement as HTMLElement;

        expect(colonnaDelTesto.firstElementChild?.textContent).toContain('Area riservata dei condòmini');
    });
});

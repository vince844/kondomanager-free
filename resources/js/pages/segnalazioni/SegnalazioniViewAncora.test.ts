// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La scheda di una segnalazione nel pannello: il riquadro dei commenti ha `id="commenti"`. La scheda di prima del portale (`user/SegnalazioniView.vue`)
 * non c'è più dalla 1.13.0-beta.5: il portale ha `pages/portale/segnalazioni/Segnalazione.vue`.
 *
 * La pagina «Commenti» del pannello (Coda 657) porta alla scheda con `…#commenti`, e le email dei commenti puntano allo stesso
 * indirizzo (punto 8 della Coda 588). Le comunicazioni ce l'hanno già (`ComunicazioniView.vue`); le segnalazioni no.
 *
 * Il portale (D3 dello scettico della tappa 12): le schede di F, la segnalazione e la comunicazione, hanno il riquadro dei commenti ma non l'ancora,
 * e le email del condòmino portano alla scheda senza `#commenti` (`App\Support\Commenti\AncoraDeiCommenti`). Se una scheda del portale avrà
 * l'ancora, la sua riga qui diventa rossa: allora l'email del condòmino la può chiedere di nuovo.
 */

import { describe, expect, test, vi } from 'vitest';
import { mount, shallowMount } from '@vue/test-utils';
import { comunicazioneDelCaso, paginaDellaSegnalazione } from '@/lib/portale/casiDiProva';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => chiave,
    transChoice: (chiave: string) => chiave,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<div />' },
    Link: { template: '<a><slot /></a>' },
    usePage: () => ({ props: { auth: { user: { id: 1, roles: ['amministratore'], permissions: [] } }, errors: {} }, url: '/' }),
}));
vi.mock('@/layouts/PortaleLayout.vue', () => ({
    default: { name: 'PortaleLayout', props: ['conteggi', 'nomePalazzo'], template: '<div data-layout><slot /></div>' },
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasPermission: () => false, hasRole: () => false }),
}));
const rotta = (nome?: string) => (nome === undefined ? { has: () => true, current: () => false } : `/${nome}`);
(globalThis as Record<string, unknown>).route = rotta;
(globalThis as Record<string, unknown>).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const ViewPannello = (await import('./SegnalazioniView.vue')).default;

const segnalazione = {
    id: 9, subject: 'Il cancello non chiude', description: 'Da due giorni', priority: 'media', stato: 'aperta',
    is_private: false, is_published: true, is_approved: true, is_locked: false, created_at: 'ieri', can_comment: true,
    created_by: { user: { name: 'Mario Rossi' } },
    condominio: { option: { value: 3, label: 'Condominio Aurora' }, full: { nome: 'Condominio Aurora' } },
    anagrafiche: [], commenti: [], commentiInAttesa: [],
};
const commenti_config = { can_comment: true, can_create: true, can_moderate: false, can_publish: true };

describe('SegnalazioniView — l\'ancora dei commenti', () => {
    test.each([
        ['il pannello', ViewPannello],
    ])('%s: il riquadro dei commenti ha id="commenti"', (_nome, Vista) => {
        const w = shallowMount(Vista as never, {
            props: { segnalazione, commenti_config } as never,
            global: { renderStubDefaultSlot: true, mocks: { route: (n: string) => `/${n}` } },
        });

        const ancora = w.find('#commenti');
        expect(ancora.exists()).toBe(true);
        expect(ancora.findComponent({ name: 'ListaCommenti' }).exists()).toBe(true);
    });
});

describe('le schede del portale — i commenti ci sono, l\'ancora no', () => {
    test.each([
        ['la segnalazione', () => import('@/pages/portale/segnalazioni/Segnalazione.vue'), () => paginaDellaSegnalazione(990933)],
        ['la comunicazione', () => import('@/pages/portale/bacheca/Comunicazione.vue'), () => comunicazioneDelCaso('con_assemblea', 991001)],
    ])('il portale, %s: il riquadro dei commenti c\'è, senza id="commenti"', async (_nome, carica, props) => {
        const w = mount((await carica()).default as never, { props: props() as never, global: { mocks: { route: rotta } } });

        expect(w.find('[data-riquadro="commenti"]').exists()).toBe(true);
        expect(w.find('#commenti').exists()).toBe(false);
    });
});

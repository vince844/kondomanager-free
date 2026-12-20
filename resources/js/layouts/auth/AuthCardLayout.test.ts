// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Le pagine d'ingresso (accesso, registrazione, password dimenticata): sopra la card il logo dello studio di Impostazioni › Generali (decisione 1341),
 * alto al massimo 48 pixel e largo 260, senza deformarlo, nel tema scuro su un fondo bianco; senza, il «Km». La nota di licenza resta sempre.
 */
import { mount } from '@vue/test-utils';
import { describe, expect, test, vi } from 'vitest';

const stato = vi.hoisted(() => ({ logo: null as string | null }));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ props: { logo_online: { logo: stato.logo, icona: null } } }),
}));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const AuthCardLayout = (await import('./AuthCardLayout.vue')).default;
const monta = () => mount(AuthCardLayout, { props: { title: 'Accedi' }, global: { mocks: { route: (nome: string) => `/${nome}` }, stubs: { NotaDiLicenza: { template: '<p data-nota-licenza>KondoManager</p>' } } } });

describe('AuthCardLayout — il logo sopra la card', () => {
    test('senza il logo dello studio c\'è il «Km»', () => {
        stato.logo = null;
        const w = monta();
        expect(w.find('[data-logo-km]').exists()).toBe(true);
        expect(w.find('[data-logo-studio]').exists()).toBe(false);
        expect(w.find('[data-nota-licenza]').exists()).toBe(true);
    });

    test('con il logo dello studio: alto al massimo 48 pixel e largo 260, senza deformarlo, su un fondo bianco nel tema scuro; la nota resta', () => {
        stato.logo = '/storage/settings/logo-online/abc.png';
        const w = monta();
        const img = w.get('img[data-logo-studio]');
        expect(img.attributes('src')).toBe('/storage/settings/logo-online/abc.png');
        expect(img.classes()).toEqual(expect.arrayContaining(['max-h-12', 'max-w-[260px]', 'object-contain', 'dark:bg-white']));
        expect(w.find('[data-logo-km]').exists()).toBe(false);
        expect(w.get('a').attributes('href')).toBe('/home');
        expect(w.find('[data-nota-licenza]').exists()).toBe(true);
    });

    test('un logo che il browser non apre lascia il posto al «Km»', async () => {
        stato.logo = '/storage/settings/logo-online/non-ce.png';
        const w = monta();
        await w.get('img[data-logo-studio]').trigger('error');
        expect(w.find('[data-logo-km]').exists()).toBe(true);
    });
});

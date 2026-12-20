// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', () => ({
    Link: {
        props: ['href'],
        template: '<a :href="href" v-bind="$attrs"><slot /></a>',
    },
    usePage: () => ({
        url: '/settings/profile',
        props: {
            auth: {
                user: { name: 'Vincenzo Vecchio', email: 'studio@example.com' },
            },
        },
    }),
}));

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => chiave,
}));

// Chi guarda: lo studio («admin») o il condòmino («user»), che per ora non vede la guida dello studio (fino alla tappa 11 della 1.13.0-beta.5).
const ruolo = { prefisso: 'admin' as 'admin' | 'user' };

vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({
        generatePath: (percorso: string) => `/${ruolo.prefisso}/${percorso}`,
        getRolePrefix: () => ruolo.prefisso,
    }),
}));

const SettingsLayout = (await import('./Layout.vue')).default;

const stubs = {
    GuidaDelProfiloStudio: {
        props: ['open'],
        template: '<div data-guida-stub :data-aperta="open ? \'si\' : \'no\'" />',
    },
};

describe('SettingsLayout', () => {
    test('mostra la barra bianca compatta con le 4 schede reali, senza pulsante Aspetto e con Guida nera', () => {
        const w = mount(SettingsLayout, {
            slots: { default: '<div data-contenuto>Contenuto</div>' },
            global: { stubs },
        });

        const nav = w.get('[data-nav-profilo]');
        expect(nav.classes()).toContain('bg-card');

        const link = w.findAll('[data-nav-profilo] a');
        expect(link.map((a) => a.attributes('href'))).toEqual([
            '/settings/profile',
            '/settings/password',
            '/settings/two-factor',
            '/admin/settings/notifications',
        ]);
        expect(link[0].attributes('aria-current')).toBe('page');
        expect(link[0].classes()).toContain('bg-neutral-950');
        expect(w.find('h1.sr-only').exists()).toBe(true);
        expect(w.find('[data-azione="aspetto"]').exists()).toBe(false);
        expect(w.get('[data-azione="guida"]').classes()).toContain('bg-neutral-950');
    });

    test('il pulsante Guida apre il cassetto laterale della guida del profilo', async () => {
        const w = mount(SettingsLayout, { global: { stubs } });

        expect(w.get('[data-guida-stub]').attributes('data-aperta')).toBe('no');
        await w.get('[data-azione="guida"]').trigger('click');
        expect(w.get('[data-guida-stub]').attributes('data-aperta')).toBe('si');
    });

    test('il condòmino non vede la guida dello studio, e le schede restano (la sua guida arriva con il portale)', () => {
        ruolo.prefisso = 'user';
        try {
            const w = mount(SettingsLayout, { global: { stubs } });
            expect(w.find('[data-azione="guida"]').exists()).toBe(false);
            expect(w.find('[data-guida-stub]').exists()).toBe(false);
            expect(w.findAll('[data-nav-profilo] a').map((a) => a.attributes('href'))).toContain('/user/settings/notifications');
        } finally {
            ruolo.prefisso = 'admin';
        }
    });
});

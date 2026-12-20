// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { useMenuAmministratore } from '@/composables/useMenuAmministratore';

vi.mock('@/layouts/gestionale/GestionaleHeaderLayout.vue', () => ({
    default: {
        name: 'GestionaleHeaderLayout',
        props: ['breadcrumbs'],
        template:
            '<div data-layout-gestionale="alto"><div data-slot-cond><slot name="breadcrumb-condominio" /></div><div data-slot-es><slot name="breadcrumb-esercizio" /></div><slot /></div>',
    },
}));

vi.mock('@/layouts/gestionale/GestionaleSidebarLayout.vue', () => ({
    default: {
        name: 'GestionaleSidebarLayout',
        props: ['breadcrumbs'],
        template:
            '<div data-layout-gestionale="lato"><div data-slot-cond><slot name="breadcrumb-condominio" /></div><div data-slot-es><slot name="breadcrumb-esercizio" /></div><slot /></div>',
    },
}));

vi.mock('@/components/FinestraAspettoPannello.vue', () => ({
    default: { name: 'FinestraAspettoPannello', template: '<div data-finestra-aspetto />' },
}));

vi.mock('@/components/ui/toast', () => ({
    Toaster: { name: 'Toaster', template: '<div data-toaster />' },
}));

const GestionaleLayout = (await import('./GestionaleLayout.vue')).default;

beforeEach(() => {
    window.localStorage.clear();
    const { impostaMenu } = useMenuAmministratore();
    impostaMenu('alto');
});

describe('GestionaleLayout — segue la preferenza Aspetto (in alto / di lato)', () => {
    test('con menu "alto" monta il layout con barra in alto e passa gli slot', () => {
        const w = mount(GestionaleLayout, {
            slots: {
                default: '<p>Contenuto gestionale</p>',
                'breadcrumb-condominio': '<span>Selettore condominio</span>',
                'breadcrumb-esercizio': '<span>Selettore esercizio</span>',
            },
        });

        expect(w.find('[data-layout-gestionale="alto"]').exists()).toBe(true);
        expect(w.find('[data-layout-gestionale="lato"]').exists()).toBe(false);
        expect(w.find('[data-finestra-aspetto]').exists()).toBe(true);
        expect(w.text()).toContain('Contenuto gestionale');
        expect(w.get('[data-slot-cond]').text()).toContain('Selettore condominio');
        expect(w.get('[data-slot-es]').text()).toContain('Selettore esercizio');
    });

    test('con menu "lato" monta il layout con barra laterale e reagisce subito al cambio', async () => {
        const { impostaMenu } = useMenuAmministratore();
        const w = mount(GestionaleLayout, {
            slots: {
                default: '<p>Contenuto gestionale</p>',
                'breadcrumb-condominio': '<span>Selettore condominio</span>',
                'breadcrumb-esercizio': '<span>Selettore esercizio</span>',
            },
        });

        expect(w.find('[data-layout-gestionale="alto"]').exists()).toBe(true);

        impostaMenu('lato');
        await w.vm.$nextTick();

        expect(w.find('[data-layout-gestionale="lato"]').exists()).toBe(true);
        expect(w.find('[data-layout-gestionale="alto"]').exists()).toBe(false);
        expect(w.get('[data-slot-cond]').text()).toContain('Selettore condominio');
        expect(w.get('[data-slot-es]').text()).toContain('Selettore esercizio');
        expect(w.find('[data-finestra-aspetto]').exists()).toBe(true);
    });
});

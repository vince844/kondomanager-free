// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { Permission } from '@/enums/Permission';

const stato = vi.hoisted(() => ({
    permessi: [] as string[],
    ruoli: ['amministratore'] as string[],
    url: '/admin/gestionale/5',
    esercizio: { id: 3, nome: 'Esercizio 2026', stato: 'aperto' } as
        | { id: number; nome: string; stato: 'aperto' | 'chiuso' }
        | undefined,
    updateAvailable: false,
    name: 'KondoManager' as string | null,
    studioNome: null as string | null,
}));

vi.mock('@inertiajs/vue3', () => ({
    Link: {
        name: 'Link',
        props: ['href'],
        template: '<a :href="href"><slot /></a>',
    },
    usePage: () => ({
        url: stato.url,
        props: {
            name: stato.name,
            studio_nome: stato.studioNome,
            auth: {
                user: {
                    id: 1,
                    name: 'Mario Rossi',
                    email: 'mario@example.it',
                    roles: stato.ruoli,
                    permissions: stato.permessi,
                },
            },
            condominio: {
                id: 5,
                nome: 'Condominio Via Roma 12',
            },
            esercizio: stato.esercizio,
            system_update: { available: stato.updateAvailable },
        },
    }),
}));

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => chiave,
}));

import GestionaleSidebar from './GestionaleSidebar.vue';
import { useMenuAmministratore } from '@/composables/useMenuAmministratore';

const passa = { template: '<div><slot /></div>' };
const stubs = {
    AppLogoIcon: true,
    UserMenuContent: true,
    Avatar: passa,
    AvatarFallback: passa,
    AvatarImage: true,
    DropdownMenu: passa,
    DropdownMenuContent: passa,
    DropdownMenuTrigger: passa,
    TooltipProvider: passa,
    Tooltip: passa,
    TooltipTrigger: passa,
    TooltipContent: passa,
};

beforeEach(() => {
    window.localStorage.clear();
    stato.permessi = [
        Permission.ACCESS_ADMIN_PANEL,
        Permission.VIEW_CONDOMINI,
        Permission.VIEW_ASSEMBLEE,
        Permission.MANAGE_GENERAL_SETTINGS,
    ];
    stato.ruoli = ['amministratore'];
    stato.url = '/admin/gestionale/5';
    stato.esercizio = { id: 3, nome: 'Esercizio 2026', stato: 'aperto' };
    stato.updateAvailable = false;
    stato.name = 'KondoManager';
    stato.studioNome = null;
    const { impostaRidotta } = useMenuAmministratore();
    impostaRidotta(false);
});

describe('GestionaleSidebar — modalità estesa, compatta, permessi e voce attiva', () => {
    test('in modalità estesa mostra contesto condominio, tutte le voci consentite e palette neutra', () => {
        const w = mount(GestionaleSidebar, { global: { stubs } });
        const aside = w.get('aside[data-sidebar-gestionale]');

        expect(aside.attributes('data-compatta')).toBe('no');
        expect(aside.classes()).toContain('w-[248px]');
        expect(w.get('[data-contesto-condominio]').text()).toContain('Condominio Via Roma 12');
        expect(w.get('[data-contesto-condominio]').text()).toContain('Esercizio 2026');

        const link = w.findAll('nav a').map((a) => a.attributes('href'));
        expect(link).toContain('/admin/gestionale/5');
        expect(link).toContain('/admin/gestionale/5/struttura');
        expect(link).toContain('/admin/gestionale/5/immobili');
        expect(link).toContain('/admin/gestionale/5/tabelle');
        expect(link).toContain('/admin/gestionale/5/assemblee');
        expect(link).toContain('/admin/gestionale/5/esercizi');
        expect(link).toContain('/admin/gestionale/5/esercizi/3/gestioni');
        expect(link).toContain('/admin/gestionale/5/esercizi/3/piani-conti');
        expect(link).toContain('/admin/gestionale/5/esercizi/3/piani-rate');
        expect(link).toContain('/admin/gestionale/5/movimenti');
        expect(link).toContain('/impostazioni');

        expect(aside.html()).not.toContain('indigo-');
        expect(aside.html()).not.toContain('amber-');
    });

    test('in modalità compatta riduce a sole icone (w-[76px]) e il pulsante espandi/comprimi aggiorna lo stato condiviso', async () => {
        const { ridotta, impostaRidotta } = useMenuAmministratore();
        impostaRidotta(true);

        const w = mount(GestionaleSidebar, { global: { stubs } });
        const aside = w.get('aside[data-sidebar-gestionale]');

        expect(aside.attributes('data-compatta')).toBe('si');
        expect(aside.classes()).toContain('w-[76px]');
        expect(w.find('[data-contesto-condominio]').exists()).toBe(false);

        await w.get('button[data-azione="espandi-sidebar"]').trigger('click');
        expect(ridotta.value).toBe(false);
        expect(aside.attributes('data-compatta')).toBe('no');

        await w.get('button[data-azione="comprimi-sidebar"]').trigger('click');
        expect(ridotta.value).toBe(true);
        expect(aside.attributes('data-compatta')).toBe('si');
    });

    test('rispetta i permessi su Assemblee', () => {
        stato.permessi = [Permission.ACCESS_ADMIN_PANEL];

        const w = mount(GestionaleSidebar, { global: { stubs } });
        const link = w.findAll('nav a').map((a) => a.attributes('href'));

        expect(link).not.toContain('/admin/gestionale/5/assemblee');
    });

    // «Impostazioni» c'è per tutti, come nella barra in alto del gestionale (`GestionaleHeader.vue`): chi passa a «Di lato» non perde la voce.
    test('«Impostazioni» c\'è per il collaboratore, che vede gli utenti', () => {
        stato.ruoli = ['collaboratore'];
        stato.permessi = [Permission.ACCESS_ADMIN_PANEL, Permission.VIEW_USERS];

        expect(mount(GestionaleSidebar, { global: { stubs } }).findAll('nav a').map((a) => a.attributes('href'))).toContain('/impostazioni');
    });

    test('«Impostazioni» c\'è anche per chi non ha nessuno dei permessi delle schede, come nella barra in alto del gestionale', () => {
        stato.ruoli = ['osservatore'];
        stato.permessi = [Permission.ACCESS_ADMIN_PANEL, Permission.VIEW_CONDOMINI];

        expect(mount(GestionaleSidebar, { global: { stubs } }).findAll('nav a').map((a) => a.attributes('href'))).toContain('/impostazioni');
    });

    test('evidenzia la voce giusta anche nelle sottopagine di Struttura, Movimenti e Piani rate', () => {
        const casi: Array<[string, string]> = [
            ['/admin/gestionale/5', '/admin/gestionale/5'],
            ['/admin/gestionale/5/palazzine', '/admin/gestionale/5/struttura'],
            ['/admin/gestionale/5/casse', '/admin/gestionale/5/struttura'],
            ['/admin/gestionale/5/fatture', '/admin/gestionale/5/movimenti'],
            ['/admin/gestionale/5/esercizi/3/rendiconto', '/admin/gestionale/5/movimenti'],
            ['/admin/gestionale/5/esercizi/3/piani-rate/9', '/admin/gestionale/5/esercizi/3/piani-rate'],
            ['/admin/gestionale/5/esercizi', '/admin/gestionale/5/esercizi'],
        ];

        for (const [url, attesa] of casi) {
            stato.url = url;
            const w = mount(GestionaleSidebar, { global: { stubs } });
            const attive = w.findAll('nav a[aria-current="page"]').map((a) => a.attributes('href'));
            expect(attive, `URL ${url}`).toEqual([attesa]);
        }
    });

    test('senza esercizio nelle props resta utilizzabile e non genera indirizzi con undefined', () => {
        stato.esercizio = undefined;

        const w = mount(GestionaleSidebar, { global: { stubs } });
        const link = w.findAll('nav a').map((a) => a.attributes('href') ?? '');

        expect(link.length).toBeGreaterThan(5);
        expect(link.every((href) => !href.includes('undefined'))).toBe(true);
    });

    test('mostra il logo AppLogoIcon, KondoManager e nome dello studio sotto quando presente', () => {
        stato.studioNome = 'Studio Vecchio';

        const w = mount(GestionaleSidebar, { global: { stubs } });
        expect(w.get('[data-logo-sidebar] app-logo-icon-stub').exists()).toBe(true);
        expect(w.text()).toContain('KondoManager');
        expect(w.get('[data-nome-studio-sidebar]').text().trim()).toBe('Studio Vecchio');
    });
});

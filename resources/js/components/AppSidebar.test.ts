// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { Permission } from '@/enums/Permission';

const stato = vi.hoisted(() => ({
    permessi: [] as string[],
    ruoli: [] as string[],
    inboxCount: 126,
    allegatiInAttesa: 1,
    url: '/admin/dashboard',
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
            inbox_count: stato.inboxCount,
            allegati_in_attesa: stato.allegatiInAttesa,
            system_update: { available: false },
        },
    }),
}));

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => chiave,
}));

(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

import AppSidebar from './AppSidebar.vue';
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
        Permission.VIEW_EVENTS,
        Permission.VIEW_CONDOMINI,
        Permission.VIEW_ATTACHMENTS_SEGNALAZIONI,
    ];
    stato.ruoli = [];
    stato.inboxCount = 126;
    stato.allegatiInAttesa = 1;
    stato.url = '/admin/dashboard';
    stato.name = 'KondoManager';
    stato.studioNome = null;
    const { impostaRidotta } = useMenuAmministratore();
    impostaRidotta(false);
});

describe('AppSidebar — spaziatura modalità compatta, conteggio esatto e palette di grigi', () => {
    test('in modalità compatta mostra il numero reale (es. 126, mai 99+), spaziature ariose e palette neutra', () => {
        const { impostaRidotta } = useMenuAmministratore();
        impostaRidotta(true);

        const w = mount(AppSidebar, { global: { stubs } });
        const aside = w.get('aside[data-sidebar-admin]');
        expect(aside.attributes('data-compatta')).toBe('si');
        expect(aside.classes()).toContain('w-[76px]');

        const listaVoci = w.get('[data-lista-voci]');
        expect(listaVoci.classes()).toContain('space-y-1.5');

        const badges = w.findAll('[data-badge-sidebar]');
        expect(badges).toHaveLength(2);
        expect(badges[0].text()).toBe('126');
        expect(badges[1].text()).toBe('1');
        expect(badges[0].attributes('class')).toBe(badges[1].attributes('class'));
        expect(badges[0].classes()).toContain('left-[18px]');
        expect(badges[0].classes()).toContain('ring-2');
        expect(aside.html()).not.toContain('indigo-');
        expect(aside.html()).not.toContain('amber-');
    });

    test('in modalità estesa mostra il numero reale (126) senza troncamento a 99+', () => {
        const w = mount(AppSidebar, { global: { stubs } });
        expect(w.text()).toContain('126');
        expect(w.text()).not.toContain('99+');
        expect(w.html()).not.toContain('indigo-');
    });

    test('lo studio vede «Da fare» nella barra laterale; un condòmino senza accesso al pannello di amministrazione no', () => {
        // Il nome è «Da fare» (decisione 1394): la voce porta alla pagina dei compiti, con il numero.
        const studio = mount(AppSidebar, { global: { stubs } });
        expect(studio.text()).toContain('Da fare');
        expect(studio.text()).not.toContain('Action inbox');
        expect(studio.find('a[href="/admin.inbox"]').text()).toContain('Da fare');
        studio.unmount();

        stato.permessi = [
            Permission.VIEW_EVENTS,
            Permission.VIEW_COMUNICAZIONI,
            Permission.VIEW_SEGNALAZIONI,
        ];
        stato.url = '/user/dashboard';

        const w = mount(AppSidebar, { global: { stubs } });
        expect(w.text()).not.toContain('Da fare');
        expect(w.find('a[href="/admin.inbox"]').exists()).toBe(false);
    });

    test('mostra il logo AppLogoIcon, titolo KondoManager e nome dello studio sotto quando configurato', () => {
        stato.studioNome = 'Studio Vecchio';

        const w = mount(AppSidebar, { global: { stubs } });
        expect(w.get('[data-logo-sidebar] app-logo-icon-stub').exists()).toBe(true);
        expect(w.text()).toContain('KondoManager');
        expect(w.get('[data-nome-studio-sidebar]').text().trim()).toBe('Studio Vecchio');

        const { impostaRidotta } = useMenuAmministratore();
        impostaRidotta(true);
        const wCompatta = mount(AppSidebar, { global: { stubs } });
        expect(wCompatta.get('[data-logo-sidebar] app-logo-icon-stub').exists()).toBe(true);
        expect(wCompatta.find('[data-nome-studio-sidebar]').exists()).toBe(false);
    });

    test('senza studio_nome usa il nome applicazione solo se diverso da KondoManager', () => {
        stato.studioNome = null;
        stato.name = 'KondoManager';
        const wDefault = mount(AppSidebar, { global: { stubs } });
        expect(wDefault.find('[data-nome-studio-sidebar]').exists()).toBe(false);

        stato.name = 'Studio Bianchi';
        const wCustom = mount(AppSidebar, { global: { stubs } });
        expect(wCustom.get('[data-nome-studio-sidebar]').text().trim()).toBe('Studio Bianchi');
    });
});

/**
 * «Impostazioni» con il menu di lato: la stessa condizione del menu in alto (`AppHeaderImpostazioni.test.ts`), così chi passa a «Di lato» non perde
 * la voce. Il collaboratore, che vede gli utenti, la trova; chi non può aprire nessuna scheda no.
 */
describe('AppSidebar — la voce «Impostazioni»', () => {
    function voci(permessi: string[], ruoli: string[]): string[] {
        stato.permessi = permessi;
        stato.ruoli = ruoli;

        return mount(AppSidebar, { global: { stubs } }).findAll('a').map((a) => a.attributes('href') ?? '');
    }

    test('c\'è per il collaboratore, che vede gli utenti', () => {
        expect(voci([Permission.ACCESS_ADMIN_PANEL, Permission.VIEW_USERS], ['collaboratore'])).toContain('/impostazioni');
    });

    test('c\'è per chi gestisce le impostazioni generali, per chi vede il registro e per l\'amministratore', () => {
        expect(voci([Permission.ACCESS_ADMIN_PANEL, Permission.MANAGE_GENERAL_SETTINGS], ['tecnico'])).toContain('/impostazioni');
        expect(voci([Permission.ACCESS_ADMIN_PANEL, Permission.VIEW_REGISTRO_MODIFICHE], ['revisore'])).toContain('/impostazioni');
        expect(voci([Permission.ACCESS_ADMIN_PANEL], ['amministratore'])).toContain('/impostazioni');
    });

    test('non c\'è per chi non ha nessuno dei permessi delle schede', () => {
        expect(voci([Permission.ACCESS_ADMIN_PANEL, Permission.VIEW_CONDOMINI], ['osservatore'])).not.toContain('/impostazioni');
        // Il registro non vale per i ruoli del portale, come nella sua pagina.
        expect(voci([Permission.VIEW_REGISTRO_MODIFICHE], ['utente'])).not.toContain('/impostazioni');
    });
});

describe('AppSidebar — l\'avatar in fondo', () => {
    test('senza il puntino verde «in linea», nello studio e nel gestionale: chi è collegato non si vede ancora (decisione 1559)', () => {
        const { impostaRidotta } = useMenuAmministratore();
        impostaRidotta(true);
        const w = mount(AppSidebar, { global: { stubs } });

        expect(w.get('[data-profilo-sidebar]').html()).not.toContain('bg-emerald-500');
        for (const file of ['resources/js/components/AppSidebar.vue', 'resources/js/components/GestionaleSidebar.vue']) {
            expect(readFileSync(resolve(process.cwd(), file), 'utf8'), file).not.toContain('rounded-full bg-emerald-500');
        }
    });
});

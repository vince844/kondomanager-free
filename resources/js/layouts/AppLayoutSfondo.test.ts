// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { ref } from 'vue';
import { ancoraVecchio } from '@/lib/cartelleAncoraVecchie';

const menuCorrente = ref<'alto' | 'lato'>('alto');

vi.mock('@/composables/useMenuAmministratore', () => ({
    useMenuAmministratore: () => ({
        menu: menuCorrente,
    }),
}));

vi.mock('@inertiajs/vue3', () => ({
    Link: {
        name: 'Link',
        props: ['href'],
        template: '<a :href="href"><slot /></a>',
    },
    usePage: () => ({
        props: {
            // Un utente dello studio: per il condòmino `AppLayout` resta con il menu in alto (`AppLayoutCondomino.test.ts`).
            auth: { user: { name: 'Mario Rossi', email: 'mario@studio.it', avatar: null, roles: ['amministratore'], permissions: [] } },
        },
    }),
}));

vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({
        generatePath: (nome: string) => `/${nome}`,
    }),
}));

vi.mock('@/components/AppHeader.vue', () => ({
    default: { name: 'AppHeader', template: '<header data-barra-alta />' },
}));

vi.mock('@/components/AppSidebar.vue', () => ({
    default: { name: 'AppSidebar', template: '<aside data-sidebar />' },
}));

vi.mock('@/components/AppShell.vue', () => ({
    default: { name: 'AppShell', template: '<div data-shell><slot /></div>' },
}));

vi.mock('@/components/AppContent.vue', () => ({
    default: { name: 'AppContent', template: '<main data-app-content class="mx-auto max-w-7xl"><slot /></main>' },
}));

vi.mock('@/components/Footer.vue', () => ({
    default: { name: 'Footer', template: '<footer data-footer />' },
}));

vi.mock('@/components/NotaDiLicenza.vue', () => ({
    default: { name: 'NotaDiLicenza', template: '<span>Licenza</span>' },
}));

vi.mock('@/components/Breadcrumbs.vue', () => ({
    default: { name: 'Breadcrumbs', template: '<nav />' },
}));

vi.mock('@/components/UserMenuContent.vue', () => ({
    default: { name: 'UserMenuContent', template: '<div />' },
}));

vi.mock('@/components/AppLogoIcon.vue', () => ({
    default: { name: 'AppLogoIcon', template: '<svg />' },
}));

vi.mock('@/components/FinestraAspettoPannello.vue', () => ({
    default: { name: 'FinestraAspettoPannello', template: '<div />' },
}));

vi.mock('@/components/ui/toast', () => ({
    Toaster: { name: 'Toaster', template: '<div />' },
}));

vi.mock('@/components/ui/avatar', () => ({
    Avatar: { template: '<div><slot /></div>' },
    AvatarFallback: { template: '<span><slot /></span>' },
    AvatarImage: { template: '<img />' },
}));

vi.mock('@/components/ui/button', () => ({
    Button: { template: '<button><slot /></button>' },
}));

vi.mock('@/components/ui/dropdown-menu', () => ({
    DropdownMenu: { template: '<div><slot /></div>' },
    DropdownMenuContent: { template: '<div><slot /></div>' },
    DropdownMenuTrigger: { template: '<div><slot /></div>' },
}));

vi.mock('@/components/ui/sheet', () => ({
    Sheet: { template: '<div><slot /></div>' },
    SheetContent: { template: '<div><slot /></div>' },
    SheetTrigger: { template: '<div><slot /></div>' },
}));

const AppLayout = (await import('./AppLayout.vue')).default;
const AppHeaderLayout = (await import('./app/AppHeaderLayout.vue')).default;
const AppSidebarLayout = (await import('./app/AppSidebarLayout.vue')).default;

describe('Sfondo grigio sui layout dello studio', () => {
    test('AppHeaderLayout: con sfondo="grigio" il grigio copre il contenitore esterno a tutta larghezza fino al piè di pagina', () => {
        const w = mount(AppHeaderLayout, {
            props: { sfondo: 'grigio' },
            slots: { default: '<div data-pagina>Contenuto</div>' },
        });

        const area = w.find('[data-area-contenuto]');
        expect(area.exists()).toBe(true);
        expect(area.classes()).toContain('w-full');
        expect(area.classes()).toContain('flex-1');
        expect(area.classes()).toContain('bg-slate-50');
        expect(area.classes()).toContain('dark:bg-zinc-950');
        expect(area.classes()).not.toContain('max-w-7xl');

        // AppContent (max-w-7xl) resta dentro l'area grigia, barra in alto e piè di pagina fuori.
        expect(area.find('[data-app-content]').exists()).toBe(true);
        expect(area.find('[data-barra-alta]').exists()).toBe(false);
        expect(area.find('[data-footer]').exists()).toBe(false);
    });

    test('AppHeaderLayout: senza la prop sfondo non mette il grigio', () => {
        const w = mount(AppHeaderLayout, {
            slots: { default: '<div data-pagina>Contenuto</div>' },
        });

        const area = w.find('[data-area-contenuto]');
        expect(area.exists()).toBe(true);
        expect(area.classes()).not.toContain('bg-slate-50');
        expect(area.classes()).not.toContain('dark:bg-zinc-950');
    });

    test('AppSidebarLayout: con sfondo="grigio" il grigio copre tutta l’area del contenuto lasciando invariati barra mobile e piè di pagina', () => {
        const w = mount(AppSidebarLayout, {
            props: { sfondo: 'grigio' },
            slots: { default: '<div data-pagina>Contenuto</div>' },
        });

        const area = w.find('main[data-area-contenuto]');
        expect(area.exists()).toBe(true);
        expect(area.classes()).toContain('flex-1');
        expect(area.classes()).toContain('bg-slate-50');
        expect(area.classes()).toContain('dark:bg-zinc-950');
        expect(area.classes()).not.toContain('max-w-7xl');
        expect(w.find('header').classes()).not.toContain('bg-slate-50');
        expect(w.find('footer').classes()).not.toContain('bg-slate-50');
    });

    test('AppSidebarLayout: senza la prop sfondo non mette il grigio', () => {
        const w = mount(AppSidebarLayout, {
            slots: { default: '<div data-pagina>Contenuto</div>' },
        });

        const area = w.find('main[data-area-contenuto]');
        expect(area.exists()).toBe(true);
        expect(area.classes()).not.toContain('bg-slate-50');
        expect(area.classes()).not.toContain('dark:bg-zinc-950');
    });

    test('AppLayout passa sfondo="grigio" sia con il menu in alto sia con il menu a lato', () => {
        menuCorrente.value = 'alto';
        const alto = mount(AppLayout, {
            props: { sfondo: 'grigio' },
            slots: { default: '<div>Pagina</div>' },
        });
        expect(alto.find('[data-area-contenuto]').classes()).toContain('bg-slate-50');
        expect(alto.find('[data-area-contenuto]').classes()).toContain('dark:bg-zinc-950');

        menuCorrente.value = 'lato';
        const lato = mount(AppLayout, {
            props: { sfondo: 'grigio' },
            slots: { default: '<div>Pagina</div>' },
        });
        expect(lato.find('main[data-area-contenuto]').classes()).toContain('bg-slate-50');
        expect(lato.find('main[data-area-contenuto]').classes()).toContain('dark:bg-zinc-950');
    });

    // La comunicazione aperta, che vede anche il condòmino, passa il fondo al telaio secondo chi entra (`TelaioSecondoIlRuolo`),
    // che lo dà ad AppLayout per lo studio: le pagine condivise con il portale non scelgono un layout.
    test('le 31 pagine dello studio passano sfondo="grigio" ad AppLayout e non mettono più il fondo sul proprio contenitore', () => {
        const radice = resolve(import.meta.dirname, '..');
        const pagine = [
            'pages/buildings/BuildingsList.vue',
            'pages/buildings/BuildingsNew.vue',
            'pages/buildings/BuildingsEdit.vue',
            'pages/anagrafiche/AnagraficheList.vue',
            'pages/anagrafiche/AnagraficheNew.vue',
            'pages/anagrafiche/AnagraficheEdit.vue',
            'pages/anagrafiche/AnagraficheView.vue',
            'pages/anagrafiche/AnagraficheAssemblee.vue',
            'pages/anagrafiche/documenti/DocumentiList.vue',
            'pages/anagrafiche/documenti/DocumentiNew.vue',
            'pages/anagrafiche/documenti/DocumentiEdit.vue',
            'pages/documenti/DocumentiList.vue',
            'pages/documenti/DocumentiNew.vue',
            'pages/documenti/DocumentiEdit.vue',
            'pages/documenti/categories/CategorieList.vue',
            'pages/fornitori/FornitoriList.vue',
            'pages/fornitori/FornitoriNew.vue',
            'pages/fornitori/FornitoriEdit.vue',
            'pages/eventi/EventiList.vue',
            'pages/eventi/EventiNew.vue',
            'pages/eventi/EventiEdit.vue',
            'pages/segnalazioni/SegnalazioniList.vue',
            'pages/segnalazioni/SegnalazioniNew.vue',
            'pages/segnalazioni/SegnalazioniEdit.vue',
            'pages/segnalazioni/SegnalazioniView.vue',
            'pages/comunicazioni/ComunicazioniList.vue',
            'pages/comunicazioni/ComunicazioniNew.vue',
            'pages/comunicazioni/ComunicazioniEdit.vue',
            'pages/comunicazioni/ComunicazioniView.vue',
            'pages/dashboard/Dashboard.vue',
            'pages/dashboard/ActionInbox.vue',
        ];

        // Le pagine delle cartelle ancora nella grafica di prima arrivano con la loro tappa della beta.5 (`lib/cartelleAncoraVecchie.ts`).
        for (const pagina of pagine.filter((p) => !ancoraVecchio(p))) {
            const sorgente = readFileSync(resolve(radice, pagina), 'utf8');
            expect(sorgente, `${pagina} deve passare sfondo="grigio" ad AppLayout`).toMatch(/<(?:AppLayout|TelaioSecondoIlRuolo)[^>]*sfondo="grigio"/);
            expect(sorgente, `${pagina} non deve avere min-h-full bg-slate-50/90`).not.toContain('min-h-full bg-slate-50/90');
            expect(sorgente, `${pagina} non deve avere min-h-full bg-muted/40`).not.toContain('min-h-full bg-muted/40');
        }
    });
});

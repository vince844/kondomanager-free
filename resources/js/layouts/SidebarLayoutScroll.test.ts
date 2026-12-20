// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', () => ({
    Link: {
        name: 'Link',
        props: ['href'],
        template: '<a :href="href"><slot /></a>',
    },
    usePage: () => ({
        props: {
            auth: { user: { name: 'Mario Rossi', email: 'mario@studio.it', avatar: null } },
            condominio: { nome: 'Condominio Demo' },
        },
    }),
}));

vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({
        generatePath: (nome: string) => `/${nome}`,
    }),
}));

vi.mock('@/components/AppSidebar.vue', () => ({
    default: { name: 'AppSidebar', template: '<aside data-sidebar />' },
}));

vi.mock('@/components/GestionaleSidebar.vue', () => ({
    default: { name: 'GestionaleSidebar', template: '<aside data-gestionale-sidebar />' },
}));

vi.mock('@/components/Footer.vue', () => ({
    default: { name: 'Footer', template: '<footer><a href="#"><span class="sr-only">GitHub</span></a></footer>' },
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

const AppSidebarLayout = (await import('./app/AppSidebarLayout.vue')).default;
const GestionaleSidebarLayout = (await import('./gestionale/GestionaleSidebarLayout.vue')).default;

describe('Layout con barra laterale — contenimento dello scroll e dei discendenti .sr-only / absolute', () => {
    test.each([
        ['AppSidebarLayout', AppSidebarLayout],
        ['GestionaleSidebarLayout', GestionaleSidebarLayout],
    ])('%s posiziona relative il guscio e la colonna scrollabile con overscroll-y-contain e scroll-region', (_nome, Componente) => {
        const w = mount(Componente, {
            slots: {
                default: '<div><h1 class="sr-only">Titolo</h1><p>Contenuto</p></div>',
            },
        });

        const guscio = w.element as HTMLElement;
        expect(guscio.classList.contains('relative')).toBe(true);
        expect(guscio.classList.contains('lg:h-screen')).toBe(true);
        expect(guscio.classList.contains('lg:overflow-hidden')).toBe(true);

        const colonnaScroll = w.find('[scroll-region]');
        expect(colonnaScroll.exists()).toBe(true);
        expect(colonnaScroll.classes()).toContain('relative');
        expect(colonnaScroll.classes()).toContain('lg:overflow-y-auto');
        expect(colonnaScroll.classes()).toContain('overscroll-y-contain');
    });
});

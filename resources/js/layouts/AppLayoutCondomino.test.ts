// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il condòmino resta con il menu in alto, come prima della grafica nuova: la barra di lato è quella dello studio, con le voci dello studio.
 *
 * La scelta «Di lato» vive nel browser (`km_admin_menu`): se l'ha fatta lo studio sullo stesso computer, per il condòmino non vale. Nella finestra
 * «Aspetto» il condòmino sceglie solo il tema. Il telaio del condòmino arriva con la tappa 11 della 1.13.0-beta.5 (`TelaioSecondoIlRuolo` e
 * `PortaleLayout`): da lì queste prove cambiano con lui.
 */
import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { Permission } from '@/enums/Permission';

const utente = vi.hoisted(() => ({ roles: [] as string[], permissions: [] as string[] }));

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => ({
        url: '/user/dashboard',
        props: { auth: { user: { id: 1, name: 'Mario Rossi', roles: utente.roles, permissions: utente.permissions } } },
    }),
}));

vi.mock('@/composables/useAppearance', async () => {
    const { ref } = await import('vue');
    const appearance = ref('light');

    return {
        useAppearance: () => ({ appearance, updateAppearance: (v: string) => (appearance.value = v) }),
        updateTheme: () => undefined,
        initializeTheme: () => undefined,
    };
});

vi.mock('@/layouts/app/AppSidebarLayout.vue', () => ({ default: { name: 'AppSidebarLayout', template: '<div data-layout="lato"><slot /></div>' } }));
vi.mock('@/layouts/app/AppHeaderLayout.vue', () => ({ default: { name: 'AppHeaderLayout', template: '<div data-layout="alto"><slot /></div>' } }));
vi.mock('@/components/ui/toast', () => ({ Toaster: { template: '<div />' } }));

(globalThis as Record<string, unknown>).ResizeObserver = class {
    observe() {}
    unobserve() {}
    disconnect() {}
};

import AppLayout from './AppLayout.vue';
import FinestraAspettoPannello from '@/components/FinestraAspettoPannello.vue';
import { useMenuAmministratore } from '@/composables/useMenuAmministratore';

const STUDIO = { roles: ['amministratore'], permissions: [Permission.ACCESS_ADMIN_PANEL] };
const CONDOMINO = { roles: ['condomino'], permissions: [] as string[] };

let w: VueWrapper | null = null;

function come(chi: { roles: string[]; permissions: string[] }) {
    utente.roles = chi.roles;
    utente.permissions = chi.permissions;
}

function layout(): string | undefined {
    w = mount(AppLayout, { slots: { default: '<p>pagina</p>' } });

    return w.find('[data-layout]').attributes('data-layout');
}

async function apriAspetto() {
    w = mount(FinestraAspettoPannello, { attachTo: document.body });
    useMenuAmministratore().apriAspetto();
    await flushPromises();
    await new Promise((r) => setTimeout(r, 0));
}

const q = (selettore: string) => document.body.querySelector<HTMLElement>(selettore);

beforeEach(() => {
    window.localStorage.clear();
    const { impostaMenu, aspettoAperto } = useMenuAmministratore();
    impostaMenu('lato');
    aspettoAperto.value = false;
});

afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
});

describe('Il menu del condòmino, finché non arriva il suo telaio', () => {
    test('con «Di lato» scelto sul computer, lo studio ha la barra di lato e il condòmino resta in alto', () => {
        come(STUDIO);
        expect(layout()).toBe('lato');
        w?.unmount();

        come(CONDOMINO);
        expect(layout()).toBe('alto');
        // Il collaboratore entra nello studio anche senza il permesso del pannello: per lui «Di lato» vale.
        w?.unmount();
        come({ roles: ['collaboratore'], permissions: [] });
        expect(layout()).toBe('lato');
    });

    test('con «In alto» restano in alto tutti e due', () => {
        useMenuAmministratore().impostaMenu('alto');
        come(STUDIO);
        expect(layout()).toBe('alto');
        w?.unmount();
        come(CONDOMINO);
        expect(layout()).toBe('alto');
    });

    test('nella finestra «Aspetto» il condòmino non ha la scelta del menu, lo studio sì', async () => {
        come(CONDOMINO);
        await apriAspetto();
        expect(q('[data-finestra="aspetto"]')).not.toBeNull();
        expect(q('[data-scelta-menu="alto"]')).toBeNull();
        expect(q('[data-scelta-menu="lato"]')).toBeNull();
        expect(q('[data-sezione-stile-barra]')).toBeNull();
        expect(q('[data-scelta-tema="dark"]')).not.toBeNull();
        expect(q('[data-riepilogo]')?.textContent).not.toContain('Menu');
        expect(q('[data-riepilogo]')?.textContent).toContain('Tema chiaro');
        w?.unmount();
        document.body.innerHTML = '';
        useMenuAmministratore().aspettoAperto.value = false;

        come(STUDIO);
        await apriAspetto();
        expect(q('[data-scelta-menu="lato"]')).not.toBeNull();
        expect(q('[data-riepilogo]')?.textContent).toContain('Menu di lato');
    });
});

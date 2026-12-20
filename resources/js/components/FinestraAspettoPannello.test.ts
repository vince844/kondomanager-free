// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { Permission } from '@/enums/Permission';

const tema = vi.hoisted(() => ({ aggiorna: vi.fn() }));
const utente = vi.hoisted(() => ({
    roles: ['amministratore'] as string[],
    permissions: [] as string[],
}));

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => ({
        props: {
            auth: {
                user: {
                    id: 1,
                    name: 'Amministratore',
                    roles: utente.roles,
                    permissions: utente.permissions,
                },
            },
        },
    }),
}));

vi.mock('@/composables/useAppearance', async () => {
    const { ref } = await import('vue');
    const appearance = ref('system');

    return {
        useAppearance: () => ({
            appearance,
            updateAppearance: (v: string) => {
                tema.aggiorna(v);
                appearance.value = v;
            },
        }),
        updateTheme: () => undefined,
        initializeTheme: () => undefined,
    };
});

(globalThis as Record<string, unknown>).ResizeObserver = class {
    observe() {}
    unobserve() {}
    disconnect() {}
};

import FinestraAspettoPannello from './FinestraAspettoPannello.vue';
import { useMenuAmministratore } from '@/composables/useMenuAmministratore';

let w: VueWrapper | null = null;

async function aspetta() {
    await flushPromises();
    await new Promise((r) => setTimeout(r, 0));
}

async function apri() {
    const { apriAspetto } = useMenuAmministratore();
    w = mount(FinestraAspettoPannello, { attachTo: document.body });
    apriAspetto();
    await aspetta();

    return document.body.querySelector<HTMLElement>('[data-finestra="aspetto"]')!;
}

const q = (selettore: string) => document.body.querySelector<HTMLElement>(selettore);

beforeEach(() => {
    window.localStorage.clear();
    tema.aggiorna.mockClear();
    utente.roles = ['amministratore'];
    utente.permissions = [Permission.ACCESS_ADMIN_PANEL];
    const { impostaMenu, impostaRidotta, impostaVistaDashboard, aspettoAperto } = useMenuAmministratore();
    impostaMenu('alto');
    impostaRidotta(false);
    impostaVistaDashboard('panoramica');
    aspettoAperto.value = false;
});

afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
});

describe('FinestraAspettoPannello — modale Aspetto allineata al portale', () => {
    test('segue lo standard della finestra Aspetto: ancorata in alto, con titolo, gruppi e riepilogo in fondo', async () => {
        const sorgente = readFileSync(resolve(__dirname, 'FinestraAspettoPannello.vue'), 'utf8');
        expect(sorgente).toContain('top-[8vh]');
        expect(sorgente).toContain('translate-y-0');
        expect(sorgente).toContain('sm:max-w-[680px]');

        const finestra = await apri();
        expect(finestra).not.toBeNull();
        expect(finestra.textContent).toContain('Aspetto');
        expect(finestra.textContent).toContain('Il menu');
        expect(finestra.textContent).toContain('Il tema');
        expect(q('[data-scelta-menu="alto"]')?.getAttribute('aria-pressed')).toBe('true');
        expect(q('[data-scelta-menu="lato"]')?.getAttribute('aria-pressed')).toBe('false');
        expect(q('[data-scelta-tema="light"]')).not.toBeNull();
        expect(q('[data-scelta-tema="dark"]')).not.toBeNull();
        expect(q('[data-scelta-tema="system"]')?.getAttribute('aria-pressed')).toBe('true');
        expect(q('[data-sezione-stile-barra]')).toBeNull();
    });

    test('scegliendo il menu di lato mostra Stile barra laterale (estesa/compatta) e aggiorna il riepilogo', async () => {
        await apri();

        q('[data-scelta-menu="lato"]')!.click();
        await aspetta();

        expect(q('[data-scelta-menu="lato"]')?.getAttribute('aria-pressed')).toBe('true');
        expect(q('[data-sezione-stile-barra]')).not.toBeNull();
        expect(q('[data-scelta-barra="estesa"]')?.getAttribute('aria-pressed')).toBe('true');
        expect(q('[data-scelta-barra="compatta"]')?.getAttribute('aria-pressed')).toBe('false');
        expect(q('[data-riepilogo]')?.textContent).toContain('Menu di lato (estesa)');

        q('[data-scelta-barra="compatta"]')!.click();
        await aspetta();

        expect(q('[data-scelta-barra="compatta"]')?.getAttribute('aria-pressed')).toBe('true');
        expect(q('[data-riepilogo]')?.textContent).toContain('Menu di lato (compatta)');
        expect(window.localStorage.getItem('km_admin_sidebar_ridotta')).toBe('1');
    });

    test('per l\'amministratore permette di scegliere tra le quattro viste predefinite della dashboard', async () => {
        await apri();

        expect(q('[data-sezione-vista-dashboard]')).not.toBeNull();
        expect(q('[data-scelta-vista-dashboard="panoramica"]')?.getAttribute('aria-pressed')).toBe('true');
        expect(q('[data-scelta-vista-dashboard="finanze"]')?.getAttribute('aria-pressed')).toBe('false');
        expect(q('[data-scelta-vista-dashboard="scadenze"]')?.getAttribute('aria-pressed')).toBe('false');
        expect(q('[data-scelta-vista-dashboard="monitoraggio"]')?.getAttribute('aria-pressed')).toBe('false');

        q('[data-scelta-vista-dashboard="monitoraggio"]')!.click();
        await aspetta();

        expect(q('[data-scelta-vista-dashboard="monitoraggio"]')?.getAttribute('aria-pressed')).toBe('true');
        expect(window.localStorage.getItem('km_admin_dashboard_vista')).toBe('monitoraggio');
    });

    test('per un condòmino senza pannello di amministrazione nasconde la scelta della vista dashboard', async () => {
        utente.roles = ['utente'];
        utente.permissions = [];
        await apri();

        expect(q('[data-sezione-vista-dashboard]')).toBeNull();
    });

    test('il tema si aggiorna subito e «Fatto» chiude la finestra', async () => {
        await apri();

        q('[data-scelta-tema="dark"]')!.click();
        await aspetta();

        expect(tema.aggiorna).toHaveBeenCalledWith('dark');
        expect(q('[data-riepilogo]')?.textContent).toContain('tema scuro');
        expect(q('[data-riepilogo]')?.textContent).toContain('Vale subito.');

        q('[data-azione="fatto"]')!.click();
        await aspetta();

        expect(useMenuAmministratore().aspettoAperto.value).toBe(false);
    });
});

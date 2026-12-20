// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

const stato = vi.hoisted(() => ({
    permessi: [
        'Visualizza comunicazioni',
        'Visualizza segnalazioni',
        'Visualizza documenti archivio',
        'Visualizza scadenze in agenda',
    ] as string[],
    corrente: 'user.dashboard',
}));

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number) => `${chiave}#${numero}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<div />' },
    Link: {
        name: 'Link',
        props: ['href', 'method', 'as', 'prefetch'],
        template: `<component :is="as === 'button' ? 'button' : 'a'" :href="href"><slot /></component>`,
    },
    usePage: () => ({
        props: {
            auth: {
                user: {
                    id: 1,
                    name: 'Mario Rossi',
                    email: 'mario.rossi@example.it',
                    roles: ['utente'],
                    permissions: stato.permessi,
                },
            },
        },
        url: '/user/dashboard',
    }),
}));
vi.mock('@/composables/useAppearance', async () => {
    const { ref } = await import('vue');
    const appearance = ref('system');

    return {
        useAppearance: () => ({
            appearance,
            updateAppearance: (v: string) => {
                appearance.value = v;
            },
        }),
        updateTheme: () => undefined,
        initializeTheme: () => undefined,
    };
});

const route = (nome?: string) => {
    if (nome === undefined) {
        return {
            has: () => true,
            current: (n?: string) => (n === undefined ? stato.corrente : n === stato.corrente),
        };
    }

    return `/${nome}`;
};
(globalThis as Record<string, unknown>).route = route;
(globalThis as Record<string, unknown>).ResizeObserver = class {
    observe() {}
    unobserve() {}
    disconnect() {}
};

const PortaleLayout = (await import('./PortaleLayout.vue')).default;
const FinestraAspetto = (await import('@/components/portale/telaio/FinestraAspetto.vue')).default;
const { useMenuDelPortale } = await import('@/composables/useMenuDelPortale');

let w: VueWrapper | null = null;

async function aspetta() {
    await flushPromises();
    await new Promise((r) => setTimeout(r, 20));
    await flushPromises();
}

beforeEach(() => {
    window.localStorage.clear();
    const { imposta, impostaRidotta } = useMenuDelPortale();
    imposta('alto');
    impostaRidotta?.(false);
});

afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
});

describe('PortaleLayout e FinestraAspetto — stile barra laterale estesa o compatta', () => {
    test('useMenuDelPortale salva e alterna lo stato compatto della barra laterale', () => {
        const { ridotta, impostaRidotta, alternaRidotta } = useMenuDelPortale();

        expect(ridotta.value).toBe(false);

        impostaRidotta(true);
        expect(ridotta.value).toBe(true);
        expect(window.localStorage.getItem('portale.menu.ridotta')).toBe('1');

        alternaRidotta();
        expect(ridotta.value).toBe(false);
        expect(window.localStorage.getItem('portale.menu.ridotta')).toBe('0');
    });

    test('FinestraAspetto mostra Stile barra laterale solo con menu di lato, è allargata a 680px e aggiorna il riepilogo', async () => {
        const sorgente = readFileSync(
            resolve(process.cwd(), 'resources/js/components/portale/telaio/FinestraAspetto.vue'),
            'utf8',
        );
        expect(sorgente).toContain('sm:max-w-[680px]');

        w = mount(FinestraAspetto, {
            props: { open: true } as never,
            attachTo: document.body,
            global: { mocks: { route } },
        });
        await aspetta();

        expect(document.body.querySelector('[data-sezione-stile-barra]')).toBeNull();

        (document.body.querySelector('[data-scelta-menu="lato"]') as HTMLElement).click();
        await aspetta();

        expect(document.body.querySelector('[data-sezione-stile-barra]')).not.toBeNull();
        expect(document.body.querySelector('[data-scelta-barra="estesa"]')?.getAttribute('aria-pressed')).toBe('true');
        expect(document.body.querySelector('[data-scelta-barra="compatta"]')?.getAttribute('aria-pressed')).toBe('false');

        (document.body.querySelector('[data-scelta-barra="compatta"]') as HTMLElement).click();
        await aspetta();

        expect(document.body.querySelector('[data-scelta-barra="compatta"]')?.getAttribute('aria-pressed')).toBe('true');
        expect(useMenuDelPortale().ridotta.value).toBe(true);
        expect(document.body.querySelector('[data-riepilogo]')?.textContent).toContain('portale.aspetto.riepilogo_barra_compatta');
    });

    test('PortaleLayout in modalità barra laterale compatta usa larghezza 76px, le distanze e il badge della barra dello studio, e il pulsante espandi (decisione 1559)', async () => {
        const { imposta, impostaRidotta } = useMenuDelPortale();
        imposta('lato');
        impostaRidotta(true);

        w = mount(PortaleLayout, {
            props: { conteggi: { assemblee: 3, documenti: 4 }, nomePalazzo: 'Condominio dei Tigli' } as never,
            slots: { default: '<div data-pagina>Casa</div>' },
            attachTo: document.body,
            global: { mocks: { route } },
        });

        const lato = w.get('[data-telaio-lato]');
        expect(lato.attributes('data-compatta')).toBe('si');
        expect(lato.classes()).toContain('w-[76px]');
        expect(w.get('[data-lista-voci]').classes()).toContain('space-y-1.5');

        const badge = w.get('[data-badge-sidebar]');
        expect(badge.text()).toBe('3');
        expect(badge.classes()).toContain('left-[18px]');

        await w.get('[data-azione="espandi-sidebar"]').trigger('click');
        expect(useMenuDelPortale().ridotta.value).toBe(false);
        expect(w.get('[data-telaio-lato]').classes()).toContain('w-[248px]');
        expect(w.get('[data-telaio-lato]').text()).toContain('KondoManager');
        expect(w.get('[data-telaio-lato]').classes()).toContain('bg-white');

        await w.get('[data-azione="comprimi-sidebar"]').trigger('click');
        expect(useMenuDelPortale().ridotta.value).toBe(true);
    });

    test('nel tema scuro la barra laterale ha il fondo e i bordi della barra dello studio, #0d111a; il resto del telaio resta neutro (19/12/2026)', () => {
        // Compatta, perché il numero sulla voce (col suo contorno) c'è solo lì.
        const { imposta, impostaRidotta } = useMenuDelPortale();
        imposta('lato');
        impostaRidotta(true);

        w = mount(PortaleLayout, {
            props: { conteggi: { assemblee: 3, documenti: 4 }, nomePalazzo: 'Condominio dei Tigli' } as never,
            slots: { default: '<div data-pagina>Casa</div>' },
            attachTo: document.body,
            global: { mocks: { route } },
        });

        // Lo stesso fondo delle due barre dello studio, letto dai loro file: se cambia là, la prova lo dice.
        const fondo = 'dark:bg-[#0d111a]';
        for (const file of ['resources/js/components/AppSidebar.vue', 'resources/js/components/GestionaleSidebar.vue']) {
            expect(readFileSync(resolve(process.cwd(), file), 'utf8')).toContain(fondo);
        }

        const lato = w.get('[data-telaio-lato]');
        expect(lato.classes()).toContain(fondo);
        expect(lato.classes()).toContain('dark:border-slate-800/80');
        expect(lato.classes()).not.toContain('dark:bg-sidebar');
        expect(w.get('[data-badge-sidebar]').classes()).toContain('dark:ring-[#0d111a]');
        // Il fondo della pagina resta quello neutro del tema.
        expect(w.get('[data-telaio]').classes()).toContain('dark:bg-background');
        expect(w.get('[data-telaio]').classes()).not.toContain(fondo);
    });

    test('la barra laterale e il menu dell\'avatar sono quelli dello studio: le stesse classi, lette dai due file (decisione 1559)', () => {
        const portale = readFileSync(resolve(process.cwd(), 'resources/js/layouts/PortaleLayout.vue'), 'utf8');
        const menu = readFileSync(resolve(process.cwd(), 'resources/js/components/portale/telaio/MenuDelProfilo.vue'), 'utf8');
        const studio = readFileSync(resolve(process.cwd(), 'resources/js/components/AppSidebar.vue'), 'utf8');
        const menuStudio = readFileSync(resolve(process.cwd(), 'resources/js/components/UserMenuContent.vue'), 'utf8');

        // La testata, il pulsante per allargarla, la colonna delle voci, le voci (compatte e larghe), il titolo del gruppo e il piede.
        for (const classi of [
            'flex h-14 shrink-0 items-center border-b border-slate-100 px-3.5 dark:border-slate-800/70',
            'flex shrink-0 justify-center border-b border-slate-100 py-1 dark:border-slate-800/70',
            'custom-scrollbar min-h-0 flex-1 overflow-y-auto py-2',
            "compatta ? 'space-y-2 px-1.5' : 'space-y-2.5 px-2.5'",
            'relative flex size-8 items-center justify-center rounded-lg transition-colors',
            'absolute top-1/2 -left-1.5 h-4 w-[3px] -translate-y-1/2 rounded-r-full bg-slate-900 dark:bg-slate-100',
            "'border border-slate-200 bg-slate-100 text-slate-900 dark:border-slate-700 dark:bg-slate-800 dark:text-white'",
            "'text-slate-500 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800/70 dark:hover:text-slate-100'",
            'flex items-center gap-2.5 rounded-lg border px-2.5 py-[5px] text-[13px] transition-colors',
            "'border-slate-200 bg-slate-100 font-semibold text-slate-900 dark:border-slate-700/80 dark:bg-slate-800/90 dark:text-white'",
            'mb-1 px-2.5 text-xs font-semibold text-slate-500 dark:text-slate-400',
            'mx-auto mb-2 h-px w-7 bg-slate-200/80 dark:bg-slate-800',
            'mt-auto shrink-0 border-t border-slate-100 p-2 dark:border-slate-800/80',
            'truncate text-sm leading-tight font-semibold tracking-tight text-slate-900 dark:text-white',
        ]) {
            expect(studio, `lo studio non ha più «${classi}»: si allinea anche il portale`).toContain(classi);
            expect(portale.replaceAll('ridotta ?', 'compatta ?'), `il portale non ha «${classi}» come lo studio`).toContain(classi);
        }
        const colonna = portale.slice(portale.indexOf('data-telaio-lato'), portale.indexOf('</aside>'));
        expect(colonna).not.toMatch(/size-10|size-\[18px\]|w-\[232px\]|rounded-xl border|dark:(?:text|bg|border)-neutral-/);

        // L'avatar in fondo e il menu che apre: lo stesso pulsante, lo stesso avatar, a destra da compatta e in alto da larga, largo 56.
        for (const classi of [
            'flex w-full cursor-pointer items-center rounded-xl p-1 text-left transition-colors hover:bg-slate-100/80 dark:hover:bg-slate-800/60',
            'bg-slate-200 text-xs font-bold text-slate-700 dark:bg-slate-800 dark:text-slate-200',
            'truncate text-[13px] font-semibold text-slate-900 dark:text-slate-100',
        ]) {
            expect(studio).toContain(classi);
            expect(menu).toContain(classi);
        }
        expect(studio).toContain(`:side="compatta ? 'right' : 'top'" align="start" class="w-56"`);
        expect(portale).toContain(`:lato="ridotta ? 'right' : 'top'"`);
        expect(menu).toContain(`:side="lato" :align="lato ? 'start' : 'end'" class="w-56"`);
        // Dentro, i pezzi del menu dello studio: `UserInfo` in testa, le voci di `DropdownMenuItem` con le icone da 16 px.
        for (const pezzo of ['<DropdownMenuLabel class="p-0 font-normal">', '<div class="flex items-center gap-2 px-1 py-1.5 text-left text-sm">', ':show-email="true"', 'class="mr-2 h-4 w-4"', '<DropdownMenuItem :as-child="true">']) {
            expect(menuStudio).toContain(pezzo);
            expect(menu).toContain(pezzo);
        }
        expect(menu).toContain('<UserInfo');
        expect(menu).not.toContain('text-[13px] text-slate-700');
    });
});

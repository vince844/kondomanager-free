// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * Il menu del profilo (compito 1, fase 2): `resources/js/components/portale/telaio/MenuDelProfilo.vue`, provato dentro il
 * telaio vero, dove l'avatar lo apre (nella barra in alto e nella colonna di lato).
 *
 * È un `DropdownMenu` di `@/components/ui/dropdown-menu`; il menu aperto è `[data-menu-profilo]` (sul `DropdownMenuContent`,
 * perché la radice del `DropdownMenu` non disegna niente). Dentro, nell'ordine:
 * - il nome e l'email della persona (da `usePage().props.auth.user`);
 * - `portale.profilo.il_mio_profilo` verso `route('user.profilo')`;
 * - `button[type="button"][data-azione="aspetto"]` con `portale.profilo.aspetto`, che apre la finestra «Aspetto»
 *   (`[data-finestra="aspetto"]`); la finestra resta aperta quando il menu si chiude;
 * - `portale.profilo.avvisi` verso `route('user.profilo.avvisi')`;
 * - `portale.profilo.password` verso `route('user.profilo.accesso')`;
 * - una riga (`DropdownMenuSeparator`);
 * - `button[type="button"][data-azione="esci"]` con `portale.profilo.esci`, che chiama `esciDalPortale()` di
 *   `@/lib/portale/esci` (fa come «Esci» dello studio; decisione del 22/11/2026).
 *
 * Qui i componenti della libreria sono veri: il menu si apre come nel browser, con il dito sull'avatar (la pressione e il
 * clic: la libreria apre il menu al clic).
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

const stato = vi.hoisted(() => ({ permessi: [] as string[], rotte: new Set<string>(), corrente: 'user.dashboard', esci: vi.fn(async () => undefined) }));

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) => `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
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
        template: `<component :is="as === 'button' ? 'button' : 'a'" :href="href" :data-method="method" :data-prefetch="prefetch === undefined || prefetch === false ? undefined : 'si'"><slot /></component>`,
    },
    usePage: () => ({
        props: { auth: { user: { id: 1, name: 'Mario Rossi', email: 'mario.rossi@example.it', roles: ['utente'], permissions: stato.permessi } } },
        url: '/user/dashboard',
    }),
}));
// «Esci» è `esciDalPortale()` di `lib/portale/esci.ts`, che ha la sua prova: qui si guarda che il menu la chiami.
vi.mock('@/lib/portale/esci', () => ({ esciDalPortale: stato.esci }));
vi.mock('@/composables/useAppearance', async () => {
    const { ref } = await import('vue');
    const appearance = ref('system');

    return {
        useAppearance: () => ({ appearance, updateAppearance: (v: string) => { appearance.value = v; } }),
        updateTheme: () => undefined,
        initializeTheme: () => undefined,
    };
});

const route = (nome?: string, parametri?: Record<string, unknown>) => {
    if (nome === undefined) {
        return { has: (n: string) => stato.rotte.has(n), current: (n?: string) => (n === undefined ? stato.corrente : n === stato.corrente) };
    }

    return `/${nome}${parametri && 'condominio' in parametri ? `?condominio=${parametri.condominio}` : ''}`;
};
(globalThis as Record<string, unknown>).route = route;
(globalThis as Record<string, unknown>).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const PortaleLayout = (await import('@/layouts/PortaleLayout.vue')).default;
const { useMenuDelPortale } = await import('@/composables/useMenuDelPortale');

const TUTTE_LE_ROTTE = [
    'user.dashboard', 'user.posizione', 'user.assemblee.index', 'user.comunicazioni.index', 'user.segnalazioni.index',
    'user.segnalazioni.create', 'user.categorie-documenti.index', 'user.eventi.index', 'user.profilo', 'user.profilo.accesso',
    'user.profilo.avvisi', 'logout',
];

let w: VueWrapper | null = null;
const aspetta = async () => {
    await flushPromises();
    await new Promise((r) => setTimeout(r, 30));
    await flushPromises();
};
async function apriIlMenu(pezzo: '[data-telaio-alto]' | '[data-telaio-lato]') {
    w = mount(PortaleLayout, {
        props: { conteggi: { assemblee: 0, documenti: 0 }, nomePalazzo: 'Condominio Via Roma 12' } as never,
        slots: { default: '<div data-pagina>La pagina</div>' },
        attachTo: document.body,
        global: { mocks: { route } },
    });
    await aspetta();
    // L'avatar: l'elemento più interno con le iniziali. Il dito si appoggia lì e si alza, come nel browser (la pressione,
    // poi il clic), e gli eventi salgono al pulsante del menu.
    const iniziali = [...document.body.querySelectorAll(`${pezzo} *`)].filter((e) => e.textContent?.trim() === 'MR').at(-1);
    expect(iniziali, `in ${pezzo} non c'è l'avatar con le iniziali`).toBeTruthy();
    iniziali!.dispatchEvent(new MouseEvent('pointerdown', { bubbles: true, cancelable: true, button: 0, ctrlKey: false }));
    iniziali!.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, button: 0, ctrlKey: false }));
    await aspetta();
}
const menu = () => document.body.querySelector('[data-menu-profilo]') as HTMLElement | null;
const dentro = (selettore: string) => menu()?.querySelector(selettore) as HTMLElement | null;

beforeEach(() => {
    stato.esci.mockClear();
    stato.permessi = ['Visualizza comunicazioni', 'Visualizza segnalazioni', 'Visualizza documenti archivio', 'Visualizza scadenze in agenda'];
    stato.rotte = new Set(TUTTE_LE_ROTTE);
    window.localStorage.clear();
    useMenuDelPortale().imposta('alto');
});
afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
});

describe('MenuDelProfilo — si apre dall\'avatar', () => {
    test('chiuso finché non si tocca l\'avatar', async () => {
        w = mount(PortaleLayout, { slots: { default: '<div />' }, attachTo: document.body, global: { mocks: { route } } });
        await aspetta();

        expect(menu()).toBeNull();
    });

    test('dall\'avatar della barra in alto', async () => {
        await apriIlMenu('[data-telaio-alto]');

        expect(menu()).not.toBeNull();
    });

    test('dall\'avatar della colonna di lato', async () => {
        useMenuDelPortale().imposta('lato');
        await apriIlMenu('[data-telaio-lato]');

        expect(menu()).not.toBeNull();
    });
});

describe('MenuDelProfilo — le voci', () => {
    test('in testa il nome e l\'email della persona', async () => {
        await apriIlMenu('[data-telaio-alto]');

        expect(menu()!.textContent).toContain('Mario Rossi');
        expect(menu()!.textContent).toContain('mario.rossi@example.it');
    });

    test('il profilo, gli avvisi per email e la password portano alle loro pagine', async () => {
        await apriIlMenu('[data-telaio-alto]');

        expect(dentro('[href="/user.profilo"]')!.textContent).toContain('portale.profilo.il_mio_profilo');
        expect(dentro('[href="/user.profilo.avvisi"]')!.textContent).toContain('portale.profilo.avvisi');
        expect(dentro('[href="/user.profilo.accesso"]')!.textContent).toContain('portale.profilo.password');
    });

    test('«Esci» è un pulsante che non manda un modulo, ed esce come «Esci» dello studio', async () => {
        await apriIlMenu('[data-telaio-alto]');
        const esci = dentro('[data-azione="esci"]')!;

        expect(esci.tagName).toBe('BUTTON');
        expect(esci.getAttribute('type')).toBe('button');
        expect(esci.textContent).toContain('portale.profilo.esci');
        expect(dentro('[href="/logout"]')).toBeNull();
        expect(stato.esci).not.toHaveBeenCalled();

        esci.click();
        await aspetta();

        expect(stato.esci).toHaveBeenCalledTimes(1);
    });

    test('le voci stanno in quest\'ordine, con una riga prima di «Esci»', async () => {
        await apriIlMenu('[data-telaio-alto]');
        const html = menu()!.innerHTML;
        const posto = (testo: string) => html.indexOf(testo);
        // La riga prima di «Esci» è l'ultima del menu: una riga sotto il nome e l'email è ammessa.
        const riga = html.lastIndexOf('role="separator"');

        expect(posto('Mario Rossi')).toBeLessThan(posto('portale.profilo.il_mio_profilo'));
        expect(posto('portale.profilo.il_mio_profilo')).toBeLessThan(posto('portale.profilo.aspetto'));
        expect(posto('portale.profilo.aspetto')).toBeLessThan(posto('portale.profilo.avvisi'));
        expect(posto('portale.profilo.avvisi')).toBeLessThan(posto('portale.profilo.password'));
        expect(posto('portale.profilo.password')).toBeLessThan(riga);
        expect(riga).toBeLessThan(posto('portale.profilo.esci'));
    });

    test('«Aspetto» è un pulsante che non manda un modulo', async () => {
        await apriIlMenu('[data-telaio-alto]');
        const aspetto = dentro('[data-azione="aspetto"]')!;

        expect(aspetto.tagName).toBe('BUTTON');
        expect(aspetto.getAttribute('type')).toBe('button');
        expect(aspetto.textContent).toContain('portale.profilo.aspetto');
    });
});

describe('MenuDelProfilo — «Aspetto» apre la finestra', () => {
    test('la finestra si apre e resta aperta, anche se il menu si chiude', async () => {
        await apriIlMenu('[data-telaio-alto]');
        expect(document.body.querySelector('[data-finestra="aspetto"]')).toBeNull();

        dentro('[data-azione="aspetto"]')!.click();
        await aspetta();

        expect(document.body.querySelector('[data-finestra="aspetto"]')).not.toBeNull();
    });

    test('anche dalla colonna di lato', async () => {
        useMenuDelPortale().imposta('lato');
        await apriIlMenu('[data-telaio-lato]');

        dentro('[data-azione="aspetto"]')!.click();
        await aspetta();

        expect(document.body.querySelector('[data-finestra="aspetto"]')).not.toBeNull();
    });
});

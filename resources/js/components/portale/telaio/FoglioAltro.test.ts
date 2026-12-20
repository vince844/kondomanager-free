// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * Il foglio «Altro» del telefono (compito 1, fase 2): `resources/js/components/portale/telaio/FoglioAltro.vue`, provato
 * dentro il telaio vero, dove lo apre il pulsante «Altro» della barra in basso.
 *
 * È un `Sheet` di `@/components/ui/sheet` che sale dal basso (`side="bottom"` sul `SheetContent`); il foglio aperto è
 * `[data-foglio="altro"]` (sul `SheetContent`, perché la radice dello `Sheet` non disegna niente). Dentro, nell'ordine:
 * - le voci di `vociDiAltro`, che portano alle loro pagine; accanto ad «Assemblee» il numero detto con
 *   `transChoice('portale.menu.convocate', n)` nel badge nero del numero del menu (`classiDelNumero`, decisione 1543), accanto a
 *   «Documenti» `transChoice('portale.menu.nuovi', n)`; niente se il numero è zero;
 * - `portale.profilo.il_mio_profilo` (`route('user.profilo')`), `[data-azione="aspetto"]` con `portale.profilo.aspetto`,
 *   che apre la finestra «Aspetto», `portale.profilo.avvisi` (`route('user.profilo.avvisi')`),
 *   `button[type="button"][data-azione="esci"]` con `portale.profilo.esci`, che chiama `esciDalPortale()` di
 *   `@/lib/portale/esci` (decisione del 22/11/2026).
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
const { classiDelNumero } = await import('@/lib/portale/casa');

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
async function apriAltro(conteggi = { assemblee: 1, documenti: 4 }) {
    w = mount(PortaleLayout, {
        props: { conteggi, nomePalazzo: 'Condominio Via Roma 12' } as never,
        slots: { default: '<div data-pagina>La pagina</div>' },
        attachTo: document.body,
        global: { mocks: { route } },
    });
    await aspetta();
    await w.find('[data-voce-barra="altro"]').trigger('click');
    await aspetta();
}
const foglio = () => document.body.querySelector('[data-foglio="altro"]') as HTMLElement | null;
const nelFoglio = (selettore: string) => foglio()?.querySelector(selettore) as HTMLElement | null;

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

describe('FoglioAltro — si apre da «Altro»', () => {
    test('chiuso finché non si tocca «Altro»; poi sale dal basso', async () => {
        w = mount(PortaleLayout, { slots: { default: '<div />' }, attachTo: document.body, global: { mocks: { route } } });
        await aspetta();
        expect(foglio()).toBeNull();
        w.unmount();
        document.body.innerHTML = '';

        await apriAltro();

        expect(foglio()).not.toBeNull();
        expect(foglio()!.className).toContain('bottom-0');
    });
});

describe('FoglioAltro — le voci', () => {
    test('le voci che non stanno nella barra, nell\'ordine del menu, verso le loro pagine', async () => {
        await apriAltro();
        const voci = [...foglio()!.querySelectorAll('a')].filter((a) => (a.textContent ?? '').includes('portale.menu.')).map((a) => a.getAttribute('href'));

        expect(voci).toEqual(['/user.assemblee.index', '/user.categorie-documenti.index', '/user.eventi.index']);
    });

    test('le assemblee convocate e i documenti nuovi hanno il loro numero, a parole', async () => {
        await apriAltro({ assemblee: 1, documenti: 4 });
        const assemblee = nelFoglio('[href="/user.assemblee.index"]')!;
        const classi = classiDelNumero(1).split(/\s+/).filter(Boolean);
        const badge = [...assemblee.querySelectorAll('*')].filter((e) => e.textContent?.trim() === 'portale.menu.convocate#1');

        expect(badge.length, 'manca il badge «1 convocata»').toBeGreaterThan(0);
        // Il nero del numero del menu, anche qui (decisione 1543).
        expect(badge.some((e) => classi.every((c) => e.classList.contains(c))), 'il badge non ha il nero di classiDelNumero()').toBe(true);
        const documenti = nelFoglio('[href="/user.categorie-documenti.index"]')!;
        expect(documenti.textContent).toContain('portale.menu.nuovi#4');
        expect(documenti.querySelector('[data-numero-della-voce]')?.classList.contains('bg-neutral-950')).toBe(true);
        expect(nelFoglio('[href="/user.eventi.index"]')!.textContent).not.toMatch(/\d/);
    });

    test('con i numeri a zero non c\'è niente accanto', async () => {
        await apriAltro({ assemblee: 0, documenti: 0 });

        expect(foglio()!.textContent).not.toContain('portale.menu.convocate');
        expect(foglio()!.textContent).not.toContain('portale.menu.nuovi');
    });

    test('poi il profilo, «Aspetto», gli avvisi per email e «Esci», in quest\'ordine', async () => {
        await apriAltro();
        const html = foglio()!.innerHTML;
        const posto = (testo: string) => html.indexOf(testo);

        expect(nelFoglio('[href="/user.profilo"]')!.textContent).toContain('portale.profilo.il_mio_profilo');
        expect(nelFoglio('[href="/user.profilo.avvisi"]')!.textContent).toContain('portale.profilo.avvisi');
        expect(posto('portale.menu.agenda')).toBeLessThan(posto('portale.profilo.il_mio_profilo'));
        expect(posto('portale.profilo.il_mio_profilo')).toBeLessThan(posto('portale.profilo.aspetto'));
        expect(posto('portale.profilo.aspetto')).toBeLessThan(posto('portale.profilo.avvisi'));
        expect(posto('portale.profilo.avvisi')).toBeLessThan(posto('portale.profilo.esci'));
    });

    test('«Esci» è un pulsante che non manda un modulo, ed esce come «Esci» dello studio', async () => {
        await apriAltro();
        const esci = nelFoglio('[data-azione="esci"]')!;

        expect(esci.tagName).toBe('BUTTON');
        expect(esci.getAttribute('type')).toBe('button');
        expect(esci.textContent).toContain('portale.profilo.esci');
        expect(nelFoglio('[href="/logout"]')).toBeNull();

        esci.click();
        await aspetta();

        expect(stato.esci).toHaveBeenCalledTimes(1);
    });

    test('senza permessi in «Altro» resta «Assemblee»', async () => {
        stato.permessi = [];
        await apriAltro();
        const voci = [...foglio()!.querySelectorAll('a')].filter((a) => (a.textContent ?? '').includes('portale.menu.')).map((a) => a.getAttribute('href'));

        expect(voci).toEqual(['/user.assemblee.index']);
    });
});

describe('FoglioAltro — «Aspetto»', () => {
    test('è un pulsante che non manda un modulo, e apre la finestra «Aspetto»', async () => {
        await apriAltro();
        const aspetto = nelFoglio('[data-azione="aspetto"]')!;

        expect(aspetto.tagName).toBe('BUTTON');
        expect(aspetto.getAttribute('type')).toBe('button');
        expect(aspetto.textContent).toContain('portale.profilo.aspetto');

        aspetto.click();
        await aspetta();

        expect(document.body.querySelector('[data-finestra="aspetto"]')).not.toBeNull();
    });
});

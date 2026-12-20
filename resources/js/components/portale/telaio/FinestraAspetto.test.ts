// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * La finestra «Aspetto» (compito 1, fase 2): `resources/js/components/portale/telaio/FinestraAspetto.vue`.
 *
 * Riceve `open` e chiede di chiudersi con `update:open` (si usa con `v-model:open`). È un `Dialog` nello standard delle
 * finestre (decisione 608): il `DialogContent` è `[data-finestra="aspetto"]`, ancorato in alto (`top-[…]` e
 * `translate-y-0`, come `RicevutaDialog.vue`), con `@open-auto-focus.prevent`; titolo `portale.aspetto.titolo`,
 * descrizione `portale.aspetto.descrizione`.
 * - Gruppo `portale.aspetto.gruppo_menu`: `button[type="button"][data-scelta-menu="alto|lato"]` con `aria-pressed`, i nomi
 *   `portale.aspetto.menu_alto` e `menu_lato`; sotto `portale.aspetto.aiuto_menu`. Il clic chiama `imposta` di
 *   `useMenuDelPortale`.
 * - Gruppo `portale.aspetto.gruppo_tema`: `button[type="button"][data-scelta-tema="light|dark|system"]` con `aria-pressed`,
 *   i nomi `portale.aspetto.tema_light`, `tema_dark`, `tema_system`; sotto `portale.aspetto.aiuto_tema`. Il clic chiama
 *   `updateAppearance` di `useAppearance`.
 * - La scelta vale subito: niente «Salva», nessuna richiesta.
 * - In fondo `[data-riepilogo]` come nella bozza, «Menu di lato · tema di sistema. Vale subito.»: le due chiavi di
 *   `riepilogoDellAspetto` separate da « · », poi `portale.aspetto.vale_subito`; e
 *   `button[type="button"][data-azione="fatto"]` con `portale.aspetto.fatto`, che chiude.
 *
 * Qui il `Dialog` della libreria è vero e scrive nel documento; `useAppearance` è finto (tocca `matchMedia`, che il
 * documento di prova non ha), `useMenuDelPortale` è vero.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

const tema = vi.hoisted(() => ({ aggiorna: vi.fn() }));

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) => `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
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
const route = (nome?: string) => (nome === undefined ? { has: () => true, current: () => false } : `/${nome}`);
(globalThis as Record<string, unknown>).route = route;
(globalThis as Record<string, unknown>).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const FinestraAspetto = (await import('./FinestraAspetto.vue')).default;
const { useMenuDelPortale } = await import('@/composables/useMenuDelPortale');
const { useAppearance } = await import('@/composables/useAppearance');

let w: VueWrapper | null = null;
const aspetta = async () => {
    await flushPromises();
    await new Promise((r) => setTimeout(r, 30));
    await flushPromises();
};
async function apri() {
    w = mount(FinestraAspetto, { props: { open: true } as never, attachTo: document.body, global: { mocks: { route } } });
    await aspetta();

    return document.body.querySelector('[data-finestra="aspetto"]') as HTMLElement;
}
const q = (selettore: string) => document.body.querySelector(selettore) as HTMLElement | null;
const premuto = (selettore: string) => q(selettore)?.getAttribute('aria-pressed');

beforeEach(() => {
    window.localStorage.clear();
    useMenuDelPortale().imposta('alto');
    useAppearance().appearance.value = 'system';
    tema.aggiorna.mockClear();
});
afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
});

describe('FinestraAspetto — la forma', () => {
    test('chiusa non c\'è; aperta ha il titolo e la descrizione', async () => {
        w = mount(FinestraAspetto, { props: { open: false } as never, attachTo: document.body });
        await aspetta();
        expect(q('[data-finestra="aspetto"]')).toBeNull();
        w.unmount();

        const finestra = await apri();

        expect(finestra).not.toBeNull();
        expect(finestra.querySelector('h2')?.textContent).toContain('portale.aspetto.titolo');
        expect(finestra.textContent).toContain('portale.aspetto.descrizione');
    });

    test('ancorata in alto: non si ricentra quando cambia altezza', async () => {
        const finestra = await apri();

        expect(finestra.className).toMatch(/(^|\s)top-\[/);
        expect(finestra.className).toContain('translate-y-0');
    });

    test('niente si apre o si sceglie da solo quando la finestra si apre', () => {
        const sorgente = readFileSync(resolve(process.cwd(), 'resources/js/components/portale/telaio/FinestraAspetto.vue'), 'utf8');

        expect(sorgente).toMatch(/@open-auto-focus\.prevent|@openAutoFocus\.prevent/);
    });

    test('due gruppi con il loro titolo, e la frase di aiuto sotto ciascuno', async () => {
        const finestra = await apri();
        const html = finestra.innerHTML;
        const posto = (testo: string) => html.indexOf(testo);

        expect(posto('portale.aspetto.gruppo_menu')).toBeGreaterThan(-1);
        expect(posto('portale.aspetto.gruppo_menu')).toBeLessThan(posto('data-scelta-menu="alto"'));
        expect(posto('data-scelta-menu="lato"')).toBeLessThan(posto('portale.aspetto.aiuto_menu'));
        expect(posto('portale.aspetto.aiuto_menu')).toBeLessThan(posto('portale.aspetto.gruppo_tema'));
        expect(posto('portale.aspetto.gruppo_tema')).toBeLessThan(posto('data-scelta-tema="light"'));
        expect(posto('data-scelta-tema="system"')).toBeLessThan(posto('portale.aspetto.aiuto_tema'));
    });

    test('le scelte sono pulsanti che non mandano un modulo, affiancati e con il loro nome; nessun menu del browser', async () => {
        const finestra = await apri();

        expect([...finestra.querySelectorAll('[data-scelta-menu]')].map((b) => b.getAttribute('data-scelta-menu'))).toEqual(['alto', 'lato']);
        expect([...finestra.querySelectorAll('[data-scelta-tema]')].map((b) => b.getAttribute('data-scelta-tema'))).toEqual(['light', 'dark', 'system']);
        for (const scelta of finestra.querySelectorAll('[data-scelta-menu], [data-scelta-tema]')) {
            expect(scelta.tagName).toBe('BUTTON');
            expect(scelta.getAttribute('type')).toBe('button');
        }
        expect(q('[data-scelta-menu="alto"]')!.textContent).toContain('portale.aspetto.menu_alto');
        expect(q('[data-scelta-menu="lato"]')!.textContent).toContain('portale.aspetto.menu_lato');
        expect(q('[data-scelta-tema="light"]')!.textContent).toContain('portale.aspetto.tema_light');
        expect(q('[data-scelta-tema="dark"]')!.textContent).toContain('portale.aspetto.tema_dark');
        expect(q('[data-scelta-tema="system"]')!.textContent).toContain('portale.aspetto.tema_system');
        expect(finestra.querySelector('select')).toBeNull();
        expect(finestra.textContent).not.toMatch(/Salva/i);
    });

    test('ogni pulsante della finestra non manda un modulo', async () => {
        const finestra = await apri();

        for (const pulsante of finestra.querySelectorAll('button')) {
            expect(pulsante.getAttribute('type'), pulsante.outerHTML.slice(0, 80)).toBe('button');
        }
    });
});

describe('FinestraAspetto — la scelta vale subito', () => {
    test('le scelte di adesso sono premute', async () => {
        useMenuDelPortale().imposta('lato');
        useAppearance().appearance.value = 'dark';
        await apri();

        expect(premuto('[data-scelta-menu="lato"]')).toBe('true');
        expect(premuto('[data-scelta-menu="alto"]')).toBe('false');
        expect(premuto('[data-scelta-tema="dark"]')).toBe('true');
        expect(premuto('[data-scelta-tema="light"]')).toBe('false');
        expect(premuto('[data-scelta-tema="system"]')).toBe('false');
    });

    test('il menu di lato: cambia subito e resta su questo browser', async () => {
        await apri();

        q('[data-scelta-menu="lato"]')!.click();
        await aspetta();

        expect(useMenuDelPortale().menu.value).toBe('lato');
        expect(window.localStorage.getItem('portale.menu')).toBe('lato');
        expect(premuto('[data-scelta-menu="lato"]')).toBe('true');
        expect(premuto('[data-scelta-menu="alto"]')).toBe('false');
    });

    test('il tema scuro: cambia subito, con lo strumento del tema del programma', async () => {
        await apri();

        q('[data-scelta-tema="dark"]')!.click();
        await aspetta();

        expect(tema.aggiorna).toHaveBeenCalledWith('dark');
        expect(premuto('[data-scelta-tema="dark"]')).toBe('true');
        expect(premuto('[data-scelta-tema="system"]')).toBe('false');
    });

    test('il riepilogo in fondo dice le scelte di adesso, e che valgono subito, come nella bozza', async () => {
        await apri();
        const riepilogo = () => (q('[data-riepilogo]')!.textContent ?? '').replace(/\s+/g, ' ').trim();

        expect(riepilogo()).toContain('portale.aspetto.riepilogo_menu_alto · portale.aspetto.riepilogo_tema_system');
        expect(riepilogo().indexOf('portale.aspetto.riepilogo_tema_system')).toBeLessThan(riepilogo().indexOf('portale.aspetto.vale_subito'));

        q('[data-scelta-menu="lato"]')!.click();
        q('[data-scelta-tema="light"]')!.click();
        await aspetta();

        expect(riepilogo()).toContain('portale.aspetto.riepilogo_menu_lato · portale.aspetto.riepilogo_tema_light');
        expect(riepilogo()).toContain('portale.aspetto.vale_subito');
    });

    test('«Fatto» sta in fondo, dopo le scelte, e chiude la finestra', async () => {
        const finestra = await apri();
        const fatto = q('[data-azione="fatto"]')!;

        expect(fatto.tagName).toBe('BUTTON');
        expect(fatto.getAttribute('type')).toBe('button');
        expect(fatto.textContent).toContain('portale.aspetto.fatto');
        expect(finestra.innerHTML.indexOf('data-scelta-tema="system"')).toBeLessThan(finestra.innerHTML.indexOf('data-riepilogo'));
        expect(finestra.innerHTML.indexOf('data-scelta-tema="system"')).toBeLessThan(finestra.innerHTML.indexOf('data-azione="fatto"'));

        fatto.click();
        await aspetta();

        expect(w!.emitted('update:open')?.at(-1)).toEqual([false]);
    });
});

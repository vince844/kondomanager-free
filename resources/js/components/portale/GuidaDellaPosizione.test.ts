// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * La guida a cassetto di «La mia posizione» (decisione del 22/11/2026: la guida c'è in ogni pagina, come nella Casa):
 * `resources/js/components/portale/GuidaDellaPosizione.vue`.
 *
 * Riceve `open` e chiede di chiudersi con `update:open`. È uno `Sheet` di `@/components/ui/sheet`; il cassetto aperto è
 * `[data-guida="posizione"]` (sul `SheetContent`). Il titolo `portale.guida.posizione.titolo`, la descrizione
 * `portale.guida.posizione.descrizione`, poi le voci a schema nell'ordine della pagina nella forma P4 (tappa 14), ognuna un
 * titolo e una riga (`portale.guida.posizione.<voce>.titolo` e `.testo`, `[data-voce]`): `tre_cifre`, `da_pagare_adesso`,
 * `come_pagare`, `scadenze`, `tutte_le_rate`, `versamenti`, `manca`; con `piuPalazzi` prima di tutte `palazzi`. Nessuna
 * voce in viola (decisione 1515).
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) => `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));
(globalThis as Record<string, unknown>).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const GuidaDellaPosizione = (await import('./GuidaDellaPosizione.vue')).default;

const VOCI = ['tre_cifre', 'da_pagare_adesso', 'come_pagare', 'scadenze', 'tutte_le_rate', 'versamenti', 'manca'];
let w: VueWrapper | null = null;
const aspetta = async () => {
    await flushPromises();
    await new Promise((r) => setTimeout(r, 30));
    await flushPromises();
};
const guida = () => document.body.querySelector('[data-guida="posizione"]') as HTMLElement | null;

afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
});

describe('GuidaDellaPosizione', () => {
    test('chiusa non c\'è; aperta ha il titolo e la descrizione', async () => {
        w = mount(GuidaDellaPosizione, { props: { open: false } as never, attachTo: document.body });
        await aspetta();
        expect(guida()).toBeNull();

        await w.setProps({ open: true } as never);
        await aspetta();

        expect(guida()).not.toBeNull();
        expect(guida()!.textContent).toContain('portale.guida.posizione.titolo');
        expect(guida()!.textContent).toContain('portale.guida.posizione.descrizione');
    });

    test('le sette voci della pagina, ognuna con il titolo e la sua riga, nell\'ordine; senza più palazzi niente voce dei palazzi', async () => {
        w = mount(GuidaDellaPosizione, { props: { open: true } as never, attachTo: document.body });
        await aspetta();
        const html = guida()!.innerHTML;
        const posti = VOCI.flatMap((voce) => [html.indexOf(`portale.guida.posizione.${voce}.titolo`), html.indexOf(`portale.guida.posizione.${voce}.testo`)]);

        expect([...guida()!.querySelectorAll('[data-voce]')].map((v) => v.getAttribute('data-voce'))).toEqual(VOCI);
        expect(posti.every((p) => p > -1)).toBe(true);
        expect(posti).toEqual([...posti].sort((a, b) => a - b));
        expect(html).not.toContain('portale.guida.posizione.palazzi.');
    });

    test('con più palazzi la voce dei palazzi viene per prima', async () => {
        w = mount(GuidaDellaPosizione, { props: { open: true, piuPalazzi: true } as never, attachTo: document.body });
        await aspetta();

        expect([...guida()!.querySelectorAll('[data-voce]')].map((v) => v.getAttribute('data-voce'))).toEqual(['palazzi', ...VOCI]);
        expect(guida()!.innerHTML).toContain('portale.guida.posizione.palazzi.testo');
    });

    test('nessuna voce in viola, indaco o porpora (decisione 1515)', async () => {
        w = mount(GuidaDellaPosizione, { props: { open: true, piuPalazzi: true } as never, attachTo: document.body });
        await aspetta();

        expect(guida()!.innerHTML).not.toMatch(/\b(?:[a-z]+:)*(?:bg|text|border|ring)-(?:violet|indigo|purple|fuchsia)-/);
    });

    test('chiudendo il cassetto lo chiede a chi l\'ha aperto', async () => {
        w = mount(GuidaDellaPosizione, { props: { open: true } as never, attachTo: document.body });
        await aspetta();

        guida()!.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
        await aspetta();

        expect(w.emitted('update:open')?.at(-1)).toEqual([false]);
    });
});

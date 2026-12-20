// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * La guida a cassetto della Casa (compito 1, fase 3): `resources/js/components/portale/casa/GuidaDellaCasa.vue`.
 *
 * Riceve `open` e chiede di chiudersi con `update:open`, come `resources/js/components/guides/AssembleaGuide.vue`. È uno
 * `Sheet` di `@/components/ui/sheet`; il cassetto aperto è `[data-guida="casa"]` (sul `SheetContent`). Il titolo
 * `portale.guida.casa.titolo`, la descrizione `portale.guida.casa.descrizione`, poi cinque voci a schema, ognuna un titolo
 * e una riga, nell'ordine: `da_fare`, `situazione`, `assemblea`, `linguette` (dalla tappa 14, la scheda della Casa G), `manca` (`portale.guida.casa.<voce>.titolo` e
 * `.testo`). Nessun paragrafo lungo e nessuna frase scritta nel file.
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

const GuidaDellaCasa = (await import('./GuidaDellaCasa.vue')).default;

const VOCI = ['da_fare', 'situazione', 'assemblea', 'linguette', 'manca'];
let w: VueWrapper | null = null;
const aspetta = async () => {
    await flushPromises();
    await new Promise((r) => setTimeout(r, 30));
    await flushPromises();
};
const guida = () => document.body.querySelector('[data-guida="casa"]') as HTMLElement | null;

afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
});

describe('GuidaDellaCasa', () => {
    test('chiusa non c\'è; aperta ha il titolo e la descrizione', async () => {
        w = mount(GuidaDellaCasa, { props: { open: false } as never, attachTo: document.body });
        await aspetta();
        expect(guida()).toBeNull();

        await w.setProps({ open: true } as never);
        await aspetta();

        expect(guida()).not.toBeNull();
        expect(guida()!.textContent).toContain('portale.guida.casa.titolo');
        expect(guida()!.textContent).toContain('portale.guida.casa.descrizione');
    });

    test('le cinque voci, ognuna con il titolo e la sua riga, nell\'ordine', async () => {
        w = mount(GuidaDellaCasa, { props: { open: true } as never, attachTo: document.body });
        await aspetta();
        const html = guida()!.innerHTML;
        const posti = VOCI.flatMap((voce) => [html.indexOf(`portale.guida.casa.${voce}.titolo`), html.indexOf(`portale.guida.casa.${voce}.testo`)]);

        expect(posti.every((p) => p > -1)).toBe(true);
        expect(posti).toEqual([...posti].sort((a, b) => a - b));
    });

    test('chiudendo il cassetto lo chiede a chi l\'ha aperto', async () => {
        w = mount(GuidaDellaCasa, { props: { open: true } as never, attachTo: document.body });
        await aspetta();

        guida()!.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
        await aspetta();

        expect(w.emitted('update:open')?.at(-1)).toEqual([false]);
    });
});

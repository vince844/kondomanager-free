// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La guida a cassetto delle assemblee (tappa 15), nella forma delle altre guide del portale: riceve `open`, emette `update:open`; uno `Sheet`
 * con il titolo, la descrizione e le cinque voci di `portale.guida.assemblee.*` (elenco, convocazione, delega, verbale, manca), nell'ordine.
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => chiave,
    transChoice: (chiave: string, numero: number) => `${chiave}#${numero}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));
(globalThis as Record<string, unknown>).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const GuidaDelleAssemblee = (await import('./GuidaDelleAssemblee.vue')).default;

let w: VueWrapper | null = null;
const aspetta = async () => {
    await flushPromises();
    await new Promise((r) => setTimeout(r, 30));
    await flushPromises();
};

afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
});

describe('la guida delle assemblee', () => {
    test('chiusa non c\'è; aperta ha il titolo, la descrizione e le voci nell\'ordine', async () => {
        w = mount(GuidaDelleAssemblee, { props: { open: false } as never, attachTo: document.body });
        await aspetta();
        expect(document.body.querySelector('[data-guida="assemblee"]')).toBeNull();

        await w.setProps({ open: true } as never);
        await aspetta();
        const guida = document.body.querySelector('[data-guida="assemblee"]') as HTMLElement;
        expect(guida.textContent).toContain('portale.guida.assemblee.titolo');
        expect(guida.textContent).toContain('portale.guida.assemblee.descrizione');
        const html = guida.innerHTML;
        const posti = ['elenco', 'convocazione', 'delega', 'verbale', 'manca'].flatMap((v) => [
            html.indexOf(`portale.guida.assemblee.${v}.titolo`),
            html.indexOf(`portale.guida.assemblee.${v}.testo`),
        ]);
        expect(posti.every((p) => p > -1)).toBe(true);
        expect(posti).toEqual([...posti].sort((a, b) => a - b));
    });

    test('chiudendo il cassetto lo chiede a chi l\'ha aperto', async () => {
        w = mount(GuidaDelleAssemblee, { props: { open: true } as never, attachTo: document.body });
        await aspetta();
        (document.body.querySelector('[data-guida="assemblee"]') as HTMLElement).dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
        await aspetta();
        expect(w.emitted('update:open')?.at(-1)).toEqual([false]);
    });
});

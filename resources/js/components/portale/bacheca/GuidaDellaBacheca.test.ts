// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * La guida a cassetto della Bacheca (compito 4, fase 5; bozza, scena 7):
 * `resources/js/components/portale/bacheca/GuidaDellaBacheca.vue`.
 *
 * Riceve `open: boolean`, emette `update:open`. Uno `Sheet` da destra (`[data-guida="bacheca"]`) con titolo,
 * descrizione e le otto voci nell'ordine, ciascuna con `[data-voce="<chiave>"]`:
 * bacheca, in_evidenza, conferma, solo_per_te, commenti, allegati, email, aperture.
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

const GuidaDellaBacheca = (await import('./GuidaDellaBacheca.vue')).default;

const VOCI = ['bacheca', 'in_evidenza', 'conferma', 'solo_per_te', 'commenti', 'allegati', 'email', 'aperture'] as const;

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

describe('GuidaDellaBacheca', () => {
    test('chiusa non c\'è; aperta nel cassetto da destra mostra titolo, descrizione e le otto voci nell\'ordine con [data-voce]', async () => {
        w = mount(GuidaDellaBacheca, { props: { open: false } as never, attachTo: document.body });
        await aspetta();
        expect(document.body.querySelector('[data-guida="bacheca"]')).toBeNull();

        await w.setProps({ open: true } as never);
        await aspetta();
        const guida = document.body.querySelector('[data-guida="bacheca"]') as HTMLElement;
        expect(guida).not.toBeNull();
        expect(guida.textContent).toContain('portale.guida.bacheca.titolo');
        expect(guida.textContent).toContain('portale.guida.bacheca.descrizione');

        const elementi = [...guida.querySelectorAll('[data-voce]')];
        expect(elementi.map((el) => el.getAttribute('data-voce'))).toEqual([...VOCI]);
        for (const voce of VOCI) {
            const el = guida.querySelector(`[data-voce="${voce}"]`) as HTMLElement;
            expect(el.textContent).toContain(`portale.guida.bacheca.${voce}.titolo`);
            expect(el.textContent).toContain(`portale.guida.bacheca.${voce}.testo`);
        }
    });

    test('chiudendo con Escape chiede a chi l\'ha aperta di chiuderla', async () => {
        w = mount(GuidaDellaBacheca, { props: { open: true } as never, attachTo: document.body });
        await aspetta();
        (document.body.querySelector('[data-guida="bacheca"]') as HTMLElement).dispatchEvent(
            new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }),
        );
        await aspetta();

        expect(w.emitted('update:open')?.at(-1)).toEqual([false]);
    });
});

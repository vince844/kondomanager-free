// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * Le guide a cassetto delle segnalazioni (compito 5, fase 2), nella forma di `GuidaDellaCasa.vue` (riceve `open`, emette
 * `update:open`; uno `Sheet` con il titolo, la descrizione e le voci, ognuna un titolo e una riga):
 * - `components/portale/segnalazioni/GuidaDelleSegnalazioni.vue`, nuova, per l'elenco: `[data-guida="segnalazioni"]`, con
 *   le voci di `portale.guida.segnalazioni.*`: schede, stato, nuova, urgente, chi;
 * - `components/portale/segnalazioni/GuidaDellaSegnalazione.vue`, del compito 2, per la scheda: alle sue tre voci (strada,
 *   assemblea, stato) se ne aggiungono due, commenti e foto, in fondo.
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

const GuidaDelleSegnalazioni = (await import('./GuidaDelleSegnalazioni.vue')).default;
const GuidaDellaSegnalazione = (await import('./GuidaDellaSegnalazione.vue')).default;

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

describe.each([
    { nome: 'segnalazioni', componente: GuidaDelleSegnalazioni, voci: ['schede', 'stato', 'nuova', 'urgente', 'chi'] },
    { nome: 'segnalazione', componente: GuidaDellaSegnalazione, voci: ['strada', 'assemblea', 'stato', 'commenti', 'foto'] },
])('la guida $nome', ({ nome, componente, voci }) => {
    test('chiusa non c\'è; aperta ha il titolo, la descrizione e le voci nell\'ordine', async () => {
        w = mount(componente, { props: { open: false } as never, attachTo: document.body });
        await aspetta();
        expect(document.body.querySelector(`[data-guida="${nome}"]`)).toBeNull();

        await w.setProps({ open: true } as never);
        await aspetta();
        const guida = document.body.querySelector(`[data-guida="${nome}"]`) as HTMLElement;
        expect(guida.textContent).toContain(`portale.guida.${nome}.titolo`);
        expect(guida.textContent).toContain(`portale.guida.${nome}.descrizione`);
        const html = guida.innerHTML;
        const posti = voci.flatMap((v) => [html.indexOf(`portale.guida.${nome}.${v}.titolo`), html.indexOf(`portale.guida.${nome}.${v}.testo`)]);
        expect(posti.every((p) => p > -1)).toBe(true);
        expect(posti).toEqual([...posti].sort((a, b) => a - b));
    });

    test('chiudendo il cassetto lo chiede a chi l\'ha aperto', async () => {
        w = mount(componente, { props: { open: true } as never, attachTo: document.body });
        await aspetta();
        (document.body.querySelector(`[data-guida="${nome}"]`) as HTMLElement).dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
        await aspetta();

        expect(w.emitted('update:open')?.at(-1)).toEqual([false]);
    });
});

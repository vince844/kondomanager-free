// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La finestra di conferma di tutto il programma (Coda 1070): pulsanti da 30 px, prima l'azione e poi «Annulla», il colore sul pulsante. Il fuoco
 * all'apertura resta su «Annulla»: Invio non conferma niente per sbaglio.
 */

import { afterEach, describe, expect, test } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import ConfirmDialog from './ConfirmDialog.vue';

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; document.body.innerHTML = ''; });

async function monta(props: Record<string, unknown> = {}) {
    w = mount(ConfirmDialog as never, { attachTo: document.body, props: { modelValue: true, title: 'Eliminare «Verbale 2026»?', description: 'Non si può annullare.', ...props } as never });
    await flushPromises();
}
const pulsanti = () => [...document.body.querySelectorAll<HTMLButtonElement>('[data-pulsanti-conferma] button')];

describe('ConfirmDialog', () => {
    test('prima l\'azione, poi «Annulla», tutti e due da 30 px', async () => {
        await monta({ confirmText: 'Elimina', variant: 'destructive' });
        expect(pulsanti().map((b) => b.textContent?.trim())).toEqual(['Elimina', 'Annulla']);
        for (const b of pulsanti()) expect(b.className).toContain('h-[30px]');
    });

    test.each([
        ['destructive', 'bg-red-600'],
        ['warning', 'bg-amber-600'],
        ['default', 'bg-neutral-950'],
    ])('«%s»: il pulsante è %s, il titolo resta nero', async (variant, colore) => {
        await monta({ variant });
        expect(pulsanti()[0].className).toContain(colore);
        expect(document.body.querySelector('h2')!.className).not.toMatch(/text-(red|amber)/);
    });

    test('il cestino solo per chi elimina o toglie: uno storno rosso non è un cestino', async () => {
        await monta({ confirmText: 'Elimina 2', variant: 'destructive' });
        expect(pulsanti()[0].querySelector('svg')).not.toBeNull();
        w!.unmount(); document.body.innerHTML = '';
        await monta({ confirmText: 'Storna', variant: 'destructive' });
        expect(pulsanti()[0].querySelector('svg')).toBeNull();
    });

    test('all\'apertura il fuoco è su «Annulla»', async () => {
        await monta();
        expect(document.activeElement?.textContent?.trim()).toBe('Annulla');
    });

    test('l\'azione conferma, «Annulla» chiude senza confermare', async () => {
        await monta();
        pulsanti()[1].click();
        await flushPromises();
        expect(w!.emitted('confirm')).toBeUndefined();
        expect(w!.emitted('update:modelValue')?.at(-1)).toEqual([false]);
        w!.unmount(); document.body.innerHTML = '';
        await monta();
        pulsanti()[0].click();
        await flushPromises();
        expect(w!.emitted('confirm')).toHaveLength(1);
    });

    test('mentre lavora l\'azione è spenta e dice che cosa fa', async () => {
        await monta({ loading: true, loadingText: 'Elimino…' });
        expect(pulsanti()[0].disabled).toBe(true);
        expect(pulsanti()[0].textContent?.trim()).toBe('Elimino…');
    });
});

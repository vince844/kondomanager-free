// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * Le due guide del compito 7 (fase 2): `GuidaDelProfilo.vue` (le tre schede del profilo) e `GuidaDelBenvenuto.vue` (la pagina
 * per chi non è ancora collegato), nella forma di `GuidaDellaSegnalazione.vue`: un cassetto, il titolo, la descrizione, una voce
 * per funzione con il titolo e una riga, testi a schema. Props `open`; emettono `update:open`.
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => chiave,
    transChoice: (chiave: string) => chiave,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
}));

const guide = {
    profilo: { componente: (await import('./GuidaDelProfilo.vue')).default, voci: ['raggiunge', 'casa', 'sicurezza', 'password', 'due_passaggi', 'avvisi', 'essenziale', 'dati'] },
    benvenuto: { componente: (await import('./GuidaDelBenvenuto.vue')).default, voci: ['invito', 'collegamento', 'dati', 'documento', 'scollegato'] },
};

let w: VueWrapper | null = null;
afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
});

describe.each(Object.entries(guide))('la guida «%s»', (nome, { componente, voci }) => {
    test('il cassetto con il titolo, la descrizione e le voci nell\'ordine, ognuna con il titolo e la riga', async () => {
        w = mount(componente, { props: { open: true }, attachTo: document.body });
        await flushPromises();
        const cassetto = document.body.querySelector(`[data-guida="${nome}"]`) as HTMLElement;

        expect(cassetto).not.toBeNull();
        expect(cassetto.textContent).toContain(`portale.guida.${nome}.titolo`);
        expect(cassetto.textContent).toContain(`portale.guida.${nome}.descrizione`);
        const trovate = [...cassetto.querySelectorAll('[data-voce-guida]')];
        expect(trovate.map((v) => v.getAttribute('data-voce-guida'))).toEqual(voci);
        for (const voce of trovate) {
            const chiave = voce.getAttribute('data-voce-guida');
            expect(voce.textContent).toContain(`portale.guida.${nome}.${chiave}.titolo`);
            expect(voce.textContent).toContain(`portale.guida.${nome}.${chiave}.testo`);
        }
    });

    test('«Chiudi» chiede di chiudere', async () => {
        w = mount(componente, { props: { open: true }, attachTo: document.body });
        await flushPromises();
        const chiudi = [...document.body.querySelectorAll('button')].find((b) => b.textContent?.includes('portale.guida.chiudi')) as HTMLButtonElement;
        chiudi.click();
        await flushPromises();

        expect(w.emitted('update:open')?.at(-1)).toEqual([false]);
    });
});

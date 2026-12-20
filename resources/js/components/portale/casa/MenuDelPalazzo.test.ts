// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * Il menu del palazzo della Casa (decisione 1526, forma R1): `resources/js/components/portale/casa/MenuDelPalazzo.vue`.
 *
 * - Il pulsante `[data-azione="scegli-palazzo"]` è bianco, alto 30 px, largo 240 px dal tablet in su e tutta la riga sul
 *   telefono, col nome del palazzo scelto (`[data-campo="nome-palazzo"]`) e la freccia, come il menu dei condomini dello studio.
 * - Aperto, `[data-menu-palazzi]` ha un `button[data-palazzo]` per palazzo, col nome e la qualifica con la maiuscola; quello
 *   scelto ha `aria-current="true"` e il nome in grassetto, senza spunta (decisione 1459).
 * - Scegliere un altro palazzo chiude il menu e dice `scelto` con il suo id; scegliere quello di adesso chiude e basta.
 * - Il mouse su un altro palazzo (o il fuoco) dice `prepara` con il suo id: la Casa lo precarica; su quello di adesso niente.
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { nextTick } from 'vue';
import type { PalazzoDelPortale } from '@/types/portale';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => chiave,
    transChoice: (chiave: string, numero: number) => `${chiave}#${numero}`,
}));

(globalThis as Record<string, unknown>).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const MenuDelPalazzo = (await import('./MenuDelPalazzo.vue')).default;

const palazzo = (id: number, nome: string, qualifica: string | null): PalazzoDelPortale =>
    ({ id, nome, qualifica, disponibile: true, motivo: null, riepilogo: null }) as PalazzoDelPortale;

const PALAZZI = [palazzo(16, 'Via roma', 'proprietario'), palazzo(344, 'Condominio di prova due (portale)', 'inquilino')];

let montati: VueWrapper[] = [];

const aspetta = async () => {
    await flushPromises();
    await new Promise((r) => setTimeout(r, 30));
    await flushPromises();
};

afterEach(() => {
    montati.forEach((w) => w.unmount());
    montati = [];
    document.body.innerHTML = '';
});

function monta(scelto = 16) {
    const w = mount(MenuDelPalazzo, { props: { palazzi: PALAZZI, scelto }, attachTo: document.body });
    montati.push(w);

    return w;
}

async function apri(w: VueWrapper) {
    // reka-ui apre il menu alla pressione sul pulsante: il dito si appoggia sul nome e si alza (la pressione, poi il clic), e gli
    // eventi salgono al pulsante, come in `MenuDelProfilo.test.ts`.
    const nome = w.find('[data-azione="scegli-palazzo"] [data-campo="nome-palazzo"]').element;
    nome.dispatchEvent(new MouseEvent('pointerdown', { bubbles: true, cancelable: true, button: 0, ctrlKey: false }));
    nome.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, button: 0, ctrlKey: false }));
    await aspetta();
}

const voci = () => [...document.querySelectorAll<HTMLButtonElement>('[data-menu-palazzi] [data-palazzo]')];

describe('MenuDelPalazzo', () => {
    test('il pulsante: bianco, 30 px, 240 px dal tablet e tutta la riga sul telefono, col nome del palazzo scelto', () => {
        const w = monta(344);
        const pulsante = w.find('[data-azione="scegli-palazzo"]');

        expect(pulsante.find('[data-campo="nome-palazzo"]').text()).toBe('Condominio di prova due (portale)');
        expect(pulsante.classes()).toEqual(expect.arrayContaining(['h-8', 'sm:h-[30px]', 'w-full', 'sm:w-[240px]', 'bg-card', 'border-neutral-300', 'dark:border-neutral-700', 'dark:bg-neutral-800', 'text-[13px]']));
        // Il nome del pulsante contiene il nome visibile (WCAG 2.5.3): niente aria-label, «Scegli il palazzo:» solo per chi non vede lo schermo.
        expect(pulsante.attributes('aria-label')).toBeUndefined();
        expect(pulsante.find('.sr-only').text()).toBe('portale.casa.intestazione.scegli_palazzo:');
        expect(pulsante.find('svg').exists()).toBe(true);
    });

    test('aperto, un palazzo per riga col nome e la qualifica; quello scelto in grassetto e senza spunta', async () => {
        const w = monta();
        await apri(w);

        expect(voci().map((v) => Number(v.dataset.palazzo))).toEqual([16, 344]);
        expect(voci()[0].textContent).toContain('Proprietario');
        expect(voci()[1].textContent).toContain('Inquilino');
        expect(voci()[0].getAttribute('aria-current')).toBe('true');
        expect(voci()[1].hasAttribute('aria-current')).toBe(false);
        expect(voci()[0].querySelector('span')!.classList.contains('font-semibold')).toBe(true);
        expect(voci()[1].querySelector('span')!.classList.contains('font-medium')).toBe(true);
        expect(voci()[0].querySelector('svg')).toBeNull();
    });

    test('scegliere un altro palazzo dice «scelto» con il suo id; quello di adesso no', async () => {
        const w = monta();
        await apri(w);
        voci()[1].click();
        await nextTick();

        expect(w.emitted('scelto')).toEqual([[344]]);

        await apri(w);
        voci()[0].click();
        await nextTick();

        expect(w.emitted('scelto')).toEqual([[344]]);
    });

    test('il mouse o il fuoco su un altro palazzo dice «prepara»; su quello di adesso niente', async () => {
        const w = monta();
        await apri(w);
        voci()[0].dispatchEvent(new Event('pointerenter'));
        voci()[1].dispatchEvent(new Event('pointerenter'));
        voci()[1].dispatchEvent(new FocusEvent('focus'));
        await nextTick();

        expect(w.emitted('prepara')).toEqual([[344], [344]]);
        expect(w.emitted('scelto')).toBeUndefined();
    });
});

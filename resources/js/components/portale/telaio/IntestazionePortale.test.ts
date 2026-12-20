// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * L'intestazione delle pagine del portale (compito 1, fase 2): `resources/js/components/portale/telaio/IntestazionePortale.vue`.
 *
 * Props `titolo`, `sottotitolo?`; slot `accanto-al-titolo` e `pulsanti`; emette `guida`.
 * - `[data-intestazione]`: a sinistra il blocco del titolo con le classi di `PageHeaderGuide.vue` (`pl-5 border-l-2
 *   border-primary py-1`), l'`h1` `[data-campo="titolo"]` con `text-2xl font-extrabold tracking-tight leading-none`, il
 *   sottotitolo con `text-sm text-slate-500 dark:text-neutral-400 mt-2` (nel tema scuro il grigio neutro dello studio, decisione 1547);
 * - a destra lo slot `pulsanti` e `PulsanteGuida` (`[data-azione="guida"]`, il testo `portale.guida.pulsante`), su una
 *   fila che non va a capo da `md` in su (`md:flex-nowrap`); al telefono larghi quanto lo schermo (`w-full`).
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) => `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));

const IntestazionePortale = (await import('./IntestazionePortale.vue')).default;

const monta = (props: Record<string, unknown> = {}, slots: Record<string, string> = {}) =>
    mount(IntestazionePortale, { props: { titolo: 'Buongiorno, Mario', sottotitolo: 'Condominio Via Roma 12 · interno 4, scala B', ...props } as never, slots });

describe('IntestazionePortale — il titolo', () => {
    test('il titolo nell\'h1, senza linea colorata a sinistra', () => {
        const w = monta();
        const h1 = w.find('[data-intestazione] h1[data-campo="titolo"]');

        expect(h1.text()).toBe('Buongiorno, Mario');
        expect(h1.classes()).toEqual(expect.arrayContaining(['text-xl', 'font-semibold', 'tracking-tight', 'leading-tight']));
        let blocco: Element | null = h1.element;
        while (blocco && !blocco.classList.contains('border-l-2')) {
            blocco = blocco.parentElement;
        }
        expect(blocco, 'il titolo non ha più la linea a sinistra').toBeNull();
    });

    test('il sottotitolo sotto il titolo, piccolo e grigio', () => {
        const w = monta();
        const sotto = w.findAll('[data-intestazione] *').find((e) => e.text() === 'Condominio Via Roma 12 · interno 4, scala B');

        expect(sotto, 'manca il sottotitolo').toBeTruthy();
        expect(sotto!.classes()).toEqual(expect.arrayContaining(['text-[13px]', 'text-slate-500', 'dark:text-neutral-400', 'mt-0.5']));
    });

    test('senza sottotitolo non resta una riga vuota', () => {
        const w = monta({ sottotitolo: undefined });

        expect(w.findAll('[data-intestazione] p').filter((p) => p.text() === '')).toHaveLength(0);
    });

    test('accanto al titolo ciò che la pagina mette nello slot', () => {
        const w = monta({}, { 'accanto-al-titolo': '<span data-accanto>Convocata</span>' });
        const accanto = w.find('[data-accanto]');

        expect(accanto.exists()).toBe(true);
        expect(accanto.element.parentElement).toBe(w.find('h1').element.parentElement);
    });
});

describe('IntestazionePortale — i pulsanti', () => {
    test('i pulsanti della pagina e «Guida» stanno su una fila, larga quanto lo schermo al telefono', () => {
        const w = monta({}, { pulsanti: '<button type="button" data-pulsante-della-pagina>Stampa</button>' });
        const guida = w.find('[data-azione="guida"]').element;
        const pagina = w.find('[data-pulsante-della-pagina]').element;
        let fila: Element | null = guida.parentElement;
        while (fila && !(fila.contains(pagina) && fila.classList.contains('md:flex-nowrap'))) {
            fila = fila.parentElement;
        }

        expect(fila, 'i pulsanti non stanno su una fila con md:flex-nowrap').not.toBeNull();
        expect(fila!.classList.contains('w-full') || fila!.parentElement?.classList.contains('w-full')).toBe(true);
    });

    test('«Guida» è un pulsante che non manda un modulo, con il suo nome dal file di lingua', () => {
        const guida = monta().find('[data-azione="guida"]');

        expect(guida.element.tagName).toBe('BUTTON');
        expect(guida.attributes('type')).toBe('button');
        expect(guida.text()).toContain('portale.guida.pulsante');
        expect(guida.classes()).toContain('h-8');
    });

    test('«Guida» chiede alla pagina di aprire la guida', async () => {
        const w = monta();

        await w.find('[data-azione="guida"]').trigger('click');

        expect(w.emitted('guida')).toHaveLength(1);
    });
});

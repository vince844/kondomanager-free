// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { mount } from '@vue/test-utils';
import { afterEach, describe, expect, test, vi } from 'vitest';
import { defineComponent, withDirectives, h } from 'vue';
import LinguetteStatoElenco from '@/components/LinguetteStatoElenco.vue';
import { doveSfuma, scorriFinoA, vSfumaAiBordi } from './sfumaAiBordi';

/** Una barra larga 200 con dentro 500 di linguette: il browser di prova non misura, le misure si danno a mano. */
function misure(barra: HTMLElement, visibile: number, intero: number): void {
    Object.defineProperty(barra, 'clientWidth', { configurable: true, value: visibile });
    Object.defineProperty(barra, 'scrollWidth', { configurable: true, value: intero });
}

const rettangolo = (left: number, right: number) => ({ left, right }) as DOMRect;

afterEach(() => vi.restoreAllMocks());

describe('Una barra che si scorre di lato sfuma dove c’è altro', () => {
    test('niente se ci sta tutta; poi destra, tutte e due, sinistra', () => {
        expect(doveSfuma({ scrollLeft: 0, scrollWidth: 200, clientWidth: 200 })).toBe('');
        expect(doveSfuma({ scrollLeft: 0, scrollWidth: 500, clientWidth: 200 })).toBe('destra');
        expect(doveSfuma({ scrollLeft: 120, scrollWidth: 500, clientWidth: 200 })).toBe('entrambi');
        expect(doveSfuma({ scrollLeft: 300, scrollWidth: 500, clientWidth: 200 })).toBe('sinistra');
    });

    test('una voce coperta si porta fuori dalla sfumatura, una che si vede resta dov’è', () => {
        const barra = document.createElement('div');
        const voce = document.createElement('button');
        barra.scrollLeft = 100;
        vi.spyOn(barra, 'getBoundingClientRect').mockReturnValue(rettangolo(0, 200));

        const dove = vi.spyOn(voce, 'getBoundingClientRect');
        dove.mockReturnValue(rettangolo(60, 140));
        expect(scorriFinoA(barra, voce)).toBe(100);
        dove.mockReturnValue(rettangolo(170, 250));
        expect(scorriFinoA(barra, voce)).toBe(194);
        dove.mockReturnValue(rettangolo(-30, 50));
        expect(scorriFinoA(barra, voce)).toBe(26);
    });

    test('la barra segna da che parte sfuma mentre si scorre, e smette quando la pagina si chiude', async () => {
        const Barra = defineComponent({ render: () => withDirectives(h('nav', [h('button', 'Una')]), [[vSfumaAiBordi]]) });
        const w = mount(Barra);
        const barra = w.element as HTMLElement;
        expect(barra.dataset.sfuma).toBeUndefined();

        misure(barra, 200, 500);
        await w.trigger('scroll');
        expect(barra.dataset.sfuma).toBe('destra');
        expect(barra.style.getPropertyValue('--sfuma-sinistra')).toBe('0px');
        expect(barra.style.getPropertyValue('--sfuma-destra')).toBe('44px');
        // Quando restano pochi pixel la sfumatura è larga quanto loro, e la parola si legge.
        barra.scrollLeft = 288;
        await w.trigger('scroll');
        expect(barra.style.getPropertyValue('--sfuma-destra')).toBe('12px');
        barra.scrollLeft = 300;
        await w.trigger('scroll');
        expect(barra.dataset.sfuma).toBe('sinistra');

        w.unmount();
        barra.scrollLeft = 0;
        barra.dispatchEvent(new Event('scroll'));
        expect(barra.dataset.sfuma).toBe('sinistra');
    });

    test('le linguette di un elenco: la forma corta solo per il telefono, quella intera resta nel suggerimento', () => {
        const w = mount(LinguetteStatoElenco, {
            props: {
                attiva: 'tutti',
                ariaLabel: 'Quando',
                linguette: [
                    { chiave: 'tutti', etichetta: 'Prossimi 60 giorni', corta: '60 giorni', numero: 14 },
                    { chiave: 'altre', etichetta: 'Altre', numero: 2 },
                ],
            },
        });
        const prima = w.get('[data-stato="tutti"]');
        expect(prima.get('[data-corta]').text()).toBe('60 giorni');
        expect(prima.get('[data-corta]').classes()).toContain('sm:hidden');
        expect(prima.get('span').classes()).toContain('max-sm:hidden');
        expect(prima.attributes('title')).toBe('Prossimi 60 giorni');
        expect(w.get('[data-stato="altre"]').find('[data-corta]').exists()).toBe(false);
        expect(w.get('[data-stato="altre"]').attributes('title')).toBeUndefined();
    });
});

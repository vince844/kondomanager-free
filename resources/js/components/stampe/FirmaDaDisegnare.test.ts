// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La firma disegnata (decisione 1039): la finestra con il riquadro bianco, la riga e la «×», «Firma qui» finché non c'è un tratto; «Ricomincia» e
 * «Usa questa firma» spenti a riquadro vuoto; il PNG ritagliato attorno alla firma con il lato lungo di 1.000 pixel, in blu scuro, consegnato come
 * file; «Annulla» che chiude senza consegnare niente; il riquadro di nuovo vuoto a ogni apertura.
 *
 * jsdom non disegna: la tela ha un contesto finto che tiene il colore e conta gli archi, e `toBlob` restituisce un PNG finto con la misura della
 * tela. Le finestre si sostituiscono con finestre finte che mostrano il contenuto quando sono aperte.
 */
import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { nextTick } from 'vue';

vi.mock('@/components/ui/dialog', () => {
    const passa = (nome: string) => ({ name: nome, template: '<div><slot /></div>' });

    return {
        Dialog: { name: 'Dialog', props: ['open'], emits: ['update:open'], template: '<div v-if="open" class="finestra-finta"><slot /></div>' },
        DialogContent: passa('DialogContent'),
        DialogDescription: passa('DialogDescription'),
        DialogFooter: passa('DialogFooter'),
        DialogHeader: passa('DialogHeader'),
        DialogTitle: passa('DialogTitle'),
    };
});

import FirmaDaDisegnare from './FirmaDaDisegnare.vue';

type Contesto = { strokeStyle: string; fillStyle: string; archi: number; tratti: number };
let contesti: Contesto[] = [];
let misure: { larghezza: number; altezza: number }[] = [];

beforeEach(() => {
    contesti = [];
    misure = [];
    vi.stubGlobal('requestAnimationFrame', (fai: FrameRequestCallback) => { fai(0); return 1; });
    vi.stubGlobal('cancelAnimationFrame', () => undefined);
    vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockImplementation(function () {
        const c: Contesto & Record<string, unknown> = {
            strokeStyle: '', fillStyle: '', archi: 0, tratti: 0, lineWidth: 1, lineCap: 'butt', lineJoin: 'miter',
            setTransform: () => undefined, clearRect: () => undefined, beginPath: () => undefined, moveTo: () => undefined,
            quadraticCurveTo: () => undefined, fill: () => undefined,
            arc: () => { c.archi++; }, stroke: () => { c.tratti++; },
        };
        contesti.push(c);

        return c as unknown as CanvasRenderingContext2D;
    } as never);
    vi.spyOn(HTMLCanvasElement.prototype, 'toBlob').mockImplementation(function (this: HTMLCanvasElement, fatto: BlobCallback) {
        misure.push({ larghezza: this.width, altezza: this.height });
        fatto(new Blob(['png'], { type: 'image/png' }));
    });
});

afterEach(() => {
    vi.restoreAllMocks();
    vi.unstubAllGlobals();
});

function apri(open = true) {
    return mount(FirmaDaDisegnare, { props: { open }, attachTo: document.body });
}

/** Un tratto con il dito: giù, i punti, su. */
async function firma(w: ReturnType<typeof apri>, punti: [number, number][]) {
    const tela = w.get('[data-testid="tela-firma"]').element;
    const evento = (tipo: string, [x, y]: [number, number]) => tela.dispatchEvent(new MouseEvent(tipo, { clientX: x, clientY: y, button: 0, bubbles: true, cancelable: true }));
    evento('pointerdown', punti[0]);
    for (const p of punti.slice(1)) evento('pointermove', p);
    evento('pointerup', punti.at(-1)!);
    await nextTick();
}

const spento = (w: ReturnType<typeof apri>, id: string) => (w.get(`[data-testid="${id}"]`).element as HTMLButtonElement).disabled;

describe('FirmaDaDisegnare', () => {
    test('chiusa non c\'è; aperta, il riquadro bianco con la riga, la «×» e «Firma qui», e i pulsanti spenti finché non si firma', () => {
        expect(apri(false).find('[data-testid="finestra-firma"]').exists()).toBe(false);

        const w = apri();
        expect(w.text()).toContain('Disegna la firma');
        expect(w.text()).toContain('Firma nel riquadro con il dito; al computer, con il mouse o il trackpad.');
        const riquadro = w.get('[data-testid="riquadro-firma"]');
        expect(riquadro.classes()).toContain('bg-white');
        expect(riquadro.text()).toContain('×');
        expect(riquadro.find('.border-dashed').exists()).toBe(true);
        expect(w.get('[data-testid="firma-qui"]').text()).toBe('Firma qui');
        // Il dito sul riquadro firma, non fa scorrere la pagina.
        expect(w.get('[data-testid="tela-firma"]').classes()).toContain('touch-none');
        expect(spento(w, 'ricomincia-firma')).toBe(true);
        expect(spento(w, 'usa-firma')).toBe(true);
        expect(spento(w, 'annulla-firma')).toBe(false);
        w.unmount();
    });

    test('un tratto toglie «Firma qui» e accende i pulsanti; «Ricomincia» torna al riquadro vuoto', async () => {
        const w = apri();
        await firma(w, [[10, 20], [40, 30], [80, 25]]);

        expect(w.find('[data-testid="firma-qui"]').exists()).toBe(false);
        expect(spento(w, 'ricomincia-firma')).toBe(false);
        expect(spento(w, 'usa-firma')).toBe(false);

        await w.get('[data-testid="ricomincia-firma"]').trigger('click');
        expect(w.find('[data-testid="firma-qui"]').exists()).toBe(true);
        expect(spento(w, 'usa-firma')).toBe(true);
        w.unmount();
    });

    test('«Usa questa firma» consegna un PNG «firma-disegnata.png» in blu scuro, con il lato lungo di 1.000 pixel, e chiude', async () => {
        const w = apri();
        await firma(w, [[10, 20], [60, 40], [110, 30], [160, 60], [210, 70]]);
        await w.get('[data-testid="usa-firma"]').trigger('click');
        await new Promise((fatto) => setTimeout(fatto, 0));

        const [[file]] = w.emitted('firma') as [[File]];
        expect(file).toBeInstanceOf(File);
        expect(file.name).toBe('firma-disegnata.png');
        expect(file.type).toBe('image/png');
        expect(w.emitted('update:open')).toEqual([[false]]);
        // Ritagliata attorno alla firma: larga più che alta, il lato lungo a 1.000 pixel, quanto il server lascia com'è.
        expect(misure).toHaveLength(1);
        expect(misure[0].larghezza).toBe(1000);
        expect(misure[0].altezza).toBeGreaterThan(0);
        expect(misure[0].altezza).toBeLessThan(1000);
        expect(contesti.at(-1)!.strokeStyle).toBe('#1e2a5e');
        w.unmount();
    });

    test('una firma più alta che larga ha l\'altezza di 1.000 pixel', async () => {
        const w = apri();
        await firma(w, [[50, 10], [55, 60], [52, 110], [58, 160]]);
        await w.get('[data-testid="usa-firma"]').trigger('click');
        await new Promise((fatto) => setTimeout(fatto, 0));

        expect(misure[0].altezza).toBe(1000);
        expect(misure[0].larghezza).toBeLessThan(1000);
        w.unmount();
    });

    test('un tocco solo è un puntino: si vede, e si può usare', async () => {
        const w = apri();
        await firma(w, [[30, 30]]);

        expect(contesti.some((c) => c.archi > 0)).toBe(true);
        expect(spento(w, 'usa-firma')).toBe(false);
        w.unmount();
    });

    test('«Annulla» chiude senza consegnare niente; riaperta, il riquadro è di nuovo vuoto', async () => {
        const w = apri();
        await firma(w, [[10, 20], [60, 40]]);
        await w.get('[data-testid="annulla-firma"]').trigger('click');

        expect(w.emitted('firma')).toBeUndefined();
        expect(w.emitted('update:open')).toEqual([[false]]);

        await w.setProps({ open: false });
        await w.setProps({ open: true });
        await nextTick();
        expect(w.find('[data-testid="firma-qui"]').exists()).toBe(true);
        expect(spento(w, 'usa-firma')).toBe(true);
        w.unmount();
    });
});

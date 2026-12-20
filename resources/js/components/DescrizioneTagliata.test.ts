// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La descrizione tagliata con «…» e il suo cassetto (decisione 1449).
 *
 * - Una descrizione corta resta un paragrafo: niente pulsante, niente sottolineatura, niente cassetto.
 * - Una descrizione tagliata (misurata, non indovinata: `scrollHeight > clientHeight`) è sottolineata a puntini ed è un pulsante; il clic apre il
 *   cassetto a destra con «Descrizione», il nome del documento e il testo intero, che tiene gli a capo.
 * - Le righe: una al computer, due al telefono; una card che serve ai due schermi ha due righe sotto `md` e una sopra.
 * - Si rimisura quando il testo cambia e quando la larghezza cambia (`ResizeObserver`), anche sul pulsante che prende il posto del paragrafo.
 *
 * jsdom non misura: le misure le simula `testoTagliatoDiProva.ts` (un testo più lungo di 60 caratteri è alto tre righe).
 */
import { afterEach, describe, expect, test } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import CassettoTestoIntero from '@/components/CassettoTestoIntero.vue';
import DescrizioneTagliata from '@/components/DescrizioneTagliata.vue';
import { simulaLeMisure } from '@/components/testoTagliatoDiProva';

const CORTA = 'Rendiconto approvato il 14/05/2026.';
const LUNGA =
    'Duis euismod, lorem in tristique pulvinar, ipsum nibh feugiat sem, a viverra lacus metus nec risus.\n' +
    'Seconda riga: il riparto delle spese per scala e per ascensore, con le quote di ciascun condòmino.';

let w: VueWrapper | null = null;
let rimetti: (() => void) | null = null;

afterEach(() => {
    w?.unmount();
    w = null;
    rimetti?.();
    rimetti = null;
    document.body.innerHTML = '';
    delete (globalThis as Record<string, unknown>).ResizeObserver;
});

const monta = (props: Record<string, unknown>, attrs: Record<string, unknown> = {}) =>
    mount(DescrizioneTagliata, { attachTo: document.body, props: props as never, attrs });

describe('la descrizione tagliata (decisione 1449)', () => {
    test('corta: un paragrafo, senza pulsante né cassetto; gli attributi da fuori vanno sulla riga', async () => {
        rimetti = simulaLeMisure();
        w = monta({ testo: CORTA, sottotitolo: 'Bilancio consuntivo 2025' }, { class: 'mt-1', 'data-descrizione-documento': '' });
        await flushPromises();

        expect(w.attributes('data-descrizione-tagliata')).toBe('no');
        expect(w.classes()).toContain('mt-1');
        expect(w.attributes()).toHaveProperty('data-descrizione-documento');
        expect(w.text()).toBe(CORTA);
        expect(w.find('[data-apri-descrizione]').exists()).toBe(false);
        expect(w.find('.decoration-dotted').exists()).toBe(false);
        expect(w.findComponent(CassettoTestoIntero).exists()).toBe(false);
    });

    test('tagliata: sottolineata a puntini, un pulsante che apre il cassetto con «Descrizione», il nome e il testo intero con gli a capo', async () => {
        rimetti = simulaLeMisure();
        w = monta({ testo: LUNGA, sottotitolo: 'Bilancio consuntivo 2025' });
        await flushPromises();

        expect(w.attributes('data-descrizione-tagliata')).toBe('si');
        const pulsante = w.get('[data-apri-descrizione]');
        expect(pulsante.element.tagName).toBe('BUTTON');
        expect(pulsante.attributes('type')).toBe('button');
        expect(pulsante.attributes('aria-label')).toBe('Descrizione: apri il testo intero');
        expect(pulsante.get('span').classes()).toEqual(expect.arrayContaining(['line-clamp-1', 'underline', 'decoration-dotted']));
        expect(document.body.querySelector('[data-cassetto-testo-intero]')).toBeNull();

        await pulsante.trigger('click');
        await flushPromises();
        const cassetto = document.body.querySelector('[data-cassetto-testo-intero]')!;
        expect(cassetto).not.toBeNull();
        expect(cassetto.querySelector('[data-slot="sheet-title"]')?.textContent?.trim()).toBe('Descrizione');
        expect(cassetto.querySelector('[data-slot="sheet-description"]')?.textContent?.trim()).toBe('Bilancio consuntivo 2025');
        const testo = cassetto.querySelector('[data-testo-intero="descrizione"] p')!;
        expect(testo.textContent).toBe(LUNGA);
        expect(testo.className).toContain('whitespace-pre-line');
        expect(testo.className).toContain('break-words');
    });

    test('le righe: una al computer, due al telefono, due sotto `md` e una sopra per la card dei due schermi', async () => {
        rimetti = simulaLeMisure();
        const classi = async (props: Record<string, unknown>) => {
            const m = monta({ testo: CORTA, ...props });
            await flushPromises();
            const span = m.get('p > span').classes();
            m.unmount();
            return span;
        };
        expect(await classi({})).toContain('line-clamp-1');
        expect(await classi({ righe: 2 })).toContain('line-clamp-2');
        const dueSchermi = await classi({ righe: 1, righeAlTelefono: 2 });
        expect(dueSchermi).toEqual(expect.arrayContaining(['line-clamp-2', 'md:line-clamp-1']));
        expect(dueSchermi).not.toContain('line-clamp-1');
    });

    test('si rimisura quando il testo cambia', async () => {
        rimetti = simulaLeMisure();
        w = monta({ testo: CORTA });
        await flushPromises();
        expect(w.find('[data-apri-descrizione]').exists()).toBe(false);

        await w.setProps({ testo: LUNGA });
        await flushPromises();
        expect(w.find('[data-apri-descrizione]').exists()).toBe(true);

        await w.setProps({ testo: CORTA });
        await flushPromises();
        expect(w.find('[data-apri-descrizione]').exists()).toBe(false);
    });

    test('si rimisura quando la larghezza cambia, e osserva il pulsante che prende il posto del paragrafo', async () => {
        // La larghezza la decide la prova: stretta, il testo non ci sta in una riga.
        let stretta = false;
        Object.defineProperty(HTMLElement.prototype, 'scrollHeight', { configurable: true, get: () => (stretta ? 54 : 18) });
        Object.defineProperty(HTMLElement.prototype, 'clientHeight', { configurable: true, get: () => 18 });
        rimetti = () => {
            delete (HTMLElement.prototype as unknown as Record<string, unknown>).scrollHeight;
            delete (HTMLElement.prototype as unknown as Record<string, unknown>).clientHeight;
        };
        const osservati = new Set<Element>();
        let avvisa: () => void = () => undefined;
        (globalThis as Record<string, unknown>).ResizeObserver = class {
            constructor(cb: () => void) {
                avvisa = cb;
            }
            observe(el: Element) {
                osservati.add(el);
            }
            unobserve(el: Element) {
                osservati.delete(el);
            }
            disconnect() {
                osservati.clear();
            }
        };

        w = monta({ testo: CORTA });
        await flushPromises();
        const paragrafo = w.get('p > span').element;
        expect([...osservati]).toEqual([paragrafo]);
        expect(w.find('[data-apri-descrizione]').exists()).toBe(false);

        stretta = true;
        avvisa();
        await flushPromises();
        const riga = w.get('[data-apri-descrizione] > span').element;
        expect([...osservati]).toEqual([riga]);

        stretta = false;
        avvisa();
        await flushPromises();
        expect(w.find('[data-apri-descrizione]').exists()).toBe(false);
        expect([...osservati]).toEqual([w.get('p > span').element]);

        w.unmount();
        w = null;
        expect(osservati.size).toBe(0);
    });
});

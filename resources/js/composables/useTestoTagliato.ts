// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Un testo tagliato con «…» (`line-clamp`) lo è davvero solo quando il testo intero è più alto delle righe che si vedono:
 * `scrollHeight > clientHeight` (decisioni 1449 e 1452). Non si indovina dal numero delle lettere, perché dipende dalla larghezza.
 *
 * - Si misura all'apertura, quando la larghezza cambia (`ResizeObserver`, anche al passaggio fra telefono e computer, dove il riquadro nascosto
 *   misura zero), quando il testo cambia e quando arriva il carattere del programma.
 * - Un elemento che cambia (il paragrafo che diventa pulsante quando è tagliato) si torna a osservare.
 * - Senza `ResizeObserver` (le prove in jsdom) si misura solo all'apertura e quando il testo cambia; in jsdom le misure sono zero, e il testo non
 *   risulta tagliato finché la prova non le simula.
 */
import { onBeforeUnmount, onMounted, ref, watch, type Ref, type WatchSource } from 'vue';

export function useTestoTagliato(elementi: Array<Ref<HTMLElement | null>>, testo: WatchSource<unknown>): Ref<boolean[]> {
    const tagliati = ref<boolean[]>(elementi.map(() => false));

    const misura = () => {
        tagliati.value = elementi.map(({ value: el }) => el !== null && el.scrollHeight > el.clientHeight);
    };

    let osservatore: ResizeObserver | null = null;
    const osservati = new Set<HTMLElement>();

    const osserva = () => {
        if (!osservatore) return;
        const adesso = new Set(elementi.map((e) => e.value).filter((el): el is HTMLElement => el !== null));
        for (const el of osservati) {
            if (!adesso.has(el)) {
                osservatore.unobserve(el);
                osservati.delete(el);
            }
        }
        for (const el of adesso) {
            if (!osservati.has(el)) {
                osservatore.observe(el);
                osservati.add(el);
            }
        }
    };

    onMounted(() => {
        if (typeof ResizeObserver !== 'undefined') osservatore = new ResizeObserver(misura);
        osserva();
        misura();
        document.fonts?.ready.then(misura).catch(() => undefined);
    });

    watch(elementi, () => {
        osserva();
        misura();
    }, { flush: 'post' });

    watch(testo, misura, { flush: 'post' });

    onBeforeUnmount(() => {
        osservatore?.disconnect();
        osservatore = null;
        osservati.clear();
    });

    return tagliati;
}

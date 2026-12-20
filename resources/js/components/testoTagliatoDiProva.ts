// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Per le prove: jsdom non misura niente (`scrollHeight` e `clientHeight` sono zero), e una riga tagliata con «…» non risulterebbe mai tagliata
 * (`useTestoTagliato`). Qui le misure si simulano: ogni elemento è alto una riga (18 pixel), e il suo testo intero è alto tre righe quando è più
 * lungo di `lettere` caratteri. Non è un test: lo importano i test delle righe tagliate.
 */

const RIGA = 18;

/** Simula le misure; restituisce la funzione che rimette quelle di jsdom. */
export function simulaLeMisure(lettere = 60): () => void {
    const prima = (['scrollHeight', 'clientHeight'] as const).map((nome) => [nome, Object.getOwnPropertyDescriptor(HTMLElement.prototype, nome)] as const);
    Object.defineProperty(HTMLElement.prototype, 'scrollHeight', {
        configurable: true,
        get(this: HTMLElement) {
            return (this.textContent ?? '').trim().length > lettere ? RIGA * 3 : RIGA;
        },
    });
    Object.defineProperty(HTMLElement.prototype, 'clientHeight', {
        configurable: true,
        get() {
            return RIGA;
        },
    });

    return () => {
        for (const [nome, descrittore] of prima) {
            if (descrittore) Object.defineProperty(HTMLElement.prototype, nome, descrittore);
            else delete (HTMLElement.prototype as unknown as Record<string, unknown>)[nome];
        }
    };
}

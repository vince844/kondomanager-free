// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il rifiuto «apri il 2027» negli errori di una pagina (decisioni 1095 e 1125): la frase sta sotto la sua chiave, `esercizio_da_aprire`, e la mostra il
 * riquadro comune `RifiutoEsercizioDaAprire` con il pulsante. Gli elenchi degli errori e i messaggi generici delle pagine non la ripetono.
 */

export const CHIAVE_ESERCIZIO_DA_APRIRE = 'esercizio_da_aprire';

/** La frase del rifiuto, se gli errori la hanno; altrimenti `null`. */
export function fraseDaAprire(errori: object | null | undefined): string | null {
    const frase = (errori as Record<string, unknown> | null | undefined)?.[CHIAVE_ESERCIZIO_DA_APRIRE];

    return typeof frase === 'string' && frase !== '' ? frase : null;
}

/** Gli errori senza il rifiuto, per un elenco che li mostra tutti. */
export function senzaDaAprire<T extends object>(errori: T): T {
    const resto = { ...errori } as Record<string, unknown>;
    delete resto[CHIAVE_ESERCIZIO_DA_APRIRE];

    return resto as T;
}

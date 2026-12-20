// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I mesi abbreviati, scritti in un modo solo: minuscoli, come si scrivono in italiano («28 nov»). Prima ogni elenco aveva i suoi, e la
 * stessa data si leggeva «Nov» nelle comunicazioni, «nov» nelle segnalazioni e «NOV» in dashboard.
 */
export const MESI_BREVI = ['gen', 'feb', 'mar', 'apr', 'mag', 'giu', 'lug', 'ago', 'set', 'ott', 'nov', 'dic'] as const;

/** Il mese abbreviato dal suo numero, da 1 a 12; vuoto se il numero non è un mese. */
export function meseBreve(numero: number): string {
    return MESI_BREVI[numero - 1] ?? '';
}

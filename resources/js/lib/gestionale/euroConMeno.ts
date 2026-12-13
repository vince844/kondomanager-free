// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Una cifra con il segno meno davanti all'euro, come si scrive nelle pagine di «Approva»: «− € 78,00», mai «€ -78,00». Il formato del numero è quello che si passa
 * (`euro` della pagina); qui si aggiunge solo il segno. Le cifre positive restano com'erano.
 */
export function euroConMeno(centesimi: number, euro: (centesimi: number) => string): string {
    return centesimi < 0 ? `− ${euro(-centesimi)}` : euro(centesimi);
}

/** Come {@see euroConMeno}, con il «+» davanti alle cifre positive: per i risultati e le differenze. */
export function euroConSegno(centesimi: number, euro: (centesimi: number) => string): string {
    return centesimi === 0 ? euro(0) : `${centesimi < 0 ? '−' : '+'} ${euro(Math.abs(centesimi))}`;
}

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'aliquota dell'IVA scritta a mano nelle caselle della fattura (Coda 1307): la virgola vale come il punto.
 *
 * Il caso: € 100,00 con «10,5» nella casella. La pagina mostrava IVA € 0,00 e la fattura si registrava al 22 %, € 122,00. Il calcolo a video, l'invio e
 * il confronto con i riepiloghi del file leggono la casella da qui, così dicono la stessa cifra: € 110,50.
 *
 * Vuota vale 0, com'è sempre stato per le righe. Ciò che non è un numero («dieci», «10,5,3») è `null`: nessuno sceglie un'aliquota al suo posto, parte
 * com'è scritto e il server lo rifiuta dicendo perché.
 */
export function aliquotaScritta(valore: unknown): number | null {
    const numero = Number(String(valore ?? '').trim().replace(',', '.'));

    return Number.isFinite(numero) ? numero : null;
}

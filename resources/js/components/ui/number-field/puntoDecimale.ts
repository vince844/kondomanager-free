// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il punto battuto o incollato nel campo numerico. Con i numeri all'italiana il punto non è il separatore dei decimali, e reka-ui lo rifiuta: «12.5»
 * battuto diventerebbe 125. Il punto si volta in virgola in ogni campo, anche in quelli interi, dove la virgola entra già: «30.5» nei giorni diventa
 * 30,5 e lo rifiuta il server, invece di diventare 305.
 */

/** Un numero come «1.250» o «12.500»: da una a tre cifre (non uno zero davanti), il punto, tre cifre. Può essere il punto delle migliaia. */
const COME_LE_MIGLIAIA = /^[-+]?[1-9]\d{0,2}\.\d{3}$/;

/**
 * Il testo del campo con il punto voltato in virgola, o `null` se il punto non si sa che cosa sia e il valore non deve cambiare.
 *
 * - **Un tasto solo** (`unTasto`): il punto è il separatore dei decimali. Chi batte «1.250» vede la virgola comparire al posto del punto.
 * - **Un testo intero** (incollato, o trascinato): il punto si volta solo se è uno e non ci sono virgole. Restano com'erano, cioè il campo non cambia:
 *   - «1.250» e «12.500»: il punto può essere quello delle migliaia (1250) o quello dei decimali (1,25);
 *   - «1.250,5», «1,250.5», «1.000.000»: hanno le migliaia, e il campo non le ha.
 *   «0.125», «12.50» e «1234.5» non possono avere il punto delle migliaia: diventano 0,125, 12,5 e 1234,5.
 */
export function conLaVirgola(testo: string, unTasto: boolean): string | null {
    if (!testo.includes('.')) return testo;
    if (unTasto) return testo.replace('.', ',');

    const pulito = testo.trim();
    if (pulito.includes(',') || pulito.indexOf('.') !== pulito.lastIndexOf('.') || COME_LE_MIGLIAIA.test(pulito)) return null;

    return pulito.replace('.', ',');
}

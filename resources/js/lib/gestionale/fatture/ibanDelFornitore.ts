// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

const senzaSpazi = (iban: string | null | undefined): string => String(iban ?? '').replace(/\s+/g, '').toUpperCase();

/**
 * L'IBAN della fattura quando cambia il fornitore (Coda 1308): quello del fornitore nuovo; se non ne ha uno, il campo si svuota, ma solo quando contiene
 * l'IBAN che veniva dall'anagrafica del fornitore di prima.
 *
 * Il caso: «Pulizie Aurora» ha un IBAN in anagrafica, «Giardini Bianchi» no. Passando dalla prima al secondo la fattura di Giardini Bianchi si registrava
 * con l'IBAN di Pulizie Aurora. Un IBAN letto dal file XML o scritto a mano non viene dall'anagrafica di prima: resta com'è.
 */
export function ibanDopoIlCambio(attuale: string, delNuovo: string | null | undefined, daAnagraficaDiPrima: string | null | undefined): string {
    if (senzaSpazi(delNuovo) !== '') return delNuovo as string;

    return senzaSpazi(daAnagraficaDiPrima) !== '' && senzaSpazi(attuale) === senzaSpazi(daAnagraficaDiPrima) ? '' : attuale;
}

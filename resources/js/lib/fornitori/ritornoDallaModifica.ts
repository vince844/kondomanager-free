// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Dove porta il pulsante in alto a sinistra di «Modifica fornitore», e come si chiama.
 *
 * Al modulo si arriva dall'elenco, dalla scheda, da una fattura o dall'F24, e il pulsante riporta lì: porta il nome del posto, come in tutte
 * le altre pagine. Di un posto che non conosce dice «Indietro». Quando la pagina di prima è questa stessa (una pagina ricaricata), tornare
 * indietro non porterebbe da nessuna parte: si va all'elenco.
 */
export function ritornoDallaModifica(paginaDiPrima: string | null | undefined, elenco: string): { url: string; nome: string } {
    const percorso = (paginaDiPrima ?? '').split(/[?#]/)[0].replace(/\/+$/, '');

    if (percorso === '' || /\/fornitori\/\d+\/edit$/.test(percorso)) return { url: elenco, nome: 'Fornitori' };

    const url = paginaDiPrima as string;
    if (/\/gestionale\/.*\/f24(\/|$)/.test(percorso)) return { url, nome: 'F24' };
    if (/\/gestionale\/.*\/fatture$/.test(percorso)) return { url, nome: 'Fatture' };
    if (/\/gestionale\/.*\/fatture\//.test(percorso)) return { url, nome: 'Fattura' };
    if (/\/fornitori\/\d+(\/|$)/.test(percorso)) return { url, nome: 'Scheda del fornitore' };
    if (/\/fornitori$/.test(percorso)) return { url, nome: 'Fornitori' };

    return { url, nome: 'Indietro' };
}

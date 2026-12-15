// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Sposta l'acconto» (decisioni 1354 e 1358, Coda 1078): le cifre della finestra, in centesimi interi. Il server manda le rate emesse da pagare già
 * nell'ordine in cui l'acconto le paga: qui si riempiono una dopo l'altra in quell'ordine, senza riordinare niente, e si dice quanto resta. Il server
 * ricontrolla tutto (saldo, rate, esercizio): qui si decide solo che cosa mostrare.
 */

export interface RataDellaDestinazione {
    rata_id: number;
    rata_quote_id: number;
    numero: number;
    piano: string;
    /** `AAAA-MM-GG`. */
    scadenza: string;
    importo: number;
    /** Quanto resta da pagare di questa quota. */
    residuo: number;
    /** Coda 1092, con la data dello spostamento: la quota che a quel giorno era da pagare e oggi la paga un versamento con una data dopo. */
    pagata_dopo?: boolean;
}

export interface DestinazioneDellAcconto {
    gestione_id: number;
    nome: string;
    /** L'esercizio in corso della gestione; nullo per una straordinaria in corso legata solo a un esercizio che non lo è. */
    esercizio: string | null;
    rate_non_emesse: boolean;
    /** La frase del rifiuto (rate non ancora emesse), o nulla. */
    rifiuto: string | null;
    da_pagare: number;
    rate: RataDellaDestinazione[];
}

/** La cassa da cui esce un rimborso. */
export interface CassaDelRimborso {
    id: number;
    nome: string;
    /** «banca» o «contanti»: il piede della finestra dice «Dal conto corrente» o «Dalla cassa contanti». */
    tipo: string;
    /** In centesimi. */
    saldo: number;
}

/** La risposta del server per le due finestre (`gestionale.anagrafiche.acconti.finestra`): le cifre sono in centesimi. */
export interface DatiDellAcconto {
    persona: { id: number; nome: string };
    acconto: {
        gestione_id: number;
        gestione: string;
        saldo: number;
        anno_dopo: number;
        /** La parte che si può spostare: il saldo meno quella «per l'anno dopo», che si rimborsa soltanto. */
        utile: number;
        /** L'anno delle rate per cui è stata versata la parte «per l'anno dopo» («2027»), per le frasi di «Rimborsa»; nullo senza quella parte. */
        anno_seguente?: string | null;
        data: string | null;
        data_formattata: string | null;
        senza_quote: boolean;
    };
    destinazioni: DestinazioneDellAcconto[];
    casse: CassaDelRimborso[];
    /** Oggi, `AAAA-MM-GG`. */
    oggi: string;
    /** La frase di chi non può spostare niente, o nulla. */
    rifiuto_sposta: string | null;
    /** Coda 1092: il giorno delle rate, se la finestra è stata letta con una data prima di oggi; nullo per le rate di oggi. */
    alla?: string | null;
}

export interface RigaCheCosaPaga extends RataDellaDestinazione {
    /** Quanto l'acconto paga di questa quota. */
    paga: number;
    /** Quanto resta da pagare dopo lo spostamento. */
    resta: number;
    pagata: boolean;
}

/** Le rate si riempiono nell'ordine in cui arrivano: ognuna prende al più il suo residuo, finché c'è denaro. Le rate che restano a zero non compaiono. */
export function distribuisci(rate: RataDellaDestinazione[], importo: number): RigaCheCosaPaga[] {
    let rimasto = Math.max(0, Math.trunc(importo));
    const righe: RigaCheCosaPaga[] = [];
    for (const rata of rate) {
        if (rimasto <= 0) {
            break;
        }
        const paga = Math.min(rimasto, Math.max(0, rata.residuo));
        if (paga <= 0) {
            continue;
        }
        rimasto -= paga;
        righe.push({ ...rata, paga, resta: rata.residuo - paga, pagata: paga >= rata.residuo });
    }

    return righe;
}

/**
 * Il massimo che si sposta: la parte che si può spostare dell'acconto (`utile`) e, se nella destinazione ci sono rate emesse da pagare, non oltre quanto
 * resta da pagare. Una destinazione rifiutata (rate non emesse) non prende niente.
 */
export function massimoDelloSpostamento(utile: number, destinazione: DestinazioneDellAcconto | null): number {
    if (destinazione === null || destinazione.rifiuto) {
        return 0;
    }
    const tetto = destinazione.rate.length > 0 ? Math.min(utile, destinazione.da_pagare) : utile;

    return Math.max(0, tetto);
}

/** L'importo scritto sta fra un centesimo e il massimo. */
export function importoValido(importo: number, massimo: number): boolean {
    return Number.isInteger(importo) && importo > 0 && importo <= massimo;
}

/** Quanto resta nella gestione dell'acconto dopo lo spostamento (mai sotto zero). */
export function restaNellaGestione(saldo: number, importo: number): number {
    return Math.max(0, saldo - Math.max(0, importo));
}

/** «Qui {nome} ha 2 rate emesse da pagare, € 180,00.»: la frase sotto la scelta della gestione, vuota se la destinazione non ha rate emesse. */
export function fraseDelleRate(nome: string, destinazione: DestinazioneDellAcconto | null, euro: (centesimi: number) => string): string {
    if (destinazione === null || destinazione.rate.length === 0) {
        return '';
    }
    const quante = destinazione.rate.length;

    return `Qui ${nome} ha ${quante === 1 ? '1 rata emessa' : `${quante} rate emesse`} da pagare, ${euro(destinazione.da_pagare)}.`;
}

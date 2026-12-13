// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La frase dei «saldi fuori da un piano» (Coda 1045): i debiti e i crediti separati. Prima la pagina sommava i due e diceva «da incassare» il netto, con il meno
 * davanti a un credito; ora i debiti sono «da incassare», i crediti li scala la prima rata, e un credito non è mai scritto con il segno meno.
 *
 * «8 saldi non sono ancora in un piano rate: € 1.940,00 da incassare. Altri 2 sono a credito, € 310,00: li scala la prima rata.»
 * Con soli crediti: «2 saldi a credito non sono ancora in un piano rate: € 310,00. Li scala la prima rata.» e nessun «Rendi incassabili».
 */

export interface SaldiLiberiPerSegno {
    numero_debiti: number;
    totale_debiti: number;
    numero_crediti: number;
    totale_crediti: number;
}

export interface FraseDeiSaldiLiberi {
    /** La parte in grassetto: i debiti da incassare, o i soli crediti. */
    principale: string;
    /** I crediti accanto ai debiti, o null. */
    crediti: string | null;
    /** Il rimando alla rata («Un saldo si incassa solo dentro una rata.»): solo se c'è qualcosa da incassare. */
    rimando: string | null;
    /** «Rendi incassabili questi saldi» ha senso solo se c'è un debito da rendere incassabile. */
    conPulsante: boolean;
}

const saldi = (n: number) => (n === 1 ? '1 saldo' : `${n} saldi`);

export function fraseDeiSaldiLiberi(segno: SaldiLiberiPerSegno, euro: (centesimi: number) => string): FraseDeiSaldiLiberi {
    const { numero_debiti: nd, totale_debiti: td, numero_crediti: nc, totale_crediti: tc } = segno;
    if (nd > 0) {
        const principale = nd === 1
            ? `1 saldo non è ancora in un piano rate: ${euro(td)} da incassare.`
            : `${nd} saldi non sono ancora in un piano rate: ${euro(td)} da incassare.`;
        const crediti = nc > 0
            ? `${nc === 1 ? 'Un altro è a credito' : `Altri ${nc} sono a credito`}, ${euro(tc)}: ${nc === 1 ? 'lo scala' : 'li scala'} la prima rata.`
            : null;

        return { principale, crediti, rimando: 'Un saldo si incassa solo dentro una rata.', conPulsante: true };
    }

    return {
        principale: `${saldi(nc)} a credito ${nc === 1 ? 'non è ancora' : 'non sono ancora'} in un piano rate: ${euro(tc)}.`,
        crediti: `${nc === 1 ? 'Lo scala' : 'Li scala'} la prima rata.`,
        rimando: null,
        conPulsante: false,
    };
}

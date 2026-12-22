// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La frase dei «saldi fuori da un piano» (Coda 1045): i debiti e i crediti separati. Prima la pagina sommava i due e diceva «da incassare» il netto, con il meno
 * davanti a un credito; ora i debiti sono «da incassare», e un credito non è mai scritto con il segno meno.
 *
 * Dove va un credito lo dice il piano che lo prende (Coda 1177): non sempre la prima rata. Lo prende il piano della gestione che applica i saldi quando lo
 * crei, o uno già generato e senza rate emesse al prossimo «Ricalcola» (la generazione prende i saldi liberi del suo esercizio, `SaldiDelPiano::filtra`),
 * e lo mette nelle rate che sceglie per i crediti: i «Crediti pregressi» nel nuovo piano rate (la rata 0, la prima, una a scelta, tutte o «A esaurimento»,
 * PR 86), il «Metodo di distribuzione» nel piano di «Rendi incassabili questi saldi». Il caso: il «Preventivo 2027» senza rate emesse, un credito di
 * € 50,00 scritto dopo, al «Ricalcola» la rata 1 passa da € 900,00 a € 850,00.
 *
 * «8 saldi non sono ancora in un piano rate: € 1.940,00 da incassare. Altri 2 sono a credito, € 310,00: li scala il piano della gestione che applica i
 * saldi, quando lo crei o al prossimo «Ricalcola», nelle rate che sceglie per i crediti.»
 * Con soli crediti: «2 saldi a credito non sono ancora in un piano rate: € 310,00. Li scala il piano della gestione che applica i saldi, quando lo crei o
 * al prossimo «Ricalcola», nelle rate che sceglie per i crediti.» e nessun «Rendi incassabili».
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
/** Chi scala un credito libero, e dove: vero per il nuovo piano rate («Crediti pregressi») e per quello di «Rendi incassabili questi saldi» («Metodo di distribuzione»). */
const DOVE_VA_IL_CREDITO = 'il piano della gestione che applica i saldi, quando lo crei o al prossimo «Ricalcola», nelle rate che sceglie per i crediti.';

export function fraseDeiSaldiLiberi(segno: SaldiLiberiPerSegno, euro: (centesimi: number) => string): FraseDeiSaldiLiberi {
    const { numero_debiti: nd, totale_debiti: td, numero_crediti: nc, totale_crediti: tc } = segno;
    if (nd > 0) {
        const principale = nd === 1
            ? `1 saldo non è ancora in un piano rate: ${euro(td)} da incassare.`
            : `${nd} saldi non sono ancora in un piano rate: ${euro(td)} da incassare.`;
        const crediti = nc > 0
            ? `${nc === 1 ? 'Un altro è a credito' : `Altri ${nc} sono a credito`}, ${euro(tc)}: ${nc === 1 ? 'lo scala' : 'li scala'} ${DOVE_VA_IL_CREDITO}`
            : null;

        return { principale, crediti, rimando: 'Un saldo si incassa solo dentro una rata.', conPulsante: true };
    }

    return {
        principale: `${saldi(nc)} a credito ${nc === 1 ? 'non è ancora' : 'non sono ancora'} in un piano rate: ${euro(tc)}.`,
        crediti: `${nc === 1 ? 'Lo scala' : 'Li scala'} ${DOVE_VA_IL_CREDITO}`,
        rimando: null,
        conPulsante: false,
    };
}

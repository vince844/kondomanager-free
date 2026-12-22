// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 1104, decisione 1409: nella pagina dei saldi iniziali, da due gestioni in su, un riquadro solo che somma, con «Vedi le N gestioni» che apre il cassetto.
 * Con una gestione sola la pagina resta com'è: un riquadro, la sua frase, il suo pulsante. Le gestioni si contano una volta, anche quando una ha sia saldi da
 * rendere incassabili sia saldi col lucchetto.
 *
 * «In 2 gestioni ci sono 5 saldi non ancora in un piano rate: € 3.496,00 da incassare.» «Un altro è a credito, € 80,00.»
 * «In 1 gestione ci sono 2 saldi col lucchetto, € 310,00, che nessun piano rate tiene.»
 * Le frasi di ogni gestione, dentro il cassetto, sono quelle di oggi (`fraseDeiSaldiLiberi`).
 */

import type { SaldiLiberiPerSegno } from './saldiLiberi';

export interface LucchettoDellaGestione {
    gestione_id: number;
    numero: number;
    totale: number;
}

export interface RiquadroDelleGestioni {
    /** Quante gestioni hanno qualcosa da dire, contate una volta. */
    gestioni: number;
    /** Da due gestioni in su il riquadro è uno solo, e le gestioni stanno nel cassetto. */
    conCassetto: boolean;
    titolo: string;
    /** La parte in grassetto: i debiti da incassare, o i soli crediti. Null senza saldi fuori da un piano. */
    principale: string | null;
    /** I crediti accanto ai debiti, o, con i soli crediti, chi li scala: il piano di ogni gestione che applica i saldi, quando lo crei o al prossimo «Ricalcola» (Coda 1177). */
    crediti: string | null;
    /** La riga dei saldi col lucchetto. */
    lucchetto: string | null;
    pulsante: string;
    /** Il gruppo del cassetto con le gestioni da rendere incassabili: «Da rendere incassabili · € 3.496,00». */
    gruppoIncassabili: string;
}

const gestioniIn = (n: number) => `In ${n} ${n === 1 ? 'gestione' : 'gestioni'}`;
const ciSono = (n: number, cosa: string) => (n === 1 ? `c'è 1 saldo${cosa}` : `ci sono ${n} saldi${cosa}`);

export function riquadroDelleGestioni(
    liberi: Array<{ gestione_id: number } & SaldiLiberiPerSegno>,
    lucchetti: LucchettoDellaGestione[],
    euro: (centesimi: number) => string,
): RiquadroDelleGestioni {
    const gestioni = new Set([...liberi.map((l) => l.gestione_id), ...lucchetti.map((l) => l.gestione_id)]).size;

    const conDebiti = liberi.filter((l) => l.numero_debiti > 0);
    const conCrediti = liberi.filter((l) => l.numero_crediti > 0);
    const nd = conDebiti.reduce((s, l) => s + l.numero_debiti, 0);
    const td = conDebiti.reduce((s, l) => s + l.totale_debiti, 0);
    const nc = conCrediti.reduce((s, l) => s + l.numero_crediti, 0);
    const tc = conCrediti.reduce((s, l) => s + l.totale_crediti, 0);

    let principale: string | null = null;
    let crediti: string | null = null;
    if (nd > 0) {
        principale = `${gestioniIn(conDebiti.length)} ${ciSono(nd, '')} non ancora in un piano rate: ${euro(td)} da incassare.`;
        crediti = nc > 0 ? `${nc === 1 ? 'Un altro è a credito' : `Altri ${nc} sono a credito`}, ${euro(tc)}.` : null;
    } else if (nc > 0) {
        principale = `${gestioniIn(conCrediti.length)} ${ciSono(nc, ' a credito')} non ancora in un piano rate: ${euro(tc)}.`;
        // Coda 1177: non la prima rata, ma le rate che il piano che li prende sceglie per i crediti («Crediti pregressi» o «Metodo di distribuzione»), quando lo
        // crei o al prossimo «Ricalcola», come in `fraseDeiSaldiLiberi`. Con più gestioni ognuna ha il suo piano.
        crediti = conCrediti.length === 1
            ? `${nc === 1 ? 'Lo scala' : 'Li scala'} il piano della gestione che applica i saldi, quando lo crei o al prossimo «Ricalcola», nelle rate che sceglie per i crediti.`
            : 'In ogni gestione li scala il piano che applica i saldi, quando lo crei o al prossimo «Ricalcola», nelle rate che sceglie per i crediti.';
    }

    const nl = lucchetti.reduce((s, l) => s + l.numero, 0);
    // Il debito di una gestione non si scala dal credito di un'altra (come nella Coda 1045 per i saldi liberi): le due cifre si dicono a parte, e un
    // totale a credito si dice «a credito», senza il meno, come nel riquadro di oggi (scettico della Coda 1104).
    const aDebito = lucchetti.filter((l) => l.totale > 0).reduce((s, l) => s + l.totale, 0);
    const aCredito = lucchetti.filter((l) => l.totale < 0).reduce((s, l) => s - l.totale, 0);
    const cifraDelLucchetto = aDebito > 0 && aCredito > 0
        ? `${euro(aDebito)}, e ${euro(aCredito)} a credito`
        : (aCredito > 0 ? `${euro(aCredito)} a credito` : euro(aDebito));
    const lucchetto = nl > 0
        ? `${gestioniIn(lucchetti.length)} ${ciSono(nl, ' col lucchetto')}, ${cifraDelLucchetto}, che nessun piano rate tiene.`
        : null;

    return {
        gestioni,
        conCassetto: gestioni >= 2,
        titolo: `Saldi iniziali · ${gestioni} ${gestioni === 1 ? 'gestione' : 'gestioni'}`,
        principale,
        crediti,
        lucchetto,
        pulsante: `Vedi le ${gestioni} gestioni`,
        gruppoIncassabili: td > 0 ? `Da rendere incassabili · ${euro(td)}` : 'Da rendere incassabili',
    };
}

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'incasso su più gestioni: i conti che la pagina fa per dire dove vanno i soldi, tutti in centesimi interi.
 *
 * - `cifrePerGestione` e `gestioneDellIntestazione`: quanto riceve ogni gestione e quale intesta l'incasso. La regola è quella del server
 *   (`StoreIncassoRateAction::gestioneDellIntestazione`): la gestione che riceve di più; a parità l'ordinaria, poi l'id più basso.
 * - `gestioneDellaParteInPiu`: la gestione già proposta per la parte in più: l'ordinaria (fra più ordinarie l'ultima toccata), altrimenti l'ultima toccata.
 * - `dividiInProporzione`: «Dividi in proporzione». Prima si pagano per intero le scadenze precedenti e gli interessi e le spese già scaduti; solo ciò che
 *   resta si divide fra le rate che hanno la stessa scadenza, in proporzione al residuo, con i resti più grandi (art. 1193, secondo comma, c.c.).
 */

export interface VoceGestione {
    /** La gestione di una riga: null se la riga non ne ha. */
    gestione: number | null;
    nome: string;
    tipo: string | null;
    centesimi: number;
}

export interface CifraGestione {
    id: number;
    nome: string;
    tipo: string | null;
    centesimi: number;
}

/** Quanto riceve ogni gestione: le righe senza gestione e a zero non contano. Dalla più pagata, a parità l'ordinaria, poi l'id più basso. */
export function cifrePerGestione(voci: VoceGestione[]): CifraGestione[] {
    const mappa = new Map<number, CifraGestione>();
    for (const v of voci) {
        if (v.gestione === null || v.centesimi <= 0) continue;
        const attuale = mappa.get(v.gestione);
        if (attuale) attuale.centesimi += v.centesimi;
        else mappa.set(v.gestione, { id: v.gestione, nome: v.nome, tipo: v.tipo, centesimi: v.centesimi });
    }

    return [...mappa.values()].sort((a, b) =>
        (b.centesimi - a.centesimi) || (Number(b.tipo === 'ordinaria') - Number(a.tipo === 'ordinaria')) || (a.id - b.id));
}

/** La gestione che intesta l'incasso: la più pagata; a parità l'ordinaria, poi l'id più basso. Null senza cifre. */
export function gestioneDellIntestazione(cifre: CifraGestione[]): number | null {
    return cifrePerGestione(cifre.map(c => ({ gestione: c.id, nome: c.nome, tipo: c.tipo, centesimi: c.centesimi })))[0]?.id ?? null;
}

/**
 * La gestione proposta per la parte in più. Fra le gestioni delle rate pagate, l'ordinaria; se le ordinarie sono più d'una, quella toccata per ultima
 * dall'incasso (non la prima della fila: l'arretrato dell'anno prima è già saldato); senza ordinaria, l'ultima toccata. `toccate` sono le gestioni delle
 * righe che l'incasso paga, nell'ordine in cui le paga. Null senza gestioni.
 */
export function gestioneDellaParteInPiu(pagate: Array<{ id: number; tipo: string | null }>, toccate: number[]): number | null {
    if (pagate.length === 0) return null;

    const ultimaFra = (ids: number[]): number | undefined => [...toccate].reverse().find(t => ids.includes(t));
    const ordinarie = pagate.filter(g => g.tipo === 'ordinaria').map(g => g.id);
    if (ordinarie.length === 1) return ordinarie[0];
    if (ordinarie.length > 1) return ultimaFra(ordinarie) ?? ordinarie[ordinarie.length - 1];

    return ultimaFra(pagate.map(g => g.id)) ?? pagate[pagate.length - 1].id;
}

/**
 * Divide `totale` in parti intere proporzionali ai `pesi`, con i resti più grandi: a ogni parte la sua quota intera, e i centesimi che avanzano ai pesi
 * con il resto più grande; a parità, al primo della fila. La somma è sempre `totale`. Con pesi a zero, tutto a zero.
 */
export function ripartisciConResti(totale: number, pesi: number[]): number[] {
    const somma = pesi.reduce((a, b) => a + b, 0);
    if (totale <= 0 || somma <= 0) return pesi.map(() => 0);

    // I prodotti in BigInt: totale × peso in centesimi supera i 2^53 con importi grandi.
    const parti = pesi.map((p) => {
        const prodotto = BigInt(totale) * BigInt(p);
        const intera = Number(prodotto / BigInt(somma));
        return { intera, resto: Number(prodotto % BigInt(somma)) };
    });
    let avanzo = totale - parti.reduce((a, p) => a + p.intera, 0);
    const perResto = parti.map((p, i) => ({ i, resto: p.resto })).sort((a, b) => (b.resto - a.resto) || (a.i - b.i));
    const risultato = parti.map(p => p.intera);
    for (const { i } of perResto) {
        if (avanzo <= 0) break;
        risultato[i] += 1;
        avanzo -= 1;
    }

    return risultato;
}

export interface RigaDaDividere {
    chiave: number;
    /** Il residuo da pagare, in centesimi. */
    residuo: number;
    /** Il giorno della scadenza (aaaa-mm-gg); null se non c'è. */
    scadenza: string | null;
    /** Un interesse o una spesa già scaduti: l'ordine li paga prima di tutto, per intero. */
    inTesta: boolean;
    /** Il posto a pari scadenza: 0 la rata 0 (il pregresso), 1 le emesse, 2 le bozze. Sono alla pari solo le righe dello stesso posto. */
    posto: number;
}

export interface DivisioneInProporzione {
    /** Per chiave, i centesimi da pagare: le righe pagate per intero, quelle del gruppo in proporzione, le altre assenti. */
    quote: Record<number, number>;
    /** Le righe del gruppo diviso. */
    gruppo: number[];
}

/**
 * Dove finiscono i soldi, in un gruppo di due o più rate con la stessa scadenza e qualcosa da pagare, si possono dividere in proporzione. `righe` sono le
 * righe a debito nell'ordine che il programma propone (il server le manda così): gli interessi e le spese già scaduti, poi le rate per scadenza.
 *
 * Si scorre la fila pagando per intero ogni gruppo finché i soldi bastano; il primo che non basta è quello da dividere. Restituisce null quando non c'è
 * niente da dividere: i soldi finiscono su una riga sola, o su un interesse (si pagano nell'ordine), o coprono tutto; e quando la divisione dà gli stessi
 * numeri della proposta di serie, perché il pulsante non avrebbe niente da cambiare.
 */
export function dividiInProporzione(righe: RigaDaDividere[], versato: number): DivisioneInProporzione | null {
    const conDebito = righe.filter(r => r.residuo > 0);
    const quote: Record<number, number> = {};
    let resta = versato;
    let i = 0;

    while (i < conDebito.length && resta > 0) {
        const prima = conDebito[i];
        // Le righe senza scadenza stanno da sole: non si sa se sono alla pari.
        const stessoGruppo = (r: RigaDaDividere) => prima.scadenza !== null && r.scadenza === prima.scadenza && r.inTesta === prima.inTesta && r.posto === prima.posto;
        let fine = i + 1;
        while (fine < conDebito.length && stessoGruppo(conDebito[fine])) fine++;
        const gruppo = conDebito.slice(i, fine);
        const totale = gruppo.reduce((a, r) => a + r.residuo, 0);

        if (resta >= totale) {
            gruppo.forEach((r) => { quote[r.chiave] = r.residuo; });
            resta -= totale;
            i = fine;
            continue;
        }

        // I soldi finiscono qui: un interesse o una riga sola non si divide.
        if (prima.inTesta || gruppo.length < 2) return null;

        const parti = ripartisciConResti(resta, gruppo.map(r => r.residuo));
        // La proposta di serie per lo stesso gruppo: la rata dopo la rata.
        let daAssegnare = resta;
        const diSerie = gruppo.map((r) => { const q = Math.min(r.residuo, daAssegnare); daAssegnare -= q; return q; });
        if (parti.every((q, k) => q === diSerie[k])) return null;

        gruppo.forEach((r, k) => { quote[r.chiave] = parti[k]; });

        return { quote, gruppo: gruppo.map(r => r.chiave) };
    }

    return null;
}

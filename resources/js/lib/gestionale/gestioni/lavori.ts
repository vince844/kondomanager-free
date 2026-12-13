// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Chiudi i lavori» e «Riapri i lavori» di una straordinaria (Coda 1037, decisione 1348): le frasi delle due finestre, dalle cifre che il server manda
 * con l'anteprima (`LavoriDellOpera`). Le cifre sono in centesimi; il conguaglio positivo si versa, negativo è un credito.
 */

/** Lo stato dei lavori nelle pagine: in corso, o finiti in un giorno, e se si possono riaprire. */
export interface StatoDeiLavori {
    in_corso: boolean;
    fine: string | null;
    si_riapre: boolean;
}

export interface CifreDeiLavori {
    spesi: number;
    chiesti: number;
    conguaglio: number;
    versano: number;
    a_credito: number;
    non_disponibili: number;
    non_calcolabile: string | null;
}

export interface AnteprimaDeiLavori {
    nome: string;
    dal?: string | null;
    fine?: string | null;
    rifiuto: string | null;
    rendiconto?: string | null;
    cifre?: CifreDeiLavori | null;
    avvisi?: string[];
    /** Un riquadro per ogni acconto rimasto nella gestione (Coda 1078): il titolo e la frase; chiudere i lavori non lo tocca. */
    acconti?: Array<{ titolo: string; frase: string }>;
}

/** La terza cifra della finestra: «Da versare», «A credito», o «Conguaglio» quando è zero. */
export function nomeDelConguaglio(conguaglio: number): string {
    if (conguaglio > 0) return 'Da versare';
    if (conguaglio < 0) return 'A credito';

    return 'Conguaglio';
}

/** «2 condòmini versano, nessuno ha un credito. Le cifre per persona sono nella scheda del rendiconto 2027.» */
export function frasePerPersona(c: CifreDeiLavori, rendiconto: string | null | undefined): string {
    const versano = c.versano === 0 ? 'nessuno versa' : c.versano === 1 ? '1 condòmino versa' : `${c.versano} condòmini versano`;
    const credito = c.a_credito === 0 ? 'nessuno ha un credito' : c.a_credito === 1 ? '1 ha un credito' : `${c.a_credito} hanno un credito`;
    const prima = `${versano}, ${credito}.`;
    const mancano = c.non_disponibili === 0 ? ''
        : ` Per ${c.non_disponibili === 1 ? '1 riga' : `${c.non_disponibili} righe`} il conguaglio non è disponibile: la scheda dice perché.`;

    return `${prima.charAt(0).toUpperCase()}${prima.slice(1)}${mancano}${rendiconto ? ` Le cifre per persona sono nella scheda del rendiconto ${rendiconto}.` : ''}`;
}

/**
 * «I lavori tornano in corso e la fine si toglie. Il conguaglio di € 5.000,00 nel rendiconto 2027 non si propone più, finché non li chiudi di nuovo.»
 * Senza le cifre (la gestione non è nell'anno della fine, o il conguaglio non si calcola) la seconda frase non dice la cifra.
 */
export function fraseDellaRiapertura(a: AnteprimaDeiLavori, euro: (centesimi: number) => string): string {
    const c = a.cifre;
    const dove = a.rendiconto ? ` nel rendiconto ${a.rendiconto}` : '';
    const cifra = c && !c.non_calcolabile && c.conguaglio !== 0
        ? ` di ${euro(Math.abs(c.conguaglio))}${c.conguaglio < 0 ? ' a credito' : ''}` : '';

    return `I lavori tornano in corso e la fine si toglie. Il conguaglio${cifra}${dove} non si propone più, finché non li chiudi di nuovo.`;
}

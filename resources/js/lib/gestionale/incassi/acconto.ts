// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'acconto nel modulo «Nuovo incasso» (decisione 1311, Coda 1042): chi versa e non ha nessuna rata, emessa o no, nella gestione, non ha niente su cui
 * distribuire il denaro, e il versamento si registra come acconto della persona. Il server ricontrolla (`RegistraAccontoAction`): qui si decide solo che
 * cosa mostrare.
 */

export interface GestioneDellAcconto {
    id: number;
    nome: string;
    tipo?: string | null;
}

export interface SceltaDellAcconto {
    /** La gestione in cui nasce l'acconto. */
    gestione: GestioneDellAcconto;
    /** Tutte le gestioni in cui la persona non ha rate: se sono più d'una la gestione si sceglie. */
    scelte: GestioneDellAcconto[];
}

/** Le gestioni dell'esercizio in cui la persona non ha nessuna rata. */
export function gestioniSenzaRate(gestioni: GestioneDellAcconto[], conRate: number[]): GestioneDellAcconto[] {
    return gestioni.filter((g) => !conRate.includes(g.id));
}

/**
 * La gestione dell'acconto. Con il filtro «Gestione» dell'incasso vale quella, se la persona non ci ha rate (altrimenti il versamento va sulle rate e
 * l'acconto non c'è). Senza filtro, l'ordinaria se è fra le possibili, poi la prima. Senza nessuna gestione libera, nessun acconto.
 */
export function gestioneDellAcconto(gestioni: GestioneDellAcconto[], conRate: number[], filtro: number | null): SceltaDellAcconto | null {
    const scelte = gestioniSenzaRate(gestioni, conRate);
    if (scelte.length === 0) {
        return null;
    }
    if (filtro !== null) {
        const scelta = scelte.find((g) => g.id === filtro);

        return scelta ? { gestione: scelta, scelte } : null;
    }

    return { gestione: scelte.find((g) => g.tipo === 'ordinaria') ?? scelte[0], scelte };
}

/** «Esercizio 2027» si dice «2027» nelle frasi del riquadro: il nome come lo ha scritto chi ha aperto l'esercizio, senza la parola in più. */
export function nomeBreveDellEsercizio(nome: string | null | undefined): string {
    return (nome ?? '').replace(/^esercizio\s+/i, '').trim();
}

/** Il debito dei saldi che nessun piano chiede ancora, per la frase del riquadro. */
export interface DebitoNeiSaldi {
    /** In centesimi. */
    importo: number;
    /** L'esercizio dei saldi (quello che ha ricevuto il riporto). */
    esercizio: string | null;
    /** L'esercizio da cui vengono, se la riga è un riporto. */
    da: string | null;
}

/** La prima frase del riquadro: il debito dei saldi, se c'è, e che cosa ne segue. */
export function fraseDelRiquadro(gestione: string, debito: DebitoNeiSaldi | null, euro: (centesimi: number) => string): string {
    const seguito = `Il versamento si registra come acconto della gestione «${gestione}»: quando emetti la prima rata, ti propongo di scalarlo.`;
    if (debito === null || debito.importo <= 0) {
        return seguito;
    }
    const dove = debito.esercizio ? `Nei saldi del ${nomeBreveDellEsercizio(debito.esercizio)}` : 'Nei saldi iniziali';
    const origine = debito.da ? `, portati dal ${nomeBreveDellEsercizio(debito.da)}` : '';

    return `${dove} deve ${euro(debito.importo)}${origine}, che nessun piano chiede ancora. ${seguito}`;
}

/**
 * «gestione Facciata 2025», «Gestione ordinaria»: il nome di una gestione come lo scrive una frase, la stessa regola del server (`FrasiObbligati::gestione`):
 * il nome che comincia già per «gestione» resta com'è, ogni altro riceve la parola davanti. Un nome non ha un genere che il programma conosca: con la parola
 * davanti l'articolo è sempre giusto («nella gestione Cortile»).
 */
export function gestioneInFrase(nome: string | null | undefined): string {
    const pulito = (nome ?? '').trim();
    if (pulito === '') {
        return 'gestione';
    }

    return /^gestione\b/iu.test(pulito) ? pulito : `gestione ${pulito}`;
}

/** «nella gestione Cortile». */
export function nellaGestione(nome: string | null | undefined): string {
    return `nella ${gestioneInFrase(nome)}`;
}

/**
 * Senza quote (decisioni 1354 e 1358): la persona non ha quote nella gestione se questa non è fra quelle in cui le ha, secondo il server
 * (`per_acconto.gestioni_con_quote`: persona → gestioni). Una persona che nella mappa non c'è non ha quote da nessuna parte.
 */
export function senzaQuote(gestioneId: number, personaId: number, gestioniConQuote: Record<string, number[]> | null | undefined): boolean {
    const sue = gestioniConQuote?.[String(personaId)] ?? [];

    return !sue.includes(gestioneId);
}

/** La frase arancio sotto la scelta della gestione di «Nuovo incasso»: «Paola Galli non ha quote nella gestione Cortile.». */
export function fraseSenzaQuote(nomePersona: string, nomeGestione: string): string {
    return `${nomePersona} non ha quote ${nellaGestione(nomeGestione)}.`;
}

/** Il titolo del riquadro dell'acconto quando la persona non ha quote nella gestione: la frase di sopra, senza il punto. */
export function titoloSenzaQuote(nomePersona: string, nomeGestione: string): string {
    return `${nomePersona} non ha quote ${nellaGestione(nomeGestione)}`;
}

/** La frase del riquadro dell'acconto senza quote: il versamento resta lì, e dopo si sposta o si rimborsa. */
export function fraseDelRiquadroSenzaQuote(nomeGestione: string): string {
    return `Il versamento resta un acconto ${nellaGestione(nomeGestione)}, e nessuna rata lo scalerà. Se era per un'altra gestione, sceglila qui sopra; se no, dopo potrai spostarlo o rimborsarlo.`;
}

/** La frase sotto il nome, nella dashboard e nell'estratto conto: «Senza quote nella gestione Facciata 2025: spostalo o rimborsalo». */
export function fraseDelloSposta(nomeGestione: string): string {
    return `Senza quote ${nellaGestione(nomeGestione)}: spostalo o rimborsalo`;
}

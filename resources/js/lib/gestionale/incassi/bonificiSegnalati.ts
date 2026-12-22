// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «È questo?» in «Registra incasso» (1.13.0-beta.6, Coda 1244, decisione 1719): la persona scelta ha segnalato un bonifico dal portale, e lo studio sta
 * registrando un versamento senza passare dal compito. Le cifre sono in centesimi interi, i giorni sono `AAAA-MM-GG`. I dati li prepara
 * `BonificiSegnalati::perLaPagina` del server.
 */

export interface BonificoSegnalato {
    /** L'id del compito dello studio. */
    compito: number;
    importo: number;
    /** Il giorno della segnalazione. */
    giorno: string;
    /** Un versamento con una data prima di questa non può essere quel bonifico. */
    non_prima_del: string;
    /** «la rata 2 di «Preventivo 2026»», «le rate 1 e 2 di …»; vuoto se le rate non ci sono più. */
    rate: string;
    /** La gestione che si paga a parte, se il bonifico era suo; 0 per il palazzo. */
    gestione: number;
    /** Il giorno di un incasso con la stessa cifra già nei conti: il compito è ancora aperto, ma il bonifico è probabilmente già arrivato. */
    gia_arrivato: string | null;
}

/** Il versamento che si sta registrando, per la risposta già scelta. */
export interface VersamentoDaRegistrare {
    centesimi: number;
    /** Il tipo della risorsa scelta (`banca`, `contanti`). */
    risorsa: string | null;
    giorno: string;
    /** Le gestioni che paga; vuoto finché la distribuzione non c'è. */
    gestioni: number[];
    /** «Versato da» un'altra persona. */
    versatoDaAltri: boolean;
}

/** Il compito del bonifico, «altro» per un altro versamento, `null` se non c'è risposta. */
export type RispostaBonifico = number | 'altro' | null;

/**
 * La risposta già scelta: l'unico bonifico che può essere questo versamento. La stessa cifra, una data che può essere la sua, non ancora arrivato, e del
 * palazzo o della gestione a parte che si sta pagando. In contanti, «Versato da» un'altra persona, con un'altra cifra o con due bonifici uguali niente è già
 * scelto: lo dice chi registra. Il caso: Sala segnala € 427,25 per la rata 2 e € 427,25 per i lavori, che si pagano a parte; sulla rata dei lavori «Sì» è
 * il secondo.
 */
export function bonificoProposto(bonifici: BonificoSegnalato[], versamento: VersamentoDaRegistrare, gestioniAParte: number[]): number | null {
    if (versamento.risorsa === 'contanti' || versamento.versatoDaAltri) return null;
    const gruppi = versamento.gestioni.map(g => gestioniAParte.includes(g) ? g : 0);
    const possibili = bonifici.filter(b => b.importo === versamento.centesimi && versamento.giorno >= b.non_prima_del && b.gia_arrivato === null
        && (gruppi.length === 0 || gruppi.includes(b.gestione)));

    return possibili.length === 1 ? possibili[0].compito : null;
}

/** Ciò che parte con l'incasso: il compito da chiudere, o i bonifici che non sono questo versamento. */
export function rispostaDaMandare(bonifici: BonificoSegnalato[], risposta: RispostaBonifico): { related_task_id: number | null; altro_versamento_di: number[] } {
    return {
        related_task_id: typeof risposta === 'number' ? risposta : null,
        altro_versamento_di: risposta === 'altro' ? bonifici.map(b => b.compito) : [],
    };
}

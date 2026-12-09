// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La riga «includili» della creazione del piano (decisione 1106): i saldi liberi di esercizi diversi da quello del piano, a parte, già spuntati. Spuntati
 * entrano con l'esercizio d'origine, senza spunta restano liberi. Il server dà le righe (`SaldiDelPiano::liberiDiAltriEsercizi`) con la frase.
 */

/** Una riga del server: un esercizio, con le cifre in centesimi e la frase. */
export interface AltroEsercizioDeiSaldi {
    esercizio_id: number;
    nome: string;
    stato: string;
    debito: number;
    credito: number;
    righe: number;
    frase: string;
}

/**
 * Che cosa si manda al server in `esercizi_dei_saldi`: gli esercizi delle righe ancora spuntate. Senza righe non si manda niente (null): il piano tiene
 * il comportamento di prima, e non si chiude ai saldi di un esercizio che la pagina non ha mostrato.
 */
export function eserciziDeiSaldi(altri: AltroEsercizioDeiSaldi[] | null | undefined, tolti: number[]): number[] | null {
    if (!altri || altri.length === 0) {
        return null;
    }

    return altri.map((a) => a.esercizio_id).filter((id) => !tolti.includes(id));
}

/** I saldi della card: senza quelli degli esercizi tolti. Un saldo senza esercizio resta, come prima. */
export function saldiCheEntrano<T extends { esercizio_id?: number | null }>(saldi: T[], tolti: number[]): T[] {
    return saldi.filter((s) => s.esercizio_id == null || !tolti.includes(s.esercizio_id));
}

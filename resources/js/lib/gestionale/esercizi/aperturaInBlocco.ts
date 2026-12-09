// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
/**
 * «Apri gli esercizi» (1.13.0-beta.2; tappa 4b, Coda 990, decisione 1195): i tipi della fila e le sue frasi, come la bozza approvata
 * (`docs/design/apri_gli_esercizi_fila_dei_wizard_bozza.html`).
 *
 * La pagina non apre niente: ogni condominio si apre con il suo wizard. Il server dice chi è da aprire e chi è aperto oggi (`AperturaInBlocco::fila`);
 * qui le frasi e il prossimo, il primo da aprire nell'ordine della pagina.
 */

export type StatoDellaRiga = 'da_aprire' | 'aperto_oggi';

export interface Riga {
    condominio_id: number;
    nome: string;
    stato: StatoDellaRiga;
    /** L'esercizio da chiudere (da aprire) o terminato oggi (aperto oggi): date aaaa-mm-gg. */
    uscente: { id: number; nome: string; data_inizio: string; data_fine: string };
    /** Da aprire: quanti controlli del passo 1 del wizard sono da guardare; null se oggi i controlli non si leggono (allora c'è `avviso`). */
    da_guardare: number | null;
    /** Da aprire: la frase del wizard quando oggi non si apre, o i controlli non si leggono. */
    avviso: string | null;
    /** Da aprire: il wizard si apre (niente avviso). Una riga con l'avviso non è mai il prossimo. */
    apribile: boolean;
    /** Da aprire: il wizard del condominio, con il ritorno a questa pagina; null se i controlli non si leggono (il wizard li legge uguali). */
    wizard: string | null;
    /** Aperto oggi: il nuovo esercizio in corso, il riepilogo dell'apertura e «Crea il piano rate». */
    nuovo: { nome: string; anni: string } | null;
    riepilogo: string | null;
    piano_rate: string | null;
}

/** «1 condominio ha …», «6 condomini hanno …»; tutti aperti: che le righe «Aperto oggi» valgono per oggi. */
export function fraseDellaTesta(daAprire: number, totale: number): string {
    if (totale === 0) return 'Nessun condominio ha l\'esercizio in corso già finito: non c\'è niente da aprire.';
    if (daAprire === 0) {
        return `${totale === 1 ? 'Il condominio con l\'esercizio finito è aperto' : `Tutti i ${totale} condomini con l'esercizio finito sono aperti`}. `
            + 'Domani le righe «Aperto oggi» non ci sono più.';
    }

    return `${daAprire === 1 ? '1 condominio ha' : `${daAprire} condomini hanno`} l'esercizio in corso già finito. Si aprono uno alla volta, ognuno con il suo `
        + 'wizard: i controlli, le date, le gestioni, il preventivo e la conferma. Nessun clic li apre tutti insieme.';
}

/** Il prossimo della fila: il primo da aprire nell'ordine della pagina, saltate le righe con l'avviso. */
export const prossimo = (righe: Riga[]): Riga | null => righe.find((r) => r.stato === 'da_aprire' && r.apribile) ?? null;

/** La barra senza un prossimo: «Nessun condominio da aprire.», o quanti restano con l'avviso nella riga. */
export function fraseSenzaProssimo(righe: Riga[]): string {
    const n = righe.filter((r) => r.stato === 'da_aprire').length;
    if (n === 0) return 'Nessun condominio da aprire.';

    return `Nessun condominio da aprire col wizard: ${n === 1 ? '1 condominio ha' : `${n} condomini hanno`} un avviso nella riga.`;
}

/** «2 di 6»: gli aperti oggi più uno, su tutta la fila. */
export const posto = (righe: Riga[]): string => `${righe.filter((r) => r.stato === 'aperto_oggi').length + 1} di ${righe.length}`;

/** «L'«Esercizio 2026» · finito il 31/12/2026», o, aperto oggi, «terminato oggi, il 2027 è in corso». */
export function fraseDellEsercizio(r: Riga): string {
    if (r.stato === 'aperto_oggi') return `terminato oggi${r.nuovo ? `, ${r.nuovo.anni.includes('/') ? `l'«${r.nuovo.nome}»` : `il ${r.nuovo.anni}`} è in corso` : ''}`;
    const [a, m, g] = r.uscente.data_fine.split('-');

    return `finito il ${g}/${m}/${a}`;
}

/** I controlli da guardare nella riga: «2 da guardare», o «Niente». */
export const fraseDeiControlli = (n: number | null): string | null => (n === null ? null : n === 0 ? 'Niente' : `${n} da guardare`);

/** «2 condomini hanno l'esercizio in corso non ancora finito: non sono in elenco.», per la nota in fondo. */
export function fraseDeiNonFiniti(n: number): string | null {
    if (n === 0) return null;

    return `${n === 1 ? '1 condominio ha' : `${n} condomini hanno`} l'esercizio in corso non ancora finito: non ${n === 1 ? 'è' : 'sono'} in elenco.`;
}

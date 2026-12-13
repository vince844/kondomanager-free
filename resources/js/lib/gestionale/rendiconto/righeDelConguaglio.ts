// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le righe della scheda «Conguaglio»: i tipi che arrivano dal server e le parole delle cifre. Nessuna somma: la pagina mostra ciò che il server le dà.
 */
import { etichettaRuolo } from '@/lib/gestionale/ruoli-immobile';
import type { SenzaRate } from '@/lib/gestionale/rendiconto/inquilinoSenzaRate';

export interface Riga {
    anagrafica_id: number; nome: string; immobile_id: number | null; unita: string | null; giorni: number | null;
    /** Chi ha avuto l'unità in più di un ruolo: i giorni di ogni ruolo che non ha avuto tutto l'anno (allora `giorni` è null). */
    giorni_per_ruolo?: { ruolo: string; giorni: number }[];
    a: number | null; personali: number | null; b: number | null; b_non_emesse: number | null; conguaglio: number | null; posizione: number | null; fuori: number | null; saldo: number | null;
    /** Le rate dei piani dell'esercizio non ancora emesse: il saldo non le comprende ancora. */
    non_emesse?: number | null;
    non_disponibile: string | null; note: string[]; subtotale: boolean; gestione_id: number;
    /** La riga di un'opera in corso: nessuna spesa dell'opera né quota, il conguaglio non si propone. */
    in_corso?: boolean;
    /** La parte dell'inquilino senza rate che questa riga ha, con la frase e la scelta. */
    senza_rate?: SenzaRate[];
    /** La stagione finita su più anni: quanto della cifra viene da ogni anno, «2026 € 900,00 · 2027 € 2.520,00». */
    anni?: { nome: string; importo: number }[];
    /** Una stagione in corso: quanto toccherebbe a oggi, contro le rate emesse. Solo per sapere; la differenza è null se l'unità ha cambiato titolare. */
    a_oggi?: { spese: number; emesse: number; differenza: number | null } | null;
}

/** La stagione di una gestione: il titolo, e per quella in corso la cifra «a oggi», solo per sapere (non si riporta, non si stampa, non si conserva). */
export interface Stagione {
    stato: 'in_corso' | 'finita' | 'finita_prima'; titolo: string; dal: string; al: string; esercizio_della_fine: string | null;
    a_oggi: { giorno: string; speso: number; emesse: number; nota: string; dove: string } | null;
}

export interface Totali { a: number; personali: number; b: number; conguaglio: number; posizione: number; fuori_dalle_rate: number; saldo: number; non_disponibili: number; a_non_disponibili?: number; non_emesse?: number }

export interface GestioneDelConguaglio {
    id: number; nome: string; tipo: string; totali: Totali;
    /**
     * L'opera o la stagione in corso. `senza_data_fine`: la scheda offre «Chiudi i lavori» (non da un anno fermo); `lavori_in_corso`: il titolo «Lavori in
     * corso» accanto al nome (Coda 1037).
     */
    in_corso?: { frase: string; gestione_id: number; senza_data_fine: boolean; lavori_in_corso?: boolean; sposta_data_fine?: boolean; spesi: number | null; chiesti: number | null } | null;
    opera_finita?: string | null;
    stagione?: Stagione | null;
    coperture?: string[];
    avvisi?: string[];
}

/** Una voce di «Persona o unità»: `p12` una persona con le sue unità accanto, `u34` un'unità con le sue persone. */
export interface VoceDelFiltro { id: string; nome: string; con: string }

/** I filtri della scheda, come li legge il server (`FiltriDelConguaglio`): le scelte, le voci dei menu e chi resta. */
export interface Filtri {
    attivi: boolean;
    /** Se le righe mostrate possono non essere tutte quelle di una gestione: allora i totali non stanno accanto. */
    per_righe: boolean;
    query: Record<string, string>; solo: string[]; gestione: number | null; verso: 'debito' | 'credito' | null;
    voci: VoceDelFiltro[]; gestioni: { id: number; nome: string }[];
    /** Le persone che si vedono, per nome. */
    nomi: string[];
    /** Con il verso: quante persone restano fuori perché il loro conguaglio non è disponibile. */
    non_disponibili?: number;
    per_gestione: Record<string, { mostrate: number; tutte: number }>;
}

const NOMI_MOSTRATI = 6;
/** «Anna Bianchi, Mario Rossi»; oltre sei, i primi sei «e altre 5». */
export const nomiInFila = (nomi: string[]): string => {
    const altre = nomi.length - NOMI_MOSTRATI;

    return altre <= 0 ? nomi.join(', ') : `${nomi.slice(0, NOMI_MOSTRATI).join(', ')} e ${altre === 1 ? 'un\'altra' : `altre ${altre}`}`;
};

/** «il foglio», «gli 11 fogli», «i 2 fogli»: l'articolo segue come si legge il numero. */
export const iFogli = (n: number): string => (n === 1 ? 'il foglio' : `${n === 11 || String(n).startsWith('8') ? 'gli' : 'i'} ${n} fogli`);

/** Le colonne con una cifra in almeno una riga: una colonna tutta vuota non si mostra. Il conguaglio e il saldo ci sono sempre. */
export type Colonna = 'a' | 'personali' | 'b' | 'conguaglio' | 'posizione' | 'fuori' | 'saldo';
const CON_CIFRE: Colonna[] = ['a', 'personali', 'b', 'posizione', 'fuori'];
const ORDINE: Colonna[] = ['a', 'personali', 'b', 'conguaglio', 'posizione', 'fuori', 'saldo'];

export function colonneConCifre(righe: Riga[]): Colonna[] {
    return ORDINE.filter((c) => !CON_CIFRE.includes(c) || righe.some((r) => r[c] !== 0));
}

/** Una gestione in corso non ha conguaglio né quote: la posizione sulle rate, e fuori dalle rate e saldo solo se qualcuno ha una cifra fuori dalle rate. */
export function colonneInCorso(righe: Riga[]): Colonna[] {
    return righe.some((r) => r.fuori !== 0) ? ['posizione', 'fuori', 'saldo'] : ['posizione'];
}

/** «a credito» sotto zero, «da versare» sopra: la parola accanto alla cifra, al posto del segno. Con zero niente. */
export const versoDellaCifra = (v: number | null): 'a credito' | 'da versare' | null => (v === null || v === 0 ? null : v < 0 ? 'a credito' : 'da versare');

const quanti = (n: number) => (n === 1 ? '1 giorno' : `${n} giorni`);

/**
 * I giorni sotto l'unità, come li dicono le stampe (`ParoleDelConguaglio::giorni`): «181 giorni»; con più ruoli sull'unità quelli di ogni ruolo, «306 giorni
 * come proprietario». Null se la riga non ne ha.
 */
export const giorniDellaRiga = (r: Riga): string | null =>
    r.giorni_per_ruolo?.length
        ? r.giorni_per_ruolo.map((g) => `${quanti(g.giorni)} come ${etichettaRuolo(g.ruolo)}`).join(', ')
        : r.giorni === null ? null : quanti(r.giorni);

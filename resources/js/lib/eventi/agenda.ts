// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le parole dell'agenda dello studio (decisione 935): il titolo del giorno, quanto manca, l'orario, chi vede l'evento e
 * come si ripete. I giorni arrivano dal server già nel fuso del programma (`giorno`, `ora`, `ora_fine` di EventoResource):
 * qui non si converte nessuna ora.
 */

const GIORNI = ['domenica', 'lunedì', 'martedì', 'mercoledì', 'giovedì', 'venerdì', 'sabato'];
const MESI = ['gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'];

function comeData(giorno: string): Date {
    const [a, m, g] = giorno.split('-').map(Number);
    return new Date(a, m - 1, g);
}

/** Quanti giorni da `oggi` a `giorno`, tutti e due «AAAA-MM-GG»: negativo se è passato. */
export function giorniDa(oggi: string, giorno: string): number {
    return Math.round((comeData(giorno).getTime() - comeData(oggi).getTime()) / 86_400_000);
}

/** «Sabato 5 dicembre»; l'anno solo se non è quello di oggi. */
export function titoloDelGiorno(giorno: string, oggi: string): string {
    const d = comeData(giorno);
    const anno = d.getFullYear() !== comeData(oggi).getFullYear() ? ` ${d.getFullYear()}` : '';
    const testo = `${GIORNI[d.getDay()]} ${d.getDate()} ${MESI[d.getMonth()]}${anno}`;
    return testo.charAt(0).toUpperCase() + testo.slice(1);
}

/** «lunedì 7 dicembre», per le frasi («Solo quello di lunedì 7 dicembre»). */
export function giornoInFrase(giorno: string): string {
    const d = comeData(giorno);
    return `${GIORNI[d.getDay()]} ${d.getDate()} ${MESI[d.getMonth()]}`;
}

/** «oggi», «domani», «fra 2 giorni», «ieri», «3 giorni fa». */
export function quantoManca(giorno: string, oggi: string): string {
    const n = giorniDa(oggi, giorno);
    if (n === 0) return 'oggi';
    if (n === 1) return 'domani';
    if (n > 1) return `fra ${n} giorni`;
    return n === -1 ? 'ieri' : `${-n} giorni fa`;
}

/** Il colore di quanto manca: rosso se è passato, ambra nella settimana, altrimenti spento. */
export function urgenza(giorno: string, oggi: string): 'passato' | 'vicino' | 'lontano' {
    const n = giorniDa(oggi, giorno);
    if (n < 0) return 'passato';
    return n <= 7 ? 'vicino' : 'lontano';
}

/**
 * L'orario della riga. Una scadenza a mezzanotte non ha un'ora: è «In giornata» (prima si leggeva «alle 00:00»). La fine
 * si mostra solo se è un'ora vera e diversa dall'inizio.
 */
export function orario(ora: string | null | undefined, oraFine: string | null | undefined): { inGiornata: boolean; inizio: string | null; fine: string | null } {
    if (!ora || ora === '00:00') return { inGiornata: true, inizio: null, fine: null };
    const fine = oraFine && oraFine !== ora && oraFine !== '23:59' ? oraFine : null;
    return { inGiornata: false, inizio: ora, fine };
}

export type ChiLoVede = 'studio' | 'persone' | 'portale' | 'nessuno';

/**
 * Chi vede davvero l'evento nel portale, con la regola di `RecurrenceService` (il ramo del condòmino): «Nascosta» resta
 * allo studio; con delle persone lo vedono solo loro, qualunque sia lo stato; «Pubblica» senza persone lo vedono i
 * condòmini dei condomini. «Privata» senza persone non lo vede nessuno nel portale.
 */
export function chiLoVede(visibility: string | null | undefined, persone: number): ChiLoVede {
    if (visibility === 'hidden') return 'studio';
    if (persone > 0) return 'persone';
    return visibility === 'public' ? 'portale' : 'nessuno';
}

export interface Ricorrenza {
    frequency?: string | null;
    interval?: number | null;
    by_day?: string[] | null;
    until?: string | null;
}

const UNITA: Record<string, [string, string]> = {
    daily: ['giorno', 'giorni'],
    weekly: ['settimana', 'settimane'],
    monthly: ['mese', 'mesi'],
    yearly: ['anno', 'anni'],
};
const NEI_GIORNI: Record<string, string> = { MO: 'il lunedì', TU: 'il martedì', WE: 'il mercoledì', TH: 'il giovedì', FR: 'il venerdì', SA: 'il sabato', SU: 'la domenica' };
export const ORDINE_GIORNI = ['MO', 'TU', 'WE', 'TH', 'FR', 'SA', 'SU'];

/** «Ogni 2 settimane, il lunedì e il giovedì»; `null` se la frequenza non è una di quelle del modulo. */
export function comeSiRipete(r: Ricorrenza | null | undefined): string | null {
    if (!r?.frequency || !UNITA[r.frequency]) return null;
    const n = Math.max(1, Number(r.interval) || 1);
    const [uno, tanti] = UNITA[r.frequency];
    let testo = n === 1 ? `Ogni ${uno}` : `Ogni ${n} ${tanti}`;
    const giorni = r.frequency === 'weekly' ? ORDINE_GIORNI.filter((g) => (r.by_day ?? []).includes(g)).map((g) => NEI_GIORNI[g]) : [];
    if (giorni.length === 1) testo += `, ${giorni[0]}`;
    if (giorni.length > 1) testo += `, ${giorni.slice(0, -1).join(', ')} e ${giorni[giorni.length - 1]}`;
    return testo;
}

/** La frase sotto la ricorrenza nel modulo: «Si ripete ogni 2 settimane, il lunedì, fino al 31/03/2027.» */
export function fraseDellaRicorrenza(r: Ricorrenza): string | null {
    const base = comeSiRipete(r);
    if (!base) return null;
    const fino = r.until ? String(r.until).slice(0, 10).split('-').reverse().join('/') : null;
    return `Si ripete ${base.charAt(0).toLowerCase()}${base.slice(1)}${fino ? `, fino al ${fino}.` : ', senza una fine.'}`;
}

/**
 * Una data sola di una serie, in «Modifica»: l'ora d'inizio e la durata della serie, portate nel giorno scelto. Solo testo,
 * senza fusi orari: inizio e fine arrivano già scritti dal server (`EditEventoResource`) come li legge lo studio.
 */
export function spostaAlGiorno(inizio: string, fine: string, giorno: string): { inizio: string; fine: string } {
    const data = giorno.slice(0, 10);
    const ora = inizio.slice(11, 16);
    const minuti = (Date.parse(`${fine.slice(0, 16)}:00Z`) - Date.parse(`${inizio.slice(0, 16)}:00Z`)) / 60000;
    const nuovoInizio = Date.parse(`${data}T${ora}:00Z`);
    const nuovaFine = new Date(nuovoInizio + (Number.isFinite(minuti) ? Math.max(0, minuti) : 0) * 60000).toISOString().slice(0, 16);
    return { inizio: `${data}T${ora}`, fine: nuovaFine };
}

/**
 * Un momento `aaaa-mm-ggThh:mm` più N minuti, scritto allo stesso modo: solo testo, senza fusi né ora legale, come {@link spostaAlGiorno}. Vuoto se il momento
 * non c'è.
 */
export function piuMinuti(momento: string | null | undefined, minuti: number): string {
    // Il controllo della forma viene prima: di un testo vuoto il browser leggerebbe «:00Z» come il 1° gennaio 2000.
    if (!/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/.test(momento ?? '')) return '';
    const inizio = Date.parse(`${String(momento).slice(0, 16)}:00Z`);
    return Number.isFinite(inizio) ? new Date(inizio + minuti * 60000).toISOString().slice(0, 16) : '';
}

/** «Fino al» di una serie: un giorno compreso fino all'ultimo minuto, com'è scritto per il server. Vuoto senza un giorno. */
export function fineDelGiorno(giorno: string | null | undefined): string {
    return giorno ? `${giorno.slice(0, 10)}T23:59` : '';
}

/** € 1.234,56 dai centesimi, come `MoneyHelper::format`: il punto delle migliaia anche sotto i diecimila. */
export function euroDaiCentesimi(centesimi: number): string {
    const formato = { minimumFractionDigits: 2, maximumFractionDigits: 2, useGrouping: 'always' } as Intl.NumberFormatOptions;
    return `€ ${new Intl.NumberFormat('it-IT', formato).format(centesimi / 100)}`;
}

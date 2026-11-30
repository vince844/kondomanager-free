// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { CalendarDate } from '@internationalized/date';

/**
 * Il giorno di oggi nel calendario di chi usa la pagina, come `aaaa-mm-gg`: dai numeri della data locale (anno, mese, giorno),
 * mai da `toISOString()`, che dà il giorno di Greenwich e fra le 00:00 e le 02:00 di Roma è ancora ieri.
 *
 * È il valore che un modulo propone come data di oggi (la data di emissione di una rata, che fa nascere il dovuto).
 */
export function oggiLocale(adesso: Date = new Date()): string {
    const mese = String(adesso.getMonth() + 1).padStart(2, '0');
    const giorno = String(adesso.getDate()).padStart(2, '0');

    return `${adesso.getFullYear()}-${mese}-${giorno}`;
}

/**
 * Una data senza ora (`aaaa-mm-gg`, come la manda il server) scritta come gg/mm/aaaa: solo i numeri, senza passare da un istante. Vuota se la
 * data non c'è.
 */
export function giornoItaliano(data: string | null | undefined): string {
    if (!data) return '';
    const [anno, mese, giorno] = data.slice(0, 10).split('-');

    return `${giorno}/${mese}/${anno}`;
}

const due = (n: number) => String(n).padStart(2, '0');

/**
 * Una data senza ora (`aaaa-mm-gg`) più N giorni (anche negativi), sui numeri della data: anno, mese e giorno contati in UTC, dove non c'è
 * l'ora legale. Con `new Date(data)` + `setDate` + `toISOString()` la somma partiva dalla mezzanotte UTC, passava dal fuso locale e, quando
 * attraversava il passaggio all'ora legale di marzo, tornava indietro di un giorno (la scadenza di una fattura del 10/03 a 30 giorni usciva
 * l'08/04).
 */
export function piuGiorni(data: string, giorni: number): string {
    const [anno, mese, giorno] = data.slice(0, 10).split('-').map(Number);
    const d = new Date(Date.UTC(anno, mese - 1, giorno + giorni));

    return `${d.getUTCFullYear()}-${due(d.getUTCMonth() + 1)}-${due(d.getUTCDate())}`;
}

/**
 * Il giorno scelto in un calendario, come `aaaa-mm-gg`: da una data del calendario (`CalendarDate`, con anno, mese da 1 e giorno) i suoi
 * numeri; da un `Date` il giorno locale; da una stringa i primi dieci caratteri. Il filtro dell'agenda passava dalla mezzanotte locale e da
 * `toISOString()`, e partiva sempre dal giorno prima. Undefined senza una data.
 */
export function giornoDelCalendario(data: unknown): string | undefined {
    if (!data) return undefined;
    if (typeof data === 'string') return data.slice(0, 10);
    if (data instanceof Date) return oggiLocale(data);
    const d = data as { year?: unknown; month?: unknown; day?: unknown };
    if (typeof d.year === 'number' && typeof d.month === 'number' && typeof d.day === 'number') return `${d.year}-${due(d.month)}-${due(d.day)}`;

    return undefined;
}

/**
 * Il testo del campo del giorno con la maschera gg/mm/aaaa, mentre si scrive: si tengono le cifre e lo slash compare dopo il giorno e dopo il
 * mese. Un separatore scritto (`/`, `-`, `.`) dopo una cifra sola la completa con lo zero: «1/» diventa «01/». L'anno si ferma a quattro cifre.
 */
export function mascheraDelGiorno(testo: string): string {
    const parti = ['', '', ''];
    let i = 0;
    for (const c of testo) {
        if (c >= '0' && c <= '9') {
            if (parti[i].length < (i === 2 ? 4 : 2)) parti[i] += c;
            if (i < 2 && parti[i].length === 2) i++;
        } else if ('/-.'.includes(c) && i < 2 && parti[i].length === 1) {
            parti[i] = `0${parti[i]}`;
            i++;
        }
    }

    return parti[0] + (i > 0 ? `/${parti[1]}` : '') + (i > 1 ? `/${parti[2]}` : '');
}

/**
 * Un giorno incollato, scritto come gg/mm/aaaa: 14/12/2026, 14-12-2026, 14.12.2026, 1/3/2026 o 2026-12-14 (la forma ISO di un'esportazione),
 * con gli spazi intorno. Null in ogni altra forma: l'anno a due cifre, un'ora o altre parole attorno.
 */
export function giornoIncollato(testo: string): string | null {
    const t = testo.trim();
    const iso = /^(\d{4})-(\d{2})-(\d{2})$/.exec(t);
    if (iso) return `${iso[3]}/${iso[2]}/${iso[1]}`;
    const it = /^(\d{1,2})([/.-])(\d{1,2})\2(\d{4})$/.exec(t);
    if (it) return `${it[1].padStart(2, '0')}/${it[3].padStart(2, '0')}/${it[4]}`;

    return null;
}

/**
 * Il giorno scritto come gg/mm/aaaa, letto dai suoi numeri senza passare da un'ora: `{ giorno: 'aaaa-mm-gg' }`, o l'errore. `forma` quando non è
 * gg/mm/aaaa completo, `inesistente` per un giorno che il calendario non ha (31/02/2026, mese 13): `CalendarDate` lo riporterebbe dentro il mese,
 * e il confronto con i numeri scritti se ne accorge.
 */
export function leggiGiornoScritto(testo: string): { giorno: string } | { errore: 'forma' | 'inesistente' } {
    const m = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(testo.trim());
    if (!m) return { errore: 'forma' };
    const [giorno, mese, anno] = [Number(m[1]), Number(m[2]), Number(m[3])];
    const d = new CalendarDate(anno, mese, giorno);
    if (d.year !== anno || d.month !== mese || d.day !== giorno) return { errore: 'inesistente' };

    return { giorno: `${m[3]}-${m[2]}-${m[1]}` };
}

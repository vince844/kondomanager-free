// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Oggi» nel browser: la data del calendario di chi usa la pagina, non quella di Greenwich.
 *
 * `new Date().toISOString().split('T')[0]` dà il giorno UTC: alle 00:30 del 01/01 a Roma è ancora il 31/12, e la data di
 * emissione proposta faceva nascere il dovuto della rata nell'anno prima. Il fuso del test è quello di Roma, fissato qui: la
 * macchina che lancia la suite può stare altrove.
 */
process.env.TZ = 'Europe/Rome';

import { afterEach, describe, expect, test, vi } from 'vitest';
import { CalendarDate } from '@internationalized/date';
import { giornoDelCalendario, giornoIncollato, giornoItaliano, leggiGiornoScritto, mascheraDelGiorno, oggiLocale, piuGiorni } from './giorno';

afterEach(() => vi.useRealTimers());

describe('oggiLocale', () => {
    test('alle 00:30 del 01/01/2027 a Roma (le 23:30 del 31/12 in UTC) è il 01/01/2027', () => {
        vi.useFakeTimers();
        vi.setSystemTime(new Date('2026-12-31T23:30:00Z'));

        expect(new Date().toISOString().split('T')[0]).toBe('2026-12-31');
        expect(oggiLocale()).toBe('2027-01-01');
    });

    test('alle 23:30 del 31/12 a Roma è ancora il 31/12', () => {
        vi.useFakeTimers();
        vi.setSystemTime(new Date('2026-12-31T22:30:00Z'));

        expect(oggiLocale()).toBe('2026-12-31');
    });

    test('con l\'ora legale: alle 01:30 del 01/07 a Roma (le 23:30 del 30/06 in UTC) è il 01/07', () => {
        vi.useFakeTimers();
        vi.setSystemTime(new Date('2026-06-30T23:30:00Z'));

        expect(oggiLocale()).toBe('2026-07-01');
    });
});

describe('piuGiorni: una data senza ora più N giorni, sui numeri della data', () => {
    test('con il passaggio all\'ora legale di marzo: 10/03 + 30 giorni è il 09/04 (con `toISOString` era l\'08/04)', () => {
        const d = new Date('2026-03-10');
        d.setDate(d.getDate() + 30);
        expect(d.toISOString().substring(0, 10)).toBe('2026-04-08');

        expect(piuGiorni('2026-03-10', 30)).toBe('2026-04-09');
        expect(piuGiorni('2026-03-20', 10)).toBe('2026-03-30');
    });

    test('a cavallo del mese, dell\'anno, del 29 febbraio, all\'indietro, e a ottobre', () => {
        expect(piuGiorni('2026-01-31', 1)).toBe('2026-02-01');
        expect(piuGiorni('2026-12-31', 1)).toBe('2027-01-01');
        expect(piuGiorni('2028-02-28', 1)).toBe('2028-02-29');
        expect(piuGiorni('2026-01-01', -7)).toBe('2025-12-25');
        expect(piuGiorni('2026-10-10', 30)).toBe('2026-11-09');
        expect(piuGiorni('2026-10-20', 10)).toBe('2026-10-30');
    });

    test('legge solo il giorno di una data con l\'ora', () => {
        expect(piuGiorni('2026-03-10T00:00:00.000000Z', 30)).toBe('2026-04-09');
    });
});

describe('giornoItaliano', () => {
    test('aaaa-mm-gg come gg/mm/aaaa; vuota senza data', () => {
        expect(giornoItaliano('2027-01-15')).toBe('15/01/2027');
        expect(giornoItaliano('2027-01-15T00:00:00Z')).toBe('15/01/2027');
        expect(giornoItaliano(null)).toBe('');
    });
});

describe('giornoDelCalendario: il giorno scelto in un calendario', () => {
    test('una data del calendario (anno, mese, giorno) resta quel giorno, anche alla mezzanotte locale', () => {
        // La mezzanotte locale del 06/11 a Roma è il 05/11 in UTC: il filtro dell'agenda partiva dal giorno prima.
        const mezzanotte = new Date(2026, 10, 6);
        expect(mezzanotte.toISOString().split('T')[0]).toBe('2026-11-05');

        // Il valore scelto nel calendario dell'agenda è una `CalendarDate` di @internationalized/date: anno, mese (da 1) e giorno.
        const scelta = new CalendarDate(2026, 11, 6);
        expect([scelta.year, scelta.month, scelta.day]).toEqual([2026, 11, 6]);
        expect(scelta.toDate('Europe/Rome').toISOString().split('T')[0]).toBe('2026-11-05');

        expect(giornoDelCalendario(scelta)).toBe('2026-11-06');
        expect(giornoDelCalendario(mezzanotte)).toBe('2026-11-06');
        expect(giornoDelCalendario('2026-11-06')).toBe('2026-11-06');
        expect(giornoDelCalendario(null)).toBeUndefined();
    });
});

describe('mascheraDelGiorno: il giorno gg/mm/aaaa mentre si scrive', () => {
    test('gli slash compaiono da soli dopo il giorno e dopo il mese', () => {
        expect(mascheraDelGiorno('1')).toBe('1');
        expect(mascheraDelGiorno('14')).toBe('14/');
        expect(mascheraDelGiorno('141')).toBe('14/1');
        expect(mascheraDelGiorno('1412')).toBe('14/12/');
        expect(mascheraDelGiorno('14122026')).toBe('14/12/2026');
    });

    test('un separatore dopo una cifra sola la completa con lo zero; dopo due cifre non aggiunge niente', () => {
        expect(mascheraDelGiorno('1/')).toBe('01/');
        expect(mascheraDelGiorno('1-3.')).toBe('01/03/');
        expect(mascheraDelGiorno('01/2/')).toBe('01/02/');
        expect(mascheraDelGiorno('14/')).toBe('14/');
        expect(mascheraDelGiorno('/')).toBe('');
    });

    test('il testo già nella forma giusta resta com\'è; l\'anno si ferma a quattro cifre; le lettere non entrano', () => {
        expect(mascheraDelGiorno('14/12/2026')).toBe('14/12/2026');
        expect(mascheraDelGiorno('14/12/20261')).toBe('14/12/2026');
        expect(mascheraDelGiorno('1a4b')).toBe('14/');
    });
});

describe('giornoIncollato: un giorno incollato da un documento', () => {
    test('con lo slash, il trattino o il punto, e con il giorno o il mese a una cifra', () => {
        expect(giornoIncollato('14/12/2026')).toBe('14/12/2026');
        expect(giornoIncollato('14-12-2026')).toBe('14/12/2026');
        expect(giornoIncollato('14.12.2026')).toBe('14/12/2026');
        expect(giornoIncollato('1/3/2026')).toBe('01/03/2026');
        expect(giornoIncollato('1-3-2026')).toBe('01/03/2026');
    });

    test('la forma ISO di un\'esportazione, e gli spazi intorno', () => {
        expect(giornoIncollato('2026-12-14')).toBe('14/12/2026');
        expect(giornoIncollato('  14/12/2026 ')).toBe('14/12/2026');
    });

    test('nessun giorno con l\'anno a due cifre, con un\'ora o con altre parole attorno', () => {
        expect(giornoIncollato('14/12/26')).toBeNull();
        expect(giornoIncollato('14/12/2026 10:30')).toBeNull();
        expect(giornoIncollato('il 14/12/2026')).toBeNull();
        expect(giornoIncollato('14/12-2026')).toBeNull();
    });
});

describe('leggiGiornoScritto: il giorno gg/mm/aaaa come aaaa-mm-gg, dai suoi numeri', () => {
    test('un giorno che c\'è, anche il 29 febbraio di un anno bisestile', () => {
        expect(leggiGiornoScritto('14/12/2026')).toEqual({ giorno: '2026-12-14' });
        expect(leggiGiornoScritto('29/02/2028')).toEqual({ giorno: '2028-02-29' });
    });

    test('un giorno che il calendario non ha', () => {
        expect(leggiGiornoScritto('31/02/2026')).toEqual({ errore: 'inesistente' });
        expect(leggiGiornoScritto('29/02/2026')).toEqual({ errore: 'inesistente' });
        expect(leggiGiornoScritto('14/13/2026')).toEqual({ errore: 'inesistente' });
        expect(leggiGiornoScritto('00/12/2026')).toEqual({ errore: 'inesistente' });
    });

    test('un testo che non è gg/mm/aaaa completo', () => {
        expect(leggiGiornoScritto('14/12/26')).toEqual({ errore: 'forma' });
        expect(leggiGiornoScritto('14/12/')).toEqual({ errore: 'forma' });
        expect(leggiGiornoScritto('2026-12-14')).toEqual({ errore: 'forma' });
    });
});

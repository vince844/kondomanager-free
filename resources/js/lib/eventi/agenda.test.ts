// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le parole dell'agenda dello studio (decisione 935): il giorno, quanto manca e il suo colore, l'ora o «In giornata», chi
 * vede l'evento nel portale, come si ripete.
 */

import { describe, expect, test } from 'vitest';
import { chiLoVede, comeSiRipete, euroDaiCentesimi, fineDelGiorno, fraseDellaRicorrenza, giornoInFrase, giorniDa, orario, piuMinuti, quantoManca, spostaAlGiorno, titoloDelGiorno, urgenza } from './agenda';

const OGGI = '2026-12-03';

describe('Il giorno e quanto manca', () => {
    test('il titolo del giorno ha l’anno solo se non è quello di oggi', () => {
        expect(titoloDelGiorno('2026-12-05', OGGI)).toBe('Sabato 5 dicembre');
        expect(titoloDelGiorno('2027-01-04', OGGI)).toBe('Lunedì 4 gennaio 2027');
        expect(giornoInFrase('2026-12-07')).toBe('lunedì 7 dicembre');
    });

    test('oggi, domani, fra N giorni, ieri, N giorni fa; anche a cavallo dell’anno e dell’ora legale', () => {
        expect(quantoManca('2026-12-03', OGGI)).toBe('oggi');
        expect(quantoManca('2026-12-04', OGGI)).toBe('domani');
        expect(quantoManca('2026-12-05', OGGI)).toBe('fra 2 giorni');
        expect(quantoManca('2026-12-02', OGGI)).toBe('ieri');
        expect(quantoManca('2026-11-30', OGGI)).toBe('3 giorni fa');
        expect(giorniDa(OGGI, '2027-01-02')).toBe(30);
        expect(giorniDa('2026-03-28', '2026-03-30')).toBe(2);
    });

    test('il colore: rosso se è passato, ambra fino a 7 giorni, spento dopo', () => {
        expect(urgenza('2026-12-02', OGGI)).toBe('passato');
        expect(urgenza('2026-12-03', OGGI)).toBe('vicino');
        expect(urgenza('2026-12-10', OGGI)).toBe('vicino');
        expect(urgenza('2026-12-11', OGGI)).toBe('lontano');
    });
});

describe('L’ora', () => {
    test('una scadenza a mezzanotte è «In giornata»', () => {
        expect(orario('00:00', '23:59')).toEqual({ inGiornata: true, inizio: null, fine: null });
    });

    test('inizio e fine; la fine non si ripete se è uguale o arriva a fine giornata', () => {
        expect(orario('18:30', '20:30')).toEqual({ inGiornata: false, inizio: '18:30', fine: '20:30' });
        expect(orario('09:00', '09:00').fine).toBeNull();
        expect(orario('09:00', '23:59').fine).toBeNull();
        expect(orario('09:00', null).fine).toBeNull();
    });
});

describe('Chi lo vede, con la regola del portale', () => {
    test('nascosto: solo lo studio, anche con delle persone', () => {
        expect(chiLoVede('hidden', 0)).toBe('studio');
        expect(chiLoVede('hidden', 3)).toBe('studio');
    });

    test('con delle persone: solo loro, pubblico o privato', () => {
        expect(chiLoVede('public', 1)).toBe('persone');
        expect(chiLoVede('private', 5)).toBe('persone');
    });

    test('pubblico senza persone: il portale; privato senza persone: nessuno', () => {
        expect(chiLoVede('public', 0)).toBe('portale');
        expect(chiLoVede('private', 0)).toBe('nessuno');
    });
});

describe('Come si ripete', () => {
    test('ogni settimana, ogni 2 settimane con i giorni in ordine', () => {
        expect(comeSiRipete({ frequency: 'weekly', interval: 1, by_day: [] })).toBe('Ogni settimana');
        expect(comeSiRipete({ frequency: 'weekly', interval: 2, by_day: ['MO'] })).toBe('Ogni 2 settimane, il lunedì');
        expect(comeSiRipete({ frequency: 'weekly', interval: 2, by_day: ['TH', 'MO', 'SU'] })).toBe('Ogni 2 settimane, il lunedì, il giovedì e la domenica');
    });

    test('giorni, mesi, anni; i giorni della settimana contano solo per le settimane', () => {
        expect(comeSiRipete({ frequency: 'daily', interval: 3 })).toBe('Ogni 3 giorni');
        expect(comeSiRipete({ frequency: 'monthly', interval: 1, by_day: ['MO'] })).toBe('Ogni mese');
        expect(comeSiRipete({ frequency: 'yearly', interval: 1 })).toBe('Ogni anno');
        expect(comeSiRipete(null)).toBeNull();
        expect(comeSiRipete({ frequency: 'hourly' })).toBeNull();
    });

    test('la frase del modulo, con o senza una fine', () => {
        expect(fraseDellaRicorrenza({ frequency: 'weekly', interval: 2, by_day: ['MO', 'TH'] })).toBe('Si ripete ogni 2 settimane, il lunedì e il giovedì, senza una fine.');
        expect(fraseDellaRicorrenza({ frequency: 'monthly', interval: 1, until: '2027-03-31' })).toBe('Si ripete ogni mese, fino al 31/03/2027.');
    });
});

describe('Una data sola di una serie', () => {
    test('l’ora e la durata della serie, nel giorno scelto', () => {
        expect(spostaAlGiorno('2026-11-02T09:00', '2026-11-02T10:30', '2026-12-21T09:00:00.000000Z')).toEqual({ inizio: '2026-12-21T09:00', fine: '2026-12-21T10:30' });
    });

    test('una durata che passa la mezzanotte, e il giorno dell’ora legale', () => {
        expect(spostaAlGiorno('2026-11-02T23:00', '2026-11-03T01:00', '2026-12-31')).toEqual({ inizio: '2026-12-31T23:00', fine: '2027-01-01T01:00' });
        expect(spostaAlGiorno('2026-03-01T01:30', '2026-03-01T03:30', '2026-03-29')).toEqual({ inizio: '2026-03-29T01:30', fine: '2026-03-29T03:30' });
    });
});

test('gli importi dai centesimi, con il simbolo prima', () => {
    expect(euroDaiCentesimi(40858)).toBe('€ 408,58');
    expect(euroDaiCentesimi(123456)).toBe('€ 1.234,56');
});

test('un momento più N minuti: passa la mezzanotte e l’anno; senza un momento resta vuoto', () => {
    expect(piuMinuti('2026-12-31T23:30', 60)).toBe('2027-01-01T00:30');
    expect(piuMinuti('2026-03-29T01:30', 60)).toBe('2026-03-29T02:30');
    expect(piuMinuti('2026-11-20T18:30:00.000000Z', 5)).toBe('2026-11-20T18:35');
    for (const niente of ['', null, undefined, '2026-11-20', 'domani']) expect(piuMinuti(niente, 5)).toBe('');
});

test('«Fino al» comprende tutto il giorno; senza un giorno resta vuoto', () => {
    expect(fineDelGiorno('2027-03-31')).toBe('2027-03-31T23:59');
    expect(fineDelGiorno('2027-03-31T10:00')).toBe('2027-03-31T23:59');
    for (const niente of ['', null, undefined]) expect(fineDelGiorno(niente)).toBe('');
});

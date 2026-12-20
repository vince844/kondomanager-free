// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I conti del calendario dell'agenda (Coda 1055): i periodi, gli eventi come li vuole la griglia, e le date nuove di un evento trascinato o allungato.
 */

import { describe, expect, test } from 'vitest';
import {
    chiaveDellaRiga,
    delPeriodo,
    dopoEliminazione,
    doveFinisce,
    doveSiSposta,
    eArrivato,
    eDiTuttoIlGiorno,
    eIlPeriodoDiOggi,
    estremiDelPeriodo,
    filtrate,
    giorniDellaGriglia,
    giornoVicino,
    lunediDi,
    momentoDellaRiga,
    momentoNuovo,
    occupaIlGiorno,
    perLaGriglia,
    quandoInFrase,
    rigaSpostata,
    titoloDelPeriodo,
    visibili,
    type RigaDelCalendario,
} from './calendario';
import { COLORI, coloreDellaCategoria, coloreLibero } from './coloriCategorie';

const OGGI = '2027-01-12';

const riga = (giorno: string, ora: string, fine: string | null, extra: Record<string, unknown> = {}): RigaDelCalendario =>
    ({ id: 1, title: 'Sopralluogo', giorno, ora, ora_fine: fine, giorno_fine: giorno, recurrence_id: null, puo: { modificare: true, eliminare: true, approvare: true, spostare: true }, ...extra }) as never;

describe('Il periodo', () => {
    test('avanti e indietro di un mese: il primo, oppure oggi nel mese di oggi', () => {
        expect(giornoVicino('mese', '2027-01-31', 1, OGGI)).toBe('2027-02-01');
        expect(giornoVicino('mese', '2027-01-12', -1, OGGI)).toBe('2026-12-01');
        expect(giornoVicino('mese', '2026-12-01', 1, OGGI)).toBe(OGGI);
    });

    test('avanti e indietro di una settimana e di un giorno, anche a cavallo dell’ora legale', () => {
        expect(giornoVicino('settimana', '2027-03-25', 1, OGGI)).toBe('2027-04-01');
        expect(giornoVicino('giorno', '2027-03-28', 1, OGGI)).toBe('2027-03-29');
        expect(giornoVicino('giorno', '2027-01-01', -1, OGGI)).toBe('2026-12-31');
    });

    test('«Oggi» è già lì', () => {
        expect(eIlPeriodoDiOggi('mese', '2027-01-31', OGGI)).toBe(true);
        expect(eIlPeriodoDiOggi('settimana', '2027-01-17', OGGI)).toBe(true);
        expect(eIlPeriodoDiOggi('settimana', '2027-01-18', OGGI)).toBe(false);
        expect(eIlPeriodoDiOggi('giorno', '2027-01-13', OGGI)).toBe(false);
    });

    test('il titolo, con la settimana a cavallo di due mesi e di due anni', () => {
        expect(titoloDelPeriodo('mese', OGGI)).toBe('Gennaio 2027');
        expect(titoloDelPeriodo('giorno', OGGI)).toBe('Martedì 12 gennaio 2027');
        expect(titoloDelPeriodo('settimana', OGGI)).toBe('11 – 17 gennaio 2027');
        expect(titoloDelPeriodo('settimana', '2027-01-30')).toBe('25 – 31 gennaio 2027');
        expect(titoloDelPeriodo('settimana', '2027-02-28')).toBe('22 – 28 febbraio 2027');
        expect(titoloDelPeriodo('settimana', '2027-04-01')).toBe('29 marzo – 4 aprile 2027');
        expect(titoloDelPeriodo('settimana', '2027-01-01')).toBe('28 dicembre 2026 – 3 gennaio 2027');
    });

    test('la griglia del mese va dal lunedì alla domenica, a settimane intere', () => {
        const gennaio = giorniDellaGriglia(OGGI);
        expect([gennaio[0], gennaio.at(-1), gennaio.length]).toEqual(['2026-12-28', '2027-01-31', 35]);
        const febbraio = giorniDellaGriglia('2027-02-10');
        expect([febbraio[0], febbraio.at(-1), febbraio.length]).toEqual(['2027-02-01', '2027-02-28', 28]);
        expect(lunediDi('2027-01-17')).toBe('2027-01-11');
    });
});

describe('Un evento nella griglia', () => {
    test('senza una fine vera dura un’ora; senza un’ora, tutto il giorno', () => {
        expect(momentoDellaRiga(riga(OGGI, '15:00', null))).toEqual({ inizio: '2027-01-12T15:00', fine: '2027-01-12T16:00' });
        expect(momentoDellaRiga(riga(OGGI, '23:30', '23:30'))).toEqual({ inizio: '2027-01-12T23:30', fine: '2027-01-13T00:30' });
        expect(momentoDellaRiga(riga(OGGI, '00:00', null))).toEqual({ inizio: '2027-01-12T00:00', fine: '2027-01-12T23:59' });
    });

    test('con un’ora resta con le sue ore; senza, o lungo più giorni, sta in «Tutto il giorno» fino al giorno dopo l’ultimo', () => {
        expect(perLaGriglia(riga(OGGI, '15:00', '16:30'))).toMatchObject({ allDay: false, start: '2027-01-12T15:00:00', end: '2027-01-12T16:30:00' });
        expect(perLaGriglia(riga(OGGI, '00:00', '23:59'))).toMatchObject({ allDay: true, start: OGGI, end: '2027-01-13' });
        expect(perLaGriglia(riga(OGGI, '08:00', '18:00', { giorno_fine: '2027-01-14' }))).toMatchObject({ allDay: true, start: OGGI, end: '2027-01-15' });
        expect(eDiTuttoIlGiorno(riga(OGGI, '20:00', '02:00', { giorno_fine: '2027-01-13' }))).toBe(false);
    });

    test('si trascina e si allunga solo ciò che si può spostare', () => {
        expect(perLaGriglia(riga(OGGI, '15:00', '16:00'))).toMatchObject({ startEditable: true, durationEditable: true });
        const ferma = riga(OGGI, '00:00', null, { puo: { modificare: false, eliminare: false, approvare: false, spostare: false } });
        expect(perLaGriglia(ferma)).toMatchObject({ startEditable: false, durationEditable: false });
    });

    test('sul telefono un evento di più giorni si vede in ognuno; uno che finisce di notte solo la sera in cui comincia', () => {
        const ponteggi = riga(OGGI, '08:00', '18:00', { giorno_fine: '2027-01-14' });
        expect(['2027-01-11', '2027-01-12', '2027-01-13', '2027-01-14', '2027-01-15'].map((g) => occupaIlGiorno(ponteggi, g))).toEqual([false, true, true, true, false]);
        const serale = riga(OGGI, '21:00', '01:00', { giorno_fine: '2027-01-13' });
        expect(occupaIlGiorno(serale, '2027-01-13')).toBe(false);
    });

    test('nel mese si contano solo i suoi eventi, anche quelli cominciati prima e ancora in corso', () => {
        const righe = [riga('2026-12-30', '09:00', '10:00'), riga('2026-12-30', '08:00', '18:00', { giorno_fine: '2027-01-02' }), riga(OGGI, '09:00', '10:00'), riga('2027-02-01', '09:00', '10:00')];
        expect(delPeriodo(righe, 'mese', OGGI)).toHaveLength(2);
        expect(delPeriodo(righe, 'settimana', OGGI)).toHaveLength(1);
        expect(visibili(righe, 'mese', OGGI)).toHaveLength(3);
    });
});

describe('Trascinare', () => {
    const conOra = riga(OGGI, '15:00', '16:30');
    const inUnOra = (start: string, end?: string) => ({ allDay: false, start, end });
    const intero = (start: string, end?: string) => ({ allDay: true, start, end });

    test('su un’altra ora tiene la durata', () => {
        expect(doveSiSposta(conOra, inUnOra('2027-01-12T15:00:00Z'), inUnOra('2027-01-14T09:15:00Z'))).toEqual({ inizio: '2027-01-14T09:15', fine: '2027-01-14T10:45' });
        expect(doveSiSposta(conOra, inUnOra('2027-01-12T15:00:00Z'), inUnOra('2027-01-14T23:00:00Z')).fine).toBe('2027-01-15T00:30');
    });

    test('tolto da «Tutto il giorno» dura un’ora; portato lì non ha più un’ora', () => {
        const tutto = riga(OGGI, '00:00', '23:59');
        expect(doveSiSposta(tutto, intero(OGGI), inUnOra('2027-01-13T10:00:00Z'))).toEqual({ inizio: '2027-01-13T10:00', fine: '2027-01-13T11:00' });
        expect(doveSiSposta(conOra, inUnOra('2027-01-12T15:00:00Z'), intero('2027-01-15'))).toEqual({ inizio: '2027-01-15T00:00', fine: '2027-01-15T23:59' });
    });

    test('uno di più giorni si sposta intero, con le sue ore', () => {
        const ponteggi = riga(OGGI, '08:00', '18:00', { giorno_fine: '2027-01-14' });
        expect(doveSiSposta(ponteggi, intero(OGGI, '2027-01-15'), intero('2027-01-19', '2027-01-22'))).toEqual({ inizio: '2027-01-19T08:00', fine: '2027-01-21T18:00' });
    });
});

describe('Allungare', () => {
    test('con le ore cambia solo la fine', () => {
        expect(doveFinisce(riga(OGGI, '15:00', '16:30'), { allDay: false, start: '2027-01-12T15:00:00Z', end: '2027-01-12T18:00:00Z' })).toEqual({ inizio: '2027-01-12T15:00', fine: '2027-01-12T18:00' });
    });

    test('di tutto il giorno: fino all’ultimo giorno compreso, con la sua ora se ce l’ha', () => {
        expect(doveFinisce(riga(OGGI, '00:00', '23:59'), { allDay: true, start: OGGI, end: '2027-01-15' })).toEqual({ inizio: '2027-01-12T00:00', fine: '2027-01-14T23:59' });
        const ponteggi = riga(OGGI, '18:00', '09:00', { giorno_fine: '2027-01-14' });
        expect(doveFinisce(ponteggi, { allDay: true, start: OGGI, end: '2027-01-14' }).fine).toBe('2027-01-13T09:00');
        // Accorciato al giorno in cui comincia: la sua ora verrebbe prima dell'inizio.
        expect(doveFinisce(ponteggi, { allDay: true, start: OGGI, end: '2027-01-13' }).fine).toBe('2027-01-12T23:59');
    });
});

describe('Un evento nuovo', () => {
    test('un giorno del mese propone le nove; un’ora, un’ora intera; più giorni, tutto il giorno', () => {
        expect(momentoNuovo({ allDay: true, start: OGGI }, 'mese')).toEqual({ inizio: '2027-01-12T09:00', fine: '2027-01-12T10:00' });
        expect(momentoNuovo({ allDay: false, start: '2027-01-12T11:30:00Z' }, 'settimana')).toEqual({ inizio: '2027-01-12T11:30', fine: '2027-01-12T12:30' });
        expect(momentoNuovo({ allDay: false, start: '2027-01-12T11:30:00Z', end: '2027-01-12T13:00:00Z' }, 'giorno').fine).toBe('2027-01-12T13:00');
        expect(momentoNuovo({ allDay: true, start: OGGI, end: '2027-01-15' }, 'mese')).toEqual({ inizio: '2027-01-12T00:00', fine: '2027-01-14T23:59' });
        expect(momentoNuovo({ allDay: true, start: OGGI }, 'settimana')).toEqual({ inizio: '2027-01-12T00:00', fine: '2027-01-12T23:59' });
    });
});

describe('Quando, in una riga', () => {
    test.each([
        ['2027-01-14T15:00', '2027-01-14T16:30', 'Giovedì 14 gennaio, 15:00 – 16:30'],
        ['2027-01-14T00:00', '2027-01-14T23:59', 'Giovedì 14 gennaio, tutto il giorno'],
        ['2027-01-14T21:00', '2027-01-15T01:00', 'Giovedì 14 gennaio, 21:00 – 01:00 del giorno dopo'],
        ['2027-01-14T00:00', '2027-01-16T23:59', 'Da giovedì 14 gennaio a sabato 16 gennaio'],
        ['2027-01-14T08:00', '2027-01-16T18:00', 'Da giovedì 14 gennaio, 08:00, a sabato 16 gennaio, 18:00'],
        ['2026-12-14T09:00', '2026-12-14T10:00', 'Lunedì 14 dicembre 2026, 09:00 – 10:00'],
    ])('%s → %s', (inizio, fine, frase) => {
        expect(quandoInFrase({ inizio, fine }, OGGI)).toBe(frase);
    });
});

describe('I colori delle categorie', () => {
    test('il colore è quello scelto; vuoto, sconosciuto o senza categoria è grigio', () => {
        expect(coloreDellaCategoria({ colore: 'viola' }).punto).toBe('bg-violet-500');
        for (const niente of [null, undefined, {}, { colore: null }, { colore: 'turchese' }]) expect(coloreDellaCategoria(niente).chiave).toBe('grigio');
    });

    test('sono dodici, tutti diversi, e un evento ha lo sfondo e la riga', () => {
        expect(COLORI).toHaveLength(12);
        for (const campo of ['chiave', 'nome', 'punto', 'sfondo', 'evento'] as const) expect(new Set(COLORI.map((c) => c[campo])).size).toBe(12);
        for (const c of COLORI) expect(c.evento.startsWith(c.sfondo)).toBe(true);
    });

    test('per una nuova si propone il primo che nessuna usa; usati tutti, il grigio', () => {
        expect(coloreLibero([{ colore: 'rosso' }, { colore: 'arancione' }, { colore: null }])).toBe('giallo');
        expect(coloreLibero(COLORI.map((c) => ({ colore: c.chiave })))).toBe('grigio');
    });
});

describe('Senza chiedere al server', () => {
    test('del mese ci sono le settimane intere: basta per ogni settimana e giorno della griglia', () => {
        const gennaio = estremiDelPeriodo('mese', OGGI);
        expect(gennaio).toEqual({ da: '2026-12-28', a: '2027-01-31' });
        expect(eArrivato(gennaio, 'settimana', '2026-12-30')).toBe(true);
        expect(eArrivato(gennaio, 'giorno', '2027-01-31')).toBe(true);
        expect(eArrivato(gennaio, 'settimana', '2027-02-01')).toBe(false);
        expect(eArrivato(gennaio, 'mese', '2026-12-30')).toBe(false);
        expect(eArrivato(null, 'giorno', OGGI)).toBe(false);
    });

    test('nella settimana e nel giorno si vede solo ciò che li tocca, anche un evento cominciato prima', () => {
        const righe = [riga('2027-01-10', '09:00', '10:00'), riga('2027-01-09', '08:00', '18:00', { id: 2, giorno_fine: '2027-01-12' }), riga(OGGI, '09:00', '10:00', { id: 3 })];
        expect(visibili(righe, 'settimana', OGGI).map((r) => r.id)).toEqual([2, 3]);
        expect(visibili(righe, 'giorno', '2027-01-13')).toEqual([]);
    });

    test('la ricerca non bada a maiuscole e accenti, e vale insieme alle categorie', () => {
        const righe = [
            riga(OGGI, '09:00', '10:00', { title: 'Verifica dell’Unità 4', categoria: { id: 3, name: 'Manutenzione' } }),
            riga(OGGI, '11:00', '12:00', { id: 2, title: 'Pulizia unita', categoria: null }),
        ];
        expect(filtrate(righe, ' UNITA ', []).map((r) => r.id)).toEqual([1, 2]);
        expect(filtrate(righe, 'unità', ['3']).map((r) => r.id)).toEqual([1]);
        expect(filtrate(righe, '', ['8'])).toEqual([]);
        expect(filtrate(righe, '  ', [])).toBe(righe);
    });

    test('eliminando restano le righe che restano anche sul server', () => {
        const serie = ['2027-01-04', '2027-01-11', '2027-01-18'].map((g) => riga(g, '10:00', '11:00', { recurrence_id: 7 }));
        const righe = [...serie, riga('2027-01-11', '10:00', '11:00', { id: 9 })];
        const giorni = (modo?: 'only_this' | 'this_and_future' | 'all') => dopoEliminazione(righe, serie[1], modo).map((r) => `${r.id} ${r.giorno.slice(8)}`);
        expect(giorni()).toEqual(['1 04', '1 18', '9 11']);
        expect(giorni('this_and_future')).toEqual(['1 04', '9 11']);
        expect(giorni('all')).toEqual(['9 11']);
        // Un evento singolo non trascina gli altri, qualunque cosa si chieda.
        expect(dopoEliminazione(righe, righe[3], 'all')).toHaveLength(3);
    });

    test('la riga spostata ha il posto nuovo e tiene il resto', () => {
        const spostata = rigaSpostata(riga(OGGI, '15:00', '16:30'), { inizio: '2027-01-14T22:00', fine: '2027-01-15T01:00' });
        expect(spostata).toMatchObject({ id: 1, title: 'Sopralluogo', giorno: '2027-01-14', ora: '22:00', giorno_fine: '2027-01-15', ora_fine: '01:00' });
        expect(chiaveDellaRiga(spostata)).toBe('1-2027-01-14-22:00');
        expect(momentoDellaRiga(spostata)).toEqual({ inizio: '2027-01-14T22:00', fine: '2027-01-15T01:00' });
    });
});

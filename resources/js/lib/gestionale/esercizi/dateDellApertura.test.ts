// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le date del nuovo esercizio nel passo «Le date» dell'apertura (decisione 1091): proposte dal giorno dopo la fine dell'esercizio in corso per dodici mesi,
 * modificabili. Un avviso che non ferma quando il periodo non è di dodici mesi o lascia giorni senza esercizio dopo la fine del precedente; un motivo che
 * ferma «Avanti» quando mancano le date, l'ultimo giorno viene prima del primo o il nuovo comincerebbe prima che finisca il precedente (decisione 858: le
 * sovrapposizioni si rifiutano). Il caso: Via Roma 12, il 2026 finisce il 31/12/2026.
 */
import { describe, expect, test } from 'vitest';
import { avvisoDelBuco, durataDelPeriodo, controlloDelleDate, esempioDiDieciMesi, etichettaDelPeriodo } from './dateDellApertura';

const FINE_2026 = '2026-12-31';

describe('l\'etichetta del periodo', () => {
    test('l\'anno, o i due anni di un periodo a cavallo, come il server (prossimoDopo)', () => {
        expect(etichettaDelPeriodo('2027-01-01', '2027-12-31')).toBe('2027');
        expect(etichettaDelPeriodo('2027-11-01', '2028-10-31')).toBe('2027/2028');
        expect(etichettaDelPeriodo('', '2027-12-31')).toBe('');
    });
});

describe('la durata del periodo', () => {
    test('dodici mesi, dieci mesi, mesi e giorni, giorni', () => {
        expect(durataDelPeriodo('2027-01-01', '2027-12-31')).toEqual({ mesi: 12, giorni: 0 });
        expect(durataDelPeriodo('2027-01-01', '2027-10-31')).toEqual({ mesi: 10, giorni: 0 });
        expect(durataDelPeriodo('2027-01-01', '2027-10-20')).toEqual({ mesi: 9, giorni: 20 });
        expect(durataDelPeriodo('2027-01-01', '2027-01-20')).toEqual({ mesi: 0, giorni: 20 });
        expect(durataDelPeriodo('2027-11-01', '2028-10-31')).toEqual({ mesi: 12, giorni: 0 });
    });

    test('un periodo che comincia il 31 conta il mese corto alla fine del mese (febbraio)', () => {
        expect(durataDelPeriodo('2027-01-31', '2027-02-27')).toEqual({ mesi: 1, giorni: 0 });
    });

    test('date vuote o al prima di dal: nessuna durata', () => {
        expect(durataDelPeriodo('', '2027-12-31')).toBeNull();
        expect(durataDelPeriodo('2027-12-31', '2027-01-01')).toBeNull();
    });
});

describe('il controllo delle date del nuovo esercizio', () => {
    test('la proposta di dodici mesi dal giorno dopo: niente avvisi, «Avanti» acceso', () => {
        expect(controlloDelleDate(FINE_2026, '2027-01-01', '2027-12-31')).toEqual({ ferma: null, avvisi: [] });
    });

    test('dieci mesi: l\'avviso della bozza, che non ferma', () => {
        const c = controlloDelleDate(FINE_2026, '2027-01-01', '2027-10-31');
        expect(c.ferma).toBeNull();
        expect(c.avvisi).toEqual(['Il 2027 dura 10 mesi invece di dodici: va bene se il condominio cambia periodo. Non ti ferma.']);
    });

    test('mesi e giorni, e più di dodici mesi', () => {
        expect(controlloDelleDate(FINE_2026, '2027-01-01', '2027-10-20').avvisi[0]).toBe(
            'Il 2027 dura 9 mesi e 20 giorni invece di dodici mesi: va bene se il condominio cambia periodo. Non ti ferma.');
        expect(controlloDelleDate(FINE_2026, '2027-01-01', '2028-02-29').avvisi[0]).toBe(
            'Il 2027/2028 dura 14 mesi invece di dodici: va bene se il condominio cambia periodo. Non ti ferma.');
        expect(controlloDelleDate(FINE_2026, '2027-01-01', '2027-01-01').avvisi[0]).toBe(
            'Il 2027 dura 1 giorno invece di dodici mesi: va bene se il condominio cambia periodo. Non ti ferma.');
    });

    test('un buco dopo la fine del 2026: i giorni senza esercizio, e dove va una registrazione di quei giorni', () => {
        const c = controlloDelleDate(FINE_2026, '2027-01-15', '2028-01-14');
        expect(c.ferma).toBeNull();
        expect(c.avvisi).toEqual([
            'Dal 01/01/2027 al 14/01/2027 non c\'è un esercizio: una registrazione di quei giorni va nel 2027/2028, al 15/01/2027. Non ti ferma.',
        ]);
    });

    test('un giorno solo di buco, con il periodo corto: i due avvisi', () => {
        expect(controlloDelleDate(FINE_2026, '2027-01-02', '2027-12-31').avvisi).toEqual([
            'Il 2027 dura 11 mesi e 30 giorni invece di dodici mesi: va bene se il condominio cambia periodo. Non ti ferma.',
            'Il 01/01/2027 non c\'è un esercizio: una registrazione di quel giorno va nel 2027, al 02/01/2027. Non ti ferma.',
        ]);
    });

    test('ferma: le date mancano, l\'ultimo giorno viene prima del primo, il nuovo comincia prima della fine del 2026', () => {
        expect(controlloDelleDate(FINE_2026, '', '2027-12-31').ferma).toBe('Scrivi il primo e l\'ultimo giorno del nuovo esercizio.');
        expect(controlloDelleDate(FINE_2026, '2027-12-31', '2027-01-01').ferma).toBe('L\'ultimo giorno (01/01/2027) viene prima del primo (31/12/2027).');
        expect(controlloDelleDate(FINE_2026, '2026-12-15', '2027-12-14').ferma).toBe(
            'Il nuovo esercizio comincerebbe il 15/12/2026, prima che finisca il 2026 (31/12/2026): i due si sovrapporrebbero. Comincia dal 01/01/2027 in poi.');
    });

    test('il nome dell\'uscente nella frase viene dal suo periodo', () => {
        expect(controlloDelleDate('2027-10-31', '2027-10-15', '2028-10-14', '2026-11-01').ferma).toBe(
            'Il nuovo esercizio comincerebbe il 15/10/2027, prima che finisca il 2026/2027 (31/10/2027): i due si sovrapporrebbero. Comincia dal 01/11/2027 in poi.');
    });
});

describe('il buco che dice il server (decisione 1150)', () => {
    test('con un esercizio che c\'è già dal 01/03/2027: i giorni senza esercizio, dove vanno, e che le date si correggono dopo', () => {
        expect(avvisoDelBuco({ dal: '2027-01-01', al: '2027-02-28' }, '2027')).toBe(
            'Dal 01/01/2027 al 28/02/2027 nessun esercizio: le registrazioni di quei giorni vanno nel 2027 al 01/03/2027. Le date si correggono dopo l\'apertura.');
    });

    test('un giorno solo', () => {
        expect(avvisoDelBuco({ dal: '2027-01-01', al: '2027-01-01' }, '2027')).toBe(
            'Il 01/01/2027 nessun esercizio: le registrazioni di quel giorno vanno nel 2027 al 02/01/2027. Le date si correggono dopo l\'apertura.');
    });

    test('quando il buco lo dice il server, il controllo delle date non lo ripete; la durata sì', () => {
        expect(controlloDelleDate(FINE_2026, '2027-03-01', '2027-12-31', null, { conIlBuco: false }).avvisi).toEqual([
            'Il 2027 dura 10 mesi invece di dodici: va bene se il condominio cambia periodo. Non ti ferma.',
        ]);
    });
});

describe('l\'esempio della «i» accanto ad «Al»: dieci mesi dal primo giorno del modulo', () => {
    test('anno solare, anno a cavallo, fine di un mese corto; null senza data', () => {
        expect(esempioDiDieciMesi('2027-01-01')).toEqual({ fine: '2027-10-31', prossimo: '2027-11-01' });
        expect(esempioDiDieciMesi('2026-07-01')).toEqual({ fine: '2027-04-30', prossimo: '2027-05-01' });
        expect(esempioDiDieciMesi('2026-05-01')).toEqual({ fine: '2027-02-28', prossimo: '2027-03-01' });
        expect(durataDelPeriodo('2026-07-01', esempioDiDieciMesi('2026-07-01')!.fine)).toEqual({ mesi: 10, giorni: 0 });
        expect(esempioDiDieciMesi('')).toBeNull();
        expect(esempioDiDieciMesi(null)).toBeNull();
    });
});

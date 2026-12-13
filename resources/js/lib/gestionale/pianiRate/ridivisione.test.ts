// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { describe, expect, it } from 'vitest';
import { condominiCambiano, differenza, fraseDelTotale, fraseDelleCifre, pulsante, sottotitolo, titoloDelRiquadro, type Ridivisione } from './ridivisione';

const euro = (c: number) => `€ ${(c / 100).toFixed(2).replace('.', ',')}`;

/** Il caso della Coda 1009: «Manutenzione» € 1000,00, Ascensorino € 600,00 e Cancello € 400,00 nel 2025; € 500,00 e € 500,00 nel preventivo 2026. */
const caso: Ridivisione = {
    piano_id: 1383, piano: 'Rate 2026',
    attuale: { id: 1, nome: 'Esercizio 2025', anno: '2025', terminato: true }, nuovo: { id: 2, nome: 'Esercizio 2026', anno: '2026' }, rate: 4,
    capitoli: [{ id: 9, nome: 'Manutenzione', importo: 100000, sottovoci: [
        { id: 10, nome: 'Ascensorino', tabelle: 'Proprietà', oggi: 60000, dopo: 50000 }, { id: 11, nome: 'Cancello', tabelle: 'Scale', oggi: 40000, dopo: 50000 } ] }],
    persone: [{ id: 1, nome: 'Mario Rossi', oggi: 44000, dopo: 40000, per_rata: 10000 }, { id: 2, nome: 'Giulia Verdi', oggi: 56000, dopo: 60000, per_rata: 15000 }],
    totale_oggi: 100000, totale_dopo: 100000, totale_uguale: true, impronta: 'a1b2',
};

describe('ridivisione — le frasi del riquadro e della finestra', () => {
    it('il titolo dice l\'anno delle rate e il capitolo diviso con il preventivo vecchio', () => {
        expect(titoloDelRiquadro(caso)).toBe('Le rate sono tutte nel 2026, ma «Manutenzione» è divisa con il preventivo 2025');
    });

    it('con più capitoli il titolo li conta', () => {
        expect(titoloDelRiquadro({ ...caso, capitoli: [caso.capitoli[0], { ...caso.capitoli[0], id: 12 }] })).toContain('2 capitoli sono divisi');
    });

    it('la riga grigia dice le cifre di oggi e quelle del preventivo nuovo', () => {
        expect(fraseDelleCifre(caso, euro).replace(/\s/g, ' ')).toBe(
            'All\'apertura del 2026 il piano è rimasto nel 2025: divide € 1000,00 fra Ascensorino € 600,00 e Cancello € 400,00. Nel preventivo 2026 sono € 500,00 e € 500,00.');
    });

    it('il sottotitolo e il pulsante dicono dove va il piano', () => {
        expect(sottotitolo(caso)).toBe('Il piano passa nell\'«Esercizio 2026» e le sue 4 rate si ricalcolano con gli importi del preventivo 2026.');
        expect(pulsante(caso)).toBe('Ridividi e porta nel 2026');
    });

    it('la differenza ha il segno, e lo zero non ce l\'ha', () => {
        expect(differenza(-4000, euro).replace(/\s/g, ' ')).toBe('−€ 40,00');
        expect(differenza(4000, euro).replace(/\s/g, ' ')).toBe('+€ 40,00');
        expect(differenza(0, euro).replace(/\s/g, ' ')).toBe('€ 0,00');
    });

    it('il totale non cambia, e il piede conta i condòmini', () => {
        expect(fraseDelTotale(caso, euro).replace(/\s/g, ' ')).toBe('Il totale del piano non cambia: € 1000,00. Si può fare finché nessuna rata è emessa e non ci sono incassi.');
        expect(fraseDelTotale({ ...caso, totale_dopo: 90000, totale_uguale: false }, euro).replace(/\s/g, ' ')).toContain('passa da € 1000,00 a € 900,00');
        expect(condominiCambiano(caso)).toBe('2 condòmini cambiano');
        expect(condominiCambiano({ ...caso, persone: [caso.persone[0]] })).toBe('1 condòmino cambia');
    });
});

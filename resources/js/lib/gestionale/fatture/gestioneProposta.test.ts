// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { describe, expect, it } from 'vitest';
import { fraseSceltaGestione, gestioneProposta, inizioPerLaPregressa } from './gestioneProposta';

/** Via Roma: la gestione fatta con il condominio e quella dell'anno a cavallo, tutte e due nell'esercizio 2026 (id 41). */
const ORDINARIA_2026 = { id: 35, nome: 'Gestione ordinaria', tipo: 'ordinaria', esercizio_ids: [41], data_inizio: '2026-01-01', data_fine: '2026-12-31' };
const ORDINARIA_2025_26 = { id: 36, nome: 'Ordinaria 2025/26', tipo: 'ordinaria', esercizio_ids: [41], data_inizio: '2025-11-01', data_fine: '2026-10-31' };

describe('gestioneProposta: la gestione che la fattura propone', () => {
    it('con una sola ordinaria nell\'esercizio propone lei, qualunque sia la data', () => {
        expect(gestioneProposta([ORDINARIA_2026], 41, '2025-06-01').id).toBe(35);
    });

    it('guarda solo le gestioni dell\'esercizio scelto, non la prima del condominio', () => {
        const del2027 = { id: 37, nome: 'Ordinaria 2027', tipo: 'ordinaria', esercizio_ids: [42] };
        expect(gestioneProposta([ORDINARIA_2026, del2027], 42, '2027-03-10').id).toBe(37);
    });

    it('con due ordinarie propone quella che contiene la data del documento', () => {
        expect(gestioneProposta([ORDINARIA_2026, ORDINARIA_2025_26], 41, '2025-11-15').id).toBe(36);
        expect(gestioneProposta([ORDINARIA_2026, ORDINARIA_2025_26], 41, '2026-12-10').id).toBe(35);
    });

    it('con la data dentro tutte e due non propone niente e chiede di scegliere', () => {
        const p = gestioneProposta([ORDINARIA_2026, ORDINARIA_2025_26], 41, '2026-03-10');
        expect(p.id).toBeNull();
        expect(fraseSceltaGestione(p)).toBe('Scegli la gestione: ce ne sono due ordinarie in questo esercizio.');
    });

    it('con la data fuori da tutte e due, o con gestioni senza date, non propone niente', () => {
        expect(gestioneProposta([ORDINARIA_2026, ORDINARIA_2025_26], 41, '2025-05-01').id).toBeNull();
        const senzaDate = [{ id: 35, tipo: 'ordinaria', esercizio_ids: [41] }, { id: 36, tipo: 'ordinaria', esercizio_ids: [41] }];
        expect(gestioneProposta(senzaDate, 41, '2026-03-10').id).toBeNull();
    });

    it('la straordinaria accanto all\'ordinaria non conta: si propone l\'ordinaria', () => {
        const straordinaria = { id: 40, tipo: 'straordinaria', esercizio_ids: [41], data_inizio: '2026-01-01', data_fine: '2026-12-31' };
        expect(gestioneProposta([straordinaria, ORDINARIA_2026], 41, '2026-03-10').id).toBe(35);
    });

    it('senza esercizio niente; senza ordinarie la gestione dell\'esercizio se è una sola', () => {
        expect(gestioneProposta([ORDINARIA_2026], null, '2026-03-10').id).toBeNull();
        const straordinaria = { id: 40, tipo: 'straordinaria', esercizio_ids: [41] };
        expect(gestioneProposta([straordinaria], 41, '2026-03-10').id).toBe(40);
        expect(gestioneProposta([straordinaria, { ...straordinaria, id: 41 }], 41, '2026-03-10').id).toBeNull();
    });

    it('la frase non c\'è quando la proposta c\'è', () => {
        expect(fraseSceltaGestione(gestioneProposta([ORDINARIA_2026], 41, '2026-03-10'))).toBeNull();
    });
});

describe('inizioPerLaPregressa: da quando la fattura è una spesa della gestione', () => {
    it('è l\'inizio della gestione scelta', () => {
        expect(inizioPerLaPregressa(ORDINARIA_2025_26, '2026-01-01')).toBe('2025-11-01');
    });

    it('senza la data della gestione (dati vecchi) vale l\'inizio dell\'esercizio', () => {
        expect(inizioPerLaPregressa({ id: 35, tipo: 'ordinaria' }, '2026-01-01 00:00:00')).toBe('2026-01-01');
    });

    it('senza gestione scelta nessuna data: la spunta non si mette da sola', () => {
        expect(inizioPerLaPregressa(null, '2026-01-01')).toBeNull();
    });
});

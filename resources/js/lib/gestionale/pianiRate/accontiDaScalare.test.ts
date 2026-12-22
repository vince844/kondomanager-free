// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { describe, expect, test } from 'vitest';
import { fraseDiTesta, fraseSenzaLoScalo, spuntateDiSerie, totaleScalato, type PersonaConAcconto } from './accontiDaScalare';

const euro = (c: number) => `€ ${(c / 100).toFixed(2).replace('.', ',')}`;
const persona = (id: number, acconto: number, scalato: number): PersonaConAcconto => ({
    anagrafica_id: id, nome: `P${id}`, acconto, acconto_formattato: euro(acconto), data: '2027-04-20', data_formattata: '20/04/2027', chiede: 30000, chiede_formattato: euro(30000),
    scalato, resta: 30000 - scalato, resta_formattato: euro(30000 - scalato), rate: [1], pagato: 0, rata_dopo: true,
});

describe('lo scalo dell\'acconto nella finestra dell\'emissione', () => {
    test('la frase di testa, al singolare e al plurale', () => {
        expect(fraseDiTesta([persona(1, 20000, 20000)], euro)).toBe('1 persona ha un acconto, € 200,00 in tutto: lo scalo dalle sue rate?');
        expect(fraseDiTesta([persona(1, 20000, 20000), persona(2, 25000, 25000)], euro)).toBe('2 persone hanno un acconto, € 450,00 in tutto: lo scalo dalle loro rate?');
    });

    test('le caselle sono tutte spuntate di serie', () => {
        expect(spuntateDiSerie([persona(1, 100, 100), persona(2, 200, 200)])).toEqual([1, 2]);
    });

    test('il totale scalato conta solo le caselle spuntate, e per la rata più piccola dell\'acconto solo quanto chiede', () => {
        const p = [persona(1, 20000, 20000), persona(2, 50000, 30000)];
        expect(totaleScalato(p, [1, 2])).toBe(50000);
        expect(totaleScalato(p, [2])).toBe(30000);
        expect(totaleScalato(p, [])).toBe(0);
    });
});

describe('la frase sotto la casella tolta (Coda 1193, decisione 1603 (2))', () => {
    // Rossi: acconto di € 100,00; la 3ª gli chiede € 250,00 e la 4ª altri € 250,00.
    const rossi = (rate: number[], chiede: number, rataDopo: boolean, pagato = 0): PersonaConAcconto => ({
        ...persona(7, 10000, 10000), nome: 'Mario Rossi', chiede, chiede_formattato: euro(chiede), rate, pagato, rata_dopo: rataDopo,
    });
    const scadenziario = 'Se lo scadenziario «Solo quanto resta» che hai dato toglieva l\'acconto';

    test('una rata: «La 3ª di Mario Rossi resta € 250,00», il «se» sul contenuto dello scadenziario e l\'acconto per la prossima rata', () => {
        expect(fraseSenzaLoScalo(rossi([3], 25000, true))).toBe(`La 3ª di Mario Rossi resta € 250,00. ${scadenziario} da questa rata, quella cifra non vale più. `
            + 'L\'acconto resta per la sua prossima rata.');
    });

    test('più rate: la cifra in tutto, e «queste rate», «quelle cifre»', () => {
        expect(fraseSenzaLoScalo(rossi([3, 4], 50000, true))).toBe(`La 3ª e la 4ª di Mario Rossi restano € 500,00 in tutto. ${scadenziario} da queste rate, quelle cifre non valgono più. `
            + 'L\'acconto resta per la sua prossima rata.');
        expect(fraseSenzaLoScalo(rossi([2, 3, 4], 75000, true))).toContain('La 2ª, la 3ª e la 4ª di Mario Rossi restano € 750,00 in tutto.');
    });

    test('nessuna rata dopo: l\'acconto resta a suo credito, e la frase non promette una rata', () => {
        expect(fraseSenzaLoScalo(rossi([4], 25000, false))).toBe(`La 4ª di Mario Rossi resta € 250,00. ${scadenziario} da questa rata, quella cifra non vale più. `
            + 'L\'acconto resta a suo credito: non c\'è un\'altra rata da emettere da cui toglierlo.');
    });

    test('una rata già pagata in parte «chiede ancora», non «resta»', () => {
        expect(fraseSenzaLoScalo(rossi([3], 20000, true, 5000))).toBe(`La 3ª di Mario Rossi chiede ancora € 200,00. ${scadenziario} da questa rata, quella cifra non vale più. `
            + 'L\'acconto resta per la sua prossima rata.');
        expect(fraseSenzaLoScalo(rossi([3, 4], 45000, true, 5000))).toContain('La 3ª e la 4ª di Mario Rossi chiedono ancora € 450,00 in tutto.');
    });

    test('non dice da quale rata la stampa toglieva l\'acconto, né «già», né «avete»', () => {
        const f = fraseSenzaLoScalo(rossi([3, 4], 50000, true));
        expect(f).not.toContain('già');
        expect(f).not.toContain('avete');
        expect(f).not.toContain('dalla 3ª rata');
    });
});

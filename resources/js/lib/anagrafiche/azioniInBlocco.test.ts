// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { describe, expect, test } from 'vitest';
import { anteprimaAggiungi, anteprimaTogli, elencoNomi, opzioniAggiungi, opzioniTogli, type PersonaScelta } from './azioniInBlocco';

const VERDI = { id: 1, nome: 'Condominio Verdi' };
const ROSSI = { id: 2, nome: 'Condominio Rossi' };

const anna: PersonaScelta = { id: 10, nome: 'Anna Bassi', condomini: [VERDI] };
const bruno: PersonaScelta = { id: 11, nome: 'Bruno Conti', condomini: [VERDI, ROSSI] };
const carla: PersonaScelta = { id: 12, nome: 'Carla Dini', condomini: [] };

describe('elenco dei nomi, come il messaggio del server', () => {
    test('uno, due, quattro, cinque', () => {
        expect(elencoNomi(['A'])).toBe('A');
        expect(elencoNomi(['A', 'B'])).toBe('A e B');
        expect(elencoNomi(['A', 'B', 'C', 'D'])).toBe('A, B, C e D');
        expect(elencoNomi(['A', 'B', 'C', 'D', 'E'])).toBe('A, B, C e altre 2');
    });
});

describe('Aggiungi a un condominio', () => {
    test('entra chi non c’è, chi c’è resta com’è', () => {
        const a = anteprimaAggiungi([anna, bruno, carla], ROSSI.id);
        expect(a.entrano.map((p) => p.nome)).toEqual(['Anna Bassi', 'Carla Dini']);
        expect(a.gia.map((p) => p.nome)).toEqual(['Bruno Conti']);
    });

    test('la nota a destra dice quante ci sono già', () => {
        const opzioni = opzioniAggiungi([anna, bruno, carla], [VERDI, ROSSI, { id: 3, nome: 'Nuovo' }]);
        expect(opzioni.map((o) => o.nota)).toEqual(['ci sono già 2', "c'è già 1", undefined]);
        expect(opzioniAggiungi([anna, bruno], [VERDI])[0].nota).toBe('ci sono già tutte');
    });
});

describe('Togli da un condominio', () => {
    test('esce chi lì non ha unità, resta chi le ha, non c’entra chi non è lì', () => {
        const t = anteprimaTogli([anna, bruno, carla], VERDI.id, [
            { anagrafica_id: 11, condominio_id: VERDI.id },
            { anagrafica_id: 10, condominio_id: ROSSI.id },
        ]);
        expect(t.escono.map((p) => p.nome)).toEqual(['Anna Bassi']);
        expect(t.restano.map((p) => p.nome)).toEqual(['Bruno Conti']);
        expect(t.fuori.map((p) => p.nome)).toEqual(['Carla Dini']);
    });

    test('Coda 1125: resta anche chi lì ha ancora quote o saldi, e conta una volta sola chi ha anche unità', () => {
        const t = anteprimaTogli(
            [anna, bruno, carla],
            VERDI.id,
            [{ anagrafica_id: 11, condominio_id: VERDI.id }],
            [
                { anagrafica_id: 10, condominio_id: VERDI.id },
                { anagrafica_id: 11, condominio_id: VERDI.id },
                { anagrafica_id: 12, condominio_id: VERDI.id },
            ],
        );
        expect(t.escono).toEqual([]);
        expect(t.restano.map((p) => p.nome)).toEqual(['Bruno Conti']);
        expect(t.conDati.map((p) => p.nome)).toEqual(['Anna Bassi']);
        expect(t.fuori.map((p) => p.nome)).toEqual(['Carla Dini']);
    });

    test('Coda 1125: le quote o i saldi in un altro condominio non tengono nessuno qui', () => {
        const t = anteprimaTogli([anna, bruno], VERDI.id, [], [{ anagrafica_id: 10, condominio_id: ROSSI.id }]);
        expect(t.escono.map((p) => p.nome)).toEqual(['Anna Bassi', 'Bruno Conti']);
        expect(t.conDati).toEqual([]);
    });

    test('il menu ha solo i condomini delle persone scelte, per nome, con quante su quante', () => {
        expect(opzioniTogli([anna, bruno, carla])).toEqual([
            { value: '2', label: 'Condominio Rossi', nota: '1 di 3' },
            { value: '1', label: 'Condominio Verdi', nota: '2 di 3' },
        ]);
    });
});

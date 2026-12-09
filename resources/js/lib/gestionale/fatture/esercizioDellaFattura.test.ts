// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'esercizio che la pagina della fattura propone dalla data (decisione 1097): fra gli scrivibili, l'in corso e il terminato, quello che contiene la data
 * del documento, o la fine del «Costo maturato» se c'è un periodo. Via Roma con l'anno a cavallo: «Esercizio 2025/2026» terminato (01/11/2025–31/10/2026),
 * «Esercizio 2026/2027» in corso (01/11/2026–31/10/2027), «Esercizio 2024/2025» approvato.
 *
 * Cosa resta scoperto: il giorno che il server dà alla scrittura nell'esercizio scelto (`FatturaPassivaService::giornoNelGiornale`, provato dal server).
 */
import { describe, expect, test } from 'vitest';
import { dataCheDecide, esercizioDellaData, rigaDellEsercizio } from './esercizioDellaFattura';

const APPROVATO = { id: 50, nome: 'Esercizio 2024/2025', stato: 'approvato', data_inizio: '2024-11-01', data_fine: '2025-10-31' };
const TERMINATO = { id: 51, nome: 'Esercizio 2025/2026', stato: 'terminato', data_inizio: '2025-11-01T00:00:00.000000Z', data_fine: '2026-10-31T00:00:00.000000Z' };
const IN_CORSO = { id: 52, nome: 'Esercizio 2026/2027', stato: 'aperto', data_inizio: '2026-11-01T00:00:00.000000Z', data_fine: '2027-10-31T00:00:00.000000Z' };
const TUTTI = [APPROVATO, TERMINATO, IN_CORSO];

describe('la data che decide', () => {
    test('senza «Costo maturato», la data del documento', () => {
        expect(dataCheDecide('2026-10-20', '', '')).toEqual({ data: '2026-10-20', daMaturato: false });
    });

    test('con il periodo del «Costo maturato», la sua fine', () => {
        expect(dataCheDecide('2026-11-05', '2026-10-01', '2026-10-31')).toEqual({ data: '2026-10-31', daMaturato: true });
    });

    test('un giorno solo (delibera, lavori ordinati) non è un periodo: decide la data del documento', () => {
        expect(dataCheDecide('2026-11-05', '2026-10-15', '2026-10-15')).toEqual({ data: '2026-11-05', daMaturato: false });
    });

    test('il periodo a metà, senza la fine: la data del documento; senza data, niente', () => {
        expect(dataCheDecide('2026-11-05', '2026-10-01', '')).toEqual({ data: '2026-11-05', daMaturato: false });
        expect(dataCheDecide('', '', '')).toBeNull();
        expect(dataCheDecide(null, null, null)).toBeNull();
    });
});

describe('l\'esercizio della data, fra gli scrivibili', () => {
    test('il 20/10/2026 è del terminato, il 01/11/2026 dell\'in corso: gli estremi contano', () => {
        expect(esercizioDellaData(TUTTI, '2026-10-20')?.id).toBe(51);
        expect(esercizioDellaData(TUTTI, '2026-10-31')?.id).toBe(51);
        expect(esercizioDellaData(TUTTI, '2026-11-01')?.id).toBe(52);
        expect(esercizioDellaData(TUTTI, '2027-10-31')?.id).toBe(52);
    });

    test('una data dell\'approvato, dopo l\'in corso o senza esercizio: nessuno', () => {
        expect(esercizioDellaData(TUTTI, '2025-03-10')).toBeNull();
        expect(esercizioDellaData(TUTTI, '2027-11-01')).toBeNull();
        expect(esercizioDellaData(TUTTI, '2020-01-01')).toBeNull();
        expect(esercizioDellaData(TUTTI, null)).toBeNull();
    });

    test('un esercizio senza le date non si propone', () => {
        expect(esercizioDellaData([{ id: 52, nome: 'Esercizio 2026/2027', stato: 'aperto' }], '2026-11-10')).toBeNull();
    });
});

describe('la riga vicino alla data', () => {
    const base = { esercizi: TUTTI, competenzaDal: '', competenzaAl: '', notaDiCredito: false, spostabile: true };

    test('la data del terminato e la fattura lì: va lì, e si può mettere nell\'in corso', () => {
        const r = rigaDellEsercizio({ ...base, esercizioId: 51, dataDocumento: '2026-10-20' })!;
        expect(r.frase).toBe('La data è dell\'«Esercizio 2025/2026», terminato: la fattura va lì.');
        expect(r.verso?.id).toBe(52);
        expect(r.pulsante).toBe('Mettila nell\'«Esercizio 2026/2027»');
    });

    test('e viceversa: la data dell\'in corso, la fattura lì, si può mettere nel terminato', () => {
        const r = rigaDellEsercizio({ ...base, esercizioId: 52, dataDocumento: '2026-11-05' })!;
        expect(r.frase).toBe('La data è dell\'«Esercizio 2026/2027», in corso: la fattura va lì.');
        expect(r.pulsante).toBe('Mettila nell\'«Esercizio 2025/2026»');
    });

    test('la fattura messa nell\'altro: la riga lo dice e offre di riportarla', () => {
        const r = rigaDellEsercizio({ ...base, esercizioId: 52, dataDocumento: '2026-10-20' })!;
        expect(r.frase).toBe('La data è dell\'«Esercizio 2025/2026», terminato; la fattura va nell\'«Esercizio 2026/2027», in corso.');
        expect(r.verso?.id).toBe(51);
        expect(r.pulsante).toBe('Mettila nell\'«Esercizio 2025/2026»');
    });

    test('con il «Costo maturato» parla della sua fine', () => {
        const r = rigaDellEsercizio({ ...base, esercizioId: 51, dataDocumento: '2026-11-05', competenzaDal: '2026-10-01', competenzaAl: '2026-10-31' })!;
        expect(r.frase).toBe('Il «Costo maturato» finisce nell\'«Esercizio 2025/2026», terminato: la fattura va lì.');
    });

    test('i nomi come li scrive il server: un nome senza «Esercizio» lo dice', () => {
        const esercizi = [{ ...TERMINATO, nome: '2025/2026' }, { ...IN_CORSO, nome: '2026/2027' }];
        const r = rigaDellEsercizio({ ...base, esercizi, esercizioId: 51, dataDocumento: '2026-10-20' })!;
        expect(r.frase).toBe('La data è dell\'esercizio «2025/2026», terminato: la fattura va lì.');
        expect(r.pulsante).toBe('Mettila nell\'esercizio «2026/2027»');
    });

    test('la nota di credito', () => {
        const r = rigaDellEsercizio({ ...base, notaDiCredito: true, esercizioId: 51, dataDocumento: '2026-10-20' })!;
        expect(r.frase).toBe('La data è dell\'«Esercizio 2025/2026», terminato: la nota di credito va lì.');
    });

    test('una data in nessuno scrivibile, o un solo scrivibile: nessuna riga', () => {
        expect(rigaDellEsercizio({ ...base, esercizioId: 52, dataDocumento: '2025-03-10' })).toBeNull();
        expect(rigaDellEsercizio({ ...base, esercizi: [APPROVATO, IN_CORSO], esercizioId: 52, dataDocumento: '2026-11-05' })).toBeNull();
    });

    test('nella modifica, che non sposta l\'esercizio: la riga solo quando la data è dell\'altro, e senza pulsante', () => {
        const r = rigaDellEsercizio({ ...base, spostabile: false, esercizioId: 52, dataDocumento: '2026-10-20' })!;
        expect(r.frase).toBe('La data è dell\'«Esercizio 2025/2026», terminato; la fattura resta nell\'«Esercizio 2026/2027», in corso: la modifica non cambia l\'esercizio.');
        expect(r.verso).toBeNull();
        expect(r.pulsante).toBeNull();
        expect(rigaDellEsercizio({ ...base, spostabile: false, esercizioId: 52, dataDocumento: '2026-11-05' })).toBeNull();
    });

    test('la modifica di una fattura che non si sposta: il motivo del server dice che cosa fare prima', () => {
        const motivo = 'La fattura è nel piano rate «Pulizie straordinarie»: toglila dal piano, poi spostala.';
        const r = rigaDellEsercizio({ ...base, spostabile: false, motivo, esercizioId: 52, dataDocumento: '2026-10-20' })!;
        expect(r.frase).toBe(`La data è dell'«Esercizio 2025/2026», terminato; la fattura resta nell'«Esercizio 2026/2027», in corso. ${motivo}`);
        expect(r.pulsante).toBeNull();
    });
});

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { describe, expect, test } from 'vitest';
import { cifrePerGestione, dividiInProporzione, gestioneDellIntestazione, gestioneDellaParteInPiu, ripartisciConResti } from './incassoPiuGestioni';

const ORD = { gestione: 1, nome: 'Ordinaria', tipo: 'ordinaria' };
const TETTO = { gestione: 2, nome: 'Tetto', tipo: 'straordinaria' };

describe('cifrePerGestione e l\'intestazione dell\'incasso', () => {
    test('€ 200,00 su € 120,00 e € 80,00: due cifre, l\'ordinaria per prima, intestata all\'ordinaria', () => {
        const cifre = cifrePerGestione([{ ...ORD, centesimi: 12000 }, { ...TETTO, centesimi: 8000 }]);

        expect(cifre.map(c => [c.nome, c.centesimi])).toEqual([['Ordinaria', 12000], ['Tetto', 8000]]);
        expect(gestioneDellIntestazione(cifre)).toBe(1);
    });

    test('le stesse righe in ordine inverso danno lo stesso risultato', () => {
        const cifre = cifrePerGestione([{ ...TETTO, centesimi: 8000 }, { ...ORD, centesimi: 12000 }]);

        expect(cifre.map(c => c.id)).toEqual([1, 2]);
        expect(gestioneDellIntestazione(cifre)).toBe(1);
    });

    test('riceve di più il tetto: l\'incasso è intestato al tetto', () => {
        expect(gestioneDellIntestazione(cifrePerGestione([{ ...ORD, centesimi: 5000 }, { ...TETTO, centesimi: 8000 }]))).toBe(2);
    });

    test('a parità di cifra vince l\'ordinaria, anche se ha l\'id più alto', () => {
        const ordinariaConIdAlto = { gestione: 9, nome: 'Ordinaria', tipo: 'ordinaria' };

        expect(gestioneDellIntestazione(cifrePerGestione([{ ...TETTO, centesimi: 10000 }, { ...ordinariaConIdAlto, centesimi: 10000 }]))).toBe(9);
    });

    test('a parità e senza ordinaria vince l\'id più basso', () => {
        const a = { gestione: 7, nome: 'Tetto', tipo: 'straordinaria' };
        const b = { gestione: 4, nome: 'Scale', tipo: 'straordinaria' };

        expect(gestioneDellIntestazione(cifrePerGestione([{ ...a, centesimi: 100 }, { ...b, centesimi: 100 }]))).toBe(4);
    });

    test('le righe della stessa gestione si sommano; senza gestione o a zero non contano', () => {
        const cifre = cifrePerGestione([
            { ...ORD, centesimi: 3000 }, { ...ORD, centesimi: 2000 }, { gestione: null, nome: '', tipo: null, centesimi: 9999 }, { ...TETTO, centesimi: 0 },
        ]);

        expect(cifre).toEqual([{ id: 1, nome: 'Ordinaria', tipo: 'ordinaria', centesimi: 5000 }]);
        expect(gestioneDellIntestazione([])).toBeNull();
    });
});

describe('la gestione proposta per la parte in più', () => {
    test('l\'ordinaria, se è fra quelle pagate', () => {
        expect(gestioneDellaParteInPiu([{ id: 2, tipo: 'straordinaria' }, { id: 1, tipo: 'ordinaria' }], [1, 2])).toBe(1);
    });

    test('fra più ordinarie, l\'ultima toccata dall\'incasso e non la prima', () => {
        // Ordinaria 2026 (id 1) è l'arretrato, saldato per primo; Ordinaria 2027 (id 5) è toccata per ultima.
        const pagate = [{ id: 1, tipo: 'ordinaria' }, { id: 5, tipo: 'ordinaria' }, { id: 2, tipo: 'straordinaria' }];

        expect(gestioneDellaParteInPiu(pagate, [1, 5])).toBe(5);
        expect(gestioneDellaParteInPiu(pagate, [5, 2, 1])).toBe(1);
        // Fra le ordinarie conta l'ultima toccata, anche se dopo c'è una straordinaria.
        expect(gestioneDellaParteInPiu(pagate, [1, 5, 2])).toBe(5);
    });

    test('senza ordinaria, l\'ultima toccata; se non è più fra le pagate, l\'ultima della fila', () => {
        const pagate = [{ id: 2, tipo: 'straordinaria' }, { id: 3, tipo: 'straordinaria' }];

        expect(gestioneDellaParteInPiu(pagate, [3, 2])).toBe(2);
        expect(gestioneDellaParteInPiu(pagate, [9])).toBe(3);
        expect(gestioneDellaParteInPiu([], [2])).toBeNull();
    });
});

describe('ripartisciConResti', () => {
    test('€ 100,00 su tre uguali: € 33,34, € 33,33, € 33,33', () => {
        expect(ripartisciConResti(10000, [5000, 5000, 5000])).toEqual([3334, 3333, 3333]);
    });

    test('la somma torna sempre, anche con pesi disuguali e importi grandi', () => {
        for (const [totale, pesi] of [[7, [1, 1, 1]], [99999999, [12345678, 7654321, 111]], [1, [3, 3]], [250000000000, [900000000000, 1]]] as Array<[number, number[]]>) {
            const parti = ripartisciConResti(totale, pesi);
            expect(parti.reduce((a, b) => a + b, 0)).toBe(totale);
            // Con meno soldi dei pesi nessuna parte supera il suo peso.
            if (totale < pesi.reduce((a, b) => a + b, 0)) parti.forEach((q, i) => expect(q).toBeLessThanOrEqual(pesi[i]));
        }
    });

    test('senza soldi o senza pesi, zero', () => {
        expect(ripartisciConResti(0, [1, 2])).toEqual([0, 0]);
        expect(ripartisciConResti(100, [0, 0])).toEqual([0, 0]);
    });
});

describe('dividiInProporzione', () => {
    const riga = (chiave: number, residuo: number, scadenza: string | null = '2027-01-31', inTesta = false, posto = 1) => ({ chiave, residuo, scadenza, inTesta, posto });

    test('€ 150,00 su € 120,00 e € 80,00 con la stessa scadenza: € 90,00 e € 60,00', () => {
        const d = dividiInProporzione([riga(1, 12000), riga(2, 8000)], 15000);

        expect(d?.quote).toEqual({ 1: 9000, 2: 6000 });
        expect(d?.gruppo).toEqual([1, 2]);
    });

    test('€ 100,00 su tre rate uguali: € 33,34, € 33,33, € 33,33', () => {
        const d = dividiInProporzione([riga(1, 5000), riga(2, 5000), riga(3, 5000)], 10000);

        expect(Object.values(d!.quote)).toEqual([3334, 3333, 3333]);
    });

    test('con una rata scaduta prima: quella per intera, poi il resto in proporzione', () => {
        const d = dividiInProporzione([riga(1, 4000, '2026-12-31'), riga(2, 12000), riga(3, 8000)], 19000);

        // 40,00 alla prima; restano 150,00 da dividere fra 120,00 e 80,00.
        expect(d?.quote).toEqual({ 1: 4000, 2: 9000, 3: 6000 });
        expect(d?.gruppo).toEqual([2, 3]);
    });

    test('gli interessi e le spese già scaduti si pagano per primi e per intero', () => {
        const d = dividiInProporzione([riga(9, 1000, '2026-12-01', true), riga(1, 12000), riga(2, 8000)], 16000);

        expect(d?.quote).toEqual({ 9: 1000, 1: 9000, 2: 6000 });
        expect(d?.gruppo).toEqual([1, 2]);
    });

    test('se i soldi finiscono dentro gli interessi non c\'è niente da dividere', () => {
        expect(dividiInProporzione([riga(9, 1000, '2026-12-01', true), riga(10, 1000, '2026-12-01', true), riga(1, 12000), riga(2, 8000)], 1500)).toBeNull();
    });

    test('se i soldi bastano, o finiscono su una rata sola, non c\'è niente da dividere', () => {
        expect(dividiInProporzione([riga(1, 12000), riga(2, 8000)], 20000)).toBeNull();
        expect(dividiInProporzione([riga(1, 12000), riga(2, 8000)], 25000)).toBeNull();
        expect(dividiInProporzione([riga(1, 12000, '2026-12-31'), riga(2, 8000)], 15000)).toBeNull();
        expect(dividiInProporzione([riga(1, 12000), riga(2, 8000)], 0)).toBeNull();
    });

    test('scadenze diverse non sono alla pari; senza scadenza nemmeno', () => {
        expect(dividiInProporzione([riga(1, 12000, '2027-01-31'), riga(2, 8000, '2027-02-28')], 15000)).toBeNull();
        expect(dividiInProporzione([riga(1, 12000, null), riga(2, 8000, null)], 15000)).toBeNull();
    });

    test('la rata 0 e una rata emessa con la stessa scadenza non sono alla pari: l\'ordine li tiene distinti', () => {
        expect(dividiInProporzione([riga(1, 12000, '2027-01-31', false, 0), riga(2, 8000)], 15000)).toBeNull();
        expect(dividiInProporzione([riga(1, 12000), riga(2, 8000, '2027-01-31', false, 2)], 15000)).toBeNull();
    });

    test('quando la divisione dà gli stessi numeri della proposta di serie il pulsante non serve', () => {
        // € 0,02 su due rate da € 0,01 e € 0,03? 2 cent: 1 e 1 contro 1 e 1.
        expect(dividiInProporzione([riga(1, 1), riga(2, 1)], 1)).toBeNull();
    });

    test('nessuna quota supera il suo residuo e la somma torna al centesimo', () => {
        const righe = [riga(1, 3333), riga(2, 3333), riga(3, 3334), riga(4, 1)];
        for (let v = 1; v < 10000; v += 137) {
            const d = dividiInProporzione(righe, v);
            if (d === null) continue;
            expect(Object.values(d.quote).reduce((a, b) => a + b, 0)).toBe(v);
            righe.forEach(r => expect(d.quote[r.chiave] ?? 0).toBeLessThanOrEqual(r.residuo));
        }
    });
});

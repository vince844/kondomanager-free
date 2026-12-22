// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { describe, expect, test } from 'vitest';
import { casseDiverse, movimentiDelSalvataggio, type CassaDellaVoce } from './giaVersatoInCassa';

const etrusca = (o: Partial<CassaDellaVoce> = {}): CassaDellaVoce => ({ cassa_id: 9, nome: 'Banca Etrusca', saldo_cents: 507372, accreditato: 186327, dichiarato: 186327, altri: 0, ...o });
const CASSE = [{ id: 9, nome: 'Banca Etrusca', saldo_cents: 507372 }, { id: 4, nome: 'Libretto', saldo_cents: 1000 }];

describe('che cosa fa «Salva» alla cassa (Coda 1234)', () => {
    test('correggere € 1.863,27 in € 1.683,27: scende di € 180,00, da € 5.073,72 a € 4.893,72', () => {
        expect(movimentiDelSalvataggio([etrusca()], CASSE, 9, 168327)).toEqual([{ cassa_id: 9, nome: 'Banca Etrusca', da: 507372, a: 489372, movimento: -18000 }]);
    });

    test('senza cambiare gli importi non si muove niente', () => {
        expect(movimentiDelSalvataggio([etrusca()], CASSE, 9, 186327)).toEqual([]);
    });

    test('le righe degli altri esercizi restano: € 2.000,00 del 2026, e € 500,00 del 2027 che entrano adesso', () => {
        expect(movimentiDelSalvataggio([etrusca({ accreditato: 200000, dichiarato: 200000, altri: 200000 })], CASSE, 9, 50000)[0].movimento).toBe(50000);
        // Il 2027 in un'altra cassa: la prima non si muove.
        expect(movimentiDelSalvataggio([etrusca({ accreditato: 200000, dichiarato: 200000, altri: 200000 })], CASSE, 4, 50000))
            .toEqual([{ cassa_id: 4, nome: 'Libretto', da: 1000, a: 51000, movimento: 50000 }]);
    });

    test('una cassa già sbagliata: quanto ha di più o di meno, e «Salva» la rimette a posto', () => {
        const doppia = etrusca({ saldo_cents: 675699, accreditato: 354654, dichiarato: 168327 });
        expect(casseDiverse([doppia, etrusca()]).map((c) => c.di_piu)).toEqual([186327]);
        expect(movimentiDelSalvataggio([doppia], CASSE, 9, 168327)[0]).toMatchObject({ a: 489372, movimento: -186327 });
        expect(casseDiverse([etrusca({ accreditato: 0 })])[0].di_piu).toBe(-186327);
    });

    test('con un\'altra risposta («già spesi come acconto») le righe della pagina non contano per la cassa', () => {
        expect(movimentiDelSalvataggio([etrusca()], CASSE, null, 186327)[0].movimento).toBe(-186327);
    });
});

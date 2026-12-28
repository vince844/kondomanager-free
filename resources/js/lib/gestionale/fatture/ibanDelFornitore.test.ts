// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { describe, expect, it } from 'vitest';
import { ibanDopoIlCambio } from './ibanDelFornitore';

const AURORA = 'IT60X0542811101000000123456';
const DAL_FILE = 'IT43X0100003245100000000001';

describe('l\'IBAN della fattura quando cambia il fornitore (Coda 1308)', () => {
    it('il fornitore nuovo ha un IBAN: vale il suo', () => {
        expect(ibanDopoIlCambio(AURORA, DAL_FILE, AURORA)).toBe(DAL_FILE);
    });

    it('il fornitore nuovo non ne ha: il campo con l\'IBAN dell\'anagrafica di prima si svuota, anche scritto con gli spazi', () => {
        expect(ibanDopoIlCambio(AURORA, null, AURORA)).toBe('');
        expect(ibanDopoIlCambio('it60 x054 2811 1010 0000 0123 456', undefined, AURORA)).toBe('');
    });

    it('un IBAN che non viene dall\'anagrafica di prima resta: letto dal file, scritto a mano, o senza un fornitore prima', () => {
        expect(ibanDopoIlCambio(DAL_FILE, '', AURORA)).toBe(DAL_FILE);
        expect(ibanDopoIlCambio(DAL_FILE, null, '')).toBe(DAL_FILE);
        expect(ibanDopoIlCambio('', null, null)).toBe('');
    });
});

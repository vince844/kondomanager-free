// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/** Alla modifica di un fornitore si arriva da più pagine: il pulsante in alto torna lì e ne dice il nome (Coda 1070). */
import { describe, expect, test } from 'vitest';
import { ritornoDallaModifica } from './ritornoDallaModifica';

const ELENCO = 'http://localhost/admin/fornitori';

describe('Il ritorno dalla modifica di un fornitore', () => {
    test.each([
        ['http://localhost/admin/fornitori?page=2', 'Fornitori'],
        ['http://localhost/admin/fornitori/7', 'Scheda del fornitore'],
        ['http://localhost/gestionale/3/esercizi/4/fatture', 'Fatture'],
        ['http://localhost/gestionale/3/esercizi/4/fatture/12', 'Fattura'],
        ['http://localhost/una/pagina/qualunque', 'Indietro'],
    ])('da %s il pulsante dice «%s» e torna lì', (prima, nome) => {
        expect(ritornoDallaModifica(prima, ELENCO)).toEqual({ url: prima, nome });
    });

    test.each([[null], [''], ['http://localhost/admin/fornitori/7/edit']])('senza una pagina di prima, o dalla modifica stessa (%s), porta all\'elenco', (prima) => {
        expect(ritornoDallaModifica(prima as string | null, ELENCO)).toEqual({ url: ELENCO, nome: 'Fornitori' });
    });
});

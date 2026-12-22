// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/** Coda 1247: il pulsante dello storico conta anche i passaggi annullati. Non copre le due pagine che lo usano. */

import { describe, expect, test } from 'vitest';
import { conteggioStorico } from './conteggioStorico';

describe('conteggioStorico', () => {
    test.each([
        [{ passaggi: 0 }, ''],
        [{ passaggi: 1 }, ' · 1 passaggio'],
        [{ passaggi: 3, annullati: 0 }, ' · 3 passaggi'],
        [{ passaggi: 0, annullati: 1 }, ' · 1 annullato'],
        [{ passaggi: 2, annullati: 2 }, ' · 2 passaggi, 2 annullati'],
    ])('%o → «%s»', (storico, atteso) => {
        expect(conteggioStorico(storico)).toBe(atteso);
    });

    // Senza passaggi registrati il server conta le righe chiuse: il cassetto dice «nessun passaggio registrato», e il pulsante non può dire «1 passaggio».
    test('senza passaggi in vigore conta i periodi chiusi, e li chiama così', () => {
        const annullato = { annullato: true } as never;
        const valido = { annullato: false } as never;
        expect(conteggioStorico({ passaggi: 1, subentri: [] })).toBe(' · 1 periodo chiuso');
        expect(conteggioStorico({ passaggi: 2, subentri: [] })).toBe(' · 2 periodi chiusi');
        expect(conteggioStorico({ passaggi: 1, annullati: 1, subentri: [annullato] })).toBe(' · 1 periodo chiuso, 1 annullato');
        expect(conteggioStorico({ passaggi: 1, annullati: 1, subentri: [annullato, valido] })).toBe(' · 1 passaggio, 1 annullato');
    });
});

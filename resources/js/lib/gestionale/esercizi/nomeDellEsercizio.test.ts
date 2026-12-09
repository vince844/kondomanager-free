// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il nome di un esercizio nelle frasi, con l'articolo, come lo scrive il server (`AperturaDellEsercizio::nominato`): un nome che comincia con
 * «Esercizio» non ripete la parola, un altro la dice.
 */
import { describe, expect, test } from 'vitest';
import { nominato } from './nomeDellEsercizio';

describe('il nome dell\'esercizio nelle frasi', () => {
    test('un nome che comincia con «Esercizio» non ripete la parola', () => {
        expect(nominato('Esercizio 2025/2026')).toBe('l\'«Esercizio 2025/2026»');
        expect(nominato('Esercizio 2025/2026', 'del')).toBe('dell\'«Esercizio 2025/2026»');
        expect(nominato('esercizio 2027', 'nel')).toBe('nell\'«esercizio 2027»');
    });

    test('un altro nome la dice', () => {
        expect(nominato('2024/2025')).toBe('l\'esercizio «2024/2025»');
        expect(nominato('Gestione 2026', 'del')).toBe('dell\'esercizio «Gestione 2026»');
        expect(nominato('Esercizi vecchi', 'nel')).toBe('nell\'esercizio «Esercizi vecchi»');
    });

    test('in testa alla frase, con la maiuscola', () => {
        expect(nominato('Esercizio 2026/2027', 'il', true)).toBe('L\'«Esercizio 2026/2027»');
        expect(nominato('2027', 'il', true)).toBe('L\'esercizio «2027»');
    });
});

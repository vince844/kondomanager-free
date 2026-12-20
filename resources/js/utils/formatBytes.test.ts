// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le dimensioni dei file con la virgola dei decimali, all'italiana (decisione 933): le card dei documenti, i moduli, lo spazio dell'archivio.
 */

import { describe, expect, test } from 'vitest';
import { formatBytes, formatBytesUnDecimale } from './formatBytes';

describe('formatBytes', () => {
    test('i decimali con la virgola, mai con il punto', () => {
        expect(formatBytes(845824, 2, true)).toBe('845,82 KB');
        expect(formatBytes(1_234_567, 1, true)).toBe('1,2 MB');
        expect(formatBytes(1536, 2, false)).toBe('1,5 KiB');
    });

    test('senza decimali, il numero intero', () => {
        expect(formatBytes(0, 2, true)).toBe('0 B');
        expect(formatBytes(500, 2, true)).toBe('500 B');
        expect(formatBytes(2_000_000, 2, true)).toBe('2 MB');
        expect(formatBytes(1_600_000, 0, true)).toBe('2 MB');
    });
});

describe('formatBytesUnDecimale — lo spazio dell\'archivio (11/12)', () => {
    test('sempre un decimale, anche quando è zero; i byte interi', () => {
        expect(formatBytesUnDecimale(425_190)).toBe('425,2 KB');
        expect(formatBytesUnDecimale(106_300)).toBe('106,3 KB');
        expect(formatBytesUnDecimale(2_000_000)).toBe('2,0 MB');
        expect(formatBytesUnDecimale(1_234_567_890)).toBe('1,2 GB');
        expect(formatBytesUnDecimale(512)).toBe('512 B');
        expect(formatBytesUnDecimale(0)).toBe('0 B');
    });

    test('al confine fra due unità passa a quella dopo invece di scrivere «1000,0»', () => {
        expect(formatBytesUnDecimale(999_960)).toBe('1,0 MB');
        expect(formatBytesUnDecimale(999_940)).toBe('999,9 KB');
        expect(formatBytesUnDecimale(1000)).toBe('1,0 KB');
    });
});

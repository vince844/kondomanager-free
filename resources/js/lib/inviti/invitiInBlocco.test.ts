// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Rinnova» nella barra della selezione degli inviti (decisione 994): solo gli scaduti, mai gli accettati né quelli che
 * aspettano ancora.
 */

import { describe, expect, test } from 'vitest';
import { invitiDaRinnovare } from './invitiInBlocco';

const ADESSO = new Date('2026-12-04T19:00:00Z');

describe('invitiDaRinnovare', () => {
    test('tiene solo gli inviti scaduti e mai accettati', () => {
        const scaduto = { id: 1, accepted_at: null, expires_at: '2026-12-01T12:00:00Z' };
        const aspetta = { id: 2, accepted_at: null, expires_at: '2026-12-07T12:00:00Z' };
        const accettatoEScaduto = { id: 3, accepted_at: '2026-11-20T12:00:00Z', expires_at: '2026-11-22T12:00:00Z' };

        expect(invitiDaRinnovare([scaduto, aspetta, accettatoEScaduto], ADESSO)).toEqual([scaduto]);
    });

    test('senza inviti scelti non c\'è niente da rinnovare', () => {
        expect(invitiDaRinnovare([], ADESSO)).toEqual([]);
    });
});

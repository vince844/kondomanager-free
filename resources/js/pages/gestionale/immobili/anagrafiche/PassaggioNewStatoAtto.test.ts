// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/** Il badge dello stato dell'esercizio dell'atto, nel pannello della decorrenza: a 12 px (`text-xs`), come le altre scritte piccole del modulo. */
import { readFileSync } from 'node:fs';
import { describe, expect, test } from 'vitest';

describe('il badge dello stato dell\'atto nel modulo del passaggio', () => {
    test('è `text-xs`, non una misura in pixel sotto i 12', () => {
        const sorgente = readFileSync(new URL('./PassaggioNew.vue', import.meta.url), 'utf8');
        const badge = sorgente.match(/data-testid="stato-atto"[\s\S]*?class="([^"]*)"/);
        expect(badge).not.toBeNull();
        expect(badge![1].split(/\s+/)).toContain('text-xs');
        expect(badge![1]).not.toMatch(/text-\[\d+px\]/);
    });
});

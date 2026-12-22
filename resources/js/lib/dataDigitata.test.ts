// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { selezionaLaData } from './dataDigitata';

const campo = (classe: string) => {
    const i = document.createElement('input');
    i.className = classe;
    i.value = '15/12/2026';
    document.body.appendChild(i);
    i.focus();
    i.setSelectionRange(10, 10);
    return i;
};

describe('selezionaLaData', () => {
    beforeEach(() => { vi.useFakeTimers(); });
    afterEach(() => { vi.useRealTimers(); document.body.innerHTML = ''; });

    test('seleziona la data scritta dopo che il clic ha messo il cursore', () => {
        const i = campo('dp__input');
        selezionaLaData();
        i.setSelectionRange(4, 4);
        vi.runAllTimers();
        expect([i.selectionStart, i.selectionEnd]).toEqual([0, 10]);
    });

    test('un altro campo non lo tocca', () => {
        const i = campo('altro');
        selezionaLaData();
        vi.runAllTimers();
        expect([i.selectionStart, i.selectionEnd]).toEqual([10, 10]);
    });
});

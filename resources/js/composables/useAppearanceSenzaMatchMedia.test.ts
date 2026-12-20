// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * Il tema di sistema si chiede al browser solo quando serve (compito 2 del portale, giro di correzioni 1, parte V4):
 * `resources/js/composables/useAppearance.ts`.
 *
 * Oggi il file chiama `window.matchMedia('(prefers-color-scheme: dark)')` appena si carica. Con il telaio del portale in tutte
 * le pagine del condòmino (parte V), le pagine che lo importano sono molte di più, e un ambiente senza `matchMedia` (quello
 * dei test, un browser molto vecchio) si ferma prima di disegnare. La regola:
 * - caricare il file non chiede niente al browser;
 * - senza `matchMedia`, il tema «di sistema» è il chiaro, e niente si rompe;
 * - con `matchMedia`, il tema di sistema è quello che il browser dice, e l'ascolto del cambio si mette **su una sola**
 *   domanda al browser, chiesta la prima volta che serve e poi tenuta (come oggi: richiamare `initializeTheme` non aggiunge
 *   ascolti).
 * Per chi usa il programma non cambia niente.
 */

import { afterEach, describe, expect, test, vi } from 'vitest';

afterEach(() => {
    vi.resetModules();
    delete (window as { matchMedia?: unknown }).matchMedia;
    document.documentElement.classList.remove('dark');
    localStorage.clear();
});

describe('il tema di sistema senza matchMedia', () => {
    test('caricare il file non chiede niente al browser, e il tema di sistema è il chiaro', async () => {
        delete (window as { matchMedia?: unknown }).matchMedia;
        const { updateTheme, initializeTheme } = await import('./useAppearance');

        expect(() => updateTheme('system')).not.toThrow();
        expect(document.documentElement.classList.contains('dark')).toBe(false);
        expect(() => initializeTheme()).not.toThrow();
        updateTheme('dark');
        expect(document.documentElement.classList.contains('dark')).toBe(true);
    });
});

describe('il tema di sistema con matchMedia', () => {
    test('si chiede solo quando serve, una volta; l\'ascolto del cambio è uno solo', async () => {
        const ascolti = vi.fn();
        const domanda = { matches: true, addEventListener: ascolti, removeEventListener: vi.fn() };
        const matchMedia = vi.fn(() => domanda);
        (window as { matchMedia?: unknown }).matchMedia = matchMedia;

        const { updateTheme, initializeTheme } = await import('./useAppearance');
        expect(matchMedia).not.toHaveBeenCalled();

        updateTheme('system');
        expect(document.documentElement.classList.contains('dark')).toBe(true);
        initializeTheme();
        initializeTheme();

        expect(matchMedia).toHaveBeenCalledTimes(1);
        expect(matchMedia).toHaveBeenCalledWith('(prefers-color-scheme: dark)');
        expect(new Set(ascolti.mock.calls.map((c) => c[1])).size).toBe(1);
    });
});

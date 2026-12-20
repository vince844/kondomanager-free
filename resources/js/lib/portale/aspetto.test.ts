// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Aspetto» (compito 1, fase 1): `resources/js/lib/portale/aspetto.ts` esporta
 * - `MENU_DI_SERIE`: `'alto'`;
 * - `menuValido(valore)`: `'alto'` o `'lato'`; ogni altro valore, anche `null`, dà `'alto'`;
 * - `riepilogoDellAspetto(menu, tema)`: le due chiavi del riepilogo della finestra, `[portale.aspetto.riepilogo_menu_<menu>,
 *   portale.aspetto.riepilogo_tema_<tema>]`: con il file di lingua, «Menu di lato» e «tema di sistema», come nella bozza
 *   («Menu di lato · tema di sistema. Vale subito.»; decisione del 22/11/2026).
 */

import { describe, expect, test } from 'vitest';
import { MENU_DI_SERIE, menuValido, riepilogoDellAspetto } from './aspetto';

describe('il menu di serie', () => {
    test('è in alto', () => {
        expect(MENU_DI_SERIE).toBe('alto');
    });
});

describe('menuValido', () => {
    test('i due valori buoni restano quelli', () => {
        expect(menuValido('alto')).toBe('alto');
        expect(menuValido('lato')).toBe('lato');
    });

    test.each([null, undefined, '', 'LATO', 'sinistra', ' lato', '1'])('%s diventa «alto»', (valore) => {
        expect(menuValido(valore as never)).toBe('alto');
    });

    test('un valore che non è una stringa diventa «alto»', () => {
        expect(menuValido(42 as never)).toBe('alto');
        expect(menuValido({} as never)).toBe('alto');
    });
});

describe('riepilogoDellAspetto', () => {
    test.each([
        ['alto', 'light'],
        ['alto', 'dark'],
        ['lato', 'system'],
        ['lato', 'light'],
    ] as const)('menu %s e tema %s', (menu, tema) => {
        expect(riepilogoDellAspetto(menu, tema)).toEqual([`portale.aspetto.riepilogo_menu_${menu}`, `portale.aspetto.riepilogo_tema_${tema}`]);
    });
});

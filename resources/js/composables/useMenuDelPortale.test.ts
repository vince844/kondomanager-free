// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * Dove sta il menu del portale (compito 1, fase 2): `useMenuDelPortale()` restituisce `{ menu, imposta }`.
 *
 * - `menu` è un `Ref<'alto' | 'lato'>` letto da `localStorage`, chiave `portale.menu`, attraverso `menuValido`: senza un
 *   valore, o con un valore sbagliato, vale `'alto'`.
 * - `imposta(valore)` cambia `menu` (passando da `menuValido`) e lo scrive in `localStorage`.
 * - Lo stato è uno solo per tutta la pagina: due chiamate vedono lo stesso menu.
 * - Ogni lettura e scrittura di `localStorage` sta in un `try/catch`: in una finestra privata può lanciare, anche solo a
 *   toccare `window.localStorage`. Se non si legge, vale `'alto'`; se non si scrive, la scelta vale lo stesso per la pagina
 *   aperta, e la pagina non si rompe.
 *
 * Ogni prova ricarica il modulo, perché lo stato si legge una volta per pagina.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';

const CHIAVE = 'portale.menu';
// `localStorage` può stare sulla finestra o sul suo prototipo: dopo una prova che lo rompe si rimette com'era.
const originale = Object.getOwnPropertyDescriptor(window, 'localStorage');
function rimettiLocalStorage() {
    if (originale) {
        Object.defineProperty(window, 'localStorage', originale);
    } else {
        delete (window as unknown as Record<string, unknown>).localStorage;
    }
}

async function nuovaPagina() {
    vi.resetModules();

    return (await import('./useMenuDelPortale')).useMenuDelPortale;
}

beforeEach(() => {
    window.localStorage.clear();
});
afterEach(() => {
    rimettiLocalStorage();
    vi.restoreAllMocks();
    window.localStorage.clear();
});

describe('il menu letto dal browser', () => {
    test('senza una scelta salvata il menu è in alto', async () => {
        const useMenuDelPortale = await nuovaPagina();

        expect(useMenuDelPortale().menu.value).toBe('alto');
    });

    test('con «lato» salvato il menu è di lato', async () => {
        window.localStorage.setItem(CHIAVE, 'lato');
        const useMenuDelPortale = await nuovaPagina();

        expect(useMenuDelPortale().menu.value).toBe('lato');
    });

    test.each(['sinistra', 'LATO', ''])('con un valore che non conosce («%s») il menu è in alto', async (salvato) => {
        window.localStorage.setItem(CHIAVE, salvato);
        const useMenuDelPortale = await nuovaPagina();

        expect(useMenuDelPortale().menu.value).toBe('alto');
    });
});

describe('la scelta', () => {
    test('imposta cambia il menu e lo scrive nel browser', async () => {
        const useMenuDelPortale = await nuovaPagina();
        const { menu, imposta } = useMenuDelPortale();

        imposta('lato');

        expect(menu.value).toBe('lato');
        expect(window.localStorage.getItem(CHIAVE)).toBe('lato');

        imposta('alto');

        expect(menu.value).toBe('alto');
        expect(window.localStorage.getItem(CHIAVE)).toBe('alto');
    });

    test('un valore sbagliato diventa «alto»', async () => {
        const useMenuDelPortale = await nuovaPagina();
        const { menu, imposta } = useMenuDelPortale();
        imposta('lato');

        imposta('sotto' as never);

        expect(menu.value).toBe('alto');
        expect(window.localStorage.getItem(CHIAVE)).toBe('alto');
    });

    test('lo stato è uno solo per la pagina: la scelta fatta da una parte si vede dall\'altra', async () => {
        const useMenuDelPortale = await nuovaPagina();
        const primo = useMenuDelPortale();
        const secondo = useMenuDelPortale();

        primo.imposta('lato');

        expect(secondo.menu.value).toBe('lato');
    });
});

describe('in una finestra privata il browser può non lasciar leggere né scrivere', () => {
    test('se leggere lancia, il menu è in alto e la pagina non si rompe', async () => {
        vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
            throw new DOMException('negato', 'SecurityError');
        });
        const useMenuDelPortale = await nuovaPagina();

        expect(() => useMenuDelPortale()).not.toThrow();
        expect(useMenuDelPortale().menu.value).toBe('alto');
    });

    test('se scrivere lancia, la scelta vale lo stesso per la pagina aperta', async () => {
        vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
            throw new DOMException('pieno', 'QuotaExceededError');
        });
        const useMenuDelPortale = await nuovaPagina();
        const { menu, imposta } = useMenuDelPortale();

        expect(() => imposta('lato')).not.toThrow();
        expect(menu.value).toBe('lato');
    });

    test('se anche solo toccare localStorage lancia, il menu è in alto e la scelta non rompe niente', async () => {
        Object.defineProperty(window, 'localStorage', {
            configurable: true,
            get() {
                throw new DOMException('negato', 'SecurityError');
            },
        });
        const useMenuDelPortale = await nuovaPagina();
        const { menu, imposta } = useMenuDelPortale();

        expect(menu.value).toBe('alto');
        expect(() => imposta('lato')).not.toThrow();
        expect(menu.value).toBe('lato');
    });
});

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { useSpazioTenuto } from './useSpazioTenuto';

/** La pagina finta: lo scorrimento letto prima e dopo il filtro (il browser che la fa risalire) e l'altezza dopo il filtro. */
let letture: number[] = [];
let altezzaPagina = 0;
const scrollTo = vi.fn();

beforeEach(() => {
    letture = [];
    altezzaPagina = 0;
    scrollTo.mockReset();
    vi.spyOn(window, 'scrollTo').mockImplementation(scrollTo);
    Object.defineProperty(window, 'scrollY', { configurable: true, get: () => (letture.length > 1 ? letture.shift()! : letture[0]) });
    Object.defineProperty(window, 'innerHeight', { configurable: true, value: 767 });
    Object.defineProperty(document.documentElement, 'scrollHeight', { configurable: true, get: () => altezzaPagina });
});

afterEach(() => {
    vi.restoreAllMocks();
    delete (window as { scrollY?: number }).scrollY;
    delete (document.documentElement as { scrollHeight?: number }).scrollHeight;
});

describe('useSpazioTenuto — un filtro che accorcia l\'elenco non fa risalire la pagina (decisione 1054)', () => {
    test('la pagina si accorcia sotto il fondo dello schermo: resta lo spazio che manca e lo scorrimento torna dov\'era', async () => {
        const { spazio, cambiaTenendoIlPosto } = useSpazioTenuto();
        const cambia = vi.fn();
        letture = [556, 137];
        altezzaPagina = 904;

        await cambiaTenendoIlPosto(cambia);

        expect(cambia).toHaveBeenCalledOnce();
        expect(spazio.value).toBe(556 + 767 - 904);
        expect(scrollTo).toHaveBeenCalledWith({ top: 556, behavior: 'instant' });
    });

    test('la pagina basta: nessuno spazio, lo scorrimento non si tocca', async () => {
        const { spazio, cambiaTenendoIlPosto } = useSpazioTenuto();
        letture = [556];
        altezzaPagina = 3000;

        await cambiaTenendoIlPosto(() => {});

        expect(spazio.value).toBe(0);
        expect(scrollTo).not.toHaveBeenCalled();
    });

    test('il filtro dopo ricomincia da zero: la pagina si misura senza lo spazio di prima', async () => {
        const { spazio, cambiaTenendoIlPosto } = useSpazioTenuto();
        letture = [556, 137];
        altezzaPagina = 904;
        await cambiaTenendoIlPosto(() => {});
        expect(spazio.value).toBeGreaterThan(0);

        let spazioMentreCambia = -1;
        letture = [556];
        altezzaPagina = 3000;
        await cambiaTenendoIlPosto(() => {
            spazioMentreCambia = spazio.value;
        });

        expect(spazioMentreCambia).toBe(0);
        expect(spazio.value).toBe(0);
    });
});

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { describe, expect, test } from 'vitest';
import { spazioDaTenere } from './spazioTenuto';

describe('spazioDaTenere — sotto la card resta solo lo spazio che manca perché la pagina non risalga', () => {
    test('la pagina finirebbe sopra il fondo dello schermo: resta quanto manca', () => {
        // Il caso visto a video: scorrimento 556, finestra 767, la pagina scende a 904 pixel.
        expect(spazioDaTenere({ fondoVisibile: 556 + 767, altezzaPagina: 904 })).toBe(419);
    });

    test('la pagina basta, o arriva giusta al fondo: niente', () => {
        expect(spazioDaTenere({ fondoVisibile: 1000, altezzaPagina: 1600 })).toBe(0);
        expect(spazioDaTenere({ fondoVisibile: 1000, altezzaPagina: 1000 })).toBe(0);
    });

    test('mezzo pixel che manca si arrotonda in su: la pagina non risale nemmeno di uno', () => {
        expect(spazioDaTenere({ fondoVisibile: 1000.5, altezzaPagina: 1000 })).toBe(1);
    });

    test('senza misure (pagina non ancora disegnata) non tiene niente', () => {
        expect(spazioDaTenere({ fondoVisibile: 768, altezzaPagina: 0 })).toBe(0);
    });
});

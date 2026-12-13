// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { describe, expect, it } from 'vitest';
import { descriviMargine, lordoRigaCents, residuoNellEsercizio, sforaBudget, sforoLordoDellaVoceCents } from './budget';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';

describe('sforaBudget — «questo documento provoca uno sforo?»', () => {
    it('sfora ciò che supera il residuo, lordo contro residuo', () => {
        expect(sforaBudget(12200, 10000)).toBe(true);
        expect(sforaBudget(10000, 10000)).toBe(false);
        expect(sforaBudget(1, 0)).toBe(true);
    });

    it('a zero non sfora niente, nemmeno su un capitolo già oltre il preventivo (residuo negativo)', () => {
        expect(sforaBudget(0, -28200)).toBe(false);
        expect(sforaBudget(0, 0)).toBe(false);
        // Appena l'importo c'è, su un capitolo già sforato ogni centesimo è sforo.
        expect(sforaBudget(1, -28200)).toBe(true);
    });

    it('una nota di credito non sfora mai (Coda 122), qualunque sia il residuo', () => {
        expect(sforaBudget(6100, -50000, true)).toBe(false);
        expect(sforaBudget(-6100, -50000, true)).toBe(false);
    });

    it('la soglia è il lordo della riga, come il residuo esposto dal backend', () => {
        expect(sforaBudget(lordoRigaCents(100, 22), 12100)).toBe(true);
        expect(sforaBudget(lordoRigaCents(100, 22), 12200)).toBe(false);
    });
});

describe('descriviMargine — come si mostra il margine che resta sul capitolo (Coda 157)', () => {
    const { euro } = useCurrencyFormatter();
    const mostra = (delta: number) => euro(delta, descriviMargine(delta).opzioni);

    it('il «+» solo quando il margine è positivo, e il tono segue il segno del numero', () => {
        expect(descriviMargine(28200).tono).toBe('positivo');
        expect(descriviMargine(1).tono).toBe('positivo');
        expect(mostra(28200)).toBe('€\u00A0+282,00');
    });

    it('su un capitolo già oltre il preventivo il margine è negativo e si mostra negativo — prima usciva «+€ -282,00» in verde', () => {
        // Condominio Test, «Manutenzione giardino»: preventivo € 1.243,00, speso € 1.525,00, documento ancora a zero.
        expect(descriviMargine(-28200).tono).toBe('negativo');
        expect(mostra(-28200)).toBe('€\u00A0-282,00');
    });

    it('a zero niente segno e tono neutro', () => {
        expect(descriviMargine(0).tono).toBe('neutro');
        expect(mostra(0)).toBe('€\u00A00,00');
    });

    it('il segno sta dopo il simbolo sia sopra sia sotto zero, come nel resto del riquadro (R19 della Fase 1-bis)', () => {
        expect(mostra(50000).indexOf('+')).toBeGreaterThan(mostra(50000).indexOf('€'));
        expect(mostra(-50000).indexOf('-')).toBeGreaterThan(mostra(-50000).indexOf('€'));
    });
});

describe('residuoNellEsercizio — il residuo della voce nell\'esercizio della fattura (decisione 1122)', () => {
    const pulizie = { residuo_budget: 130000, residuo_per_esercizio: { '26': 123000, '27': 130000 } };

    it('la fattura tardiva del 2026 legge il preventivo del 2026: € 1.250,00 sono € 20,00 di sforo', () => {
        expect(residuoNellEsercizio(pulizie, 26)).toBe(123000);
        expect(sforaBudget(125000, residuoNellEsercizio(pulizie, 26))).toBe(true);
        expect(125000 - residuoNellEsercizio(pulizie, 26)).toBe(2000);
        expect(sforaBudget(125000, residuoNellEsercizio(pulizie, 27))).toBe(false);
    });

    it('senza l\'esercizio, o senza il residuo per esercizio, il residuo di prima', () => {
        expect(residuoNellEsercizio(pulizie, null)).toBe(130000);
        expect(residuoNellEsercizio({ residuo_budget: 5000 }, 26)).toBe(5000);
        expect(residuoNellEsercizio({}, 26)).toBe(0);
    });
});

describe('sforoLordoDellaVoceCents — lo sforo di questa fattura su una voce (M1 dello scettico delle correzioni)', () => {
    it('voce con il residuo di € 100,00 e una riga di € 220,00: € 120,00 oltre il preventivo', () => {
        expect(sforoLordoDellaVoceCents({ speso_cents: 22000, residuo_cents: 10000 })).toBe(12000);
    });

    it('voce già oltre di € 50,00 per una bolletta di prima: la riga di € 220,00 è tutta oltre, € 220,00 e non € 270,00', () => {
        expect(sforoLordoDellaVoceCents({ speso_cents: 22000, residuo_cents: -5000 })).toBe(22000);
    });
});

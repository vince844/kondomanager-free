// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { describe, it, expect, test } from 'vitest';
import { creditoDisponibileCents, denaroDellaRataCents, haCreditoDisponibile, pagatoPerIlSaldoCents, riportatoRataCents, versatoRataCents } from './credito';

/**
 * Coda 69: PianiRateShow.vue riconosceva il credito solo su `importo < 0` (saldo iniziale /
 * anticipo), ignorando lo strapagamento (`importo_pagato > importo`) — la seconda forma che
 * `RataQuote::getCreditoDisponibileAttribute()` (app/Models/Gestionale/RataQuote.php) riconosce
 * dalla beta.9. Questi test mirano quella stessa formula, in centesimi come il payload che arriva
 * dal server (`fromCents: true` è il default di `useCurrencyFormatter`).
 *
 * Misurato sui dati veri il 23/08/2026 (condominio 31, piano rate 208): Bianchi Anna, importo
 * € 100,00 pagato € 200,00 — credito reale € 100,00, che la pagina mostrava a zero.
 */

describe('creditoDisponibileCents — la stessa formula di RataQuote::credito_disponibile', () => {
    it('importo positivo pagato esattamente: nessun credito', () => {
        expect(creditoDisponibileCents(10000, 10000)).toBe(0);
    });

    it('importo positivo pagato in parte: nessun credito (è un residuo da pagare, non un credito)', () => {
        expect(creditoDisponibileCents(10000, 4000)).toBe(0);
    });

    it('⚠️ strapagamento — il caso di Bianchi Anna: importo 100,00 pagato 200,00 → credito 100,00', () => {
        expect(creditoDisponibileCents(10000, 20000)).toBe(10000);
    });

    it('importo negativo (saldo iniziale/anticipo) non consumato: credito pari al suo valore assoluto', () => {
        expect(creditoDisponibileCents(-8000, 0)).toBe(8000);
    });

    it('importo negativo parzialmente consumato: credito pari al residuo', () => {
        expect(creditoDisponibileCents(-8000, -3000)).toBe(5000);
    });

    it('importo negativo interamente consumato: nessun credito residuo', () => {
        expect(creditoDisponibileCents(-8000, -8000)).toBe(0);
    });

    it('non scende mai sotto zero, anche con dati inattesi', () => {
        expect(creditoDisponibileCents(-8000, -9000)).toBe(0);
        expect(creditoDisponibileCents(0, 0)).toBe(0);
    });
});

describe('haCreditoDisponibile', () => {
    it('vero solo quando creditoDisponibileCents è positivo', () => {
        expect(haCreditoDisponibile({ importo: 10000, importo_pagato: 20000 })).toBe(true);
        expect(haCreditoDisponibile({ importo: -8000, importo_pagato: 0 })).toBe(true);
        expect(haCreditoDisponibile({ importo: 10000, importo_pagato: 10000 })).toBe(false);
        expect(haCreditoDisponibile({ importo: 10000, importo_pagato: 4000 })).toBe(false);
    });

    it('importo_pagato assente conta come zero', () => {
        expect(haCreditoDisponibile({ importo: -8000 })).toBe(true);
        expect(haCreditoDisponibile({ importo: 10000 })).toBe(false);
    });
});

describe('versatoRataCents — cosa è davvero entrato in cassa per questa rata', () => {
    it('rata pagata esattamente: il versato è l\'importo teorico (i due coincidono)', () => {
        expect(versatoRataCents({ stato: 'pagata', importo: 10000, importo_pagato: 10000 })).toBe(10000);
    });

    it('⚠️ rata pagata IN ECCEDENZA: il versato è importo_pagato, non l\'importo teorico', () => {
        // Il bug: la pagina sommava `importo` (10000) invece di `importo_pagato` (20000),
        // sottostimando l'incassato di esattamente l'eccedenza — 500,00 misurati sul piano 208.
        expect(versatoRataCents({ stato: 'pagata', importo: 10000, importo_pagato: 20000 })).toBe(20000);
    });

    it('rata parzialmente pagata: il versato è importo_pagato', () => {
        expect(versatoRataCents({ stato: 'parzialmente_pagata', importo: 10000, importo_pagato: 4000 })).toBe(4000);
    });

    it('rata da pagare: nessun versato', () => {
        expect(versatoRataCents({ stato: 'da_pagare', importo: 10000, importo_pagato: 0 })).toBe(0);
    });

    it('rata annullata: nessun versato, anche se importo_pagato non è zero', () => {
        expect(versatoRataCents({ stato: 'annullata', importo: 10000, importo_pagato: 10000 })).toBe(0);
    });

    it('rata credito (saldo iniziale negativo): il consumo del credito non è cassa versata', () => {
        expect(versatoRataCents({ stato: 'credito', importo: -8000, importo_pagato: -3000 })).toBe(0);
    });
});

describe('la rata portata nel nuovo esercizio dalla chiusura (1.13.0-beta.3)', () => {
    it('€ 100,00 versati e € 200,00 riportati: il versato è € 100,00, e non c\'è nessun credito', () => {
        const rata = { stato: 'riportata', importo: 30000, importo_pagato: 10000, riportato: 20000 };
        expect(versatoRataCents(rata)).toBe(10000);
        expect(riportatoRataCents(rata)).toBe(20000);
        expect(haCreditoDisponibile(rata)).toBe(false);
    });

    it('un credito di € 50,00 riportato non è più disponibile qui', () => {
        expect(haCreditoDisponibile({ importo: -5000, importo_pagato: 0, riportato: -5000 })).toBe(false);
        expect(haCreditoDisponibile({ importo: -5000, importo_pagato: 0 })).toBe(true);
    });
});

describe('pagatoPerIlSaldoCents e denaroDellaRataCents — il credito usato non cambia quanto si deve, e non è un incasso (Coda 1044)', () => {
    const creditoUsato = { stato: 'credito', importo: -5000, importo_pagato: -5000, credito_mosso: -5000 };
    const rataPagataColCredito = { stato: 'parzialmente_pagata', importo: 45000, importo_pagato: 5000, credito_mosso: 5000 };

    test('il credito usato pesa meno sulla sua riga e più sulla rata che paga: insieme fanno zero, e di denaro non ne entra', () => {
        expect(pagatoPerIlSaldoCents(creditoUsato) + pagatoPerIlSaldoCents(rataPagataColCredito)).toBe(0);
        expect(denaroDellaRataCents(creditoUsato)).toBe(0);
        expect(denaroDellaRataCents(rataPagataColCredito)).toBe(0);
    });

    test('due unità nella stessa rata: il pagato conta con il suo segno in qualunque stato', () => {
        // Rata 0 da + € 100,00 e − € 50,00, con i € 50,00 usati: arriva «da pagare» con un pagato negativo.
        expect(pagatoPerIlSaldoCents({ stato: 'da_pagare', importo: 5000, importo_pagato: -5000, credito_mosso: -5000 })).toBe(-5000);
        // Rata 0 da − € 350,00 e + € 83,34: € 50,00 di credito usati e € 83,34 in contanti. Arriva a credito con un pagato positivo.
        const mista = { stato: 'credito', importo: -26666, importo_pagato: 3334, credito_mosso: -5000 };
        expect(pagatoPerIlSaldoCents(mista)).toBe(3334);
        expect(denaroDellaRataCents(mista)).toBe(8334);
    });

    test('rata annullata e rata da pagare: nessun peso', () => {
        expect(pagatoPerIlSaldoCents({ stato: 'annullata', importo: -5000, importo_pagato: -5000 })).toBe(0);
        expect(denaroDellaRataCents({ stato: 'annullata', importo: 5000, importo_pagato: 5000 })).toBe(0);
        expect(pagatoPerIlSaldoCents({ stato: 'da_pagare', importo: 45000, importo_pagato: 0 })).toBe(0);
    });

    test('lo strapagamento è tutto denaro, anche quando la parte in più è usata su un\'altra rata', () => {
        expect(denaroDellaRataCents({ stato: 'pagata', importo: 10000, importo_pagato: 20000 })).toBe(20000);
        expect(denaroDellaRataCents({ stato: 'pagata', importo: 10000, importo_pagato: 15000, credito_mosso: -5000 })).toBe(20000);
    });

    test('un credito consumato senza il suo movimento (dati di prima) non toglie dal denaro', () => {
        expect(denaroDellaRataCents({ stato: 'credito', importo: -5000, importo_pagato: -5000 })).toBe(0);
    });
});

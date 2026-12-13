// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/** Le frasi delle finestre «Chiudi i lavori» e «Riapri i lavori» (Coda 1037), dalle cifre dell'anteprima del server. */
import { describe, expect, test } from 'vitest';
import { frasePerPersona, fraseDellaRiapertura, nomeDelConguaglio, type CifreDeiLavori } from './lavori';

// Come `useCurrencyFormatter`: il punto delle migliaia anche sotto i diecimila.
const euro = (c: number) => `€ ${Math.trunc(c / 100).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.')},${String(c % 100).padStart(2, '0')}`;
const cifre = (piu: Partial<CifreDeiLavori> = {}): CifreDeiLavori => ({ spesi: 6500000, chiesti: 6000000, conguaglio: 500000, versano: 2, a_credito: 0, non_disponibili: 0,
    non_calcolabile: null, ...piu });

describe('la finestra «Chiudi i lavori»', () => {
    test('la terza cifra: da versare, a credito, o il conguaglio a zero', () => {
        expect(nomeDelConguaglio(500000)).toBe('Da versare');
        expect(nomeDelConguaglio(-2000000)).toBe('A credito');
        expect(nomeDelConguaglio(0)).toBe('Conguaglio');
    });

    test('chi versa e chi ha un credito, e dove sono le cifre per persona', () => {
        expect(frasePerPersona(cifre(), '2027')).toBe('2 condòmini versano, nessuno ha un credito. Le cifre per persona sono nella scheda del rendiconto 2027.');
        expect(frasePerPersona(cifre({ versano: 0, a_credito: 2 }), '2026')).toBe('Nessuno versa, 2 hanno un credito. Le cifre per persona sono nella scheda del rendiconto 2026.');
        expect(frasePerPersona(cifre({ versano: 1, a_credito: 1, non_disponibili: 1 }), null))
            .toBe('1 condòmino versa, 1 ha un credito. Per 1 riga il conguaglio non è disponibile: la scheda dice perché.');
    });
});

describe('la finestra «Riapri i lavori»', () => {
    test('il conguaglio che non si propone più, con la cifra e il rendiconto', () => {
        expect(fraseDellaRiapertura({ nome: 'Facciata', rifiuto: null, rendiconto: '2027', cifre: cifre() }, euro))
            .toBe('I lavori tornano in corso e la fine si toglie. Il conguaglio di € 5.000,00 nel rendiconto 2027 non si propone più, finché non li chiudi di nuovo.');
        expect(fraseDellaRiapertura({ nome: 'Facciata', rifiuto: null, rendiconto: '2026', cifre: cifre({ conguaglio: -2000000 }) }, euro))
            .toBe('I lavori tornano in corso e la fine si toglie. Il conguaglio di € 20.000,00 a credito nel rendiconto 2026 non si propone più, finché non li chiudi di nuovo.');
    });

    test('senza le cifre (la gestione non è nell\'anno della fine) la frase non dice la cifra né il rendiconto', () => {
        expect(fraseDellaRiapertura({ nome: 'Facciata', rifiuto: null, rendiconto: null, cifre: null }, euro))
            .toBe('I lavori tornano in corso e la fine si toglie. Il conguaglio non si propone più, finché non li chiudi di nuovo.');
    });
});

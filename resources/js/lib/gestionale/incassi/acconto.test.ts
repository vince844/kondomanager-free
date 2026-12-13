// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'acconto nel modulo dell'incasso (decisione 1311): in quale gestione nasce, e le parole del riquadro. L'acconto c'è solo se la persona non ha nessuna
 * rata nella gestione; con una rata il versamento va sulle rate e il riquadro non si mostra.
 */

import { describe, expect, test } from 'vitest';
import {
    fraseDelloSposta, fraseDelRiquadro, fraseDelRiquadroSenzaQuote, fraseSenzaQuote, gestioneDellAcconto, gestioneInFrase, gestioniSenzaRate, nellaGestione, nomeBreveDellEsercizio,
    senzaQuote, titoloSenzaQuote,
} from './acconto';

const ORDINARIA = { id: 1, nome: 'Gestione ordinaria 2027', tipo: 'ordinaria' };
const STRAORD = { id: 2, nome: 'Tetto', tipo: 'straordinaria' };
const euro = (c: number) => `€ ${(c / 100).toFixed(2).replace('.', ',')}`;

describe('la gestione dell\'acconto', () => {
    test('con una gestione sola e nessuna rata, è quella', () => {
        expect(gestioneDellAcconto([ORDINARIA], [], null)).toEqual({ gestione: ORDINARIA, scelte: [ORDINARIA] });
    });

    test('con una rata in quella gestione non c\'è acconto: il versamento va sulle rate', () => {
        expect(gestioneDellAcconto([ORDINARIA], [1], null)).toBeNull();
        expect(gestioniSenzaRate([ORDINARIA, STRAORD], [1])).toEqual([STRAORD]);
    });

    test('senza filtro l\'ordinaria è la prima scelta, e le altre libere restano da scegliere', () => {
        expect(gestioneDellAcconto([STRAORD, ORDINARIA], [], null)).toEqual({ gestione: ORDINARIA, scelte: [STRAORD, ORDINARIA] });
        expect(gestioneDellAcconto([STRAORD, ORDINARIA], [1], null)?.gestione).toEqual(STRAORD);
    });

    test('con il filtro vale la gestione scelta, se la persona non ci ha rate', () => {
        expect(gestioneDellAcconto([ORDINARIA, STRAORD], [], 2)?.gestione).toEqual(STRAORD);
        expect(gestioneDellAcconto([ORDINARIA, STRAORD], [2], 2)).toBeNull();
        expect(gestioneDellAcconto([ORDINARIA, STRAORD], [], 99)).toBeNull();
    });
});

describe('le parole del riquadro', () => {
    test('«Esercizio 2027» si dice 2027', () => {
        expect(nomeBreveDellEsercizio('Esercizio 2027')).toBe('2027');
        expect(nomeBreveDellEsercizio('2027')).toBe('2027');
        expect(nomeBreveDellEsercizio(null)).toBe('');
    });

    test('con il debito dei saldi lo dice, con l\'esercizio da cui viene', () => {
        expect(fraseDelRiquadro('Gestione ordinaria 2027', { importo: 20000, esercizio: 'Esercizio 2027', da: '2026' }, euro)).toBe(
            'Nei saldi del 2027 deve € 200,00, portati dal 2026, che nessun piano chiede ancora. Il versamento si registra come acconto della gestione «Gestione ordinaria 2027»: quando emetti la prima rata, ti propongo di scalarlo.',
        );
    });

    test('senza debito nei saldi dice solo dell\'acconto', () => {
        expect(fraseDelRiquadro('Ordinaria', null, euro)).toBe('Il versamento si registra come acconto della gestione «Ordinaria»: quando emetti la prima rata, ti propongo di scalarlo.');
        expect(fraseDelRiquadro('Ordinaria', { importo: 0, esercizio: null, da: null }, euro)).toContain('come acconto');
    });

    test('un debito senza l\'origine dice «Nei saldi iniziali»', () => {
        expect(fraseDelRiquadro('Ordinaria', { importo: 5000, esercizio: null, da: null }, euro)).toContain('Nei saldi iniziali deve € 50,00, che nessun piano');
    });
});

describe('senza quote (decisioni 1354 e 1358)', () => {
    const conQuote = { '2019': [1291], '2020': [1291, 1293] };

    test('la gestione non è fra quelle in cui la persona ha quote: senza quote; chi nella mappa non c\'è non ha quote da nessuna parte', () => {
        expect(senzaQuote(1292, 2019, conQuote)).toBe(true);
        expect(senzaQuote(1291, 2019, conQuote)).toBe(false);
        expect(senzaQuote(1293, 2020, conQuote)).toBe(false);
        expect(senzaQuote(1293, 2018, conQuote)).toBe(true);
        expect(senzaQuote(1293, 2018, null)).toBe(true);
    });

    test('il nome della gestione si scrive come lo scrive il server: «gestione» davanti, mai due volte', () => {
        expect(gestioneInFrase('Cortile')).toBe('gestione Cortile');
        expect(gestioneInFrase('Gestione ordinaria')).toBe('Gestione ordinaria');
        expect(gestioneInFrase('  ')).toBe('gestione');
        expect(nellaGestione('Facciata 2025')).toBe('nella gestione Facciata 2025');
    });

    test('le frasi del riquadro e della dashboard', () => {
        expect(fraseSenzaQuote('Paola Galli', 'Cortile')).toBe('Paola Galli non ha quote nella gestione Cortile.');
        expect(titoloSenzaQuote('Paola Galli', 'Cortile')).toBe('Paola Galli non ha quote nella gestione Cortile');
        expect(fraseDelRiquadroSenzaQuote('Cortile')).toBe('Il versamento resta un acconto nella gestione Cortile, e nessuna rata lo scalerà. Se era per un\'altra gestione, sceglila qui sopra; se no, dopo potrai spostarlo o rimborsarlo.');
        expect(fraseDelloSposta('Facciata 2025')).toBe('Senza quote nella gestione Facciata 2025: spostalo o rimborsalo');
    });
});

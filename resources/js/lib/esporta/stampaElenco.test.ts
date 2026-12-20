// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le regole della stampa degli elenchi (decisione 1466): il foglio che si sceglie da solo, la chiave della scelta salvata, le colonne valide e gli
 * indirizzi con i filtri di ora.
 */

import { describe, expect, test } from 'vitest';
import {
    chiaveMemoria,
    colonneValide,
    foglioDaSolo,
    leggiScelta,
    parametriDelleScelte,
    parametriDellElenco,
    riepilogoDellaStampa,
    salvaScelta,
} from './stampaElenco';

const TUTTE = ['nome', 'codice_fiscale', 'indirizzo', 'email', 'pec', 'telefono'];

function memoria(iniziale: Record<string, string> = {}) {
    const dati = { ...iniziale };
    return {
        dati,
        getItem: (k: string) => (k in dati ? dati[k] : null),
        setItem: (k: string, v: string) => {
            dati[k] = v;
        },
    };
}

describe('il foglio si sceglie da solo', () => {
    test('fino a quattro colonne verticale, da cinque orizzontale', () => {
        expect([1, 2, 3, 4].map(foglioDaSolo)).toEqual(['verticale', 'verticale', 'verticale', 'verticale']);
        expect([5, 6, 9].map(foglioDaSolo)).toEqual(['orizzontale', 'orizzontale', 'orizzontale']);
    });
});

describe('la chiave della scelta', () => {
    test('una per elenco', () => {
        expect(chiaveMemoria('anagrafiche')).toBe('km_stampa_elenco_anagrafiche');
        expect(new Set([chiaveMemoria('anagrafiche'), chiaveMemoria('condomini'), chiaveMemoria('fornitori')]).size).toBe(3);
    });
});

describe('le colonne valide', () => {
    test('il nome sempre, le altre nell\'ordine dell\'elenco, le sconosciute fuori', () => {
        expect(colonneValide(TUTTE, ['telefono', 'sconosciuta', 'codice_fiscale'])).toEqual(['nome', 'codice_fiscale', 'telefono']);
        expect(colonneValide(TUTTE, [])).toEqual(['nome']);
    });

    test('senza una scelta, tutte', () => {
        expect(colonneValide(TUTTE, null)).toEqual(TUTTE);
        expect(colonneValide(TUTTE, 'nome')).toEqual(TUTTE);
    });
});

describe('la scelta che resta', () => {
    test('si salva e si rilegge, per l\'elenco giusto', () => {
        const m = memoria();
        salvaScelta('anagrafiche', { colonne: ['nome', 'email'], foglio: 'verticale' }, m);
        expect(Object.keys(m.dati)).toEqual(['km_stampa_elenco_anagrafiche']);
        expect(leggiScelta('anagrafiche', TUTTE, m)).toEqual({ colonne: ['nome', 'email'], foglio: 'verticale' });
        expect(leggiScelta('fornitori', ['ragione_sociale', 'partita_iva'], m)).toEqual({ colonne: ['ragione_sociale', 'partita_iva'], foglio: null });
    });

    test('una scelta rovinata o vecchia torna a qualcosa di valido', () => {
        const m = memoria({ km_stampa_elenco_condomini: '{non è json', km_stampa_elenco_anagrafiche: '{"colonne":["email","vecchia"],"foglio":"A3"}' });
        expect(leggiScelta('condomini', ['nome', 'codice'], m)).toEqual({ colonne: ['nome', 'codice'], foglio: null });
        expect(leggiScelta('anagrafiche', TUTTE, m)).toEqual({ colonne: ['nome', 'email'], foglio: null });
    });

    test('senza memoria non si rompe niente', () => {
        expect(leggiScelta('anagrafiche', TUTTE, null)).toEqual({ colonne: TUTTE, foglio: null });
        expect(() => salvaScelta('anagrafiche', { colonne: ['nome'], foglio: null }, null)).not.toThrow();
    });
});

describe('gli indirizzi', () => {
    test('tutto l\'elenco: i filtri di ora senza quelli vuoti, l\'ordine e il formato', () => {
        expect(parametriDellElenco({ nome: 'ros', condominio_id: [3, 5], filtro: null, senza_unita: '' }, { sort: 'nome', direction: 'desc' }, 'xlsx')).toEqual({
            nome: 'ros',
            condominio_id: [3, 5],
            sort: 'nome',
            direction: 'desc',
            formato: 'xlsx',
        });
        expect(parametriDellElenco({ condominio_id: [] }, {}, 'csv')).toEqual({ formato: 'csv' });
    });

    test('la stampa porta anche le colonne e il foglio', () => {
        expect(parametriDellElenco({ filtro: 'senza_unita' }, {}, 'pdf', { colonne: ['nome', 'email'], foglio: 'verticale' })).toEqual({
            filtro: 'senza_unita',
            formato: 'pdf',
            colonne: ['nome', 'email'],
            foglio: 'verticale',
        });
        expect(parametriDelleScelte([4, 9], 'pdf', { colonne: ['nome'], foglio: 'orizzontale' })).toEqual({ ids: [4, 9], formato: 'pdf', colonne: ['nome'], foglio: 'orizzontale' });
        expect(parametriDelleScelte([4], 'xlsx')).toEqual({ ids: [4], formato: 'xlsx' });
    });

    test('il riepilogo nel piede', () => {
        expect(riepilogoDellaStampa(6, 'orizzontale')).toBe('6 colonne · A4 orizzontale');
        expect(riepilogoDellaStampa(1, 'verticale')).toBe('1 colonna · A4 verticale');
    });
});

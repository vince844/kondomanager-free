// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Cambiare condominio dal menu in testa a una pagina non porta più a un 404 (Coda 747): gli oggetti dell'indirizzo (una
 * fattura, un'unità, un piano) sono del condominio di prima, quindi ci si ferma al loro elenco, e l'esercizio diventa
 * quello aperto del condominio scelto. Le forme qui sotto sono quelle delle rotte del gestionale.
 */

import { describe, expect, test } from 'vitest';
import { indirizzoNellAltroCondominio } from './useCondominioDropdown';

const CON_ESERCIZIO = { id: 2, esercizio_aperto: { id: 40 } };
const vai = (url: string, scelto: Parameters<typeof indirizzoNellAltroCondominio>[2] = CON_ESERCIZIO) => indirizzoNellAltroCondominio(url, 1, scelto);

describe('la stessa pagina in un altro condominio', () => {
    test.each([
        ['/admin/gestionale/1', '/admin/gestionale/2'],
        ['/admin/gestionale/1/fatture', '/admin/gestionale/2/fatture'],
        ['/admin/gestionale/1/fatture/create', '/admin/gestionale/2/fatture/create'],
        ['/admin/gestionale/1/immobili', '/admin/gestionale/2/immobili'],
        ['/admin/gestionale/1/esercizi', '/admin/gestionale/2/esercizi'],
        ['/admin/gestionale/1/esercizi/create', '/admin/gestionale/2/esercizi/create'],
    ])('una pagina senza oggetti resta la stessa: %s', (da, a) => {
        expect(vai(da)).toBe(a);
    });

    test.each([
        ['/admin/gestionale/1/fatture/226', '/admin/gestionale/2/fatture'],
        ['/admin/gestionale/1/fatture/226/edit', '/admin/gestionale/2/fatture'],
        ['/admin/gestionale/1/fatture/226/metti-a-rate', '/admin/gestionale/2/fatture'],
        ['/admin/gestionale/1/casse/7/edit', '/admin/gestionale/2/casse'],
        ['/admin/gestionale/1/immobili/15/anagrafiche', '/admin/gestionale/2/immobili'],
        ['/admin/gestionale/1/immobili/15/anagrafiche/3/edit', '/admin/gestionale/2/immobili'],
        ['/admin/gestionale/1/pagamenti-fornitori/9', '/admin/gestionale/2/pagamenti-fornitori'],
        ['/admin/gestionale/1/f24/4', '/admin/gestionale/2/f24'],
        ['/admin/gestionale/1/movimenti-rate/80', '/admin/gestionale/2/movimenti-rate'],
        ['/admin/gestionale/1/assemblee/5/sala', '/admin/gestionale/2/assemblee'],
        ['/admin/gestionale/1/tabelle/3/quote', '/admin/gestionale/2/tabelle'],
    ])('con un oggetto del condominio di prima ci si ferma al suo elenco: %s', (da, a) => {
        expect(vai(da)).toBe(a);
    });

    test.each([
        ['/admin/gestionale/1/esercizi/6/gestioni', '/admin/gestionale/2/esercizi/40/gestioni'],
        ['/admin/gestionale/1/esercizi/6/gestioni/8/edit', '/admin/gestionale/2/esercizi/40/gestioni'],
        ['/admin/gestionale/1/esercizi/6/piani-conti/12', '/admin/gestionale/2/esercizi/40/piani-conti'],
        ['/admin/gestionale/1/esercizi/6/piani-rate/33', '/admin/gestionale/2/esercizi/40/piani-rate'],
        ['/admin/gestionale/1/esercizi/6/rendiconto/conguaglio/fogli/5', '/admin/gestionale/2/esercizi/40/rendiconto/conguaglio/fogli'],
        ['/admin/gestionale/1/esercizi/6/stato-patrimoniale', '/admin/gestionale/2/esercizi/40/stato-patrimoniale'],
        ['/admin/gestionale/1/esercizi/6/edit', '/admin/gestionale/2/esercizi/40/edit'],
    ])('l\'esercizio diventa quello aperto del condominio scelto, in tutte le pagine: %s', (da, a) => {
        expect(vai(da)).toBe(a);
    });

    test.each([
        ['/admin/gestionale/1/anagrafiche/17/estratto-conto'],
        ['/admin/gestionale/1/scritture/900'],
        ['/admin/gestionale/1/esercizi/6/conti/21/movimenti'],
        ['/admin/gestionale/1/esercizi/6/voci/22/movimenti'],
    ])('dove l\'elenco non c\'è, si va alla pagina del condominio: %s', (da) => {
        expect(vai(da)).toBe('/admin/gestionale/2');
    });

    test('senza un esercizio aperto (o senza saperlo) si va alla pagina del condominio', () => {
        expect(vai('/admin/gestionale/1/esercizi/6/gestioni', { id: 2, esercizio_aperto: null })).toBe('/admin/gestionale/2');
        expect(vai('/admin/gestionale/1/esercizi/6/piani-rate/create', { id: 2 })).toBe('/admin/gestionale/2');
    });

    test('i filtri restano finché l\'indirizzo non si taglia: dopo parlano del condominio di prima', () => {
        expect(vai('/admin/gestionale/1/fatture?stato=da_pagare')).toBe('/admin/gestionale/2/fatture?stato=da_pagare');
        expect(vai('/admin/gestionale/1/fatture/226?scheda=pagamenti')).toBe('/admin/gestionale/2/fatture');
        expect(vai('/admin/gestionale/1/esercizi/6/piani-rate?nome=x')).toBe('/admin/gestionale/2/esercizi/40/piani-rate');
        expect(vai('/admin/gestionale/1#sei-mesi-6')).toBe('/admin/gestionale/2#sei-mesi-6');
    });

    test('il condominio è quello dopo «gestionale», anche quando un altro numero uguale viene dopo', () => {
        expect(indirizzoNellAltroCondominio('/admin/gestionale/6/esercizi/6/gestioni', 6, CON_ESERCIZIO)).toBe('/admin/gestionale/2/esercizi/40/gestioni');
    });

    test('un indirizzo senza il condominio resta com\'è', () => {
        expect(vai('/admin/anagrafiche/3')).toBe('/admin/anagrafiche/3');
    });
});

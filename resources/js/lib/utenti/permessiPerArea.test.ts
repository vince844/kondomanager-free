// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I permessi raggruppati per area (decisione 950 (1)), con i nomi veri dei permessi del programma.
 */

import { describe, expect, test } from 'vitest';
import { areaDelPermesso, ELENCO_AREE, permessiPerArea } from './permessiPerArea';

describe("l'area di un permesso si riconosce dal nome", () => {
    test.each([
        ['Sospendi utenti', 'utenti'],
        ['Visualizza condomini', 'condomini'],
        ['Approva commenti comunicazioni', 'comunicazioni'],
        ['Carica allegati segnalazioni', 'segnalazioni'],
        ['Elimina documenti archvio', 'archivio'],
        ['Pubblica scadenze in agenda', 'agenda'],
        ['Modifica anagrafiche', 'anagrafiche'],
        ['Registra il verbale sottoscritto', 'assemblee'],
        ['Gestisce le assemblee', 'assemblee'],
        ['Accesso pannello amministratore', 'pannello'],
        ['Importa dati', 'pannello'],
        ['Vede la storia delle schede', 'pannello'],
    ])('«%s» → %s', (nome, area) => {
        expect(areaDelPermesso(nome)).toBe(area);
    });
});

describe('i permessi divisi per area', () => {
    test("le aree vengono nell'ordine fisso, il pannello per primo, e quelle vuote non ci sono", () => {
        const aree = permessiPerArea([
            { name: 'Visualizza comunicazioni' },
            { name: 'Crea utenti' },
            { name: 'Accesso pannello amministratore' },
            { name: 'Crea comunicazioni' },
        ]);

        expect(aree.map((a) => a.titolo)).toEqual(['Pannello e impostazioni', 'Utenti', 'Comunicazioni']);
        expect(aree[2].permessi.map((p) => p.name)).toEqual(['Visualizza comunicazioni', 'Crea comunicazioni']);
    });

    test('nessun permesso, nessuna area', () => {
        expect(permessiPerArea([])).toEqual([]);
    });

    test('il menu delle aree le ha tutte e nove', () => {
        expect(ELENCO_AREE).toHaveLength(9);
        expect(ELENCO_AREE[0].titolo).toBe('Pannello e impostazioni');
    });
});

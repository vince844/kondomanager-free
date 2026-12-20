// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le colonne della finestra della stampa sono quelle del server: le stesse chiavi, nello stesso ordine, con gli stessi pesi (`CHIAVI` e `PESI` di
 * `app/Support/Elenchi/Colonne*.php`). Se il server ne aggiunge una, qui si vede.
 */

import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, test } from 'vitest';
import { colonneAnagrafiche, colonneCondomini, colonneFornitori, indirizzoCompleto } from './colonneDegliElenchi';

function delServer(classe: string): { chiavi: string[]; pesi: Record<string, number> } {
    const sorgente = readFileSync(resolve(process.cwd(), `app/Support/Elenchi/${classe}.php`), 'utf8');
    const chiavi = [...(sorgente.match(/const CHIAVI = \[([^\]]*)\]/)?.[1] ?? '').matchAll(/'([^']+)'/g)].map((m) => m[1]);
    const pesi = Object.fromEntries([...(sorgente.match(/const PESI = \[([^\]]*)\]/)?.[1] ?? '').matchAll(/'([^']+)' => (\d+)/g)].map((m) => [m[1], Number(m[2])]));
    return { chiavi, pesi };
}

describe('le colonne sono quelle del server', () => {
    test.each([
        ['ColonneCondomini', colonneCondomini],
        ['ColonneAnagrafiche', colonneAnagrafiche],
        ['ColonneFornitori', colonneFornitori],
    ])('%s', (classe, colonne) => {
        const server = delServer(classe);
        expect(server.chiavi.length).toBeGreaterThan(4);
        expect(colonne().map((c) => c.chiave)).toEqual(server.chiavi);
        expect(Object.fromEntries(colonne().map((c) => [c.chiave, c.peso]))).toEqual(server.pesi);
    });
});

describe('i valori dalle righe della pagina', () => {
    test('l\'indirizzo senza i pezzi che mancano', () => {
        expect(indirizzoCompleto('Via Roma 1', '20100', 'Milano', 'MI')).toBe('Via Roma 1, 20100 Milano (MI)');
        expect(indirizzoCompleto('Via Roma 1', null, '', null)).toBe('Via Roma 1');
        expect(indirizzoCompleto(null, null, 'Milano', 'MI')).toBe('Milano (MI)');
    });

    test('i condomini di una persona in ordine, il numero delle persone di un condominio, la categoria di un fornitore', () => {
        const condomini = colonneAnagrafiche().find((c) => c.chiave === 'condomini')!;
        expect(condomini.valore({ condomini: [{ nome: 'Via Verdi' }, { nome: 'Aurora' }] })).toBe('Aurora, Via Verdi');
        const persone = colonneCondomini().find((c) => c.chiave === 'persone')!;
        expect(persone.valore({ anagrafiche: [{}, {}, {}] })).toBe('3');
        const categoria = colonneFornitori().find((c) => c.chiave === 'categoria')!;
        expect(categoria.valore({ categoria: { name: 'Idraulico' } })).toBe('Idraulico');
        expect(categoria.valore({ categoria: null })).toBe('');
    });
});

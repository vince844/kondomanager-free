// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La chiusura in alto a destra di un cassetto o di una finestra è la crocetta, come nelle guide: niente scritta «Chiudi» accanto
 * (11/12/2026, dal telefono di Vincenzo: «al posto del testo chiudi si può mettere pulsante con la X come nelle guide?»).
 *
 * - Un `SheetClose` o un `DialogClose` con la X dentro non ha testo visibile: «Chiudi» resta solo per chi legge lo schermo (`sr-only`).
 * - Chi ha una chiusura sua in testa usa `CROCETTA` (`lib/finestre/pulsanti.ts`), così è uguale dappertutto.
 * - «Chiudi» e «Annulla» scritti restano nei pulsanti in fondo, accanto alle altre azioni: lì sono pulsanti come gli altri, non una crocetta.
 */

import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';
import { describe, expect, test } from 'vitest';
import { ancoraVecchio, elencoVuoto } from '@/lib/cartelleAncoraVecchie';

const RADICE = join(__dirname);

function sorgenti(cartella: string): string[] {
    return readdirSync(cartella).flatMap((nome) => {
        const percorso = join(cartella, nome);
        if (statSync(percorso).isDirectory()) return nome === 'node_modules' || nome === 'ui' ? [] : sorgenti(percorso);
        return nome.endsWith('.vue') ? [percorso] : [];
    });
}

/**
 * Le chiusure con la X dentro: `<SheetClose …>…<X …/>…</SheetClose>` e lo stesso con `DialogClose`. Restano fuori quelle `as-child`:
 * avvolgono un pulsante in fondo («Annulla» di `DeleteUser.vue`), che è un pulsante come gli altri.
 */
function chiusureConLaX(sorgente: string): string[] {
    return [...sorgente.matchAll(/<(SheetClose|DialogClose)\b((?:[^>"]|"[^"]*")*)>([\s\S]*?)<\/\1>/g)]
        .filter((m) => !/\bas-child\b/.test(m[2]))
        .map((m) => m[3])
        .filter((dentro) => /<X\b/.test(dentro));
}

/** Il testo che si vede: tolti `sr-only` e i tag. */
function testoVisibile(dentro: string): string {
    return dentro
        .replace(/<span class="sr-only">[^<]*<\/span>/g, '')
        .replace(/<[^>]+>/g, '')
        .trim();
}

// Le cartelle ancora nella grafica di prima restano fuori fino alla loro tappa della beta.5 (`lib/cartelleAncoraVecchie.ts`).
const FILE = sorgenti(RADICE)
    .map((percorso) => ({ nome: relative(RADICE, percorso), sorgente: readFileSync(percorso, 'utf8') }))
    .filter(({ nome }) => !ancoraVecchio(nome));

describe('La crocetta dei cassetti, come nelle guide', () => {
    // Le chiusure da contare sono ancora quasi tutte nelle cartelle di prima: la soglia vale con l'elenco vuoto.
    test.skipIf(!elencoVuoto)('ci sono chiusure da controllare, anche quella della «Storia» delle schede', () => {
        const conChiusure = FILE.filter((f) => chiusureConLaX(f.sorgente).length > 0).map((f) => f.nome);
        expect(conChiusure.length).toBeGreaterThan(5);
        expect(conChiusure).toContain('components/registroModifiche/StoriaCassetto.vue');
    });

    test('nessuna chiusura con la X ha la scritta «Chiudi» accanto', () => {
        const conLaScritta = FILE.flatMap((f) => chiusureConLaX(f.sorgente).filter((dentro) => testoVisibile(dentro) !== '').map(() => f.nome));
        expect(conLaScritta).toEqual([]);
    });

    test.skipIf(ancoraVecchio('components/impostazioni/errori/FinestraDellErrore.vue'))('la finestra dell\'errore chiude con la stessa crocetta', () => {
        const errore = FILE.find((f) => f.nome === 'components/impostazioni/errori/FinestraDellErrore.vue')!;
        expect(errore.sorgente).toMatch(/data-testid="chiudi-errore" :class="CROCETTA"/);
    });
});

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La larghezza di un testo nel carattere della pagina, per le prove che misurano una riga senza il browser: le larghezze delle lettere di un file `woff`
 * di `@fontsource` (le tabelle `head`, `hhea`, `hmtx`, `cmap` formato 4), senza le coppie di crenatura. La parola vera è un poco più stretta, quindi la
 * misura sta dalla parte sicura. È il calcolo di `GestionaleHeaderMisura.test.ts`, messo qui perché lo usino anche le altre prove.
 */
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { inflateSync } from 'node:zlib';

export const radiceDelProgetto = join(__dirname, '../../..');

/** La funzione che misura un testo, in pixel, a una data grandezza, nel carattere del file. */
export function carattere(file: string): (testo: string, px: number) => number {
    const b = readFileSync(file);
    const tabelle: Record<string, Buffer> = {};
    for (let i = 0; i < b.readUInt16BE(12); i++) {
        const o = 44 + i * 20;
        const [inizio, compressa, intera] = [b.readUInt32BE(o + 4), b.readUInt32BE(o + 8), b.readUInt32BE(o + 12)];
        const dati = b.subarray(inizio, inizio + compressa);
        tabelle[b.toString('ascii', o, o + 4)] = compressa < intera ? inflateSync(dati) : dati;
    }
    const { head, hhea, hmtx, cmap } = tabelle;
    const unita = head.readUInt16BE(18);
    const metriche = hhea.readUInt16BE(34);
    let sotto = 0;
    for (let i = 0; i < cmap.readUInt16BE(2); i++) {
        const posto = cmap.readUInt32BE(8 + i * 8);
        if (cmap.readUInt16BE(4 + i * 8) === 3 && cmap.readUInt16BE(posto) === 4) sotto = posto;
    }
    const segmenti = cmap.readUInt16BE(sotto + 6) / 2;
    const glifo = (c: number): number => {
        for (let i = 0; i < segmenti; i++) {
            if (c > cmap.readUInt16BE(sotto + 14 + i * 2)) continue;
            const inizio = cmap.readUInt16BE(sotto + 16 + segmenti * 2 + i * 2);
            if (c < inizio) return 0;
            const delta = cmap.readInt16BE(sotto + 16 + segmenti * 4 + i * 2);
            const dove = sotto + 16 + segmenti * 6 + i * 2;
            const salto = cmap.readUInt16BE(dove);
            if (salto === 0) return (c + delta) & 0xffff;
            const g = cmap.readUInt16BE(dove + salto + (c - inizio) * 2);
            return g === 0 ? 0 : (g + delta) & 0xffff;
        }
        return 0;
    };
    const avanzo = (g: number) => hmtx.readUInt16BE(4 * Math.min(g, metriche - 1));

    return (testo, px) => ([...testo].reduce((somma, ch) => somma + avanzo(glifo(ch.codePointAt(0) ?? 0)), 0) / unita) * px;
}

/** Instrument Sans, il carattere della pagina, con il suo peso: 400 normale, 500 `font-medium`, 700 `font-bold`. */
export const instrumentSans = (peso: 400 | 500 | 700) =>
    carattere(join(radiceDelProgetto, `node_modules/@fontsource/instrument-sans/files/instrument-sans-latin-${peso}-normal.woff`));

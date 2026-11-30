// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Gli elenchi del gestionale col tema scuro: la tabella delle fatture, delle deleghe F24, dei giroconti, degli incassi, dei pagamenti e del libro giornale
 * restava una lastra bianca. Ogni classe chiara della tabella, delle sue colonne, della barra e del dettaglio aperto ha la coppia scura nella stessa stringa,
 * e così i badge del tipo e dello stato che il libro giornale, il registro di contabilità e il mastrino hanno in comune.
 *
 * Che cosa non copre: il contrasto vero a video, e le finestre che le azioni di riga aprono.
 */
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';
import { describe, expect, test } from 'vitest';
import { badgeBase, COLORI_CATEGORIA, COLORI_STATO } from '@/components/gestionale/movimenti/scritture/columns';
import { chiareSenzaCoppia, righeSenzaCoppiaScura } from '@/test/coppieTemaScuro';

const GESTIONALE = __dirname;
const leggi = (file: string) => readFileSync(join(GESTIONALE, file), 'utf8');

/** Le tabelle che restavano bianche, con le loro colonne e ciò che mostrano dentro. */
const FILE = [
    'movimenti/fatture/DataTable.vue',
    'movimenti/fatture/columns.ts',
    'movimenti/f24/Datatable.vue',
    'movimenti/f24/DataTableToolbar.vue',
    'movimenti/f24/columns.ts',
    'movimenti/giroconti/Datatable.vue',
    'movimenti/giroconti/columns.ts',
    'movimenti/incassi/DataTable.vue',
    'movimenti/incassi/columns.ts',
    'movimenti/pagamenti/Datatable.vue',
    'movimenti/pagamenti/DataTableToolbar.vue',
    'movimenti/pagamenti/columns.ts',
    'movimenti/scritture/Datatable.vue',
    'movimenti/scritture/columns.ts',
    'movimenti/scritture/RigheEspanse.vue',
];

/** Tutti i file `Datatable*.vue` (o `DataTable*.vue`) sotto `components/gestionale`. */
function tabelle(cartella: string): string[] {
    return readdirSync(cartella).flatMap((nome) => {
        const percorso = join(cartella, nome);
        if (statSync(percorso).isDirectory()) return tabelle(percorso);

        return /^datatable.*\.vue$/i.test(nome) ? [relative(GESTIONALE, percorso)] : [];
    });
}

describe('gli elenchi del gestionale nel tema scuro', () => {
    test.each(FILE)('%s non ha classi chiare senza la coppia scura', (file) => {
        expect(righeSenzaCoppiaScura(leggi(file), { vue: file.endsWith('.vue') })).toEqual([]);
    });

    test('nessun file delle tabelle ha un fondo bianco senza il suo scuro', () => {
        const file = tabelle(GESTIONALE);
        const bianchi = file.flatMap((f) => righeSenzaCoppiaScura(leggi(f))
            .filter((riga) => /(^|\s|:)bg-white(\/\d+)?(\s|$)/.test(riga))
            .map((riga) => `${f}:${riga}`));

        // Una guardia che non trova i file passa sempre.
        expect(file.length).toBeGreaterThan(40);
        expect(bianchi).toEqual([]);
    });
});

describe('i badge del tipo e dello stato (libro giornale, registro di contabilità, mastrino)', () => {
    const badge = [
        ...Object.entries(COLORI_CATEGORIA).map(([nome, classi]) => [`tipo ${nome}`, classi]),
        ...Object.entries(COLORI_STATO).map(([nome, classi]) => [`stato ${nome}`, classi]),
    ];

    test.each(badge)('%s ha fondo, scritta e bordo scuri', (_, classi) => {
        const tutte = `${badgeBase} ${classi}`;
        expect(chiareSenzaCoppia(tutte)).toEqual([]);
        expect(classi).toMatch(/(^|\s)dark:bg-[a-z]+-\d+/);
        expect(classi).toMatch(/(^|\s)dark:text-[a-z]+-[23]00(\s|$)/);
        expect(classi).toMatch(/(^|\s)dark:border-[a-z]+-\d+/);
    });

    test('il registro di contabilità e il mastrino prendono i colori dal libro giornale', () => {
        for (const file of ['registroContabilita/columns.ts', 'registroContabilita/RigaEspansa.vue', 'mastrino/columns.ts', 'mastrino/RigaEspansa.vue']) {
            expect(leggi(`movimenti/${file}`)).toMatch(/COLORI_STATO[\s\S]*from '\.\.\/scritture\/columns'|from '\.\.\/scritture\/columns'[\s\S]*COLORI_STATO/);
        }
    });
});

describe('le scritte scure hanno la coppia anche dentro le scelte', () => {
    // L'importo di una fattura da pagare restava quasi invisibile: la scritta scura stava in una scelta dentro una stringa composta,
    // che il controllo delle coppie legge come un blocco solo. Qui si guarda ogni stringa, anche le interne.
    test.each(FILE)('%s: nessun testo slate/gray 800–900 senza la coppia scura', (file) => {
        const stringhe = [...leggi(file).matchAll(/'([^'\n]*)'|"([^"\n]*)"/g)].map((m) => m[1] ?? m[2] ?? '');
        const senza = stringhe.filter((s) => /(?<![:\w-])text-(slate|gray)-(800|900)(?![\w/-])/.test(s) && !/dark:text-/.test(s));
        expect(senza).toEqual([]);
    });
});

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 412 (h), la seconda metà: nelle due barre del fornitore, al telefono, i pulsanti vanno a capo e non escono.
 *
 * Fino alla 1.13.0-beta.4 la proteggevano due prove di `testoSulColorePrimario.test.ts` sulle barre delle tabelle vecchie
 * (`components/fornitori/{anagrafiche,documenti}/DataTableToolbar.vue`): `flex-wrap`, e nessun pulsante largo tutta la riga
 * (`w-full lg:w-auto`). Le tabelle vecchie non ci sono più: i referenti e i documenti del fornitore hanno le pagine della grafica
 * nuova, che vanno a capo in un altro modo (`flex-col` al telefono, `sm:flex-row` dallo schermo piccolo in su). Questa prova
 * guarda le pagine nuove; `testoSulColorePrimario.test.ts` resta quello di F.
 *
 * - la riga della ricerca e del pulsante va a capo al telefono (`flex-col` con `sm:flex-row`, o `flex-wrap`);
 * - il pulsante («Aggiungi referente», «Carica documento») non è largo tutta la riga e non si stringe (`shrink-0`);
 * - nei documenti, la barra delle azioni sugli elementi scelti (`BarraSceltaElenco`) va a capo anche lei, con le sue azioni.
 *
 * Che cosa non copre: l'aspetto a video a 390 punti; le classi composte nello script.
 */
import { readFileSync } from 'node:fs';
import { describe, expect, test } from 'vitest';

function template(file: string): string {
    const sorgente = readFileSync(`resources/js/${file}`, 'utf8');

    return sorgente.slice(sorgente.indexOf('<template>'));
}

/** Le classi statiche dei tag che si aprono nel pezzo dato. */
function classiDeiTag(pezzo: string, nome: string): string[][] {
    return [...pezzo.matchAll(new RegExp(`<${nome}\\b[^>]*>`, 'g'))].map((m) => (m[0].match(/\sclass="([^"]*)"/)?.[1] ?? '').split(/\s+/));
}

/** Le classi statiche del tag che contiene il segno. */
function classiDelTag(sorgente: string, segno: string): string[] {
    const dove = sorgente.indexOf(segno);
    expect(dove, `${segno} non c'è`).toBeGreaterThan(-1);
    const tag = sorgente.slice(sorgente.lastIndexOf('<', dove), sorgente.indexOf('>', dove) + 1);

    return (tag.match(/\sclass="([^"]*)"/)?.[1] ?? '').split(/\s+/);
}

const vaACapo = (classi: string[]) => classi.includes('flex-wrap') || (classi.includes('flex-col') && classi.includes('sm:flex-row'));

const BARRE = [
    { barra: 'referenti', file: 'pages/fornitori/anagrafiche/AnagraficheList.vue', inizio: 'data-barra-referenti', pulsante: 'data-azione="aggiungi-referente"' },
    { barra: 'documenti', file: 'pages/fornitori/documenti/DocumentiList.vue', inizio: '<BarraSceltaElenco', pulsante: 'data-azione="carica-documento"' },
];

describe('Coda 412 (h) — le barre del fornitore al telefono', () => {
    test.each(BARRE)('la barra «$barra» va a capo al telefono, e il pulsante non è largo tutta la riga', ({ file, inizio, pulsante }) => {
        const t = template(file);
        const da = t.indexOf(inizio);
        const a = t.indexOf(pulsante);
        expect(da, `${inizio} non c'è`).toBeGreaterThan(-1);
        expect(a, `${pulsante} non c'è`).toBeGreaterThan(da);

        // Fra l'inizio della barra e il pulsante, la riga che tiene la ricerca e il pulsante va a capo.
        expect(classiDeiTag(t.slice(da, a), 'div').some(vaACapo)).toBe(true);

        const classiPulsante = classiDelTag(t, pulsante);
        expect(classiPulsante).not.toContain('w-full');
        expect(classiPulsante.join(' ')).not.toMatch(/(^|\s)w-full lg:w-auto/);
        expect(classiPulsante).toContain('shrink-0');
    });

    test('nei documenti, la barra delle azioni sugli elementi scelti va a capo, e le sue azioni anche', () => {
        expect(template('pages/fornitori/documenti/DocumentiList.vue')).toContain('<BarraSceltaElenco');

        const t = template('components/moderazione/BarraSceltaElenco.vue');
        expect(classiDelTag(t, 'data-barra-blocco')).toContain('flex-wrap');
        // Il contenitore delle azioni (lo `slot`) ha il suo `flex-wrap`.
        const slot = t.indexOf('<slot');
        expect(slot).toBeGreaterThan(-1);
        expect(classiDeiTag(t.slice(0, slot), 'div').at(-1)).toContain('flex-wrap');
    });
});

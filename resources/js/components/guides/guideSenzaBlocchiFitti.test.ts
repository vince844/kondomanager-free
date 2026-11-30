// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le guide a cassetto sono a schema: nessun blocco di testo fitto (Coda 812).
 *
 * Un blocco è il testo che si legge di un <p>, <li>, <td>, <dd> o <span>, commenti e tag tolti: oltre 350 caratteri si
 * spezza in passi numerati, elenchi corti, righe di casi o riquadri da aprire. Il testo di un elenco, di un paragrafo,
 * di una voce o di una cella annidati si conta nel loro blocco, non due volte.
 *
 * Il modello si legge con il parser di Vue, che conosce attributi e commenti. Una frase lunga scritta come stringa
 * (nei dati di un `v-for`, in un attributo, in `{{ }}` o nello script) non passa dal testo dei tag: la si guarda a parte.
 * Il testo importato da un altro file (per esempio `GUIDA_INTERESSI_EREDI`) qui non si vede.
 */
import { describe, expect, test } from 'vitest';
import fs from 'node:fs';
import path from 'node:path';
import { parse } from '@vue/compiler-sfc';

const cartellaGuide = 'resources/js/components/guides';
const SOGLIA = 350;

/** I tag di cui si misura il testo. */
const BLOCCHI = new Set(['p', 'li', 'td', 'dd', 'span']);
/** I tag annidati che hanno un testo loro: non si contano in quello del blocco che li contiene. */
const A_SE = new Set(['p', 'li', 'td', 'dd', 'ul', 'ol', 'table']);

interface Nodo {
    type: number;
    tag?: string;
    content?: unknown;
    children?: Nodo[];
    props?: Array<{ type: number; name: string; value?: { content: string }; exp?: { content: string } }>;
    loc: { start: { line: number } };
}

// I tipi di nodo del parser di Vue.
const ELEMENTO = 1;
const TESTO = 2;
const INTERPOLAZIONE = 5;
const ATTRIBUTO = 6;
const DIRETTIVA = 7;

function testo(nodo: Nodo): string {
    if (nodo.type === TESTO) return String(nodo.content);
    if (nodo.type === INTERPOLAZIONE) return '…';
    if (nodo.type !== ELEMENTO) return '';
    return (nodo.children ?? []).map((f) => (f.type === ELEMENTO && A_SE.has(f.tag ?? '') ? ' ' : testo(f))).join('');
}

const stringi = (s: string) => s.replace(/\s+/g, ' ').trim();

/** Le stringhe fra apici di un pezzo di codice (script, espressione di un attributo o di `{{ }}`), commenti esclusi. */
function stringheDi(codice: string): string[] {
    const pulito = codice.replace(/\/\*[\s\S]*?\*\//g, ' ').replace(/(^|\s)\/\/.*$/gm, '$1');
    return [...pulito.matchAll(/'((?:\\.|[^'\\\n])*)'|"((?:\\.|[^"\\\n])*)"|`((?:\\.|[^`\\])*)`/g)].map((m) => m[1] ?? m[2] ?? m[3] ?? '');
}

function rilievi(sorgente: string): string[] {
    const { descriptor } = parse(sorgente);
    const ast = descriptor.template?.ast as unknown as Nodo | undefined;
    const trovati: string[] = [];
    const scritte = [descriptor.script?.content, descriptor.scriptSetup?.content].flatMap((codice) => (codice ? stringheDi(codice) : []));
    const visita = (nodo: Nodo) => {
        if (nodo.type === ELEMENTO && BLOCCHI.has(nodo.tag ?? '')) {
            const letto = stringi(testo(nodo));
            if (letto.length > SOGLIA) trovati.push(`riga ${nodo.loc.start.line}, <${nodo.tag}> di ${letto.length} caratteri: ${letto.slice(0, 90)}…`);
        }
        if (nodo.type === INTERPOLAZIONE) scritte.push(...stringheDi((nodo.content as { content: string }).content));
        for (const prop of nodo.props ?? []) {
            if (prop.type === DIRETTIVA && prop.exp) scritte.push(...stringheDi(prop.exp.content));
            if (prop.type === ATTRIBUTO && prop.name !== 'class' && prop.value) scritte.push(prop.value.content);
        }
        (nodo.children ?? []).forEach(visita);
    };
    (ast?.children ?? []).forEach(visita);
    const lunghe = scritte.map(stringi).filter((s) => s.length > SOGLIA).map((s) => `stringa di ${s.length} caratteri: ${s.slice(0, 90)}…`);
    return [...trovati, ...lunghe];
}

const guide = fs.readdirSync(cartellaGuide).filter((f) => f.endsWith('.vue')).map((f) => path.join(cartellaGuide, f));

describe('guide a cassetto — niente blocchi di testo fitto', () => {
    test('le guide da guardare ci sono (la guardia non si svuota da sola)', () => {
        expect(guide.length).toBeGreaterThan(40);
    });

    test.each(guide)('%s', (file) => {
        expect(rilievi(fs.readFileSync(file, 'utf8')), `${file} ha un blocco oltre ${SOGLIA} caratteri`).toEqual([]);
    });

    test('la guardia morde: un paragrafo, una voce, una cella o una stringa lunghi si trovano; un elenco di voci corte no', () => {
        const lungo = 'parola '.repeat(60);
        const corto = 'parola '.repeat(30);
        const sfc = (modello: string) => `<template>${modello}</template>`;
        expect(rilievi(sfc(`<p>${lungo}</p>`))).toHaveLength(1);
        expect(rilievi(sfc(`<li><strong>${corto}</strong> ${corto}</li>`))).toHaveLength(1);
        expect(rilievi(sfc(`<table><tr><td>${lungo}</td></tr></table>`))).toHaveLength(1);
        expect(rilievi(sfc(`<span v-for="r in ['${lungo}']">{{ r }}</span>`))).toHaveLength(1);
        expect(rilievi(`<script setup lang="ts">const r = '${lungo}';</script><template><span>{{ r }}</span></template>`)).toHaveLength(1);
        expect(rilievi(sfc(`<ul><li>${corto}<ul><li>${corto}</li></ul></li></ul><!-- ${lungo} -->`))).toEqual([]);
        expect(rilievi(sfc(`<div><p>${corto}</p><p>${corto}</p></div>`))).toEqual([]);
    });
});

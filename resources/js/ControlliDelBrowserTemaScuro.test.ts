// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Due regole di `resources/css/custom.css` per i controlli che nel tema scuro restavano chiari.
 *
 * - Coda 867: i campi di `VueDatePicker` (anagrafiche, esercizi, gestioni, fornitori…) e il calendario che aprono. La libreria dà loro la classe
 *   `dp__theme_light` quando la pagina non chiede altro: nel tema scuro il foglio del programma ne ridefinisce le variabili `--dp-*`, tutte quelle che la
 *   libreria dichiara per il chiaro, così nessuna resta chiara. Vale per tutti i campi, anche quelli che arriveranno.
 * - Coda 863: le scelte tonde del browser (`<input type="radio">`). Senza `color-scheme` il browser le disegna per un fondo chiaro, e sul fondo scuro
 *   quelle non scelte sembrano piene. Lo schema scuro vale per le sole scelte tonde, non per tutta la pagina.
 *
 * Che cosa non copre: come il browser disegna davvero (si guarda a video nei due temi).
 */
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import postcss, { type Root } from 'postcss';
import { describe, expect, test } from 'vitest';

const leggi = (file: string) => postcss.parse(readFileSync(join(__dirname, file), 'utf8'));
const foglio = leggi('../css/custom.css');
const libreria = leggi('../../node_modules/@vuepic/vue-datepicker/dist/main.css');

/** Le dichiarazioni (proprietà → valore) delle regole fuori da ogni `@media` che hanno esattamente quel selettore. */
function dichiarazioni(albero: Root, selettore: string): Record<string, string> {
    const trovate: Record<string, string> = {};
    albero.walkRules((regola) => {
        if (regola.parent?.type === 'atrule') return;
        if (!regola.selectors.map((s) => s.replace(/\s+/g, ' ').trim()).includes(selettore)) return;
        regola.walkDecls((d) => { trovate[d.prop] = d.value; });
    });

    return trovate;
}

const BIANCO = /^(#fff(fff)?|white|rgb\(255[ ,]+255[ ,]+255\)|hsl\(0 0% 100%\))$/i;

describe('Coda 867 — i campi di VueDatePicker restano scuri nel tema scuro', () => {
    const chiaro = Object.keys(dichiarazioni(libreria, '.dp__theme_light')).filter((p) => p.startsWith('--dp-'));
    const scuro = dichiarazioni(foglio, 'html.dark .dp__theme_light');

    test('il foglio ridefinisce nel tema scuro ogni variabile del tema chiaro della libreria', () => {
        // La libreria dichiara davvero le variabili che ci si aspetta (se cambiasse, questa prova lo direbbe).
        expect(chiaro.length).toBeGreaterThan(20);
        expect(chiaro).toEqual(expect.arrayContaining(['--dp-background-color', '--dp-text-color', '--dp-border-color', '--dp-menu-border-color', '--dp-hover-color', '--dp-disabled-color']));

        expect(chiaro.filter((variabile) => scuro[variabile] === undefined)).toEqual([]);
    });

    test('lo sfondo, i bordi e i giorni spenti non sono bianchi, e il testo non è quello scuro del chiaro', () => {
        for (const variabile of ['--dp-background-color', '--dp-border-color', '--dp-menu-border-color', '--dp-hover-color', '--dp-disabled-color']) {
            expect(scuro[variabile], variabile).toBeDefined();
            expect(scuro[variabile], variabile).not.toMatch(BIANCO);
        }
        expect(scuro['--dp-text-color']).not.toBe(dichiarazioni(libreria, '.dp__theme_light')['--dp-text-color']);
    });

    test('il giorno scelto ha il colore primario del programma, e il suo testo quello che ci va sopra', () => {
        expect(scuro['--dp-primary-color']).toBe('var(--primary)');
        expect(scuro['--dp-primary-text-color']).toBe('var(--primary-foreground)');
    });
});

describe('Coda 863 — le scelte tonde nel tema scuro', () => {
    test('le scelte tonde, e solo loro, hanno lo schema scuro del browser', () => {
        expect(dichiarazioni(foglio, "html.dark input[type='radio']")['color-scheme']).toBe('dark');
    });

    test('lo schema scuro non vale per tutta la pagina: gli altri campi nativi restano come sono', () => {
        for (const file of ['../css/custom.css', '../css/app.css']) {
            leggi(file).walkDecls('color-scheme', (d) => {
                const selettore = (d.parent as { selector?: string }).selector ?? '';
                expect(selettore.replace(/\s+/g, ' ').trim(), `${file}: ${selettore}`).toBe("html.dark input[type='radio']");
            });
        }
    });
});

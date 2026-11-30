// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 655, «Fatture passive»:
 * - col tema scuro le card dei numeri e i riquadri erano bianchi: ogni classe chiara della pagina e della barra ha la coppia scura;
 * - al telefono la pagina scorreva di lato: la riga dei filtri non andava mai a capo (ricerca, stato e date a larghezza fissa) e nemmeno i tre pulsanti a
 *   destra. Sotto `sm` vanno a capo; da `sm` in su restano come sono.
 *
 * La prova legge le classi: le larghezze vere si guardano a video, a 375 e a 1024 px.
 */
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, test } from 'vitest';
import { righeSenzaCoppiaScura } from '@/test/coppieTemaScuro';

const leggi = (file: string) => readFileSync(join(__dirname, '../../../..', file), 'utf8');
const PAGINA = 'pages/gestionale/movimenti/fatture/FatturaRegisterList.vue';
const BARRA = 'components/gestionale/movimenti/fatture/DataTableToolbar.vue';

describe('«Fatture passive» nel tema scuro', () => {
    test.each([PAGINA, BARRA])('%s non ha classi chiare senza la coppia scura', (file) => {
        expect(righeSenzaCoppiaScura(leggi(file))).toEqual([]);
    });
});

describe('«Fatture passive» al telefono', () => {
    const barra = leggi(BARRA);
    const classiDi = (segno: string) => {
        const m = barra.match(new RegExp(`data-testid="${segno}"[^>]*?class="([^"]*)"`));
        expect(m, segno).not.toBeNull();

        return m![1].split(/\s+/);
    };

    test('la riga dei filtri va a capo sotto sm, e da sm in su resta com\'era', () => {
        expect(classiDi('riga-dei-filtri')).toEqual(expect.arrayContaining(['flex-wrap', 'sm:flex-nowrap', 'min-w-0', 'sm:min-w-min']));
        expect(classiDi('riga-dei-filtri')).not.toContain('flex-nowrap');
        expect(classiDi('riga-dei-filtri')).not.toContain('min-w-min');
    });

    test('ricerca, stato e date prendono tutta la riga sotto sm', () => {
        expect(classiDi('ricerca-fatture')).toEqual(expect.arrayContaining(['w-full', 'sm:min-w-[140px]', 'sm:max-w-[250px]']));
        expect(barra).toContain('class="h-8 w-full sm:w-[170px] shrink-0 text-xs style-chooser"');
        expect(barra).toContain('class="h-8 justify-start text-left font-normal text-xs w-full sm:w-[210px] shrink-0"');
    });

    test('anche i tre pulsanti a destra vanno a capo sotto sm', () => {
        expect(classiDi('pulsanti-fatture')).toEqual(expect.arrayContaining(['flex-wrap', 'sm:flex-nowrap']));
    });
});

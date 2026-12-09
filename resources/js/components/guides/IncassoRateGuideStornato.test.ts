// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La guida dell'incasso dice lo stornato nell'elenco (1.13.0-beta.2): «Stornato» e niente «Storna» anche per l'incasso di un esercizio
 * approvato o bloccato, che lì resta com'era (decisione 1081); il filtro, la card e il giornale lo contano; «Fuori ordine, non dichiarata» non lo mostra.
 * La riga porta la sua prova, e i nomi fra virgolette sono quelli della pagina.
 *
 * Che cosa non copre: il comportamento, che provano `Beta2_113FiltriDelloStornatoTest.php` e `IncassoStornatoNellElenco.test.ts`.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, test } from 'vitest';

const leggi = (percorso: string) => readFileSync(resolve(process.cwd(), percorso), 'utf8');
const guida = leggi('resources/js/components/guides/IncassoRateGuide.vue');

describe('la guida dell\'incasso: lo stornato nell\'elenco', () => {
    test('la riga dice che cosa vede l\'amministratore', () => {
        expect(guida).toContain('Nell\'elenco l\'incasso stornato dice «Stornato» e non offre più «Storna», anche quando è di un esercizio approvato o bloccato');
        expect(guida).toContain('il filtro «Stornata», la card degli stornati e il giornale lo contano, e «Fuori ordine, non dichiarata» non lo mostra.');
    });

    test('i nomi fra virgolette sono quelli della pagina', () => {
        expect(leggi('resources/js/components/gestionale/movimenti/incassi/columns.ts')).toContain('label: \'Stornato\'');
        expect(leggi('resources/js/components/gestionale/movimenti/incassi/DataTableRowActions.vue')).toContain('<RotateCcw class="w-4 h-4 mr-2" /> Storna');
        expect(leggi('resources/js/components/gestionale/movimenti/incassi/DataTableToolbar.vue')).toContain('annullata: \'Stornata\', fuori_ordine: \'Fuori ordine, non dichiarata\'');
    });

    test('la prova: il file e la riga esistono, e la riga contiene il testo', () => {
        const prove = [...guida.matchAll(/<!-- prova: ([^\s:]+):(\d+) «([^»]+)» -->/g)].filter((p) => p[1].endsWith('IncassoRateService.php'));
        expect(prove).toHaveLength(1);
        const [, file, riga, testo] = prove[0];
        expect(leggi(file).split('\n')[Number(riga) - 1]).toContain(testo);
    });
});

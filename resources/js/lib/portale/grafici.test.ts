// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I dati e le opzioni del grafico «Mese per mese» del portale: `resources/js/lib/portale/grafici.ts`. Il grafico «Le rate dell'anno» e quello
 * piccolo della Casa sono usciti (decisione 1525 (3), tappa 14): al loro posto c'è la linea del tempo, e le loro funzioni con loro.
 *
 * I colori arrivano dal componente, letti dal tema: `colori` ha `pagato`, `zero`, `testo`, `griglia`. Gli importi arrivano in centesimi; a
 * Chart.js si passano in euro, e la divisione per cento sta solo qui, per il disegno.
 *
 * - `datiDeiMesi(mesi, colori)`: `labels` = le `etichetta` dei mesi, un dataset con gli importi in euro, colore `pagato`.
 * - `opzioniDelGrafico(colori, { compatto, impilato })`: legenda spenta, l'altezza data dal contenitore (`maintainAspectRatio: false`), il
 *   riquadro al passaggio con l'importo all'italiana («€ 312,00»), l'asse delle cifre nascosto se `compatto`, la linea dello zero con
 *   `colori.zero`, `stacked` sui due assi se `impilato`; le etichette dell'asse x mai inclinate e tutte scritte (`maxRotation: 0`,
 *   `autoSkip: false`).
 * - Non ci sono più le funzioni del grafico tolto.
 */

import { describe, expect, test, vi } from 'vitest';
import { posizioneDiProva } from './casiDiProva';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) => `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));

const grafici = await import('./grafici');
const { datiDeiMesi, opzioniDelGrafico } = grafici;

const COLORI = {
    pagato: 'rgb(16, 185, 129)',
    zero: 'rgb(15, 23, 42)',
    testo: 'rgb(100, 116, 139)',
    griglia: 'rgb(226, 232, 240)',
};
const SPAZIO_FISSO = String.fromCharCode(160);
const piano = (t: unknown) => ([] as unknown[]).concat(t).join(' ').split(SPAZIO_FISSO).join(' ');

describe('«Mese per mese»', () => {
    test('dodici barre, in euro, del colore del versato', () => {
        const mesi = posizioneDiProva(6)!.mesi;
        const dati = datiDeiMesi(mesi, COLORI);

        expect(dati.labels).toEqual(['dic', 'gen', 'feb', 'mar', 'apr', 'mag', 'giu', 'lug', 'ago', 'set', 'ott', 'nov']);
        expect(dati.datasets).toHaveLength(1);
        expect(dati.datasets[0].data).toEqual([0, 0, 0, 312, 0, 0, 312, 450, 0, 312, 0, 0]);
        expect(new Set(([] as unknown[]).concat(dati.datasets[0].backgroundColor))).toEqual(new Set([COLORI.pagato]));
    });
});

describe('le opzioni di Chart.js', () => {
    const contesto = (euro: number) => ({ raw: euro, parsed: { x: 0, y: euro }, formattedValue: String(euro), dataIndex: 0, datasetIndex: 0, label: 'Rata 1', dataset: { label: 'portale.grafici.versato', data: [euro] } });

    test('nessuna legenda e l\'altezza data dal contenitore', () => {
        for (const forma of [{ compatto: true, impilato: false }, { compatto: false, impilato: true }, { compatto: false, impilato: false }]) {
            const opzioni = opzioniDelGrafico(COLORI, forma);

            expect(opzioni.plugins.legend.display).toBe(false);
            expect(opzioni.maintainAspectRatio).toBe(false);
        }
    });

    test('il riquadro al passaggio dice l\'importo all\'italiana', () => {
        const etichetta = opzioniDelGrafico(COLORI, { compatto: false, impilato: true }).plugins.tooltip.callbacks.label;

        expect(piano(etichetta(contesto(312) as never))).toContain('€ 312,00');
        expect(piano(etichetta(contesto(1386) as never))).toContain('€ 1.386,00');
        expect(piano(etichetta(contesto(245.5) as never))).toContain('€ 245,50');
    });

    test('le etichette dell\'asse x non si inclinano e si scrivono tutte (giro di correzioni 1)', () => {
        for (const forma of [{ compatto: true, impilato: false }, { compatto: false, impilato: true }]) {
            const ticks = opzioniDelGrafico(COLORI, forma).scales.x.ticks;

            expect(ticks.maxRotation, JSON.stringify(forma)).toBe(0);
            expect(ticks.autoSkip, JSON.stringify(forma)).toBe(false);
        }
    });

    test('compatto: l\'asse delle cifre non si vede', () => {
        expect(opzioniDelGrafico(COLORI, { compatto: true, impilato: false }).scales.y.display).toBe(false);
        expect(opzioniDelGrafico(COLORI, { compatto: false, impilato: false }).scales.y.display).not.toBe(false);
    });

    test('la linea dello zero ha il suo colore, le altre quello della griglia', () => {
        const colore = opzioniDelGrafico(COLORI, { compatto: false, impilato: true }).scales.y.grid.color;

        expect(colore({ tick: { value: 0 } } as never)).toBe(COLORI.zero);
        expect(colore({ tick: { value: 300 } } as never)).not.toBe(COLORI.zero);
    });

    test('impilato: le serie stanno una sopra l\'altra sui due assi', () => {
        const impilato = opzioniDelGrafico(COLORI, { compatto: false, impilato: true }).scales;
        const no = opzioniDelGrafico(COLORI, { compatto: false, impilato: false }).scales;

        expect(impilato.x.stacked).toBe(true);
        expect(impilato.y.stacked).toBe(true);
        expect(Boolean(no.x.stacked)).toBe(false);
        expect(Boolean(no.y.stacked)).toBe(false);
    });
});

describe('il grafico «Le rate dell\'anno» è uscito (1525 (3))', () => {
    test('le sue funzioni non ci sono più', () => {
        for (const nome of ['datiDelleRateDellAnno', 'datiDelleRateNellaCasa', 'etichettaDelleRate', 'coloreDelloStato', 'ETICHETTE_TUTTE_FINO_A']) {
            expect(nome in grafici, nome).toBe(false);
        }
    });
});

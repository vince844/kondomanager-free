// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { coloreDelTema, scuro } from '@/lib/gestionale/tesoreria/temaDelGrafico';
import type { VersatoNelMese } from '@/types/portale';

export interface ColoriDelGraficoPortale {
    pagato: string;
    zero: string;
    testo: string;
    griglia: string;
}

export function coloriDelGraficoDelPortale(): ColoriDelGraficoPortale {
    const buio = scuro();

    return {
        pagato: buio ? 'rgb(52, 211, 153)' : 'rgb(16, 185, 129)',
        zero: coloreDelTema('--muted-foreground', buio ? 'rgb(148, 163, 184)' : 'rgb(100, 116, 139)'),
        testo: coloreDelTema('--muted-foreground', buio ? 'rgb(148, 163, 184)' : 'rgb(100, 116, 139)'),
        griglia: coloreDelTema('--border', buio ? 'rgb(30, 41, 59)' : 'rgb(226, 232, 240)'),
    };
}

const inEuro = (centesimi: number): number => centesimi / 100;

const numeroItaliano = (valore: number, decimali: number): string =>
    new Intl.NumberFormat('it-IT', {
        minimumFractionDigits: decimali,
        maximumFractionDigits: decimali,
        useGrouping: 'always',
    } as Intl.NumberFormatOptions).format(valore);

export function datiDeiMesi(mesi: ReadonlyArray<VersatoNelMese>, colori: ColoriDelGraficoPortale) {
    return {
        labels: mesi.map((m) => m.etichetta),
        datasets: [
            {
                data: mesi.map((m) => inEuro(m.importo)),
                backgroundColor: colori.pagato,
                borderRadius: 4,
                maxBarThickness: 28,
            },
        ],
    };
}

/**
 * Le opzioni del grafico «Mese per mese» (l'unico grafico a barre del portale: «Le rate dell'anno» è uscito con la decisione 1525 (3), al suo
 * posto c'è la linea del tempo della Casa).
 */
export function opzioniDelGrafico(
    colori: ColoriDelGraficoPortale,
    { compatto, impilato }: { compatto: boolean; impilato: boolean },
) {
    const font = { size: 12 };

    return {
        responsive: true,
        maintainAspectRatio: false,
        animation: false as const,
        plugins: {
            legend: { display: false },
            tooltip: {
                titleFont: font,
                bodyFont: font,
                callbacks: {
                    label: (voce: { raw?: unknown; parsed?: { y?: number | null }; dataset?: { label?: string } }) => {
                        const euro = Number(voce.parsed?.y ?? voce.raw ?? 0);
                        const importo = `€ ${numeroItaliano(Math.abs(euro), 2)}`;
                        const testo = euro < 0 ? `−${importo}` : importo;

                        return voce.dataset?.label ? `${voce.dataset.label}: ${testo}` : testo;
                    },
                },
            },
        },
        scales: {
            x: {
                stacked: impilato,
                grid: { display: false },
                border: { color: colori.griglia },
                ticks: {
                    color: colori.testo,
                    font,
                    maxRotation: 0,
                    autoSkip: false,
                },
            },
            y: {
                display: !compatto,
                stacked: impilato,
                beginAtZero: true,
                border: { display: false },
                grid: {
                    color: (ctx: { tick: { value: number } }) => (ctx.tick.value === 0 ? colori.zero : colori.griglia),
                },
                ticks: {
                    color: colori.testo,
                    font,
                    maxTicksLimit: 5,
                    callback: (valore: number | string) => `€ ${numeroItaliano(Math.round(Number(valore)), 0)}`,
                },
            },
        },
    };
}

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { centsToEuro } from '@/lib/gestionale/money';

export type StatoSaluteCondominio = 'in_linea' | 'attenzione' | 'critico' | 'senza_dati';
export type OrdinamentoSalute = 'insoluti' | 'riscossione' | 'liquidita';
export type PeriodoStatistiche = '6m' | '12m';

export interface PuntoMensileStudio {
    chiave: string;
    etichetta: string;
    incassi_cents: number;
    uscite_cents: number;
}

export interface SaluteCondominio {
    id: number;
    nome: string;
    unita: number;
    emesso_cents: number;
    incassato_cents: number;
    tasso_riscossione: number;
    insoluto_cents: number;
    liquidita_cents: number;
    stato: StatoSaluteCondominio;
    gestionale_url: string;
    rate_scadute_url?: string;
    casse_url?: string;
}

export interface ProssimaF24Studio {
    id: number;
    condominio: string;
    data_scadenza: string | null;
    saldo_cents: number;
    stato: string;
    gestionale_url: string;
}

export interface StatisticheStudio {
    riepilogo: {
        emesso_cents: number;
        incassato_cents: number;
        tasso_riscossione: number;
        insoluto_cents: number;
        posizioni_scadute: number;
        scadute_oltre_6_mesi: number;
        liquidita_cents: number;
        uscite_periodo_cents: number;
    };
    serie_mensile: PuntoMensileStudio[];
    condomini_salute: SaluteCondominio[];
    operativita: {
        f24_aperti_cents: number;
        f24_aperti_count: number;
        // Le ritenute pagate non ancora in una delega, già dentro `f24_aperti_cents` (decisione 1454 (1)): in quanti condomini, e la pagina
        // «Ritenute e F24» quando sono di uno solo.
        f24_fuori_delega_cents?: number;
        f24_fuori_delega_condomini?: number;
        f24_fuori_delega_url?: string | null;
        fatture_scadenza_30gg_cents: number;
        fatture_scadenza_30gg_count: number;
        segnalazioni_chiuse_30gg: number;
        segnalazioni_totali_30gg: number;
        assemblee_anno_tenute: number;
        assemblee_anno_totali: number;
        // Chi non vede le assemblee, o le segnalazioni, riceve zero su zero e `false` qui (`StudioStatisticheService`): la scheda toglie il riquadro.
        assemblee_visibili?: boolean;
        segnalazioni_visibili?: boolean;
        prossime_f24: ProssimaF24Studio[];
    };
}

export function formatEuroCents(centesimi: number): string {
    const euro = centsToEuro(centesimi);
    const segno = euro < 0 ? '−' : '';
    const numero = new Intl.NumberFormat('it-IT', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
        useGrouping: 'always',
    } as Intl.NumberFormatOptions).format(Math.abs(euro));

    return `${segno}€ ${numero}`;
}

export function formatEuroCompatto(centesimi: number): string {
    const euro = centsToEuro(centesimi);
    const segno = euro < 0 ? '−' : '';
    const abs = Math.abs(euro);

    if (abs >= 1000) {
        const k = abs / 1000;
        const formatted = abs >= 10000
            ? Math.round(k).toLocaleString('it-IT')
            : k.toFixed(1).replace('.', ',');

        return `${segno}€ ${formatted}k`;
    }

    return `${segno}€ ${Math.round(abs).toLocaleString('it-IT')}`;
}

export function filtraSeriePerPeriodo(
    serie: ReadonlyArray<PuntoMensileStudio>,
    periodo: PeriodoStatistiche,
): PuntoMensileStudio[] {
    if (periodo === '6m' && serie.length > 6) {
        return serie.slice(-6);
    }

    return [...serie];
}

export function ordinaSaluteCondomini(
    elenco: ReadonlyArray<SaluteCondominio>,
    criterio: OrdinamentoSalute,
): SaluteCondominio[] {
    return [...elenco].sort((a, b) => {
        if (criterio === 'insoluti') {
            return b.insoluto_cents - a.insoluto_cents || a.tasso_riscossione - b.tasso_riscossione;
        }
        if (criterio === 'riscossione') {
            return a.tasso_riscossione - b.tasso_riscossione || b.insoluto_cents - a.insoluto_cents;
        }

        return b.liquidita_cents - a.liquidita_cents;
    });
}

export function etichettaStatoSalute(stato: StatoSaluteCondominio): string {
    switch (stato) {
        case 'in_linea':
            return 'In linea';
        case 'attenzione':
            return 'Attenzione';
        case 'critico':
            return 'Critico';
        case 'senza_dati':
        default:
            return 'Nessuna rata';
    }
}

export function classiStatoSalute(stato: StatoSaluteCondominio): { badge: string; barra: string } {
    switch (stato) {
        case 'in_linea':
            return {
                badge: 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300',
                barra: 'bg-emerald-500 dark:bg-emerald-400',
            };
        case 'attenzione':
            return {
                badge: 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-300',
                barra: 'bg-amber-500 dark:bg-amber-400',
            };
        case 'critico':
            return {
                badge: 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-300',
                barra: 'bg-rose-500 dark:bg-rose-400',
            };
        case 'senza_dati':
        default:
            return {
                badge: 'border-border bg-muted text-muted-foreground',
                barra: 'bg-slate-300 dark:bg-slate-600',
            };
    }
}

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { trans, transChoice } from 'laravel-vue-i18n';
import type {
    ComunicazioneNellaCasa,
    CosaDaFare,
    NumeriDelleLinguette,
    PromemoriaDellaRata,
    RataNelGrafico,
    SegnalazioneNellaCasa,
    StatoRata,
    TipoDaFare,
} from '@/types/portale';

export type TonoDellaCasa = 'attenzione' | 'assemblea' | 'informazione' | 'positivo' | 'neutro' | 'avviso';

export type TonoDelDaFare = TonoDellaCasa | 'critico';

export interface BadgeDellaCosa {
    testo: string;
    tono: TonoDelDaFare;
}

export function giornoCorto(data: string | null | undefined): string {
    if (!data) {
        return '';
    }

    const parti = data.split('-');
    if (parti.length === 3) {
        const [, mese, giorno] = parti;
        return `${giorno}/${mese}`;
    }

    return data;
}

function giorniDiDifferenza(giornoIso: string, oggiIso: string): number | null {
    const pG = giornoIso.trim().split(' ')[0].split('-').map(Number);
    const pO = oggiIso.trim().split(' ')[0].split('-').map(Number);
    if (pG.length !== 3 || pO.length !== 3 || pG.some(Number.isNaN) || pO.some(Number.isNaN)) {
        return null;
    }

    const utcGiorno = Date.UTC(pG[0], pG[1] - 1, pG[2]);
    const utcOggi = Date.UTC(pO[0], pO[1] - 1, pO[2]);

    return Math.round((utcOggi - utcGiorno) / 86_400_000);
}

function giornoFormattatoRispettoAOggi(giornoIso: string, oggiIso: string | null | undefined): string {
    const parti = giornoIso.trim().split(' ')[0].split('-');
    if (parti.length !== 3) {
        return giornoIso;
    }

    const [anno, mese, giorno] = parti;
    const annoOggi = oggiIso?.trim().split(' ')[0].split('-')[0];

    return annoOggi && anno !== annoOggi ? `${giorno}/${mese}/${anno}` : `${giorno}/${mese}`;
}

export function etichettaInvio(
    mittente: string | null | undefined,
    giorno: string | null | undefined,
    oggi: string | null | undefined,
    dataBreve?: string | null,
): string {
    const nome = mittente?.trim() || null;
    const giornoPulito = giorno?.trim() || null;
    const oggiPulito = oggi?.trim() || null;

    if (giornoPulito && oggiPulito) {
        const diff = giorniDiDifferenza(giornoPulito, oggiPulito);
        if (diff === 0) {
            return nome ? trans('portale.casa.invio.da_oggi', { nome }) : trans('portale.casa.invio.studio_oggi');
        }
        if (diff === 1) {
            return nome ? trans('portale.casa.invio.da_ieri', { nome }) : trans('portale.casa.invio.studio_ieri');
        }
        if (diff !== null && diff >= 2 && diff <= 6) {
            return nome
                ? transChoice('portale.casa.invio.da_giorni_fa', diff, { nome, count: diff })
                : transChoice('portale.casa.invio.studio_giorni_fa', diff, { count: diff });
        }
        const data = giornoFormattatoRispettoAOggi(giornoPulito, oggiPulito);

        return nome
            ? trans('portale.casa.invio.da_il', { nome, giorno: data })
            : trans('portale.casa.invio.studio_il', { giorno: data });
    }

    const dataRipiego = dataBreve?.trim() || (giornoPulito ? giornoCorto(giornoPulito) : null);
    if (dataRipiego) {
        return nome
            ? trans('portale.casa.invio.da_il', { nome, giorno: dataRipiego })
            : trans('portale.casa.invio.studio_il', { giorno: dataRipiego });
    }

    return nome ? trans('portale.casa.invio.da', { nome }) : trans('portale.casa.bacheca.dallo_studio');
}

export function dettaglioSenzaDataIniziale(dettaglio: string | null | undefined): string | null {
    if (!dettaglio) {
        return null;
    }

    const pulito = dettaglio.replace(/^Dal\s+\d{1,2}\/\d{1,2}(?:\/\d{2,4})?\s*·\s*/i, '').trim();
    if (!pulito) {
        return null;
    }

    return pulito.charAt(0).toUpperCase() + pulito.slice(1);
}

export function allegatiDellaComunicazione(
    comunicazione: Pick<ComunicazioneNellaCasa, 'allegati'>,
): number {
    return typeof comunicazione.allegati === 'number' && comunicazione.allegati > 0 ? comunicazione.allegati : 0;
}

export function tonoDelDaFare(tipo: TipoDaFare): TonoDellaCasa {
    switch (tipo) {
        case 'rata':
            return 'attenzione';
        case 'delega':
            return 'assemblea';
        case 'conferma':
            return 'informazione';
        case 'verbale':
            return 'positivo';
    }
}

export function statoDellaCosa(cosa: CosaDaFare): BadgeDellaCosa | null {
    switch (cosa.stato) {
        case 'scaduta':
            return {
                testo: trans('portale.casa.stato.scaduta', { giorno: giornoCorto(cosa.giorno) }),
                tono: 'critico',
            };
        case 'da_rivedere':
            return {
                testo: trans('portale.casa.stato.da_rivedere'),
                tono: 'avviso',
            };
        case 'da_pagare':
            return {
                testo: trans('portale.casa.stato.da_pagare', { giorno: giornoCorto(cosa.giorno) }),
                tono: 'attenzione',
            };
        case 'entro':
            return {
                testo: trans('portale.casa.stato.entro', { giorno: giornoCorto(cosa.giorno) }),
                tono: 'assemblea',
            };
        case 'da_confermare':
            return {
                testo: trans('portale.casa.stato.da_confermare'),
                tono: 'informazione',
            };
        case null:
        default:
            return null;
    }
}

export function tonoDellaCosa(cosa: CosaDaFare): TonoDelDaFare {
    switch (cosa.stato) {
        case 'scaduta':
            return 'critico';
        case 'da_rivedere':
            return 'avviso';
        case 'da_pagare':
            return 'attenzione';
        case 'entro':
            return 'assemblea';
        case 'da_confermare':
            return 'informazione';
        case null:
        default:
            return tonoDelDaFare(cosa.tipo);
    }
}

export function classiDelTonoDelDaFare(tono: TonoDelDaFare): string {
    switch (tono) {
        case 'attenzione':
            return 'bg-amber-50 border-amber-200 text-amber-800 dark:bg-amber-950/30 dark:border-amber-900 dark:text-amber-300';
        case 'avviso':
            return 'bg-orange-50 border-orange-200 text-orange-800 dark:bg-orange-950/30 dark:border-orange-900 dark:text-orange-300';
        // Le assemblee nell'azzurro di «Da leggere» e di «Convocata»: nel portale niente viola (decisione 1515, scelta D15 della tappa 14).
        case 'assemblea':
        case 'informazione':
            return 'bg-sky-50 border-sky-200 text-sky-800 dark:bg-sky-950/40 dark:border-sky-800 dark:text-sky-300';
        case 'positivo':
            return 'bg-emerald-50 border-emerald-200 text-emerald-800 dark:bg-emerald-950/30 dark:border-emerald-800 dark:text-emerald-300';
        case 'critico':
            return 'bg-rose-50 border-rose-200 text-rose-800 dark:bg-rose-950/30 dark:border-rose-900 dark:text-rose-300';
        case 'neutro':
        default:
            return 'bg-slate-50 border-slate-200 text-slate-600 dark:bg-neutral-900 dark:border-neutral-800 dark:text-neutral-400';
    }
}

export function indiceDiOggi(rate: ReadonlyArray<RataNelGrafico>): number {
    return rate.filter((rata) => rata.passata).length;
}

export function testoSottoLaRata(rata: RataNelGrafico): string {
    if (rata.stato === 'pagata' && rata.pagata_il) {
        return trans('portale.casa.linea.pagata_il', { giorno: giornoCorto(rata.pagata_il) });
    }

    switch (rata.stato) {
        case 'pagata':
            return trans('portale.casa.linea.stati.pagata');
        case 'parziale':
            return trans('portale.casa.linea.stati.parziale');
        case 'da_pagare':
            return trans('portale.casa.linea.stati.da_pagare');
        case 'scaduta':
            return trans('portale.casa.linea.stati.scaduta');
        case 'non_emessa':
            return trans('portale.casa.linea.stati.non_emessa');
        case 'credito':
            return trans('portale.casa.linea.stati.credito');
    }
}

export function classiDelPuntoDellaRata(stato: StatoRata): string {
    switch (stato) {
        case 'pagata':
        case 'credito':
            return 'bg-emerald-500 border-emerald-500 text-white dark:bg-emerald-500 dark:border-emerald-500 dark:text-white';
        case 'da_pagare':
        case 'parziale':
            return 'bg-card border-amber-500 ring-[3px] ring-amber-50 dark:border-amber-400 dark:ring-amber-950/60';
        case 'scaduta':
            return 'bg-card border-rose-500 ring-[3px] ring-rose-50 dark:border-rose-400 dark:ring-rose-950/60';
        case 'non_emessa':
        default:
            return 'bg-card border-dashed border-slate-300 dark:border-neutral-600';
    }
}

export function classiDelCerchioLegenda(stato: StatoRata): string {
    switch (stato) {
        case 'pagata':
        case 'credito':
            return 'bg-emerald-500 border-emerald-500 text-white dark:bg-emerald-500 dark:border-emerald-500 dark:text-white';
        case 'da_pagare':
        case 'parziale':
            return 'bg-card border-amber-500 dark:border-amber-400';
        case 'scaduta':
            return 'bg-card border-rose-500 dark:border-rose-400';
        case 'non_emessa':
        default:
            return 'bg-card border-dashed border-slate-300 dark:border-neutral-600';
    }
}

export function classiArcoVersamentoParziale(): string {
    return 'stroke-emerald-600 dark:stroke-emerald-400';
}

/** Le cose da fare che si vedono senza aprire le altre (decisione 1534). */
export const COSE_DA_FARE_IN_VISTA = 3;

export interface DisposizioneDelDaFare {
    /** Il bonifico nella parte scura del biglietto; `null` se non c'è niente da versare. */
    bonifico: CosaDaFare | null;
    /** Le righe che si vedono subito, nell'ordine del server. */
    righe: CosaDaFare[];
    /** Quelle che si aprono con «Mostra le altre». */
    altre: CosaDaFare[];
}

/**
 * Il biglietto di «Da fare per te» (decisione 1658): nella parte scura va il primo bonifico con una cifra da versare; tutto il resto è una riga, anche un
 * secondo bonifico (un altro palazzo, una gestione a parte) e la voce «Il tuo credito paga la rata 1», che una cifra non ce l'ha. Fra il bonifico e le
 * righe se ne vedono tre.
 */
export function disposizioneDelDaFare(daFare: ReadonlyArray<CosaDaFare>): DisposizioneDelDaFare {
    const bonifico = daFare.find((cosa) => cosa.tipo === 'rata' && (cosa.importo ?? 0) > 0) ?? null;
    const resto = daFare.filter((cosa) => cosa !== bonifico);
    const inVista = COSE_DA_FARE_IN_VISTA - (bonifico ? 1 : 0);

    return { bonifico, righe: resto.slice(0, inVista), altre: resto.slice(inVista) };
}

/** Lo stato accanto al bonifico nella parte scura: «Da pagare · 31/01» non si ripete, il titolo dice già «Da versare entro il 31/01». */
export function statoDelBonifico(cosa: CosaDaFare): BadgeDellaCosa | null {
    return cosa.stato === 'da_pagare' ? null : statoDellaCosa(cosa);
}

/** «€ 230,00 già scaduti, € 390,00 entro il 15/12» (decisione 1672, Coda 1232), o `null` quando la cifra è tutta scaduta o tutta da scadere. */
export function fraseDelloSpaccato(cosa: CosaDaFare, euro: (centesimi: number) => string): string | null {
    return cosa.spaccato
        ? trans('portale.casa.da_fare.spaccato', {
              scaduto: euro(cosa.spaccato.scaduto),
              resto: euro(cosa.spaccato.resto),
              giorno: giornoCorto(cosa.spaccato.entro),
          })
        : null;
}

/** Il colore di uno stato scritto sulla parte scura del biglietto, che nel tema scuro è chiara. */
export function classiDelloStatoSulNero(tono: TonoDelDaFare): string {
    switch (tono) {
        case 'critico':
            return 'text-rose-300 dark:text-rose-700';
        case 'avviso':
            return 'text-orange-300 dark:text-orange-700';
        case 'attenzione':
            return 'text-amber-300 dark:text-amber-700';
        default:
            return 'text-neutral-300 dark:text-neutral-600';
    }
}

export function tonoDellaComunicazione(stato: ComunicazioneNellaCasa['stato']): TonoDellaCasa {
    switch (stato) {
        // «Da confermare» in ambra, come nella bacheca; «Da leggere» in azzurro (decisione 1515, tappa 14).
        case 'da_confermare':
            return 'attenzione';
        case 'da_leggere':
            return 'informazione';
        case 'letta':
        default:
            return 'neutro';
    }
}

export function tonoDellaSegnalazione(stato: SegnalazioneNellaCasa['stato']): TonoDellaCasa {
    switch (stato) {
        case 'aperta':
            return 'informazione';
        case 'in_lavorazione':
            return 'attenzione';
        case 'chiusa':
        default:
            return 'positivo';
    }
}

export function classiDelBadge(tono: TonoDellaCasa | 'critico'): string {
    switch (tono) {
        case 'attenzione':
            return 'bg-amber-50 border-amber-200 text-amber-800 dark:bg-amber-950/30 dark:border-amber-900 dark:text-amber-300';
        case 'avviso':
            return 'bg-orange-50 border-orange-200 text-orange-800 dark:bg-orange-950/30 dark:border-orange-900 dark:text-orange-300';
        // «Convocata» e il numero di «Assemblee» nell'azzurro di «Da leggere» (decisione 1515, D15).
        case 'assemblea':
        case 'informazione':
            return 'bg-sky-50 border-sky-200 text-sky-800 dark:bg-sky-950/40 dark:border-sky-800 dark:text-sky-300';
        case 'positivo':
            return 'bg-emerald-50 border-emerald-200 text-emerald-800 dark:bg-emerald-950/30 dark:border-emerald-800 dark:text-emerald-300';
        case 'critico':
            return 'bg-rose-50 border-rose-200 text-rose-800 dark:bg-rose-950/30 dark:border-rose-900 dark:text-rose-300';
        case 'neutro':
        default:
            return 'bg-slate-50 border-slate-200 text-slate-600 dark:bg-neutral-900 dark:border-neutral-800 dark:text-neutral-400';
    }
}

export function classiDelTesto(tono: TonoDellaCasa): string {
    switch (tono) {
        case 'attenzione':
            return 'text-amber-700 dark:text-amber-400';
        case 'avviso':
            return 'text-orange-700 dark:text-orange-400';
        case 'assemblea':
        case 'informazione':
            return 'text-sky-700 dark:text-sky-300';
        case 'positivo':
            return 'text-emerald-700 dark:text-emerald-400';
        case 'neutro':
        default:
            return 'text-slate-600 dark:text-neutral-400';
    }
}

/**
 * Il numero accanto a una voce: nel menu in alto, nella barra laterale, nelle schede della Casa, sulla barra in basso del telefono. Uno stile solo
 * (Vincenzo, 19/12, decisione 1543: «unifichiamo lo stile di tutte le badges … usiamo sfondo nero?»): nero come i pulsanti principali del portale
 * quando c'è qualcosa da guardare, grigio chiaro quando è zero, così la voce non cambia larghezza. Prima erano azzurri, grigi o ardesia (1515, D15).
 */
export const CLASSE_FORMA_DEL_NUMERO =
    'inline-flex h-[18px] min-w-[18px] shrink-0 items-center justify-center rounded-md px-1.5 text-xs leading-none font-semibold tabular-nums';

export function classiDelNumero(numero: number): string {
    return numero > 0 ? 'bg-neutral-950 text-white dark:bg-white dark:text-neutral-950' : 'bg-muted text-muted-foreground';
}

/** Il numero pieno sulla barra in basso del telefono: lo stesso nero degli altri numeri (decisione 1543). */
export function classiDelNumeroPieno(): string {
    return classiDelNumero(1);
}

/** Il mese di una data come in un calendario («DIC»), in ardesia: non è un'assemblea, è il mese (decisione 1515, D15). */
export function classiDelMeseDelCalendario(): string {
    return 'text-slate-600 dark:text-neutral-300';
}

export function promemoriaDaFare(daFare: ReadonlyArray<CosaDaFare>, id: number | null): PromemoriaDellaRata | null {
    if (id === null) {
        return null;
    }

    for (const cosa of daFare) {
        for (const azione of cosa.azioni) {
            if (azione.promemoria?.id === id) {
                return azione.promemoria;
            }
        }
    }

    return null;
}

export const MASSIMO_PUNTI_ANTEPRIMA_ASSEMBLEA = 3;

export function anteprimaPuntiAssemblea<T>(
    punti: ReadonlyArray<T> | null | undefined,
    altriEspliciti: number | null | undefined = 0,
    massimo: number = MASSIMO_PUNTI_ANTEPRIMA_ASSEMBLEA,
): { visibili: T[]; altri: number } {
    const elenco = punti ?? [];
    const visibili = elenco.slice(0, massimo);
    const eccedenza = Math.max(0, elenco.length - massimo);
    const altri = Math.max(0, altriEspliciti ?? 0) + eccedenza;

    return { visibili, altri };
}

/** Le linguette della scheda della Casa (tappa 14, Casa G), in quest'ordine. */
export const LINGUETTE_DELLA_CASA = ['bacheca', 'segnalazioni', 'agenda', 'documenti'] as const;

export type LinguettaDellaCasa = (typeof LINGUETTE_DELLA_CASA)[number];

/** Le linguette che ci sono, nell'ordine: senza il permesso il numero è `null` e la linguetta non c'è (decisione 1493). */
export function linguetteVisibili(numeri: NumeriDelleLinguette): LinguettaDellaCasa[] {
    return LINGUETTE_DELLA_CASA.filter((chiave) => numeri[chiave] !== null);
}

/**
 * La linguetta che si apre con la pagina: la prima, nell'ordine, che ha un numero più di zero; con tutti a zero la prima che c'è, cioè «Bacheca»
 * (scelta D2). `null` senza nessuna linguetta. La pagina la calcola una volta, all'apertura: dopo un ricarico la scheda non salta.
 */
export function linguettaIniziale(numeri: NumeriDelleLinguette): LinguettaDellaCasa | null {
    const visibili = linguetteVisibili(numeri);

    return visibili.find((chiave) => (numeri[chiave] ?? 0) > 0) ?? visibili[0] ?? null;
}

/** Il numero in azzurro, come «Da leggere»: solo la bacheca con qualcosa da leggere o da confermare. Gli altri numeri e lo zero sono grigi. */
export function numeroInEvidenza(chiave: LinguettaDellaCasa, numero: number): boolean {
    return chiave === 'bacheca' && numero > 0;
}

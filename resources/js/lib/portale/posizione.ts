// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import type { GestioneDellUnita, MotivoSenzaCifre, PromemoriaDellaRata, RataDellaPersona, StatoRata, StatoSegnalazione, UnitaDellaPersona } from '@/types/portale';

export type TonoStato = 'positivo' | 'attenzione' | 'critico' | 'neutro';

/**
 * Determina il tono associato a uno stato di una rata.
 */
export function tonoDelloStato(stato: StatoRata): TonoStato {
    switch (stato) {
        case 'pagata':
        case 'credito':
            return 'positivo';
        case 'parziale':
        case 'da_pagare':
            return 'attenzione';
        case 'scaduta':
            return 'critico';
        case 'non_emessa':
        default:
            return 'neutro';
    }
}

/**
 * Restituisce le classi Tailwind del tono, per il tema chiaro e scuro.
 * È l'unico punto in cui sono definiti i colori degli stati.
 */
export function classiDelTono(tono: TonoStato): string {
    switch (tono) {
        case 'positivo':
            return 'text-emerald-700 dark:text-emerald-400';
        case 'attenzione':
            return 'text-amber-700 dark:text-amber-400';
        case 'critico':
            return 'text-rose-700 dark:text-rose-400';
        case 'neutro':
        default:
            return 'text-slate-600 dark:text-neutral-400';
    }
}

/**
 * Il pallino di una casella o di una voce di menu negli elenchi del portale (bacheca, segnalazioni, agenda): il colore del suo tono.
 * `tutte` è la casella che toglie il filtro, `informazione` l'azzurro di «Da leggere» e di «Prossimi». Stanno qui perché i colori degli stati
 * stanno in un posto solo (`PortaleCorrezioni1Test`).
 */
export type TonoDelPallino = TonoStato | 'informazione' | 'tutte';

export function pallinoDelTono(tono: TonoDelPallino): string {
    switch (tono) {
        case 'tutte':
            return 'bg-slate-700 dark:bg-neutral-300';
        case 'informazione':
            return 'bg-sky-500';
        case 'positivo':
            return 'bg-emerald-500';
        case 'attenzione':
            return 'bg-amber-500';
        case 'critico':
            return 'bg-red-500';
        case 'neutro':
        default:
            return 'bg-slate-400';
    }
}

/** La stella di una comunicazione in evidenza. */
export function classiDellaStella(): string {
    return 'text-amber-500 dark:text-amber-400';
}

/**
 * I colori degli stati nel bollettino del bonifico («Da pagare adesso»), che le parole di `classiDelTono` non coprono: il rosso sulla matrice scura, il
 * pulsante della copia appena riuscita, il messaggio verde e il suo cerchio (lo stesso di «Non hai niente da pagare»).
 */
export type ParteDelBollettino = 'scadute' | 'copiato' | 'messaggio' | 'cerchio' | 'vuoto';

const COLORI_DEL_BOLLETTINO: Record<ParteDelBollettino, string> = {
    scadute: 'text-rose-400 dark:text-rose-600',
    copiato: 'border-emerald-300 text-emerald-700 dark:border-emerald-700 dark:text-emerald-400',
    messaggio:
        'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-800/60 dark:bg-emerald-950/30 dark:text-emerald-200',
    cerchio: 'border-emerald-200 text-emerald-700 dark:border-emerald-800/60 dark:text-emerald-400',
    vuoto: 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800/60 dark:bg-emerald-950/30 dark:text-emerald-400',
};

export function coloriDelBollettino(parte: ParteDelBollettino): string {
    return COLORI_DEL_BOLLETTINO[parte];
}

/**
 * Restituisce la chiave di traduzione per lo stato di una rata.
 */
export function chiaveDelloStato(stato: StatoRata): string {
    return `portale.stati.${stato}`;
}

/**
 * Restituisce la chiave di traduzione per lo stato di una segnalazione bonifico.
 */
export function chiaveDellaSegnalazione(segnalazione: StatoSegnalazione, delCredito = false): string {
    // La richiesta «Usa il credito» in verifica (rilievo V1 della tappa 5) non è un bonifico: il server lo dice con `richiesta_del_credito`.
    return delCredito && segnalazione === 'in_verifica' ? 'portale.segnalazione.credito_in_verifica' : `portale.segnalazione.${segnalazione}`;
}

/**
 * Restituisce la chiave di traduzione per il motivo di indisponibilità della posizione.
 */
export function chiaveDelMotivo(motivo: MotivoSenzaCifre): string {
    return `portale.non_disponibile.${motivo}`;
}

/**
 * Converte una data in formato AAAA-MM-GG in GG/MM/AAAA.
 * Lavora come pura stringa per evitare spostamenti dovuti al fuso orario.
 */
export function giornoInItaliano(data: string | null | undefined): string {
    if (!data) {
        return '';
    }
    const parti = data.split('-');
    if (parti.length === 3) {
        const [anno, mese, giorno] = parti;
        return `${giorno}/${mese}/${anno}`;
    }
    return data;
}

/**
 * La riga del credito degli anni prima già messo nella rata (decisione 1537 (2)): `coperta` quando il credito l'ha pagata tutta (non resta niente da
 * dovere), `parte` con la cifra quando ne ha pagato una parte, `null` senza. Rossi, € 100,00 di credito e rate da € 83,00: la rata 1 «Coperta dal tuo
 * credito», la rata 2 da € 66,00 «€ 17,00 già scalati dal tuo credito». Il dovuto è già al netto: qui non si sottrae niente.
 */
export type CreditoDiPrima = { tipo: 'coperta' } | { tipo: 'parte'; importo: number } | null;

export function creditoDiPrima(dovuto: number, dalCredito: number | undefined): CreditoDiPrima {
    const parte = dalCredito ?? 0;
    if (parte <= 0) {
        return null;
    }

    return dovuto === 0 ? { tipo: 'coperta' } : { tipo: 'parte', importo: parte };
}

/**
 * Restituisce la chiave di traduzione per il pulsante di azione della rata.
 */
export function chiaveDellAzione(segnalabile: boolean): string {
    return segnalabile ? 'portale.rate.segnala' : 'portale.rate.dettaglio';
}

/**
 * Restituisce il promemoria con l'id richiesto cercando fra le rate di tutte le unità, o null.
 */
export function promemoriaDellaPagina(unita: UnitaDellaPersona[], id: number | null): PromemoriaDellaRata | null {
    if (id === null) {
        return null;
    }
    for (const u of unita) {
        for (const rata of u.rate) {
            if (rata.promemoria?.id === id) {
                return rata.promemoria;
            }
        }
    }
    return null;
}

/** Quote mostrate insieme solo quando identificano lo stesso bonifico. */
export type RataConQuote = RataDellaPersona & {
    quote?: { unita: string; dovuto: number }[];
};

export function rateAccorpate(unita: UnitaDellaPersona[]): (UnitaDellaPersona & { rate: RataConQuote[] }) | null {
    const perRata = new Map<string, RataConQuote>();
    const gestioni = new Map<string, GestioneDellUnita>();
    const rate: RataConQuote[] = [];
    const totali = { dovuto: 0, versato: 0, residuo: 0 };
    let ciSonoRateComuni = false;

    for (const scheda of unita) {
        totali.dovuto += scheda.totali.dovuto;
        totali.versato += scheda.totali.versato;
        totali.residuo += scheda.totali.residuo;

        for (const gestione of scheda.gestioni) {
            const precedente = gestioni.get(gestione.chiave);
            if (precedente) {
                precedente.totale += gestione.totale;
            } else {
                gestioni.set(gestione.chiave, { ...gestione, numero_rate: 0 });
            }
        }

        for (const rata of scheda.rate) {
            // La chiave della rata la scrive il server (anche per un piano senza promemoria); senza, il promemoria.
            const id = rata.insieme ?? (rata.promemoria ? `promemoria-${rata.promemoria.id}` : undefined);
            const quota = { unita: scheda.nome, dovuto: rata.dovuto };
            const comune = id === undefined ? undefined : perRata.get(id);
            if (!comune) {
                const riga = { ...rata, quote: [quota] };
                rate.push(riga);
                if (id !== undefined) perRata.set(id, riga);
                continue;
            }

            ciSonoRateComuni = true;
            comune.quote?.push(quota);
            comune.dovuto += rata.dovuto;
            comune.versato += rata.versato;
            comune.residuo += rata.residuo;
            comune.credito += rata.credito;
            if (rata.dal_credito !== undefined || comune.dal_credito !== undefined) {
                comune.dal_credito = (comune.dal_credito ?? 0) + (rata.dal_credito ?? 0);
            }
            comune.segnalabile ||= rata.segnalabile;

            if (rata.stato === 'scaduta' || (comune.stato !== 'scaduta' && rata.residuo > 0)) {
                comune.stato = rata.stato;
                comune.giorni_ritardo = rata.giorni_ritardo;
            }
            if (rata.segnalazione === 'in_verifica' || comune.segnalazione === null) {
                comune.segnalazione = rata.segnalazione;
                comune.richiesta_del_credito = rata.richiesta_del_credito;
            }
            comune.paga_il_credito = comune.paga_il_credito || rata.paga_il_credito;
        }
    }

    if (!ciSonoRateComuni) return null;

    for (const rata of rate) {
        const gestione = gestioni.get(rata.gestione_chiave);
        if (gestione) gestione.numero_rate += 1;
    }

    rate.sort((a, b) => (a.scadenza ?? '').localeCompare(b.scadenza ?? ''));
    return { id: 0, nome: '', rate, gestioni: [...gestioni.values()], totali };
}

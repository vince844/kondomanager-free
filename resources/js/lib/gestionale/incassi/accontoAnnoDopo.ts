// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { nomeBreveDellEsercizio, type GestioneDellAcconto } from '@/lib/gestionale/incassi/acconto';

/**
 * Il versamento «in anticipo, per le rate del 2027» in «Nuovo incasso» (tappa 7, decisioni 1351 (2) e 1352 (2), bozza 5): invece di andare sulle rate dell'esercizio in
 * corso, diventa un acconto della persona sull'ordinaria, con il segno «per l'esercizio dopo». Qui si decide che cosa mostrare; il server ricontrolla
 * (`RegistraAccontoAction`).
 */

/** Ciò che il server dice per la pagina (`AccontoPerLAnnoDopo::perLaPagina`). */
export interface DatiDellAnticipo {
    /** Il nome dell'esercizio in corso. */
    esercizio: string | null;
    /** Il nome dell'esercizio dopo, se esiste già. */
    dopo: string | null;
    /** L'anno in cui finisce l'esercizio in corso, per le frasi («2026»). */
    anno: string | null;
    /** L'anno dopo, quando l'esercizio dopo non esiste ancora («2027»). */
    anno_dopo: string | null;
    /** Chi ha un'ordinaria: i titolari di un'unità e chi ha quote nei piani delle ordinarie. */
    persone_con_ordinaria: number[];
    /** Le rate dell'esercizio in corso ancora da pagare, per persona e gestione (centesimi). */
    rate_da_pagare: Record<number, Record<number, { rate: number; centesimi: number }>>;
    /** Lo stesso per ogni esercizio che riceve registrazioni, con il suo periodo: il server scrive il versamento nell'esercizio della sua data. */
    per_esercizio?: Array<Omit<DatiDellAnticipo, 'per_esercizio'> & { data_inizio: string; data_fine: string }>;
}

/**
 * Ciò che vale per il versamento di quel giorno: l'esercizio che contiene la data (la stessa regola con cui il server lo scrive, `EsercizioDellaData`), con i
 * suoi anni e le sue rate da pagare. Senza una data valida, o fuori da ogni esercizio, restano i dati dell'esercizio in corso.
 */
export function datiDellaData(dati: DatiDellAnticipo, giorno: string | null | undefined): DatiDellAnticipo {
    const g = (giorno ?? '').slice(0, 10);
    const e = g === '' ? undefined : dati.per_esercizio?.find((x) => x.data_inizio <= g && g <= x.data_fine);

    return e ? { ...dati, ...e, per_esercizio: dati.per_esercizio } : dati;
}

/** I due anni delle frasi: «2026» e «2027» (il nome dell'esercizio dopo, se esiste già). */
export function anniDelleFrasi(dati: DatiDellAnticipo): { anno: string; annoDopo: string } {
    const anno = dati.anno ?? nomeBreveDellEsercizio(dati.esercizio);
    const annoDopo = dati.dopo ? nomeBreveDellEsercizio(dati.dopo) : (dati.anno_dopo ?? '');

    return { anno, annoDopo };
}

/** Le gestioni ordinarie fra cui scegliere (sono più d'una solo in un supercondominio): l'interruttore compare solo se ce n'è almeno una. */
export function ordinarieDellAnticipo(gestioni: GestioneDellAcconto[]): GestioneDellAcconto[] {
    return gestioni.filter((g) => g.tipo === 'ordinaria');
}

/** L'interruttore compare quando c'è una persona scelta con un'ordinaria, per persona (non per immobile). */
export function anticipoPossibile(dati: DatiDellAnticipo | null | undefined, persona: number | null, ordinarie: GestioneDellAcconto[]): boolean {
    return !!dati && persona !== null && ordinarie.length > 0 && dati.persone_con_ordinaria.includes(persona) && (dati.anno_dopo ?? dati.dopo ?? '') !== '';
}

/** Le rate dell'esercizio in corso che la persona ha ancora da pagare nella gestione, o null se non ne ha. */
export function rateDaPagare(dati: DatiDellAnticipo, persona: number, gestione: number): { rate: number; centesimi: number } | null {
    const l = dati.rate_da_pagare?.[persona]?.[gestione];

    return l && l.rate > 0 ? l : null;
}

/** «Mario Rossi ha ancora 9 rate del 2026 da pagare, € 1.238,99.» con la sua scelta: decide l'amministratore (art. 1193 c.c.). */
export function fraseDelleRateDaPagare(nome: string, anno: string, l: { rate: number; centesimi: number }, euro: (centesimi: number) => string): { primo: string; secondo: string } {
    const quante = l.rate === 1 ? 'ha ancora 1 rata' : `ha ancora ${l.rate} rate`;

    return {
        primo: `${nome} ${quante} del ${anno} da pagare, ${euro(l.centesimi)}.`,
        secondo: `Chi paga può dire quale debito salda (art. 1193 c.c.). Se il versamento è per il ${anno}, spegni «In anticipo»: va sulle rate, dalla più vecchia.`,
    };
}

/** «€ 120,00 di Mario Rossi per le rate del 2027», o l'invito a scrivere la cifra finché non c'è. */
export function fraseDoveVa(nome: string, annoDopo: string, centesimi: number, euro: (centesimi: number) => string): string {
    return centesimi > 0 ? `${euro(centesimi)} di ${nome} per le rate del ${annoDopo}` : `Il versamento di ${nome} per le rate del ${annoDopo}: scrivi quanto ha versato.`;
}

/** La riga sotto «Dove va il versamento». */
export function fraseDelloScalo(annoDopo: string, anno: string): string {
    return `Resta da parte sull'ordinaria. Quando emetti la prima rata del ${annoDopo}, l'emissione propone di scalarlo. Fino ad allora non tocca le rate del ${anno}, il conguaglio e il riporto, e nella stampa del riporto c'è una riga sua.`;
}

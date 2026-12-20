// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I selettori a segmenti del portale: «Tutti | Essenziali | Nessuno» negli avvisi per email, «No | Sì» e «Il palazzo | Lo studio» in «Nuova
 * segnalazione», «A chi», «Per quali punti» e «Come la firmi» nella delega. La scelta attiva è nera, come le linguette del profilo
 * (`components/portale/profilo/TestaDelProfilo.vue`) e la scelta accesa dello studio (`components/SceltaSegmentata.vue`): bianca su una barra grigio
 * chiarissimo quasi non si distingueva (decisione 1547, punto 25 del giro del portale).
 */

/** La barra che tiene i segmenti: grigio chiarissimo, nel tema scuro il grigio neutro dello studio. */
export const CORNICE_DEI_SEGMENTI = 'flex gap-[3px] rounded-[9px] border border-border bg-slate-50 p-[3px] dark:bg-neutral-900/70';

/**
 * Il segmento, senza lo stato: l'altezza, gli angoli e il testo. Il margine di lato e il cursore li mette chi lo usa (negli avvisi i segmenti sono
 * un po' più larghi, e la scelta attiva non si clicca).
 */
export const SEGMENTO = 'flex-1 rounded-[7px] py-1.5 text-center text-[13px] whitespace-nowrap transition-colors';

/** Lo stato del segmento: nero se è la scelta attiva, grigio sulla barra se no. Il bordo trasparente tiene la stessa misura nei due casi. */
export function classeDelSegmento(attivo: boolean): string {
    return attivo
        ? 'border border-transparent bg-neutral-950 font-semibold text-white shadow-2xs dark:bg-white dark:text-neutral-950'
        : 'border border-transparent font-medium text-muted-foreground hover:text-foreground';
}

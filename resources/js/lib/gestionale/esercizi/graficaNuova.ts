// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
/**
 * Le classi della grafica nuova (decisione 1087) che il wizard «Apri il 2027» scrive in testa alla sua pagina (`AperturaEsercizio.vue`), usate anche da
 * «Apri gli esercizi» (tappa 4b): stesse classi, scritte una volta per la pagina nuova. Il wizard non si tocca; all'unione con la grafica nuova diventano
 * un import da `impostazioni/caselle/classi.ts`.
 */

export const PULSANTE_CHIARO = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70 disabled:cursor-not-allowed disabled:opacity-50 dark:border-border';
/** Il pulsante nero: «Guida» in alto, «Avanti» e «Apri il 2027» in basso. */
export const PULSANTE_NERO = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200';
/** Il riquadro della pagina. */
export const RIQUADRO = 'rounded-xl border border-border bg-card shadow-2xs';
/** Un avviso che non è un errore: grigio. */
export const AVVISO = 'flex items-start gap-1.5 rounded-md border border-border bg-muted/50 px-3 py-2 text-xs leading-snug text-foreground';
/** Un avviso da guardare: ambra. */
export const AVVISO_DA_FARE = 'flex items-start gap-1.5 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-xs leading-snug text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200';
/** Gli stessi avvisi su più righe, senza la riga flessibile: le voci che nessun piano chiede (1160), ambra con qualcosa da recuperare, grigie senza. */
export const RIQUADRO_DA_FARE = 'block rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-xs leading-snug text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200';
export const RIQUADRO_GRIGIO = 'block rounded-md border border-border bg-muted/50 px-3 py-2 text-xs leading-snug text-foreground';
/** Ciò che ferma «Avanti» e gli errori del server: rosso. */
export const AVVISO_CHE_FERMA = 'flex items-start gap-1.5 rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-xs leading-snug text-rose-800 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-200';
/** I badge: `rounded-md`, mai pillole (decisione 399). Verde fatto, ambra da guardare, grigio da sapere. */
export const BADGE = 'inline-flex items-center whitespace-nowrap rounded-md px-1.5 py-px text-xs font-medium';
export const VERDE = 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300';
export const AMBRA = 'bg-amber-50 text-amber-800 dark:bg-amber-950/50 dark:text-amber-300';
export const GRIGIO = 'bg-muted text-muted-foreground';
export const COLLEGAMENTO = 'text-xs font-medium whitespace-nowrap text-foreground underline underline-offset-2 hover:text-muted-foreground';


/** La barra in fondo di «Apri gli esercizi»: resta visibile mentre si scorre, anche al telefono, dove va a capo (la frase sopra, i pulsanti sotto). */
export const BARRA_IN_FONDO = 'sticky bottom-0 z-10 flex flex-wrap items-center justify-between gap-x-3 gap-y-2 rounded-b-xl border-t border-border bg-card px-4 py-2.5 shadow-[0_-6px_12px_-10px_rgba(15,23,42,0.25)]';

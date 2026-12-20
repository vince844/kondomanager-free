// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le classi della pagina «Configurazione email» nella grafica nuova, le stesse delle impostazioni generali e delle stampe: i pulsanti di 30 px, il
 * riquadro, le righe con l'interruttore e la riga «Adesso: …», i campi con l'etichetta piccola. Stanno qui perché le usano la pagina e le sue schede;
 * le usa anche «Automazione cloud» (`pages/impostazioni/impostazioniCron.vue`).
 */

/** I pulsanti chiari di 30 px: «‹ Impostazioni», «Prova l'invio», «Annulla». */
export const PULSANTE_CHIARO = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70 disabled:cursor-not-allowed disabled:opacity-50 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700';
/** Il pulsante nero: «Guida» in alto, «Salva la posta» e «Salva la casella PEC» in basso. */
export const PULSANTE_NERO = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200';
/** Il riquadro di una parte della pagina, e la sua intestazione. */
export const RIQUADRO = 'rounded-xl border border-border bg-card shadow-2xs';
export const TESTA_RIQUADRO = 'flex flex-wrap items-baseline justify-between gap-x-4 gap-y-0.5 px-4 py-3 md:px-5';
/** Dentro una riga, il titolo con l'interruttore piccolo a destra, in alto, anche al telefono; la riga «Adesso: …» va sotto, a tutta larghezza. */
export const SOPRA_INTERRUTTORE = 'flex items-start justify-between gap-4';
/** Una riga a tutta larghezza: il titolo, il contenuto sotto. */
export const RIGA = 'px-4 py-3.5 md:px-5';
export const TITOLO_RIGA = 'text-sm font-semibold text-foreground';
export const SPIEGAZIONE_RIGA = 'text-[13px] leading-snug text-muted-foreground';
/** La riga «Adesso: …» sotto un interruttore. */
export const ADESSO = 'mt-2 rounded-md border border-border bg-muted/50 px-2.5 py-1.5 text-xs leading-snug text-foreground';
/** Un campo del modulo: l'etichetta piccola sopra (`EtichettaConEsempio`), il campo alto 36 px. */
export const CAMPO = 'h-9 rounded-lg border-border bg-card text-sm shadow-none';
/** La nota sotto un campo. */
export const NOTA_CAMPO = 'mt-1 text-xs text-muted-foreground';
/** Un avviso che non è un errore («Fai una prova quando puoi»): grigio, con la sua icona. */
export const AVVISO = 'flex items-start gap-1.5 rounded-md border border-border bg-muted/50 px-3 py-2 text-xs leading-snug text-foreground';
/** Un avviso da fare (la password che non si legge più): ambra, perché c'è qualcosa da fare. */
export const AVVISO_DA_FARE = 'flex flex-col gap-2 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-[13px] leading-snug text-amber-900 sm:flex-row sm:items-center sm:justify-between dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200';
/** La barra in fondo a una scheda: resta in fondo allo schermo mentre si scorrono i campi (dal tablet in su: al telefono coprirebbe mezzo schermo). */
export const BARRA = 'z-10 flex flex-col gap-2 rounded-b-xl border-t border-border bg-card px-4 py-3 sm:sticky sm:bottom-0 sm:shadow-[0_-6px_12px_-10px_rgba(15,23,42,0.25)] md:px-5';
/** Il campo dell'indirizzo della prova, nella barra: alto come i pulsanti, con gli angoli e il bordo del menu (`placeholder:` lo dice un campo, non un pulsante). */
export const CAMPO_BARRA = 'h-[30px] rounded-lg border-border bg-card text-sm shadow-none placeholder:text-muted-foreground sm:max-w-xs';

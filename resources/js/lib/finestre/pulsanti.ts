// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I pulsanti delle finestre dello studio (Coda 1070), gli stessi delle pagine: piccoli, alti 30 px. In fondo a destra, sempre nello stesso ordine:
 * prima l'azione, poi «Annulla», come «Salva» e «Annulla» nei moduli (decisione 916).
 */
const FORMA =
    'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg px-3 text-xs font-semibold whitespace-nowrap shadow-2xs transition-colors disabled:cursor-not-allowed disabled:opacity-50';

/** L'azione della finestra: «Salva», «Aggiungi», «Invia». */
export const PULSANTE_SCURO = `${FORMA} bg-neutral-950 text-white hover:bg-neutral-800 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200`;
/** «Annulla», «Chiudi» e le azioni secondarie. */
export const PULSANTE_CHIARO = `${FORMA} border border-neutral-300 bg-card text-foreground hover:bg-muted/70 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700`;
/** L'azione che toglie qualcosa: «Elimina». */
export const PULSANTE_ROSSO = `${FORMA} bg-red-600 text-white hover:bg-red-700 dark:bg-red-600 dark:hover:bg-red-700`;
/** L'azione che chiede attenzione, ma non toglie niente. */
export const PULSANTE_AMBRA = `${FORMA} bg-amber-600 text-white hover:bg-amber-700 dark:bg-amber-600 dark:hover:bg-amber-700`;
/**
 * La crocetta in alto a destra di un cassetto o di una finestra, come quella delle guide (`ui/sheet`): la X senza la scritta
 * «Chiudi», che resta per chi legge lo schermo (`sr-only`). 32 px da toccare, l'icona di 16 (11/12/2026, chiesto da Vincenzo).
 */
export const CROCETTA =
    'inline-flex size-8 shrink-0 cursor-pointer items-center justify-center rounded-md -mr-2 text-foreground opacity-70 transition-opacity hover:opacity-100 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-hidden';
/** La fila dei pulsanti, anche sul telefono: accanto finché ci stanno, poi a capo. */
export const FILA_PULSANTI = 'flex flex-row flex-wrap justify-end gap-2';
/** L'icona dentro un pulsante. */
export const ICONA = 'size-3.5 shrink-0';

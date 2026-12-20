// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le classi dei moduli delle pagine d'ingresso nella grafica nuova: le stesse della pagina del codice all'accesso approvata con
 * il portale (compito 8, scena 5), scritte una volta sola perché le nove pagine non si allontanino l'una dall'altra.
 */

/** L'etichetta sopra il campo. */
export const ETICHETTA = 'text-[13px] font-medium text-foreground';

/**
 * Il campo: 36 px, angoli di 8, il bordo che diventa nero con il fuoco. Il testo è a 16 px sul telefono e a 13 da md in su
 * (12/12): sotto i 16 px Safari dell'iPhone ingrandisce la pagina al tocco del campo, e dopo l'accesso la dashboard, che arriva
 * senza ricaricare, restava ingrandita.
 */
export const CAMPO =
    'h-9 rounded-lg border-border bg-card px-2.5 text-base md:text-[13px] shadow-none placeholder:text-slate-400 focus-visible:border-foreground focus-visible:ring-3 focus-visible:ring-foreground/10 dark:placeholder:text-slate-500';

/** Il campo che non si cambia (l'email del link o dell'invito): lo stesso, su fondo grigio e con il testo spento. */
export const CAMPO_FISSO = `${CAMPO} bg-muted/50 text-muted-foreground focus-visible:border-border focus-visible:ring-0`;

/** La riga d'aiuto sotto il campo (il minimo della password). */
export const AIUTO = 'text-xs text-muted-foreground';

/** Il pulsante principale, nero (bianco nel tema scuro) come «Nuovo condominio», a tutta larghezza. */
export const PULSANTE =
    'inline-flex h-8 w-full cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-3 text-[13px] font-semibold text-white shadow-2xs transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200';

/** Il collegamento nel testo e nella striscia in fondo alla card. */
export const COLLEGAMENTO =
    'cursor-pointer font-medium text-slate-700 underline underline-offset-[3px] hover:text-foreground dark:text-slate-300';

/** L'avviso in testa al modulo: com'è andata (verde) o che cosa manca (arancio). */
export const AVVISO_FATTO =
    'rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-[13px] text-emerald-800 dark:border-emerald-800/70 dark:bg-emerald-950/35 dark:text-emerald-300';
export const AVVISO_ATTENZIONE =
    'rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-[13px] text-amber-800 dark:border-amber-800/50 dark:bg-amber-500/15 dark:text-amber-300';

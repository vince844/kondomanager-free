// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Un solo aspetto per tutti i suggerimenti della grafica nuova (decisione del 05/12/2026).
 *
 * Il suggerimento (`ui/tooltip`) è nero con la scritta bianca, nel tema chiaro e nel tema scuro; nel tema scuro un bordo grigio sottile lo stacca dalla
 * pagina, che è quasi nera anche lei. Scritta di 12 pixel, larga al massimo 320 pixel. Le pagine non lo colorano e non lo misurano: possono solo dargli
 * una larghezza fissa di 320 pixel per un dettaglio a righe (`w-80`), lo spazio fra i paragrafi (`space-y-*`), lo strato (`z-*`) e
 * `pointer-events-none`. La guardia è `components/ui/tooltip/SuggerimentiUguali.test.ts`.
 *
 * L'icona «i» che lo apre è grigia e diventa nera al passaggio (bianca nel tema scuro), 14 pixel: `CLASSE_DELLA_I` sull'elemento che riceve il mouse.
 */
export const STILE_DEL_SUGGERIMENTO =
    'z-50 w-fit max-w-80 rounded-md bg-neutral-950 px-3 py-1.5 text-xs leading-snug text-balance text-white dark:border dark:border-neutral-700';

/** Il colore della «i»: grigia, nera al passaggio del mouse (bianca nel tema scuro). La misura è `h-3.5 w-3.5` sull'icona. */
export const CLASSE_DELLA_I = 'text-muted-foreground transition-colors hover:text-foreground';

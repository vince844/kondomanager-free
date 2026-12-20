// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le barre di schede della dashboard dello studio («Tutte, Segnalazioni…», «6 mesi, 12 mesi», «Da verificare, Critici…»): come il menu in alto, la
 * barra è bianca e la scheda in cui si è ha il fondo grigio. Stanno qui perché siano tutte uguali.
 *
 * Sul telefono la barra è una riga sola che si scorre col dito, come le linguette degli elenchi (`LinguetteStatoElenco`): a capo, cinque schede
 * prendevano tre righe. Dal tablet in su vanno a capo. Chi la usa mette solo `flex` o `inline-flex` e lo spazio fra le schede.
 */
export const BARRA_SCHEDE = 
    'max-w-full items-center overflow-x-auto rounded-lg border border-border bg-card p-0.5 text-xs [scrollbar-width:none] sm:flex-wrap [&::-webkit-scrollbar]:hidden';

export const classiScheda = (attiva: boolean): string =>
    `shrink-0 whitespace-nowrap ${attiva ? 'bg-secondary text-secondary-foreground' : 'text-muted-foreground hover:bg-muted/60 hover:text-foreground'}`;

/** Il numero dentro una scheda: nero su quella in cui si è, grigio sulle altre. */
export const classiNumeroScheda = (attiva: boolean): string =>
    attiva
        ? 'bg-neutral-900 text-white dark:bg-neutral-100 dark:text-neutral-950'
        : 'bg-neutral-200/85 text-neutral-700 dark:bg-neutral-800 dark:text-neutral-300';

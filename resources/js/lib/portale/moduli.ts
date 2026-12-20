// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Ciò che i moduli del condòmino nel portale (comunicazione, evento, segnalazione, documento) hanno in comune, oltre ai componenti di
 * `components/portale/moduli/` (decisione 1547 (3)).
 */

/** L'asterisco dei campi obbligatori, come nei moduli dello studio. Sta qui perché nei `.vue` del portale i colori degli stati non si scrivono a mano. */
export const CLASSE_ASTERISCO = 'text-red-600 dark:text-red-400';

/**
 * Il pallino della priorità nel menu, come nei moduli dello studio. «Bassa» in grigio neutro: nel tema scuro il portale usa i grigi
 * dello studio, non l'ardesia.
 */
export const PUNTO_DELLA_PRIORITA: Record<string, string> = {
    urgente: 'bg-red-500',
    alta: 'bg-orange-500',
    media: 'bg-sky-500',
    bassa: 'bg-neutral-400 dark:bg-neutral-500',
};

/** Il pallino dello stato della segnalazione, come in «Modifica segnalazione» dello studio. */
export const PUNTO_DELLO_STATO: Record<string, string> = {
    aperta: 'bg-emerald-500',
    'in lavorazione': 'bg-amber-500',
    chiusa: 'bg-neutral-400 dark:bg-neutral-500',
};

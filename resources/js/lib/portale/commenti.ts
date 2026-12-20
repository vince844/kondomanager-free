// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { trans } from 'laravel-vue-i18n';
import { pesoDelFile } from '@/lib/portale/bacheca';
import type { FotoDellaSegnalazione } from '@/types/portale';

/**
 * I colori della nuvoletta dei commenti del portale, gli stessi del pannello dello studio (`components/commenti/Commento.vue`, decisioni 465 e 471;
 * Vincenzo, 19/12: «facciamo lo stesso per il portale dei condòmini»). Pubblicato: azzurro pieno con l'ombra; in attesa: ambra tratteggiato.
 * Stanno qui e non nei componenti, perché le guardie del portale vogliono i colori degli stati fuori dai file `.vue`.
 */

/** La nuvoletta del testo. */
export function classiDellaNuvoletta(inAttesa: boolean): string {
    return inAttesa
        ? 'border border-dashed border-amber-300 bg-amber-50 dark:border-amber-700/60 dark:bg-amber-900/10'
        : 'border border-sky-200 bg-sky-50 shadow-sm dark:border-sky-700/50 dark:bg-sky-900/10';
}

/** La punta della nuvoletta verso il nome: un quadrato ruotato di cui la cornice mostra la metà alta, negli stessi colori. */
export function classiDellaCodina(inAttesa: boolean): string {
    return inAttesa
        ? 'border-dashed border-amber-300 bg-amber-50 dark:border-amber-700/60 dark:bg-amber-900/10'
        : 'border-sky-200 bg-sky-50 dark:border-sky-700/50 dark:bg-sky-900/10';
}

/** La scheda di un file della segnalazione, come nello studio (`AllegatiRiquadro.vue`, Vincenzo 19/12): ambra leggera finché lo studio non l'approva. */
export function classiDellaSchedaDelFile(inAttesa: boolean): string {
    return inAttesa ? 'border-amber-200 bg-amber-50/50 dark:border-amber-800/60 dark:bg-amber-950/20' : 'border-border bg-card';
}

/** Il badge «in attesa» sul fondo nero del visore delle foto, lo stesso dello studio. */
export const CLASSE_ATTESA_SUL_NERO = 'border-amber-400/40 bg-amber-500/20 text-amber-200';

/**
 * Sotto il nome del file, come nello studio: chi l'ha caricato e il peso («Tu · 160 KB», «Lo studio · 2,1 MB»). Del file di un vicino solo il
 * peso: il suo nome non arriva al portale.
 */
export function chiEPesoDelFile(voce: FotoDellaSegnalazione): string {
    const chi = voce.tua ? trans('portale.bacheca.commenti_card.tu') : voce.dallo_studio ? trans('portale.segnalazioni.scheda.lo_studio') : '';

    return [chi, voce.peso ? pesoDelFile(voce.peso) : ''].filter((pezzo) => pezzo !== '').join(' · ');
}

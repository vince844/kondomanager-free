// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import type { MomentoDellEsercizio } from '@/types/gestionale/esercizi';

/**
 * I quattro momenti di un esercizio (decisione 1081), come li scrive il server (`Esercizio::IN_CORSO` è ancora `aperto`), con il badge della bozza
 * approvata (decisione 1145): `rounded-md`, mai pillole; verde l'in corso, grigi gli altri. Lo stato non si cambia a mano: l'in corso diventa terminato
 * con l'apertura del nuovo esercizio.
 */
export const BADGE_DEL_MOMENTO = 'inline-flex items-center whitespace-nowrap rounded-md px-1.5 py-px text-xs font-medium';

const GRIGIO = 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300';

export const MOMENTI_DELL_ESERCIZIO: Record<MomentoDellEsercizio, { label: string; classi: string }> = {
    aperto: { label: 'In corso', classi: 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300' },
    terminato: { label: 'Terminato', classi: GRIGIO },
    approvato: { label: 'Approvato', classi: GRIGIO },
    bloccato: { label: 'Bloccato', classi: GRIGIO },
    // Uno stato rimasto da una versione di prima (la migrazione dei quattro momenti lo riporta): si legge com'è.
    chiuso: { label: 'Chiuso', classi: GRIGIO },
};

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I campi dei moduli e delle finestre dello studio (Coda 1070): angoli, bordo e fondo del menu accanto (`MenuFiltroSelect` con `altezza-media`), senza
 * l'ombra che faceva sembrare il campo più alto. Vanno nella classe di `Input` e di `Textarea`.
 */
export const CAMPO = 'h-9 rounded-lg border-border bg-card shadow-none';
/** Un testo su più righe: l'altezza la danno le righe. */
export const CAMPO_LUNGO = 'rounded-lg border-border bg-card shadow-none';
/** Il bordo di un campo che il server ha rifiutato: si aggiunge dopo. */
export const CAMPO_ERRATO = 'border-red-500 dark:border-red-400';

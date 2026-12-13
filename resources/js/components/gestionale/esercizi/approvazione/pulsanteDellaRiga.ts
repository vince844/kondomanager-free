// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il pulsante piccolo delle righe di «Approva il …» e dei suoi cassetti: apre un cassetto, porta a un passo della pagina o esce verso un'altra pagina.
 * Alto 26 px, testo da 12 px, chiaro, con la freccia dopo la parola: `ArrowRight` per ciò che resta nella pagina, `ArrowUpRight` per ciò che ne esce.
 * Una costante sola, perché restino tutti uguali. I pulsanti di navigazione e di azione («Avanti», «Approva il …», «Emetti le rate…») restano da 30 px.
 */
export const PULSANTE_DELLA_RIGA = 'inline-flex h-[26px] shrink-0 cursor-pointer items-center justify-center gap-1 rounded-md border border-neutral-300 bg-card px-2 text-xs font-medium whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70 disabled:cursor-not-allowed disabled:opacity-50 dark:border-border';

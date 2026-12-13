// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/** Una frase del server con le cifre: fra il segno dell'euro e il numero lo spazio non si spezza, così «€ 600,01» non va a capo a metà. */
export function euroFermo(testo: string | null | undefined): string {
  return (testo ?? '').replace(/€ (?=-?\d)/g, '€\u00a0')
}

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { ref } from 'vue'
import { leggiLaFinestra, type FinestraDaQuando, type ValoreDellaScelta } from '@/lib/gestionale/daQuando/daQuando'

/**
 * La finestra «Da quando valgono?» per una pagina (Coda 956). Dopo una richiesta riuscita la pagina chiama `apri(page, rifai)`: se la risposta porta la
 * finestra nel flash, la mostra e ricorda come rifare la stessa richiesta con la scelta (`dal`). Annulla la chiude e non rifà niente: lo stato della
 * pagina (la griglia, la scheda aperta) resta com'era.
 */
export function useDaQuando() {
  const finestra = ref<FinestraDaQuando | null>(null)
  let rifai: ((dal: ValoreDellaScelta) => void) | null = null

  /** Vero se la risposta chiede la scelta: la pagina allora non chiude le sue finestre e non dà l'esito per fatto. */
  const apri = (page: unknown, rifaiConLaScelta: (dal: ValoreDellaScelta) => void): boolean => {
    const trovata = leggiLaFinestra(page)
    if (trovata === null) return false
    finestra.value = trovata
    rifai = rifaiConLaScelta
    return true
  }

  const scegli = (dal: ValoreDellaScelta) => {
    const f = rifai
    finestra.value = null
    rifai = null
    f?.(dal)
  }

  const annulla = () => {
    finestra.value = null
    rifai = null
  }

  return { finestra, apri, scegli, annulla }
}

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { getCurrentScope, onScopeDispose } from 'vue';
import { router } from '@inertiajs/vue3';

/** Per quanto resta buona la risposta preparata passando sopra una card: abbastanza per arrivare al clic, poco perché non diventi vecchia. */
export const DURATA_PRECARICAMENTO = '15s';

/** Il numero che distingue gli elenchi di una stessa pagina nei dati preparati. */
let elenchi = 0;

/**
 * La risposta di un filtro preparata prima del clic (il precaricamento di Inertia), per le card degli elenchi (12/12/2026): passando sopra una
 * card il server risponde già, e al clic l'elenco cambia senza attesa.
 *
 * ## Quando i dati preparati diventano vecchi
 *
 * Ogni visita che non è dell'elenco — un'eliminazione, un'azione in blocco, un ricaricamento dopo un'azione, un'altra pagina — apre una
 * **generazione** nuova, e ciò che si è preparato in una generazione passata si butta prima del clic. Anche ciò che arriva **dopo** l'azione: una
 * preparazione partita prima di un'eliminazione può tornare dopo, con la riga eliminata dentro, e Inertia la terrebbe (con un'etichetta svuota
 * solo ciò che è già arrivato). Così nessuna azione ha bisogno di ricordarsi di buttarli.
 *
 * Si ascoltano le visite solo dalla prima preparazione: un elenco che non prepara niente non ascolta niente.
 *
 * ⚠️ La risposta preparata vale solo se la richiesta del clic è **uguale**: indirizzo, parametri, `only` e `reset` (Inertia ignora soltanto i
 * callback e opzioni come `preserveState`). Chi prepara costruisce i parametri con la stessa funzione del clic.
 */
export function usePreparazioneDellElenco() {
  const etichetta = `elenco-${++elenchi}`;
  let generazione = 0;
  const generazioniPreparate = new Set<number>();
  /** Le visite partite dall'elenco, che non rendono vecchio niente. */
  const nostre = new Set<string>();
  let togliAscolto: (() => void) | null = null;

  function ascoltaLeVisite() {
    if (togliAscolto) return;
    togliAscolto = router.on('finish', (evento) => {
      const visita = evento.detail.visit;
      if (visita.prefetch) return;
      if (visita.id && nostre.delete(visita.id)) return;
      generazione++;
      router.flushByCacheTags(etichetta);
    });
  }

  /** Butta ciò che si è preparato nelle generazioni passate. Lo chiama il clic, prima di partire. */
  function primaDelClic() {
    const vecchie = [...generazioniPreparate].filter((g) => g !== generazione);
    if (vecchie.length === 0) return;
    router.flushByCacheTags(vecchie.map((g) => `${etichetta}@${g}`));
    vecchie.forEach((g) => generazioniPreparate.delete(g));
  }

  /** Da passare come `onBefore` alla visita del clic: la segna come dell'elenco. */
  function segnaNostra(visita: { id?: string }) {
    if (togliAscolto && visita.id) nostre.add(visita.id);
  }

  /** Prepara la risposta di una visita GET con questi parametri e opzioni (`only`, `reset`): gli stessi che userà il clic. */
  function prepara(url: string, data: Record<string, unknown>, opzioni: { only?: string[]; reset?: string[] } = {}) {
    ascoltaLeVisite();
    primaDelClic();
    generazioniPreparate.add(generazione);
    router.prefetch(
      url,
      // ⚠️ Anche la preparazione va segnata come dell'elenco: Inertia annuncia la sua fine come una visita qualunque (`prefetch` falso
      // nell'evento, provato con Inertia 3.11.0), e senza segno aprirebbe una generazione nuova buttando proprio ciò che ha preparato.
      { method: 'get', data, ...opzioni, onBefore: segnaNostra } as Parameters<typeof router.prefetch>[1],
      { cacheFor: DURATA_PRECARICAMENTO, cacheTags: [etichetta, `${etichetta}@${generazione}`] },
    );
  }

  if (getCurrentScope()) {
    onScopeDispose(() => {
      if (!togliAscolto) return;
      togliAscolto();
      router.flushByCacheTags(etichetta);
    });
  }

  return { prepara, primaDelClic, segnaNostra };
}

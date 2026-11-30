// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { usePage, router } from "@inertiajs/vue3";
import type { Building } from "@/types/buildings";

type CondominioScelto = { id: string | number; esercizio_aperto?: { id?: string | number | null } | null };

/** Un numero, o un codice lungo (UUID, ULID): nell'indirizzo sta per un oggetto del condominio. */
const IDENTIFICATIVO = /^(\d+|[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}|[0-9A-HJKMNP-TV-Z]{26})$/i;

/** Le voci che portano a un oggetto ma non hanno un elenco proprio: tagliando lì si andrebbe a una pagina che non c'è. */
const SENZA_ELENCO = ['anagrafiche', 'scritture', 'conti', 'voci'];

/**
 * L'indirizzo della stessa pagina in un altro condominio (Coda 747).
 *
 * - l'esercizio dell'indirizzo diventa quello aperto del condominio scelto; senza (o senza saperlo), si va alla pagina del
 *   condominio;
 * - al primo altro identificativo ci si ferma: una fattura, un'unità, un piano sono del condominio di prima, quindi si va al
 *   loro elenco;
 * - quando l'indirizzo cambia in questo modo, i filtri (dopo il `?`) si tolgono: parlano dell'altro condominio.
 */
export function indirizzoNellAltroCondominio(url: string, attuale: string | number, scelto: CondominioScelto): string {
  const taglioCoda = url.search(/[?#]/);
  const percorso = taglioCoda === -1 ? url : url.slice(0, taglioCoda);
  const coda = taglioCoda === -1 ? '' : url.slice(taglioCoda);

  const segmenti = percorso.split('/');
  const gestionale = segmenti.indexOf('gestionale');
  const posizione = gestionale !== -1 && segmenti[gestionale + 1] === String(attuale)
    ? gestionale + 1
    : segmenti.findIndex((s) => s === String(attuale));
  if (posizione === -1) return url;

  const radice = [...segmenti.slice(0, posizione), String(scelto.id)];
  const resto: string[] = [];
  let cambiato = false;

  for (const segmento of segmenti.slice(posizione + 1)) {
    if (!IDENTIFICATIVO.test(segmento)) {
      resto.push(segmento);
      continue;
    }

    cambiato = true;
    if (resto[resto.length - 1] === 'esercizi') {
      const aperto = scelto.esercizio_aperto?.id;
      if (!aperto) return radice.join('/');
      resto.push(String(aperto));
      continue;
    }

    if (SENZA_ELENCO.includes(resto[resto.length - 1] ?? '')) return radice.join('/');
    break;
  }

  return [...radice, ...resto].join('/') + (cambiato ? '' : coda);
}

export function useCondominioDropdown() {
  const page = usePage<{
    condominio: Building;
    condomini: (Building & { esercizio_aperto?: { id: number } | null })[];
  }>();

  const selectCondominio = (id: string | number) => {
    // Il condominio scelto tra quelli disponibili, con il suo esercizio aperto.
    const scelto = page.props.condomini.find((c) => String(c.id) === String(id)) ?? { id };

    router.visit(indirizzoNellAltroCondominio(page.url, page.props.condominio.id, scelto), { preserveState: false, preserveScroll: true });
  };

  return { selectCondominio };
}

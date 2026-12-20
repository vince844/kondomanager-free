// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

export interface CategoriaEvento {
  id: number;
  name: string;
  description?: string | null;
  /** Il nome di uno dei dodici colori pronti (`lib/eventi/coloriCategorie.ts`). */
  colore?: string | null;
  /** Una categoria di serie: si cambia il colore, non il nome, e non si elimina. */
  di_serie?: boolean;
}

/** Nella pagina «Categorie» dell'agenda. */
export interface CategoriaEventoConNumeri extends CategoriaEvento {
  /** Gli eventi dei prossimi 60 giorni, contati come l'agenda. */
  in_arrivo: number;
  /** Tutti gli eventi, anche passati. */
  eventi_count: number;
}

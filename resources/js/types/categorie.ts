// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { Documento } from "./documenti";

export interface Categoria {
  id: number;
  name: string;
  description?: string;
  documenti_count: number;
  documenti: Documento[];
  /** Gli allegati (di fatture, persone, fornitori) che la usano: non stanno nell'archivio, ma ne impediscono l'eliminazione. */
  allegati_count?: number;
  /** «Fatture»: la usa il programma per gli allegati delle fatture, si rinomina e non si elimina. */
  del_programma?: boolean;
}
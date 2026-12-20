// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { Anagrafica, AnagraficaFornitore } from './anagrafiche';
import { Categoria } from './categorie';

export interface Fornitore {
  id: string; 
  ragione_sociale: string;
  partita_iva?: string;
  codice_fiscale?: string;
  indirizzo?: string;
  cap?: string;
  comune?: string;
  provincia?: string;
  nazione?: string;
  iscrizione_cciaa?: string;
  data_iscrizione_cciaa?: string;
  codice_ateco?: string;
  numero_iscrizione_ordine?: string;
  categoria_id?: string | number;
  certificazione_iso: boolean;
  capitale_sociale?: string;
  telefono?: string;
  cellulare?: string;
  fax?: string;
  email?: string;
  pec?: string;
  sito_web?: string;
  stato: string;
  note?: string;
  codice_sia?: string;
  codice_cuc?: string;
  codice_sepa?: string;
  referenti?: AnagraficaFornitore[];
  categoria?: Categoria;
  anagrafica_id?: number | string; 
  soggetto_ritenuta: boolean;
  perc_ritenuta?: string | number;
  perc_imponibile_ritenuta?: string | number;
  codice_tributo?: string;
  giorni_scadenza?: number;
  modalita_pagamento_default?: string;
  iban_principale?: string;
  tipo_ritenuta?: string | null;
  natura_percipiente?: string | null;
  residente_fiscale?: boolean;
  regime_forfetario?: boolean;
  forfetario_dichiarato_il?: string | null;
  forfetario_riferimento?: string | null;
  provvigioni_base_ridotta?: boolean;
  provvigioni_dichiarazione_il?: string | null;
  /** Il ruolo di ogni referente (Titolare, Amministratore…), solo nell'elenco. */
  referenti_ruoli?: Array<{ id: number | string; ruolo: string | null }>;
  /** Tutte le fatture registrate: con almeno una il fornitore non si elimina. Solo nell'elenco. */
  fatture_count?: number;
  /** Le fatture aperte o pagate in parte, senza le note di credito. Solo nell'elenco. */
  fatture_da_pagare?: number;
}


/**
 * La testa della scheda del fornitore (decisione 947): la card del nome e i numeri sulle linguette. Arriva in ogni
 * pagina della scheda nella prop `testa` (`App\Support\Fornitori\TestaDelFornitore`).
 */
export interface TestaFornitore {
  id: number;
  ragione_sociale: string;
  stato: string;
  categoria: string | null;
  partita_iva: string | null;
  codice_fiscale: string | null;
  conteggi: { referenti: number; debiti: number; documenti: number };
}

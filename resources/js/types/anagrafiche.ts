// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { Building } from './buildings';

export interface AnagraficaPivot {
  /** L'id della riga di titolarità: le rotte di modifica e «Dissocia» lavorano per periodo (1.11.0-beta.31). */
  id: number;
  tipologia: string;
  quota: number;
  tipologie_spese: string | null;
  data_inizio: string | null;
  data_fine: string | null;
  attivo: boolean;
  note: string | null;
  /** La riga fa parte di un passaggio registrato (uscente o entrante): il ruolo non si cambia da «Modifica» (decisione 24). */
  agganciata_a_passaggio?: boolean;
}

export interface DocumentType {
  label: string;
  id: string;
};

export interface AnagraficaFornitorePivot {
  fornitore_id: number;
  anagrafica_id: number;
  ruolo: string;
  referente_principale: boolean;
}

export interface SaldoAmounts {
  iniziale: number;
  finale: number;
}

export interface Saldo {
  iniziale: string; 
  finale: string;   
  amounts: SaldoAmounts; 
}

export interface Anagrafica {
  id: string
  nome: string
  indirizzo: string
  codice_fiscale: string
  luogo_nascita: string
  data_nascita: string
  numero_documento: string
  tipologia_documento: string
  scadenza_documento: string
  email: string
  email_secondaria: string
  pec: string
  telefono: string
  cellulare: string
  note: string
  user_id: string | null
  condomini: Building[] 
  /** Come si convoca (art. 66 disp. att.): vuoto, il programma lo propone dai dati. */
  mezzo_convocazione?: 'pec' | 'raccomandata' | 'a_mano' | 'fax' | null
  /** Il giorno in cui la persona ha comunicato la sua PEC, `aaaa-mm-gg`. */
  pec_comunicata_il?: string | null
}

export interface AnagraficaWithPivot extends Anagrafica {
  pivot: AnagraficaPivot
  saldo: Saldo
}

export interface AnagraficaFornitore extends Anagrafica {
  pivot: AnagraficaFornitorePivot
}

/**
 * Un'unità di una persona nell'elenco delle anagrafiche (`UnitaDellePersone::perLElenco()`, decisione 1544): la riga della card «Unità
 * immobiliari» della scheda, con il condominio e `in_corso` (attiva, senza fine o con la fine da oggi in poi).
 */
export interface UnitaDellaPersona {
  id: number
  etichetta: string
  condominio_id: number | null
  condominio: string | null
  tipologia: string | null
  quota: number | string | null
  attivo: boolean
  in_corso: boolean
  data_inizio: string | null
  data_fine: string | null
}

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { Millesimo } from './millesimi';
import { Palazzina } from './palazzine';
import { Scala } from './scale';
import { Building } from '../buildings';
import { Component } from 'vue';

export interface Tabella {
  id: number;
  condominio_id: number;
  nome: string;
  tipo: 'standard' | 'ascensore' | 'scale' | 'riscaldamento' | 'acqua' | 'lastrico' | 'speciale' | 'altro';
  quota: 'millesimi' | 'persone' | 'kwatt' | 'mtcubi'| 'quote';
  regole_calcolo?: Record<string, any> | null;
  descrizione?: string;
  note?: string;
  attiva: boolean;
  numero_decimali: number;
  /** Come si forma la tabella (issue #75): a mano, o in due passaggi. */
  formazione?: 'a_mano' | 'due_passaggi';
  /** La voce «Edifici» nel menu della tabella: la tabella è in due passaggi, o il condominio ha delle palazzine. */
  con_edifici?: boolean;
  data_inizio?: string | null; 
  data_fine?: string | null; 
  created_by?: number | null;
  updated_by?: number | null;
  created_at: string;
  updated_at: string;
  millesimi: Millesimo[];
  condominio: Building
  palazzina: Palazzina;
  scala: Scala;
  immobili_count?: number;
  conti_count?: number;
}

export interface StatusType {
  value: string;
  label: string;
  icon: Component;
  colorClass: string;
}

export interface TabellaDropdown {
  id: number;
  nome: string;
}

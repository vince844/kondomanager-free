// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { Anagrafica } from './anagrafiche';
import { User } from './users';
import { Building } from './buildings';
import { Component } from 'vue';

export type PriorityValue = 'bassa' | 'media' | 'alta' | 'urgente';
export type StatoValue = 'aperta' | 'in lavorazione' | 'chiusa';
export type PublishedValue = boolean;

export type Stats = {
  bassa: number;
  media: number;
  alta: number;
  urgente: number;
};

export interface ConteggiStatoSegnalazioni {
  tutte: number;
  aperte: number;
  in_lavorazione: number;
  chiuse: number;
  da_approvare: number;
  bozze: number;
}

export interface PriorityType {
  value: PriorityValue;
  label: string;
  icon: Component;
  colorClass: string;
}

export interface StatoType {
  value: StatoValue;
  label: string;
  icon: Component;
  colorClass: string;
}

export interface PublishedType {
  value: PublishedValue;
  label: string;
  icon: Component;
  colorClass: string;
}

export interface AssegnataA {
  id: number;
  name: string;
  attivo: boolean;
  da?: string | null;
  il?: string | null;
  alle?: string | null;
}

export interface Segnalazione {
    id: number;
    subject: string;
    description: string;
    created_at: string;
    creata_il?: string;
    data_riferimento?: string | null;
    created_by: {
      user: User
      anagrafica: Anagrafica;
    };
    assegnata_a: AssegnataA | null;
    seguita_da?: string | null;
    condominio: {
      option: any;             
      full: Building;           
    };
    priority: PriorityValue;  
    stato: StatoValue;  
    /** «Dove» (Coda 1179): la parte del palazzo e la parola dello studio («Appartamento» per `casa_mia`); `null` se manca. */
    dove?: string | null;
    /** Con «Altro»: il posto scritto a parole (decisione 1601). */
    dove_altro?: string | null;
    dove_parola?: string | null;
    is_resolved: boolean;
    is_locked: boolean;
    is_featured: boolean;
    is_private: boolean;
    is_published: boolean;
    is_approved: boolean;
    can_comment: boolean; 
    anagrafiche: Anagrafica[];
    // Quanti commenti e allegati (decisione 453), calcolati dal server; solo nelle righe degli elenchi.
    contatori?: { commenti: number; allegati: number; in_attesa: number };
  }
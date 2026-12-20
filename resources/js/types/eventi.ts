// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { Component } from 'vue';
import { Anagrafica } from './anagrafiche';
import { User } from './users';
import { Building } from './buildings';
import { CategoriaEvento } from './categorie-eventi';

export type Stats = {
  next_seven_days: number,
  next_fourteen_days: number,
  next_twentyeight_days: number,
};

export type Recurrence = {
  frequency: 'daily' | 'weekly' | 'monthly' | 'yearly';
  interval: number;
  by_day: string[]; // e.g., ['MO', 'TU']
  until: string | null;
};

export interface VisibilityType {
  value: string;
  label: string;
  icon: Component;
  colorClass: string;
}

// NUOVO: Definiamo la struttura del campo JSON 'meta'
export interface EventoMeta {
  type?: string;              // es. 'emissione_rata', 'scadenza_rata_condomino'
  status?: string;            // es. 'pending', 'paid', 'partial', 'reported'
  requires_action?: boolean;  // Il flag per l'Inbox
  action_url?: string;        // Link per l'admin
  importo_originale?: number;
  importo_pagato?: number;    // Il pagato netto con il segno: un credito usato su un'altra rata o restituito lo riduce
  importo_riportato?: number;  // Quanto la chiusura dell'esercizio ha portato nel nuovo (1.13.0-beta.3); assente se la rata non è riportata
  riportata_nel?: string;      // «2027», o «2026/2027»: dove è stata riportata
  importo_versato?: number;   // Il contante versato dalla persona sulle sue quote da pagare; assente in un promemoria di prima: vale il pagato
  importo_restante?: number;
  da_compensare?: number;     // Quanto di una quota da pagare aspetta la compensazione con un credito sulla stessa rata
  reported_at?: string;
  context?: Record<string, any>; // IDs vari (rata_id, piano_rate_id)
  [key: string]: any;         // Permette qualsiasi altro campo futuro
}

export interface Evento {
  id: number;
  title: string;
  description: string;
  created_at: string;
  occurs: string | Date; // Per retrocompatibilità con eventi manuali
  occurs_at: string;     // Stringa formattata
  start_time?: string;   // Nuovo standard datetime
  end_time?: string;     // Nuovo standard datetime
  categoria: CategoriaEvento;
  category_id?: number;
  recurrence_id: number | null;
  recurrence?: Recurrence; 
  created_by: {
    user: User;
    anagrafica: Anagrafica;
  };
  condomini:  Building[];
  condomini_ids?: number[];
  anagrafiche: Anagrafica[];
  occurrence_index?: number;
  note?: string;
  visibility?: string;
  is_approved: boolean;
  
  // --- CAMPO AGGIUNTO ---
  meta?: EventoMeta | null; 

  // Coda 1027: un compito rimandato con «Ricordamelo» che l'agenda mostra; `torna_il` è il giorno (gg/mm/aaaa) in cui resta se lo si elimina da qui; `cambiato` dice che quel giorno è stato scelto dopo il rinvio.
  rinvio_del_compito?: { torna_il: string; cambiato?: boolean } | null;
}
/** Una persona di una rata raggruppata nell'agenda dello studio (decisione 935). */
export interface PersonaDellaRata {
  evento_id: number;
  anagrafica_id: number | null;
  nome: string;
  importo: number; // centesimi
}

/**
 * Una riga dell'agenda dello studio (decisione 935): l'evento, il giorno e le ore nel fuso del programma, come si ripete,
 * le rate raggruppate e che cosa può farne chi guarda.
 */
export interface RigaAgendaStudio extends Evento {
  giorno: string;          // AAAA-MM-GG
  ora: string;             // HH:MM
  ora_fine: string | null;
  ricorrenza?: { frequency: string; interval: number; by_day: string[]; until: string | null } | null;
  gruppo: {
    persone: PersonaDellaRata[];
    totale: number;        // centesimi
    numero_rata: number | string | null;
    piano_url: string | null;
  } | null;
  puo: { modificare: boolean; eliminare: boolean; approvare: boolean };
  /** Dove si cambia una riga che non si cambia da qui: la seduta di un'assemblea porta all'assemblea. */
  apri?: { etichetta: string; url: string } | null;
}

/** L'evento come lo manda `EditEventoResource` alla pagina «Modifica evento» (decisione 935). */
export interface EventoDaModificare {
  id: number;
  title: string;
  description: string | null;
  note: string | null;
  visibility: string;
  start_time: string;
  end_time: string;
  recurrence_id: number | null;
  category_id: number | null;
  condomini_ids: number[];
  anagrafiche: { id: number; nome: string }[];
  recurrence?: { frequency: string | null; interval: number | null; by_day: string[] | null; until: string | null } | null;
}

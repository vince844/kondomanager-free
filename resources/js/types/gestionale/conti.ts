// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// types/gestionale/conti.ts

export interface DettaglioCopertura {
  piano: string;
  piano_rate_id: number;
  importo: number; // in centesimi
  fonte: 'diretta' | 'indiretta' | 'mista';
  stato: 'bozza' | 'approvato';
  is_shifted?: boolean; // Per identificare gli spostamenti
  is_auto?: boolean;    // Per identificare i Jolly/NULL
  is_bozza?: boolean;
  note?: string | null;
}

export interface AddebitoPersonale {
  tipo: 'condominiale' | 'privato';
  immobile: string;
  proprietario: string;
  importo: number; // in centesimi
}

/** Una fattura che ha portato la voce oltre il preventivo (rilievo M4 della tappa 2 della 1.13.0-beta.3). */
export interface FatturaDelloSforo {
  numero: string;
  /** `gg/mm/aaaa`. */
  data: string | null;
  /** La parte della fattura sulla voce, in centesimi. */
  importo: number;
  /** `rendiconto` = spesa ordinaria oltre il preventivo, si approva con il rendiconto; `urgente` = lavori urgenti, con la ratifica. */
  strada: 'rendiconto' | 'urgente';
  strategia: string;
  nota: string | null;
}

export interface StrategiaSforo {
  strategia: 'fondo_riserva' | 'conguaglio_fine_anno' | 'nuovo_piano_rate' | 'rata_integrativa';
  motivazione: string;
  importo: number; // in centesimi; lo sforo della voce, una volta sola
  /** Le fatture che lo hanno portato; assente nei dati di prima. */
  fatture?: FatturaDelloSforo[];
}

export interface Conto {
  id: number
  piano_conto_id: number
  parent_id: number | null
  // Fatto esplicito e persistito lato server — mai indovinato da importo/parent_id
  // (bug "voce a zero perde la tabella millesimale").
  is_capitolo: boolean
  // Voce di spesa "da esercizio precedente": filtra l'elenco "Già versato".
  richiede_gia_versato: boolean
  codice?: string | null
  nome: string
  descrizione: string | null
  tipo: 'spesa' | 'entrata'
  importo: string // Stringa formattata ("1.234,56 €")
  note: string | null
  is_tecnico?: boolean
  
  // Smart Fields (Nuovi)
  importo_raw?: number; // Importo in centesimi (necessario per calcoli JS)
  default_fornitore_id?: number | null
  fornitore_nome?: string | null
  tipo_spesa?: 'standard' | 'professionista' | 'lavori' | 'utenza'

  // Audit & Deviazioni (Tridente)
  addebiti_personali?: AddebitoPersonale[];
  strategie_sforo?: StrategiaSforo[];

  // Radar Copertura & Lucchetto
  impegnato?: number
  /** Preventivo vero, prima che il controller lo gonfi allo speso in caso di sforo. */
  budget_originale_raw?: number
  /** Speso reale in centesimi: fatture registrate (anche non pagate) + regolazioni immediate + commissioni. Zero per una voce di entrata. */
  speso_raw?: number
  /** L'incassato di una voce di entrata (l'incasso da terzi), positivo, in centesimi. Zero per una voce di spesa. */
  incassato_raw?: number
  percentuale_copertura?: number
  stato_copertura?: 'empty' | 'partial' | 'full' | 'over'
  piani_collegati?: string[]
  dettaglio_copertura?: DettaglioCopertura[] // Array per la tabella dettaglio
  has_rate_emesse?: boolean
  /**
   * Il blocco dei piani approvati, con la regola del salvataggio (`Conto::pianiCheBloccanoLaVoce`): i piani che tengono la voce, o un capitolo sopra di
   * lei, o che finanziano una spesa fuori preventivo registrata sulla voce, e la frase con la strada della bozza. Nullo se nessun piano approvato la tiene: allora
   * l'importo, il padre, il tipo, la tabella e le percentuali si cambiano. `importo_sale_da` (Coda 962, «La voce sale»): se non è nullo la voce può salire, in
   * centesimi, e non scende sotto quella cifra, quanto chiedono le rate; il resto resta fermo.
   */
  blocco?: { piani: Array<{ id: number, nome: string }>, frase: string, importo_sale_da?: number | null } | null
  /** Decisione 1122: i piani del blocco sono tutti di esercizi fotografati, e l'importo si scrive. */
  importo_fuori_dal_blocco?: boolean

  is_parent?: boolean
  is_frazionato?: boolean
  figli_names?: string[]
  importo_originale?: number
  importo_residuo: number; 
  formatted_residuo: string

  sottoconti?: Conto[]
  tabelle_millesimali?: ContoTabellaMillesimale[]
}

export interface ContoTabellaMillesimale {
  id: number
  conto_id: number
  tabella_id: number
  coefficiente: number
  tabella?: { 
    id: number
    nome: string
  }
  ripartizioni?: ContoRipartizione[]
}

export interface ContoRipartizione {
  id: number
  conto_tabella_millesimale_id: number
  soggetto: 'proprietario' | 'inquilino' | 'usufruttuario'
  percentuale: number
}

export interface TabellaMillesimale {
  id: number
  condominio_id: number
  nome: string
  principale: boolean
  descrizione?: string
}

// Tipi per la creazione/modifica di un conto
export interface CreateContoData {
  nome: string
  descrizione?: string | null
  tipo: 'spesa' | 'entrata'
  importo: string 
  parent_id?: number | null
  note?: string | null
}

export interface UpdateContoData extends Partial<CreateContoData> {
  id: number
}

// Utility types
export type ContoTipo = 'spesa' | 'entrata'
export type ContoSoggetto = 'proprietario' | 'inquilino' | 'usufruttuario'

// Helper semplificati
export const ContoHelpers = {
  // Fatto esplicito e persistito — mai indovinato da importo (l'euristica
  // precedente usava anche `importo.includes('0,00')`, che matcha per errore
  // anche "€ 10,00"). Vedi bug "voce a zero perde la tabella millesimale".
  isCapitolo(conto: Conto): boolean {
    return !!conto.is_capitolo
  },

  // Verifica se un conto ha sottoconti
  hasSottoconti(conto: Conto): boolean {
    return !!conto.sottoconti && conto.sottoconti.length > 0
  },

  // Verifica se l'importo è positivo
  hasImportoPositivo(conto: Conto): boolean {
    return conto.importo !== '€ 0,00' && conto.importo !== '0,00'
  },

  // Ottiene il colore in base al tipo di conto
  getTipoColor(tipo: ContoTipo): string {
    return tipo === 'spesa' ? 'text-red-600' : 'text-green-600'
  }
}
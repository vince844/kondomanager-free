// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

export interface Gestione {
  id: number;
  nome: string;
  tipo: string;
}

export interface Saldo {
  id: number;
  saldo_iniziale: number;
  /** L'origine del pregresso dichiarata dall'amministratore (1.12.0-beta.4); nulla = non dichiarata. */
  origine_dichiarata?: 'esercizio' | 'con_il_piano' | 'prima_del_primo' | null;
  esercizio_origine_id?: number | null;
  /**
   * Il flag **grezzo**, acceso alla generazione del piano. Non usarlo per decidere se
   * mostrare il lucchetto: fra generazione ed emissione è acceso mentre il saldo è ancora
   * correggibile. Serve solo a distinguere i lucchetti orfani, che non hanno un piano.
   */
  is_applicato: boolean;
  /**
   * Il lucchetto **calcolato**, che è l'autorità: con un piano risponde a «il piano è emesso
   * o ha incassi», senza piano ripiega su `is_applicato`. Lo calcola il server una volta per
   * piano — vedi `SaldoInizialeController::esponiLucchettoCalcolato()`.
   */
  e_bloccato: boolean;
  /**
   * 1.13.0-beta.3: la riga scritta dalla chiusura di un esercizio (il conguaglio portato nel nuovo). `riporto_anno` è «2026» o «2025/2026»,
   * `frase_del_riporto` dice come si toglie; non ha Modifica, Sblocca, Elimina. Li manda `SaldoInizialeController::esponiLucchettoCalcolato`.
   */
  chiusura_id?: number | null;
  e_riporto?: boolean;
  riporto_anno?: string | null;
  frase_del_riporto?: string | null;
  /** Coda 1115: la scheda «Conguaglio» dell'anno approvato, filtrata sulla persona; null senza persona o senza l'esercizio d'origine. */
  riporto_href?: string | null;
  /** Una riga del conguaglio di un passaggio di titolarità (B2), una coppia per ogni persona che entra: si tolgono insieme, mai una sola. */
  e_conguaglio?: boolean;
  /** 1.11.0-beta.44: una delle righe dell'arretrato di una successione (decisione 65). */
  e_arretrato?: boolean;
  /** Una gamba della coppia di una successione con l'arretrato agli eredi: si toglie solo con la successione (giro sulle correzioni, GC8). */
  e_conguaglio_con_arretrato?: boolean;
  /** Una riga fra le fonti dell'arretrato di una successione: si corregge annullando prima la successione (ultima revisione, UE7). */
  e_fonte_arretrato?: boolean;
  /** Rilievo V9 (1.11.0-beta.42): perché il piano che ha assorbito il saldo non si riscrive più, e come riaprirlo. */
  fermo_del_piano?: { perche: string | null; rimedi: string[]; ragioni: Array<'scrittura' | 'incasso' | 'credito' | 'riporto' | 'conguaglio'> } | null;
  subentro_id?: number | null;
  subentro?: { id: number; decorrenza: string; tipo_passaggio: string } | null;
  /**
   * 1.11.0-beta.53: il passaggio a cui l'amministratore ha legato la riga dal modale («Legato a un passaggio»). Una riga legata non occupa
   * il posto di un riporto e si toglie se il passaggio si annulla. `e_legata` e `passaggio_in_parole` («la vendita del 1 novembre 2026») li
   * manda il server (`SaldoInizialeController::esponiILegami`).
   */
  passaggio_id?: number | null;
  e_legata?: boolean;
  passaggio_in_parole?: string | null;
  /** Decisione 529: una riga della coppia del versamento di un erede sul debito ereditato, che si toglie solo stornando l'incasso. */
  e_versamento_erede?: boolean;
  origine: string;
  gestione_id: number;
  anagrafica_id: number | null;
  /** Il piano rate che ha assorbito questo saldo, cioè chi tiene il lucchetto. */
  piano_rate_id: number | null;
  piano_rate?: { id: number; nome: string } | null;
  gestione: Gestione;
  anagrafica: { 
    id: number;
    nome: string;
    cognome: string;
  } | null; 
}

export interface AnagraficaConSaldi {
  id: number;
  nome: string;
  cognome: string;
  saldi?: Saldo[]; 
  pivot?: {
    id?: number;
    tipologia: string;
    /** B2: il periodo della riga; `data_fine` compilata = titolare uscito (la riga resta per i suoi saldi). */
    data_inizio?: string | null;
    data_fine?: string | null;
  };
}

export interface ImmobileConSaldi {
  id: number;
  nome: string;
  interno: string | null;
  scala: { name: string } | null;
  palazzina: { name: string } | null;
  anagrafiche: AnagraficaConSaldi[];
  saldi: Saldo[]; 
  /** 1.11.0-beta.53: i passaggi a cui il modale può legare una riga di questa unità, dal più recente registrato (li manda il server). */
  passaggi_legabili?: PassaggioLegabile[];
}

/** Un passaggio a cui legare una riga del Wallet: l'id del passaggio padre, le parole, le persone, e se il registro ha una parte da regolare a mano. */
export interface PassaggioLegabile {
  id: number;
  parole: string;
  persone: string[];
  con_parte_a_mano: boolean;
}
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { Component } from 'vue';
import { Esercizio } from './esercizi';
import type { StatoDeiLavori } from '@/lib/gestionale/gestioni/lavori';

// Nel tuo file Vue (es. FatturaRegisterNew.vue)
export interface Gestione {
    id: number;
    nome: string;
    descrizione?: string;
    note?: string;
    data_inizio?: string;
    data_fine?: string;
    tipo: 'ordinaria' | 'straordinaria';
    
    /**
     * Il periodo nell'esercizio della pagina (Coda 967), solo nell'elenco delle gestioni: la riga di `esercizio_gestione`; `della_gestione` quando la riga
     * non ha date e si vedono quelle della gestione.
     */
    periodo?: PeriodoDellaGestione;

    /** I lavori di una straordinaria (Coda 1037), solo nell'elenco delle gestioni: in corso o finiti, e se si possono riaprire; null per un'ordinaria. */
    lavori?: StatoDeiLavori | null;

    // NUOVO: Array degli ID degli esercizi a cui questa gestione è collegata
    esercizio_ids?: number[]; 
}

export interface PeriodoDellaGestione {
    data_inizio: string | null;
    data_fine: string | null;
    della_gestione: boolean;
}

/**
 * «Aggancia al 2027» nell'elenco delle gestioni di un esercizio che non è in corso (decisione 1161; `GestioneController::aggancioDallaPagina`): l'esercizio
 * in corso dopo quello della pagina, «al 2027» e «nel 2027» come li dice la frase del wizard, e le gestioni della pagina che ci sono già.
 */
export interface AggancioAllInCorso {
    esercizio_id: number;
    nome: string;
    al: string;
    nel: string;
    /** Il primo giorno dell'esercizio in corso, `aaaa-mm-gg`: una straordinaria finita prima non ha un periodo nell'in corso (Coda 968). */
    inizio: string;
    /** L'ultimo giorno dell'esercizio in corso: una straordinaria che comincia dopo non ha un periodo nell'in corso. */
    fine: string;
    gia: number[];
}

export interface StatusType {
  value: string;
  label: string;
  icon: Component;
  colorClass: string;
}
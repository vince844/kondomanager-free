// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

export interface Incasso {
    id: number;
    numero_protocollo: string;
    data_competenza: string;    // YYYY-MM-DD
    data_registrazione: string; // YYYY-MM-DD
    causale: string;
    gestione_nome: string;
    cassa_nome: string;
    stato: 'registrata' | 'annullata' | 'bozza';
    /**
     * Stornato con il predicato dello storno (1.13.0-beta.2): anche quando l'originale resta «registrata» in un esercizio approvato o bloccato
     * (decisione 1081). La riga dice «Stornato» e non offre «Storna».
     */
    stornato?: boolean;
    
    // 🔥 CAMPI IMPORTI AGGIORNATI
    importo_totale_raw: number;       // Float per calcoli/colori
    importo_totale_cents: number;     // Centesimi interi: per fare i conti (1.11.0-beta.49)
    importo_totale_formatted: string; // Stringa "€ 100,00"
    
    pagante: {
        principale: string;
        altri_count: number;
        lista_completa: string;
        ruolo: string; 
        /** Coda 167: chi ha versato davvero, se non è la posizione. */
        versato_da?: string | null;
    };

    cassa_tipo_label: string;
    
    // CAMPO DETTAGLI AGGIORNATO (Non è più string!)
    dettagli_rate: Array<{
        numero: number;
        scadenza: string;
        importo_formatted: string;
        /** Coda 167 (R6): la rata di chi ha versato che riceve la parte in più; `null` sulle rate della posizione. */
        credito_di?: string | null;
    }>;
    
    anagrafica_id_principale: number | null; // Meglio number se l'ID è int

    /**
     * Decisione 539 (5), come il dettaglio (538): chi ha pagato davvero, composto dal server per i versamenti che hanno scritto le coppie degli eredi
     * (l'erede, con sotto «erede, sul debito di …»; il defunto «per il debito degli eredi»); null per gli altri incassi. `anagrafica_id` per l'estratto conto.
     */
    ha_pagato?: { nome: string; sotto: string | null; versato_da: string | null; anagrafica_id: number | null } | null;
}
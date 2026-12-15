// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Interfaccia per il dettaglio quote nel tooltip
 */
export interface DettaglioQuotaRata {
    unita: string;
    residuo: number;
    anagrafica: string;      
    ruolo: string;           
    is_credito: boolean;
    componente_saldo: number;
    componente_spesa: number;
    waterfall_start?: number;
    waterfall_cost?: number;
    waterfall_end?: number;
}

/**
 * Interfaccia per rappresentare una rata condominiale
 */
export interface Rata {
    /** ID univoco della rata (o della quota rata) */
    id: number;
    /** Descrizione della rata */
    descrizione: string;
    /** Importo residuo da pagare (può essere negativo se credito) */
    residuo: number;
    /** Importo da pagare in questa operazione */
    da_pagare: number;
    /** Indica se la rata è stata selezionata per il pagamento */
    selezionata: boolean;
    /** La rata è scaduta: lo dice il server (il giorno della scadenza non è scaduto, nel giorno dell'amministratore). */
    scaduta: boolean;
    /** La rata 0, il pregresso: lo dice il server dal numero della rata, non dalla descrizione. */
    pregresso?: boolean;
    /** Un interesse o una spesa addebitati alla persona. */
    accessorio?: boolean;
    /** Un accessorio scaduto o del giorno: l'ordine proposto lo mette prima del capitale (art. 1194 c.c.), e «Paga scadute» lo paga. */
    in_testa?: boolean;
    /** La parte della rata in un accordo di rientro in corso, in euro come `residuo`: fuori dall'ordine proposto; «Versamento dell'accordo» paga solo questa. */
    in_accordo?: number;
    /** La posizione nell'ordine dell'accordo (prima gli interessi e le spese, poi il capitale), fra le righe con una parte nell'accordo. */
    ordine_accordo?: number | null;
    /** La posizione nell'ordine che il programma propone, fra le righe a debito; null per una riga solo a credito. */
    ordine?: number | null;
    /** Coda 1092, con la data del versamento: quanto resta oggi della rata (in euro come `residuo`), e i versamenti con una data dopo che oggi la pagano. */
    residuo_oggi?: number;
    pagata_dopo?: Array<{ scrittura_id: number; protocollo: string; data: string; importo: number }>;
    /** Data di scadenza della rata */
    data_scadenza: string | null;
    /** ID della gestione a cui appartiene la rata */
    gestione_id: number;
    /** Data di scadenza formattata per visualizzazione */
    scadenza_human: string;
    /** Nome dell'intestatario della rata */
    intestatario: string;
    intestatari_full?: string;
    /** Tipologia della rata (opzionale) */
    tipologia?: string;
    /** Nome della gestione */
    gestione: string;
    /** Il tipo della gestione («ordinaria», «straordinaria»...): a parità di cifra l'incasso su più gestioni è intestato all'ordinaria. */
    gestione_tipo?: string | null;
    /** Il giorno della scadenza (aaaa-mm-gg), con cui il server mette le rate in ordine: le rate con lo stesso giorno sono alla pari. */
    scadenza_giorno?: string | null;
    /** Identificativo dell'unità immobiliare */
    unita: string;
    /** Importo totale originale della rata */
    importo_totale: number;
    /** ID della rata padre (fondamentale per collegare le quote alla rata originale) */
    rata_padre_id?: number;
    /** ID alternativo della rata (fallback) */
    rata_id?: number;
    /** Alias per data_scadenza usato per l'ordinamento */
    scadenza?: string;
    /** Controlla se la rata è stata emessa oppure no */
    is_emitted?: boolean;
    // Aggiunto questo campo opzionale per gestire il dettaglio delle quote
    dettaglio_quote?: DettaglioQuotaRata[];
    // Indica se la rata è parzialmente
    coperta_da_credito?: boolean;
    parzialmente_coperta?: boolean;
    residuo_originale?: number;
    is_published?: boolean;
}

export interface DettaglioPagamento {
    rata_id: number;
    importo: number;
}

export interface RigaPreview {
    id: number;
    descrizione: string;
    pagato: number;
    status: 'SALDATA' | 'PARZIALE';
    residuo_futuro: number;
}

export interface PreviewContabileRiga {
    id: number;
    descrizione: string;
    pagato: number;
    status: 'SALDATA' | 'PARZIALE' | 'COPERTA_CREDITO'; 
    residuo_futuro: number;
    tipo?: 'normale' | 'parzialmente_coperta' | 'credito';
    dettaglio?: string[]; 
}

export interface PreviewContabile {
    hasData: boolean;
    totale_versato: number;
    allocato_rate: number;
    anticipo: number;
    righe: PreviewContabileRiga[];
}

export interface BilancioFinale {
    label: string;
    value: number;
    class: string;
}

// ============================================================================
// INCASSI
// ============================================================================

export interface DettaglioRataIncasso {
    numero: number;
    scadenza: string;
    importo_formatted: string;
}

export interface PaganteIncasso {
    principale: string;
    altri_count: number;
    lista_completa: string;
    ruolo: string;
    /** Coda 167: chi ha versato davvero, se non è la posizione. */
    versato_da?: string | null;
}

export interface Incasso {
    id: number;
    numero_protocollo: string;
    data_competenza: string;
    data_registrazione: string;
    causale: string;
    gestione_nome: string;
    cassa_nome: string;
    stato: 'registrata' | 'annullata' | 'bozza';
    importo_totale_raw: number;
    importo_totale_formatted: string;
    pagante: PaganteIncasso;
    cassa_tipo_label: string;
    dettagli_rate: DettaglioRataIncasso[];
    anagrafica_id_principale: number | null;
}

export interface RataPura {
  id: number
  numero_rata: number
  is_emessa: boolean
}
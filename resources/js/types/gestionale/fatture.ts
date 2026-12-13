// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

export interface FornitoreFattura {
    id: number;
    ragione_sociale: string;
    piva?: string | null;
    codice_fiscale?: string | null;
}

// 1. Nuova interfaccia minima per i Documenti allegati
export interface DocumentoFattura {
    id: number;
    name: string;
    path: string;
    mime_type?: string;
    file_size?: number;
}

export interface FatturaPassiva {
    id: number;
    condominio_id: number;
    esercizio_id: number;
    fornitore_id: number;
    conto_corrente_id?: number | null;

    // Dati Documento
    tipo_documento: 'fattura' | 'nota_credito';
    numero_documento: string;
    numero_protocollo?: string | null;
    data_documento: string;
    data_scadenza: string;
    /** Competenza dichiarata (B2): entrambi o nessuno; `dal = al` è la delibera puntuale. 'Y-m-d'. */
    competenza_dal?: string | null;
    competenza_al?: string | null;
    is_pregresso: boolean;

    // Importi (in centesimi, come da database)
    importo_imponibile: number;
    importo_iva: number;
    importo_ritenuta: number;
    totale_documento: number;
    netto_a_pagare: number;

    // Stati (Ciclo di vita)
    stato_pagamento: 'aperta' | 'parziale' | 'pagata' | 'stornata'; // FIX: Aggiunto 'stornata'
    stato_approvazione: 'da_approvare' | 'approvata' | 'contestata' | 'sforo_motivato';

    // Pagamento
    modalita_pagamento?: string | null;
    iban_fornitore?: string | null;

    // JSON Extra
    dati_extra?: {
        fiscal?: {
            cig?: string;
            cup?: string;
            ritenuta_details?: any;
        };
        override_budget?: {
            motivazione: string;
            importo_sforo: number;
            budget_residuo_al_momento: number;
            timestamp: string;
            // Coda 1014: `rendiconto` = spesa ordinaria oltre il preventivo, che si approva con il rendiconto; assente = lavori urgenti.
            strada?: 'urgente' | 'rendiconto';
            // Decisione 1274 (1): la fattura mista. La spesa urgente fuori preventivo è in `importo_sforo` (la sola cifra da ratificare); questa è la parte
            // oltre il preventivo di una voce ordinaria, che si approva con il rendiconto (centesimi).
            parte_con_il_rendiconto?: { importo: number; nota: string; budget_residuo_al_momento: number };
        };
        // FIX: Aggiunti i campi per la logica dello Storno Contabile
        is_stornata?: boolean;
        stornata_da_id?: number;
        nota_storno?: string;
    } | null;

    // Timestamps
    created_at: string;
    updated_at: string;

    /**
     * Perché la fattura non si può eliminare, calcolato dal server con tutti i
     * motivi (otto dalla 1.11.0-beta.35); `null` (o assente) significa eliminabile. Non è una
     * colonna: viene aggiunto solo nell'elenco, con `append()`.
     */
    motivo_blocco_eliminazione?: string | null;

    /**
     * Perché la fattura non si può stornare, calcolato dal server (dalla 1.11.0-beta.35 guarda anche i piani rate); e,
     * quando lo storno è permesso ma un piano ha già incassato, l'avviso che le rate restano. Solo nell'elenco.
     */
    motivo_blocco_storno?: string | null;
    avviso_storno?: string | null;
    // Coda 981: lo storno di una fattura di un anno bloccato aggancia la gestione all'esercizio in corso, e la conferma lo dice prima.
    aggancio_storno?: string | null;

    /**
     * Coda 165 (1.11.0-beta.36): sulla nota di credito del fornitore, la fattura che rettifica (facoltativa). Colonna vera;
     * la relazione `fattura_rettificata` arriva nell'elenco. `note_collegate` è il verso opposto, sulla fattura.
     */
    fattura_rettificata_id?: number | null;
    fattura_rettificata?: { id: number; numero_documento: string; data_documento: string | null } | null;
    note_collegate?: Array<{ id: number; numero_documento: string }>;
    /** Perché questa nota non si collega a una fattura — `null` se si può. Solo nell'elenco, solo sulle note. */
    motivo_blocco_collegamento?: string | null;

    // Relazioni precaricate dal Backend (Eager Loading)
    fornitore?: FornitoreFattura;
    documenti?: DocumentoFattura[]; // FIX: Aggiunta la relazione dei documenti
}
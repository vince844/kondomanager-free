// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I dati delle due finestre del pagamento che chiedono un motivo, come il server li manda (`PagamentoFornitoreController`, chiavi `contanti_motivo_data`
 * e `nota_senza_ritenuta_data`): il pagamento in contanti e la nota di credito senza la ritenuta compensata con una fattura che ce l'ha. Le cifre sono in
 * centesimi e le calcola il server.
 */

export interface DatiContanti {
    importo_cents: number;
    fornitore: string;
    /** «fattura n. 12 del 10/11/2026», o «fatture n. 12 del …, n. 13 del …». */
    documenti: string;
    /** In contanti per la cassa dei contanti, non per il metodo: si torna alla pagina, non al bonifico. */
    dalla_cassa: boolean;
}

export interface DatiNotaSenzaRitenuta {
    fornitore: string;
    fatture: { numero: string; totale_cents: number; ritenuta_cents: number }[];
    note: { id: number; numero: string; totale_cents: number; modificabile: boolean; motivo_blocco: string | null }[];
    bonifico_cents: number;
    bonifico_corretto_cents: number;
    ritenuta_cents: number;
    ritenuta_corretta_cents: number;
    erario_cents: number;
    erario_corretto_cents: number;
    in_meno_cents: number;
}

/** Il motivo vale con almeno tre caratteri, tolti gli spazi: come il server. */
export const motivoScritto = (motivo: string | null | undefined): boolean => (motivo ?? '').trim().length >= 3;

/** «Idraulica Rossi Srl, fattura n. 12 del 10/11/2026.» */
export const sottotitoloContanti = (d: DatiContanti): string => [d.fornitore, d.documenti].filter(Boolean).join(', ') + '.';

/** Il ritorno senza il motivo: al bonifico quando il contante viene dal metodo, alla pagina quando viene dalla cassa. */
export const testoDelRitorno = (d: DatiContanti): string => (d.dalla_cassa ? 'Torna alla pagina' : 'Torna al bonifico');

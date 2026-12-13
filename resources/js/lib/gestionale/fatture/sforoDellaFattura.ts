// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La giustificazione dello sforo che la pagina di registrazione manda con la fattura (`dati_extra.override_budget`), in centesimi.
 *
 * Coda 693 (d), decisione 532. Due parti possono chiederla:
 * - **l'imprevisto urgente**: la riga «Fuori preventivo» con «Intervento d'urgenza» (art. 1135 c.c.), giustificata nella finestra «Configura nuova voce di
 *   spesa»; la sua strategia resta anche nei dati della finestra (`log_legale_sopravvenienza`), che il server legge per la copertura dal fondo;
 * - **le voci del preventivo** che un'altra riga sfora, giustificate nella finestra dello sforo.
 *
 * Fino alla 1.12.0-beta.11 la prima chiudeva la porta alla seconda: con l'urgenza la finestra dello sforo non si apriva più, e lo sforo registrato era
 * quello del solo imprevisto. Con le due, lo sforo è di tutta la fattura, la strategia e il fondo sono quelli scelti per le voci (l'imprevisto ha i suoi
 * nella finestra «Fuori preventivo») e la motivazione tiene le due. Il server toglie la parte dell'imprevisto dalla copertura delle voci
 * (`FatturaPassivaService::registraFattura`).
 */

export type StrategiaDelloSforo = 'conguaglio_fine_anno' | 'rata_integrativa' | 'fondo_riserva';

export interface ImprevistoUrgente {
    motivazione: string;
    importoCents: number;
    strategia: StrategiaDelloSforo;
    fondoId: number | null;
}

/**
 * Coda 1014 (decisione 1264 (2)): le due strade dello sforo delle voci. `urgente` (lavori urgenti, art. 1135 c.c.): motivazione obbligatoria, la
 * fattura aspetta la ratifica. `rendiconto` (spesa ordinaria oltre il preventivo): nota facoltativa, la fattura si approva con il rendiconto.
 */
export type StradaDelloSforo = 'urgente' | 'rendiconto';

export interface SforoDelleVoci {
    /** Assente = lavori urgenti, come prima della Coda 1014. */
    strada?: StradaDelloSforo;
    motivazione: string;
    importoCents: number;
    strategia: StrategiaDelloSforo;
    fondoId: number | null;
    timestamp: string;
}

/** L'imprevisto urgente dai dati della finestra «Fuori preventivo», con la sua parte comune; `null` con la delibera o senza dati. */
export const imprevistoUrgente = (finestra: Record<string, any> | null | undefined, parteComuneCents: number): ImprevistoUrgente | null => {
    if (!finestra || !finestra.is_ordinario) return null;

    return {
        motivazione: String(finestra.motivazione_sforo ?? ''),
        importoCents: parteComuneCents,
        strategia: finestra.strategia_rientro as StrategiaDelloSforo,
        fondoId: finestra.fondo_patrimoniale_id ?? null,
    };
};

/** La giustificazione da mandare, o `null` se non c'è niente da giustificare. */
export const giustificazioneDelloSforo = (voci: SforoDelleVoci | null, imprevisto: ImprevistoUrgente | null): Record<string, unknown> | null => {
    // Coda 1014: la spesa ordinaria oltre il preventivo, da sola.
    if (voci && voci.strada === 'rendiconto' && !imprevisto) {
        return {
            strada: 'rendiconto',
            motivazione: voci.motivazione,
            importo_sforo: voci.importoCents,
            budget_residuo_al_momento: -voci.importoCents,
            timestamp: voci.timestamp,
            strategia_rientro: 'conguaglio_fine_anno',
            fondo_patrimoniale_id: null,
        };
    }
    // Decisione 1274 (1): con un imprevisto urgente nella stessa fattura e la scelta «Spesa ordinaria oltre il preventivo», la spesa urgente si ratifica
    // comunque (art. 1135 c.c.): lo sforo da ratificare è il solo imprevisto, con la sua motivazione, la sua strategia e il suo fondo, e la parte oltre il
    // preventivo ha la sua chiave (`parte_con_il_rendiconto`), che si approva con il rendiconto. Niente `strada` sull'intero sforo: il server la rifiuterebbe.
    if (voci && voci.strada === 'rendiconto' && imprevisto) {
        return {
            motivazione: imprevisto.motivazione,
            importo_sforo: imprevisto.importoCents,
            timestamp: voci.timestamp,
            strategia_rientro: imprevisto.strategia,
            fondo_patrimoniale_id: imprevisto.fondoId,
            parte_con_il_rendiconto: {
                importo: voci.importoCents,
                nota: voci.motivazione.trim(),
                budget_residuo_al_momento: -voci.importoCents,
            },
        };
    }
    if (voci) {
        const nota = voci.motivazione.trim();
        const motivazione = imprevisto ? (nota === '' ? imprevisto.motivazione : `${imprevisto.motivazione} — ${nota}`) : voci.motivazione;
        return {
            motivazione,
            importo_sforo: (imprevisto?.importoCents ?? 0) + voci.importoCents,
            budget_residuo_al_momento: -voci.importoCents,
            timestamp: voci.timestamp,
            strategia_rientro: voci.strategia,
            fondo_patrimoniale_id: voci.fondoId,
        };
    }
    if (imprevisto) {
        return {
            motivazione: imprevisto.motivazione,
            importo_sforo: imprevisto.importoCents,
            strategia_rientro: imprevisto.strategia,
            fondo_patrimoniale_id: imprevisto.fondoId,
        };
    }

    return null;
};
